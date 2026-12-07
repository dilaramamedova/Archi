<?php

use App\Enums\SpecialistCategory;
use App\Models\SpecialistSpecialty;
use App\Models\SubCategory;
use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;

/**
 * TZ «Tamamlayıcı məhsullar» (04.12.2026):
 * - the copy of the «Unutma, bunu da al» block and of the «Mebel şirkətləri» kind;
 * - §4 the «Mebel şirkəti» specialty (category furniture_company) — a company-type profile
 *   with its own details block (production, made to order, furniture types);
 * - §4 the made-to-order furniture classes (164, 521, 165, 518, 186, 193, 525, 526, 155 on
 *   prod, matched by slug) show «Sifarişlə hazırlayan mebel şirkətləri» instead of fitters.
 */
return new class extends Migration
{
    public const FURNITURE_CLASSES = [
        'metbex-destleri', 'metbex-modullari', 'qarderob-sistemleri', 'skaflar', 'surusen-qapili-skaf',
        'resepsn-ve-bar-pistaxtalari', 'ticaret-vitrinleri-ve-pistaxtalari', 'kommersiya-mebeli', 'mebel-tezgahlari',
    ];

    public function up(): void
    {
        foreach (require database_path('seeders/data/complements_translations.php') as $group => $items) {
            foreach ($items as $key => $value) {
                Translation::updateOrCreate(['group' => $group, 'key' => $key], ['value' => $value]);
            }
        }
        Translation::clearCache();

        $company = SpecialistSpecialty::query()->where('category', SpecialistCategory::Company->value)->orderBy('sort_order')->first();
        $specialty = SpecialistSpecialty::query()->firstOrCreate(['slug' => 'mebel-sirketi'], [
            'name' => ['az' => 'Mebel şirkəti', 'ru' => 'Мебельная компания', 'en' => 'Furniture company'],
            'category' => SpecialistCategory::FurnitureCompany,
            'is_active' => true,
            'sort_order' => ($company?->sort_order ?? 90) + 1,
        ]);

        SubCategory::query()->whereIn('slug', self::FURNITURE_CLASSES)->update(['specialist_specialty_id' => $specialty->id]);
    }

    public function down(): void
    {
        SubCategory::query()->whereIn('slug', self::FURNITURE_CLASSES)->update(['specialist_specialty_id' => null]);
    }
};
