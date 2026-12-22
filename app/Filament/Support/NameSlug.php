<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The slug of a new record follows its Azerbaijani name (TZ «Kataloq — yekun» §1).
 *
 * The translatable `name` field (outerweb/filament-translatable-fields) hands its hook
 * the state of the whole form, not of the name: the old hook took the first value of
 * that array — the group's ID — and new classes were saved with the slug «184».
 */
final class NameSlug
{
    /**
     * afterStateUpdated hook for a translatable `name`. Reads the name from the form
     * data itself; a slug the admin typed is kept — only an empty slug, or one that
     * still matches the previous name, follows the name.
     */
    public static function sync(): Closure
    {
        return function ($livewire, $record, callable $set, $old = null): void {
            if ($record) {
                return;
            }

            $data = (array) ($livewire->data ?? []);
            $slug = (string) ($data['slug'] ?? '');
            $previous = Str::slug(self::azName($old));

            if ($slug === '' || ctype_digit($slug) || $slug === $previous) {
                $set('slug', Str::slug(self::azName($data['name'] ?? null)));
            }
        };
    }

    /**
     * The slug a new record is saved with: the admin's own when it is a real one,
     * otherwise one made from the az name; unique in the table («-2», «-3»…).
     *
     * @param  class-string<Model>  $model
     */
    public static function forCreate(array $data, string $model): string
    {
        $slug = Str::slug((string) ($data['slug'] ?? ''));
        if ($slug === '' || ctype_digit($slug)) {
            $slug = Str::slug(self::azName($data['name'] ?? null)) ?: 'sinif';
        }

        $base = $slug;
        for ($i = 2; $model::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** The az text of a name state: a string, ['az' => …], or the form data holding `name`. */
    public static function azName(mixed $value): string
    {
        for ($depth = 0; is_array($value) && $depth < 4; $depth++) {
            $value = array_key_exists('az', $value) ? $value['az'] : ($value['name'] ?? null);
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
