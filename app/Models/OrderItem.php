<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        // The seller of the line, kept even when the product is later deleted, and the
        // line's own status: each seller moves only their part of an order.
        'seller_id',
        'status',
        'product_snapshot',
        'quantity',
        'unit_price',
        'total',
    ];

    protected $casts = [
        'product_snapshot' => 'array',
        'unit_price' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        // A line always knows its seller, whoever creates it (the order flow sets it too).
        static::creating(function (OrderItem $item): void {
            if ($item->seller_id === null && $item->product_id) {
                $item->seller_id = Product::query()->whereKey($item->product_id)->value('user_id');
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
