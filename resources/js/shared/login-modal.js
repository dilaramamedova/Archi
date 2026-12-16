import { authFetch, failureMessage, setLoading } from './auth.js';
import popup from './popup.js';
import { lockScroll, unlockScroll } from './scroll-lock.js';

const overlay = document.getElementById('lmOverlay');

// Where to land after a successful sign-in. Null → see landingUrl().
// The cart sets it so checkout resumes on the cart instead of bouncing to the cabinet.
let redirectOverride = null;

// Pages where "stay here" makes no sense after signing in: the auth pages themselves and
// the home page (a seller/master signing in from home still lands in the cabinet).
const SERVER_LANDING_PATHS = ['/', '/login', '/register', '/forgot-password', '/reset-password'];

// The modal is opened from whatever page the visitor is reading (navbar «Daxil ol», a
// specialist's "show phone", the product heart) — signing in brings them back to it
// instead of the role's home (QA 16.12.2026). The server's redirect still wins on the
// pages above, where it carries the cabinet landing or a session `url.intended`.
function landingUrl(serverRedirect) {
  if (redirectOverride) return redirectOverride;
  const path = window.location.pathname.replace(/\/+$/, '') || '/';
  if (SERVER_LANDING_PATHS.includes(path)) return serverRedirect || '/';
  return window.location.href;
}

function go(url) {
  // Assigning the current URL is a no-op when it carries a #hash — reload instead.
  if (url === window.location.href) window.location.reload();
  else window.location.href = url;
}

// `body[data-lm-lock]` only styles the body, which cannot lock this site's scroll
// (see shared/scroll-lock.js) — it is kept for the CSS hook, the real lock is JS.
let locked = false;

function open(options = {}) {
  if (!overlay) return;
  redirectOverride = options.redirectTo ?? null;
  overlay.dataset.on = 'true';
  document.body.dataset.lmLock = 'true';
  if (!locked) { lockScroll(); locked = true; }
  const first = overlay.querySelector('input:not([type=hidden])');
  if (first) setTimeout(() => first.focus(), 60);
}

function close() {
  if (!overlay) return;
  overlay.dataset.on = 'false';
  delete document.body.dataset.lmLock;
  if (locked) { unlockScroll(); locked = false; }
}

document.querySelectorAll('[data-login]').forEach((el) =>
  el.addEventListener('click', (e) => {
    if (!overlay) return;
    e.preventDefault();
    open();
  })
);

if (overlay) {
  document.getElementById('lmClose')?.addEventListener('click', close);

  overlay.addEventListener('click', (e) => {
    if (e.target === overlay) close();
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && overlay.dataset.on === 'true') close();
  });

  const form = document.getElementById('lmForm');
  const btn = form?.querySelector('[type=submit]');

  form?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (btn) setLoading(btn, true);

    const data = {
      identifier: form.querySelector('[name=identifier]').value,
      password: form.querySelector('[name=password]').value,
      remember: form.querySelector('[name=remember]')?.checked ?? false,
    };

    const res = await authFetch(form.action || '/login', data);

    if (res.ok) {
      const target = landingUrl(res.data.redirect);
      // Redirect when the popup closes — autoClose and manual close both resolve.
      popup.success(form.dataset.success, { autoClose: 1800 }).then(() => go(target));
    } else {
      // Translated field error, or a translated status message (419 / 429 / 5xx) —
      // never the framework's raw English `message`.
      const done = popup.error(failureMessage(res));
      if (res.status === 419 || res.status === 401) done.then(() => window.location.reload());
      if (btn) setLoading(btn, false);
    }
  });
}

export { open, close };
