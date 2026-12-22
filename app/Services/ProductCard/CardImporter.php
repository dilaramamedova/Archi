<?php

declare(strict_types=1);

namespace App\Services\ProductCard;

use App\Enums\AttributeComplexity;
use App\Enums\AttributeFieldType;
use App\Models\Attribute;
use App\Models\AttributeOption;
use App\Models\CatalogSlugRedirect;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\SubCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Loads a section's product cards from database/seeders/data/product_cards/<file>.php
 * (format: docs/product-cards.md). Idempotent — run it again after editing the file.
 *
 * What it does, in order: makes sure the target group exists under the section;
 * moves each card class into it (creating classes the site does not have yet),
 * renames it, turns its card on and writes its fields; moves the "plain" classes in
 * without a card; folds merged classes into their target; closes groups left empty.
 * Products follow their class into the group. Values of attributes a card no longer
 * asks for are deleted — they belonged to the retired classifier.
 *
 * Protected mode (`protect()`, the default of `php artisan product-cards:import`;
 * TZ «Kataloq — yekun» §2) keeps what the admin changed: an existing group or class
 * keeps its name, group, activity, order and card switch; a field is added only when
 * the class never had it; a field is rewritten only when its row is still exactly what
 * the last import wrote (`card_settings.imported` holds a fingerprint per field);
 * existing options are not renamed or deleted. Every kept difference is reported
 * with «!», every addition with «+».
 */
final class CardImporter
{
    /** @var array<string, string> attribute slug → definition fingerprint */
    private array $seen = [];

    /** @var list<string> */
    private array $log = [];

    private bool $openSizes = false;

    private bool $protect = false;

    /** @var array<string, true> attributes whose admin differences were reported this run */
    private array $reported = [];

    /** @var list<string> attribute slugs whose answers `move_values` still has to fold over */
    private array $moving = [];

    /** @var list<string> fields new in the files since the last import (see fresh()) */
    private array $fresh = [];

    /** Keep admin changes: add what is new, report what differs (see the class doc). */
    public function protect(bool $protect = true): self
    {
        $this->protect = $protect;

        return $this;
    }

    /**
     * Fields added to the files since the cards were last imported. A card imported
     * before protected mode has no record of what was imported; the file as it is now
     * stands in for it, so a field missing from the class reads as «removed in admin» —
     * except these, which are added.
     *
     * @param  list<string>  $slugs
     */
    public function fresh(array $slugs): self
    {
        $this->fresh = $slugs;

        return $this;
    }

    /** @return list<string> */
    public function importFile(string $name): array
    {
        $path = database_path('seeders/data/product_cards/'.basename($name, '.php').'.php');

        if (! is_file($path)) {
            throw new RuntimeException("Card file not found: {$path}");
        }

        return $this->import(require $path);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function import(array $data): array
    {
        $this->seen = [];
        $this->log = [];
        $this->reported = [];
        // «Hazır ölçü və ya rəqəmlər»: every listed size of the file also takes a typed one.
        $this->openSizes = (bool) ($data['open_size_lists'] ?? false);
        $this->moving = array_keys($data['move_values'] ?? []);

        DB::transaction(function () use ($data): void {
            // A file covers one section, or several (`parts`, each with its own
            // `section` and `groups` — cards for classes spread over the catalog).
            foreach ($data['parts'] ?? [$data] as $part) {
                $this->section($part);
            }

            // 'old' => 'new', or 'old' => ['into' => 'new', 'set' => [attr => option]]:
            // the moved products get the old class as an answer of the new card.
            foreach ($data['merge'] ?? [] as $from => $into) {
                is_array($into)
                    ? $this->merge($from, $into['into'], $into['set'] ?? [])
                    : $this->merge($from, $into);
            }

            // Answers of attributes folded into one: 'old-attr' => 'new-attr'.
            foreach ($data['move_values'] ?? [] as $from => $into) {
                $this->moveValues($from, $into);
            }

            foreach ($data['retire_classes'] ?? [] as $slug) {
                $this->retireClass($slug);
            }

            foreach ($data['retire_groups'] ?? [] as $slug) {
                $this->retireGroup($slug);
            }

            // Classes an admin switched off: they keep their card and products but stay
            // off the site — a re-import of the file must not turn them back on.
            foreach ($data['hide_classes'] ?? [] as $slug) {
                $hidden = SubCategory::query()->where('slug', $slug)->first();
                if ($hidden) {
                    $hidden->forceFill(['is_active' => false])->save();
                    $this->log[] = "class {$slug}: hidden";
                }
            }

            // Groups the admin switched off (TZ «Kataloq — yekun» §0: 183).
            foreach ($data['hide_groups'] ?? [] as $slug) {
                $hidden = Category::query()->where('slug', $slug)->whereNotNull('parent_id')->first();
                if ($hidden) {
                    $hidden->forceFill(['is_active' => false])->save();
                    $this->log[] = "group {$slug}: hidden";
                }
            }
        });

        return $this->log;
    }

    private function section(array $data): void
    {
        $section = Category::query()->where('slug', $data['section'])->whereNull('parent_id')->first()
            ?? throw new RuntimeException("Section «{$data['section']}» not found");

        // One group (`group` + `classes` + `plain`) or several (`groups`, each
        // with its own classes and plain classes).
        $groups = $data['groups'] ?? [[
            ...$data['group'],
            'classes' => $data['classes'] ?? [],
            'plain' => $data['plain'] ?? [],
        ]];

        foreach (array_values($groups) as $i => $def) {
            // A file's own `sort_order` wins: two files may share one section
            // (mebel + mebel_furnitura) and must not both start at 0.
            $group = $this->group($section, $def + ['sort_order' => $i]);

            $sort = 1;
            foreach ($def['classes'] ?? [] as $slug => $class) {
                $this->cardClass($group, $slug, $class, $sort++);
            }

            foreach ($def['plain'] ?? [] as $slug) {
                $this->plainClass($group, $slug, $sort++);
            }
        }
    }

    private function group(Category $section, array $def): Category
    {
        $group = Category::query()->where('slug', $def['slug'])->first()
            ?? $this->renamed(CatalogSlugRedirect::GROUP, $def['slug']);

        if ($group && $this->protect) {
            $diff = array_filter([
                $group->parent_id !== $section->id ? 'section' : null,
                $group->getTranslation('name', 'az', false) !== ($def['name']['az'] ?? null) ? 'name «'.$group->getTranslation('name', 'az', false).'»' : null,
                ! $group->is_active ? 'off' : null,
            ]);
            $this->log[] = "group {$group->slug} #{$group->id}".($diff ? ' ! kept admin '.implode(', ', $diff) : '');

            return $group;
        }

        $group ??= new Category(['slug' => $def['slug']]);
        $created = ! $group->exists;
        $group->fill([
            'parent_id' => $section->id,
            'name' => $def['name'],
            'sort_order' => $def['sort_order'],
            'is_active' => true,
        ])->save();

        $this->log[] = ($created ? '+ ' : '')."group {$group->slug} #{$group->id}";

        return $group;
    }

    private function cardClass(Category $group, string $slug, array $def, int $sort): void
    {
        $class = $this->placeClass($group, $slug, $def['name'], $sort);
        // What the last import wrote, per field — survives the settings rewrite below.
        $imported = $class->card_settings['imported'] ?? null;
        // A class with no card yet (none imported, switch off) gets its first card in
        // full, even in protected mode: its old classifier fields are not admin work.
        $firstCard = ! $class->card_enabled && $imported === null;
        $protect = $this->protect && ! $firstCard;

        $class->forceFill([
            // Protected: an existing card keeps the admin's switch; a first card is on.
            'card_enabled' => $protect ? $class->card_enabled : true,
            'card_settings' => array_filter([
                'code' => $def['code'] ?? null,
                'sale' => $def['sale'] ?? CardSchema::SALE_AREA,
                'quote_when' => $def['quote_when'] ?? null,
                'units' => $def['units'] ?? null,
                'unit_when' => $def['unit_when'] ?? null,
                'on_order_when' => $def['on_order_when'] ?? null,
                'cut_unit' => $def['cut_unit'] ?? null,
                // TZ «Kataloq — yekun» §7: a digital product (house plans) — no stock, no delivery.
                'digital' => ($def['digital'] ?? false) ? true : null,
                // Stored only when it differs from the default (required).
                'country_required' => ($def['country_required'] ?? true) ? null : false,
                'imported' => $imported,
            ], fn ($v) => $v !== null),
        ])->save();

        $pivot = [];
        $fileHashes = [];
        foreach (array_values($def['fields']) as $i => $field) {
            $attribute = $this->attribute($field);
            if ($this->openSizes && $field['type'] === 'size' && ! empty($field['presets'])) {
                $field['rules'] = ['open' => true] + ($field['rules'] ?? []);
            }
            $pivot[$attribute->id] = [
                'is_required' => (bool) ($field['required'] ?? false),
                'is_filterable' => (bool) ($field['filter'] ?? false),
                // A card filter is open on the class page; 'filter' => 'secondary' folds it.
                'filter_priority' => ($field['filter'] ?? false) ? (is_string($field['filter']) ? $field['filter'] : 'top') : null,
                'unit' => $field['unit'] ?? null,
                'sort_order' => ($i + 1) * 10,
                // Arrays, not JSON: the pivot model (SubCategoryAttribute) casts them.
                'hint' => $field['hint'] ?? null,
                'presets' => isset($field['presets']) ? array_values($field['presets']) : null,
                'visible_when' => $field['when'] ?? null,
                'rules' => ! empty($field['rules']) ? $field['rules'] : null,
                'maps_to' => $field['maps_to'] ?? null,
            ];
            $fileHashes[$field['slug']] = self::fingerprint($pivot[$attribute->id]);
        }

        if ($protect && $imported === null) {
            // No record of the last import (a card from before protected mode): the file
            // as it is now stands in for it, minus the fields new since then.
            $imported = array_diff_key($fileHashes, array_flip($this->fresh));
        }

        if ($protect) {
            $this->protectedFields($class, $slug, $def, $pivot, $imported);

            return;
        }
        if ($firstCard && $this->protect) {
            $this->log[] = "  + card {$slug}: first card";
        }

        // sync() keeps exactly the card's attributes on the class — the retired
        // classifier rows go.
        $class->attributes()->sync($pivot);
        $this->remember($class, array_map(fn (array $row) => self::fingerprint($row), $pivot));

        // Stored values of attributes the card does not ask for are the old
        // classifier's; nothing renders or validates them any more.
        $removed = ProductAttributeValue::query()
            ->whereIn('product_id', Product::query()->where('sub_category_id', $class->id)->select('id'))
            ->whereNotIn('attribute_id', array_keys($pivot))
            // …except answers that move_values folds into a new attribute below.
            ->whereNotIn('attribute_id', Attribute::query()->whereIn('slug', $this->moving)->select('id'))
            ->delete();

        $this->log[] = sprintf('card %s %s #%d — %d fields%s', $def['code'] ?? '', $slug, $class->id, count($pivot), $removed ? ", {$removed} old values removed" : '');
    }

    /**
     * Protected field sync: add fields the class never had, rewrite a field only while
     * its row is what the last import wrote, keep (and report) everything the admin
     * changed, removed or added. No answers are deleted.
     *
     * @param  array<int, array<string, mixed>>  $pivot  attribute id => file row
     * @param  array<string, string>|null  $imported  field slug => fingerprint of the last import
     */
    private function protectedFields(SubCategory $class, string $slug, array $def, array $pivot, ?array $imported): void
    {
        $existing = DB::table('attribute_sub_category')->where('sub_category_id', $class->id)->get()->keyBy('attribute_id');
        $slugs = Attribute::query()->whereIn('id', [...array_keys($pivot), ...$existing->keys()->all()])->pluck('slug', 'id');
        $remember = [];
        $added = $updated = $kept = 0;

        foreach ($pivot as $attributeId => $row) {
            $field = $slugs[$attributeId];
            $fileHash = self::fingerprint($row);
            $last = $imported[$field] ?? null;

            if (! $existing->has($attributeId)) {
                if ($last !== null) {
                    $this->log[] = "  ! {$slug}: «{$field}» removed in admin — not added back";
                    $remember[$field] = $last;
                    $kept++;

                    continue;
                }
                $class->attributes()->attach($attributeId, $row);
                $this->log[] = "  + {$slug}: «{$field}»";
                $remember[$field] = $fileHash;
                $added++;

                continue;
            }

            $dbHash = self::fingerprint(self::stored($existing[$attributeId]));
            if ($dbHash === $fileHash) {
                $remember[$field] = $fileHash;

                continue;
            }

            if ($last !== null && $last === $dbHash) {
                $class->attributes()->updateExistingPivot($attributeId, $row);
                $this->log[] = "  ~ {$slug}: «{$field}» updated";
                $remember[$field] = $fileHash;
                $updated++;

                continue;
            }

            $this->log[] = "  ! {$slug}: «{$field}» changed in admin — kept";
            if ($last !== null) {
                $remember[$field] = $last;
            }
            $kept++;
        }

        foreach ($existing as $attributeId => $row) {
            if (isset($pivot[$attributeId])) {
                continue;
            }
            $field = $slugs[$attributeId] ?? (string) $attributeId;
            $last = $imported[$field] ?? null;
            if ($last !== null && $last === self::fingerprint(self::stored($row))) {
                // The file dropped a field the admin never touched.
                $class->attributes()->detach($attributeId);
                $this->log[] = "  - {$slug}: «{$field}»";

                continue;
            }
            $this->log[] = "  ! {$slug}: «{$field}» is not in the file — kept";
            $kept++;
        }

        $this->remember($class, $remember);
        $this->log[] = sprintf('card %s %s #%d — %d fields: %d added, %d updated, %d kept%s', $def['code'] ?? '', $slug, $class->id, count($pivot), $added, $updated, $kept, $class->card_enabled ? '' : ' (card off)');
    }

    /** @param array<string, string> $fingerprints attribute slug (or id) => fingerprint of the row as imported */
    private function remember(SubCategory $class, array $fingerprints): void
    {
        $bySlug = [];
        $ids = array_filter(array_keys($fingerprints), 'is_int');
        $slugs = $ids ? Attribute::query()->whereIn('id', $ids)->pluck('slug', 'id') : collect();
        foreach ($fingerprints as $key => $hash) {
            $bySlug[is_int($key) ? $slugs[$key] : $key] = $hash;
        }

        $settings = $class->card_settings ?? [];
        $settings['imported'] = $bySlug;
        $class->forceFill(['card_settings' => $settings])->save();
    }

    /** A pivot row as the importer writes it, read back from the table. */
    private static function stored(object $row): array
    {
        $json = fn ($v) => $v === null ? null : json_decode((string) $v, true);

        return [
            'is_required' => (bool) $row->is_required,
            'is_filterable' => (bool) $row->is_filterable,
            'filter_priority' => $row->filter_priority,
            'unit' => $row->unit,
            'sort_order' => (int) $row->sort_order,
            'hint' => $json($row->hint),
            'presets' => $json($row->presets),
            'visible_when' => $json($row->visible_when),
            'rules' => $json($row->rules),
            'maps_to' => $row->maps_to,
        ];
    }

    /** Fingerprint of one field row — the same for the file row and the stored one. */
    private static function fingerprint(array $row): string
    {
        $norm = [
            'is_required' => (bool) ($row['is_required'] ?? false),
            'is_filterable' => (bool) ($row['is_filterable'] ?? false),
            'filter_priority' => $row['filter_priority'] instanceof \BackedEnum ? $row['filter_priority']->value : ($row['filter_priority'] ?? null),
            'unit' => ($row['unit'] ?? null) === '' ? null : ($row['unit'] ?? null),
            'sort_order' => (int) ($row['sort_order'] ?? 0),
        ];
        foreach (['hint', 'presets', 'visible_when', 'rules', 'maps_to'] as $key) {
            // Round-trip through JSON so 1.0 / "1.0" match what the table holds; MySQL's
            // JSON type reorders object keys, so they are sorted on both sides.
            $norm[$key] = self::sortKeys(json_decode(json_encode($row[$key] ?? null, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), true));
        }

        return md5(json_encode($norm, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::sortKeys(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function plainClass(Category $group, string $slug, int $sort): void
    {
        $class = SubCategory::query()->where('slug', $slug)->first();

        if (! $class) {
            $this->log[] = "plain {$slug}: not found, skipped";

            return;
        }

        $this->placeClass($group, $slug, null, $sort);
        $this->log[] = "plain {$slug} #{$class->id}";
    }

    /**
     * A group / class the file names by its new slug while the tree still has an old
     * one (catalog_slug_redirects): the row takes the new slug, so the import does not
     * depend on which slug the tree was built with.
     */
    private function renamed(string $type, string $slug): Category|SubCategory|null
    {
        $query = $type === CatalogSlugRedirect::GROUP ? Category::query()->whereNotNull('parent_id') : SubCategory::query();
        $old = CatalogSlugRedirect::oldSlugs($type, $slug);
        $row = $old ? $query->whereIn('slug', $old)->first() : null;
        if ($row) {
            $row->forceFill(['slug' => $slug])->save();
            $this->log[] = "{$type} renamed → {$slug}";
        }

        return $row;
    }

    /** Find or create the class, put it (and its products) in the group. */
    private function placeClass(Category $group, string $slug, ?array $name, int $sort): SubCategory
    {
        $class = SubCategory::query()->where('slug', $slug)->first()
            ?? $this->renamed(CatalogSlugRedirect::CLASS_, $slug);

        if ($class && $this->protect) {
            $diff = array_filter([
                $class->category_id !== $group->id ? 'group #'.$class->category_id : null,
                $name && $class->getTranslation('name', 'az', false) !== ($name['az'] ?? null) ? 'name «'.$class->getTranslation('name', 'az', false).'»' : null,
                ! $class->is_active ? 'off' : null,
            ]);
            if ($diff) {
                $this->log[] = "  ! class {$slug} #{$class->id}: kept admin ".implode(', ', $diff);
            }

            return $class;
        }

        if (! $class) {
            $class = new SubCategory(['slug' => $slug]);
            $this->log[] = "  + class {$slug}";
        }

        $class->fill(array_filter([
            'category_id' => $group->id,
            'name' => $name,
            'sort_order' => $sort,
            'is_active' => true,
        ], fn ($v) => $v !== null))->save();

        Product::query()->where('sub_category_id', $class->id)->update(['category_id' => $group->id]);

        return $class;
    }

    /** @param array<string, string> $set attribute slug => option slug written on every moved product */
    private function merge(string $from, string $into, array $set = []): void
    {
        $source = SubCategory::query()->where('slug', $from)->first();
        $target = SubCategory::query()->where('slug', $into)->first();

        if (! $source || ! $target) {
            $this->log[] = "merge {$from} → {$into}: skipped";

            return;
        }

        // Protected: a redirect target the admin chose for a switched-off class stays.
        $chosen = $source->card_settings['merged_into'] ?? null;
        if ($this->protect && ! $source->is_active && is_string($chosen) && $chosen !== $into) {
            $this->log[] = "  ! merge {$from}: admin target «{$chosen}» kept (file: {$into})";

            return;
        }

        $ids = Product::query()->where('sub_category_id', $source->id)->pluck('id');
        Product::query()->whereIn('id', $ids)
            ->update(['sub_category_id' => $target->id, 'category_id' => $target->category_id]);

        // «Növ» = the class the product came from.
        foreach ($set as $attrSlug => $optionSlug) {
            $attribute = Attribute::query()->where('slug', $attrSlug)->first();
            $option = $attribute ? AttributeOption::query()->where('attribute_id', $attribute->id)->where('slug', $optionSlug)->first() : null;
            if (! $option) {
                throw new RuntimeException("merge {$from}: no option «{$optionSlug}» in «{$attrSlug}»");
            }
            foreach ($ids as $productId) {
                ProductAttributeValue::query()->updateOrCreate(
                    ['product_id' => $productId, 'attribute_id' => $attribute->id],
                    ['attribute_option_id' => $option->id],
                );
            }
        }

        // The old slug stays known, so its links can be redirected (CatalogController).
        $source->forceFill([
            'is_active' => false,
            'card_enabled' => false,
            'card_settings' => ['merged_into' => $target->slug],
        ])->save();
        $this->log[] = "merge {$from} → {$into}: {$ids->count()} products";
    }

    /**
     * Fold the answers of one attribute into another: an option goes to the option of
     * the same Azerbaijani text (or slug), a number or text moves as it is. An answer
     * that finds no home is left on the old attribute and reported.
     */
    private function moveValues(string $from, string $into): void
    {
        $old = Attribute::query()->where('slug', $from)->first();
        $new = Attribute::query()->where('slug', $into)->first();
        if (! $old || ! $new) {
            $this->log[] = "move {$from} → {$into}: skipped";

            return;
        }

        $targets = AttributeOption::query()->where('attribute_id', $new->id)->get();
        $moved = 0;
        $left = 0;
        foreach (ProductAttributeValue::query()->where('attribute_id', $old->id)->with('option')->get() as $value) {
            if (ProductAttributeValue::query()->where('product_id', $value->product_id)->where('attribute_id', $new->id)->exists()) {
                $left++;

                continue;
            }

            $optionId = null;
            if ($value->option) {
                $text = mb_strtolower((string) $value->option->getTranslation('value', 'az', false));
                $optionId = $targets->first(fn ($o) => $o->slug === $value->option->slug
                    || mb_strtolower((string) $o->getTranslation('value', 'az', false)) === $text)?->id;
                if (! $optionId) {
                    $left++;

                    continue;
                }
            }

            $value->forceFill(['attribute_id' => $new->id, 'attribute_option_id' => $optionId ?? $value->attribute_option_id])->save();
            $moved++;
        }

        $this->log[] = "move {$from} → {$into}: {$moved} values".($left ? ", {$left} left" : '');
    }

    /** Switch a class off — only when nothing is filed under it. */
    private function retireClass(string $slug): void
    {
        $class = SubCategory::query()->where('slug', $slug)->first();
        if (! $class) {
            return;
        }

        if (Product::query()->where('sub_category_id', $class->id)->exists()) {
            $this->log[] = "class {$slug}: has products, kept";

            return;
        }

        $class->forceFill(['is_active' => false, 'card_enabled' => false])->save();
        $this->log[] = "class {$slug}: closed";
    }

    private function retireGroup(string $slug): void
    {
        $group = Category::query()->where('slug', $slug)->first();

        if (! $group) {
            return;
        }

        $busy = SubCategory::query()->where('category_id', $group->id)->where('is_active', true)->exists()
            || Product::query()->where('category_id', $group->id)->exists()
            || Category::query()->where('parent_id', $group->id)->where('is_active', true)->exists();

        if ($busy) {
            $this->log[] = "group {$slug}: still in use, kept";

            return;
        }

        $group->forceFill(['is_active' => false])->save();
        $this->log[] = "group {$slug}: closed";
    }

    /** One attribute from a card-file field, outside any card (a plain class's field). */
    public function ensureAttribute(array $field): Attribute
    {
        $this->seen = [];

        return $this->attribute($field);
    }

    private function attribute(array $field): Attribute
    {
        $type = AttributeFieldType::from($field['type']);
        $options = $field['options'] ?? [];

        // One slug, one definition: a shared attribute may not drift between classes.
        $fingerprint = md5(json_encode([$field['name'], $field['type'], $options], JSON_UNESCAPED_UNICODE));
        if (isset($this->seen[$field['slug']]) && $this->seen[$field['slug']] !== $fingerprint) {
            throw new RuntimeException("Attribute «{$field['slug']}» is defined differently in two classes");
        }
        $this->seen[$field['slug']] = $fingerprint;

        $attribute = Attribute::query()->where('slug', $field['slug'])->first();

        if ($attribute && $this->protect) {
            return $this->protectedAttribute($attribute, $field, $type, $options);
        }

        $attribute ??= new Attribute(['slug' => $field['slug']]);
        $attribute->fill([
            'name' => $field['name'],
            'field_type' => $type,
            'complexity' => AttributeComplexity::Basic,
            'is_active' => true,
        ])->save();

        if ($type->hasOptions()) {
            $keep = [];
            foreach (array_values($options) as $i => $option) {
                $slug = $option['slug'] ?? Str::slug($option['value']['az']);
                $keep[] = $slug;

                $row = AttributeOption::query()->where('attribute_id', $attribute->id)->where('slug', $slug)->first()
                    ?? new AttributeOption(['attribute_id' => $attribute->id, 'slug' => $slug]);
                $row->fill([
                    'value' => CardValues::complete($option['value']),
                    'visible_when' => $option['when'] ?? null,
                    'is_exclusive' => (bool) ($option['exclusive'] ?? false),
                    'sort_order' => $i + 1,
                ]);
                if (isset($option['prompt'])) {
                    $row->text_prompt = $option['prompt'];
                }
                $row->save();

                // A translatable attribute cannot be set to a plain NULL through the
                // model (it would store {"az": null}) — clear it on the row instead.
                if (! isset($option['prompt'])) {
                    AttributeOption::query()->whereKey($row->id)->update(['text_prompt' => null]);
                }
            }

            // Options dropped from the definition go, together with any answer that
            // pointed at them (cascade).
            AttributeOption::query()->where('attribute_id', $attribute->id)->whereNotIn('slug', $keep)->delete();
        }

        return $attribute;
    }

    /**
     * An attribute the site already has: its name and options stay as the admin left
     * them; only options the file adds are created. Differences are reported once.
     */
    private function protectedAttribute(Attribute $attribute, array $field, AttributeFieldType $type, array $options): Attribute
    {
        if (isset($this->reported[$attribute->slug])) {
            return $attribute;
        }
        $this->reported[$attribute->slug] = true;

        if ($attribute->field_type !== $type) {
            $this->log[] = "  ! field «{$attribute->slug}»: type {$attribute->field_type?->value} in admin, {$type->value} in the file — kept";
        }
        if ($attribute->getTranslation('name', 'az', false) !== ($field['name']['az'] ?? null)) {
            $this->log[] = "  ! field «{$attribute->slug}»: admin name «{$attribute->getTranslation('name', 'az', false)}» kept";
        }

        if ($type->hasOptions()) {
            $current = AttributeOption::query()->where('attribute_id', $attribute->id)->get()->keyBy('slug');
            $sort = (int) $current->max('sort_order');
            foreach (array_values($options) as $option) {
                $slug = $option['slug'] ?? Str::slug($option['value']['az']);
                if ($current->has($slug)) {
                    continue;
                }
                $row = new AttributeOption(['attribute_id' => $attribute->id, 'slug' => $slug]);
                $row->fill([
                    'value' => CardValues::complete($option['value']),
                    'visible_when' => $option['when'] ?? null,
                    'is_exclusive' => (bool) ($option['exclusive'] ?? false),
                    'sort_order' => ++$sort,
                ]);
                if (isset($option['prompt'])) {
                    $row->text_prompt = $option['prompt'];
                }
                $row->save();
                $this->log[] = "  + option «{$attribute->slug}» = {$slug}";
            }
        }

        return $attribute;
    }
}
