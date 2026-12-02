<?php

declare(strict_types=1);

namespace App\Services\ProductCard;

use Illuminate\Support\Facades\DB;

/**
 * ru / en for option labels the card files give in Azerbaijani only (TZ Mebel 02.12.2026
 * §2: «Форма = Düz»). One dictionary for every section —
 * database/seeders/data/product_cards/option_values.php, az label → {ru, en} — so a card
 * file keeps its short `$a('Düz')` and an admin-added option with the same label is
 * covered too. A translation already on the option always wins.
 */
final class CardValues
{
    public const FILE = 'seeders/data/product_cards/option_values.php';

    /** @var array<string, array{0: string, 1: string}>|null */
    private static ?array $dictionary = null;

    /** @return array<string, array{0: string, 1: string}> az label => [ru, en] */
    public static function dictionary(): array
    {
        return self::$dictionary ??= is_file($file = database_path(self::FILE)) ? require $file : [];
    }

    /**
     * @param  array<string, string|null>  $value
     * @return array<string, string|null>
     */
    public static function complete(array $value): array
    {
        $az = trim((string) ($value['az'] ?? ''));
        $known = self::dictionary()[$az] ?? null;

        if ($az === '' || ! $known) {
            return $value;
        }

        foreach (['ru', 'en'] as $i => $locale) {
            if (trim((string) ($value[$locale] ?? '')) === '') {
                $value[$locale] = $known[$i];
            }
        }

        return $value;
    }

    /** Fill every stored option still missing ru / en. Returns the number of rows changed. */
    public static function fillStored(): int
    {
        $changed = 0;

        DB::table('attribute_options')->select(['id', 'value'])->orderBy('id')->chunkById(1000, function ($rows) use (&$changed) {
            foreach ($rows as $row) {
                $value = json_decode((string) $row->value, true);
                if (! is_array($value)) {
                    continue;
                }
                $filled = self::complete($value);
                if ($filled !== $value) {
                    DB::table('attribute_options')->where('id', $row->id)
                        ->update(['value' => json_encode($filled, JSON_UNESCAPED_UNICODE)]);
                    $changed++;
                }
            }
        });

        return $changed;
    }
}
