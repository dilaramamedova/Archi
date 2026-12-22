<?php

/*
 * TZ «Kataloq — yekun» §10: search synonyms (az / ru / en, Latin and Cyrillic).
 *
 * `classes`: phrases → a target: a class slug, `group:<slug>` (every active class of
 * the group) or `section:<slug>` (every active class of the section). Written to
 * search_synonyms by migration 2026_12_22_120000 — the same mechanism «plitka» uses,
 * so the phrases also find the classes' products (products.search_context).
 *
 * `materials`: phrases → a material dictionary slug (material_dictionary.php); the
 * search page links them to /catalog?material=<slug> (§8).
 */

return [
    'classes' => [
        'group:kaminler-sobalar-ve-baca-sistemleri' => ['kamin', 'камин', 'fireplace', 'topka', 'топка', 'biokamin', 'soba', 'печь', 'pellet', 'baca', 'дымоход', 'şamot'],
        'group:pillekenler-ve-meheccerler' => ['pilləkən', 'лестница', 'stairs', 'məhəccər', 'перила', 'поручень'],
        'section:aletler-ve-avadanliq' => ['drel', 'дрель', 'perforator', 'перфоратор', 'bolqarka', 'болгарка', 'alət', 'инструмент', 'nivelir'],
        'group:su-techizati-ve-su-temizleme' => ['hidrofor', 'гидрофор', 'насосная станция', 'su çəni', 'бак для воды', 'osmos', 'осмос'],
        'group:sauna-hamam-ve-spa' => ['sauna', 'сауна', 'баня', 'hamam', 'хамам', 'парогенератор', 'jakuzi', 'джакузи'],
        'group:gunes-enerjisi' => ['günəş paneli', 'солнечная панель', 'solar', 'invertor', 'инвертор'],
        'group:qaz-techizati' => ['qaz borusu', 'газовая труба', 'qaz sayğacı', 'газовый счётчик'],
        'group:yangin-tehlukesizliyi' => ['odsöndürən', 'огнетушитель', 'sprinkler', 'спринклер'],
        'group:taxta-salban' => ['taxta', 'брус', 'доска', 'vaqonka', 'вагонка'],
        'qum' => ['qum', 'песок'],
        'hazir-beton' => ['beton', 'бетон'],
        'qaraj-qapilari' => ['qaraj qapısı', 'гаражные ворота'],
        'qoruyucu-rolletler' => ['rollet', 'рольставни'],
        'section:hazir-evler-ve-layiheler' => ['modul ev', 'модульный дом', 'karkas ev', 'каркасный дом', 'layihə', 'проект дома'],
        'mebel-tezgahlari' => ['tezgah', 'столешница', 'worktop'],
        'metbex-canaqlari' => ['moyka', 'мойка'],
        'canaqlar-eluzyuyanlar' => ['rakovina', 'раковина'],
        'pencerealti' => ['podokonnik', 'подоконник'],
    ],
    'materials' => [
        'akril-das' => ['akril daş', 'süni daş', 'solid surface', 'corian', 'hi-macs', 'акриловый камень', 'искусственный камень'],
        'kvars-aqlomerat' => ['kvars', 'quartz', 'кварц', 'кварцевый агломерат'],
        'keramoqranit-sinterlenmis' => ['dekton', 'sinterlənmiş daş', 'спечённый камень', 'спеченный камень'],
        'hpl' => ['hpl'],
        'kompakt-plite' => ['kompakt', 'компакт-плита'],
        'qranit' => ['qranit', 'гранит'],
        'mermer' => ['mərmər', 'мрамор'],
        'diger-tebii-das' => ['kvarsit', 'кварцит'],
    ],
];
