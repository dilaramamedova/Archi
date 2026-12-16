// Page module for "specialist" — the portfolio gallery and the "get in touch" phone
// reveal. The number is not in the page source: it is fetched from the auth-only JSON
// endpoint the button carries in data-phone-url. Guests have no URL — their button
// carries [data-login], so the shared login modal opens instead.

// Portfolio gallery: every approved item, not only the five tiles on the page. The
// tiles are real links to the image, so without JS they still open it.
function initGallery() {
  const grid = document.getElementById('ppGallery');
  if (!grid) return;

  let items = [];
  try {
    items = JSON.parse(grid.dataset.gallery || '[]');
  } catch {
    return;
  }
  if (!items.length) return;

  const dialog = document.createElement('dialog');
  dialog.className = 'pp-lb';
  dialog.innerHTML = `
    <button type="button" class="pp-lb-x" data-lb="close">✕</button>
    <button type="button" class="pp-lb-nav prev" data-lb="prev">‹</button>
    <figure class="pp-lb-fig"><img alt=""><figcaption></figcaption></figure>
    <button type="button" class="pp-lb-nav next" data-lb="next">›</button>
    <p class="pp-lb-n"></p>`;
  dialog.querySelector('[data-lb="close"]').setAttribute('aria-label', grid.dataset.labelClose || '');
  dialog.querySelector('[data-lb="prev"]').setAttribute('aria-label', grid.dataset.labelPrev || '');
  dialog.querySelector('[data-lb="next"]').setAttribute('aria-label', grid.dataset.labelNext || '');
  document.body.appendChild(dialog);

  const img = dialog.querySelector('img');
  const cap = dialog.querySelector('figcaption');
  const num = dialog.querySelector('.pp-lb-n');
  const single = items.length < 2;
  dialog.querySelectorAll('.pp-lb-nav').forEach((b) => { b.hidden = single; });

  let current = 0;
  const show = (i) => {
    current = (i + items.length) % items.length;
    const item = items[current];
    img.src = item.src;
    img.alt = item.title || '';
    cap.textContent = item.title || '';
    cap.hidden = !item.title;
    num.textContent = `${current + 1} / ${items.length}`;
  };

  grid.addEventListener('click', (e) => {
    const tile = e.target.closest('[data-gallery-index]');
    if (!tile) return;
    e.preventDefault();
    show(Number(tile.dataset.galleryIndex) || 0);
    dialog.showModal();
  });

  dialog.addEventListener('click', (e) => {
    const action = e.target.closest('[data-lb]')?.dataset.lb;
    if (action === 'close' || e.target === dialog) dialog.close();
    else if (action === 'prev') show(current - 1);
    else if (action === 'next') show(current + 1);
  });
  dialog.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowLeft') show(current - 1);
    else if (e.key === 'ArrowRight') show(current + 1);
  });
}

function initContactPhone() {
  const btn = document.getElementById('ppContact');
  const link = document.getElementById('ppContactPhone');
  if (!btn || !link) return;

  const url = btn.dataset.phoneUrl;
  if (!url) return; // guest: login-modal.js owns the click

  let revealed = false;
  btn.addEventListener('click', async () => {
    if (revealed) return;
    btn.disabled = true;
    try {
      const res = await fetch(url, { headers: { Accept: 'application/json' } });
      const data = res.ok ? await res.json() : {};
      link.textContent = data.phone || btn.dataset.noPhone || '';
      if (data.tel) link.href = `tel:${data.tel}`;
      else link.removeAttribute('href');
      link.hidden = false;
      revealed = true;
    } finally {
      btn.disabled = false;
    }
  });
}

export default function init() {
  initGallery();
  initContactPhone();
}
