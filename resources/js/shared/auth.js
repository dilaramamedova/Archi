// Shared auth utilities — CSRF-aware fetch, error rendering, field error display.
import popup from './popup.js';

function csrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

// POST JSON. Never throws: a network failure comes back as status 0 and a non-JSON
// answer (an HTML error page, a proxy timeout) as an empty body, so the caller can
// always restore its button and show something.
export async function authFetch(url, data) {
  let res;
  try {
    res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
      },
      body: JSON.stringify(data),
    });
  } catch {
    return { ok: false, status: 0, errors: {}, message: '' };
  }

  let json = {};
  try {
    json = await res.json();
  } catch {
    json = {};
  }
  if (!json || typeof json !== 'object') json = {};

  if (!res.ok) {
    const errors = json.errors && typeof json.errors === 'object' && !Array.isArray(json.errors) ? json.errors : {};
    return {
      ok: false,
      status: res.status,
      errors,
      message: typeof json.message === 'string' ? json.message : '',
      // EnsureUserIsActive answers 403 with a translated `error`.
      error: typeof json.error === 'string' ? json.error : '',
    };
  }
  return { ok: true, status: res.status, data: json };
}

// Translated texts for answers that carry no field `errors` — rendered once per page
// by the login modal component (resources/views/components/login-modal.blade.php).
function authMessages() {
  const out = {};
  const data = document.getElementById('authMsgs')?.dataset ?? {};
  // t() echoes the key back while a translation row is missing — skip those.
  for (const [k, v] of Object.entries(data)) if (v && !v.startsWith('auth.')) out[k] = v;
  return out;
}

// A session that ended (419 CSRF mismatch, 401) needs a fresh page for a new token.
function needsReload(res) {
  return res.status === 419 || res.status === 401;
}

/**
 * One readable, translated message for a failed authFetch():
 * the first field error (422) wins; otherwise by status — never the raw English
 * framework `message` («CSRF token mismatch.», «Too Many Attempts.», «Server Error»).
 */
export function failureMessage(res) {
  const first = Object.values(res?.errors ?? {})[0];
  if (Array.isArray(first) && first[0]) return first[0];
  if (typeof first === 'string' && first) return first;

  const m = authMessages();
  const generic = m.server || document.body.dataset.errGeneric || 'Error';
  switch (res?.status) {
    case 0: return document.body.dataset.errNetwork || generic;
    case 401:
    case 419: return m.expired || generic;
    case 403: return res.error || generic;
    case 429: return m.throttle || generic;
    default: return generic;
  }
}

/**
 * Show a failed authFetch(): field errors inline + the first one in the popup, or a
 * status message in the popup. A stale session reloads the page after the popup.
 */
export function showFailure(form, res) {
  if (form && Object.keys(res?.errors ?? {}).length) {
    showErrors(form, res.errors, true);
    return;
  }
  if (form) clearErrors(form);
  const done = popup.error(failureMessage(res));
  if (needsReload(res)) done.then(() => window.location.reload());
}

export function clearErrors(form) {
  form.querySelectorAll('.field-error').forEach(el => el.remove());
  form.querySelectorAll('.ui-control-error, .ui-control-b2b-error').forEach(el => {
    el.classList.remove('ui-control-error', 'ui-control-b2b-error');
  });
}

// Pass a truthy `showGeneral` to surface the first error in the global popup
// (replaces the old inline general-alert element); field errors stay inline.
export function showErrors(form, errors, showGeneral) {
  clearErrors(form);
  errors = errors && typeof errors === 'object' ? errors : {};

  const firstField = Object.keys(errors)[0];
  if (showGeneral && firstField) {
    popup.error(errors[firstField][0]);
  }

  for (const [field, messages] of Object.entries(errors)) {
    const input = form.querySelector(`[name="${field}"]`);
    if (!input || input.type === 'hidden') continue;
    input.classList.add('ui-control-error');
    const errEl = document.createElement('p');
    errEl.className = 'field-error';
    errEl.textContent = messages[0];
    input.closest('.ui-field')?.appendChild(errEl) ?? input.parentNode.appendChild(errEl);
  }
}

export function setLoading(btn, loading) {
  btn.disabled = loading;
  if (loading) {
    btn.dataset.origText = btn.textContent;
    btn.textContent = '...';
  } else if (btn.dataset.origText) {
    btn.textContent = btn.dataset.origText;
  }
}
