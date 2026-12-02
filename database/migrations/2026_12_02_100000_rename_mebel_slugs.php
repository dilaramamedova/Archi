<?php

use App\Models\CatalogSlugRedirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ Mebel 02.12.2026 §6: groups and classes of «Mebel, komplektləşdiricilər, furnitura və
 * mexanizmlər» whose slugs are left over from old names get slugs made from their current
 * names. Old links answer 301 (catalog_slug_redirects), a merged class's
 * card_settings.merged_into follows the rename (CatalogSlugRedirect::rename), and the card
 * files (mebel.php, mebel_furnitura.php) use the new slugs from now on.
 */
return new class extends Migration
{
    public const GROUPS = [
        'dosekler-ve-yataq-levazimatlari' => 'carpayilar-ve-dosekler',
        'hazir-metbexler-ve-saxlama-sistemleri' => 'metbex-mebeli',
        'metbexler-ve-iceriqurasdirilan-texnika' => 'metbex-texnikasi-ve-moykalar',
        'dehliz-ve-qarderob-otaqlari' => 'dehliz-mebeli',
    ];

    public const CLASSES = [
        // The client's list
        'divan-yumsaq-mebel' => 'divanlar',
        'metbex-mebel-desti-hazir-hell' => 'metbex-destleri',
        'metbex-ve-mebel-fasadlari' => 'hazir-mebel-fasadlari',
        'masaustu-pliteler' => 'mebel-tezgahlari',
        'mebel-dayaqlari-ve-berkitme-elementleri' => 'mebel-ayaqlari-ve-dayaqlari',
        'metbex-adasi-bar-stendi' => 'metbex-adalari',
        'ayaqqabi-tumbasi-dehliz-pufu' => 'ayaqqabi-dolablari',
        'guzgu-vanna-otagi-ucun-guzgulu-skaf' => 'hamam-dolablari',
        'carpayi-esasi-ortopedik' => 'carpayi-bazalari',
        // «Eyni problem bu siniflərdə də var» — slugs from the current az names
        'qarderob-sistemi-saxlama-sistemi' => 'qarderob-sistemleri',
        'stellaj-kitab-skafi' => 'stellajlar',
        'ref-tutacaqlari' => 'mebel-asqilari-ve-ref-tutacaqlari',
        'kreslo' => 'interyer-kreslolari-ve-reklaynerler',
        'komod' => 'komodlar-ve-tumbalar',
        'yemek-masasi' => 'yemek-masalari',
        'stul' => 'stullar-ve-taburetler',
        'usaq-skafi-penal' => 'usaq-saxlama-mebeli-ve-destleri',
        'ofis-skafi-stellaj-tumba' => 'ofis-saxlama-mebeli',
        'resepsion-stendi' => 'resepsn-ve-bar-pistaxtalari',
    ];

    /** The closed, empty old group 74 holds the slug group 78 takes over. */
    public const ARCHIVED_GROUP = ['metbex-texnikasi-ve-moykalar' => 'metbex-texnikasi-ve-moykalar-kohne'];

    public function up(): void
    {
        foreach (self::ARCHIVED_GROUP as $slug => $archived) {
            DB::table('categories')->where('slug', $slug)->whereNotNull('parent_id')->where('is_active', false)
                ->update(['slug' => $archived]);
        }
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
        foreach (self::ARCHIVED_GROUP as $slug => $archived) {
            DB::table('categories')->where('slug', $archived)->update(['slug' => $slug]);
        }
        DB::table('catalog_slug_redirects')->whereIn('old_slug', array_merge(array_keys(self::GROUPS), array_keys(self::CLASSES)))->delete();
    }
};
