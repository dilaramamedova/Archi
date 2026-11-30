<?php

use App\Models\CatalogSlugRedirect;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ İqlim §2 and TZ Elektrik §4 (30.11.2026): slugs left over from old names or
 * transliterated from Russian get the client's proposed ones; the old ones answer 301
 * (catalog_slug_redirects) and the card importer still finds a tree built with them.
 * The card files use the new slugs from now on.
 */
return new class extends Migration
{
    public const GROUPS = [
        'radiatorlar-konvektorlar-ve-isti-doseme' => 'isitme',
        'istilik-ucun-borular-armatur-ve-nasos-avadanligi' => 'borular-armatur-ve-kollektorlar',
        'ventilyasiya-avadanligi' => 'havalandirma',
    ];

    public const CLASSES = [
        // İstilik, ventilyasiya və kondisionerləşdirmə
        'qazan' => 'qaz-isitme-qazanlari',
        'istilik-radiatoru' => 'isitme-radiatorlari',
        'isti-doseme' => 'elektrik-isti-doseme-matlari',
        'termorequlyatorlar-ve-kontrollerler' => 'termostatlar-ve-temperatur-tenzimleyicileri',
        'ventilyatorlar-ve-ventilyasiya-qurgulari' => 'sorucu-ventilyatorlar',
        'barmaqliqlar-diffuzorlar-hava-qebuledicileri' => 'havalandirma-barmaqliqlari',
        'anemostatlar' => 'diffuzorlar-ve-anemostatlar',
        'kondisioner-split-sistem-multi-split-vrf' => 'divar-tipli-split-kondisionerler',
        'istilik-nasosu' => 'isitme-ucun-istilik-nasoslari',
        'vrfvrv-sistemi-xarici-blok' => 'multisplit-ve-vrf-xarici-bloklari',
        'fankoyl' => 'fankoyllar',
        // «118-ci sinfin slug-ı da çox uzundur»
        'istilik-sistemi-ucun-komplektlesdiriciler-havacixaricilar-baglayici-armatur-termo-basliqlar-manometrler-kronsteynler' => 'istilik-sistemi-ucun-komplektlesdiriciler',
        // Elektrik, işıqlandırma, zəif cərəyan sistemləri və ağıllı ev
        'rozetkalar-ve-acarlar' => 'elektrik-rozetkalari',
        'isiqlandirma-cihazi-led-iceriqurasdirilanustequrasdirilantrek' => 'tavan-isiqlandiricilari',
        'agilli-ev-sistemi' => 'agilli-ev-kontrollerleri-ve-sluzleri',
        'videomusahide-cctv' => 'musahide-kameralari',
        'domofon-sistemi-sks-siqnalizasiya' => 'domofonlar',
        'montaj-komponentleri-podrozetnikler-klemmnikler-gofra-krablar' => 'montaj-komponentleri',
        'uzo-diferensial-avtomat' => 'diferensial-qoruyucu-acarlar',
        'ibp-fasilesiz-enerji-techizati-menbeyi' => 'fasilesiz-enerji-techizati-menbeyi-ups',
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
        foreach (self::GROUPS as $old => $new) {
            DB::table('categories')->where('slug', $new)->whereNotNull('parent_id')->update(['slug' => $old]);
        }
        foreach (self::CLASSES as $old => $new) {
            DB::table('sub_categories')->where('slug', $new)->update(['slug' => $old]);
        }
        DB::table('catalog_slug_redirects')->whereIn('old_slug', array_merge(array_keys(self::GROUPS), array_keys(self::CLASSES)))->delete();
    }
};
