<?php

/*
 * TZ «Mütəxəssislər» (30.11.2026): service units ay / layihə / xidmət and «xətti metr»
 * instead of «poqon metr», the card price with its unit, non-overlapping experience
 * chips, a «Top» badge per kind, «Memar» instead of «Arxitektor», a title per ?type=.
 * Upserted by migration 2026_12_03_130000 and by TranslationsSeeder (after the older files,
 * so these win).
 */

$r = fn (string $az, string $ru, string $en): array => compact('az', 'ru', 'en');

return [
    'specialist-cabinet-services' => [
        'units.linear' => $r('₼/xətti m', '₼/пог. м', '₼/lin. m'),
        'units.month' => $r('₼/ay', '₼/мес.', '₼/month'),
        'units.project' => $r('₼/layihə', '₼/проект', '₼/project'),
        'units.service' => $r('₼/xidmət', '₼/услуга', '₼/service'),
    ],

    'specialists' => [
        'title_type' => $r(':type — ARCHİ', ':type — ARCHİ', ':type — ARCHİ'),
        'card.price_from_unit' => $r('≈ :price :unit', 'от :price :unit', 'from :price :unit'),
        'card.badge_top_specialist' => $r('Top mütəxəssis', 'Топ специалист', 'Top specialist'),
        'card.badge_top_company' => $r('Top şirkət', 'Топ компания', 'Top company'),
        'filters.years_1_2' => $r('1–2 il', '1–2 года', '1–2 years'),
        'filters.years_3_4' => $r('3–4 il', '3–4 года', '3–4 years'),
        'filters.years_5_9' => $r('5–9 il', '5–9 лет', '5–9 years'),
        'category.architect' => $r('Memarlar', 'Архитекторы', 'Architects'),
        'kind.architect' => $r('Memar', 'Архитектор', 'Architect'),
    ],
];
