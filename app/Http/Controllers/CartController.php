<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Product;
use App\Services\Complements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index()
    {
        if (auth()->check()) {
            $items = auth()->user()->cartItems()
                ->with('product.images', 'product.category', 'product.user')
                ->get()
                // A product the seller has hidden, or one an admin has not approved,
                // used to keep rendering here with a price on it — and then block the
                // whole order at checkout with "bu məhsul hazırda satışda deyil". The
                // items() endpoint already filtered them; the page did not.
                ->filter(fn (CartItem $item) => $item->product && $item->product->isOrderable())
                ->values();
        } else {
            $items = collect();
        }

        return view('pages.cart', [
            'items' => $items,
            // One source for the delivery rule — see OrderController. The cart used to
            // keep its own copy in JavaScript.
            'deliveryRule' => [
                'freeFrom' => OrderController::DELIVERY_FREE_FROM,
                'fee' => OrderController::DELIVERY_FEE,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'quantity' => 'integer|min:1|max:'.OrderController::MAX_LINE_QTY,
        ]);

        // Only what can be ordered goes into the account cart, at least the seller's
        // minimum (QA 16.12.2026: hidden / quote-only ids were accepted).
        $product = \App\Models\Product::query()->with('user')->find((int) $request->product_id);
        if (! $product || ! $product->isOrderable()) {
            return response()->json(['success' => false, 'message' => t('cart.errors.unavailable', ['name' => (string) ($product?->name ?? '')])], 422);
        }

        $item = CartItem::updateOrCreate(
            ['user_id' => auth()->id(), 'product_id' => $product->id],
            ['quantity' => max((int) $request->input('quantity', 1), max(1, (int) $product->min_order))]
        );

        return response()->json([
            'success' => true,
            'count' => auth()->user()->cartItems()->count(),
        ]);
    }

    public function update(Request $request, CartItem $cartItem): JsonResponse
    {
        if ($cartItem->user_id !== auth()->id()) {
            abort(403);
        }

        $request->validate(['quantity' => 'required|integer|min:1|max:'.OrderController::MAX_LINE_QTY]);
        $cartItem->update(['quantity' => $request->quantity]);

        return response()->json(['success' => true]);
    }

    public function destroy(CartItem $cartItem): JsonResponse
    {
        if ($cartItem->user_id !== auth()->id()) {
            abort(403);
        }

        $cartItem->delete();

        return response()->json([
            'success' => true,
            'count' => auth()->user()->cartItems()->count(),
        ]);
    }

    /**
     * Remove by product id. The storefront cart lives in localStorage, whose rows
     * carry only the product id — the browser has no way to know the CartItem id
     * when it deletes a row, so this is the endpoint cart.js actually calls.
     */
    public function destroyByProduct(int $productId): JsonResponse
    {
        auth()->user()->cartItems()->where('product_id', $productId)->delete();

        return response()->json([
            'success' => true,
            'count' => auth()->user()->cartItems()->count(),
        ]);
    }

    /**
     * «Unutma, bunu da al» for the cart page (TZ Tamamlayıcı məhsullar 04.12.2026 §2): the
     * complements of the classes in the cart, minus the classes already there. The cart
     * lives in localStorage, so cart.js posts its product ids; the block comes back as
     * HTML (the same partial as the product page) — empty when there is nothing to add.
     */
    public function complements(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn ($id) => (int) $id)->filter()->unique()->take(100)->values();

        $products = $ids->isEmpty() ? collect() : Product::query()->whereIn('id', $ids)->get(['id', 'sub_category_id', 'brand_id']);

        return response()->view('pages.partials.complements-block', ['complements' => Complements::forCart($products)]);
    }

    /**
     * The account cart as JSON, in the shape the detailed calculator's cart step
     * uses. Lets the calculator re-read the server cart without a page reload —
     * e.g. after the visitor deletes a product on /cart and comes back through
     * the browser's back/forward cache.
     */
    public function items(): JsonResponse
    {
        if (! auth()->check()) {
            return response()->json(['items' => []]);
        }

        $items = auth()->user()->cartItems()
            ->with('product.images', 'product.category', 'product.user')
            ->get()
            // Orderable only — quote-only / unavailable / a blocked seller's product would
            // show a price and then fail at checkout (QA 16.12.2026).
            ->filter(fn (CartItem $item) => $item->product && $item->product->isOrderable())
            ->map(fn (CartItem $item) => [
                'id' => $item->product->id,
                'name' => $item->product->name,
                // One cart unit: a pack / running metre / board for category-card products.
                'price' => $item->product->salePrice(),
                'unit' => $item->product->saleUnit(),
                'unitLabel' => $item->product->saleUnitLabel(),
                // The renovation calculator bills by the catalogue unit (m²) and the
                // pack size, not by the cart unit.
                'basePrice' => (float) $item->product->price,
                'baseUnit' => $item->product->unit,
                'image' => $item->product->mainImageUrl,
                'packageSize' => $item->product->package_size ? (float) $item->product->package_size : null,
                'quantity' => max(1, (int) $item->quantity),
                // The cart page caps its +/- stepper with this; the calculator ignores it.
                // Made to order: stock does not cap the quantity.
                'stock' => $item->product->isMadeToOrder() ? 9999 : (int) $item->product->stock,
                'minOrder' => max(1, (int) $item->product->min_order),
                'cat' => (string) ($item->product->category?->name ?? ''),
            ])
            ->values();

        return response()->json(['items' => $items]);
    }

    public function count(): JsonResponse
    {
        $count = auth()->check() ? auth()->user()->cartItems()->count() : 0;

        return response()->json(['count' => $count]);
    }
}
