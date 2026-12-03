<?php

declare(strict_types=1);

namespace App\Services\ProductCard;

/**
 * A card field's unit in the current language (TZ Mebel 02.12.2026 §2: «nəfər» stayed
 * Azerbaijani on the ru / en pages). Units are stored as written in the card files
 * (Azerbaijani words, Latin SI symbols); SI symbols read the same everywhere — the
 * client switched the admin to Latin «mm», «l», «dB» — so only the words translate.
 */
final class CardUnits
{
    /** @var array<string, array{ru: string, en: string}> */
    private const WORDS = [
        'ədəd' => ['ru' => 'шт.', 'en' => 'pcs'],
        'nəfər' => ['ru' => 'чел.', 'en' => 'persons'],
        'ay' => ['ru' => 'мес.', 'en' => 'months'],
        'il' => ['ru' => 'лет', 'en' => 'years'],
        'gün' => ['ru' => 'дн.', 'en' => 'days'],
        'saat' => ['ru' => 'ч', 'en' => 'h'],
        'dəq' => ['ru' => 'мин', 'en' => 'min'],
        'cüt' => ['ru' => 'пар', 'en' => 'pairs'],
        'cihaz' => ['ru' => 'устр.', 'en' => 'devices'],
        'modul' => ['ru' => 'модулей', 'en' => 'modules'],
        'blok / zona' => ['ru' => 'блоков / зон', 'en' => 'units / zones'],
        'sm' => ['ru' => 'cm', 'en' => 'cm'],
        'kq' => ['ru' => 'kg', 'en' => 'kg'],
        'mkm' => ['ru' => 'µm', 'en' => 'µm'],
        'p.m.' => ['ru' => 'пог. м', 'en' => 'lin. m'],
        'lm' => ['ru' => 'пог. м', 'en' => 'lin. m'],
        'm³/saat' => ['ru' => 'm³/h', 'en' => 'm³/h'],
        'l/dəq' => ['ru' => 'l/min', 'en' => 'l/min'],
        'l/saat' => ['ru' => 'l/h', 'en' => 'l/h'],
        'l/gün' => ['ru' => 'l/day', 'en' => 'l/day'],
        'kq/saat' => ['ru' => 'kg/h', 'en' => 'kg/h'],
        'kg/saat' => ['ru' => 'kg/h', 'en' => 'kg/h'],
        'kq/m²' => ['ru' => 'kg/m²', 'en' => 'kg/m²'],
        'BTU/saat' => ['ru' => 'BTU/h', 'en' => 'BTU/h'],
        'dövr/dəq' => ['ru' => 'об/мин', 'en' => 'rpm'],
    ];

    public static function label(?string $unit, ?string $locale = null): ?string
    {
        if ($unit === null || $unit === '') {
            return $unit;
        }

        $locale ??= app()->getLocale();

        return self::WORDS[$unit][$locale] ?? $unit;
    }

    public static function knows(string $unit): bool
    {
        return isset(self::WORDS[$unit]);
    }
}
