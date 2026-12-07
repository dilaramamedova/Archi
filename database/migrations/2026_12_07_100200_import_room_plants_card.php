<?php

use App\Models\Category;
use App\Services\ProductCard\CardImporter;
use Illuminate\Database\Migrations\Migration;

/**
 * TZ «Tamamlayıcı məhsullar» (04.12.2026) §5: «Otaq bitkiləri» (T15_7) — live room plants,
 * next to «Süni bitkilər və güllər» in Tekstil → İnteryer dekoru. The card's fields are the
 * TZ's: bitki növü, hündürlük, dibçək diametri, işıq tələbi, suvarma tezliyi, ev heyvanları
 * üçün təhlükəsizlik.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Category::query()->where('slug', 'tekstil-perdeler-gunesden-qorunma-ve-interyer-dekoru')->whereNull('parent_id')->exists()) {
            app(CardImporter::class)->importFile('tekstil');
        }
    }

    public function down(): void
    {
        // The class stays; before, live room plants had nowhere to go.
    }
};
