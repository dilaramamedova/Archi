<?php

declare(strict_types=1);

/*
 * Copy added by the specialists QA pass (16.12.2026).
 *
 * `*_plural` keys are read with trans_choice(): Russian has three forms, English two,
 * Azerbaijani one. The views fall back to the old single-form key while these are not in
 * the database yet.
 *
 * @return array<string, array<string, array{az: string, ru: string, en: string}>>
 */
return [
    'specialists' => [
        'card.exp_plural' => ['az' => ':years il təcrübə', 'ru' => ':years год опыта|:years года опыта|:years лет опыта', 'en' => ':years year of experience|:years years of experience'],
        'card.reviews_plural' => ['az' => '(:count rəy)', 'ru' => '(:count отзыв)|(:count отзыва)|(:count отзывов)', 'en' => '(:count review)|(:count reviews)'],
        // Directory card status while vacation mode is on — the schedule tab promises it.
        'card.badge_busy' => ['az' => 'Hazırda məşğuldur', 'ru' => 'Сейчас занят', 'en' => 'Currently busy'],
    ],

    'specialist' => [
        'meta.experience_plural' => ['az' => ':years il təcrübə', 'ru' => ':years год опыта|:years года опыта|:years лет опыта', 'en' => ':years year experience|:years years experience'],
        'meta.portfolio_plural' => ['az' => ':count portfolio işi', 'ru' => ':count работа в портфолио|:count работы в портфолио|:count работ в портфолио', 'en' => ':count portfolio item|:count portfolio items'],
        'reviews.count_plural' => ['az' => ':count rəy', 'ru' => ':count отзыв|:count отзыва|:count отзывов', 'en' => ':count review|:count reviews'],
        'crew.member_years_plural' => ['az' => ':years il təcrübə', 'ru' => 'опыт :years год|опыт :years года|опыт :years лет', 'en' => ':years yr experience|:years yrs experience'],
        'portfolio.prev' => ['az' => 'Əvvəlki şəkil', 'ru' => 'Предыдущее фото', 'en' => 'Previous photo'],
        'portfolio.next' => ['az' => 'Növbəti şəkil', 'ru' => 'Следующее фото', 'en' => 'Next photo'],
        'book.hours_title' => ['az' => 'İş saatları', 'ru' => 'Часы работы', 'en' => 'Working hours'],
    ],

    'specialist-cabinet' => [
        'main.phone_invalid' => ['az' => 'Telefon nömrəsini düzgün yazın, məsələn +994 50 123 45 67.', 'ru' => 'Укажите телефон правильно, например +994 50 123 45 67.', 'en' => 'Enter a valid phone number, e.g. +994 50 123 45 67.'],
        'main.whatsapp_invalid' => ['az' => 'WhatsApp nömrəsini düzgün yazın, məsələn +994 50 123 45 67.', 'ru' => 'Укажите номер WhatsApp правильно, например +994 50 123 45 67.', 'en' => 'Enter a valid WhatsApp number, e.g. +994 50 123 45 67.'],
    ],

    'specialist-cabinet-portfolio' => [
        'tile.status_approved' => ['az' => 'Təsdiqlənib', 'ru' => 'Одобрено', 'en' => 'Approved'],
        'tile.status_rejected' => ['az' => 'Rədd edilib', 'ru' => 'Отклонено', 'en' => 'Rejected'],
        'tile.caption_ph' => ['az' => 'Başlıq əlavə edin', 'ru' => 'Добавьте подпись', 'en' => 'Add a caption'],
    ],

    'specialist-cabinet-schedule' => [
        'vacation.desc_v2' => [
            'az' => 'Aktiv olduqda kataloqdakı kartınızda «Hazırda məşğuldur» statusu görünür, profilinizdə də qeyd olunur və «Bu həftə boş olanlar» filtrinə düşmürsünüz.',
            'ru' => 'При активации на вашей карточке в каталоге появляется статус «Сейчас занят», это видно и в профиле, а в фильтр «Свободны на этой неделе» вы не попадаете.',
            'en' => 'While active your catalog card shows the “Currently busy” status, your profile says so too, and you are left out of the “Free this week” filter.',
        ],
    ],

    'specialist-onboarding' => [
        'preview.listed' => ['az' => 'Profiliniz mütəxəssis axtarışında görünür.', 'ru' => 'Ваш профиль показывается в поиске специалистов.', 'en' => 'Your profile is listed in the specialist search.'],
    ],
];
