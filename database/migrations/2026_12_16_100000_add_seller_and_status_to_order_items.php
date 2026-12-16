<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-launch QA (16.12.2026), checkout:
 * - a multi-seller order had ONE status, so seller A could cancel seller B's shipped goods
 *   and B could no longer move them — each seller now moves only their own lines
 *   (order_items.status); orders.status is derived from the lines (Order::syncStatus());
 * - a seller who deleted a product lost every order that held it (seller access went
 *   through the live product) — the seller is now stored on the line.
 * Existing lines take the seller from the product (or the snapshot) and the order's status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('seller_id')->nullable()->after('product_id')->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending')->after('total');
            $table->index(['seller_id', 'order_id']);
        });

        foreach (DB::table('order_items')->get(['id', 'order_id', 'product_id', 'product_snapshot']) as $item) {
            $seller = $item->product_id ? DB::table('products')->where('id', $item->product_id)->value('user_id') : null;
            if (! $seller) {
                $snapshot = json_decode((string) $item->product_snapshot, true);
                $seller = $snapshot['seller']['id'] ?? null;
                $seller = $seller && DB::table('users')->where('id', $seller)->exists() ? $seller : null;
            }
            DB::table('order_items')->where('id', $item->id)->update([
                'seller_id' => $seller,
                'status' => DB::table('orders')->where('id', $item->order_id)->value('status') ?? 'pending',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex(['seller_id', 'order_id']);
            $table->dropConstrainedForeignId('seller_id');
            $table->dropColumn('status');
        });
    }
};
