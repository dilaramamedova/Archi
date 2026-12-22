<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Category;
use App\Models\SubCategory;

/**
 * Brings a database up to a catalog tree the admin built on prod (TZ «Kataloq — yekun»
 * §0, database/seeders/data/catalog_yekun_tree.php): sections, groups and classes are
 * found by slug and created when missing. An existing row is never changed — its name,
 * place and activity are the admin's.
 */
final class CatalogTree
{
    /**
     * @param  array{sections?: list<array>, groups?: list<array>, classes?: list<array>}  $tree
     * @return list<string> what was created
     */
    public static function ensure(array $tree): array
    {
        $log = [];

        foreach ($tree['sections'] ?? [] as $def) {
            if (! Category::query()->whereNull('parent_id')->where('slug', $def['slug'])->exists()) {
                Category::create([
                    'slug' => $def['slug'],
                    'name' => $def['name'],
                    'sort_order' => $def['sort_order'] ?? 0,
                    'is_active' => $def['is_active'] ?? true,
                ]);
                $log[] = "+ section {$def['slug']}";
            }
        }

        foreach ($tree['groups'] ?? [] as $def) {
            $section = Category::query()->whereNull('parent_id')->where('slug', $def['section'])->first();
            if (! $section || Category::query()->whereNotNull('parent_id')->where('slug', $def['slug'])->exists()) {
                continue;
            }
            Category::create([
                'parent_id' => $section->id,
                'slug' => $def['slug'],
                'name' => $def['name'],
                'sort_order' => $def['sort_order'] ?? 0,
                'is_active' => $def['is_active'] ?? true,
            ]);
            $log[] = "+ group {$def['slug']}";
        }

        foreach ($tree['classes'] ?? [] as $def) {
            $group = Category::query()->whereNotNull('parent_id')->where('slug', $def['group'])->first();
            if (! $group || SubCategory::query()->where('slug', $def['slug'])->exists()) {
                continue;
            }
            SubCategory::create([
                'category_id' => $group->id,
                'slug' => $def['slug'],
                'name' => $def['name'],
                'sort_order' => $def['sort_order'] ?? 0,
                'is_active' => $def['is_active'] ?? true,
                'card_enabled' => false,
            ]);
            $log[] = "+ class {$def['slug']}";
        }

        return $log;
    }
}
