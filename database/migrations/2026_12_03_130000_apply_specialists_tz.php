<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ «Mütəxəssislər» (30.11.2026): the copy for the new service units, the card price with
 * its unit, the «Top» badges per kind, the non-overlapping experience chips and the
 * per-type title; «Memar» instead of «Arxitektor» (translations and the header menu); the
 * footer's «Pulsuz konsultasiya» opens the consultation form (/#lead) instead of the
 * specialist list.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (require database_path('seeders/data/specialists_tz_translations.php') as $group => $items) {
            foreach ($items as $key => $value) {
                Translation::updateOrCreate(['group' => $group, 'key' => $key], ['value' => $value]);
            }
        }
        Translation::clearCache();

        foreach (DB::table('menu_items')->select(['id', 'label', 'url'])->get() as $item) {
            $label = json_decode((string) $item->label, true);
            if (! is_array($label)) {
                continue;
            }
            $changes = [];
            if (($label['az'] ?? null) === 'Arxitektorlar') {
                $label['az'] = 'Memarlar';
                $changes['label'] = json_encode($label, JSON_UNESCAPED_UNICODE);
            }
            if (($label['az'] ?? null) === 'Pulsuz konsultasiya' && $item->url === '/specialists') {
                $changes['url'] = '/#lead';
            }
            if ($changes) {
                DB::table('menu_items')->where('id', $item->id)->update($changes);
            }
        }
        // The header / footer menus are cached (MenuItem events bump it; a raw update does not).
        \App\Support\VersionedCache::bump(\App\Support\VersionedCache::CHROME);
    }

    public function down(): void
    {
        // Copy stays.
    }
};
