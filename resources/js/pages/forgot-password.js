import { authFetch, clearErrors, showFailure, setLoading } from '../shared/auth.js';
import popup from '../shared/popup.js';

export default function init() {
  const form = document.getElementById('forgotForm');
  if (!form) return;

  const btn = form.querySelector('[type=submit]');

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearErrors(form);
    setLoading(btn, true);

    try {
      const res = await authFetch(form.action, {
        email: form.querySelector('[name=email]').value,
      });

      if (res.ok) {
        form.reset();
        popup.success(res.data.message || btn.dataset.labelSuccess);
        return;
      }

      // 422 field errors inline + popup; 419 / 429 («Too Many Attempts.») / 5xx a
      // translated popup instead of the framework's English message.
      showFailure(form, res);
    } catch {
      popup.error(btn.dataset.labelError);
    } finally {
      setLoading(btn, false);
    }
  });
}
