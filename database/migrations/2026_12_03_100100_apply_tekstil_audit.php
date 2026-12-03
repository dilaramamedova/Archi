<?php

use App\Models\Category;
use App\Models\Translation;
use App\Services\ProductCard\CardImporter;
use App\Services\ProductCard\CardValues;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ «Tekstil, pərdələr, günəşdən qorunma və interyer dekoru» (02.12.2026), after the slug
 * renames (2026_12_03_100000):
 * - §1 each card asks only its own services (no «Tikiş xidməti» on a vase); a service
 *   «Təklif edilmir» is not shown on the page (CardPresenter);
 * - §4 «Daxili en / hündürlük», «…, minimum / maksimum» in every section, «100 ədəd» for the
 *   pack quantity (rules.unit_from), one spelling «kg» site-wide, «ən çoxu 95 ola bilər»
 *   instead of «95-dan kiçik», the closed lamp class 211 points at Elektrik → «Masa lampaları».
 * Only tekstil.php is re-imported; the other sections get the name / unit spelling in place,
 * so names the client edits in their admin stay as they are.
 */
return new class extends Migration
{
    private const UNITS = ['kq' => 'kg', 'kq/saat' => 'kg/saat', 'kq/m²' => 'kg/m²'];

    private const OPTION_LABELS = ['kq' => 'kg', 'm²/kq' => 'm²/kg'];

    public function up(): void
    {
        $copy = require database_path('seeders/data/product_card_translations.php');
        Translation::updateOrCreate(['group' => 'product-card', 'key' => 'out_of_range_max'], ['value' => $copy['product-card']['out_of_range_max']]);
        Translation::clearCache();

        foreach (self::UNITS as $old => $new) {
            DB::table('attribute_sub_category')->where('unit', $old)->update(['unit' => $new]);
        }

        // «Uzunluq, min» → «Uzunluq, minimum» (az names of every section).
        DB::table('attributes')->select(['id', 'name'])->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $name = json_decode((string) $row->name, true);
                $az = (string) ($name['az'] ?? '');
                $fixed = preg_replace(['/, min$/u', '/, maks$/u'], [', minimum', ', maksimum'], $az);
                if (is_array($name) && $fixed !== $az) {
                    $name['az'] = $fixed;
                    DB::table('attributes')->where('id', $row->id)->update(['name' => json_encode($name, JSON_UNESCAPED_UNICODE)]);
                }
            }
        });
        DB::table('attribute_options')->select(['id', 'value'])->orderBy('id')->chunkById(1000, function ($rows) {
            foreach ($rows as $row) {
                $value = json_decode((string) $row->value, true);
                $az = $value['az'] ?? null;
                if (is_array($value) && isset(self::OPTION_LABELS[$az])) {
                    $value['az'] = self::OPTION_LABELS[$az];
                    DB::table('attribute_options')->where('id', $row->id)->update(['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]);
                }
            }
        });

        // A fresh database has no catalog tree yet — ProductCardSeeder imports later.
        if (Category::query()->where('slug', 'tekstil-perdeler-gunesden-qorunma-ve-interyer-dekoru')->whereNull('parent_id')->exists()) {
            app(CardImporter::class)->importFile('tekstil');
        }

        CardValues::fillStored();
    }

    public function down(): void
    {
        // Spelling and card fixes stay.
    }
};
