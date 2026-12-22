<?php

/*
|--------------------------------------------------------------------------
| TZ «Kataloq — yekun» §3 — product cards for the 65 classes of the final catalog
|--------------------------------------------------------------------------
|
| The admin created these sections / groups / classes on prod (11–16.12.2026,
| catalog_yekun_tree.php); class 68 «Laqalar» joins them. The classes are spread over
| eight sections, so this file uses `parts` (one part per section, CardImporter).
| Roofing (529–533) comes first: the client's first priority.
|
| The client listed the parameters per class family (bold = filter); where a family
| shares one list (e.g. «Kaminlər, ocaqlar, qaz kaminləri»), the cards share the same
| `kart-yk-*` attributes and `rules.offer` narrows a shared list to the class
| (fuel, mounting, wood species, technology). Class-only fields are `kart-yk-NNN-*`
| (NNN = class number). Roofing had no field list: those cards follow normal trade data.
|
| Stone / surface materials (536, 556, 557) take their options from the unified
| dictionary (material_dictionary.php) with the same option slugs.
| `kart-zemanet` / `kart-zemanet-muddeti` are the shared definitions of the other files.
|
| Every option carries az / ru / en. Class and group names come from the tree file,
| so a renamed class is fixed in one place.
|
*/

$tree = require __DIR__.'/../catalog_yekun_tree.php';
$dictionary = require __DIR__.'/../material_dictionary.php';

$n = fn (string $az, string $ru, string $en): array => compact('az', 'ru', 'en');
$o = fn (string $slug, string $az, string $ru, string $en, array $extra = []): array => ['value' => compact('az', 'ru', 'en'), 'slug' => $slug] + $extra;
// [[slug, az, ru, en], …] → options.
$opts = fn (array $rows): array => array_map(fn (array $r) => $o(...$r), $rows);
$h = fn (string $az, string $ru, string $en): array => ['hint' => compact('az', 'ru', 'en')];
$f = fn (string $key, array $name, string $type, array $extra = []): array => ['slug' => 'kart-yk-'.$key, 'name' => $name, 'type' => $type] + $extra;
$w = fn (string $key, string ...$in): array => ['attr' => 'kart-yk-'.$key, 'in' => $in];
$offer = fn (string ...$slugs): array => ['rules' => ['offer' => $slugs]];

$r = ['required' => true];
$fl = ['filter' => true];
$rf = ['required' => true, 'filter' => true];

$P_NAME = $n('Dəqiq adını yazın', 'Укажите точное название', 'Enter the exact name');
$P_SIZE = $n('Ölçünü yazın', 'Укажите размер', 'Enter the size');
$other = $o('diger', 'Digər', 'Другое', 'Other', ['prompt' => $P_NAME]);
$otherSize = $o('diger', 'Digər ölçü', 'Другой размер', 'Other size', ['prompt' => $P_SIZE]);
$yesNo = $opts([['beli', 'Bəli', 'Да', 'Yes'], ['xeyr', 'Xeyr', 'Нет', 'No']]);
$hasNot = $opts([['var', 'Var', 'Есть', 'Yes'], ['yoxdur', 'Yoxdur', 'Нет', 'No']]);
$included = $opts([
    ['daxildir', 'Komplektə daxildir', 'В комплекте', 'Included'],
    ['opsiya', 'Opsiya (ayrıca)', 'Опция (отдельно)', 'Optional (extra)'],
    ['yoxdur', 'Yoxdur', 'Нет', 'None'],
]);
$notIncluded = $o('daxil-deyil', 'Daxil deyil', 'Не входит', 'Not included', ['exclusive' => true]);
$none = $o('yoxdur', 'Yoxdur', 'Нет', 'None', ['exclusive' => true]);

// Dictionary materials (TZ §8): the dictionary's own slugs, «Digər» asks for the name.
// Gypsum surrounds are common; the dictionary names win once it lists `gips` again.
$dictionary += ['gips' => ['Gips', 'Гипс', 'Gypsum']];
$materials = fn (array $slugs): array => array_map(
    fn (string $s) => $o($s, ...$dictionary[$s]) + ($s === 'diger' ? ['prompt' => $P_NAME] : []),
    $slugs,
);

// ── Names (from the tree; class 68 and the pre-existing groups are not in it) ──────
$classNames = array_column($tree['classes'], 'name', 'slug') + [
    'laqalar-doseme-ucun-taxta-tirler' => $n('Laqalar (döşəmə üçün taxta tirlər)', 'Лаги (деревянные балки для пола)', 'Floor joists (timber)'),
];
$groupNames = array_column($tree['groups'], 'name', 'slug') + [
    'dam-ortuyu-materiallari' => $n('Dam örtüyü materialları', 'Кровельные материалы', 'Roofing materials'),
    'unitazlar-ve-bideler' => $n('Unitazlar və bidelər', 'Унитазы и биде', 'Toilets & bidets'),
    'guc-elektrik-sistemleri' => $n('Güc elektrik sistemləri', 'Силовые электросистемы', 'Power distribution'),
    'qapilar' => $n('Qapılar', 'Двери', 'Doors'),
    'pencere-bloklari' => $n('Pəncərələr və xarici qapı-pəncərə sistemləri', 'Окна и наружные оконно-дверные системы', 'Windows & exterior systems'),
    'denever-materiallar' => $n('Dənəvər materiallar', 'Сыпучие материалы', 'Aggregates'),
    'baglayicilar-quru-qarisiqlar-ve-mehlullar' => $n('Bağlayıcılar, quru qarışıqlar və məhlullar', 'Вяжущие, сухие смеси и растворы', 'Binders, dry mixes & mortars'),
];

// One card class: sold in a unit the seller picks.
$card = fn (string $code, string $slug, array $units, array $fields, array $extra = []): array => [
    $slug => ['code' => $code, 'name' => $classNames[$slug], 'sale' => 'unit', 'units' => $units] + $extra + ['fields' => $fields],
];
$group = fn (string $slug, array $classes): array => ['slug' => $slug, 'name' => $groupNames[$slug], 'classes' => $classes];

// ══ Shared attributes ═══════════════════════════════════════════════════════════

// Same definition as iqlim.php / santexnika.php / elektrik.php.
$warranty = ['slug' => 'kart-zemanet', 'name' => $n('Zəmanət', 'Гарантия', 'Warranty'), 'type' => 'dropdown', 'options' => [
    ['value' => ['az' => 'Var', 'ru' => 'Есть', 'en' => 'Provided'], 'slug' => 'var'],
    ['value' => ['az' => 'Verilmir', 'ru' => 'Не предоставляется', 'en' => 'Not provided'], 'slug' => 'verilmir'],
    ['value' => ['az' => 'Göstərilməyib', 'ru' => 'Не указано', 'en' => 'Not specified'], 'slug' => 'gosterilmeyib'],
]];
$warrantyMonths = ['slug' => 'kart-zemanet-muddeti', 'name' => $n('Zəmanət müddəti', 'Срок гарантии', 'Warranty period'), 'type' => 'decimal', 'unit' => 'ay',
    'rules' => ['integer' => true], 'when' => ['attr' => 'kart-zemanet', 'in' => ['var']]];
$guarantee = [$warranty, $warrantyMonths];

$powerKw = $f('guc-kvt', $n('Güc', 'Мощность', 'Power'), 'decimal', ['unit' => 'kW']);
$powerW = $f('guc-vt', $n('Güc', 'Мощность', 'Power'), 'decimal', ['unit' => 'W']);
$dims = $f('olculer', $n('Qabarit ölçülər', 'Габаритные размеры', 'Overall dimensions'), 'text')
    + $h('En × dərinlik × hündürlük, mm. Məs. 800 × 450 × 1200.', 'Ширина × глубина × высота, мм. Напр. 800 × 450 × 1200.', 'Width × depth × height, mm. E.g. 800 × 450 × 1200.');
$weight = $f('ceki', $n('Çəki', 'Масса', 'Weight'), 'decimal', ['unit' => 'kg']);
$colour = $f('reng', $n('Rəng', 'Цвет', 'Colour'), 'text')
    + $h('Adı və ya kodu, məs. RAL 8017.', 'Название или код, напр. RAL 8017.', 'Name or code, e.g. RAL 8017.');
$diameter = $f('diametr', $n('Diametr', 'Диаметр', 'Diameter'), 'decimal', ['unit' => 'mm']);
$thickness = $f('qalinliq', $n('Qalınlıq', 'Толщина', 'Thickness'), 'decimal', ['unit' => 'mm']);
$lengthM = $f('uzunluq-m', $n('Uzunluq', 'Длина', 'Length'), 'decimal', ['unit' => 'm']);
$lengthMm = $f('uzunluq-mm', $n('Uzunluq', 'Длина', 'Length'), 'decimal', ['unit' => 'mm']);
$maxTemp = $f('maks-temp', $n('Maksimum iş temperaturu', 'Макс. рабочая температура', 'Maximum service temperature'), 'decimal', ['unit' => '°C']);
$pressure = $f('is-tezyiqi', $n('İş təzyiqi', 'Рабочее давление', 'Working pressure'), 'decimal', ['unit' => 'bar']);
$setCount = $f('destde-say', $n('Dəstdə element sayı', 'Количество предметов в наборе', 'Pieces in set'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]);
$packCount = $f('paketde-say', $n('Qablaşdırmada say', 'Количество в упаковке', 'Pieces per pack'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]);
$packArea = $f('paket-sahe', $n('Qablaşdırmanın sahəsi', 'Площадь в упаковке', 'Area per pack'), 'decimal', ['unit' => 'm²']);
$standard = $f('standart', $n('Standart', 'Стандарт', 'Standard'), 'text');

$thread = $f('yiv', $n('Qoşulma ölçüsü (yiv)', 'Присоединительный размер (резьба)', 'Connection size (thread)'), 'dropdown', ['options' => [...$opts([
    ['1-2', '1/2″', '1/2″', '1/2″'], ['3-4', '3/4″', '3/4″', '3/4″'], ['1', '1″', '1″', '1″'],
    ['1-1-4', '1 1/4″', '1 1/4″', '1 1/4″'], ['1-1-2', '1 1/2″', '1 1/2″', '1 1/2″'], ['2', '2″', '2″', '2″'],
]), $otherSize]]);

$certificate = $f('sertifikat', $n('Sertifikat', 'Сертификат', 'Certification'), 'multiselect', ['options' => [...$opts([
    ['ce', 'CE', 'CE', 'CE'],
    ['eac', 'EAC (TR TS / GOST)', 'EAC (ТР ТС / ГОСТ)', 'EAC (TR CU / GOST)'],
    ['azs', 'AZS (Azərbaycan standartı)', 'AZS (стандарт Азербайджана)', 'AZS (Azerbaijan standard)'],
    ['en', 'EN (Avropa standartı)', 'EN (европейский стандарт)', 'EN (European standard)'],
    ['iso', 'ISO', 'ISO', 'ISO'],
    ['ul-fm', 'UL / FM', 'UL / FM', 'UL / FM'],
    ['tse', 'TSE', 'TSE', 'TSE'],
]), $other, $none]]);

$phase = $f('faza', $n('Faza', 'Фазность', 'Phase'), 'dropdown', ['options' => $opts([
    ['1-faza', '1 faza (220 V)', '1 фаза (220 В)', 'Single-phase (220 V)'],
    ['3-faza', '3 faza (380 V)', '3 фазы (380 В)', 'Three-phase (380 V)'],
    ['1-3-faza', '1 və ya 3 faza', '1 или 3 фазы', 'Single- or three-phase'],
])]);

$ip = $f('ip', $n('IP qorunma dərəcəsi', 'Степень защиты IP', 'IP rating'), 'dropdown', ['options' => [...$opts([
    ['ip20', 'IP20', 'IP20', 'IP20'], ['ip40', 'IP40', 'IP40', 'IP40'], ['ip44', 'IP44', 'IP44', 'IP44'], ['ip54', 'IP54', 'IP54', 'IP54'],
    ['ip65', 'IP65', 'IP65', 'IP65'], ['ip66', 'IP66', 'IP66', 'IP66'], ['ip67', 'IP67', 'IP67', 'IP67'],
]), $other]]);

$control = $f('idareetme', $n('İdarəetmə', 'Управление', 'Control'), 'multiselect', ['options' => $opts([
    ['mexaniki', 'Mexaniki (korpusda)', 'Механическое (на корпусе)', 'Mechanical (on the body)'],
    ['elektron-panel', 'Elektron panel', 'Электронная панель', 'Electronic panel'],
    ['xarici-pult', 'Xarici idarəetmə paneli (divar)', 'Выносной пульт (настенный)', 'Remote wall panel'],
    ['pult', 'Pult', 'Пульт ДУ', 'Remote control'],
    ['tetbiq', 'Tətbiq (Wi-Fi)', 'Приложение (Wi-Fi)', 'App (Wi-Fi)'],
    ['sesli', 'Səsli köməkçi', 'Голосовой ассистент', 'Voice assistant'],
])]);

$hecm = $f('hecm-l', $n('Həcm', 'Объём', 'Volume'), 'decimal', ['unit' => 'l']);
$flow = $f('mehsuldarliq', $n('Məhsuldarlıq', 'Производительность', 'Flow rate'), 'decimal', ['unit' => 'm³/saat']);
$stages = $f('merhele-sayi', $n('Təmizləmə mərhələlərinin sayı', 'Количество ступеней очистки', 'Filtration stages'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]);

// «Yanacaq növü» of fireplaces and stoves; each class offers its own fuels.
$fuel = $f('yanacaq', $n('Yanacaq növü', 'Вид топлива', 'Fuel'), 'dropdown', ['options' => $opts([
    ['odun', 'Odun', 'Дрова', 'Wood'],
    ['odun-briket', 'Odun və briket', 'Дрова и брикеты', 'Wood and briquettes'],
    ['komur', 'Kömür', 'Уголь', 'Coal'],
    ['pellet', 'Pellet', 'Пеллеты', 'Pellets'],
    ['odun-pellet', 'Kombinə (odun və pellet)', 'Комбинированное (дрова и пеллеты)', 'Dual fuel (wood and pellets)'],
    ['tebii-qaz', 'Təbii qaz', 'Природный газ', 'Natural gas'],
    ['maye-qaz', 'Maye qaz (propan-butan)', 'Сжиженный газ (пропан-бутан)', 'LPG (propane-butane)'],
    ['qaz-universal', 'Təbii və maye qaz', 'Природный и сжиженный газ', 'Natural gas and LPG'],
])]);
$fireMount = $f('kamin-montaj', $n('Montaj', 'Монтаж', 'Installation'), 'dropdown', ['options' => $opts([
    ['divar', 'Divara bitişik', 'Пристенный', 'Against a wall'],
    ['divar-asilan', 'Divardan asılan', 'Настенный подвесной', 'Wall-hung'],
    ['kunc', 'Künc', 'Угловой', 'Corner'],
    ['ada', 'Ada (mərkəzi)', 'Островной (центральный)', 'Island (central)'],
    ['iceri', 'İçəriquraşdırılan (ocaq / kaset)', 'Встраиваемый (топка / кассета)', 'Built-in (insert / cassette)'],
    ['serbest', 'Sərbəst dayanan', 'Отдельностоящий', 'Freestanding'],
    ['masaustu', 'Masaüstü', 'Настольный', 'Tabletop'],
])]);
$heatedArea = $f('isidilen-sahe', $n('İsidilən sahə', 'Отапливаемая площадь', 'Heated area'), 'decimal', ['unit' => 'm²']);
$flue = $f('baca-diametri', $n('Baca qoşulmasının diametri', 'Диаметр подключения дымохода', 'Flue connection diameter'), 'decimal', ['unit' => 'mm']);
$hearth = $f('ocaq-materiali', $n('Ocaq materialı', 'Материал топки', 'Firebox material'), 'dropdown', ['options' => [...$opts([
    ['cuqun', 'Çuqun', 'Чугун', 'Cast iron'],
    ['polad', 'Polad', 'Сталь', 'Steel'],
    ['polad-samot', 'Polad, şamot üzlüklü', 'Сталь с шамотной футеровкой', 'Steel with firebrick lining'],
    ['polad-vermikulit', 'Polad, vermikulit üzlüklü', 'Сталь с вермикулитовой футеровкой', 'Steel with vermiculite lining'],
    ['keramika', 'Keramika', 'Керамика', 'Ceramic'],
]), $other]]);
$fireDoor = $f('ocaq-qapisi', $n('Qapı və şüşə', 'Дверца и стекло', 'Door and glass'), 'dropdown', ['options' => $opts([
    ['duz', 'Düz şüşə', 'Прямое стекло', 'Flat glass'],
    ['prizma', 'Prizmatik (bucaqlı) şüşə', 'Призматическое (угловое) стекло', 'Prismatic (corner) glass'],
    ['panoram', 'Panoram (üç tərəfli) şüşə', 'Панорамное (трёхстороннее) стекло', 'Panoramic (three-sided) glass'],
    ['tunel', 'İkitərəfli (tunel)', 'Двусторонняя (туннельная)', 'Double-sided (tunnel)'],
    ['lift', 'Qalxan qapı (lift)', 'Подъёмная дверца (лифт)', 'Lift-up door'],
    ['qapisiz', 'Açıq ocaq (qapısız)', 'Открытая топка (без дверцы)', 'Open hearth (no door)'],
])]);
// 535 and 537 share the client's one list.
$fireplace = fn (array $fuels): array => [
    $rf + $offer(...$fuels) + $fuel,
    $rf + $powerKw,
    $heatedArea,
    $hearth,
    $fireDoor,
    $flue,
    $rf + $offer('divar', 'kunc', 'ada', 'iceri', 'serbest') + $fireMount,
    $dims,
    $weight,
    ...$guarantee,
];

// Sauna / lumber wood species; each class offers its own.
$wood = $f('agac-novu', $n('Ağac növü', 'Порода дерева', 'Wood species'), 'dropdown', ['options' => [...$opts([
    ['sam', 'Şam', 'Сосна', 'Pine'],
    ['ladin', 'Ladin', 'Ель', 'Spruce'],
    ['larc', 'Qaraşam (listvennitsa)', 'Лиственница', 'Larch'],
    ['sidr', 'Sidr (kedr)', 'Кедр', 'Cedar'],
    ['kanada-sidri', 'Kanada qırmızı sidri', 'Канадский красный кедр', 'Western red cedar'],
    ['coke', 'Cökə', 'Липа', 'Linden'],
    ['qizilagac', 'Qızılağac', 'Ольха', 'Alder'],
    ['abasi', 'Abaşi', 'Абаши', 'Abachi'],
    ['agcaqovaq', 'Ağcaqovaq (osina)', 'Осина', 'Aspen'],
    ['palid', 'Palıd', 'Дуб', 'Oak'],
    ['fistiq', 'Fıstıq', 'Бук', 'Beech'],
    ['agcaqayin', 'Ağcaqayın', 'Берёза', 'Birch'],
    ['termo', 'Termo-ağac', 'Термодревесина', 'Thermowood'],
]), $other]]);
$saunaWoods = $offer('ladin', 'sam', 'kanada-sidri', 'sidr', 'coke', 'qizilagac', 'abasi', 'agcaqovaq', 'termo', 'diger');
$lumberWoods = $offer('sam', 'ladin', 'larc', 'sidr', 'palid', 'fistiq', 'agcaqayin', 'qizilagac', 'coke', 'agcaqovaq', 'termo', 'diger');

$roomMin = $f('otaq-hecmi-min', $n('Otağın həcmi, minimum', 'Объём помещения, минимум', 'Room volume, minimum'), 'decimal', ['unit' => 'm³', 'rules' => ['lte' => 'kart-yk-otaq-hecmi-maks']]);
$roomMax = $f('otaq-hecmi-maks', $n('Otağın həcmi, maksimum', 'Объём помещения, максимум', 'Room volume, maximum'), 'decimal', ['unit' => 'm³']);
$seats = $f('yer-sayi', $n('Yer sayı', 'Количество мест', 'Seats'), 'decimal', ['unit' => 'nəfər', 'rules' => ['integer' => true]]);
$placement = $f('yerlesme', $n('Yerləşmə', 'Размещение', 'Placement'), 'dropdown', ['options' => $opts([
    ['daxili', 'Daxili (otaqda)', 'Внутри помещения', 'Indoor'],
    ['aciq', 'Açıq hava', 'На улице', 'Outdoor'],
    ['her-ikisi', 'Hər ikisi', 'Оба варианта', 'Both'],
])]);
$glassThick = $f('suse-qalinligi', $n('Şüşənin qalınlığı', 'Толщина стекла', 'Glass thickness'), 'decimal', ['unit' => 'mm']);

$efficiency = $f('semerelilik', $n('Səmərəlilik', 'КПД', 'Efficiency'), 'decimal', ['unit' => '%', 'rules' => ['max' => 100]]);
$voltage = $f('gerginlik', $n('Gərginlik', 'Напряжение', 'Voltage'), 'decimal', ['unit' => 'V']);
$batteryAh = $f('akb-tutumu', $n('Akkumulyatorun tutumu', 'Ёмкость аккумулятора', 'Battery capacity'), 'decimal', ['unit' => 'Ah']);

$fireClass = $f('yangin-sinfi', $n('Yanğın sinfi', 'Класс пожара', 'Fire class'), 'multiselect', ['options' => $opts([
    ['a', 'A — bərk maddələr', 'A — твёрдые вещества', 'A — solids'],
    ['b', 'B — mayelər', 'B — жидкости', 'B — liquids'],
    ['c', 'C — qazlar', 'C — газы', 'C — gases'],
    ['d', 'D — metallar', 'D — металлы', 'D — metals'],
    ['e', 'E — gərginlik altında elektrik qurğuları', 'E — электроустановки под напряжением', 'E — live electrical equipment'],
    ['f', 'F — yemək yağları', 'F — кулинарные жиры', 'F — cooking oils'],
])]);

// Stairs.
$stairFrame = $f('pilleken-karkas', $n('Karkasın materialı', 'Материал каркаса', 'Frame material'), 'dropdown', ['options' => [...$opts([
    ['polad', 'Polad', 'Сталь', 'Steel'],
    ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
    ['agac', 'Ağac', 'Дерево', 'Wood'],
    ['beton', 'Monolit beton', 'Монолитный бетон', 'Cast-in-place concrete'],
    ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
]), $other]]);
$treadMaterial = $f('pille-materiali', $n('Pillələrin materialı', 'Материал ступеней', 'Tread material'), 'dropdown', ['options' => [...$opts([
    ['massiv-agac', 'Massiv ağac', 'Массив дерева', 'Solid wood'],
    ['mebel-lovhesi', 'Yapışdırılmış ağac lövhə (mebel şiti)', 'Мебельный щит', 'Glued laminated board'],
    ['suse', 'Şüşə (tripleks)', 'Стекло (триплекс)', 'Glass (laminated)'],
    ['metal', 'Metal (rifli lövhə)', 'Металл (рифлёный лист)', 'Metal (chequer plate)'],
    ['beton', 'Beton', 'Бетон', 'Concrete'],
    ['tebii-das', 'Təbii daş', 'Натуральный камень', 'Natural stone'],
    ['keramoqranit', 'Keramoqranit', 'Керамогранит', 'Porcelain stoneware'],
]), $other]]);
$rise = $f('pilleken-hundurluk', $n('Qaldırma hündürlüyü', 'Высота подъёма', 'Rise (floor to floor)'), 'decimal', ['unit' => 'mm']);
$flightWidth = $f('pilleken-en', $n('Marşın eni', 'Ширина марша', 'Flight width'), 'decimal', ['unit' => 'mm']);
$steps = $f('pille-sayi', $n('Pillə sayı', 'Количество ступеней', 'Number of steps'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]);
$railIncluded = $f('meheccer-daxil', $n('Məhəccər', 'Ограждение', 'Railing'), 'dropdown', ['options' => $included]);
// Made to measure → «Sifarişlə» only (on_order_when).
$madeTo = $f('hazirlanma', $n('Ölçü', 'Размер', 'Size'), 'dropdown', ['options' => $opts([
    ['hazir', 'Hazır ölçü', 'Готовый размер', 'Standard size'],
    ['ferdi', 'Fərdi ölçüdə (sifarişlə)', 'По индивидуальному размеру (на заказ)', 'Made to measure (to order)'],
])]);
$toOrder = ['on_order_when' => $w('hazirlanma', 'ferdi')];
$railMount = $f('meheccer-montaj', $n('Montaj', 'Монтаж', 'Installation'), 'dropdown', ['options' => $opts([
    ['doseme', 'Döşəməyə (yuxarıdan)', 'На пол (сверху)', 'Top-mounted (floor)'],
    ['yan', 'Yandan (torca)', 'Сбоку (в торец)', 'Side-mounted (fascia)'],
    ['divar', 'Divara', 'На стену', 'Wall-mounted'],
    ['pille', 'Pilləyə', 'На ступени', 'On treads'],
])]);
$railHeight = $f('meheccer-hundurluk', $n('Hündürlük', 'Высота', 'Height'), 'decimal', ['unit' => 'mm']);
$metalFinish = $f('meheccer-ortuk', $n('Örtük', 'Покрытие', 'Finish'), 'dropdown', ['options' => $opts([
    ['toz', 'Toz boya', 'Порошковая покраска', 'Powder coated'],
    ['satin', 'Fırçalanmış (satin)', 'Шлифованная (сатин)', 'Brushed (satin)'],
    ['guzgu', 'Cilalanmış (güzgü)', 'Полированная (зеркальная)', 'Polished (mirror)'],
    ['lak', 'Lak', 'Лак', 'Lacquer'],
    ['yag', 'Yağ', 'Масло', 'Oil'],
    ['xam', 'Örtüksüz', 'Без покрытия', 'Unfinished'],
])]);

// Garage doors and shutters.
$openingSize = $f('olcu-eh', $n('Ölçü (en × hündürlük)', 'Размер (ширина × высота)', 'Size (width × height)'), 'size', ['unit' => 'mm']);
$doorInsulation = $f('qapi-izolyasiya', $n('İstilik izolyasiyası', 'Утепление', 'Thermal insulation'), 'dropdown', ['options' => $opts([
    ['pu', 'İzolyasiyalı (PU köpük)', 'Утеплённые (ППУ)', 'Insulated (PU foam)'],
    ['yoxdur', 'İzolyasiyasız', 'Без утепления', 'Uninsulated'],
])]);
$automation = $f('avtomatika', $n('Avtomatika', 'Автоматика', 'Automation'), 'dropdown', ['options' => $opts([
    ['daxildir', 'Elektrik ötürücü daxildir', 'Электропривод в комплекте', 'Motor included'],
    ['opsiya', 'Elektrik ötürücü opsiyadır', 'Электропривод опционально', 'Motor optional'],
    ['mexaniki', 'Mexaniki (əl ilə)', 'Механические (ручные)', 'Manual'],
])]);

// Lumber.
$section = $f('kesik', $n('Kəsik ölçüsü (qalınlıq × en)', 'Сечение (толщина × ширина)', 'Cross-section (thickness × width)'), 'size', ['unit' => 'mm']);
$grade = $f('sort', $n('Sort', 'Сорт', 'Grade'), 'dropdown', ['options' => $opts([
    ['ekstra', 'Ekstra', 'Экстра', 'Extra (prime)'],
    ['a', 'A (1-ci sort)', 'A (1 сорт)', 'A (1st grade)'],
    ['b', 'B (2-ci sort)', 'B (2 сорт)', 'B (2nd grade)'],
    ['c', 'C (3-cü sort)', 'C (3 сорт)', 'C (3rd grade)'],
    ['ab', 'AB (qarışıq)', 'AB (смешанный)', 'AB (mixed)'],
])]);
$moisture = $f('nemlik', $n('Nəmlik', 'Влажность', 'Moisture'), 'dropdown', ['options' => $opts([
    ['kamera', 'Kamera qurutması (8–14%)', 'Камерная сушка (8–14%)', 'Kiln-dried (8–14%)'],
    ['atmosfer', 'Təbii qurudulmuş (15–22%)', 'Атмосферная сушка (15–22%)', 'Air-dried (15–22%)'],
    ['tebii', 'Təbii nəmlik (22%-dən çox)', 'Естественная влажность (более 22%)', 'Green (over 22%)'],
])]);
$treatment = $f('emal', $n('Emal', 'Обработка', 'Processing'), 'multiselect', ['options' => $opts([
    ['kenarli', 'Kənarlı (obreznoy)', 'Обрезная', 'Edged'],
    ['kenarsiz', 'Kənarsız (neobreznoy)', 'Необрезная', 'Unedged'],
    ['rendelenmis', 'Rəndələnmiş', 'Строганая', 'Planed'],
    ['kalibrlenmis', 'Kalibrlənmiş', 'Калиброванная', 'Calibrated'],
    ['antiseptik', 'Antiseptikləşdirilmiş', 'Антисептированная', 'Antiseptic treated'],
    ['odadavamli', 'Odadavamlı emprenye', 'Огнебиозащита', 'Fire-retardant treated'],
    ['termo', 'Termoemal', 'Термообработка', 'Heat-treated'],
])]);
$lumberSizes = fn (array $presets): array => ['presets' => $presets, 'rules' => ['open' => true]];

// Tools.
$power = $f('qida', $n('Qida', 'Питание', 'Power source'), 'dropdown', ['options' => $opts([
    ['sebeke', 'Şəbəkə (220 V)', 'Сеть (220 В)', 'Mains (220 V)'],
    ['akkumulyator', 'Akkumulyator', 'Аккумулятор', 'Battery (cordless)'],
    ['batareya', 'Batareya (AA / AAA)', 'Батарейки (AA / AAA)', 'Batteries (AA / AAA)'],
    ['pnevmatik', 'Pnevmatik', 'Пневматический', 'Pneumatic'],
])]);
$toolKit = $f('alet-komplekt', $n('Komplektasiya', 'Комплектация', 'Kit contents'), 'multiselect', ['options' => $opts([
    ['solo', 'Yalnız alət (akkumulyatorsuz)', 'Без аккумулятора (solo)', 'Tool only (bare)'],
    ['akb', 'Akkumulyator və şarj cihazı ilə', 'С аккумулятором и зарядным', 'With battery and charger'],
    ['keys', 'Keysdə / çantada', 'В кейсе / сумке', 'In a case / bag'],
    ['karton', 'Karton qutuda', 'В картонной коробке', 'In a cardboard box'],
])]);
$maxLoad = $f('maks-yuk', $n('Maksimum yük', 'Максимальная нагрузка', 'Maximum load'), 'decimal', ['unit' => 'kg']);

// Houses.
$houseArea = $f('ev-sahe', $n('Ümumi sahə', 'Общая площадь', 'Total floor area'), 'decimal', ['unit' => 'm²']);
$floors = $f('mertebe', $n('Mərtəbə sayı', 'Количество этажей', 'Floors'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]);
$rooms = $f('otaq-sayi', $n('Otaq sayı', 'Количество комнат', 'Rooms'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]);
$houseTech = $f('ev-texnologiya', $n('Texnologiya', 'Технология', 'Construction method'), 'dropdown', ['options' => [...$opts([
    ['modul-polad', 'Polad karkaslı modul', 'Модули на стальном каркасе', 'Steel-frame modules'],
    ['modul-agac', 'Ağac karkaslı modul', 'Модули на деревянном каркасе', 'Timber-frame modules'],
    ['agac-karkas', 'Ağac karkas', 'Деревянный каркас', 'Timber frame'],
    ['lstk', 'Yüngül polad karkas (LSTK)', 'Лёгкий стальной каркас (ЛСТК)', 'Light-gauge steel frame'],
    ['sip', 'SIP panel', 'СИП-панели', 'SIP panels'],
    ['deniz-konteyneri', 'Dəniz konteyneri (çevrilmiş)', 'Морской контейнер (переоборудованный)', 'Converted shipping container'],
    ['blok-konteyner', 'Blok-konteyner (sendviç panel)', 'Блок-контейнер (сэндвич-панели)', 'Sandwich-panel cabin'],
    ['qatlanan', 'Qatlanan konteyner', 'Складной контейнер', 'Folding container'],
]), $other]]);
$readiness = $f('hazirliq', $n('Hazırlıq dərəcəsi', 'Степень готовности', 'Completion level'), 'dropdown', ['options' => $opts([
    ['dest', 'Ev dəsti (karkas / konstruksiya)', 'Домокомплект', 'Building kit (shell)'],
    ['isti-kontur', 'Qaralama (isti kontur)', 'Тёплый контур', 'Weathertight shell'],
    ['white-box', 'İlkin bəzək (white box)', 'Предчистовая отделка (white box)', 'Pre-finish (white box)'],
    ['acar', 'Açara qədər (tam hazır)', 'Под ключ', 'Turnkey'],
    ['mebelli', 'Açara qədər, mebelli', 'Под ключ с мебелью', 'Turnkey, furnished'],
])]);
$delivery = $f('catdirilma-montaj', $n('Çatdırılma və montaj', 'Доставка и монтаж', 'Delivery and assembly'), 'dropdown', ['options' => $opts([
    ['daxil', 'Qiymətə daxildir', 'Входит в цену', 'Included in the price'],
    ['yalniz-catdirilma', 'Yalnız çatdırılma daxildir', 'Включена только доставка', 'Delivery only included'],
    ['ayrica', 'Ayrıca hesablanır', 'Рассчитывается отдельно', 'Charged separately'],
    ['yoxdur', 'Təklif edilmir', 'Не предоставляется', 'Not offered'],
])]);
$leadTime = $f('hazirlanma-muddeti', $n('Hazırlanma müddəti', 'Срок изготовления', 'Production time'), 'decimal', ['unit' => 'gün', 'rules' => ['integer' => true]]);
$wallInsulation = $f('ev-izolyasiya', $n('Divar izolyasiyasının qalınlığı', 'Толщина утепления стен', 'Wall insulation thickness'), 'decimal', ['unit' => 'mm']);
$house = fn (array $tech, array $extra = []): array => [
    $rf + $houseArea,
    $rf + $floors,
    $rf + $offer(...$tech) + $houseTech,
    $rooms,
    $rf + $readiness,
    $r + $delivery,
    $wallInsulation,
    $leadTime,
    ...$extra,
];

$data = [
    'parts' => [

        // ════ Dam örtüyü və fasad (529–533, no client list) ══════════════════════
        [
            'section' => 'dam-ortuyu-ve-fasad',
            'groups' => [
                $group('dam-ortuyu-materiallari', [
                    ...$card('Y529', 'profnastil', ['sheet', 'm2', 'lm'], [
                        $f('529-profil', $n('Profil markası', 'Марка профиля', 'Profile'), 'dropdown', $rf + ['options' => [...$opts([
                            ['c8', 'C8', 'С8', 'C8'], ['c10', 'C10', 'С10', 'C10'], ['c20', 'C20', 'С20', 'C20'], ['c21', 'C21', 'С21', 'C21'],
                            ['mp20', 'MP20', 'МП20', 'MP20'], ['hc35', 'HC35', 'НС35', 'HC35'], ['h60', 'H60', 'Н60', 'H60'], ['h75', 'H75', 'Н75', 'H75'],
                            ['dalgali', 'Dalğalı', 'Волновой', 'Corrugated (wave)'],
                        ]), $other]]),
                        $f('529-profil-hundurluk', $n('Profilin hündürlüyü', 'Высота профиля', 'Profile height'), 'decimal', ['unit' => 'mm']),
                        $rf + $h('Polad vərəqin qalınlığı, məs. 0,45.', 'Толщина стального листа, напр. 0,45.', 'Steel sheet thickness, e.g. 0.45.') + $thickness,
                        $f('529-ortuk', $n('Örtük', 'Покрытие', 'Coating'), 'dropdown', $rf + ['options' => $opts([
                            ['sinkli', 'Sinkli (örtüksüz)', 'Оцинкованный (без покрытия)', 'Galvanised (uncoated)'],
                            ['poliester', 'Poliester', 'Полиэстер', 'Polyester'],
                            ['mat-poliester', 'Mat poliester', 'Матовый полиэстер', 'Matt polyester'],
                            ['pural', 'Pural', 'Пурал', 'Pural'],
                            ['plastizol', 'Plastizol', 'Пластизоль', 'Plastisol'],
                            ['pvdf', 'PVDF', 'PVDF', 'PVDF'],
                            ['alusink', 'Alüminium-sink (alusink)', 'Алюцинк', 'Aluzinc (Galvalume)'],
                            ['naxisli', 'Naxışlı (ağac, daş imitasiyası)', 'С рисунком (под дерево, камень)', 'Printed (wood, stone effect)'],
                        ])]),
                        $colour,
                        $f('529-faydali-en', $n('Faydalı en', 'Полезная ширина', 'Effective width'), 'decimal', $r + ['unit' => 'mm']),
                        $f('529-umumi-en', $n('Ümumi en', 'Общая ширина', 'Overall width'), 'decimal', ['unit' => 'mm']),
                        $h('Vərəqin uzunluğu; ölçüyə kəsilirsə, maksimum uzunluq.', 'Длина листа; при резке в размер — максимальная.', 'Sheet length; the maximum if cut to size.') + $lengthM,
                        $f('529-teyinat', $n('Təyinat', 'Назначение', 'Use'), 'dropdown', $fl + ['options' => $opts([
                            ['dam', 'Dam', 'Кровельный', 'Roofing'],
                            ['divar', 'Divar / hasar', 'Стеновой / для забора', 'Wall / fencing'],
                            ['universal', 'Universal', 'Универсальный', 'Universal'],
                            ['dasiyici', 'Daşıyıcı (yükdaşıyan)', 'Несущий', 'Load-bearing'],
                        ])]),
                    ]),
                    ...$card('Y530', 'bitum-kiremiti', ['pack', 'm2'], [
                        $f('530-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['tek-qat', 'Bir qatlı', 'Однослойная', 'Single-layer'],
                            ['laminat', 'Laminatlı (çoxqatlı)', 'Ламинированная (многослойная)', 'Laminated (multi-layer)'],
                            ['konyok', 'Konyok-karniz kirəmiti', 'Коньково-карнизная черепица', 'Ridge and eave shingle'],
                        ])]),
                        $f('530-forma', $n('Kəsik forması', 'Форма нарезки', 'Tab shape'), 'dropdown', $rf + ['options' => [...$opts([
                            ['sota', 'Altıbucaqlı (sota)', 'Шестиугольник (соты)', 'Hexagonal'],
                            ['kerpic', 'Düzbucaqlı (kərpic)', 'Прямоугольник (кирпич)', 'Rectangular (brick)'],
                            ['qunduz', 'Qunduz quyruğu', 'Бобровый хвост', 'Beaver tail'],
                            ['dragon', 'Dişli (dragon)', 'Драконий зуб', 'Dragon tooth'],
                            ['romb', 'Romb', 'Ромб', 'Diamond'],
                        ]), $other]]),
                        $f('530-esas', $n('Əsas (karkas)', 'Основа', 'Base mat'), 'dropdown', $fl + ['options' => $opts([
                            ['suse-ketan', 'Şüşə kətan', 'Стеклохолст', 'Fibreglass mat'],
                            ['poliester', 'Poliester', 'Полиэстер', 'Polyester'],
                        ])]),
                        $r + $colour,
                        $r + $packArea,
                        $packCount,
                        $f('530-ceki', $n('1 m²-in çəkisi', 'Масса 1 м²', 'Weight per m²'), 'decimal', ['unit' => 'kg/m²']),
                        ...$guarantee,
                    ]),
                    ...$card('Y531', 'tebii-kiremit', ['piece', 'm2', 'pack'], [
                        $f('531-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => $opts([
                            ['keramika', 'Keramika (gil)', 'Керамика (глина)', 'Clay (ceramic)'],
                            ['sement-qum', 'Sement-qum', 'Цементно-песчаная', 'Concrete (cement-sand)'],
                        ])]),
                        $f('531-element', $n('Element', 'Элемент', 'Element'), 'dropdown', $r + ['options' => $opts([
                            ['siravi', 'Sıravi kirəmit', 'Рядовая черепица', 'Standard tile'],
                            ['konyok', 'Konyok', 'Коньковая', 'Ridge tile'],
                            ['kenar', 'Kənar (yan)', 'Торцевая (боковая)', 'Verge tile'],
                            ['vent', 'Ventilyasiya kirəmiti', 'Вентиляционная черепица', 'Vent tile'],
                            ['aksesuar', 'Digər aksesuar', 'Прочие аксессуары', 'Other accessory'],
                        ])]),
                        $f('531-forma', $n('Profil', 'Профиль', 'Profile'), 'dropdown', $rf + ['options' => [...$opts([
                            ['yasti', 'Yastı (düz)', 'Плоская', 'Flat'],
                            ['s-dalga', 'Dalğalı (S)', 'Волнистая (S)', 'S-wave (pantile)'],
                            ['ikiqat', 'İkiqat dalğa', 'Двойная волна', 'Double wave'],
                            ['qunduz', 'Qunduz quyruğu', 'Бобровый хвост', 'Beaver tail'],
                            ['roma', 'Roma', 'Римская', 'Roman'],
                            ['monax', 'Monax-monaxina', 'Монах-монашка', 'Mission (monk and nun)'],
                        ]), $other]]),
                        $f('531-seth', $n('Səth', 'Поверхность', 'Surface'), 'dropdown', $fl + ['options' => $opts([
                            ['tebii', 'Təbii (örtüksüz)', 'Натуральная (без покрытия)', 'Natural (uncoated)'],
                            ['anqob', 'Anqob', 'Ангоб', 'Engobe'],
                            ['sireli', 'Şirəli (qlazur)', 'Глазурованная', 'Glazed'],
                            ['boyali', 'Boyalı', 'Окрашенная', 'Painted'],
                        ])]),
                        $f('531-olcu', $n('Ölçü (uzunluq × en)', 'Размер (длина × ширина)', 'Size (length × width)'), 'size', ['unit' => 'mm']),
                        $f('531-serf', $n('1 m²-ə sərf', 'Расход на 1 м²', 'Tiles per m²'), 'decimal', $r + ['unit' => 'ədəd']),
                        $h('Bir ədədin çəkisi.', 'Масса одной штуки.', 'Weight of one tile.') + $weight,
                        $colour,
                    ]),
                    ...$card('Y532', 'su-novu-sistemleri', ['piece', 'lm', 'set'], [
                        $f('532-element', $n('Element', 'Элемент', 'Element'), 'dropdown', $rf + ['options' => [...$opts([
                            ['nov', 'Nov', 'Желоб', 'Gutter'],
                            ['boru', 'Boru', 'Труба', 'Downpipe'],
                            ['qif', 'Qıf (huni)', 'Воронка', 'Outlet (funnel)'],
                            ['dirsek', 'Dirsək', 'Колено', 'Elbow'],
                            ['kronsteyn', 'Kronşteyn', 'Кронштейн', 'Bracket'],
                            ['birlesdirici', 'Birləşdirici', 'Соединитель', 'Connector'],
                            ['tixac', 'Tıxac', 'Заглушка', 'End cap'],
                            ['xamut', 'Boru xamutu', 'Хомут трубы', 'Pipe clip'],
                            ['dest', 'Dəst (tam sistem)', 'Комплект (система)', 'Kit (full system)'],
                        ]), $other]]),
                        $f('532-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => [...$opts([
                            ['pvc', 'Plastik (PVC)', 'Пластик (ПВХ)', 'Plastic (PVC)'],
                            ['polimer-polad', 'Polimer örtüklü sinkli polad', 'Оцинкованная сталь с полимерным покрытием', 'Coated galvanised steel'],
                            ['sinkli', 'Sinkli polad', 'Оцинкованная сталь', 'Galvanised steel'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                            ['mis', 'Mis', 'Медь', 'Copper'],
                            ['titan-sink', 'Titan-sink', 'Титан-цинк', 'Titanium zinc'],
                        ]), $other]]),
                        $f('532-nov-olcu', $n('Novun ölçüsü (eni)', 'Размер желоба (ширина)', 'Gutter size (width)'), 'decimal', $fl + ['unit' => 'mm']),
                        $f('532-boru-diametr', $n('Borunun diametri', 'Диаметр трубы', 'Downpipe diameter'), 'decimal', ['unit' => 'mm']),
                        $f('532-forma', $n('Forma', 'Форма', 'Shape'), 'dropdown', ['options' => $opts([
                            ['yarimdairevi', 'Yarımdairəvi', 'Полукруглый', 'Half-round'],
                            ['duzbucaqli', 'Düzbucaqlı', 'Прямоугольный', 'Square / box'],
                            ['fiqurlu', 'Fiqurlu (OG)', 'Фигурный (OG)', 'Ogee (OG)'],
                        ])]),
                        $colour,
                        ['when' => $w('532-element', 'nov', 'boru')] + $lengthM,
                    ], ['unit_when' => ['lm' => $w('532-element', 'nov', 'boru')]]),
                    ...$card('Y533', 'dam-membranlari-ve-altliq-plyonkalari', ['roll', 'm2'], [
                        $f('533-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['superdiffuz', 'Superdiffuz membran', 'Супердиффузионная мембрана', 'Breathable membrane (high permeability)'],
                            ['diffuz', 'Diffuz membran', 'Диффузионная мембрана', 'Vapour-permeable membrane'],
                            ['buxar', 'Buxar baryeri', 'Пароизоляция', 'Vapour barrier'],
                            ['hidro', 'Hidro-küləkdən qoruyucu plyonka', 'Гидроветрозащитная плёнка', 'Wind and water barrier'],
                            ['altliq', 'Altlıq xalçası (bitum kirəmiti üçün)', 'Подкладочный ковёр (под гибкую черепицу)', 'Underlayment (for shingles)'],
                            ['endova', 'Endova xalçası', 'Ендовый ковёр', 'Valley underlay'],
                            ['kondensat', 'Kondensat əleyhinə plyonka', 'Антиконденсатная плёнка', 'Anti-condensation film'],
                        ])]),
                        $f('533-sixliq', $n('Sıxlıq', 'Плотность', 'Weight per area'), 'decimal', $rf + ['unit' => 'g/m²']),
                        $f('533-material', $n('Material', 'Материал', 'Material'), 'dropdown', $fl + ['options' => [...$opts([
                            ['polipropilen', 'Polipropilen (spanbond)', 'Полипропилен (спанбонд)', 'Polypropylene (spunbond)'],
                            ['polietilen', 'Polietilen', 'Полиэтилен', 'Polyethylene'],
                            ['bitum', 'Bitum-polimer', 'Битумно-полимерный', 'Bitumen-polymer'],
                        ]), $other]]),
                        $f('533-qat', $n('Qat sayı', 'Количество слоёв', 'Layers'), 'dropdown', ['options' => $opts([
                            ['1', '1 qat', '1 слой', '1 layer'], ['2', '2 qat', '2 слоя', '2 layers'], ['3', '3 qat', '3 слоя', '3 layers'], ['4', '4 qat', '4 слоя', '4 layers'],
                        ])]),
                        $f('533-sd', $n('Buxar keçiriciliyi (Sd)', 'Паропроницаемость (Sd)', 'Vapour resistance (Sd)'), 'decimal', ['unit' => 'm']),
                        $f('533-rulon', $n('Rulonun ölçüsü (en × uzunluq)', 'Размер рулона (ширина × длина)', 'Roll size (width × length)'), 'size', $r + ['unit' => 'm',
                            'presets' => ['1.5×50', '1.5×75', '1.5×25', '1×15', '1×10'], 'rules' => ['open' => true]]),
                        $h('Bir rulonun sahəsi.', 'Площадь одного рулона.', 'Area of one roll.') + $packArea,
                        $f('533-uv', $n('UV davamlılığı', 'УФ-стойкость', 'UV resistance'), 'decimal', ['unit' => 'ay', 'rules' => ['integer' => true]]),
                    ]),
                ]),
            ],
        ],

        // ════ İstilik, ventilyasiya və kondisionerləşdirmə (535–546) ════════════
        [
            'section' => 'istilik-ventilyasiya-ve-kondisionerlesdirme',
            'groups' => [
                $group('kaminler-sobalar-ve-baca-sistemleri', [
                    ...$card('Y535', 'odunla-isleyen-kaminler-ve-ocaqlar', ['piece', 'set'], $fireplace(['odun', 'odun-briket', 'komur'])),
                    ...$card('Y536', 'kamin-portallari-ve-uzlukleri', ['piece', 'set'], [
                        $f('536-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => $materials([
                            'akril-das', 'mermer', 'qranit', 'diger-tebii-das', 'keramoqranit-sinterlenmis', 'kvars-aqlomerat',
                            'gips', 'beton', 'polimerbeton', 'massiv-agac', 'mdf', 'cuqun', 'paslanmayan-polad', 'diger',
                        ])]),
                        $f('536-ocaq-olcusu', $n('Uyğun ocaq ölçüsü (en × hündürlük)', 'Размер подходящей топки (ширина × высота)', 'Fits insert (width × height)'), 'size', $r + ['unit' => 'mm']
                            + $h('Portalın içinə yerləşən ocağın maksimum ölçüsü.', 'Максимальный размер топки, входящей в портал.', 'The largest insert the surround takes.')),
                        $f('536-uslub', $n('Üslub', 'Стиль', 'Style'), 'dropdown', $fl + ['options' => [...$opts([
                            ['klassik', 'Klassik', 'Классический', 'Classic'],
                            ['muasir', 'Müasir', 'Современный', 'Contemporary'],
                            ['minimalist', 'Minimalist', 'Минимализм', 'Minimalist'],
                            ['rustik', 'Rustik (kənd üslubu)', 'Рустик (деревенский)', 'Rustic'],
                            ['loft', 'Loft', 'Лофт', 'Loft'],
                            ['barokko', 'Barokko / ampir', 'Барокко / ампир', 'Baroque / Empire'],
                        ]), $other]]),
                        $r + $offer('divar', 'kunc', 'ada') + $fireMount,
                        $r + $dims,
                        $weight,
                    ]),
                    ...$card('Y537', 'qaz-kaminleri', ['piece', 'set'], $fireplace(['tebii-qaz', 'maye-qaz', 'qaz-universal'])),
                    ...$card('Y538', 'elektrik-kaminleri', ['piece', 'set'], [
                        $f('538-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['ocaq', 'Elektrik ocaq (kaset)', 'Электроочаг (кассета)', 'Electric insert (cassette)'],
                            ['dest', 'Portal ilə kamin dəsti', 'Каминокомплект с порталом', 'Fireplace suite with surround'],
                            ['panel', 'Divar paneli', 'Настенная панель', 'Wall panel'],
                            ['soba', 'Soba tipli', 'В виде печи', 'Stove style'],
                        ]), $other]]),
                        $r + $h('İsitmə funksiyasının gücü.', 'Мощность обогрева.', 'Heating power.') + $powerKw,
                        $f('538-alov', $n('Alov effekti', 'Эффект пламени', 'Flame effect'), 'dropdown', $rf + ['options' => [...$opts([
                            ['led-2d', 'LED (2D)', 'Светодиодный (2D)', 'LED (2D)'],
                            ['buxar-3d', '3D buxar (su buxarı)', '3D паровой эффект', '3D water vapour'],
                            ['proyeksiya', 'Proyeksiya', 'Проекционный', 'Projection'],
                        ]), $other]]),
                        $r + $fl + $offer('divar', 'divar-asilan', 'kunc', 'iceri', 'serbest') + $fireMount,
                        $control,
                        $dims,
                        ...$guarantee,
                    ]),
                    ...$card('Y539', 'biokaminler', ['piece', 'set'], [
                        $f('539-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['el-ile', 'Əl ilə idarə olunan blok', 'С ручной горелкой', 'Manual burner'],
                            ['avtomatik', 'Avtomatik (elektron)', 'Автоматический (электронный)', 'Automatic (electronic)'],
                        ])]),
                        $fl + $powerKw,
                        $f('539-yanacaq-hecmi', $n('Yanacaq çəninin həcmi', 'Объём топливного бака', 'Fuel tank volume'), 'decimal', $r + ['unit' => 'l']),
                        $f('539-yanma-muddeti', $n('Yanma müddəti', 'Время горения', 'Burn time'), 'decimal', ['unit' => 'saat']
                            + $h('Bir dolumla.', 'На одной заправке.', 'On one fill.')),
                        $rf + $offer('divar-asilan', 'iceri', 'serbest', 'masaustu') + $fireMount,
                        ['when' => $w('539-nov', 'avtomatik')] + $control,
                        $dims,
                        ...$guarantee,
                    ]),
                    ...$card('Y540', 'odun-ve-pellet-sobalari', ['piece'], [
                        $rf + $offer('odun', 'odun-briket', 'komur', 'pellet', 'odun-pellet') + $fuel,
                        $rf + $powerKw,
                        $heatedArea,
                        $f('540-bisirme', $n('Bişirmə səthi', 'Варочная поверхность', 'Cooking surface'), 'dropdown', $fl + ['options' => $opts([
                            ['yoxdur', 'Yoxdur', 'Нет', 'None'],
                            ['plite', 'Bişirmə plitəsi', 'Варочная плита', 'Hob'],
                            ['plite-duxovka', 'Plitə və duxovka', 'Плита и духовка', 'Hob and oven'],
                        ])]),
                        $f('540-material', $n('Korpusun materialı', 'Материал корпуса', 'Body material'), 'dropdown', ['options' => [...$opts([
                            ['cuqun', 'Çuqun', 'Чугун', 'Cast iron'],
                            ['polad', 'Polad', 'Сталь', 'Steel'],
                            ['kafel', 'Kafel üzlüklü', 'С кафельной облицовкой', 'Tiled'],
                            ['das', 'Təbii daş (talk) üzlüklü', 'Облицовка натуральным камнем (талькохлорит)', 'Soapstone clad'],
                        ]), $other]]),
                        $f('540-su-konturu', $n('Su konturu (istilik dəyişdirici)', 'Водяной контур (теплообменник)', 'Water jacket (boiler)'), 'dropdown', ['options' => $hasNot]),
                        $f('540-bunker', $n('Pellet bunkerinin tutumu', 'Ёмкость пеллетного бункера', 'Pellet hopper capacity'), 'decimal', ['unit' => 'kg',
                            'when' => $w('yanacaq', 'pellet', 'odun-pellet')]),
                        $flue,
                        $dims,
                    ]),
                    ...$card('Y541', 'baca-sistemleri', ['piece', 'set', 'lm'], [
                        $f('541-konstruksiya', $n('Konstruksiya', 'Конструкция', 'Construction'), 'dropdown', $rf + ['options' => $opts([
                            ['tekdivarli', 'Təkdivarlı', 'Одностенный', 'Single-wall'],
                            ['sendvic', 'Sendviç (izolyasiyalı)', 'Сэндвич (утеплённый)', 'Twin-wall insulated'],
                            ['keramik', 'Keramik modul sistem', 'Керамическая модульная система', 'Ceramic modular system'],
                            ['koaksial', 'Koaksial (qaz qazanı üçün)', 'Коаксиальный (для газового котла)', 'Coaxial (for gas boilers)'],
                            ['elastik', 'Elastik (qofrlu) boru', 'Гибкая (гофрированная) труба', 'Flexible (corrugated) liner'],
                        ])]),
                        $f('541-element', $n('Element növü', 'Тип элемента', 'Element'), 'dropdown', $rf + ['options' => [...$opts([
                            ['boru', 'Boru', 'Труба', 'Pipe'],
                            ['dirsek', 'Dirsək', 'Отвод', 'Elbow'],
                            ['uclu', 'Üçlük', 'Тройник', 'Tee'],
                            ['reviziya', 'Reviziya', 'Ревизия', 'Inspection piece'],
                            ['kondensat', 'Kondensat yığıcı', 'Конденсатосборник', 'Condensate trap'],
                            ['kecid', 'Keçid (adapter)', 'Переходник', 'Adapter'],
                            ['tavan-kecidi', 'Tavan / dam keçidi', 'Потолочно-кровельная проходка', 'Ceiling / roof pass-through'],
                            ['baslik', 'Baca başlığı', 'Оголовок (зонт)', 'Chimney cap'],
                            ['kronsteyn', 'Kronşteyn və bərkidici', 'Кронштейн и крепёж', 'Bracket and fixing'],
                            ['dest', 'Dəst (tam sistem)', 'Комплект (система)', 'Kit (full system)'],
                        ]), $other]]),
                        $f('541-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => [...$opts([
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['sinkli', 'Sinkli polad', 'Оцинкованная сталь', 'Galvanised steel'],
                            ['qara-polad', 'Qara (konstruksiya) polad', 'Чёрная (конструкционная) сталь', 'Mild steel'],
                            ['emalli-polad', 'Emallı polad', 'Эмалированная сталь', 'Enamelled steel'],
                            ['keramika', 'Keramika', 'Керамика', 'Ceramic'],
                        ]), $other]]),
                        $rf + $h('Daxili diametr.', 'Внутренний диаметр.', 'Inner diameter.') + $diameter,
                        $f('541-izolyasiya', $n('İzolyasiyanın qalınlığı', 'Толщина утеплителя', 'Insulation thickness'), 'decimal', ['unit' => 'mm',
                            'when' => $w('541-konstruksiya', 'sendvic')]),
                        $f('541-polad', $n('Poladın qalınlığı', 'Толщина стали', 'Steel thickness'), 'decimal', ['unit' => 'mm']),
                        $maxTemp,
                        ['when' => $w('541-element', 'boru')] + $lengthMm,
                    ]),
                    ...$card('Y542', 'odadavamli-materiallar', ['piece', 'pack', 'sheet', 'm2', 'kg'], [
                        $f('542-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['samot-kerpic', 'Şamot kərpic', 'Шамотный кирпич', 'Firebrick'],
                            ['samot-plite', 'Şamot plitə', 'Шамотная плита', 'Firebrick slab'],
                            ['yapisqan', 'Odadavamlı yapışqan / mastika', 'Огнеупорный клей / мастика', 'Refractory adhesive / mastic'],
                            ['mehlul', 'Odadavamlı məhlul (quru qarışıq)', 'Огнеупорный раствор (сухая смесь)', 'Refractory mortar (dry mix)'],
                            ['bazalt', 'Bazalt izolyasiya (folqalı)', 'Базальтовая изоляция (фольгированная)', 'Basalt insulation (foil-faced)'],
                            ['vermikulit', 'Vermikulit lövhə', 'Вермикулитовая плита', 'Vermiculite board'],
                            ['kalsium-silikat', 'Kalsium silikat lövhə', 'Плита из силиката кальция', 'Calcium silicate board'],
                            ['keramik-lif', 'Keramik lif (keçə)', 'Керамическое волокно (войлок)', 'Ceramic fibre blanket'],
                            ['snur', 'Termostabil kipləşdirici şnur', 'Термостойкий уплотнительный шнур', 'Heat-resistant gasket rope'],
                            ['hermetik', 'Termostabil hermetik', 'Термостойкий герметик', 'Heat-resistant sealant'],
                        ]), $other]]),
                        $rf + $maxTemp,
                        $f('542-olcu', $n('Ölçü', 'Размер', 'Size'), 'text')
                            + $h('Kərpic və lövhə: uzunluq × en × qalınlıq, mm. Məs. 230 × 114 × 65.', 'Кирпич и плита: длина × ширина × толщина, мм.', 'Brick and board: length × width × thickness, mm.'),
                        ['when' => $w('542-nov', 'samot-plite', 'bazalt', 'vermikulit', 'kalsium-silikat', 'keramik-lif')] + $thickness,
                        $f('542-sixliq', $n('Sıxlıq', 'Плотность', 'Density'), 'decimal', ['unit' => 'kg/m³']),
                        $f('542-qablasdirma', $n('Qablaşdırma', 'Упаковка', 'Packaging'), 'text')
                            + $h('Məs. 25 kg kisə, 1 kg vedrə, 10 ədəd paket.', 'Напр. мешок 25 кг, ведро 1 кг, пачка 10 шт.', 'E.g. 25 kg bag, 1 kg tub, pack of 10.'),
                    ]),
                    ...$card('Y543', 'kamin-aksesuarlari', ['piece', 'set', 'pack'], [
                        $f('543-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['alet-desti', 'Kamin alətləri dəsti', 'Каминный набор', 'Fireside tool set'],
                            ['odunluq', 'Odunluq', 'Дровница', 'Log holder'],
                            ['ekran', 'Qoruyucu ekran (qığılcımtutan)', 'Защитный экран (искрогаситель)', 'Fire screen (spark guard)'],
                            ['altliq', 'Döşəmə qoruyucu altlıq', 'Предтопочный лист', 'Hearth floor plate'],
                            ['qefes', 'Ocaq qəfəsi (kolosnik)', 'Колосник', 'Fire grate'],
                            ['alisdirici', 'Alışdırıcı vasitələr', 'Средства для розжига', 'Fire lighters'],
                            ['temizleyici', 'Şüşə və baca təmizləyicisi', 'Очиститель стекла и дымохода', 'Glass and flue cleaner'],
                            ['ventilyator', 'Kamin ventilyatoru (termoelektrik)', 'Каминный вентилятор (термоэлектрический)', 'Stove fan (thermoelectric)'],
                        ]), $other]]),
                        $f('543-material', $n('Material', 'Материал', 'Material'), 'dropdown', $fl + ['options' => [...$opts([
                            ['polad', 'Polad', 'Сталь', 'Steel'],
                            ['cuqun', 'Çuqun', 'Чугун', 'Cast iron'],
                            ['mis-burunc', 'Mis / bürünc', 'Медь / бронза', 'Copper / bronze'],
                            ['suse', 'Şüşə', 'Стекло', 'Glass'],
                            ['deri', 'Dəri / parça', 'Кожа / текстиль', 'Leather / fabric'],
                            ['horme', 'Hörmə (söyüd, rattan)', 'Плетёный (лоза, ротанг)', 'Wicker (willow, rattan)'],
                        ]), $other]]),
                        ['when' => $w('543-nov', 'alet-desti')] + $setCount,
                        $colour,
                        $dims,
                    ]),
                ]),
                $group('qaz-techizati', [
                    ...$card('Y544', 'qaz-borulari-ve-fitinqleri', ['piece', 'lm', 'roll', 'set'], [
                        $f('544-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['boru', 'Boru', 'Труба', 'Pipe'],
                            ['slanq', 'Elastik şlanq (silfon)', 'Гибкий шланг (сильфонный)', 'Flexible hose (corrugated)'],
                            ['dirsek', 'Dirsək', 'Отвод (угольник)', 'Elbow'],
                            ['uclu', 'Üçlük', 'Тройник', 'Tee'],
                            ['mufta', 'Mufta / keçid', 'Муфта / переходник', 'Coupling / adapter'],
                            ['flans', 'Flans', 'Фланец', 'Flange'],
                            ['dielektrik', 'Dielektrik (izolyasiya) muftası', 'Диэлектрическая муфта', 'Dielectric union'],
                            ['elektromufta', 'PE qaynaq fitinqi (elektromufta)', 'Фитинг ПЭ (электросварной)', 'PE electrofusion fitting'],
                        ]), $other]]),
                        $f('544-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => [...$opts([
                            ['polad', 'Polad', 'Сталь', 'Steel'],
                            ['pe', 'Polietilen (PE 80 / PE 100)', 'Полиэтилен (ПЭ 80 / ПЭ 100)', 'Polyethylene (PE 80 / PE 100)'],
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['mis', 'Mis', 'Медь', 'Copper'],
                            ['latun', 'Latun', 'Латунь', 'Brass'],
                            ['rezin', 'Rezin-parça', 'Резинотканевый', 'Rubber-fabric'],
                        ]), $other]]),
                        $fl + $h('Xarici diametr.', 'Наружный диаметр.', 'Outer diameter.') + $diameter,
                        $thread,
                        ['when' => $w('544-nov', 'boru', 'slanq')] + $lengthM,
                        $pressure,
                        $certificate,
                    ]),
                    ...$card('Y545', 'qaz-saygaclari', ['piece'], [
                        $f('545-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['membranli', 'Membranlı (diafraqmalı)', 'Мембранный (диафрагменный)', 'Diaphragm'],
                            ['rotorlu', 'Rotorlu', 'Роторный', 'Rotary'],
                            ['turbinli', 'Turbinli', 'Турбинный', 'Turbine'],
                            ['ultrases', 'Ultrasəs (elektron)', 'Ультразвуковой (электронный)', 'Ultrasonic (electronic)'],
                            ['smart', 'Smart (uzaqdan oxunan)', 'Смарт (с дистанционным считыванием)', 'Smart (remote reading)'],
                            ['kartli', 'Ön ödənişli (kartlı)', 'С предоплатой (карточный)', 'Prepaid (card)'],
                        ])]),
                        $f('545-tipolcu', $n('Tipölçü (G)', 'Типоразмер (G)', 'Size (G)'), 'dropdown', $rf + ['options' => [...$opts([
                            ['g1-6', 'G1,6', 'G1,6', 'G1.6'], ['g2-5', 'G2,5', 'G2,5', 'G2.5'], ['g4', 'G4', 'G4', 'G4'], ['g6', 'G6', 'G6', 'G6'],
                            ['g10', 'G10', 'G10', 'G10'], ['g16', 'G16', 'G16', 'G16'], ['g25', 'G25', 'G25', 'G25'],
                        ]), $otherSize]]),
                        $f('545-maks-serf', $n('Maksimum sərf', 'Максимальный расход', 'Maximum flow'), 'decimal', ['unit' => 'm³/saat']),
                        $thread,
                        $f('545-merkez', $n('Mərkəzlərarası məsafə', 'Межосевое расстояние', 'Centre distance'), 'decimal', ['unit' => 'mm']),
                        $f('545-termokorreksiya', $n('Temperatur korreksiyası', 'Термокоррекция', 'Temperature compensation'), 'dropdown', ['options' => $hasNot]),
                        $pressure,
                        $certificate,
                    ]),
                    ...$card('Y546', 'qaz-kranlari-ve-klapanlari', ['piece'], [
                        $f('546-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['kurevi', 'Kürəvi kran', 'Шаровой кран', 'Ball valve'],
                            ['termozapor', 'Termozapor klapan (KTZ)', 'Клапан термозапорный (КТЗ)', 'Thermal shut-off valve'],
                            ['elektromaqnit', 'Elektromaqnit klapan', 'Электромагнитный клапан', 'Solenoid valve'],
                            ['reduktor', 'Təzyiq tənzimləyicisi (reduktor)', 'Регулятор давления (редуктор)', 'Pressure regulator'],
                            ['tehlukesizlik', 'Təhlükəsizlik (kəsici) klapanı', 'Предохранительно-запорный клапан', 'Safety shut-off valve'],
                            ['eks', 'Əks klapan', 'Обратный клапан', 'Check valve'],
                        ]), $other]]),
                        $rf + $thread,
                        $f('546-material', $n('Material', 'Материал', 'Material'), 'dropdown', $fl + ['options' => [...$opts([
                            ['latun', 'Latun', 'Латунь', 'Brass'],
                            ['polad', 'Polad', 'Сталь', 'Steel'],
                            ['cuqun', 'Çuqun', 'Чугун', 'Cast iron'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                        ]), $other]]),
                        $f('546-qosulma', $n('Qoşulma növü', 'Тип присоединения', 'Connection type'), 'dropdown', ['options' => [...$opts([
                            ['daxili-daxili', 'Daxili – daxili yiv', 'Внутренняя – внутренняя резьба', 'Female – female thread'],
                            ['daxili-xarici', 'Daxili – xarici yiv', 'Внутренняя – наружная резьба', 'Female – male thread'],
                            ['xarici-xarici', 'Xarici – xarici yiv', 'Наружная – наружная резьба', 'Male – male thread'],
                            ['flans', 'Flans', 'Фланец', 'Flanged'],
                            ['qaynaq', 'Qaynaq', 'Под приварку', 'Weld-on'],
                        ]), $other]]),
                        $pressure,
                        $certificate,
                    ]),
                ]),
            ],
        ],

        // ════ Santexnika, su təchizatı və kanalizasiya (547–557) ════════════════
        [
            'section' => 'santexnika-su-techizati-ve-kanalizasiya',
            'groups' => [
                $group('su-techizati-ve-su-temizleme', [
                    ...$card('Y547', 'hidroforlar-ve-nasos-stansiyalari', ['piece', 'set'], [
                        $f('547-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['hidrofor', 'Hidrofor (nasos + hidroakkumulyator)', 'Гидрофор (насос + гидроаккумулятор)', 'Pressure booster with tank'],
                            ['tezlik', 'Tezlik çeviricili stansiya', 'Станция с частотным преобразователем', 'Variable-speed (inverter) station'],
                            ['buster', 'Təzyiq artırıcı nasos (buster)', 'Насос повышения давления (бустер)', 'Booster pump'],
                            ['ejektor', 'Ejektorlu quyu stansiyası', 'Станция с эжектором (для скважин)', 'Ejector well station'],
                            ['coxnasoslu', 'Çoxnasoslu stansiya', 'Многонасосная станция', 'Multi-pump station'],
                        ])]),
                        $rf + $powerW,
                        $rf + $h('Maksimum.', 'Максимальная.', 'Maximum.') + $flow,
                        $f('547-basqi', $n('Maksimum basqı', 'Максимальный напор', 'Maximum head'), 'decimal', $rf + ['unit' => 'm']),
                        $f('547-bak', $n('Hidroakkumulyatorun həcmi', 'Объём гидроаккумулятора', 'Pressure tank volume'), 'decimal', ['unit' => 'l']),
                        $f('547-sorma', $n('Maksimum sorma dərinliyi', 'Макс. глубина всасывания', 'Maximum suction lift'), 'decimal', ['unit' => 'm']),
                        $phase,
                        $f('547-korpus', $n('Korpusun materialı', 'Материал корпуса', 'Housing material'), 'dropdown', ['options' => [...$opts([
                            ['cuqun', 'Çuqun', 'Чугун', 'Cast iron'],
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['plastik', 'Plastik (texnopolimer)', 'Пластик (технополимер)', 'Plastic (technopolymer)'],
                        ]), $other]]),
                        ...$guarantee,
                    ]),
                    ...$card('Y548', 'su-cenleri', ['piece'], [
                        $rf + $hecm,
                        $f('548-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => [...$opts([
                            ['polietilen', 'Polietilen (plastik)', 'Полиэтилен (пластик)', 'Polyethylene (plastic)'],
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['sinkli', 'Sinkli polad', 'Оцинкованная сталь', 'Galvanised steel'],
                            ['stekloplastik', 'Şüşə lifli plastik', 'Стеклопластик', 'Fibreglass (GRP)'],
                        ]), $other]]),
                        $f('548-forma', $n('Forma', 'Форма', 'Shape'), 'dropdown', $rf + ['options' => $opts([
                            ['saquli', 'Şaquli silindr', 'Вертикальный цилиндр', 'Vertical cylinder'],
                            ['ufuqi', 'Üfüqi silindr', 'Горизонтальный цилиндр', 'Horizontal cylinder'],
                            ['kub', 'Kub / düzbucaqlı', 'Кубический / прямоугольный', 'Cube / rectangular'],
                            ['nazik', 'Nazik (divar boyu)', 'Узкий (пристенный)', 'Slim (wall)'],
                            ['yeralti', 'Yeraltı', 'Подземный', 'Underground'],
                        ])]),
                        $f('548-qida-suyu', $n('İçməli su üçün yararlı', 'Пригоден для питьевой воды', 'Potable-water safe'), 'dropdown', ['options' => $yesNo]),
                        $h('Diametr × hündürlük və ya en × dərinlik × hündürlük, mm.', 'Диаметр × высота или ширина × глубина × высота, мм.', 'Diameter × height or width × depth × height, mm.') + $dims,
                        $colour,
                    ]),
                    ...$card('Y549', 'ters-osmos-sistemleri', ['piece', 'set'], [
                        $f('549-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['yuyucu-alti', 'Yuyucu altı (çənli)', 'Под мойку (с баком)', 'Under-sink (with tank)'],
                            ['birbasa', 'Birbaşa axınlı (çənsiz)', 'Прямоточный (без бака)', 'Direct-flow (tankless)'],
                            ['masaustu', 'Masaüstü', 'Настольный', 'Countertop'],
                            ['kommersiya', 'Kommersiya / sənaye', 'Коммерческий / промышленный', 'Commercial / industrial'],
                        ])]),
                        $rf + $stages,
                        $f('549-mehsuldarliq', $n('Məhsuldarlıq', 'Производительность', 'Output'), 'decimal', $rf + ['unit' => 'l/gün']),
                        $f('549-cen', $n('Saxlama çəninin həcmi', 'Объём накопительного бака', 'Storage tank volume'), 'decimal', ['unit' => 'l']),
                        $f('549-komplekt', $n('Komplektə daxildir', 'В комплекте', 'Included'), 'multiselect', ['options' => [...$opts([
                            ['cen', 'Saxlama çəni', 'Накопительный бак', 'Storage tank'],
                            ['kran', 'İçməli su kranı', 'Кран для питьевой воды', 'Drinking water tap'],
                            ['mineralizator', 'Mineralizator', 'Минерализатор', 'Remineraliser'],
                            ['nasos', 'Təzyiq nasosu', 'Помпа', 'Booster pump'],
                            ['reduktor', 'Təzyiq reduktoru', 'Редуктор давления', 'Pressure reducer'],
                            ['sizma', 'Sızma sensoru', 'Датчик протечки', 'Leak sensor'],
                        ]), $notIncluded]]),
                        $f('549-giris-tezyiq', $n('Minimum giriş təzyiqi', 'Минимальное входное давление', 'Minimum inlet pressure'), 'decimal', ['unit' => 'bar']),
                        ...$guarantee,
                    ]),
                    ...$card('Y550', 'su-yumsaldicilar-ve-merkezi-filtrler', ['piece', 'set'], [
                        $f('550-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['ion', 'İon dəyişdirici yumşaldıcı', 'Ионообменный умягчитель', 'Ion-exchange softener'],
                            ['mexaniki', 'Mexaniki magistral filtr (yuyulan)', 'Механический магистральный фильтр (промывной)', 'Mechanical main filter (backwash)'],
                            ['kartric', 'Kartric filtr (kolba)', 'Картриджный фильтр (колба)', 'Cartridge filter (housing)'],
                            ['komur', 'Aktivləşdirilmiş kömür filtri', 'Угольный (сорбционный) фильтр', 'Activated-carbon filter'],
                            ['demir', 'Dəmirsizləşdirici', 'Обезжелезиватель', 'Iron removal filter'],
                            ['uv', 'Ultrabənövşəyi sterilizator', 'УФ-стерилизатор', 'UV steriliser'],
                            ['polifosfat', 'Polifosfat dozatoru', 'Полифосфатный дозатор', 'Polyphosphate dosing filter'],
                            ['maqnit', 'Maqnit / elektromaqnit yumşaldıcı', 'Магнитный / электромагнитный умягчитель', 'Magnetic / electronic conditioner'],
                        ]), $other]]),
                        $fl + $flow,
                        $stages,
                        $thread,
                        $f('550-filtrasiya', $n('Filtrasiya dərəcəsi', 'Степень фильтрации', 'Filtration rating'), 'decimal', ['unit' => 'mkm',
                            'when' => $w('550-nov', 'mexaniki', 'kartric')]),
                        $f('550-kolba', $n('Kolbanın ölçüsü', 'Типоразмер колбы', 'Housing size'), 'dropdown', ['when' => $w('550-nov', 'kartric'), 'options' => [...$opts([
                            ['10-sl', '10″ Slim Line', '10″ Slim Line', '10″ Slim Line'],
                            ['10-bb', '10″ Big Blue', '10″ Big Blue', '10″ Big Blue'],
                            ['20-sl', '20″ Slim Line', '20″ Slim Line', '20″ Slim Line'],
                            ['20-bb', '20″ Big Blue', '20″ Big Blue', '20″ Big Blue'],
                        ]), $otherSize]]),
                        $f('550-regenerasiya', $n('Regenerasiya', 'Регенерация', 'Regeneration'), 'dropdown', ['when' => $w('550-nov', 'ion', 'demir'), 'options' => $opts([
                            ['vaxt', 'Vaxta görə', 'По времени', 'Time-based'],
                            ['hecm', 'Su sərfinə görə', 'По объёму воды', 'Volume-based (metered)'],
                            ['el', 'Əl ilə', 'Ручная', 'Manual'],
                        ])]),
                        $h('Maksimum.', 'Максимальное.', 'Maximum.') + $pressure,
                    ]),
                ]),
                $group('sauna-hamam-ve-spa', [
                    ...$card('Y551', 'sauna-sobalari', ['piece', 'set'], [
                        $f('551-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['elektrik', 'Elektrik', 'Электрическая', 'Electric'],
                            ['odun', 'Odunla', 'Дровяная', 'Wood-burning'],
                        ]), $other]]),
                        $rf + $powerKw,
                        $r + $roomMin,
                        $rf + $roomMax,
                        $f('551-das', $n('Daş tutumu', 'Вместимость камней', 'Stone capacity'), 'decimal', ['unit' => 'kg']),
                        ['when' => $w('551-nov', 'elektrik')] + $phase,
                        ['when' => $w('551-nov', 'elektrik')] + $control,
                        $f('551-montaj', $n('Montaj', 'Монтаж', 'Installation'), 'dropdown', ['options' => $opts([
                            ['divar', 'Divardan asılan', 'Настенная', 'Wall-mounted'],
                            ['doseme', 'Döşəmə', 'Напольная', 'Floor-standing'],
                        ])]),
                        ...$guarantee,
                    ]),
                    ...$card('Y552', 'buxar-generatorlari', ['piece', 'set'], [
                        $rf + $powerKw,
                        $r + $roomMin,
                        $rf + $roomMax,
                        $f('552-buxar', $n('Buxar məhsuldarlığı', 'Производительность пара', 'Steam output'), 'decimal', ['unit' => 'kg/saat']),
                        $r + $phase,
                        $control,
                        $f('552-yuyulma', $n('Avtomatik yuyulma (drenaj)', 'Автоматическая промывка (дренаж)', 'Automatic flushing (drain)'), 'dropdown', ['options' => $hasNot]),
                        $f('552-aroma', $n('Aroma dozatoru', 'Ароматизатор (дозатор)', 'Aroma dosing'), 'dropdown', ['options' => $hasNot]),
                        ...$guarantee,
                    ]),
                    ...$card('Y553', 'sauna-ve-infraqirmizi-kabineler', ['piece', 'set'], [
                        $f('553-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['fin', 'Fin saunası (quru buxar)', 'Финская сауна (сухой пар)', 'Finnish sauna (dry)'],
                            ['iq', 'İnfraqırmızı kabinə', 'Инфракрасная кабина', 'Infrared cabin'],
                            ['kombine', 'Kombinə (fin + İQ)', 'Комбинированная (финская + ИК)', 'Hybrid (Finnish + IR)'],
                            ['barel', 'Çəllək sauna', 'Сауна-бочка', 'Barrel sauna'],
                            ['modul', 'Modul sauna (açıq hava)', 'Модульная сауна (уличная)', 'Modular outdoor sauna'],
                            ['buxar', 'Buxar kabinəsi (hamam)', 'Паровая кабина (хамам)', 'Steam cabin (hammam)'],
                        ])]),
                        $rf + $seats,
                        $fl + $saunaWoods + $wood,
                        $fl + $placement,
                        $h('Soba və ya İQ şüalandırıcıların ümumi gücü.', 'Общая мощность печи или ИК-излучателей.', 'Total power of the heater or IR emitters.') + $powerKw,
                        $f('553-soba', $n('Soba / İQ şüalandırıcılar', 'Печь / ИК-излучатели', 'Heater / IR emitters'), 'dropdown', ['options' => $opts([
                            ['daxildir', 'Komplektə daxildir', 'В комплекте', 'Included'],
                            ['ayrica', 'Ayrıca alınır', 'Приобретается отдельно', 'Sold separately'],
                        ])]),
                        $r + $dims,
                        $phase,
                        ...$guarantee,
                    ]),
                    ...$card('Y554', 'sauna-ucun-taxta-ve-mebel', ['piece', 'pack', 'm2', 'lm', 'set'], [
                        $f('554-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['vaqonka', 'Vaqonka', 'Вагонка', 'Lining board'],
                            ['polok-lovhe', 'Rəf (polok) lövhəsi', 'Доска для полка', 'Bench board'],
                            ['polok-modul', 'Hazır rəf (polok)', 'Готовый полок', 'Ready-made bench'],
                            ['arxaliq', 'Başaltı / arxalıq', 'Подголовник / спинка', 'Headrest / backrest'],
                            ['barmaqliq', 'Döşəmə barmaqlığı', 'Решётка на пол', 'Floor duckboard'],
                            ['abajur', 'İşıq qoruyucusu (abajur)', 'Абажур для светильника', 'Lamp shade'],
                            ['aksesuar', 'Vedrə, çömçə və aksesuarlar', 'Ушат, черпак и аксессуары', 'Bucket, ladle and accessories'],
                        ]), $other]]),
                        $rf + $saunaWoods + $wood,
                        ['when' => $w('554-nov', 'vaqonka', 'polok-lovhe')] + $lumberSizes(['12.5×96', '14×96', '15×90', '28×90', '40×90']) + $section,
                        $lengthM,
                        $fl + $grade,
                        ['when' => $w('554-nov', 'polok-modul', 'arxaliq', 'barmaqliq', 'abajur', 'aksesuar', 'diger')] + $dims,
                    ]),
                    ...$card('Y555', 'sauna-qapilari', ['piece'], [
                        $f('555-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['tam-suse', 'Tam şüşə', 'Цельностеклянная', 'All-glass'],
                            ['cercive-suse', 'Ağac çərçivəli şüşə', 'Стеклянная в деревянной раме', 'Glass in a wooden frame'],
                            ['taxta', 'Taxta (karkaslı)', 'Деревянная (каркасная)', 'Wooden (framed)'],
                        ])]),
                        $f('555-suse', $n('Şüşə', 'Стекло', 'Glass'), 'dropdown', $fl + ['when' => $w('555-nov', 'tam-suse', 'cercive-suse'), 'options' => $opts([
                            ['seffaf', 'Şəffaf', 'Прозрачное', 'Clear'],
                            ['burunc', 'Bürünc (tonlu)', 'Бронза (тонированное)', 'Bronze (tinted)'],
                            ['qrafit', 'Qrafit (boz)', 'Графит (серое)', 'Graphite (grey)'],
                            ['satin', 'Satin (mat)', 'Сатин (матовое)', 'Satin (frosted)'],
                            ['naxisli', 'Naxışlı', 'С рисунком', 'Patterned'],
                        ])]),
                        ['when' => $w('555-nov', 'tam-suse', 'cercive-suse')] + $glassThick,
                        $f('555-qutu', $n('Qutunun materialı', 'Материал коробки', 'Frame material'), 'dropdown', ['options' => $opts([
                            ['agac', 'Ağac', 'Дерево', 'Wood'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                        ])]),
                        ['when' => $w('555-qutu', 'agac')] + $saunaWoods + $wood,
                        $rf + ['presets' => ['600×1900', '700×1900', '700×2000', '800×1900', '800×2000'], 'rules' => ['open' => true]] + $openingSize,
                        $f('555-acilma', $n('Açılma istiqaməti', 'Направление открывания', 'Opening direction'), 'dropdown', ['options' => $opts([
                            ['sol', 'Sol', 'Левое', 'Left'],
                            ['sag', 'Sağ', 'Правое', 'Right'],
                            ['universal', 'Universal (dəyişdirilə bilən)', 'Универсальное', 'Reversible'],
                        ])]),
                    ]),
                    ...$card('Y556', 'hidromassaj-vannalari-ve-spa-hovuzlari', ['piece', 'set'], [
                        $f('556-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['vanna', 'Hidromassaj vannası', 'Гидромассажная ванна', 'Whirlpool bath'],
                            ['spa', 'SPA hovuzu (jakuzi)', 'SPA-бассейн (джакузи)', 'Hot tub (spa)'],
                            ['swim-spa', 'Üzgüçülük SPA (swim spa)', 'Плавательный SPA (swim spa)', 'Swim spa'],
                            ['sisme', 'Şişmə (portativ) SPA', 'Надувной (портативный) SPA', 'Inflatable (portable) spa'],
                        ])]),
                        $rf + $seats,
                        $f('556-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => $materials([
                            'sanitar-akril', 'kvaril', 'akril-das', 'tokme-mermer', 'keramika', 'pvc', 'diger',
                        ])]),
                        $fl + $placement,
                        $r + $dims,
                        $f('556-forsunka', $n('Forsunka sayı', 'Количество форсунок', 'Number of jets'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]),
                        $f('556-qizdirici', $n('Su qızdırıcısı', 'Подогрев воды', 'Water heater'), 'dropdown', ['options' => $hasNot]),
                        $control,
                        ...$guarantee,
                    ]),
                ]),
                $group('unitazlar-ve-bideler', [
                    ...$card('Y557', 'pisuarlar', ['piece', 'set'], [
                        $f('557-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => $materials([
                            'keramika', 'paslanmayan-polad', 'sanitar-akril', 'diger',
                        ])]),
                        $f('557-montaj', $n('Montaj', 'Монтаж', 'Installation'), 'dropdown', $rf + ['options' => $opts([
                            ['asma', 'Divardan asılan', 'Подвесной', 'Wall-hung'],
                            ['doseme', 'Döşəmə', 'Напольный', 'Floor-standing'],
                            ['instalyasiya', 'Gizli instalyasiya ilə', 'С инсталляцией', 'With concealed frame'],
                        ])]),
                        $f('557-su-buraxma', $n('Su buraxma (yuma)', 'Смыв', 'Flushing'), 'dropdown', $rf + ['options' => $opts([
                            ['duyme', 'Düymə (əl ilə)', 'Кнопка (ручной)', 'Push button (manual)'],
                            ['sensor', 'Sensor (avtomatik)', 'Сенсорный (автоматический)', 'Sensor (automatic)'],
                            ['susuz', 'Susuz', 'Безводный', 'Waterless'],
                        ])]),
                        $f('557-su-verilisi', $n('Su verilişi', 'Подвод воды', 'Water inlet'), 'dropdown', ['options' => $opts([
                            ['yuxari', 'Yuxarıdan', 'Сверху', 'Top inlet'],
                            ['arxa', 'Arxadan (gizli)', 'Сзади (скрытый)', 'Rear (concealed)'],
                        ])]),
                        $dims,
                        $colour,
                        $f('557-komplekt', $n('Komplektə daxildir', 'В комплекте', 'Included'), 'multiselect', ['options' => [...$opts([
                            ['sifon', 'Sifon', 'Сифон', 'Trap'],
                            ['klapan', 'Yuma klapanı', 'Смывной клапан', 'Flush valve'],
                            ['berkidici', 'Bərkidicilər', 'Крепёж', 'Fixings'],
                        ]), $notIncluded]]),
                    ]),
                ]),
            ],
        ],

        // ════ Elektrik, işıqlandırma, zəif cərəyan və ağıllı ev (558–568) ════════
        [
            'section' => 'elektrik-isiqlandirma-zeif-cereyan-sistemleri-ve-agilli-ev',
            'groups' => [
                $group('gunes-enerjisi', [
                    ...$card('Y558', 'gunes-panelleri', ['piece', 'set'], [
                        $rf + $h('Nominal (Pmax).', 'Номинальная (Pmax).', 'Rated (Pmax).') + $powerW,
                        $f('558-tip', $n('Hüceyrə tipi', 'Тип ячеек', 'Cell type'), 'dropdown', $rf + ['options' => $opts([
                            ['mono', 'Monokristal', 'Монокристаллическая', 'Monocrystalline'],
                            ['poli', 'Polikristal', 'Поликристаллическая', 'Polycrystalline'],
                            ['nazik', 'Nazik təbəqəli', 'Тонкоплёночная', 'Thin-film'],
                        ])]),
                        $f('558-texnologiya', $n('Texnologiya', 'Технология', 'Technology'), 'multiselect', ['options' => [...$opts([
                            ['perc', 'PERC', 'PERC', 'PERC'],
                            ['topcon', 'TOPCon', 'TOPCon', 'TOPCon'],
                            ['hjt', 'HJT (heterokeçid)', 'HJT (гетеропереход)', 'HJT (heterojunction)'],
                            ['ibc', 'IBC', 'IBC', 'IBC'],
                            ['half-cut', 'Yarım hüceyrə (half-cut)', 'Половинчатые ячейки (half-cut)', 'Half-cut cells'],
                        ]), $other]]),
                        $f('558-bifasial', $n('İkitərəfli (bifasial)', 'Двусторонняя (бифациальная)', 'Bifacial'), 'dropdown', ['options' => $yesNo]),
                        $rf + $efficiency,
                        $f('558-voc', $n('Açıq dövrə gərginliyi (Voc)', 'Напряжение холостого хода (Voc)', 'Open-circuit voltage (Voc)'), 'decimal', ['unit' => 'V']),
                        $r + $h('Uzunluq × en × qalınlıq, mm. Məs. 1722 × 1134 × 30.', 'Длина × ширина × толщина, мм.', 'Length × width × thickness, mm.') + $dims,
                        $weight,
                        $f('558-guc-zemaneti', $n('Güc zəmanəti', 'Гарантия на мощность', 'Power output warranty'), 'decimal', ['unit' => 'il', 'rules' => ['integer' => true]]),
                    ]),
                    ...$card('Y559', 'invertorlar', ['piece', 'set'], [
                        $f('559-tip', $n('Tip', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['sebeke', 'Şəbəkəyə bağlı (on-grid)', 'Сетевой (on-grid)', 'Grid-tied (on-grid)'],
                            ['avtonom', 'Avtonom (off-grid)', 'Автономный (off-grid)', 'Off-grid'],
                            ['hibrid', 'Hibrid', 'Гибридный', 'Hybrid'],
                            ['mikro', 'Mikroinvertor', 'Микроинвертор', 'Microinverter'],
                        ])]),
                        $rf + $h('Nominal çıxış gücü.', 'Номинальная выходная мощность.', 'Rated output power.') + $powerKw,
                        $rf + $phase,
                        $f('559-mppt', $n('MPPT sayı', 'Количество MPPT', 'MPPT trackers'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]),
                        $f('559-akb-gerginlik', $n('Akkumulyator gərginliyi', 'Напряжение АКБ', 'Battery voltage'), 'dropdown', ['when' => $w('559-tip', 'avtonom', 'hibrid'), 'options' => $opts([
                            ['12', '12 V', '12 В', '12 V'], ['24', '24 V', '24 В', '24 V'], ['48', '48 V', '48 В', '48 V'],
                            ['hv', 'Yüksək gərginlikli (HV)', 'Высоковольтная (HV)', 'High-voltage (HV)'],
                        ])]),
                        $h('Maksimum.', 'Максимальный.', 'Maximum.') + $efficiency,
                        $f('559-monitorinq', $n('Wi-Fi / tətbiq ilə monitorinq', 'Мониторинг по Wi-Fi / в приложении', 'Wi-Fi / app monitoring'), 'dropdown', ['options' => $hasNot]),
                        ...$guarantee,
                    ]),
                    ...$card('Y560', 'enerji-saxlama-akkumulyatorlari', ['piece', 'set'], [
                        $f('560-tutum', $n('Enerji tutumu', 'Энергоёмкость', 'Energy capacity'), 'decimal', $rf + ['unit' => 'kWh']),
                        $f('560-kimya', $n('Kimyəvi tərkib', 'Химия', 'Chemistry'), 'dropdown', $rf + ['options' => [...$opts([
                            ['lifepo4', 'LiFePO4', 'LiFePO4', 'LiFePO4'],
                            ['nmc', 'Litium-ion (NMC)', 'Литий-ионный (NMC)', 'Lithium-ion (NMC)'],
                            ['agm', 'Qurğuşun-turşu AGM', 'Свинцово-кислотный AGM', 'Lead-acid AGM'],
                            ['gel', 'Gel', 'Гелевый', 'Gel'],
                            ['opzv', 'OPzV / OPzS', 'OPzV / OPzS', 'OPzV / OPzS'],
                        ]), $other]]),
                        $rf + $h('Nominal.', 'Номинальное.', 'Nominal.') + $voltage,
                        $batteryAh,
                        $f('560-dovr', $n('Dövr sayı (ömür)', 'Количество циклов (ресурс)', 'Cycle life'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true]]),
                        $f('560-dod', $n('Boşalma dərinliyi (DoD)', 'Глубина разряда (DoD)', 'Depth of discharge (DoD)'), 'decimal', ['unit' => '%', 'rules' => ['max' => 100]]),
                        $f('560-montaj', $n('Montaj', 'Монтаж', 'Installation'), 'dropdown', ['options' => $opts([
                            ['divar', 'Divara', 'Настенный', 'Wall-mounted'],
                            ['doseme', 'Döşəmə (stend)', 'Напольный (стойка)', 'Floor (stack)'],
                            ['rack', 'Server şkafı (19″ rack)', 'Серверная стойка (19″)', '19″ rack'],
                        ])]),
                        ...$guarantee,
                    ]),
                    ...$card('Y561', 'gunes-su-qizdiricilari', ['piece', 'set'], [
                        $f('561-tip', $n('Kollektorun tipi', 'Тип коллектора', 'Collector type'), 'dropdown', $rf + ['options' => $opts([
                            ['vakuum', 'Vakuum borulu', 'Вакуумный трубчатый', 'Evacuated tube'],
                            ['heat-pipe', 'İstilik borulu (heat pipe)', 'С тепловыми трубками (heat pipe)', 'Heat pipe'],
                            ['yasti', 'Yastı (panel)', 'Плоский (панельный)', 'Flat plate'],
                        ])]),
                        $f('561-sistem', $n('Sistem', 'Система', 'System'), 'dropdown', $rf + ['options' => $opts([
                            ['tezyiqli', 'Təzyiqli (bağlı)', 'Напорная (закрытая)', 'Pressurised (closed)'],
                            ['tezyiqsiz', 'Təzyiqsiz (açıq)', 'Безнапорная (открытая)', 'Unpressurised (open)'],
                            ['split', 'Split (ayrı çən)', 'Сплит (отдельный бак)', 'Split (separate tank)'],
                            ['kollektor', 'Yalnız kollektor (çənsiz)', 'Только коллектор (без бака)', 'Collector only (no tank)'],
                        ])]),
                        $rf + $h('Çənin həcmi.', 'Объём бака.', 'Tank volume.') + ['when' => $w('561-sistem', 'tezyiqli', 'tezyiqsiz', 'split')] + $hecm,
                        $f('561-boru', $n('Boru sayı', 'Количество трубок', 'Number of tubes'), 'decimal', ['unit' => 'ədəd', 'rules' => ['integer' => true],
                            'when' => $w('561-tip', 'vakuum', 'heat-pipe')]),
                        $f('561-absorber', $n('Absorber sahəsi', 'Площадь абсорбера', 'Absorber area'), 'decimal', ['unit' => 'm²']),
                        $f('561-bak-material', $n('Çənin materialı', 'Материал бака', 'Tank material'), 'dropdown', ['when' => $w('561-sistem', 'tezyiqli', 'tezyiqsiz', 'split'), 'options' => [...$opts([
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['emalli-polad', 'Emallı polad', 'Эмалированная сталь', 'Enamelled steel'],
                        ]), $other]]),
                        $f('561-ten', $n('Elektrik qızdırıcısı (TEN)', 'Электронагреватель (ТЭН)', 'Electric backup heater'), 'dropdown', ['options' => $hasNot]),
                        ...$guarantee,
                    ]),
                ]),
                $group('guc-elektrik-sistemleri', [
                    ...$card('Y562', 'elektromobil-sarj-stansiyalari', ['piece', 'set'], [
                        $f('562-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['wallbox', 'AC divar stansiyası (wallbox)', 'Настенная AC-станция (wallbox)', 'AC wallbox'],
                            ['ac-dayaq', 'AC dayaq stansiyası', 'Напольная AC-станция', 'AC pedestal'],
                            ['dc', 'DC sürətli stansiya', 'Быстрая DC-станция', 'DC fast charger'],
                            ['portativ', 'Portativ şarj cihazı', 'Портативное зарядное устройство', 'Portable charger'],
                        ])]),
                        $rf + $powerKw,
                        $f('562-konnektor', $n('Konnektor', 'Разъём', 'Connector'), 'multiselect', $rf + ['options' => $opts([
                            ['type1', 'Type 1', 'Type 1', 'Type 1'],
                            ['type2', 'Type 2', 'Type 2', 'Type 2'],
                            ['ccs2', 'CCS2', 'CCS2', 'CCS2'],
                            ['ccs1', 'CCS1', 'CCS1', 'CCS1'],
                            ['chademo', 'CHAdeMO', 'CHAdeMO', 'CHAdeMO'],
                            ['gbt-ac', 'GB/T AC', 'GB/T AC', 'GB/T AC'],
                            ['gbt-dc', 'GB/T DC', 'GB/T DC', 'GB/T DC'],
                            ['nacs', 'NACS (Tesla)', 'NACS (Tesla)', 'NACS (Tesla)'],
                            ['suko', 'Məişət rozetkası (Schuko)', 'Бытовая розетка (Schuko)', 'Household socket (Schuko)'],
                        ])]),
                        $r + $phase,
                        $f('562-cereyan', $n('Maksimum cərəyan', 'Максимальный ток', 'Maximum current'), 'decimal', ['unit' => 'A']),
                        $f('562-kabel', $n('Kabel', 'Кабель', 'Cable'), 'dropdown', ['options' => $opts([
                            ['sabit', 'Sabit kabelli', 'С кабелем', 'Tethered cable'],
                            ['rozetka', 'Rozetkalı (kabelsiz)', 'С розеткой (без кабеля)', 'Socket (untethered)'],
                        ])]),
                        $f('562-kabel-uzunluq', $n('Kabelin uzunluğu', 'Длина кабеля', 'Cable length'), 'decimal', ['unit' => 'm', 'when' => $w('562-kabel', 'sabit')]),
                        $f('562-qosulma', $n('Qoşulma və idarəetmə', 'Связь и управление', 'Connectivity and control'), 'multiselect', ['options' => [...$opts([
                            ['wifi', 'Wi-Fi', 'Wi-Fi', 'Wi-Fi'],
                            ['ethernet', 'Ethernet', 'Ethernet', 'Ethernet'],
                            ['4g', '4G / LTE', '4G / LTE', '4G / LTE'],
                            ['ocpp', 'OCPP', 'OCPP', 'OCPP'],
                            ['rfid', 'RFID kart', 'RFID-карта', 'RFID card'],
                            ['tetbiq', 'Tətbiq', 'Приложение', 'App'],
                        ]), $none]]),
                        $ip,
                        ...$guarantee,
                    ]),
                    ...$card('Y563', 'torpaqlama-ve-ildirimoturme', ['piece', 'set', 'lm'], [
                        $f('563-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['cubuq', 'Torpaqlama çubuğu (elektrod)', 'Заземляющий стержень (электрод)', 'Earth rod'],
                            ['modul-dest', 'Modul torpaqlama dəsti', 'Модульный комплект заземления', 'Modular earthing kit'],
                            ['zolaq', 'Torpaqlama zolağı / şinası', 'Заземляющая полоса / шина', 'Earthing strip / bar'],
                            ['mil', 'İldırımqəbuledici mil', 'Молниеприёмник', 'Air terminal (lightning rod)'],
                            ['naqil', 'Endirici naqil', 'Токоотвод', 'Down conductor'],
                            ['sixac', 'Sıxac və birləşdiricilər', 'Зажимы и соединители', 'Clamps and connectors'],
                            ['elektrolit', 'Elektrolitik torpaqlama', 'Электролитическое заземление', 'Electrolytic earthing'],
                        ]), $other]]),
                        $f('563-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => [...$opts([
                            ['misli-polad', 'Mis örtüklü polad', 'Омеднённая сталь', 'Copper-bonded steel'],
                            ['sinkli', 'Sinkli polad', 'Оцинкованная сталь', 'Galvanised steel'],
                            ['mis', 'Mis', 'Медь', 'Copper'],
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                        ]), $other]]),
                        $h('Çubuq, mil və naqil üçün.', 'Для стержня, мачты и проводника.', 'For rods, air terminals and conductors.') + $diameter,
                        $lengthM,
                        ['when' => $w('563-nov', 'modul-dest')] + $setCount,
                        $h('Məs. IEC 62305, EN 62561.', 'Напр. IEC 62305, EN 62561.', 'E.g. IEC 62305, EN 62561.') + $standard,
                    ]),
                    ...$card('Y564', 'elektrik-saygaclari', ['piece'], [
                        $f('564-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['elektron', 'Elektron', 'Электронный', 'Electronic'],
                            ['smart', 'Smart (uzaqdan oxunan)', 'Смарт (дистанционное считывание)', 'Smart (remote reading)'],
                            ['kartli', 'Ön ödənişli (kartlı)', 'С предоплатой (карточный)', 'Prepaid (card)'],
                            ['induksiya', 'İnduksiyalı', 'Индукционный', 'Electromechanical (induction)'],
                        ])]),
                        $rf + $phase,
                        $f('564-tarif', $n('Tarif', 'Тарифность', 'Tariffs'), 'dropdown', $fl + ['options' => $opts([
                            ['1', 'Birtarifli', 'Однотарифный', 'Single-rate'],
                            ['2', 'İkitarifli', 'Двухтарифный', 'Two-rate'],
                            ['cox', 'Çoxtarifli', 'Многотарифный', 'Multi-rate'],
                        ])]),
                        $f('564-cereyan', $n('Nominal (maksimum) cərəyan', 'Номинальный (максимальный) ток', 'Rated (maximum) current'), 'text')
                            + $h('Məs. 5(60) A.', 'Напр. 5(60) А.', 'E.g. 5(60) A.'),
                        $f('564-deqiqlik', $n('Dəqiqlik sinfi', 'Класс точности', 'Accuracy class'), 'dropdown', ['options' => $opts([
                            ['0-5', '0,5', '0,5', '0.5'], ['1', '1', '1', '1'], ['2', '2', '2', '2'],
                        ])]),
                        $f('564-montaj', $n('Montaj', 'Монтаж', 'Installation'), 'dropdown', ['options' => $opts([
                            ['din', 'DIN relsə', 'На DIN-рейку', 'DIN rail'],
                            ['panel', 'Panelə (vintlə)', 'На щит (винты)', 'Panel (screw-fixed)'],
                        ])]),
                        $f('564-interfeys', $n('İnterfeys', 'Интерфейс', 'Interface'), 'multiselect', ['options' => [...$opts([
                            ['rs485', 'RS-485', 'RS-485', 'RS-485'],
                            ['plc', 'PLC', 'PLC', 'PLC'],
                            ['gsm', 'GSM / GPRS', 'GSM / GPRS', 'GSM / GPRS'],
                            ['optik', 'Optik port', 'Оптический порт', 'Optical port'],
                            ['lora', 'LoRaWAN', 'LoRaWAN', 'LoRaWAN'],
                        ]), $none]]),
                    ]),
                ]),
                $group('yangin-tehlukesizliyi', [
                    ...$card('Y565', 'odsondurenler', ['piece', 'set'], [
                        $f('565-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['toz', 'Toz (OP)', 'Порошковый (ОП)', 'Powder (dry chemical)'],
                            ['co2', 'Karbon qazı (OU, CO₂)', 'Углекислотный (ОУ, CO₂)', 'Carbon dioxide (CO₂)'],
                            ['kopuk', 'Hava-köpük (OVP)', 'Воздушно-пенный (ОВП)', 'Foam'],
                            ['su', 'Su / su-emulsiya (OV)', 'Водный / водоэмульсионный (ОВ)', 'Water / water mist'],
                            ['avtomatik', 'Avtomatik modul (asılan)', 'Автоматический модуль (подвесной)', 'Automatic module (hanging)'],
                        ])]),
                        $f('565-kutle', $n('Doldurma kütləsi', 'Масса заряда', 'Charge weight'), 'decimal', $r + ['unit' => 'kg', 'when' => $w('565-nov', 'toz', 'co2', 'avtomatik')]),
                        $f('565-hecm', $n('Doldurma həcmi', 'Объём заряда', 'Charge volume'), 'decimal', $r + ['unit' => 'l', 'when' => $w('565-nov', 'kopuk', 'su')]),
                        $rf + $fireClass,
                        $f('565-dasinma', $n('Daşınma', 'Исполнение', 'Mobility'), 'dropdown', $fl + ['options' => $opts([
                            ['el', 'Əl', 'Ручной', 'Portable'],
                            ['seyyar', 'Səyyar (təkərli)', 'Передвижной (на колёсах)', 'Wheeled'],
                            ['stasionar', 'Stasionar', 'Стационарный', 'Fixed'],
                        ])]),
                        $certificate,
                    ]),
                    ...$card('Y566', 'yangin-skaflari-ve-avadanligi', ['piece', 'set'], [
                        $f('566-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['kran-skafi', 'Yanğın kranı şkafı', 'Шкаф пожарного крана (ШПК)', 'Fire hose cabinet'],
                            ['odsonduren-skafi', 'Odsöndürən şkafı', 'Шкаф для огнетушителя', 'Extinguisher cabinet'],
                            ['slanq', 'Yanğın şlanqı (rukav)', 'Пожарный рукав', 'Fire hose'],
                            ['stvol', 'Yanğın lüləsi (stvol)', 'Пожарный ствол', 'Branch pipe (nozzle)'],
                            ['kran', 'Yanğın kranı (ventil)', 'Пожарный кран (вентиль)', 'Fire hydrant valve'],
                            ['baslik', 'Birləşdirici başlıq', 'Соединительная головка', 'Hose coupling'],
                            ['lovhe', 'Yanğın lövhəsi (stend)', 'Пожарный щит', 'Fire point board'],
                            ['yorgan', 'Yanğın yorğanı', 'Противопожарное полотно', 'Fire blanket'],
                            ['qum-qutusu', 'Qum qutusu, vedrə, kürək', 'Ящик для песка, ведро, лопата', 'Sand box, bucket, shovel'],
                        ]), $other]]),
                        $f('566-material', $n('Material', 'Материал', 'Material'), 'dropdown', ['options' => [...$opts([
                            ['polad', 'Polad (rənglənmiş)', 'Сталь (окрашенная)', 'Steel (painted)'],
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                            ['plastik', 'Plastik', 'Пластик', 'Plastic'],
                            ['parca', 'Sintetik parça (rezinli)', 'Синтетическая ткань (прорезиненная)', 'Synthetic fabric (rubber-lined)'],
                        ]), $other]]),
                        $f('566-dn', $n('Şərti keçid (DN)', 'Условный проход (DN)', 'Nominal size (DN)'), 'dropdown', $fl + ['when' => $w('566-nov', 'slanq', 'stvol', 'kran', 'baslik', 'kran-skafi'), 'options' => [...$opts([
                            ['dn25', 'DN25', 'DN25', 'DN25'], ['dn50', 'DN50', 'DN50', 'DN50'], ['dn65', 'DN65', 'DN65', 'DN65'], ['dn80', 'DN80', 'DN80', 'DN80'],
                        ]), $otherSize]]),
                        ['when' => $w('566-nov', 'slanq')] + $lengthM,
                        $f('566-montaj', $n('Montaj', 'Монтаж', 'Installation'), 'dropdown', ['when' => $w('566-nov', 'kran-skafi', 'odsonduren-skafi', 'lovhe'), 'options' => $opts([
                            ['asma', 'Asma', 'Навесной', 'Surface-mounted'],
                            ['iceri', 'İçəriquraşdırılan', 'Встраиваемый', 'Recessed'],
                            ['doseme', 'Döşəmə', 'Напольный', 'Floor-standing'],
                        ])]),
                        $dims,
                        $certificate,
                    ]),
                    ...$card('Y567', 'sprinkler-ve-avtomatik-sondurme', ['piece', 'set'], [
                        $f('567-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['sprinkler', 'Sprinkler (çiləyici)', 'Спринклер (ороситель)', 'Sprinkler head'],
                            ['drencer', 'Drençer', 'Дренчер', 'Deluge nozzle'],
                            ['klapan', 'Siqnal-idarəetmə klapanı (qovşaq)', 'Узел управления (сигнальный клапан)', 'Alarm valve station'],
                            ['nasos', 'Yanğın nasos stansiyası', 'Пожарная насосная станция', 'Fire pump set'],
                            ['qaz-modul', 'Qazla söndürmə modulu', 'Модуль газового пожаротушения', 'Gas suppression module'],
                            ['toz-modul', 'Tozla söndürmə modulu', 'Модуль порошкового пожаротушения', 'Powder suppression module'],
                            ['aerozol', 'Aerozol generatoru', 'Генератор аэрозоля', 'Aerosol generator'],
                            ['panel', 'Söndürmə idarəetmə paneli', 'Прибор управления пожаротушением', 'Suppression control panel'],
                        ]), $other]]),
                        $f('567-madde', $n('Söndürücü maddə', 'Огнетушащее вещество', 'Extinguishing agent'), 'dropdown', $fl + ['options' => $opts([
                            ['su', 'Su', 'Вода', 'Water'],
                            ['kopuk', 'Köpük', 'Пена', 'Foam'],
                            ['qaz', 'Qaz (inert, FM-200, Novec)', 'Газ (инертный, FM-200, Novec)', 'Gas (inert, FM-200, Novec)'],
                            ['toz', 'Toz', 'Порошок', 'Powder'],
                            ['aerozol', 'Aerozol', 'Аэрозоль', 'Aerosol'],
                        ])]),
                        $fireClass,
                        $f('567-temp', $n('İşə düşmə temperaturu', 'Температура срабатывания', 'Activation temperature'), 'decimal', ['unit' => '°C',
                            'when' => $w('567-nov', 'sprinkler')]),
                        $thread,
                        $f('567-sahe', $n('Qorunan sahə', 'Защищаемая площадь', 'Protected area'), 'decimal', ['unit' => 'm²']),
                        $certificate,
                    ]),
                    ...$card('Y568', 'qeza-ve-evakuasiya-isiqlandirmasi', ['piece', 'set'], [
                        $f('568-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['gosterici', 'Evakuasiya göstəricisi («Çıxış»)', 'Эвакуационный указатель («Выход»)', 'Exit sign'],
                            ['isiq', 'Qəza işığı', 'Аварийный светильник', 'Emergency luminaire'],
                            ['projektor', 'Qəza projektoru', 'Аварийный прожектор', 'Emergency floodlight'],
                            ['modul', 'Qəza bloku (lampa üçün)', 'Блок аварийного питания', 'Emergency conversion kit'],
                        ])]),
                        $f('568-rejim', $n('İş rejimi', 'Режим работы', 'Operating mode'), 'dropdown', $fl + ['options' => $opts([
                            ['daimi', 'Daimi (maintained)', 'Постоянного действия', 'Maintained'],
                            ['qeyri-daimi', 'Qeyri-daimi (non-maintained)', 'Непостоянного действия', 'Non-maintained'],
                            ['kombine', 'Kombinə', 'Комбинированный', 'Combined'],
                        ])]),
                        $f('568-muddet', $n('Avtonom iş müddəti', 'Время автономной работы', 'Battery backup time'), 'decimal', $rf + ['unit' => 'saat']),
                        $powerW,
                        $f('568-montaj', $n('Montaj', 'Монтаж', 'Installation'), 'dropdown', ['options' => $opts([
                            ['tavan', 'Tavan', 'Потолочный', 'Ceiling'],
                            ['divar', 'Divar', 'Настенный', 'Wall'],
                            ['asma', 'Asma', 'Подвесной', 'Suspended'],
                            ['iceri', 'İçəriquraşdırılan', 'Встраиваемый', 'Recessed'],
                        ])]),
                        $ip,
                        $certificate,
                    ]),
                ]),
            ],
        ],

        // ════ Qapılar, pəncərələr və şüşələmə (569–577) ═════════════════════════
        [
            'section' => 'qapilar-pencereler-ve-suseleme',
            'groups' => [
                $group('pillekenler-ve-meheccerler', [
                    ...$card('Y569', 'hazir-ve-modul-pillekenler', ['piece', 'set'], [
                        $f('569-konstruksiya', $n('Konstruksiya', 'Конструкция', 'Design'), 'dropdown', $rf + ['options' => $opts([
                            ['duz', 'Düz (bir marşlı)', 'Прямая (одномаршевая)', 'Straight (single flight)'],
                            ['l', 'L-şəkilli (90° dönmə)', 'Г-образная (поворот 90°)', 'L-shaped (90° turn)'],
                            ['u', 'U-şəkilli (180° dönmə)', 'П-образная (поворот 180°)', 'U-shaped (180° turn)'],
                            ['donme-pille', 'Dönmə pilləli', 'С забежными ступенями', 'Winder'],
                            ['modul', 'Modul (mərkəzi kosour)', 'Модульная (центральный косоур)', 'Modular (central stringer)'],
                        ])]),
                        $rf + $stairFrame,
                        $rf + $treadMaterial,
                        $r + $rise,
                        $r + $flightWidth,
                        $steps,
                        $fl + $railIncluded,
                        $madeTo,
                    ], $toOrder),
                    ...$card('Y570', 'vintli-pillekenler', ['piece', 'set'], [
                        $f('570-diametr', $n('Diametr', 'Диаметр', 'Diameter'), 'decimal', $rf + ['unit' => 'mm']),
                        $r + $rise,
                        $rf + $stairFrame,
                        $rf + $treadMaterial,
                        $steps,
                        $f('570-istiqamet', $n('Fırlanma istiqaməti', 'Направление вращения', 'Turn direction'), 'dropdown', ['options' => $opts([
                            ['saat', 'Saat əqrəbi istiqamətində', 'По часовой стрелке', 'Clockwise'],
                            ['eks', 'Saat əqrəbinin əksinə', 'Против часовой стрелки', 'Anticlockwise'],
                        ])]),
                        $railIncluded,
                        $madeTo,
                    ], $toOrder),
                    ...$card('Y571', 'mansard-pillekenleri', ['piece'], [
                        $f('571-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['qatlanan', 'Qatlanan (seksiyalı)', 'Складная (секционная)', 'Folding (sectional)'],
                            ['qayci', 'Qayçı tipli', 'Ножничная', 'Scissor'],
                            ['teleskopik', 'Teleskopik', 'Телескопическая', 'Telescopic'],
                            ['surusen', 'Sürüşən', 'Раздвижная', 'Sliding'],
                        ])]),
                        $f('571-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => $opts([
                            ['agac', 'Ağac', 'Дерево', 'Wood'],
                            ['polad', 'Metal (polad)', 'Металл (сталь)', 'Metal (steel)'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                        ])]),
                        $f('571-lyuk', $n('Lyukun ölçüsü (en × uzunluq)', 'Размер люка (ширина × длина)', 'Hatch size (width × length)'), 'size', $r + ['unit' => 'mm',
                            'presets' => ['600×1200', '700×1200', '600×1300', '700×1300', '700×1400', '800×1300'], 'rules' => ['open' => true]]),
                        $f('571-hundurluk', $n('Tavanın maksimum hündürlüyü', 'Максимальная высота потолка', 'Maximum ceiling height'), 'decimal', $rf + ['unit' => 'mm']),
                        $f('571-izolyasiya', $n('Lyukun istilik izolyasiyası', 'Утепление люка', 'Hatch insulation'), 'dropdown', ['options' => $opts([
                            ['var', 'İzolyasiyalı', 'Утеплённый', 'Insulated'],
                            ['yoxdur', 'İzolyasiyasız', 'Без утепления', 'Uninsulated'],
                        ])]),
                        $maxLoad,
                        $steps,
                    ]),
                    ...$card('Y572', 'pilleken-pilleleri-ve-uzlukleri', ['piece', 'set'], [
                        $f('572-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['pille', 'Pillə (basma hissə)', 'Проступь', 'Tread'],
                            ['qaldirici', 'Qaldırıcı (kontrpillə)', 'Подступенок', 'Riser'],
                            ['dest', 'Pillə + qaldırıcı dəsti', 'Комплект: ступень + подступенок', 'Tread and riser set'],
                            ['meydanca', 'Meydança lövhəsi', 'Площадка', 'Landing board'],
                            ['uzluk', 'Pillə üzlüyü (köhnə pillənin üstünə)', 'Накладка на ступень (реновация)', 'Tread overlay (renovation)'],
                        ])]),
                        $rf + $treadMaterial,
                        $r + $lengthMm,
                        $f('572-en', $n('En (dərinlik)', 'Ширина (глубина)', 'Width (depth)'), 'decimal', $r + ['unit' => 'mm']),
                        $r + $fl + $thickness,
                        $f('572-seth', $n('Səth', 'Поверхность', 'Finish'), 'dropdown', ['options' => $opts([
                            ['lak', 'Lak', 'Лак', 'Lacquered'],
                            ['yag', 'Yağ / mum', 'Масло / воск', 'Oiled / waxed'],
                            ['boyali', 'Boyalı', 'Окрашенная', 'Painted'],
                            ['xam', 'Emal olunmamış', 'Без покрытия', 'Unfinished'],
                            ['cilali', 'Cilalanmış', 'Полированная', 'Polished'],
                            ['surusme', 'Sürüşməyə qarşı', 'Противоскользящая', 'Anti-slip'],
                        ])]),
                    ]),
                    ...$card('Y573', 'suse-meheccerler', ['lm', 'm2', 'piece', 'set'], [
                        $f('573-sistem', $n('Sistem', 'Система', 'System'), 'dropdown', $rf + ['options' => $opts([
                            ['profil', 'Alt profilli (U-profil)', 'С нижним профилем (U-профиль)', 'Base channel (U-profile)'],
                            ['noqtevi', 'Nöqtəvi bərkitmə (spider / tutacaq)', 'Точечное крепление (спайдеры / держатели)', 'Point-fixed (spiders / clamps)'],
                            ['direkli', 'Dirəkli (stoykalar)', 'На стойках', 'Post-mounted'],
                        ])]),
                        $rf + $railMount,
                        $r + $railHeight,
                        $rf + $glassThick,
                        $f('573-suse-novu', $n('Şüşənin növü', 'Тип стекла', 'Glass type'), 'dropdown', ['options' => $opts([
                            ['temper', 'Möhkəmləndirilmiş (temperli)', 'Закалённое', 'Tempered'],
                            ['tripleks', 'Tripleks (laminatlı)', 'Триплекс', 'Laminated'],
                            ['temper-tripleks', 'Temperli tripleks', 'Закалённый триплекс', 'Tempered laminated'],
                        ])]),
                        $f('573-furnitura', $n('Furnituranın materialı', 'Материал фурнитуры', 'Hardware material'), 'dropdown', ['options' => [...$opts([
                            ['aisi304', 'Paslanmayan polad AISI 304', 'Нержавеющая сталь AISI 304', 'Stainless steel AISI 304'],
                            ['aisi316', 'Paslanmayan polad AISI 316', 'Нержавеющая сталь AISI 316', 'Stainless steel AISI 316'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                        ]), $other]]),
                        $f('573-tutacaq', $n('Tutacaq (poruçen)', 'Поручень', 'Handrail'), 'dropdown', ['options' => $included]),
                        $madeTo,
                    ], $toOrder),
                    ...$card('Y574', 'metal-ve-taxta-meheccerler', ['lm', 'piece', 'set'], [
                        $f('574-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => [...$opts([
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['qara-polad', 'Qara polad (boyalı)', 'Чёрная сталь (окрашенная)', 'Mild steel (painted)'],
                            ['doyme', 'Bədii döymə', 'Художественная ковка', 'Wrought iron (forged)'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                            ['agac', 'Ağac', 'Дерево', 'Wood'],
                            ['kombine', 'Kombinə (metal + ağac)', 'Комбинированное (металл + дерево)', 'Combined (metal + wood)'],
                        ]), $other]]),
                        $rf + $railMount,
                        $r + $railHeight,
                        $f('574-doldurma', $n('Doldurma', 'Заполнение', 'Infill'), 'dropdown', $fl + ['options' => [...$opts([
                            ['balyasin', 'Şaquli balyasinlər', 'Вертикальные балясины', 'Vertical balusters'],
                            ['riqel', 'Üfüqi riqellər (boru / tros)', 'Горизонтальные ригели (труба / трос)', 'Horizontal rails (tube / cable)'],
                            ['suse', 'Şüşə', 'Стекло', 'Glass'],
                            ['perforasiya', 'Perforasiyalı / dekorativ lövhə', 'Перфорированный / декоративный лист', 'Perforated / decorative panel'],
                            ['naxis', 'Döymə naxış', 'Кованый узор', 'Forged pattern'],
                        ]), $other]]),
                        $metalFinish,
                        $colour,
                        $madeTo,
                    ], $toOrder),
                    ...$card('Y575', 'meheccer-tutacaqlari-ve-furniturasi', ['piece', 'lm', 'set', 'pack'], [
                        $f('575-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['tutacaq', 'Tutacaq (poruçen)', 'Поручень', 'Handrail'],
                            ['direk', 'Dirək (stoyka)', 'Стойка', 'Post'],
                            ['balyasin', 'Balyasin', 'Балясина', 'Baluster'],
                            ['suse-tutacagi', 'Şüşə tutacağı (klemp / spider)', 'Стеклодержатель (зажим / спайдер)', 'Glass clamp (clamp / spider)'],
                            ['u-profil', 'U-profil', 'U-профиль', 'U-channel'],
                            ['kronsteyn', 'Tutacaq kronşteyni', 'Кронштейн поручня', 'Handrail bracket'],
                            ['birlesdirici', 'Birləşdirici / dirsək', 'Соединитель / угол', 'Connector / elbow'],
                            ['tixac', 'Tıxac (qapaq)', 'Заглушка', 'End cap'],
                        ]), $other]]),
                        $f('575-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => [...$opts([
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                            ['agac', 'Ağac', 'Дерево', 'Wood'],
                            ['latun', 'Latun', 'Латунь', 'Brass'],
                            ['pvc', 'PVC', 'ПВХ', 'PVC'],
                            ['qara-polad', 'Qara polad', 'Чёрная сталь', 'Mild steel'],
                        ]), $other]]),
                        $fl + $h('Boru diametri və ya profilin ölçüsü.', 'Диаметр трубы или размер профиля.', 'Tube diameter or profile size.') + $diameter,
                        $lengthMm,
                        $metalFinish,
                        $f('575-suse', $n('Uyğun şüşə qalınlığı', 'Подходящая толщина стекла', 'Fits glass thickness'), 'text', ['when' => $w('575-nov', 'suse-tutacagi', 'u-profil')]
                            + $h('Məs. 8–12 mm.', 'Напр. 8–12 мм.', 'E.g. 8–12 mm.')),
                    ]),
                ]),
                $group('qapilar', [
                    ...$card('Y576', 'qaraj-qapilari', ['piece', 'set'], [
                        $f('576-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['seksiyali', 'Seksiyalı', 'Секционные', 'Sectional'],
                            ['rolet', 'Rolet (rulonlu)', 'Рулонные', 'Roller'],
                            ['qanadli', 'Qanadlı (yelləncək)', 'Распашные', 'Swing'],
                            ['surusen', 'Sürüşən (yan)', 'Откатные', 'Sliding'],
                            ['qalxan-donen', 'Qalxan-dönən', 'Подъёмно-поворотные', 'Up-and-over'],
                        ])]),
                        $r + ['presets' => ['2500×2125', '2500×2250', '2750×2125', '3000×2125', '3000×2250', '3000×2500'], 'rules' => ['open' => true]] + $openingSize,
                        $fl + $doorInsulation,
                        $rf + $automation,
                        $f('576-material', $n('Material', 'Материал', 'Material'), 'dropdown', ['options' => [...$opts([
                            ['sendvic', 'Polad sendviç panel', 'Стальные сэндвич-панели', 'Steel sandwich panel'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                            ['polad', 'Polad (profil)', 'Сталь (профиль)', 'Steel (profiled)'],
                            ['agac', 'Ağac', 'Дерево', 'Wood'],
                        ]), $other]]),
                        $f('576-panel', $n('Panelin / lamelin qalınlığı', 'Толщина панели / ламели', 'Panel / slat thickness'), 'decimal', ['unit' => 'mm']),
                        $colour,
                        $madeTo,
                    ], $toOrder),
                ]),
                $group('pencere-bloklari', [
                    ...$card('Y577', 'qoruyucu-rolletler', ['piece', 'm2', 'set'], [
                        $f('577-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['pencere', 'Pəncərə rolleti', 'Оконная роллета', 'Window shutter'],
                            ['qapi', 'Qapı rolleti', 'Дверная роллета', 'Door shutter'],
                            ['vitrin', 'Vitrin / qaraj rolleti', 'Витринная / гаражная роллета', 'Shopfront / garage shutter'],
                        ])]),
                        $f('577-material', $n('Lamelin materialı', 'Материал ламелей', 'Slat material'), 'dropdown', $rf + ['options' => $opts([
                            ['aluminium-kopuk', 'Alüminium (köpük doldurulmuş)', 'Алюминий (с пенным наполнителем)', 'Aluminium (foam-filled)'],
                            ['aluminium-ekstruziya', 'Ekstrüziya alüminium', 'Экструдированный алюминий', 'Extruded aluminium'],
                            ['polad', 'Polad', 'Сталь', 'Steel'],
                            ['pvc', 'PVC', 'ПВХ', 'PVC'],
                        ])]),
                        $r + $openingSize,
                        $doorInsulation,
                        $rf + $automation,
                        $f('577-montaj', $n('Quraşdırma', 'Установка', 'Installation'), 'dropdown', ['options' => $opts([
                            ['xarici', 'Xarici (fasad üstündən)', 'Накладной (снаружи)', 'Surface-mounted (outside)'],
                            ['daxili', 'Daxili (proyom içində)', 'Встроенный (в проём)', 'Built into the opening'],
                            ['gizli', 'Gizli qutu (fasad altında)', 'Скрытый короб (под фасадом)', 'Concealed box'],
                        ])]),
                        $colour,
                        $madeTo,
                    ], $toOrder),
                ]),
            ],
        ],

        // ════ Qara iş və ümumi tikinti materialları (578–582, 68) ═══════════════
        [
            'section' => 'qara-is-ve-umumi-tikinti-materiallari',
            'groups' => [
                $group('taxta-salban', [
                    ...$card('Y578', 'kesilmis-taxta-ve-brus', ['m3', 'piece'], [
                        $f('578-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['lovhe', 'Lövhə (taxta)', 'Доска', 'Board'],
                            ['brus', 'Brus', 'Брус', 'Beam'],
                            ['bruska', 'Bruska / reyka', 'Брусок / рейка', 'Batten / lath'],
                            ['yapisqanli-brus', 'Yapışqanlı brus', 'Клеёный брус', 'Glulam beam'],
                            ['profilli-brus', 'Profilli brus (ev üçün)', 'Профилированный брус (для домов)', 'Profiled log beam'],
                        ]), $other]]),
                        $rf + $lumberWoods + $wood,
                        $r + $lumberSizes(['25×100', '25×150', '40×100', '40×150', '50×50', '50×100', '50×150', '50×200', '100×100', '150×150', '200×200']) + $section,
                        $rf + $lengthM,
                        $fl + $grade,
                        $moisture,
                        $treatment,
                    ]),
                    ...$card('Y579', 'vaqonka-ve-planklar', ['m2', 'pack', 'piece', 'm3'], [
                        $f('579-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['vaqonka', 'Vaqonka (standart)', 'Вагонка (стандарт)', 'Lining board (standard)'],
                            ['stil', 'Vaqonka Ştil (Softline)', 'Вагонка Штиль (Софтлайн)', 'Softline lining'],
                            ['blok-haus', 'Blok-haus', 'Блок-хаус', 'Block house (log siding)'],
                            ['imitasiya', 'İmitasiya brus', 'Имитация бруса', 'Faux log siding'],
                            ['planken-duz', 'Plankən (düz)', 'Планкен (прямой)', 'Planken (straight)'],
                            ['planken-cep', 'Plankən (çəp kəsikli)', 'Планкен (скошенный)', 'Planken (bevelled)'],
                            ['doseme-taxtasi', 'Döşəmə taxtası (şpuntlu)', 'Шпунтованная доска пола', 'Tongue-and-groove floorboard'],
                        ]), $other]]),
                        $rf + $lumberWoods + $wood,
                        $r + $lumberSizes(['12.5×96', '14×96', '14×120', '20×120', '20×140', '28×140', '36×140']) + $section,
                        $r + $lengthM,
                        $fl + $grade,
                        $moisture,
                        $treatment,
                        $packArea,
                    ]),
                    ...$card('Y068', 'laqalar-doseme-ucun-taxta-tirler', ['m3', 'piece'], [
                        $rf + $lumberWoods + $wood,
                        $r + $lumberSizes(['40×100', '40×150', '50×100', '50×150', '50×200', '75×150', '100×100']) + $section,
                        $rf + $lengthM,
                        $fl + $grade,
                        $moisture,
                        $treatment,
                    ]),
                ]),
                $group('ses-izolyasiyasi', [
                    ...$card('Y580', 'ses-izolyasiya-materiallari', ['m2', 'pack', 'roll', 'sheet', 'piece'], [
                        $f('580-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['mineral-yun', 'Mineral (bazalt) yun plitə', 'Минераловатная (базальтовая) плита', 'Mineral (stone) wool slab'],
                            ['membran', 'Akustik membran', 'Звукоизоляционная мембрана', 'Acoustic membrane'],
                            ['panel', 'Akustik panel (ZIPS sistemi)', 'Звукоизоляционная панель (система ЗИПС)', 'Acoustic panel system'],
                            ['gips-plite', 'Akustik gips-karton', 'Звукоизоляционный гипсокартон', 'Acoustic plasterboard'],
                            ['vibro-altliq', 'Vibroizolyasiya altlığı / lenti', 'Виброизоляционная подложка / лента', 'Vibration-isolation underlay / tape'],
                            ['kopuk', 'Akustik köpük', 'Акустический поролон', 'Acoustic foam'],
                            ['vibro-asqi', 'Vibroasqı / vibrobərkidici', 'Виброподвес / виброкрепёж', 'Anti-vibration hanger / mount'],
                            ['hermetik', 'Akustik hermetik', 'Акустический герметик', 'Acoustic sealant'],
                        ]), $other]]),
                        $rf + $thickness,
                        $f('580-indeks', $n('Səs izolyasiya indeksi (Rw / ΔLw)', 'Индекс звукоизоляции (Rw / ΔLw)', 'Sound reduction index (Rw / ΔLw)'), 'decimal', $fl + ['unit' => 'dB']),
                        $f('580-olcu', $n('Ölçü (uzunluq × en)', 'Размер (длина × ширина)', 'Size (length × width)'), 'size', ['unit' => 'mm']),
                        $f('580-sixliq', $n('Sıxlıq', 'Плотность', 'Density'), 'decimal', ['unit' => 'kg/m³']),
                        $f('580-yanma', $n('Yanma qrupu', 'Группа горючести', 'Reaction to fire'), 'dropdown', ['options' => $opts([
                            ['ng', 'Yanmayan (NG / A1)', 'Негорючий (НГ / A1)', 'Non-combustible (NG / A1)'],
                            ['g1', 'Çətin yanan (G1)', 'Слабогорючий (Г1)', 'Low combustibility (G1)'],
                            ['g2-g4', 'Yanan (G2–G4)', 'Горючий (Г2–Г4)', 'Combustible (G2–G4)'],
                            ['gosterilmeyib', 'Göstərilməyib', 'Не указано', 'Not specified'],
                        ])]),
                        $packArea,
                    ]),
                ]),
                $group('denever-materiallar', [
                    ...$card('Y581', 'qum', ['ton', 'm3'], [
                        $f('581-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['karyer', 'Karyer', 'Карьерный', 'Pit sand'],
                            ['cay', 'Çay', 'Речной', 'River sand'],
                            ['deniz', 'Dəniz', 'Морской', 'Sea sand'],
                            ['kvars', 'Kvars', 'Кварцевый', 'Quartz sand'],
                            ['qirma', 'Qırma (daş xırdası)', 'Дроблёный (отсев)', 'Crushed stone sand (screenings)'],
                        ]), $other]]),
                        $f('581-fraksiya', $n('Fraksiya', 'Фракция', 'Grain size'), 'dropdown', $rf + ['options' => [...$opts([
                            ['0-1', '0–1 mm (incə)', '0–1 мм (мелкий)', '0–1 mm (fine)'],
                            ['0-2', '0–2 mm', '0–2 мм', '0–2 mm'],
                            ['0-3', '0–3 mm', '0–3 мм', '0–3 mm'],
                            ['0-5', '0–5 mm', '0–5 мм', '0–5 mm'],
                        ]), $otherSize]]),
                        $f('581-yuyulmus', $n('Yuyulmuş', 'Мытый', 'Washed'), 'dropdown', ['options' => $yesNo]),
                        $f('581-teyinat', $n('Təyinat', 'Назначение', 'Use'), 'multiselect', $fl + ['options' => $opts([
                            ['beton', 'Beton', 'Бетон', 'Concrete'],
                            ['suvaq', 'Suvaq', 'Штукатурка', 'Plaster'],
                            ['horgu', 'Hörgü məhlulu', 'Кладочный раствор', 'Masonry mortar'],
                            ['sap', 'Şap', 'Стяжка', 'Screed'],
                            ['drenaj', 'Drenaj və geri doldurma', 'Дренаж и обратная засыпка', 'Drainage and backfill'],
                            ['usaq', 'Uşaq meydançası', 'Детская площадка', 'Playground'],
                            ['landsaft', 'Landşaft', 'Ландшафт', 'Landscaping'],
                        ])]),
                        $f('581-modul', $n('İriliyin modulu (Mk)', 'Модуль крупности (Мк)', 'Fineness modulus (Mk)'), 'decimal'),
                    ]),
                ]),
                $group('baglayicilar-quru-qarisiqlar-ve-mehlullar', [
                    ...$card('Y582', 'hazir-beton', ['m3'], [
                        $f('582-marka', $n('Marka / sinif', 'Марка / класс', 'Grade / class'), 'dropdown', $rf + ['options' => $opts([
                            ['m100', 'M100 (B7,5)', 'М100 (B7,5)', 'M100 (B7.5)'],
                            ['m150', 'M150 (B12,5)', 'М150 (B12,5)', 'M150 (B12.5)'],
                            ['m200', 'M200 (B15)', 'М200 (B15)', 'M200 (B15)'],
                            ['m250', 'M250 (B20)', 'М250 (B20)', 'M250 (B20)'],
                            ['m300', 'M300 (B22,5)', 'М300 (B22,5)', 'M300 (B22.5)'],
                            ['m350', 'M350 (B25)', 'М350 (B25)', 'M350 (B25)'],
                            ['m400', 'M400 (B30)', 'М400 (B30)', 'M400 (B30)'],
                            ['m450', 'M450 (B35)', 'М450 (B35)', 'M450 (B35)'],
                            ['m500', 'M500 (B40)', 'М500 (B40)', 'M500 (B40)'],
                        ])]),
                        $f('582-p', $n('Mütəhərriklik (P)', 'Подвижность (П)', 'Workability (P)'), 'dropdown', $rf + ['options' => $opts([
                            ['p1', 'P1', 'П1', 'P1'], ['p2', 'P2', 'П2', 'P2'], ['p3', 'P3', 'П3', 'P3'], ['p4', 'P4', 'П4', 'P4'], ['p5', 'P5', 'П5', 'P5'],
                        ])]),
                        $f('582-f', $n('Şaxtaya davamlılıq (F)', 'Морозостойкость (F)', 'Frost resistance (F)'), 'dropdown', $fl + ['options' => $opts([
                            ['f50', 'F50', 'F50', 'F50'], ['f75', 'F75', 'F75', 'F75'], ['f100', 'F100', 'F100', 'F100'], ['f150', 'F150', 'F150', 'F150'],
                            ['f200', 'F200', 'F200', 'F200'], ['f300', 'F300', 'F300', 'F300'],
                        ])]),
                        $f('582-w', $n('Suya davamlılıq (W)', 'Водонепроницаемость (W)', 'Water resistance (W)'), 'dropdown', ['options' => $opts([
                            ['w2', 'W2', 'W2', 'W2'], ['w4', 'W4', 'W4', 'W4'], ['w6', 'W6', 'W6', 'W6'], ['w8', 'W8', 'W8', 'W8'], ['w10', 'W10', 'W10', 'W10'], ['w12', 'W12', 'W12', 'W12'],
                        ])]),
                        $f('582-fraksiya', $n('Doldurucunun fraksiyası', 'Фракция заполнителя', 'Aggregate size'), 'dropdown', ['options' => $opts([
                            ['5-10', '5–10 mm', '5–10 мм', '5–10 mm'],
                            ['5-20', '5–20 mm', '5–20 мм', '5–20 mm'],
                            ['20-40', '20–40 mm', '20–40 мм', '20–40 mm'],
                            ['qum', 'Yalnız qum (məhlul)', 'Только песок (раствор)', 'Sand only (mortar)'],
                        ])]),
                        $f('582-elaveler', $n('Əlavələr', 'Добавки', 'Admixtures'), 'multiselect', ['options' => [...$opts([
                            ['qis', 'Qış əlavəsi (antifriz)', 'Противоморозная добавка', 'Anti-freeze admixture'],
                            ['plastifikator', 'Plastifikator', 'Пластификатор', 'Plasticiser'],
                            ['su-kecirmez', 'Su keçirməzlik əlavəsi', 'Гидрофобная добавка', 'Waterproofing admixture'],
                            ['fibra', 'Lif (fibra)', 'Фиброволокно', 'Fibre'],
                        ]), $none]]),
                        $f('582-catdirilma', $n('Çatdırılma', 'Доставка', 'Delivery'), 'multiselect', $r + ['options' => $opts([
                            ['mikser', 'Avtomikserlə', 'Автобетоносмесителем', 'By truck mixer'],
                            ['nasos', 'Beton nasosu ilə', 'С бетононасосом', 'With a concrete pump'],
                            ['ozu', 'Alıcı özü aparır', 'Самовывоз', 'Collection by the buyer'],
                        ])]),
                    ]),
                ]),
            ],
        ],

        // ════ Alətlər və avadanlıq (583–590) ════════════════════════════════════
        [
            'section' => 'aletler-ve-avadanliq',
            'groups' => [
                $group('elektrik-aletleri', [
                    ...$card('Y583', 'elektrik-aletleri', ['piece', 'set'], [
                        $f('583-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['drel', 'Drel / drel-şurupovert', 'Дрель / дрель-шуруповёрт', 'Drill / drill driver'],
                            ['perforator', 'Perforator', 'Перфоратор', 'Rotary hammer'],
                            ['bolqarka', 'Bolqarka (künc cilalayıcı)', 'Болгарка (УШМ)', 'Angle grinder'],
                            ['dairevi-misar', 'Dairəvi mişar', 'Циркулярная пила', 'Circular saw'],
                            ['lobzik', 'Lobzik', 'Лобзик', 'Jigsaw'],
                            ['sabel', 'Sabel mişar', 'Сабельная пила', 'Reciprocating saw'],
                            ['frezer', 'Frezer', 'Фрезер', 'Router'],
                            ['rende', 'Elektrik rəndə', 'Электрорубанок', 'Power planer'],
                            ['cilalayici', 'Zımpara / cilalama maşını', 'Шлифовальная машина', 'Sander'],
                            ['gayka-acari', 'Zərbəli gayka açarı', 'Ударный гайковёрт', 'Impact wrench'],
                            ['fen', 'Texniki fen', 'Технический фен', 'Heat gun'],
                            ['mikser', 'Tikinti mikseri', 'Строительный миксер', 'Paddle mixer'],
                            ['multialet', 'Multialət (renovator)', 'Реноватор (мультиинструмент)', 'Oscillating multi-tool'],
                        ]), $other]]),
                        $rf + $offer('sebeke', 'akkumulyator', 'pnevmatik') + $power,
                        $fl + ['when' => $w('qida', 'sebeke')] + $powerW,
                        $r + ['when' => $w('qida', 'akkumulyator')] + $voltage,
                        ['when' => $w('qida', 'akkumulyator')] + $batteryAh,
                        $toolKit,
                        $f('583-dovr', $n('Maksimum fırlanma sürəti', 'Макс. частота вращения', 'Maximum speed'), 'decimal', ['unit' => 'dövr/dəq']),
                        $f('583-olcu', $n('Patron / disk / mişar ölçüsü', 'Патрон / диск / полотно', 'Chuck / disc / blade size'), 'text')
                            + $h('Məs. 13 mm patron, 125 mm disk, SDS-plus.', 'Напр. патрон 13 мм, диск 125 мм, SDS-plus.', 'E.g. 13 mm chuck, 125 mm disc, SDS-plus.'),
                        $f('583-zerbe', $n('Zərbə enerjisi', 'Энергия удара', 'Impact energy'), 'decimal', ['unit' => 'J', 'when' => $w('583-nov', 'perforator')]),
                        ...$guarantee,
                    ]),
                ]),
                $group('el-ve-olcu-aletleri', [
                    ...$card('Y584', 'el-aletleri', ['piece', 'set'], [
                        $f('584-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['cekic', 'Çəkic', 'Молоток', 'Hammer'],
                            ['acar', 'Açar (gayka açarı)', 'Гаечный ключ', 'Spanner / wrench'],
                            ['tornavida', 'Tornavida', 'Отвёртка', 'Screwdriver'],
                            ['kelbetin', 'Kəlbətin / passatij', 'Плоскогубцы / пассатижи', 'Pliers'],
                            ['bicaq', 'Bıçaq (malyar, universal)', 'Нож (малярный, универсальный)', 'Utility knife'],
                            ['el-misari', 'Əl mişarı', 'Ножовка', 'Handsaw'],
                            ['mala', 'Mala / şpatel (tikinti)', 'Кельма / шпатель (строительный)', 'Trowel / float'],
                            ['plite-kesen', 'Plitə kəsən (əl ilə)', 'Плиткорез (ручной)', 'Manual tile cutter'],
                            ['sixac', 'Sıxac (strubsina)', 'Струбцина', 'Clamp'],
                            ['dest', 'Alət dəsti', 'Набор инструментов', 'Tool set'],
                        ]), $other]]),
                        $f('584-material', $n('Material', 'Материал', 'Material'), 'dropdown', ['options' => [...$opts([
                            ['crv', 'Xrom-vanadium polad (Cr-V)', 'Хром-ванадиевая сталь (Cr-V)', 'Chrome-vanadium steel (Cr-V)'],
                            ['crmo', 'Xrom-molibden polad (Cr-Mo)', 'Хром-молибденовая сталь (Cr-Mo)', 'Chrome-molybdenum steel (Cr-Mo)'],
                            ['karbon', 'Karbonlu polad', 'Углеродистая сталь', 'Carbon steel'],
                            ['paslanmayan-polad', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                        ]), $other]]),
                        $f('584-olcu', $n('Ölçü', 'Размер', 'Size'), 'text')
                            + $h('Məs. 500 q, 10 × 13 mm, PH2 × 100 mm, 600 mm.', 'Напр. 500 г, 10 × 13 мм, PH2 × 100 мм, 600 мм.', 'E.g. 500 g, 10 × 13 mm, PH2 × 100 mm, 600 mm.'),
                        ['when' => $w('584-nov', 'dest')] + $r + $setCount,
                        $f('584-sap', $n('Sap', 'Рукоятка', 'Handle'), 'dropdown', ['options' => $opts([
                            ['rezin', 'İkikomponentli (rezinli)', 'Двухкомпонентная (обрезиненная)', 'Bi-material (rubberised)'],
                            ['plastik', 'Plastik', 'Пластик', 'Plastic'],
                            ['agac', 'Ağac', 'Дерево', 'Wood'],
                            ['fiberqlas', 'Fiberqlas', 'Фибергласс', 'Fibreglass'],
                            ['metal', 'Metal', 'Металл', 'Metal'],
                        ])]),
                        $f('584-vde', $n('Dielektrik (VDE, 1000 V)', 'Диэлектрический (VDE, 1000 В)', 'Insulated (VDE, 1000 V)'), 'dropdown', $fl + ['options' => $yesNo]),
                    ]),
                    ...$card('Y585', 'olcu-aletleri-ve-nivelirler', ['piece', 'set'], [
                        $f('585-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['lazer-xett', 'Lazer nivelir (xətt)', 'Лазерный нивелир (линейный)', 'Line laser level'],
                            ['rotasiya', 'Rotasiyalı lazer nivelir', 'Ротационный лазерный нивелир', 'Rotary laser level'],
                            ['optik', 'Optik nivelir', 'Оптический нивелир', 'Optical level'],
                            ['teodolit', 'Teodolit / taxeometr', 'Теодолит / тахеометр', 'Theodolite / total station'],
                            ['mesafeolcen', 'Lazer məsafəölçən', 'Лазерный дальномер', 'Laser distance meter'],
                            ['ruletka', 'Ruletka', 'Рулетка', 'Tape measure'],
                            ['seviyye', 'Su tərazisi (səviyyə)', 'Строительный уровень', 'Spirit level'],
                            ['bucaqolcen', 'Bucaqölçən', 'Угломер', 'Angle finder'],
                            ['detektor', 'Detektor (metal, naqil, ağac)', 'Детектор (металл, проводка, дерево)', 'Detector (metal, wiring, wood)'],
                            ['nemlikolcen', 'Nəmlikölçən', 'Влагомер', 'Moisture meter'],
                        ]), $other]]),
                        $f('585-mesafe', $n('Ölçmə məsafəsi / uzunluq', 'Дальность / длина', 'Range / length'), 'decimal', $fl + ['unit' => 'm']
                            + $h('Lazer: iş məsafəsi; ruletka: lentin uzunluğu; səviyyə: uzunluq.', 'Лазер: рабочая дальность; рулетка: длина ленты; уровень: длина.', 'Laser: working range; tape: blade length; level: length.')),
                        $f('585-deqiqlik', $n('Dəqiqlik', 'Точность', 'Accuracy'), 'text')
                            + $h('Məs. ±0,2 mm/m, ±1,5 mm.', 'Напр. ±0,2 мм/м, ±1,5 мм.', 'E.g. ±0.2 mm/m, ±1.5 mm.'),
                        $f('585-sua', $n('Şüanın rəngi', 'Цвет луча', 'Beam colour'), 'dropdown', $fl + ['when' => $w('585-nov', 'lazer-xett', 'rotasiya', 'mesafeolcen'), 'options' => $opts([
                            ['qirmizi', 'Qırmızı', 'Красный', 'Red'],
                            ['yasil', 'Yaşıl', 'Зелёный', 'Green'],
                        ])]),
                        $offer('batareya', 'akkumulyator') + ['when' => $w('585-nov', 'lazer-xett', 'rotasiya', 'teodolit', 'mesafeolcen', 'detektor', 'nemlikolcen')] + $power,
                        $ip,
                        $f('585-komplekt', $n('Komplektə daxildir', 'В комплекте', 'Included'), 'multiselect', ['options' => [...$opts([
                            ['stativ', 'Ştativ', 'Штатив', 'Tripod'],
                            ['qebuledici', 'Qəbuledici (detektor)', 'Приёмник (детектор)', 'Receiver (detector)'],
                            ['keys', 'Keys', 'Кейс', 'Case'],
                            ['hedef', 'Hədəf lövhəsi', 'Мишень', 'Target plate'],
                            ['eynek', 'Lazer eynəyi', 'Лазерные очки', 'Laser glasses'],
                        ]), $notIncluded]]),
                    ]),
                ]),
                $group('boya-aletleri', [
                    ...$card('Y586', 'firca-valik-ve-malyar-levazimati', ['piece', 'set', 'pack', 'roll'], [
                        $f('586-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['firca-yasti', 'Fırça (yastı)', 'Кисть (плоская)', 'Flat brush'],
                            ['firca-dairevi', 'Fırça (dairəvi / radiator)', 'Кисть (круглая / радиаторная)', 'Round / radiator brush'],
                            ['valik', 'Valik', 'Валик', 'Roller'],
                            ['valik-dest', 'Valik dəsti (vanna ilə)', 'Набор: валик + кювета', 'Roller kit (with tray)'],
                            ['sap', 'Uzadıcı sap', 'Удлинитель (ручка)', 'Extension pole'],
                            ['lent', 'Malyar lenti', 'Малярная лента', 'Masking tape'],
                            ['plyonka', 'Örtük plyonkası', 'Укрывная плёнка', 'Protective sheeting'],
                            ['spatel', 'Şpatel', 'Шпатель', 'Filling knife'],
                            ['kuveta', 'Boya vannası (kuveta)', 'Кювета', 'Paint tray'],
                        ]), $other]]),
                        $f('586-en', $n('En', 'Ширина', 'Width'), 'decimal', $fl + ['unit' => 'mm']
                            + $h('Fırçanın, valikin, şpatelin və ya lentin eni.', 'Ширина кисти, валика, шпателя или ленты.', 'Width of the brush, roller, knife or tape.')),
                        $f('586-xov', $n('Xov / tük materialı', 'Материал ворса / щетины', 'Pile / bristle material'), 'dropdown', ['when' => $w('586-nov', 'firca-yasti', 'firca-dairevi', 'valik', 'valik-dest'), 'options' => [...$opts([
                            ['tebii', 'Təbii tük', 'Натуральная щетина', 'Natural bristle'],
                            ['sintetik', 'Sintetik (poliester, neylon)', 'Синтетика (полиэстер, нейлон)', 'Synthetic (polyester, nylon)'],
                            ['mikrofibra', 'Mikrofibra', 'Микрофибра', 'Microfibre'],
                            ['velur', 'Velür', 'Велюр', 'Velour'],
                            ['kopuk', 'Köpük (poroloon)', 'Поролон', 'Foam'],
                            ['yun', 'Yun', 'Шерсть', 'Wool'],
                        ]), $other]]),
                        $f('586-xov-hundurluk', $n('Xovun hündürlüyü', 'Высота ворса', 'Pile height'), 'decimal', ['unit' => 'mm', 'when' => $w('586-nov', 'valik', 'valik-dest')]),
                        $f('586-boya', $n('Uyğun boya', 'Подходящие краски', 'Suitable paints'), 'multiselect', $fl + ['options' => $opts([
                            ['su', 'Su əsaslı', 'На водной основе', 'Water-based'],
                            ['alkid', 'Alkid / yağlı', 'Алкидные / масляные', 'Alkyd / oil-based'],
                            ['lak', 'Lak, yağ', 'Лаки, масла', 'Varnish, oil'],
                            ['suvaq', 'Dekorativ suvaq', 'Декоративная штукатурка', 'Decorative plaster'],
                            ['universal', 'Universal', 'Универсальный', 'Universal'],
                        ])]),
                        $packCount,
                    ]),
                ]),
                $group('serf-materiallari', [
                    ...$card('Y587', 'diskler-burgular-bicaqlar', ['piece', 'pack', 'set'], [
                        $f('587-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['kesme-diski', 'Kəsmə diski', 'Отрезной диск', 'Cutting disc'],
                            ['cilalama-diski', 'Təmizləmə (kobud) diski', 'Зачистной диск', 'Grinding disc'],
                            ['almaz', 'Almaz disk', 'Алмазный диск', 'Diamond blade'],
                            ['misar-diski', 'Mişar diski (dairəvi mişar üçün)', 'Пильный диск', 'Circular saw blade'],
                            ['burgu', 'Burğu (sverlo)', 'Сверло', 'Drill bit'],
                            ['sds', 'SDS burğu (perforator üçün)', 'Бур SDS', 'SDS drill bit'],
                            ['tac', 'Tac (koronka)', 'Коронка', 'Hole saw / core bit'],
                            ['lobzik', 'Lobzik / sabel bıçağı', 'Пилка для лобзика / сабельной пилы', 'Jigsaw / reciprocating blade'],
                            ['zimpara', 'Zımpara (kağız, disk)', 'Шлифовальная бумага / диск', 'Sandpaper / sanding disc'],
                            ['bit', 'Bitlər (uclar)', 'Биты', 'Screwdriver bits'],
                        ]), $other]]),
                        $f('587-material', $n('Emal olunan material', 'Обрабатываемый материал', 'Material worked'), 'multiselect', $fl + ['options' => $opts([
                            ['metal', 'Metal', 'Металл', 'Metal'],
                            ['paslanmayan', 'Paslanmayan polad', 'Нержавеющая сталь', 'Stainless steel'],
                            ['beton', 'Beton / daş', 'Бетон / камень', 'Concrete / stone'],
                            ['agac', 'Ağac', 'Дерево', 'Wood'],
                            ['keramika', 'Keramika / plitə', 'Керамика / плитка', 'Ceramics / tile'],
                            ['suse', 'Şüşə', 'Стекло', 'Glass'],
                            ['plastik', 'Plastik', 'Пластик', 'Plastic'],
                            ['universal', 'Universal', 'Универсальный', 'Universal'],
                        ])]),
                        $fl + $diameter,
                        ['when' => $w('587-nov', 'kesme-diski', 'cilalama-diski', 'almaz', 'misar-diski')] + $thickness,
                        $f('587-oturacaq', $n('Oturacaq / quyruq', 'Посадка / хвостовик', 'Bore / shank'), 'dropdown', ['options' => [...$opts([
                            ['22-23', '22,23 mm', '22,23 мм', '22.23 mm'],
                            ['30', '30 mm', '30 мм', '30 mm'],
                            ['m14', 'M14', 'M14', 'M14'],
                            ['sds-plus', 'SDS-plus', 'SDS-plus', 'SDS-plus'],
                            ['sds-max', 'SDS-max', 'SDS-max', 'SDS-max'],
                            ['silindrik', 'Silindrik', 'Цилиндрический', 'Round shank'],
                            ['hex', 'Altıbucaqlı (1/4″ hex)', 'Шестигранник (1/4″ hex)', 'Hex (1/4″)'],
                        ]), $other]]),
                        $f('587-denevelik', $n('Dənəvərlik (P)', 'Зернистость (P)', 'Grit (P)'), 'decimal', ['rules' => ['integer' => true], 'when' => $w('587-nov', 'zimpara')]),
                        $packCount,
                    ]),
                ]),
                $group('iskele-ve-nerdivanlar', [
                    ...$card('Y588', 'iskele-ve-nerdivanlar', ['piece', 'set'], [
                        $f('588-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['stremyanka', 'Pilləli nərdivan (stremyanka)', 'Стремянка', 'Step ladder'],
                            ['elave', 'Dayaqlı nərdivan', 'Приставная лестница', 'Leaning ladder'],
                            ['transformer', 'Transformer (çoxfunksiyalı) nərdivan', 'Лестница-трансформер', 'Multi-purpose ladder'],
                            ['teleskopik', 'Teleskopik nərdivan', 'Телескопическая лестница', 'Telescopic ladder'],
                            ['cerceveli', 'Çərçivəli iskələ', 'Рамные леса', 'Frame scaffolding'],
                            ['qulle', 'Səyyar qüllə iskələ', 'Вышка-тура', 'Mobile scaffold tower'],
                            ['xomutlu', 'Xomutlu / pazlı iskələ', 'Хомутовые / клиновые леса', 'Tube-and-clamp / wedge scaffolding'],
                            ['taburet', 'Pilləli kətil', 'Табурет-стремянка', 'Step stool'],
                        ])]),
                        $f('588-hundurluk', $n('Maksimum iş hündürlüyü', 'Макс. рабочая высота', 'Maximum working height'), 'decimal', $rf + ['unit' => 'm']),
                        $rf + $maxLoad,
                        $f('588-material', $n('Material', 'Материал', 'Material'), 'dropdown', $rf + ['options' => [...$opts([
                            ['aluminium', 'Alüminium', 'Алюминий', 'Aluminium'],
                            ['polad', 'Polad', 'Сталь', 'Steel'],
                            ['fiberqlas', 'Fiberqlas (dielektrik)', 'Стеклопластик (диэлектрик)', 'Fibreglass (non-conductive)'],
                            ['agac', 'Ağac', 'Дерево', 'Wood'],
                        ]), $other]]),
                        $steps,
                        $weight,
                        $h('Məs. EN 131, EN 1004.', 'Напр. EN 131, EN 1004.', 'E.g. EN 131, EN 1004.') + $standard,
                    ]),
                ]),
                $group('ferdi-muhafize-ve-is-geyimi', [
                    ...$card('Y589', 'fmv-ve-is-geyimi', ['piece', 'pair', 'set', 'pack'], [
                        $f('589-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => [...$opts([
                            ['kaska', 'Dəbilqə (kaska)', 'Каска', 'Hard hat'],
                            ['eynek', 'Qoruyucu eynək', 'Защитные очки', 'Safety glasses'],
                            ['uz', 'Üz qoruyucusu (şit)', 'Щиток лицевой', 'Face shield'],
                            ['respirator', 'Respirator', 'Респиратор', 'Respirator'],
                            ['qulaqciq', 'Qulaqcıq / tıxac', 'Наушники / беруши', 'Ear defenders / plugs'],
                            ['elcek', 'Əlcək', 'Перчатки', 'Gloves'],
                            ['ayaqqabi', 'İş ayaqqabısı', 'Рабочая обувь', 'Safety footwear'],
                            ['kombinezon', 'Kombinezon', 'Комбинезон', 'Coverall'],
                            ['godekce', 'Gödəkçə / kostyum', 'Куртка / костюм', 'Jacket / suit'],
                            ['jilet', 'Siqnal jileti', 'Сигнальный жилет', 'Hi-vis vest'],
                            ['kemer', 'Təhlükəsizlik kəməri (yüksəklik)', 'Страховочная привязь', 'Safety harness'],
                            ['dizlik', 'Dizlik', 'Наколенники', 'Knee pads'],
                        ]), $other]]),
                        $f('589-olcu', $n('Ölçü', 'Размер', 'Size'), 'text', $r
                            + $h('Məs. M, L, XL; ayaqqabı 42; əlcək 9 (L); universal.', 'Напр. M, L, XL; обувь 42; перчатки 9 (L); универсальный.', 'E.g. M, L, XL; shoes 42; gloves 9 (L); one size.')),
                        $h('Qoruma sinfi ilə, məs. EN 397, EN 166, EN 149 FFP2, EN 388, EN ISO 20345 S3.', 'С классом защиты, напр. EN 397, EN 166, EN 149 FFP2, EN 388, EN ISO 20345 S3.', 'With the protection class, e.g. EN 397, EN 166, EN 149 FFP2, EN 388, EN ISO 20345 S3.') + $standard,
                        $f('589-movsum', $n('Mövsüm', 'Сезон', 'Season'), 'dropdown', $fl + ['options' => $opts([
                            ['yay', 'Yay', 'Летний', 'Summer'],
                            ['qis', 'Qış (izolyasiyalı)', 'Зимний (утеплённый)', 'Winter (insulated)'],
                            ['butun', 'Bütün mövsüm', 'Всесезонный', 'All-season'],
                        ])]),
                        $f('589-material', $n('Material', 'Материал', 'Material'), 'text')
                            + $h('Məs. pambıq / poliester, nitril, dəri, polikarbonat.', 'Напр. хлопок / полиэстер, нитрил, кожа, поликарбонат.', 'E.g. cotton / polyester, nitrile, leather, polycarbonate.'),
                        $colour,
                    ]),
                ]),
                $group('bag-texnikasi', [
                    ...$card('Y590', 'qazon-bicenler-ve-trimmerler', ['piece', 'set'], [
                        $f('590-nov', $n('Növ', 'Тип', 'Type'), 'dropdown', $rf + ['options' => $opts([
                            ['itelenen', 'Qazon biçən (itələnən)', 'Газонокосилка (несамоходная)', 'Push lawn mower'],
                            ['ozuyeriyen', 'Özüyeriyən qazon biçən', 'Самоходная газонокосилка', 'Self-propelled mower'],
                            ['robot', 'Robot biçən', 'Робот-газонокосилка', 'Robotic mower'],
                            ['rayder', 'Rayder / mini-traktor', 'Райдер / минитрактор', 'Ride-on mower / lawn tractor'],
                            ['trimmer', 'Trimmer / motokosa', 'Триммер / мотокоса', 'Grass trimmer / brush cutter'],
                            ['kol-qaycisi', 'Kol qayçısı', 'Кусторез', 'Hedge trimmer'],
                        ])]),
                        $f('590-muherrik', $n('Mühərrik', 'Двигатель', 'Engine'), 'dropdown', $rf + ['options' => $opts([
                            ['benzin', 'Benzin', 'Бензиновый', 'Petrol'],
                            ['elektrik', 'Elektrik (şəbəkə)', 'Электрический (сеть)', 'Electric (corded)'],
                            ['akkumulyator', 'Akkumulyator', 'Аккумуляторный', 'Battery'],
                            ['mexaniki', 'Mexaniki (mühərriksiz)', 'Механическая (без двигателя)', 'Manual (no engine)'],
                        ])]),
                        ['when' => $w('590-muherrik', 'benzin', 'elektrik', 'akkumulyator')]
                            + $h('Elektrik mühərrikində 1,8 kW = 1800 W.', 'Для электромотора 1,8 кВт = 1800 Вт.', 'For electric motors 1.8 kW = 1800 W.') + $powerKw,
                        $f('590-en', $n('Biçmə eni', 'Ширина скашивания', 'Cutting width'), 'decimal', $rf + ['unit' => 'sm']),
                        $f('590-ot-qabi', $n('Ot qabının həcmi', 'Объём травосборника', 'Grass box volume'), 'decimal', ['unit' => 'l',
                            'when' => $w('590-nov', 'itelenen', 'ozuyeriyen', 'rayder')]),
                        $r + ['when' => $w('590-muherrik', 'akkumulyator')] + $voltage,
                        ['when' => $w('590-muherrik', 'akkumulyator')] + $batteryAh,
                        ['when' => $w('590-muherrik', 'akkumulyator')] + $toolKit,
                        ...$guarantee,
                    ]),
                ]),
            ],
        ],

        // ════ Hazır evlər və layihələr (591–594) ════════════════════════════════
        // Priced by quote: the class-wide "always quote" flag is set elsewhere; here
        // the unit is simply «ədəd».
        [
            'section' => 'hazir-evler-ve-layiheler',
            'groups' => [
                $group('modul-ve-karkas-evler', [
                    ...$card('Y591', 'modul-evler', ['piece'], $house(['modul-polad', 'modul-agac', 'sip', 'diger'])),
                    ...$card('Y592', 'karkas-evler', ['piece'], $house(['agac-karkas', 'lstk', 'sip', 'diger'])),
                    ...$card('Y593', 'konteyner-evler-ve-bloklar', ['piece'], $house(['deniz-konteyneri', 'blok-konteyner', 'qatlanan', 'diger'], [
                        $h('Bir blokun ölçüləri: uzunluq × en × hündürlük, mm. Məs. 6058 × 2438 × 2591.', 'Размеры одного блока: длина × ширина × высота, мм.', 'One unit: length × width × height, mm.') + $dims,
                    ])),
                ]),
                $group('hazir-ev-layiheleri', [
                    ...$card('Y594', 'ferdi-ev-ve-villa-layiheleri', ['piece'], [
                        $rf + $houseArea,
                        $rf + $floors,
                        $f('594-yataq', $n('Yataq otağı sayı', 'Количество спален', 'Bedrooms'), 'decimal', $fl + ['unit' => 'ədəd', 'rules' => ['integer' => true]]),
                        $f('594-uslub', $n('Üslub', 'Стиль', 'Style'), 'dropdown', $fl + ['options' => [...$opts([
                            ['muasir', 'Müasir', 'Современный', 'Contemporary'],
                            ['klassik', 'Klassik', 'Классический', 'Classic'],
                            ['minimalist', 'Minimalizm', 'Минимализм', 'Minimalist'],
                            ['hi-tech', 'Hi-tech', 'Хай-тек', 'High-tech'],
                            ['skandinav', 'Skandinav', 'Скандинавский', 'Scandinavian'],
                            ['sale', 'Şale', 'Шале', 'Chalet'],
                            ['araliq-denizi', 'Aralıq dənizi', 'Средиземноморский', 'Mediterranean'],
                            ['milli', 'Milli (ənənəvi)', 'Национальный (традиционный)', 'Traditional (local)'],
                        ]), $other]]),
                        $f('594-torpaq', $n('Torpağın minimum ölçüsü (en × uzunluq)', 'Минимальный размер участка (ширина × длина)', 'Minimum plot size (width × length)'), 'size', ['unit' => 'm']),
                        $f('594-terkib', $n('Layihənin tərkibi', 'Состав проекта', 'Plan contents'), 'multiselect', $r + ['options' => $opts([
                            ['ar', 'Memarlıq (AR)', 'Архитектурный раздел (АР)', 'Architectural (AR)'],
                            ['kr', 'Konstruktiv (KR)', 'Конструктивный раздел (КР)', 'Structural (KR)'],
                            ['muhendis', 'Mühəndis şəbəkələri (su, kanalizasiya, elektrik, istilik)', 'Инженерные сети (ВК, ЭОМ, ОВ)', 'MEP (water, drainage, electrical, heating)'],
                            ['smeta', 'Smeta', 'Смета', 'Cost estimate'],
                            ['vizual', '3D vizualizasiya', '3D-визуализация', '3D renderings'],
                            ['interyer', 'İnteryer dizaynı', 'Дизайн интерьера', 'Interior design'],
                            ['baglama', 'Torpağa bağlanma', 'Привязка к участку', 'Site adaptation'],
                        ])]),
                        $f('594-format', $n('Fayl formatı', 'Формат файлов', 'File format'), 'multiselect', $r + ['options' => $opts([
                            ['pdf', 'PDF', 'PDF', 'PDF'],
                            ['dwg', 'DWG (AutoCAD)', 'DWG (AutoCAD)', 'DWG (AutoCAD)'],
                            ['rvt', 'RVT / IFC (BIM)', 'RVT / IFC (BIM)', 'RVT / IFC (BIM)'],
                            ['skp', 'SKP (SketchUp)', 'SKP (SketchUp)', 'SKP (SketchUp)'],
                            ['jpg', 'JPG / PNG', 'JPG / PNG', 'JPG / PNG'],
                            ['kagiz', 'Çap olunmuş (kağız)', 'Печатный (бумажный)', 'Printed (paper)'],
                        ])]),
                        $f('594-divar', $n('Divar materialı', 'Материал стен', 'Wall material'), 'dropdown', ['options' => [...$opts([
                            ['kerpic', 'Kərpic', 'Кирпич', 'Brick'],
                            ['qazbeton', 'Qazbeton / blok', 'Газобетон / блоки', 'Aerated concrete / block'],
                            ['monolit', 'Monolit beton', 'Монолитный бетон', 'Cast concrete'],
                            ['karkas', 'Karkas', 'Каркас', 'Frame'],
                            ['das', 'Daş', 'Камень', 'Stone'],
                            ['agac', 'Ağac (brus, log)', 'Дерево (брус, бревно)', 'Timber (beam, log)'],
                        ]), $other]]),
                        $f('594-qaraj', $n('Qaraj', 'Гараж', 'Garage'), 'dropdown', ['options' => $hasNot]),
                    ]),
                ]),
            ],
        ],
    ],
];

// TZ §7: houses, sauna cabins and hot tubs are priced per project — «Qiymət sorğusu»
// instead of a fixed price (a condition that always holds); house plans are digital.
foreach ($data['parts'] as $p => $part) {
    foreach ($part['groups'] as $g => $groupDef) {
        foreach ($groupDef['classes'] ?? [] as $slug => $def) {
            if (in_array($slug, ['sauna-ve-infraqirmizi-kabineler', 'hidromassaj-vannalari-ve-spa-hovuzlari', 'modul-evler', 'karkas-evler', 'konteyner-evler-ve-bloklar'], true)) {
                $data['parts'][$p]['groups'][$g]['classes'][$slug]['quote_when'] = ['all' => []];
            }
            if ($slug === 'ferdi-ev-ve-villa-layiheleri') {
                $data['parts'][$p]['groups'][$g]['classes'][$slug]['digital'] = true;
            }
        }
    }
}

return $data;
