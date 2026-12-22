<?php

/*
 * TZ «Kataloq — yekun» (16.12.2026) — site copy added by it. Upserted by migration
 * 2026_12_22_120000 and by TranslationsSeeder.
 */

$r = fn (string $az, string $ru, string $en): array => compact('az', 'ru', 'en');

return [
    'catalog-classifier' => [
        // §6: the sixth rail / mega-panel block for sections outside the five clusters.
        'clusters.more' => $r('Alətlər və hazır evlər', 'Инструменты и готовые дома', 'Tools & ready-made houses'),
    ],
    'catalog' => [
        // §6.1: groups / classes of a section or group page, shown even without products.
        'tiles.groups' => $r('Qruplar', 'Группы', 'Groups'),
        'tiles.classes' => $r('Siniflər', 'Классы', 'Classes'),
        'empty_section' => $r('Bu bölmədə hələ məhsul yoxdur. Yuxarıdakı qruplardan birini seçin — satıcılar məhsulları əlavə etdikcə burada görünəcək.', 'В этом разделе пока нет товаров. Выберите группу выше — товары появятся здесь, как только продавцы их добавят.', 'No products here yet. Pick a group above — products appear here as sellers add them.'),
        'empty_class' => $r('Bu sinifdə hələ məhsul yoxdur — satıcılar əlavə etdikcə burada görünəcək.', 'В этом классе пока нет товаров — они появятся, как только продавцы их добавят.', 'No products in this class yet — they appear here as sellers add them.'),
        // §8: the cross-class material page (/catalog?material=akril-das).
        'material.title' => $r('Material: :name', 'Материал: :name', 'Material: :name'),
        'material.lead' => $r('Bu materialdan olan bütün məhsullar — tezgah, əlüzyuyan, vanna, pəncərə altlığı və s. — sinif üzrə.', 'Все товары из этого материала — столешницы, раковины, ванны, подоконники и др. — по классам.', 'Every product in this material — worktops, basins, baths, window sills and more — by class.'),
        'material.all_in_class' => $r('Bu sinifdə hamısı →', 'Все в этом классе →', 'All in this class →'),
        'material.empty' => $r('Bu materialdan hələ məhsul yoxdur.', 'Товаров из этого материала пока нет.', 'No products in this material yet.'),
    ],
    'search' => [
        // §10: the classes / material a query names, next to the products found.
        'suggest.classes' => $r('Uyğun siniflər', 'Подходящие классы', 'Matching classes'),
        'suggest.material' => $r('Material: :name', 'Материал: :name', 'Material: :name'),
    ],
    'product' => [
        // §7: digital house plans.
        'digital.badge' => $r('Rəqəmsal məhsul', 'Цифровой товар', 'Digital product'),
        'digital.note' => $r('Stok və çatdırılma yoxdur: ödənişdən sonra satıcı layihənin fayllarını (PDF/DWG) və ya yükləmə linkini göndərir.', 'Нет склада и доставки: после оплаты продавец отправляет файлы проекта (PDF/DWG) или ссылку для скачивания.', 'No stock or delivery: after payment the seller sends the plan files (PDF/DWG) or a download link.'),
        'material_link' => $r('Bu materialdan bütün məhsullar', 'Все товары из этого материала', 'All products in this material'),
    ],
    'business-product-edit' => [
        // §9: the class search of the seller form.
        'class_search.label' => $r('Sinfi axtar', 'Поиск класса', 'Find a class'),
        'class_search.placeholder' => $r('Məs.: tezgah, akril, kamin, moyka', 'Напр.: столешница, акрил, камин, мойка', 'E.g. worktop, acrylic, fireplace, sink'),
        'class_search.empty' => $r('Uyğun sinif tapılmadı', 'Подходящий класс не найден', 'No matching class'),
    ],
];
