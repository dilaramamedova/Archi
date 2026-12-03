<?php

use App\Models\CatalogSlugRedirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ Landşaft 02.12.2026 §4: groups and classes of «Landşaft və abadlaşdırma» whose slugs
 * are left over from old names (226 even carried an internal note, «bölmə 2, döşəmələrə
 * baxın») get the client's proposed slugs, the five more the TZ lists get slugs made from
 * their current names. Old links answer 301; merged classes (bag-kosku, golmece…,
 * seki-ucun-tebii-das…) follow via card_settings.merged_into. landsaft.php uses the new
 * slugs from now on.
 */
return new class extends Migration
{
    public const GROUPS = [
        'seki-salinmasi-ve-ortukler' => 'bag-yollari-ve-meydanca-ortukleri',
        'maf-bag-koskleri-ve-aciq-hava-metbexi' => 'cardaqlar-perqolalar-ve-bag-cetirleri',
        'yasillasdirma-ve-suvarma' => 'qazonlar-ve-bitkiler',
        'su-obyektleri' => 'hovuzlar-ve-fevvareler',
    ];

    public const CLASSES = [
        'terras-lovhesi-bolme-2-dosemelere-baxin' => 'terras-lovheleri',
        'seki-dasi-seki-plitesi' => 'tamet-ve-seki-pliteleri',
        'rezin-ortuk-usaqidman-meydancalari-ucun' => 'rezin-meydanca-ortukleri',
        'munbit-torpaq-ve-malc' => 'torpaqlar-ve-substratlar',
        'hasarlar-ve-darvazalar' => 'hasar-panelleri-ve-torlari',
        'perqolalar-ve-maf-kicik-memarliq-formalari' => 'cardaqlar-ve-perqolalar',
        'bitkiler-ve-qazon' => 'agaclar-ve-kollar',
        'avtomatik-suvarma' => 'suvarma-taymerleri-ve-kontrollerleri',
        'kuce-mebeli' => 'bag-divanlari-kreslolari-ve-skamyalari',
        'barbeku-zonasi-aciq-hava-metbexi' => 'manqallar-ve-qriller',
        // «Eyni problem bu siniflərdə də var» — slugs from the current az names
        'bordurler' => 'bag-ve-seki-bordurleri',
        'hovuz-kasasi' => 'hazir-hovuzlar',
        'bag-yellenceyi-patio' => 'hamaklar-ve-bag-yellencekleri',
        'darvazalar-ucun-avtomatika-oturucu-slaqbaum' => 'darvaza-avtomatikasi',
        'dekorativ-fevvare' => 'fevvareler-ve-dekorativ-su-kasalari',
    ];

    public function up(): void
    {
        foreach (self::GROUPS as $old => $new) {
            CatalogSlugRedirect::rename(CatalogSlugRedirect::GROUP, $old, $new);
        }
        foreach (self::CLASSES as $old => $new) {
            CatalogSlugRedirect::rename(CatalogSlugRedirect::CLASS_, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (self::CLASSES as $old => $new) {
            DB::table('sub_categories')->where('slug', $new)->update(['slug' => $old]);
        }
        foreach (self::GROUPS as $old => $new) {
            DB::table('categories')->where('slug', $new)->whereNotNull('parent_id')->update(['slug' => $old]);
        }
        DB::table('catalog_slug_redirects')->whereIn('old_slug', array_merge(array_keys(self::GROUPS), array_keys(self::CLASSES)))->delete();
    }
};
