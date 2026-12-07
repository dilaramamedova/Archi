<?php

/*
 * TZ «Tamamlayıcı məhsullar» (04.12.2026): the «Unutma, bunu da al» block, the class-trade
 * specialists block, the «Mebel şirkətləri» kind. Upserted by migration 2026_12_07_100100
 * and by TranslationsSeeder.
 */

$r = fn (string $az, string $ru, string $en): array => compact('az', 'ru', 'en');

return [
    'product' => [
        'complements.tag' => $r('Birlikdə lazım olacaq', 'Понадобится вместе', 'You will need these too'),
        'complements.title' => $r('Unutma, bunu da al', 'Не забудьте купить', 'Don\'t forget to buy'),
        'complements.lead' => $r('Bu məhsulla birlikdə adətən bunlar da alınır — ustanı ikinci dəfə mağazaya göndərmə.', 'Вместе с этим товаром обычно покупают и это — чтобы мастеру не пришлось ехать в магазин второй раз.', 'Usually bought together with this product — so the fitter need not go back to the shop.'),
        'complements.required' => $r('Mütləq', 'Обязательно', 'Essential'),
        'complements.add' => $r('Səbətə əlavə et', 'В корзину', 'Add to cart'),
        'complements.view_all' => $r('Hamısına bax', 'Смотреть все', 'View all'),
        'specialists.title_furniture' => $r('Sifarişlə hazırlayan mebel şirkətləri', 'Мебельные компании, изготавливающие на заказ', 'Furniture companies that make to order'),
    ],

    'specialists' => [
        'category.furniture_company' => $r('Mebel şirkətləri', 'Мебельные компании', 'Furniture companies'),
        'kind.furniture_company' => $r('Mebel şirkəti', 'Мебельная компания', 'Furniture company'),
        'group.furniture_company' => $r('Mebel şirkətləri', 'Мебельные компании', 'Furniture companies'),
        'group.furniture_company_tagline' => $r('Mebel istehsalı və sifarişlə hazırlanması', 'Производство мебели и изготовление на заказ', 'Furniture production and made-to-order furniture'),
        'card.made_to_order' => $r('Sifarişlə hazırlayır', 'Изготавливает на заказ', 'Makes to order'),
    ],

    'specialist-kinds' => [
        'furniture_type.kitchen' => $r('Mətbəx', 'Кухни', 'Kitchens'),
        'furniture_type.wardrobe' => $r('Şkaf və qarderob', 'Шкафы и гардеробные', 'Wardrobes and closets'),
        'furniture_type.bedroom' => $r('Yataq otağı', 'Спальни', 'Bedrooms'),
        'furniture_type.living' => $r('Qonaq otağı', 'Гостиные', 'Living rooms'),
        'furniture_type.office' => $r('Ofis', 'Офисная мебель', 'Office'),
        'furniture_type.children' => $r('Uşaq otağı', 'Детские', 'Children’s rooms'),
        'furniture_type.bathroom' => $r('Hamam', 'Ванные', 'Bathrooms'),
        'furniture_type.commercial' => $r('Kommersiya obyektləri', 'Коммерческие объекты', 'Commercial premises'),
    ],

    'specialist-cabinet' => [
        'furniture.heading' => $r('Mebel şirkəti', 'Мебельная компания', 'Furniture company'),
        'furniture.types' => $r('Mebel növləri', 'Виды мебели', 'Furniture types'),
        'furniture.own_production' => $r('Öz istehsalımız var', 'Собственное производство', 'Own production'),
        'furniture.made_to_order' => $r('Sifarişlə hazırlayırıq', 'Изготавливаем на заказ', 'We make to order'),
        'furniture.lead_time' => $r('Hazırlanma müddəti (gün)', 'Срок изготовления (дней)', 'Lead time (days)'),
    ],

    'specialist' => [
        'furniture.heading' => $r('İstehsal', 'Производство', 'Production'),
        'furniture.own_production' => $r('Öz istehsalı', 'Собственное производство', 'Own production'),
        'furniture.made_to_order' => $r('Sifarişlə hazırlayır', 'Изготавливает на заказ', 'Makes to order'),
        'furniture.lead_time' => $r(':days gün ərzində', 'за :days дн.', 'within :days days'),
        'furniture.types' => $r('Mebel növləri', 'Виды мебели', 'Furniture types'),
    ],
];
