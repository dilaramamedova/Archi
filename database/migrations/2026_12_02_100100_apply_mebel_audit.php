<?php

use App\Models\Category;
use App\Models\Translation;
use App\Services\ProductCard\CardImporter;
use App\Services\ProductCard\CardValues;
use Illuminate\Database\Migrations\Migration;

/**
 * TZ «Mebel, komplektləşdiricilər, furnitura və mexanizmlər» (02.12.2026), after the slug
 * renames (2026_12_02_100000):
 * - §2 every option label stored only in Azerbaijani gets ru / en from the shared
 *   dictionary (all sections — the problem is not Mebel's alone);
 * - §3 the furniture-fitting service field is «Quraşdırma xidməti», not a second «Montaj»;
 * - §4 load «nəyə aiddir» offers each card its own parts (rules.offer), «…, minimum» names,
 *   the age unit beside the figures (rules.unit_from), corner fields only for a corner
 *   model, counts are whole numbers («Rəqəm»), width filters on sofas, tables, beds and
 *   wardrobes;
 * - §7 the product page's delivery / return copy.
 * Names in both files are the ones the client keeps in the admin (checked 02.12.2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (require database_path('seeders/data/product_card_translations.php') as $group => $items) {
            foreach ($items as $key => $value) {
                Translation::firstOrCreate(['group' => $group, 'key' => $key], ['value' => $value]);
            }
        }
        Translation::clearCache();

        // A fresh database has no catalog tree yet — ProductCardSeeder imports later.
        if (Category::query()->where('slug', 'mebel-komplektlesdiriciler-furnitura-ve-mexanizmler')->whereNull('parent_id')->exists()) {
            // Same order as ProductCardSeeder::FILES: furniture fittings first.
            app(CardImporter::class)->importFile('mebel_furnitura');
            app(CardImporter::class)->importFile('mebel');
        }

        CardValues::fillStored();
    }

    public function down(): void
    {
        // Translations and card fixes stay; before, the labels were Azerbaijani only.
    }
};
