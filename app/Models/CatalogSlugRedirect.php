<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An old catalog slug and the one that replaced it (type: group | class).
 */
class CatalogSlugRedirect extends Model
{
    public const GROUP = 'group';

    public const CLASS_ = 'class';

    protected $guarded = ['id'];

    /** The current slug for an old one, following a chain of renames; null when unknown. */
    public static function current(string $type, string $slug): ?string
    {
        $seen = [];
        $to = null;
        while (! isset($seen[$slug]) && ($next = static::query()->where('type', $type)->where('old_slug', $slug)->value('new_slug'))) {
            $seen[$slug] = true;
            $to = $slug = $next;
        }

        return $to;
    }

    /** @return list<string> the slugs that were renamed to this one */
    public static function oldSlugs(string $type, string $slug): array
    {
        return static::query()->where('type', $type)->where('new_slug', $slug)->pluck('old_slug')->all();
    }

    /** Record a rename and apply it to the row still carrying the old slug. */
    public static function rename(string $type, string $old, string $new): void
    {
        if ($old === $new) {
            return;
        }
        static::query()->updateOrCreate(['type' => $type, 'old_slug' => $old], ['new_slug' => $new]);

        $model = $type === self::GROUP ? Category::query()->whereNotNull('parent_id') : SubCategory::query();
        $row = (clone $model)->where('slug', $old)->first();
        if ($row && (clone $model)->where('slug', $new)->doesntExist()) {
            $row->forceFill(['slug' => $new])->save();
        }
    }
}
