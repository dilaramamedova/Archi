<?php

declare(strict_types=1);

namespace App\Support;

/**
 * TZ «Kataloq — yekun» §8: one material dictionary across classes.
 *
 * Every stone / surface class has its own material attribute (tezgah-materiali,
 * vanna-materiali …) whose options carry the dictionary's slugs, so
 * /catalog?material=akril-das finds an acrylic-stone worktop, basin and sill alike.
 * The dictionary is material_dictionary.php; the class ↔ attribute map and each
 * attribute's subset of the dictionary are here, used by the card files (the field
 * definition), the migration that replaced the old «Material» fields and the catalog.
 */
final class MaterialCatalog
{
    /**
     * Material attribute => [class slug or null (no such class yet), dictionary slugs,
     * old option slug => dictionary slug (values moved by the 2026_12_22 migration)].
     */
    public const ATTRIBUTES = [
        'tezgah-materiali' => ['mebel-tezgahlari', [
            'akril-das', 'kvars-aqlomerat', 'keramoqranit-sinterlenmis', 'qranit', 'mermer', 'diger-tebii-das',
            'hpl', 'kompakt-plite', 'ldsp', 'massiv-agac', 'paslanmayan-polad', 'beton',
        ], [
            'laminatli-plite' => 'ldsp', 'kompakt-hpl' => 'kompakt-plite', 'kvars-kompozit' => 'kvars-aqlomerat',
            'tebii-das' => 'diger-tebii-das', 'keramika' => 'keramoqranit-sinterlenmis',
        ]],
        // No slab class in the catalog yet: the attribute waits for the admin to attach it.
        'slab-materiali' => [null, [
            'akril-das', 'kvars-aqlomerat', 'keramoqranit-sinterlenmis', 'qranit', 'mermer', 'diger-tebii-das', 'kompakt-plite',
        ], []],
        'onluk-materiali' => ['metbex-onluyu-divar-paneli', [
            'akril-das', 'kvars-aqlomerat', 'keramoqranit-sinterlenmis', 'qranit', 'mermer', 'diger-tebii-das',
            'hpl', 'kompakt-plite', 'keramika', 'suse', 'mdf', 'paslanmayan-polad',
        ], [
            'mdf-boyanmis' => 'mdf', 'plastik-hpl' => 'hpl', 'plitekeramoqranit' => 'keramoqranit-sinterlenmis', 'suse-skinali' => 'suse',
        ]],
        'eluzyuyan-materiali' => ['canaqlar-eluzyuyanlar', [
            'keramika', 'akril-das', 'kvars-aqlomerat', 'tokme-mermer', 'kvaril', 'qranit', 'mermer', 'diger-tebii-das',
            'keramoqranit-sinterlenmis', 'suse', 'paslanmayan-polad', 'mis-burunc', 'beton',
        ], [
            'sanitar-keramika' => 'keramika', 'mineral-kompozit' => 'tokme-mermer',
        ]],
        'canaq-materiali' => ['metbex-canaqlari', [
            'paslanmayan-polad', 'qranit-kompozit', 'kvars-aqlomerat', 'akril-das', 'keramika', 'qranit', 'mermer', 'mis-burunc',
        ], [
            'mineral-kompozit' => 'qranit-kompozit',
        ]],
        'vanna-materiali' => ['vannalar', [
            'sanitar-akril', 'kvaril', 'cuqun', 'emalli-polad', 'akril-das', 'tokme-mermer', 'mis-burunc', 'massiv-agac',
        ], [
            'akril' => 'sanitar-akril', 'mineral-kompozit' => 'tokme-mermer',
        ]],
        'dus-altligi-materiali' => ['dus-altliqlari', [
            'sanitar-akril', 'akril-das', 'kvars-aqlomerat', 'tokme-mermer', 'kvaril', 'emalli-polad', 'keramika', 'polimerbeton',
        ], [
            'akril' => 'sanitar-akril', 'mineral-kompozit' => 'tokme-mermer',
        ]],
        'pencere-altligi-materiali' => ['pencerealti', [
            'pvc', 'massiv-agac', 'mdf', 'akril-das', 'kvars-aqlomerat', 'qranit', 'mermer', 'diger-tebii-das',
            'keramoqranit-sinterlenmis', 'aluminium',
        ], [
            'agac' => 'massiv-agac', 'tebii-das' => 'diger-tebii-das', 'suni-das' => 'akril-das', 'metal' => 'aluminium',
        ]],
    ];

    /** §9: the explanation next to the material choice in the seller form. */
    public const HINT = [
        'az' => 'Akril daş (Corian, Hi-Macs) — mineral dolğulu akril qatranıdır; vannadakı «Sanitar akril» plastikdir, qarışdırmayın. Kvars aqlomerat — kvars qırıntısı + qatran.',
        'ru' => 'Акриловый камень (Corian, Hi-Macs) — акриловая смола с минеральным наполнителем; «санитарный акрил» ванн — пластик, не путайте. Кварцевый агломерат — кварцевая крошка + смола.',
        'en' => 'Acrylic solid surface (Corian, Hi-Macs) is mineral-filled acrylic resin; a bath\'s «sanitary acrylic» is plastic — do not mix them up. Engineered quartz is quartz grit + resin.',
    ];

    /** @return array<string, array{0: string, 1: string, 2: string}> slug => [az, ru, en] */
    public static function dictionary(): array
    {
        static $dictionary = null;

        return $dictionary ??= require database_path('seeders/data/material_dictionary.php');
    }

    /** The dictionary name in the current locale; null for an unknown slug. */
    public static function name(string $slug, ?string $locale = null): ?string
    {
        $row = self::dictionary()[$slug] ?? null;
        if (! $row) {
            return null;
        }

        return $row[['az' => 0, 'ru' => 1, 'en' => 2][$locale ?? app()->getLocale()] ?? 0];
    }

    /** @return list<string> */
    public static function attributeSlugs(): array
    {
        return array_keys(self::ATTRIBUTES);
    }

    /**
     * The card-file field for a material attribute: the dictionary subset plus «Digər»
     * with its «write the exact name» prompt, like every card's «Digər».
     *
     * @param  array<string, mixed>  $extra  required / filter / hint …
     * @return array<string, mixed>
     */
    public static function field(string $attribute, array $extra = []): array
    {
        $options = array_map(fn (string $slug) => [
            'value' => array_combine(['az', 'ru', 'en'], self::dictionary()[$slug]),
            'slug' => $slug,
        ], self::ATTRIBUTES[$attribute][1]);
        $options[] = [
            'value' => array_combine(['az', 'ru', 'en'], self::dictionary()['diger']),
            'slug' => 'diger',
            'prompt' => ['az' => 'Dəqiq adını yazın', 'ru' => 'Укажите точное название', 'en' => 'Enter the exact name'],
        ];

        return ['slug' => $attribute, 'name' => ['az' => 'Material', 'ru' => 'Материал', 'en' => 'Material'], 'type' => 'dropdown',
            'options' => $options] + $extra + ['hint' => self::HINT];
    }
}
