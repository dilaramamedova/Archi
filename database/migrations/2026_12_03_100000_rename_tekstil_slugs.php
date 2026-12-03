<?php

use App\Models\CatalogSlugRedirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ Tekstil 02.12.2026 §5: classes of «Tekstil, pərdələr, günəşdən qorunma və interyer
 * dekoru» whose slugs are left over from old names get the client's proposed ones, and the
 * short singular ones become plural («yorgan» → «yorganlar»). Old links answer 301; the
 * closed classes 204 and 219 keep pointing at 212 and 218 (CatalogSlugRedirect::rename
 * updates card_settings.merged_into). tekstil.php uses the new slugs from now on.
 */
return new class extends Migration
{
    public const CLASSES = [
        'perdelik-uzluk-parca' => 'perde-parcalari',
        'hazir-perdeler' => 'perdeler-ve-tuller',
        'jaluzler-ufuqi-saquli' => 'ufuqi-jaluzler',
        'karnizler-o-cumleden-motorlasdirilmis' => 'mexaniki-perde-karnizleri',
        'karnizler-ucun-kronsteynler-ve-berkidiciler' => 'perde-asilma-ve-montaj-hisseleri',
        'dekorativ-guzgu-interyer' => 'dekorativ-guzguler',
        'resm-poster-divar-pannosu' => 'resmler-posterler-ve-pannolar',
        'heykelcikler-ve-suvenirler' => 'dekorativ-fiqurlar-ve-esyalar',
        'xalca-dekorativ-ededli' => 'xalcalar-ve-xalca-yollari',
        'yataq-desti-ve-yataq-otagi-tekstili' => 'yataq-destleri',
        'yastiq-yatmaq-ucun' => 'yuxu-yastiqlari',
        'dosek-qoruyucusu-qoruyucu-uzluk' => 'dosek-qoruyuculari-ve-topperler',
        'vanna-otagi-ucun-ayaqalti' => 'hamam-xalcalari',
        'sufre-ve-metbex-tekstili' => 'sufreler-ve-masa-tekstili',
        // «Qısa və tək halda olan slug-lar da cəm formasına keçirilə bilər»
        'yorgan' => 'yorganlar',
        'desmal' => 'desmallar',
        'divar-saati' => 'divar-saatlari',
        'dekorativ-vaza' => 'vazalar',
        // Renamed in the admin on 02.12.2026 — the old link still answers.
        'dekorativ-dibcek-qablari' => 'interyer-dibcekleri-ve-kaspolar',
    ];

    public function up(): void
    {
        foreach (self::CLASSES as $old => $new) {
            CatalogSlugRedirect::rename(CatalogSlugRedirect::CLASS_, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (self::CLASSES as $old => $new) {
            DB::table('sub_categories')->where('slug', $new)->update(['slug' => $old]);
        }
        DB::table('catalog_slug_redirects')->whereIn('old_slug', array_keys(self::CLASSES))->delete();
    }
};
