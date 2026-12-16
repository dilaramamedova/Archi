<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Product;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    /**
     * The admin sets the status of the whole order: every line follows it (lines carry
     * the status since 16.12.2026), and a cancel gives the stock back, as a seller's does.
     */
    protected function afterSave(): void
    {
        $order = $this->getRecord();
        if (! $order->wasChanged('status')) {
            return;
        }

        DB::transaction(function () use ($order) {
            foreach ($order->items()->lockForUpdate()->get() as $item) {
                if ($item->status === $order->status) {
                    continue;
                }
                if ($order->status === 'cancelled' && $item->status !== 'cancelled' && $item->product_id) {
                    $product = Product::query()->lockForUpdate()->find($item->product_id);
                    $product?->forceFill([
                        'stock' => $product->isMadeToOrder() ? $product->stock : (int) $product->stock + (int) $item->quantity,
                        'sold_count' => max(0, (int) $product->sold_count - (int) $item->quantity),
                    ])->save();
                }
                $item->update(['status' => $order->status]);
            }
        });
    }
}
