// «Unutma, bunu da al» — the complementary-products block
// (resources/views/pages/partials/complements-block.blade.php). It is rendered on the
// product page and, fetched from /cart/complements, on the cart page.
//
// «Səbətə əlavə et» writes the product into the same localStorage cart ("archi-cart")
// as the product page's main button (pages/product.js → initAddToCart), with the same
// row shape, and mirrors it to the account cart for a signed-in visitor. The listener
// is delegated on the root, so a block inserted later (the cart page swaps it in after
// every cart change) needs no re-binding.

import popup from './popup.js';

const CART_KEY = 'archi-cart';
const ICON_CART = '/assets/icon-cart.svg';
const ICON_ADDED = '/assets/icon-check-green.svg';
const RESET_MS = 1800;

const bound = new WeakSet();

function csrf() {
  return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function isGuest() {
  return !document.querySelector('[data-user]');
}

// Same as product.js: a server count (signed-in visitor) wins over the local length.
export function syncCartBadge(serverCount) {
  const badge = document.getElementById('navCartCount');
  if (!badge) return;
  if (typeof serverCount === 'number') {
    badge.textContent = serverCount;
    badge.style.display = serverCount ? 'flex' : 'none';
    return;
  }
  try {
    const cart = JSON.parse(localStorage.getItem(CART_KEY) || '[]');
    badge.textContent = cart.length;
    badge.style.display = cart.length ? 'flex' : 'none';
  } catch (e) {
    // localStorage blocked — skip silently
  }
}

/**
 * Writes the button's product into the localStorage cart — one unit per click.
 * Returns { added, qty, row }: `added` is true only when a new row was pushed (a repeat
 * click bumps the quantity and reports "already in cart"), `qty` is the row's new total
 * (what POST /api/cart has to receive — it upserts), `row` the row as stored.
 */
function store(d) {
  const id = +d.productId || null;
  const name = (d.name || '').trim();
  // The seller's minimum order (data-cart-qty), not always 1 — checkout rejects less.
  const step = Math.max(1, +d.cartQty || 1);
  const row = {
    id,
    name,
    brand: d.cartBrand || '',
    cat: (d.cat || '').trim(),
    img: d.cartImg || '',
    calc: d.cartUnit || '',
    price: +d.cartPrice || 0,
    qty: step,
    stock: d.cartStock || '',
    inStock: true,
  };

  try {
    const cart = JSON.parse(localStorage.getItem(CART_KEY) || '[]');
    // The id is what checkout posts; fall back to the name for carts saved before it existed.
    const existing = cart.find((c) => (id && +c.id === id) || (!c.id && name && c.name === name));
    if (existing) {
      existing.qty = (existing.qty || 1) + step;
      if (id && !existing.id) existing.id = id;
      if (!existing.img && row.img) existing.img = row.img;
      localStorage.setItem(CART_KEY, JSON.stringify(cart));
      return { added: false, qty: existing.qty, row: existing };
    }
    cart.push(row);
    localStorage.setItem(CART_KEY, JSON.stringify(cart));
    return { added: true, qty: step, row };
  } catch (e) {
    // localStorage blocked — nothing is persisted, but the click is still a fresh add
    return { added: true, qty: step, row };
  }
}

// Keeps the button's <img> + <span> markup and only swaps icon and label.
function setButton(btn, icon, label) {
  const img = btn.querySelector('img');
  const span = btn.querySelector('span');
  if (img) img.src = icon;
  if (span) span.textContent = label;
}

async function persist(productId, qty) {
  if (!productId || isGuest()) return true;
  try {
    const res = await fetch('/api/cart', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrf(),
      },
      // The row's new total, not this click's amount — the endpoint upserts.
      body: JSON.stringify({ product_id: +productId, quantity: Math.max(1, qty) }),
    });
    if (res.ok) {
      const data = await res.json().catch(() => ({}));
      syncCartBadge(typeof data.count === 'number' ? data.count : undefined);
      return true;
    }
    const data = await res.json().catch(() => ({}));
    popup.error(data.message || document.body.dataset.errGeneric);
  } catch {
    // Network error: the localStorage cart has the row, the account cart is behind it.
    popup.error(document.body.dataset.errGeneric);
  }
  return false;
}

/**
 * Binds the «Səbətə əlavə et» buttons inside `root` (event delegation — works for
 * markup inserted later). `onAdded({ id, added, qty, row })` runs right after the
 * localStorage write, e.g. so the cart page can re-render its list.
 */
export default function initComplements(root = document, { onAdded } = {}) {
  if (!root || bound.has(root)) return;
  bound.add(root);

  root.addEventListener('click', (e) => {
    const btn = e.target.closest && e.target.closest('[data-cmp-add]');
    if (!btn || !root.contains(btn)) return;
    const d = btn.dataset;

    // the default label, remembered once so the reset can put it back
    if (d.labelAdd === undefined) {
      d.labelAdd = btn.querySelector('span')?.textContent || '';
    }

    clearTimeout(+d.resetTimer || 0);
    const result = store(d);
    btn.dataset.added = result.added ? 'true' : 'already';
    setButton(
      btn,
      result.added ? ICON_ADDED : ICON_CART,
      (result.added ? d.labelAdded : d.labelInCart) || d.labelAdd
    );
    syncCartBadge();

    persist(d.productId, result.qty);

    if (typeof onAdded === 'function') {
      onAdded({ id: +d.productId || null, added: result.added, qty: result.qty, row: result.row });
    }

    d.resetTimer = String(
      setTimeout(() => {
        if (!btn.isConnected) return;
        btn.dataset.added = 'false';
        setButton(btn, ICON_CART, d.labelAdd);
      }, RESET_MS)
    );
  });
}
