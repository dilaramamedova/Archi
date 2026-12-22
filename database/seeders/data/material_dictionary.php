<?php

/*
 * TZ «Kataloq — yekun» §8: one material dictionary for stone and surface materials.
 * The same option slug in every class's own material attribute (tezgah-materiali,
 * vanna-materiali …) — /catalog?material=<slug> finds them all.
 *
 * The first nine slugs are the TZ's; the client's 26-item list («daş və səth
 * materialları» TZ, §2) was not attached, so the rest cover what the eight classes'
 * old «Material» answers hold. Names are editable in the admin (Atributlar → seçimlər).
 *
 * slug => [az, ru, en]
 */

return [
    'akril-das' => ['Akril daş (solid surface)', 'Акриловый камень', 'Acrylic solid surface'],
    'kvars-aqlomerat' => ['Kvars aqlomerat', 'Кварцевый агломерат', 'Engineered quartz'],
    'keramoqranit-sinterlenmis' => ['Keramoqranit / sinterlənmiş daş', 'Керамогранит / спечённый камень', 'Porcelain / sintered stone'],
    'qranit' => ['Qranit', 'Гранит', 'Granite'],
    'mermer' => ['Mərmər', 'Мрамор', 'Marble'],
    'diger-tebii-das' => ['Digər təbii daş (travertin, oniks, kvarsit)', 'Другой натуральный камень (травертин, оникс, кварцит)', 'Other natural stone (travertine, onyx, quartzite)'],
    'hpl' => ['HPL plastik', 'HPL-пластик', 'HPL laminate'],
    'kompakt-plite' => ['Kompakt plitə', 'Компакт-плита', 'Compact laminate'],
    'sanitar-akril' => ['Sanitar akril', 'Санитарный акрил', 'Sanitary acrylic'],
    'kvaril' => ['Kvaril', 'Кварил', 'Quaril'],
    'tokme-mermer' => ['Tökmə mərmər (mineral kompozit)', 'Литьевой мрамор (минеральный композит)', 'Cast marble (mineral composite)'],
    'qranit-kompozit' => ['Qranit kompozit', 'Гранитный композит', 'Granite composite'],
    'keramika' => ['Keramika (farfor, fayans)', 'Керамика (фарфор, фаянс)', 'Ceramic (porcelain, faience)'],
    'suse' => ['Şüşə', 'Стекло', 'Glass'],
    'paslanmayan-polad' => ['Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
    'emalli-polad' => ['Emallı polad', 'Эмалированная сталь', 'Enamelled steel'],
    'cuqun' => ['Çuqun', 'Чугун', 'Cast iron'],
    'mis-burunc' => ['Mis / bürünc', 'Медь / бронза', 'Copper / bronze'],
    'massiv-agac' => ['Massiv ağac', 'Массив дерева', 'Solid wood'],
    'ldsp' => ['Laminatlı yonqar lövhə (LDSP)', 'ЛДСП', 'Laminated chipboard'],
    'mdf' => ['MDF', 'МДФ', 'MDF'],
    'pvc' => ['PVC', 'ПВХ', 'PVC'],
    'beton' => ['Beton', 'Бетон', 'Concrete'],
    'aluminium' => ['Alüminium', 'Алюминий', 'Aluminium'],
    'polimerbeton' => ['Polimerbeton', 'Полимербетон', 'Polymer concrete'],
    'diger' => ['Digər', 'Другое', 'Other'],
];
