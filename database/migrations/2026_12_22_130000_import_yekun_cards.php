<?php

use App\Services\ProductCard\CardImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * TZ «Kataloq — yekun» §3: attribute cards for the classes the admin created on prod
 * (535–594), roofing 529–533 and «Laqalar» (68) — yekun.php. Protected: a class that
 * already has a card keeps the admin's changes; a class with none gets its card in full.
 * The admin switches the cards on (card_enabled) after checking them.
 */
return new class extends Migration
{
    public function up(): void
    {
        try {
            $log = app(CardImporter::class)->protect()->importFile('yekun');
            Log::info('product-cards:import yekun (migration)', $log);
        } catch (RuntimeException $e) {
            // A database without those sections (a test run): nothing to give cards to.
            Log::info('yekun cards skipped: '.$e->getMessage());
        }
    }

    public function down(): void
    {
        // Data only.
    }
};
