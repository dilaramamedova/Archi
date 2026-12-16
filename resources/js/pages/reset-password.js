import { authFetch, clearErrors, showFailure, setLoading } from '../shared/auth.js';
import popup from '../shared/popup.js';

// Mirrors the server rule (NewPasswordController): min 8, a letter, a digit, max 72.
// `letters()` on the server accepts any Unicode letter, so does \p{L} here.
const RULES = {
  ruleLen: (v) => v.length >= 8 && v.length <= 72,
  ruleNum: (v) => /\d/.test(v),
  ruleLetter: (v) => /\p{L}/u.test(v),
};

export default function init() {
  const form = document.getElementById('resetForm');
  if (!form) return;

  const btn = form.querySelector('[type=submit]');
  const password = form.querySelector('[name=password]');

  // Live checklist under the password field — mirrors the server-side rules.
  password?.addEventListener('input', () => {
    for (const [id, test] of Object.entries(RULES)) {
      const row = document.getElementById(id);
      if (row) row.dataset.on = String(test(password.value));
    }
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearErrors(form);
    setLoading(btn, true);

    const res = await authFetch(form.action, {
      token: form.querySelector('[name=token]').value,
      email: form.querySelector('[name=email]').value,
      password: password.value,
      password_confirmation: form.querySelector('[name=password_confirmation]').value,
    });

    if (res.ok) {
      // Redirect when the popup closes — autoClose and manual close both resolve.
      popup.success(res.data.message, { autoClose: 1800 }).then(() => {
        window.location.href = res.data.redirect;
      });
    } else {
      // 422 field errors inline + popup; 419 / 429 / 5xx a translated popup.
      showFailure(form, res);
      setLoading(btn, false);
    }
  });
}
