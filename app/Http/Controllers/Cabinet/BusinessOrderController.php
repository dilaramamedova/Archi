<?php

namespace App\Http\Controllers\Cabinet;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A seller's orders. Each seller sees and moves only their own lines of an order
 * (order_items.seller_id / status — pre-launch QA 16.12.2026: one seller used to set the
 * status of the whole order, other sellers' goods included). The order-level status the
 * buyer sees is derived from the lines (Order::syncStatus()).
 */
class BusinessOrderController extends Controller
{
    /** Order statuses a seller can move an order through, in flow order. */
    public const STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

    public function index(Request $request)
    {
        app()->setLocale(session('locale', config('app.locale')));

        $sellerId = $request->user()->id;

        $orders = Order::query()
            ->whereHas('items', fn ($q) => $q->where('seller_id', $sellerId))
            ->with([
                'user',
                'items' => fn ($q) => $q->where('seller_id', $sellerId),
                'items.product.images',
            ])
            ->latest()
            ->paginate(10);

        // The badge and the action buttons are about the seller's own part.
        $orders->getCollection()->each(fn (Order $order) => $this->showSellerStatus($order, $order->items));

        return view('pages.business-orders', compact('orders'));
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);
        app()->setLocale(session('locale', config('app.locale')));

        $sellerId = $request->user()->id;

        $order->load([
            'user',
            'items' => fn ($q) => $q->where('seller_id', $sellerId),
            'items.product.images',
        ]);
        $this->showSellerStatus($order, $order->items);

        // Seller-side earnings: own items' subtotal minus platform commission.
        $itemsSubtotal = $order->items->sum('total');
        $commissionRate = 0.08;
        $commission = round($itemsSubtotal * $commissionRate, 2);

        // The platform absorbs cart-level discounts; show proportional share for context.
        $discountShare = $order->subtotal > 0
            ? round((float) $order->discount * ($itemsSubtotal / (float) $order->subtotal), 2)
            : 0.0;

        $payout = round($itemsSubtotal - $commission, 2);

        return view('pages.business-order-detail', compact('order', 'itemsSubtotal', 'commission', 'discountShare', 'payout'));
    }

    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $this->authorizeOrder($request, $order);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', self::STATUSES)],
        ]);

        $sellerId = $request->user()->id;

        $result = DB::transaction(function () use ($order, $sellerId, $validated) {
            /** @var Collection<int, OrderItem> $items */
            $items = $order->items()->where('seller_id', $sellerId)->lockForUpdate()->get();
            $currentStatus = $this->sellerStatus($items);

            $current = array_search($currentStatus, self::STATUSES, true);
            $target = array_search($validated['status'], self::STATUSES, true);

            // Forward-only flow (pending→processing→shipped→delivered); cancel allowed
            // any time before delivery. No un-cancelling, no rewinding.
            $isCancel = $validated['status'] === 'cancelled';
            $allowed = $currentStatus !== 'cancelled' && (
                ($isCancel && $currentStatus !== 'delivered')
                || ($current !== false && $target !== false && $target === $current + 1 && ! $isCancel)
            );

            if (! $allowed) {
                return null;
            }

            foreach ($items as $item) {
                if ($item->status === 'cancelled') {
                    continue;
                }
                // A cancelled line gives its stock back and is no longer a sale.
                if ($isCancel && $item->product_id) {
                    $product = Product::query()->lockForUpdate()->find($item->product_id);
                    if ($product) {
                        $product->forceFill([
                            'stock' => $product->isMadeToOrder() ? $product->stock : (int) $product->stock + (int) $item->quantity,
                            'sold_count' => max(0, (int) $product->sold_count - (int) $item->quantity),
                        ])->save();
                    }
                }
                $item->update(['status' => $validated['status']]);
            }

            $order->syncStatus();

            return $validated['status'];
        });

        if ($result === null) {
            return response()->json([
                'success' => false,
                'message' => t('business-cabinet.invalid_status_transition'),
            ], 422);
        }

        return response()->json(['success' => true, 'status' => $result, 'order_status' => $order->fresh()->status]);
    }

    private function authorizeOrder(Request $request, Order $order): void
    {
        abort_unless($order->items()->where('seller_id', $request->user()->id)->exists(), 403);
    }

    /** The status of a seller's lines: the least advanced one that is not cancelled. */
    private function sellerStatus(Collection $items): string
    {
        $live = $items->pluck('status')->reject(fn ($s) => $s === 'cancelled')->values();
        if ($live->isEmpty()) {
            return $items->isEmpty() ? 'pending' : 'cancelled';
        }

        return Order::FLOW[$live->map(fn ($s) => max(0, (int) array_search($s, Order::FLOW, true)))->min()];
    }

    /** The views read $order->status: show the seller's own (never saved). */
    private function showSellerStatus(Order $order, Collection $items): void
    {
        $order->setAttribute('status', $this->sellerStatus($items));
        $order->syncOriginalAttribute('status');
    }
}
