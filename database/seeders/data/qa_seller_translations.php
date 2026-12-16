<?php

/*
 * Pre-launch QA 16.12.2026, area «seller» (business cabinet): product delete + the
 * per-seller allowance note, image / price limits, the cabinet's unit-aware stock and
 * quantity texts, the seller's own part of a multi-seller order, the notification
 * settings that are really sent, and the packaging labels that had no ru/en.
 */

$r = fn (string $az, string $ru, string $en): array => compact('az', 'ru', 'en');

return [
    'business-product-edit' => [
        'limit.note' => $r(
            'Bir satıcı ən çoxu :limit məhsul yerləşdirə bilər (qaralamalar və rədd edilənlər daxil). Məhsulu silmək yer boşaldır.',
            'Продавец может разместить не более :limit товаров (включая черновики и отклонённые). Удаление товара освобождает место.',
            'A seller can list at most :limit products (drafts and rejected ones included). Deleting a product frees a slot.',
        ),
        'delete.button' => $r('Sil', 'Удалить', 'Delete'),
        'delete.confirm' => $r(
            '«:name» məhsulu silinsin? Bu əməliyyat geri qaytarıla bilməz.',
            'Удалить товар «:name»? Это действие нельзя отменить.',
            'Delete «:name»? This cannot be undone.',
        ),
        'delete.done' => $r('Məhsul silindi.', 'Товар удалён.', 'The product has been deleted.'),
        'save.error_image_max' => $r('Ən çoxu :limit şəkil əlavə etmək olar', 'Можно добавить не более :limit фото', 'You can add at most :limit photos'),
        'save.error_price' => $r('Dərc etmək üçün qiymət 0-dan böyük olmalıdır', 'Для публикации цена должна быть больше 0', 'To publish, the price must be greater than 0'),
        'pricing.package_size' => $r('Bir paketdəki miqdar', 'Количество в упаковке', 'Quantity per pack'),
        'pricing.package_unit' => $r('Paketin adı', 'Название упаковки', 'Pack name'),
        'pricing.weight_kg' => $r('Çəkisi, kq', 'Вес, кг', 'Weight, kg'),
        'pricing.volume_m3' => $r('Həcmi, m³', 'Объём, м³', 'Volume, m³'),
    ],

    'business-profile-notifications' => [
        'channels.soon' => $r(
            'Digər bildiriş növləri və kanallar (SMS, push, Telegram) tezliklə əlavə olunacaq.',
            'Другие типы уведомлений и каналы (SMS, push, Telegram) появятся в ближайшее время.',
            'More notification types and channels (SMS, push, Telegram) are coming soon.',
        ),
    ],

    'business-order-detail' => [
        'items.stock_left_unit' => $r('qalıq :count :unit', 'остаток :count :unit', ':count :unit in stock'),
        'items.stock_low_unit' => $r('qalıq :count :unit — azalır', 'остаток :count :unit — заканчивается', ':count :unit in stock — running low'),
        'stepper.cancelled_own' => $r('Sifarişin sizə aid hissəsi ləğv edilib', 'Ваша часть заказа отменена', 'Your part of the order has been cancelled'),
        'actions.cancel_confirm_own' => $r(
            'Bu sifarişdə yalnız sizə aid məhsullar ləğv ediləcək və onların sayı stoka qaytarılacaq. Davam edilsin?',
            'В этом заказе будут отменены только ваши товары, их количество вернётся на склад. Продолжить?',
            'Only your items in this order will be cancelled and their quantity returned to stock. Continue?',
        ),
    ],

    'business-orders' => [
        'card.note_cancelled_own' => $r('Sifarişin sizə aid hissəsi ləğv edilib', 'Ваша часть заказа отменена', 'Your part of the order has been cancelled'),
    ],
];
