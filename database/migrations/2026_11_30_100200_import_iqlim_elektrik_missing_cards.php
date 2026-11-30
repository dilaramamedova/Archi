<?php

use App\Models\Category;
use App\Services\ProductCard\CardImporter;
use Illuminate\Database\Migrations\Migration;

/**
 * TZ İqlim §1 and TZ Elektrik §1 (30.11.2026): cards for the classes that still had
 * the plain form — İqlim H16_1–H18_2 (pipes, tanks, accessories, manifolds, ducts,
 * dampers, filters, chillers, industrial humidifiers) and Elektrik E05_01–E05_09
 * («Güc elektrik sistemləri»). Runs after the slug renames: both files use the new
 * slugs. Names are the ones edited in the admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'istilik-ventilyasiya-ve-kondisionerlesdirme' => 'iqlim',
            'elektrik-isiqlandirma-zeif-cereyan-sistemleri-ve-agilli-ev' => 'elektrik',
        ] as $section => $file) {
            // A fresh database has no catalog tree yet — ProductCardSeeder imports later.
            if (Category::query()->where('slug', $section)->whereNull('parent_id')->exists()) {
                app(CardImporter::class)->importFile($file);
            }
        }
    }

    public function down(): void
    {
        // Cards are not unimported; before, these classes had the plain form.
    }
};
