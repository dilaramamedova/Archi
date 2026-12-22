<?php

use App\Enums\SpecialistCategory;
use App\Jobs\RefreshProductSearchContext;
use App\Models\Attribute;
use App\Models\AttributeOption;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\SubCategory;
use App\Models\Translation;
use App\Services\ProductCard\CardImporter;
use App\Support\MaterialCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TZ «Kataloq — yekun» (16.12.2026), the data half:
 * - §6 / §7 / §9 copy (yekun_translations.php) and the m³ / ton unit names;
 * - §4 five new specialties, bound to the new classes that have none yet;
 * - §5 where the switched-off classes' old links go (their products move to a class target);
 * - §8 the shared material dictionary: the eight material attributes replace the old
 *   «Material» fields of their classes, the stored answers move over;
 * - §10 search synonyms (yekun_synonyms.php) on the search_synonyms table.
 *
 * Everything is matched by slug — ids differ between environments — and nothing the
 * admin set is overwritten: a class that already has a specialty or a redirect keeps it.
 */
return new class extends Migration
{
    /** §4: slug => [az, ru, en, the groups / classes it serves]. */
    private const SPECIALTIES = [
        'kamin-ustasi' => ['Kamin ustası', 'Мастер по каминам', 'Fireplace installer', ['group:kaminler-sobalar-ve-baca-sistemleri']],
        'qaz-ustasi' => ['Qaz ustası', 'Газовщик', 'Gas fitter', ['group:qaz-techizati']],
        'sauna-ustasi' => ['Sauna ustası', 'Мастер по саунам', 'Sauna builder', ['group:sauna-hamam-ve-spa']],
        'gunes-paneli-qurasdiricisi' => ['Günəş paneli quraşdırıcısı', 'Монтажник солнечных панелей', 'Solar panel installer', ['group:gunes-enerjisi']],
        'pilleken-ve-meheccer-ustasi' => ['Pilləkən və məhəccər ustası', 'Мастер по лестницам и перилам', 'Stairs and railings installer', ['group:pillekenler-ve-meheccerler']],
        // Existing specialties, for the new classes of their trade.
        'santexnik' => [null, null, null, ['group:su-techizati-ve-su-temizleme', 'pisuarlar']],
        'elektrik-ustasi' => [null, null, null, ['elektromobil-sarj-stansiyalari', 'torpaqlama-ve-ildirimoturme', 'elektrik-saygaclari']],
    ];

    /**
     * §5: switched-off class => its target: a class slug, or `group:<slug>`. 157 / 158 /
     * 9 / 42 («ana qrup səhifəsi») need none — a class with no target goes to its live
     * group or section already. 238 goes to its pool group (436–439 are its classes).
     */
    private const REDIRECTS = [
        'desmal-qurudan' => 'desmalqurudanlar',
        'terras-lovhesi-dpk' => 'terras-lovheleri',
        'seki-pliteleri-ve-tamet' => 'tamet-ve-seki-pliteleri',
        'xalca-plitesi' => 'kovrolin',
        'bag-masalari-ve-oturacaqlari' => 'bag-masalari-ve-stullari',
        'sezlonqlar-ve-bag-mebel-destleri' => 'sezlonqlar',
        'pencere-aksesuarlari-rolletler-jaluzler-rulon-perdeler' => 'qoruyucu-rolletler',
        'hovuzlar-ve-su-obyektleri-ucun-avadanliq' => 'group:hovuzlar-ve-fevvareler',
        'dekorativ-isiqlandirma-cihazi-masa-lampasidoseme-lampasidivar-lampasi' => 'divar-isiqlandiricilari-ve-bralar',
        'interyer-dekoru-panno-guzguler-vazalar-isiq-dekoru' => 'dekorativ-guzguler',
        'montajplite-yapisqani' => 'divar-kagizi-yapisqani',
        'hermetik' => 'hermetikler',
        'surusen-qapili-skaf' => 'skaflar',
        'carpayiyani-tumba' => 'komodlar-ve-tumbalar',
        'bar-stulu' => 'stullar-ve-taburetler',
    ];

    /** Card files with a material field (§8), imported in protected mode. */
    private const MATERIAL_FILES = ['mebel_furnitura', 'santexnika', 'qapi'];

    public function up(): void
    {
        $this->copy();
        $this->specialties();
        $this->redirects();
        $this->materials();
        $this->optionText();
        $this->synonyms();
    }

    /**
     * §8: Azerbaijani option texts typed with Cyrillic letters («МДФ», «ПВХ», «30х30 см»)
     * and ones starting with a small letter («ağac» → «Ağac»). Only `az` changes.
     */
    private function optionText(): void
    {
        $words = ['ЛДСП' => 'LDSP', 'ДСП' => 'DSP', 'МДФ' => 'MDF', 'ХДФ' => 'HDF', 'ПВХ' => 'PVC', 'ОСП' => 'OSB', 'см' => 'sm', 'мм' => 'mm'];
        // Letters that look the same in both alphabets.
        $lookalike = ['А' => 'A', 'В' => 'B', 'Е' => 'E', 'К' => 'K', 'М' => 'M', 'Н' => 'H', 'О' => 'O', 'Р' => 'P', 'С' => 'C', 'Т' => 'T', 'Х' => 'X',
            'а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'у' => 'y', 'х' => 'x', 'і' => 'i',
            // …and the rest, transliterated («ДПK» → «DPK», «4 м» → «4 m»).
            'Б' => 'B', 'Г' => 'Q', 'Д' => 'D', 'Ж' => 'J', 'З' => 'Z', 'И' => 'İ', 'Й' => 'Y', 'Л' => 'L', 'П' => 'P', 'У' => 'U', 'Ф' => 'F',
            'Ц' => 'Ts', 'Ч' => 'Ç', 'Ш' => 'Ş', 'Щ' => 'Ş', 'Ы' => 'I', 'Э' => 'E', 'Ю' => 'Yu', 'Я' => 'Ya',
            'б' => 'b', 'в' => 'v', 'г' => 'q', 'д' => 'd', 'ж' => 'j', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'п' => 'p', 'т' => 't', 'ф' => 'f', 'ц' => 'ts', 'ч' => 'ç', 'ш' => 'ş', 'щ' => 'ş', 'ы' => 'ı', 'ь' => '', 'ъ' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'ё' => 'yo'];

        DB::table('attribute_options')->orderBy('id')->chunkById(500, function ($rows) use ($words, $lookalike): void {
            foreach ($rows as $row) {
                $value = json_decode((string) $row->value, true);
                $az = is_array($value) ? ($value['az'] ?? null) : null;
                if (! is_string($az) || $az === '') {
                    continue;
                }
                $fixed = $az;
                if (preg_match('/\p{Cyrillic}/u', $fixed)) {
                    $fixed = preg_replace('/(?<=\d)\s*[хХ]\s*(?=\d)/u', '×', $fixed);
                    foreach ($words as $from => $to) {
                        $fixed = preg_replace('/(?<!\p{L})'.$from.'(?!\p{L})/u', $to, $fixed);
                    }
                    $fixed = strtr($fixed, $lookalike);
                }
                // «ağac» → «Ağac»; a short unit-like start («mm», «m²») stays.
                if (preg_match('/^(\p{Ll})(\p{L}{2,})/u', $fixed, $m)) {
                    $first = $m[1] === 'i' ? 'İ' : mb_strtoupper($m[1]);
                    $fixed = $first.mb_substr($fixed, 1);
                }
                if ($fixed !== $az) {
                    $value['az'] = $fixed;
                    DB::table('attribute_options')->where('id', $row->id)->update(['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]);
                }
            }
        });
    }

    private function copy(): void
    {
        foreach (require database_path('seeders/data/yekun_translations.php') as $group => $items) {
            foreach ($items as $key => $value) {
                Translation::updateOrCreate(['group' => $group, 'key' => $key], ['value' => $value]);
            }
        }
        $cards = require database_path('seeders/data/product_card_translations.php');
        foreach (['pricing.units.m3', 'pricing.units.ton'] as $key) {
            foreach ($cards as $group => $items) {
                if (isset($items[$key])) {
                    Translation::updateOrCreate(['group' => $group, 'key' => $key], ['value' => $items[$key]]);
                }
            }
        }
        Translation::clearCache();
    }

    private function specialties(): void
    {
        $sort = (int) DB::table('specialist_specialties')->max('sort_order');

        foreach (self::SPECIALTIES as $slug => [$az, $ru, $en, $targets]) {
            $id = DB::table('specialist_specialties')->where('slug', $slug)->value('id');
            if (! $id && $az !== null) {
                $id = DB::table('specialist_specialties')->insertGetId([
                    'name' => json_encode(compact('az', 'ru', 'en'), JSON_UNESCAPED_UNICODE),
                    'slug' => $slug,
                    'category' => SpecialistCategory::Master->value,
                    'is_active' => true,
                    'sort_order' => ++$sort,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            if (! $id) {
                continue;
            }

            foreach ($targets as $target) {
                $query = SubCategory::query()->whereNull('specialist_specialty_id');
                if (str_starts_with($target, 'group:')) {
                    $group = Category::query()->whereNotNull('parent_id')->where('slug', substr($target, 6))->value('id');
                    if (! $group) {
                        continue;
                    }
                    $query->where('category_id', $group);
                } else {
                    $query->where('slug', $target);
                }
                $query->update(['specialist_specialty_id' => $id]);
            }
        }
    }

    private function redirects(): void
    {
        foreach (self::REDIRECTS as $from => $to) {
            // The TZ's table is the admin's own decision, so it replaces an earlier target.
            $class = SubCategory::query()->where('slug', $from)->first();
            if (! $class) {
                continue;
            }

            [$type, $slug] = str_starts_with($to, 'group:') ? ['group', substr($to, 6)] : ['class', $to];
            $exists = $type === 'group'
                ? Category::query()->whereNotNull('parent_id')->where('slug', $slug)->exists()
                : SubCategory::query()->where('slug', $slug)->exists();
            if (! $exists) {
                continue;
            }

            $class->setRedirectTarget($type, $slug);
            $class->save();
            $class->moveProductsToRedirectTarget();
        }
    }

    private function materials(): void
    {
        $importer = app(CardImporter::class);

        // The attributes outside a card file (the plain backsplash class, the future slab class).
        foreach (['onluk-materiali', 'slab-materiali'] as $slug) {
            $importer->protect()->ensureAttribute(MaterialCatalog::field($slug));
        }

        // The card classes get their new field from the files; cards imported before
        // protected mode take the file as their baseline, so only the material fields are new.
        $importer->protect()->fresh(MaterialCatalog::attributeSlugs());
        foreach (self::MATERIAL_FILES as $file) {
            try {
                $importer->importFile($file);
            } catch (RuntimeException) {
                // A database without that section (a test run): nothing to give a field to.
            }
        }
        $importer->fresh([])->protect(false);

        foreach (MaterialCatalog::ATTRIBUTES as $slug => [$classSlug, , $map]) {
            $class = $classSlug ? SubCategory::query()->where('slug', $classSlug)->first() : null;
            $new = Attribute::query()->where('slug', $slug)->first();
            if (! $class || ! $new) {
                continue;
            }

            // The class's old «Material» field: any other material-named attribute on it.
            $old = DB::table('attribute_sub_category as p')
                ->join('attributes as a', 'a.id', '=', 'p.attribute_id')
                ->where('p.sub_category_id', $class->id)
                ->where('a.id', '!=', $new->id)
                ->whereNotIn('a.slug', MaterialCatalog::attributeSlugs())
                ->where(fn ($q) => $q->where('a.slug', 'like', '%material%')->orWhere('a.name->az', 'Material'))
                ->select('p.*')
                ->get();

            // A plain class (the backsplash) gets the new field in the old one's place.
            if (! DB::table('attribute_sub_category')->where('sub_category_id', $class->id)->where('attribute_id', $new->id)->exists()) {
                $row = $old->first();
                $class->attributes()->attach($new->id, [
                    'is_required' => (bool) ($row->is_required ?? false),
                    'is_filterable' => (bool) ($row->is_filterable ?? true),
                    'filter_priority' => $row->filter_priority ?? 'top',
                    'sort_order' => (int) ($row->sort_order ?? 1),
                ]);
            }

            $options = AttributeOption::query()->where('attribute_id', $new->id)->pluck('id', 'slug');
            foreach ($old as $row) {
                $oldOptions = AttributeOption::query()->where('attribute_id', $row->attribute_id)->pluck('slug', 'id');
                $values = ProductAttributeValue::query()
                    ->where('attribute_id', $row->attribute_id)
                    ->whereIn('product_id', Product::query()->where('sub_category_id', $class->id)->select('id'))
                    ->get();
                foreach ($values as $value) {
                    $oldSlug = $oldOptions[$value->attribute_option_id] ?? null;
                    $target = $map[$oldSlug] ?? $oldSlug;
                    $optionId = $options[$target] ?? $options['diger'] ?? null;
                    $exists = ProductAttributeValue::query()->where('product_id', $value->product_id)->where('attribute_id', $new->id)->exists();
                    if ($exists || ! $optionId) {
                        continue;
                    }
                    // «Digər»: an old answer the dictionary has no entry for keeps its name.
                    $text = $value->value_text;
                    if ($text === null && ! isset($options[$target]) && $value->attribute_option_id) {
                        $text = AttributeOption::query()->find($value->attribute_option_id)?->getTranslation('value', 'az', false);
                    }
                    $value->forceFill(['attribute_id' => $new->id, 'attribute_option_id' => $optionId, 'value_text' => $text])->save();
                }

                $class->attributes()->detach($row->attribute_id);
            }

            // The protected-import record: the old field is gone for good.
            $settings = $class->fresh()->card_settings ?? [];
            if (isset($settings['imported'])) {
                foreach ($old as $row) {
                    unset($settings['imported'][Attribute::query()->whereKey($row->attribute_id)->value('slug')]);
                }
                $class->forceFill(['card_settings' => $settings])->save();
            }
        }
    }

    private function synonyms(): void
    {
        $data = require database_path('seeders/data/yekun_synonyms.php');
        $touched = [];

        foreach ($data['classes'] as $target => $phrases) {
            $ids = match (true) {
                str_starts_with($target, 'group:') => SubCategory::query()->where('is_active', true)
                    ->whereIn('category_id', Category::query()->whereNotNull('parent_id')->where('slug', substr($target, 6))->select('id'))->pluck('id'),
                str_starts_with($target, 'section:') => SubCategory::query()->where('is_active', true)
                    ->whereIn('category_id', Category::query()->whereIn('parent_id', Category::query()->whereNull('parent_id')->where('slug', substr($target, 8))->select('id'))->select('id'))->pluck('id'),
                default => SubCategory::query()->where('slug', $target)->pluck('id'),
            };

            foreach ($ids as $id) {
                $touched[$id] = true;
                foreach ($phrases as $phrase) {
                    $locale = preg_match('/\p{Cyrillic}/u', $phrase) ? 'ru' : 'az';
                    DB::table('search_synonyms')->insertOrIgnore([
                        'sub_category_id' => $id,
                        'phrase' => mb_strtolower($phrase),
                        'locale' => $locale,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        // The phrases are denormalized onto the classes' products (products.search_context).
        foreach (array_keys($touched) as $id) {
            RefreshProductSearchContext::dispatch('sub_category_id', $id);
        }
    }

    public function down(): void
    {
        // Data only; the admin owns these rows from here on.
    }
};
