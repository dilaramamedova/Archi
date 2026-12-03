<?php

use App\Models\CatalogSlugRedirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ «Dam örtüyü və fasad» (02.12.2026, təkrar yoxlama) §3: long and broken slugs
 * («sendvic-panel-fasaddam-ortuyu» lost its «/») get short ones; old links answer 301.
 *
 * The client restructured the roofing group in the admin on 02.12.2026 (§2): class 143
 * «Dam örtüyü» became «Metal kirəmit» and 144 «Dam plankaları və komplektləşdiriciləri» —
 * their slugs were changed there, so the old links are recorded here (the rows already
 * carry the new slugs; rename() then only records the redirect). 144 keeps the client's
 * slug rather than the TZ's «dam-ortuyu-komplektlesdiricileri».
 */
return new class extends Migration
{
    public const CLASSES = [
        // Renamed in the admin on 02.12.2026
        'dam-ortuyu' => 'metal-kiremit',
        'dam-ortuyu-ucun-komplektlesdiriciler-su-novlari-membranlar-fronton-lovheleri-karniz-cixintilari' => 'dam-plankalari-ve-komplektlesdiricileri',
        // §3
        'eridilerek-yapisdirilan-rulon-dam-ortuyu-yasti-dam' => 'rulon-dam-ortuyu',
        'ventilyasiyali-fasad-kompozit-paneller' => 'ventilyasiyali-fasad',
        'sendvic-panel-fasaddam-ortuyu' => 'sendvic-paneller',
        'fasadin-dekorativ-elementleri-karnizler-moldinqler-sutunlar-lepka' => 'fasad-dekor-elementleri',
    ];

    public function up(): void
    {
        foreach (self::CLASSES as $old => $new) {
            CatalogSlugRedirect::rename(CatalogSlugRedirect::CLASS_, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (array_slice(self::CLASSES, 2, null, true) as $old => $new) {
            DB::table('sub_categories')->where('slug', $new)->update(['slug' => $old]);
        }
        DB::table('catalog_slug_redirects')->whereIn('old_slug', array_keys(self::CLASSES))->delete();
    }
};
