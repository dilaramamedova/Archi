// Business products list: visibility toggles persist via the API; the status
// filter is server-rendered (GET), so no client-side row filtering remains.
// Delete asks first, then reloads — the freed slot of the seller's product
// allowance (MAX_PRODUCTS_PER_SELLER) re-enables «add product».

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

export default function () {
  document.querySelectorAll('[data-visibility-toggle]').forEach((toggle) => {
    toggle.addEventListener('click', async () => {
      const id = toggle.dataset.productId;
      if (!id) return;

      const res = await fetch(`/business/products/${id}/toggle`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
      });
      const data = await res.json().catch(() => ({}));

      if (res.ok && data.success) {
        toggle.dataset.on = data.is_visible ? 'true' : 'false';
        toggle.setAttribute('aria-pressed', data.is_visible ? 'true' : 'false');
      } else {
        // A 422 lists what publishing still needs (photo, price, card fields).
        const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        archiPopup.error(first || data.message || document.body.dataset.errGeneric);
      }
    });
  });

  document.querySelectorAll('[data-product-delete]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const id = btn.dataset.productId;
      if (!id) return;

      const ok = await archiPopup.confirm(btn.dataset.confirm || '', {
        confirmText: btn.dataset.confirmText,
        danger: true,
      });
      if (!ok) return;

      btn.disabled = true;
      try {
        const res = await fetch(`/business/products/${id}`, {
          method: 'DELETE',
          headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
        });
        const data = await res.json().catch(() => ({}));

        if (res.ok && data.success) {
          window.location.reload();
        } else {
          archiPopup.error(data.message || document.body.dataset.errGeneric);
          btn.disabled = false;
        }
      } catch {
        archiPopup.error(document.body.dataset.errNetwork);
        btn.disabled = false;
      }
    });
  });
}
