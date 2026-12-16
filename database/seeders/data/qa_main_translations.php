<?php

/*
 * Pre-launch QA (16.12.2026) — copy added by the fixes made in the main session. Upserted by
 * migration 2026_12_16_120000 and by TranslationsSeeder.
 */

$r = fn (string $az, string $ru, string $en): array => compact('az', 'ru', 'en');

return [
    'login' => [
        'errors.throttle' => $r('Çox sayda uğursuz cəhd. :seconds saniyə sonra yenidən yoxlayın.', 'Слишком много неудачных попыток. Повторите через :seconds сек.', 'Too many failed attempts. Try again in :seconds seconds.'),
    ],
    'cart' => [
        'errors.too_many_orders' => $r('Çox sayda sifariş cəhdi. Bir dəqiqə sonra yenidən yoxlayın.', 'Слишком много попыток заказа. Повторите через минуту.', 'Too many order attempts. Please try again in a minute.'),
    ],
    'business-order-detail' => [
        // No buyer e-mail is sent on a status change; the buyer sees it in «Sifarişlərim».
        'actions.hint' => $r('Yığım tamamlananda statusu dəyişin — müştəri onu «Sifarişlərim» səhifəsində görür.', 'Когда сборка завершена, смените статус — покупатель увидит его в «Мои заказы».', 'When the order is packed, change the status — the buyer sees it in «My orders».'),
    ],
    'help' => [
        'search_empty' => $r('Axtarışa uyğun sual tapılmadı.', 'По вашему запросу вопросов не найдено.', 'No questions match your search.'),
        'faq_empty' => $r('Bu mövzuda hələ sual yoxdur.', 'В этой теме пока нет вопросов.', 'No questions in this topic yet.'),
    ],
];
