# Kateqoriya kartları (məhsul parametrləri)

Müştəri hər bölmə üçün Excel göndərir: bölmənin alt kateqoriyaları və hər birinin
**məhsul kartı** — məhsul əlavə edilərkən hansı parametrlərin soruşulduğu, hansının
məcburi olduğu, seçimlər və qiymət/stok qaydası. Bu sənəd həmin kartların saytda necə
qurulduğunun xəritəsidir. İlk bölmə: **Döşəmə örtükləri** (D01–D12,
`Archi_AZ_Doseme_Kataloq_AZ.xlsx`, 16.11.2026).

## Necə işləyir

- Kart **məlumatdır, kod deyil.** Hər bölmənin kartları bir PHP faylındadır:
  `database/seeders/data/product_cards/<bölmə>.php`. Fayl
  `php artisan product-cards:import <bölmə>` ilə bazaya yüklənir. **Qorunan rejim**
  (22.12.2026, TZ «Kataloq — yekun» §2): komanda admində edilən dəyişiklikləri geri
  qaytarmır — yalnız yeni sahələri / variantları əlavə edir, fərqləri hesabatda
  göstərir («! … kept»). `--dry-run` heç nə yazmadan hesabatı verir, `--force` köhnə
  kimi faylı tam tətbiq edir. Hər sinfin `card_settings.imported`-ı son importun
  izidir (sahə → barmaq izi): admin toxunmadığı sahə fayl dəyişəndə yenilənir, toxunduğu
  saxlanılır, sildiyi geri əlavə olunmur. İzi olmayan köhnə kart üçün fayl özü baza
  götürülür; həmin importda yeni olan sahələr `->fresh([...])` ilə verilir. Kartı
  olmayan sinif (switch off, iz yoxdur) ilk kartını tam alır. Miqrasiyalar, testlər və
  seeder importu köhnə (qorunmasız) rejimdə çağırır.
- Parametrlər mövcud `attributes` / `attribute_options` / `attribute_sub_category`
  cədvəllərindədir; kartın davranışı pivot və option sütunlarına yazılır.
- `sub_categories.card_enabled = true` olan sinifdə məhsul **həm saytda (satıcı forması),
  həm admin paneldə** həmin kartla əlavə olunur. Qalan siniflər köhnə sadə formla qalır.
  Köhnə klassifikator açarı (`CATALOG_CLASSIFIER_FIELDS`) kartlara təsir etmir.

## Döşəmə ağacı

`Döşəmələr` → **`Döşəmə örtükləri`** (yeni qrup) → 12 kart sinfi. Köhnə siniflər
slug-ları saxlanılaraq köçürülüb və adları dəyişib:

| Kod | Sinif | Slug | Satış |
|---|---|---|---|
| D01 | Laminat | `laminat` | qablaşdırma |
| D02 | Parket lövhəsi | `parket-parket-lovhesi` | qablaşdırma |
| D03 | Mühəndis parketi | `muhendislik-lovhesi` | qablaşdırma |
| D04 | Parket və massiv taxta | `parket-ve-massiv-taxta` (yeni) | qablaşdırma |
| D05 | Vinil və kvars vinil örtüklər | `spc-lvt-kvars-vinil` | qablaşdırma |
| D06 | Linoleum | `linoleum` | rulon, poqon metr |
| D07 | Keramoqranit | `keramoqranit` | qablaşdırma |
| D08 | Döşəmə plitəsi | `keramik-plite-kafel` | qablaşdırma |
| D09 | Döşəmə üçün təbii daş | `tebii-das-mermer-qranit-sist-ve-s` | ədəd/qablaşdırma; fərdi ölçü → sorğu |
| D10 | Kovrolin və xalça plitələri | `kovrolin` (+ `xalca-plitesi` birləşdirildi) | rulon və ya qablaşdırma |
| D11 | Teras taxtası | `terras-lovhesi-dpk` | bütöv taxta, qiymət bazası seçilir |
| D12 | Səki plitələri və tamet | `seki-pliteleri-ve-tamet` (yeni) | ədəd/dəst/palet |

Excel-də olmayan Mozaika, Mantar, Özüyayılan döşəmə və İdman örtüyü də bu qrupa keçib,
sadə formla qalır. Boşalan köhnə qruplar (Universal, Taxta, Polimer, Xalça) bağlanıb.
«Texniki döşəmə» və «Altlıqlar» qruplarına toxunulmayıb.

> `CatalogClassifierSeeder` ağacı yenidən qurur və pivotları silir. Ondan sonra
> həmişə `ProductCardSeeder` işləməlidir (DatabaseSeeder-də ardıcıllıq belədir).

## Tavanlar ağacı (17.11.2026)

`Archi_AZ_Tavan_Kataloq_AZ.xlsx`: 9 tavan kartı (T01–T09) və 26 komplektləşdirici kartı
(K1_1–K7_4). Excel-in 4-cü səviyyəsi (Komplektləşdiricilər → alt qrup → kart) 3
səviyyəli ağaca belə yığılıb: `Tavanlar` → **`Tavan növləri`** (9 kart + sadə formlu
Kesson və boya/lambir sinfi) və hər komplektləşdirici alt qrupu üçün bir qrup (7 qrup;
plintus/qaltel «Divarboyu və dekorativ elementlər»də sadə formla). Köhnə 4 qrup bağlanıb.

Qərarlar (müştəri ilə razılaşdırılıb):
- «Siyahı / Əlaqəli siyahı» (profil kodu, uyğun model) üçün lüğət yoxdur — mətn sahəsi;
  «Uyğunluq» = tavan növlərindən çoxlu seçim + «istehsalçı / seriya / model» mətni.
- «İki / üç rəqəm», «minimum və maksimum» — ayrı rəqəm sahələri (`lte` qaydası ilə).
- Siyahı (select) yalnız standart ölçülərə: alçıpan, Armstrong, kaset modulu, Grilyato,
  dartma tavan eni. Komplektləşdirici ölçüləri sərbəst rəqəmdir.
- Dartma tavan: rulon → tam rulon (m² × en × uzunluq), kəsim → m², layihə ölçüsü və ya
  «materiallar və montaj» → sorğu.
- Komplektləşdiricilərdə istehsal ölkəsi məcburi deyil (`country_required: false`).

## Divar ağacı (18.11.2026)

`Archi_AZ_Divar_Kataloq_AZ.xlsx`: 21 üzlük kartı (W01_1–W12_2) və 16 komplektləşdirici
kartı (WK01_1–WK08), fayl `divar.php`. `Divarlar və arakəsmələr` bölməsində Excel-in hər
kateqoriyası (12) və hər komplektləşdirici alt qrupu (7) ayrıca qrupdur; «Arakəsmə
sistemləri» qalır və Şüşə bloklar ora keçib (sadə form). Köhnə siniflər slug-ları
saxlanılaraq kartlara çevrilib (`divar-kagizlari` → W01_1, `interyer-boyasi` → W02,
`dekorativ-suvaq` → W03_1, `dekorativ-kerpic-klinker-interyer-ucun` → W08,
`taxta-lambir-uzluk` → W09_1, `dekorativ-paneller-mdf…` → W09_2, `akustik-paneller` → W11,
`moldinqler-bagetler-…` → WK06_1); ümumi «Keramoqranit / Keramik plitə / …» sinfi W04-ə,
«3D panellər» W09_4-ə birləşdirilib; «Divar və tavan üzlük örtükləri» qrupu bağlanıb.

Qərarlar:
- «Seçim və ya 2 rəqəm» → **açıq siyahı** (`rules.open`): hazır ölçü seçilir və ya
  «Başqa ölçü» ilə yazılır. Siyahı plitə, kərpic və panel ölçülərinə qoyulub.
- «Hazır məhsul: ədəd; fərdi ölçü: m²» (W01_2, W07, W10, W12_1, W12_2) → `sale: unit`,
  `units: [piece, m2]` və `unit_when` (vahid formatdan asılıdır). Fərdi ölçüdə satıcı
  «AZN/m² ilə» və ya «Qiymət sorğu ilə» seçir; sorğu → `quote_when`, vahid m² yazılır.
- Rulon divar kağızı AZN/rulon (`units: [roll]`); boya, suvaq, yapışqan — tam qablaşdırma.
- Plitə, keramoqranit, mozaika, mantar — AZN/m², qablaşdırmanın sahəsi ilə (`area`).
- «Rəqəm aralığı» (örtmə sahəsi, sərfiyyat, tikiş eni, panel qalınlığı) — min / maks (`lte`).
- «Səsudma göstəricisi» — αw / NRC seçimi + əmsal (≤ 1,5); «Göstərilməyib»də əmsal yoxdur.
- Excel-in «eyni məhsul həm divar, həm döşəmə üçün → bir qeyd, uyğun kateqoriyalarda
  göstərilir» qaydası hələ yoxdur: məhsulun bir sinfi var. Bu, kataloq işidir (növbəti mərhələ).

## Santexnika ağacı (20.11.2026)

`Archi_AZ_Santexnika_Kataloq_AZ.xlsx`: 46 kart, fayl `santexnika.php`.
- 27 santexnika kartı (S01_1–S10_3), 6 aksesuar kartı (S11_1–S11_6) və 13 komplektləşdirici kartı (S12_1–S12_13).
- Bölmə «Santexnika, su təchizatı və kanalizasiya».
- Qruplar Excel-in öz «Kateqoriyalar» vərəqindəki 12 kateqoriyadır. S11 və S12-nin «Alt qrup» sütunu ayrıca qrup olmur: aksesuarlar bir qrupda (6), komplektləşdiricilər bir qrupda (13). Menyu Excel-dəki kimi 12 bənd olaraq qalır.
- Excel-ə daxil olmayan qruplar sadə formla qalır: borular, armatur, nasos, su qızdırıcıları, kanalizasiya. Su sayğacı «Bağlayıcı və tənzimləyici armatur»a keçib.
- Köhnə siniflər slug-ları saxlanılaraq kartlara çevrilib:

  | Köhnə slug | Kart |
  |---|---|
  | `unitazlar` | S01_1 |
  | `canaqlar-eluzyuyanlar` | S02 |
  | `qarisdiricilar` | S04_1 |
  | `vannalar` | S07 |
  | `dus-kabinesi-dus-sistemi` | S08_1 |
  | `unitaz-ucun-instalyasiya` | S09_1 |
  | `traplar-ve-drenajlar` | S10_1 |
  | `elastik-slanqlar-qosulma-slanqlari` | S12_4 |

- Köhnə «Qarışdırıcılar və duş sistemləri», «Sanitar keramika» və «Santexnika aksesuarları» qrupları bağlanıb.

Qərarlar:
- Satış: hamısı `sale: unit`. Əksəriyyəti ədəd / dəst; S05_4, S10_3 yalnız ədəd; S11_6, S12_8 yalnız dəst.
- «Qabarit ölçülər — 3 rəqəm»: en, dərinlik, hündürlük üç ayrı rəqəm sahəsidir (`kart-san-en/derinlik/hundurluk`).
- «Rəng və səth — iki seçim»: iki ayrı seçim (`kart-san-reng`, `kart-san-seth`).
- «Zəmanət — seçim və rəqəm»: ortaq `kart-zemanet` + «Var» olanda `kart-zemanet-muddeti` (ay).
- «Komplektə daxildir»: hər kartın öz siyahısı, «Daxil deyil» başqa seçimlə birlikdə olmur.
- «Seçim və kod» (gizli gövdə): «Ayrıca alınır» seçiləndə kod məcburidir. «Seçim və rəqəmlər» (elektrik): «Tələb olunur» seçiləndə V və W sahələri açılır.
- «Rəqəm aralığı» (təzyiq, montaj eni, dərinlik, bərkitmə məsafəsi): min / maks (`lte`). Qənaətli su buraxma həcmi tam həcmdən böyük ola bilməz.
- «Axtarışlı siyahı və ya kod» (uyğun model / sistem): mətn sahəsi. Hər fərqli ad öz slug-unu alır.

## Elektrik ağacı (23.11.2026)

`Archi_AZ_Elektrik_Kataloq_AZ.xlsx`: 43 kart, fayl `elektrik.php`.
- Bölmə «Elektrik, işıqlandırma, zəif cərəyan sistemləri və ağıllı ev».
- Qruplar Excel-in 4 blokudur:
  - «Elektrik quraşdırma məhsulları» (E01_01–E01_06);
  - «İşıqlandırma» (E02_01–E02_14);
  - «İnternet, rabitə və təhlükəsizlik» (E03_01–E03_16);
  - «Ağıllı ev və avtomatlaşdırma» (E04_01–E04_07).
- «Alt qrup» sütunu ayrıca qrup olmur.
- «Güc elektrik sistemləri» qrupu Excel-də yoxdur. Onun 9 sinfi (avtomat, lövhə, kabel …) sadə formla, sonuncu qrup kimi qalır.
- Köhnə siniflər slug-ları saxlanılaraq kartlara çevrilib:

  | Köhnə slug | Kart |
  |---|---|
  | `rozetkalar-ve-acarlar` | E01_01 Elektrik rozetkaları |
  | `isiqlandirma-cihazi-led-…` | E02_02 Tavan işıqlandırıcıları |
  | `videomusahide-cctv` | E03_06 Müşahidə kameraları |
  | `domofon-sistemi-sks-siqnalizasiya` | E03_09 Domofonlar |
  | `agilli-ev-sistemi` | E04_01 Ağıllı ev kontrollerləri |

- Köhnə «Rozetkalar və açarlar» və «Zəif cərəyan sistemləri və ağıllı ev» qrupları bağlanıb.

Qərarlar:
- **Satış.** Hamısı `sale: unit`:
  - əksəriyyəti ədəd / dəst;
  - E01_05, E01_06, E02_07, E02_08, E02_12 yalnız ədəd;
  - trek rels: ədəd / xətti metr;
  - LED lent: xətti metr / rulon / dəst;
  - lampalar: ədəd / paket;
  - profillər: xətti metr / ədəd / dəst;
  - komplektləşdiricilər: ədəd / dəst / paket;
  - E03_08, E03_13, E04_07 yalnız dəst.
- **Brend və ölkə** bütün kartlarda məcburidir (mühərrikin default davranışı).
- **Ortaq bloklar.** Hər biri bir dəfə yazılıb, bütün kartlarda eyni slug-la işlənir:
  - «Nominal gərginlik»: `kart-el-gerginlik` (min) ≤ `kart-el-gerginlik-maks` + `kart-el-cereyan-novu`;
  - «Ağıllı ev uyğunluğu»: «Var» seçiləndə sistemin adı məcburi olur, Matter və qoşulma yolu açılır;
  - «Rabitə və qoşulma»: «Yoxdur» başqa seçimlə birlikdə olmur; Wi-Fi və radio seçiləndə tezlik yazılır;
  - «Əlavə idarəetmə cihazı»: model və komplektdə olub-olmaması;
  - «Qidalanma»: batareya / akkumulyator seçiləndə tip və say məcburidir;
  - «PoE», «IP qorunma», «Rəng» + «Səth».
- **İşıq kartlarının nüvəsi.** «İşıq mənbəyi» (daxili LED / dəyişən lampa), güc, gərginlik, ölçü, material, IP, lm / K / CRI, dimm və ağıllı ev bloku. «Dəyişən lampa» seçiləndə soket və lampa sayı məcburi olur. Gömülən spot və tavan işığında «Montaj boşluğu» açılır.
- **Zəmanət.** E03 və E04 kartlarında ortaq `kart-zemanet` + `kart-zemanet-muddeti` var.
- **E03_15.** «Uyğunluq sənədi» `document` sahəsidir: fayl və ya link.
- **Mətn sahələri.** Çox hissəli dəyərlər mətn sahəsində yazılır: portlar, giriş / çıxış, yük limiti, dəstin tərkibi.

## İqlim (24.11.2026)

Mənbə: `Archi_AZ_Iqlim_Kataloq_AZ.xlsx`, faylı `iqlim.php`. 37 kart, kodları H01–H15_5. Atribut slug-ları `kart-iq-…` (ortaq) və `kart-hNN-N-…` (karta aid).

**Qruplar.** Excel-in 4 blokudur, çünki Kateqoriyalar vərəqi «4 əsas blok» deyir:

| Qrup | Kartlar |
|---|---|
| İsitmə | 11 |
| Kondisionerləşdirmə | 7 |
| Havalandırma | 7 + 3 sadə sinif (kanallar, damperlər, filtrlər) |
| İdarəetmə və komplektləşdiricilər | 12 |

Sadə formla qalan iki qrup da var:
- Borular, armatur və kollektorlar;
- Sənaye və mərkəzi kondisionerləşdirmə (çiller, sənaye nəmləndiricisi).

**Köhnə ağac.** 11 köhnə sinif slug-ı saxlanaraq karta çevrilib. Birləşmələr:
- «Kanal ventilyatorları» → H10, «Tip = Kanal üçün» yazılır;
- Santexnikadakı «Dəsmal quruducu» (`desmal-qurudan`) → H03. Santexnika faylı onu artıq siyahıda saxlamır.

Köhnə «Qazanlar» və «İstilik nasosları» qrupları bağlanıb.

**Vahidlər.**
- **H06_2 kabel:** «Satış forması» vahidi təyin edir (`unit_when`): dəst və ya metr.
- **H01 radiator:** «seksiya» vahidi yoxdur. Radiator ədədlə satılır, «Qiymət aiddir: bütöv / bir seksiya» sahəsi qiymətin nəyə aid olduğunu göstərir.

**Mənfi rəqəm (24.11).** Rəqəm sahəsi adətən > 0 olmalıdır; kartda `rules.min` 0 və ya mənfi verilibsə, o həddə qədər mənfi dəyər qəbul olunur («−15» tipoqrafik mənfi ilə də). Xarici temperatur: 4 rəqəm (soyutma / isitmə, min ≤ maks, −60…+60 °C).

## Tekstil və Landşaft (23.11.2026)

**Tekstil** (`Archi_AZ_Tekstil_Dekor_Kataloq_AZ.xlsx`, faylı `tekstil.php`) — 39 kart, kodları T01_1–T15_6.
- **Slug-lar:** atribut slug-ları `kart-tx…` (ortaq) və `kart-txNN-N-…` (karta aid). Tavan faylı T01–T11 kodlarını tutur, ona görə prefiks ayrıdır.
- **Qruplar** Excel-in 3 blokudur:
  - Pərdələr və günəşdən mühafizə (16);
  - Ev tekstili (13 kart və sadə formlu «Hamam xalatı»);
  - İnteryer dekoru (10).
- **Köhnə siniflər:** 23 köhnə sinif slug-ı saxlanaraq karta çevrilib, 2 sinif birləşdirilib. «Dekorativ işıqlandırma cihazı» bağlanıb: lampalar Elektrik bölməsindədir.
- **Parça tərkibi:** liflərin çoxlu seçimi + «Tərkib, %» mətn sahəsi. 100%-in avtomatik yoxlaması yoxdur.
- **Fərdi ölçü:** «Fərdi ölçü» seçiləndə mövcudluq yalnız «Sifarişlə» olur (`on_order_when`).

**Landşaft** (`Archi_AZ_Landsaft_Kataloq_AZ.xlsx`, faylı `landsaft.php`) — 48 kart, kodları L01_1–L12_6.
- **Slug-lar:** `kart-ls…` / `kart-lNN-N-…`.
- **Qruplar:** Excel-in 12 alt bölməsidir, 3 naviqasiya bloku deyil. Bunun ardınca 4 sadə qrup gəlir: uşaq/idman, bağ tikililəri, landşaft işıqlandırması, drenaj.
- **Köhnə qruplar:** təkrarlanan köhnə qruplar (drenaj, MAF, hovuz) bağlanıb.
- **Vahidlər:** kq / l / m³ / ton mühərrikdə yoxdur. Torpaq, malç, toxum və çınqıl paketlə satılır, xalis miqdar «Qablaşdırma»da yazılır.
- **Dəstin tərkibi:** satış vahidinə görə şərt qoymaq olmur. Bu sahə «Tip = dəst» olanda məcburidir.

**Hər iki faylda:**
- Hər kartda «Əlavə xidmətlər» (çatdırılma, montaj …) seçimləri var. Bunlar ayrıca `kart-tx-xidmet-*` və `kart-ls-xidmet-*` atributlarıdır.
- Eyni məhsulun bir neçə bölmədə göstərilməsi (bağ mebeli ↔ mebel, terras ↔ döşəmə) hələ qurulmayıb.

## Tavanlar 38 → 20 (23.11.2026)

Mənbə: müştərinin `Tavanlar_kartlar_38-20_AZ.xlsx` və `Tavanlar_audit_AZ.docx` faylları. Faylda ID-lər prod-dakı ID-lərdir.

**Qruplar (6):**
- Tavan növləri (10 sinif);
- Karkas (110-un yeni adı): Profillər, Birləşdiricilər;
- Asqılar və bərkidicilər: Asqılar, Ankerlər, Vintlər, Klipslər;
- Kənar profilləri (113-ün yeni adı): Kənar və künc profilləri;
- Montaj hissələri (114-ün yeni adı): Montaj hissələri, Reviziya qapaqları;
- yeni «Tavan dekoru»: Tavan plintusu və qaltel.

Bağlananlar:
- 112, 115, 116 qrupları;
- 42-ci sinif (divar kağızı / boya). Onun məhsulları «Tətbiq sahəsi: Tavan» ilə göstərilməlidir, bu hələ qurulmayıb.

**Birləşmə.** Əsas sinif ID-sini və slug-ını saxlayır, adı dəyişir:

| Əsas slug | Yeni ad | İçinə birləşənlər |
|---|---|---|
| `dartma-tavan-ucun-profiller` | Profillər | 261–263 |
| `bir-seviyyeli-birlesdiriciler` | Birləşdiricilər | 269, 271, 272 |
| `birbasa-asqilar` | Asqılar | 265, 282–285 |
| `divarboyu-kunc-profilleri` | Kənar və künc profilləri | 274–276 |
| `montaj-platformalari` | Montaj hissələri | 278, 279 |
| `boyana-bilen-reviziya-qapaqlari` | Reviziya qapaqları | 281 |

**Kartların yığılması.** Köhnə K-kartları faylda `$legacy` olaraq olduğu kimi qalır. `$fold` onları bir sinfə yığır:
- **«Növ».** Birinci sahə «Növ»-dür: məcburi və filtrdir, seçimləri keçmiş siniflərdir.
- **Görünmə.** Hər sahə yalnız gəldiyi növ(lər)də görünür.
- **Öz şərti.** Sahənin öz şərti varsa (məs. «Forma»), «Növ» ilə AND olur.
- **Məcburilik.** Sahə yalnız onu göstərən bütün növlərdə məcburi olubsa məcburidir. Məsələn, Montaj hissələrində «Material» yalnız platformada məcburi idi, indi ixtiyaridir.

**Dublikatlar bir atributa birləşir** (`move_values` cavabları köçürür):
- Material: `kart-k1/k2/k3/k4/k5-material`;
- Qoruyucu örtük;
- Birləşdirilən profil 1 / 2;
- Bərkitmə / birləşmə üsulu;
- Təchizat forması. Seçimləri «Növ»-ə görədir: tros seçimləri yalnız «Asqı trosu»nda;
- Montaj üsulu (kənar);
- Çərçivə materialı.

«Tavan növü» (786, 820) və «Uyğun sistem» (760) əvəzinə ortaq `kart-tavan-uygun-tavan` gəlir. O, bütün komplektləşdiricilərdə birinci sahədir, ankerlərdə / vintlərdə / klipslərdə isə ixtiyaridir.

**Vahidlər** (`unit_when` ilə növə bağlıdır):
- Asqılar: lm və rulon yalnız tros üçün;
- Kənar: rulon yalnız örtücü lent üçün, cüt yalnız uc qapağı üçün;
- Tavan növlərinə (akustikdən başqa) m² əlavə olunub;
- Kesson: ədəd / m²;
- Plintus: ədəd / xətti metr.

**Yeni sahələr:**
- Yanğın təhlükəsizliyi sinfi (`kart-tavan-yangin`, Euroclass / KM) bütün tavan növlərində var;
- RH %, NRC və αw Armstrong və akustik kartlardadır;
- Kesson (T10) və plintus (T11) kartları;
- uyğunluq sənədi (T02 / T08 / T09) artıq məcburi deyil (sahibkarın qərarı).

**Filtr.** «Saytda filtr = bəli» olan sahələr `filter => true` ilə gəlir. Kataloqda kart parametrləri üzrə filtr hələ ayrıca mərhələdir.

## Məhsul adı RU/EN və köhnə linklər (24.11.2026)

Mənbə: `TZ_Tavanlar_RU-EN_nazvanie.docx`.

- **Ad.** Yalnız AZ adı məcburidir. Boş RU/EN adı əvəzinə saytda AZ adı göstərilir (`APP_FALLBACK_LOCALE=az`; Spatie boş sətri də boş sayır).
- **Formada nişan.** Admin formasında boş RU/EN tabında «boş» nişanı görünür (`ProductResource::nameTabs()`).
- **Slug.** Slug yalnız AZ adından yaranır.
- **Köhnə linklər.** Bağlı sinif və ya qrup üçün `merged_into` hədəfi yoxdursa, link ən yaxın aktiv yuxarı səviyyəyə 301 ilə gedir: əvvəl qrupa, sonra bölməyə (`CatalogController::liveParent`). Belə linklər əvvəllər süzgəcsiz bütün kataloqu açırdı. Bu, 42-ci sinfə (→ Tavan növləri) və 16.11-dən qalan boş 20–23 qruplarına (→ Tavanlar) aiddir.

## Döşəmələr D13–D22 (24.11.2026)

Mənbə: `TZ_Doshemeler_proqramci_AZ.docx`. Excel olmadığı üçün atributlar TZ-dəki təklifdən qurulub.

**Qruplar.** `doseme.php` indi üç qrupludur:
- `doseme-ortukleri`: D01–D16;
- `texniki-doseme-ve-alt-sistemler`: D17 (qaldırılmış döşəmə), D19 (qara baza);
- `altliqlar-ve-birlesdirici-elementler`: D18 (plintus), D20 (altlıq), D21 (keçid profilləri), D22 (dempfer lenti).

**Adlar.** Faylda qrup və sinif adları prod admin-dəki adlardır. Importer adları fayldan yazır, ona görə admin-də ad dəyişəndə faylı da yeniləyin.

**Yeni vahidlər.** `SALE_UNITS`-ə üç vahid əlavə olunub:
- `sheet` (Vərəq): mozaika, qara baza;
- `kg`: özüyayılan;
- `litre`.

Kisə / vedrə `pack` olaraq satılır, növü «Qablaşdırma növü» sahəsindədir. Panel `piece` olaraq satılır.

**`hide_classes`.** Admin-də söndürülmüş sinif (`seki-pliteleri-ve-tamet`) kart olaraq qalır, amma import onu yenidən aktiv etmir.

**Qiymət.** m² ilə satılan kartda paketin sahəsi `package_size`-a yazılmır. Əks halda kalkulyator m²-ni paketə çevirib m² qiymətinə vururdu.

**Qrup sinxronu.** Sinfin qrupu admin-də dəyişəndə məhsulların `category_id`-si də dəyişir (`SubCategory::booted`).

**Admin məhsulları.** Admin-də yaradılan məhsulda «Təsdiqlənib» default olaraq açıqdır.

**Gözləyir.** Parket siniflərinin (19 / 20 / 254) birləşdirilməsi müştərinin qərarını gözləyir. Köhnə slug-lar dəyişməyib.

## Santexnika S13–S17 və Divar 7 qrup (25.11.2026)

Mənbə: `TZ_Santexnika_proqramci_AZ.docx`, `TZ_Divarlar_proqramci_AZ.docx`.

**Santexnika.** 12 mühəndis sinfinə kart əlavə olundu (S13_1–S17_2): borular, fitinqlər, kranlar, sızdırmazlaşdırıcılar, filtrlər, sayğac, nasos, boyler, PVC kanalizasiya, septik. Satış vahidləri:
- çubuq `piece` kimi satılır (çubuğun uzunluğu məcburidir);
- bux `roll` kimi satılır (buxun uzunluğu məcburidir);
- hər ikisi `lm` ilə də satıla bilər;
- vahid «Tədarük forması» cavabına bağlıdır (`unit_when`).

Ortaq sahələr `kart-san-*` adlıdır: diametr, qoşulma (düym), PN, divar qalınlığı, çubuq / bux uzunluğu, maks. temperatur.

**Divar.** Fayl admin-dəki 7 qrupu izləyir; qalan 14 qrup `retire_groups`-dadır.
- **Yapışqanlar.** 5 yapışqan sinfi `divar-kagizi-yapisqani` sinfinə («Yapışqanlar») birləşib. İlk sahə «Təyinat»dır (`kart-wk01-teyinat`, filtr). Köhnə linklər 301 ilə yeni sinfə gedir.
- **Yeni vahidlər.** Panellərə, kərpicə və akustik panellərə m², reykalara və moldinqlərə xətti metr əlavə olunub.
- **Arakəsmələr.** W13_1–W13_4 kartları əlavə olunub. Karkas və şüşə arakəsmədə «Təklif növü = Layihə üzrə» seçiləndə qiymət sorğu ilə verilir.

**Gözləyir.** Köhnə slug-lar dəyişməyib (aşağı prioritet).

## Qapılar, pəncərələr və şüşələmə (25.11.2026)

Mənbə: `Archi_AZ_Qapi_Pencere_Kataloq_AZ.xlsx`. Faylda 31 kart var (D01_1–D12), fayl adı `qapi.php`.

**Kod və slug-lar.** Kart kodları Döşəmənin kodları ilə üst-üstə düşür. Kod yalnız məlumat üçündür, ona görə bu zərərsizdir. Atribut slug-ları isə ayrıdır:
- ortaq sahələr: `kart-qp-*`;
- karta xas sahələr: `kart-qdNN-*`.

**Qruplar.** Excel-in 4 bloku 4 qrup olur:
- `qapilar`: D01_1–D03_2;
- `pencere-bloklari`: D04–D07;
- `suseleme`: D08–D09;
- `komplektlesdiriciler-ve-furnitura`: D10_1–D12.

Excel-dəki 12 alt bölmə qrup deyil.

**Köhnə siniflər:**
- 6 sinif kart kimi saxlanılıb: daxili qapı, giriş qapısı, yanğına davamlı qapı, pəncərə bloku, pəncərəaltı, ağcaqanad toru.
- Birləşənlər:
  - gizli qapı → D01_1 («Qutu növü = gizli»);
  - qapı furniturası → D10_1;
  - şüşəpaket → D08.
- Rolletlər/jalüzlər bağlanıb (tekstil bölməsinə aiddir).
- 6 boş qrup bağlanıb.

**Vahidlər.** Polotno `piece`, dəst/blok `set`, metr `lm`, m² `m2`, cüt `pair` kimi satılır. Pəncərəaltında «Sifariş ölçüsü» seçiləndə məhsul «Sifarişlə» olur (`on_order_when`).

**Ortaq bloklar:**
- material, açılma üsulu və istiqaməti, ölçülər;
- rəng və örtük (iki tərəf fərqlidirsə, ikinci rəng və örtük);
- şüşə / şüşəpaket, profil;
- sənədə əsaslanan siniflər: U / Rw / hava / su / külək / RC / EI. Sinif seçiləndə sənəd məcburidir.

## Mebel və mebel furniturası (25.11.2026)

Mənbə: `Archi_AZ_Mebel_Furnitura_Kataloq_AZ.xlsx`. Bir bölmədə 64 kart var, iki fayla bölünüb.

**İki fayl:**
- `mebel_furnitura.php`: F01_1–F12_4, 12 qrup, `sort_order` 15–26 faylın özündə yazılıb.
- `mebel.php`: M01_1–M15_2, 15 qrup, `sort_order` 0–14.

Qruplar Excel-in 27 alt bölməsidir. Fayl öz qrupuna `sort_order` yazırsa, o qalib gəlir (`CardImporter::import`: `$def + ['sort_order' => $i]`).

**Import sırası.** Əvvəl `mebel_furnitura`, sonra `mebel`. Furnitura faylı köhnə 6 sinfi öz qruplarına aparır. Mebel faylı da köhnə boş qrupları bağlayır (`retire_groups` yalnız `mebel.php`-dədir).

**Slug-lar.** Mebel `kart-mb-*` / `kart-mNN-*`, furnitura `kart-mf-*` / `kart-fNN-*`. İki fayl arasında ortaq atribut yoxdur, `kart-zemanet` istisnadır.

**Kartsız qalanlar.** Mətbəx texnikası, moykalar və önlük «Mətbəx texnikası və moykalar» qrupunda kartsız qalır. Xam lövhə, kənar lenti və şpon «Mebel plitələri və materialları» qrupunda kartsız qalır. Hər iki qrup ən sondadır (27, 28), çünki Excel bunları kataloqdan çıxarır.

**Yük.** Əvvəl «Yük nəyə aiddir» soruşulur (hissə / cüt / dəst / tam məhsul). Kq sahəsi yalnız bundan sonra açılır və məcburi olur.

**Fərdi ölçü.** Mebeldə fərdi ölçü seçiləndə nümunə komplekti və qiymətin əsası yazılmalıdır. Furniturada fərdi ölçü (F12_1–F12_3) seçiləndə məhsul «Sifarişlə» olur.

**Gözləyir.** Bağ mebeli (M15) Landşaftın L08 kartları ilə təkrarlanır. Excel bağ mebelinin burada qalmasını, Landşaftdan isə keçid verilməsini istəyir. Hansının saxlanacağına qərar verilməlidir.

## İqlim və Elektrik auditi (30.11.2026)

Mənbə: `TZ_Istilik_ventilyasiya_bolmesi_30.11.2026.docx`, `TZ_Elektrik_bolmesi_30.11.2026.docx`.

**Kartsız siniflər.**
- İqlimdə 9 sinfə kart əlavə olundu: H16_1–H16_4 (borular, çənlər, komplektləşdiricilər, kollektorlar), H17_1–H17_3 (kanallar, damperlər, filtrlər), H18_1–H18_2 (çiller, sənaye nəmləndiricisi; «Layihə üzrə» seçiləndə qiymət sorğu ilə verilir). Passiv 120-ci sinif olduğu kimi qaldı.
- Elektrikdə «Güc elektrik sistemləri» qrupuna E05_01–E05_09 kartları əlavə olundu. Kabel metrlə və ya rulonla satılır (vahid «Satış forması» cavabına bağlıdır); nominal cərəyan, kəsik, kA və mA standart dəyərlər siyahısından seçilir.

**Slug-lar.** İqlimdə 3 qrupun və 12 sinfin, Elektrikdə 8 sinfin slug-ı dəyişdi. Bunlara 118-ci sinfin uzun slug-ı da daxildir: indi `istilik-sistemi-ucun-komplektlesdiriciler`.
- **Redirekt.** Köhnə slug `catalog_slug_redirects` cədvəlinə yazılır. `CatalogController::mergedTarget` köhnə linki 301 ilə yeni slug-a göndərir.
- **Import.** Kart faylları yeni slug-ları işlədir. Bazada sinif və ya qrup hələ köhnə slug-dadırsa (məsələn, sıfırdan qurulmuş ağac), `CardImporter::renamed()` onu redirekt cədvəlindən tapıb adını dəyişir. Belə olanda yeni slug-la ikinci nüsxə yaranmır.
- **Növbəti dəyişikliklər.** Slug-ı dəyişmək üçün `CatalogSlugRedirect::rename($type, $old, $new)` çağırılır, sonra faylda slug yenilənir.

**Kataloq filtrləri.**
- **Bölmə və qrup səhifəsi.** Filtrlər səhifədəki məhsulların cavab verdiyi kart atributlarından qurulur: məhsulun öz sinfində filtr kimi işarələnmiş atributlar, ən çox istifadə olunan 8-i (`CatalogController::scopeAttributes`). Seçimlərdən yalnız hansısa məhsulda olanlar göstərilir.
- **Köhnə çiplər.** Kafel üçün «Səth» və «Ölçü» çipləri yalnız süzgəcsiz kataloqda qalır.
- **Brend siyahısı.** Yalnız cari seçimdə məhsulu olan brendlər göstərilir, sayları da həmin seçimə görədir. Seçilmiş brend siyahıdan düşmür ki, işarəni götürmək mümkün olsun.

**Məhsul səhifəsi.**
- **Breadcrumb.** Ana səhifə / Kataloq / Bölmə / Qrup / Sinif / Məhsul; hər biri `?section=` / `?group=` / `?class=` linkidir.
- **Aralıq.** `lte`/`lt` ilə bağlı min–maks cütü bir sətirdə göstərilir: «Nominal gərginlik — 220–240 V». Dəyərlər bərabərdirsə, bir dəyər yazılır.
- **Vahid.** Bütün məhsullarda «/ ədəd» formatında, kiçik hərflə yazılır. m² ilə satılan məhsulda stokun yanında «≈ m²» göstərilmir.

## Mebel auditi (02.12.2026)

Mənbə: `TZ_Mebel_bolmesi_02.12.2026.docx`. Miqrasiyalar: `2026_12_02_100000_rename_mebel_slugs`, `2026_12_02_100100_apply_mebel_audit`.

**Seçim dəyərlərinin ru/en tərcüməsi (bütün bölmələr).**
- **Lüğət.** Kart fayllarında `$a('Düz')` kimi yalnız az yazılan seçimlərin tərcüməsi bir lüğətdədir: `database/seeders/data/product_cards/option_values.php` (az → [ru, en], 2783 dəyər).
- **Tətbiqi.** `CardValues::complete()` lüğəti importda tətbiq edir, `CardValues::fillStored()` isə bazada qalan bütün seçimlərə (miqrasiya və `ProductCardSeeder`). Seçimdə tərcümə artıq varsa, o saxlanır.
- **Yeni dəyər.** Faylda yeni az dəyər yaranırsa, lüğətə də əlavə olunur.
- **Vahidlər.** Söz vahidləri (ədəd, nəfər, ay, il, saat, sm, kq…) `CardUnits::label()` ilə cari dildə göstərilir. Kart sxemi, filtr və köhnə xüsusiyyətlər cədvəli bundan istifadə edir. SI işarələri (mm, kg, W) hər dildə eynidir.

**Yeni qaydalar.**
- **`rules.offer`.** Ortaq atributun bu sinifdə göstərilən seçimləri. Mebeldə «İcazə verilən yük nəyə aiddir» hər kartda yalnız öz hissələrini göstərir: oturacaq, yataq yeri, rəf, çəkməcə, ştanq, qarmaq, masa üstü və tam məhsul.
- **`rules.unit_from`.** Rəqəmin vahidi başqa bir dropdown cavabından götürülür. Uşaq çarpayısında «Yaş vahidi = İl» seçiləndə səhifədə «3–6 il» yazılır, vahid ayrıca sətir kimi çıxmır.

**Kartlar.**
- **Furnitura xidməti.** Xidmət atributunun adı «Quraşdırma xidməti» oldu (`kart-mf-montaj-xidmeti`), quraşdırma üsulu isə «Montaj» olaraq qaldı.
- **Min/maks adları.** «…, minimum / maksimum» formatına keçdi (M05_3, M12_1, M12_2).
- **Künc sahələri.** Künc sahələri yalnız künc modeldə görünür. M06_2-yə «Forma» sahəsi əlavə olundu.
- **Saylar.** Say sahələrinin tipi indi «Rəqəm»dir (`numeric`).
- **En filtri.** Divan, masa, çarpayı və şkaf kartlarında «En» açıq filtrdir: `$dims('top')`.

**Admin formu.** «Ölçü (a × b)» sahəsinin hissələri atributun adından götürülür. Məsələn, «Kəsik ölçüsü (en × hündürlük)» üçün hissələr «en» və «hündürlük» adlanır (`CardForm::sizePartNames`). Ölçüyə mətn yazılanda «rəqəm olmalıdır» xətası çıxır.

**Qrup filtrləri.** İki sinfin eyni adlı ayrı atributları ayrı bloklarda qalır, amma blokun adına sinfin adı əlavə olunur: «Tip — Yazı və kosmetik masalar». Bloklar birləşdirilmir, çünki ayrı atributlar üzrə filtr «və» ilə işləyir və nəticə boş çıxardı.

**Çatdırılma və qaytarma.** Məhsul səhifəsindəki bloklar `CardPresenter::assurance()` ilə qurulur:
- kartın «Çatdırılma» cavabı məhsulun `free_delivery` bayrağından üstündür: «Qiymətə daxildir» seçiləndə öz bloku çıxır, «Ayrıca» və «Təklif edilmir» seçiləndə blok çıxmır;
- fərdi ölçü və ya sifarişlə hazırlanan məhsulda 14 günlük qaytarma bloku çıxmır;
- heç bir bayraq yoxdursa, blok da yoxdur. Əvvəl belə halda hər iki blok göstərilirdi.

**Slug-lar.** 4 qrupun və 19 sinfin slug-ı dəyişdi. `CatalogSlugRedirect::rename` indi `card_settings.merged_into` istinadlarını da yeniləyir. Bağlı köhnə 74-cü qrup `metbex-texnikasi-ve-moykalar-kohne` adını aldı, çünki onun slug-ı 78-ci qrupa verildi.

**Edilmədi (müştəri qərarı gözlənilir).**
- **Kartsız 10 sinif** (153, 166, 167, 162, 169–174). Excel bunları açıq şəkildə kataloqdan kənarda saxlayır: «Mətbəx texnikası ayrıca məhsul kimi bu bölməyə daxil edilmir», «Xam MDF, LDSP, faner… daxil deyil». Parametrləri müştəri göndərəcək.
- **162 təkrarı.** 162-ci sinif 170–174 sinifləri və Santexnikadakı 317-ci sinif ilə təkrarlanır.
- **Bağ mebeli.** Mebeldə 527/528, Landşaftda 425/426 eyni məhsulları əhatə edir.

## Tekstil auditi (02.12.2026)

Mənbə: `TZ_Tekstil_bolmesi_02.12.2026.docx`. Miqrasiyalar: `2026_12_03_100000_rename_tekstil_slugs`, `2026_12_03_100100_apply_tekstil_audit`.

**Xidmətlər.** Hər kart yalnız öz xidmətlərini soruşur (`tekstil.php`, `$serviceOf` / `$serviceSets`):
- pərdə, parça və mebel üzlüyü: ölçmə, tikiş, çatdırılma, montaj;
- jalüz, rulon, karniz, markiz: ölçmə, çatdırılma, montaj;
- montaj hissələri, güzgü, rəsm, saat: çatdırılma, montaj;
- xalça: çatdırılma, ölçmə isə yalnız fərdi ölçüdə;
- qalan hamısı: yalnız çatdırılma.

Satıcı xidmət üçün «Təklif edilmir» seçəndə həmin sətir saytda göstərilmir. `CardPresenter` bunu bütün bölmələrdə edir.

**Bütün bölmələrdə.** Bu dəyişikliklər başqa bölmələrin kart faylları yenidən idxal edilmədən, bazada yerində edildi:
- **Min/maks adları.** «…, min / maks» adları «…, minimum / maksimum» oldu.
- **Çəki vahidi.** Hər yerdə «kg» yazılır («kq» deyil): sahə vahidləri və «kg», «m²/kg» seçimləri dəyişdi.
- **Validasiya mesajı.** «:max-dan kiçik» yerinə «ən çoxu :max ola bilər» yazılır.

**Tekstil kartları.**
- **T06_1.** «Paketdə miqdar» rəqəmin yanında vahidi ilə göstərilir («100 ədəd»): `rules.unit_from` qaydası.
- **T14_2.** Sahələr «Daxili en» və «Daxili hündürlük» adlanır.
- **Sinif 211.** Passiv işıqlandırma sinfinin köhnə linki Elektrik → «Masa lampaları» sinfinə yönləndirilir (`merge`).

**Slug-lar.** 18 sinfin slug-ı dəyişdi. Müştəri 405-ci sinfin həm adını, həm də slug-ını adminda özü dəyişmişdi: `interyer-dibcekleri-ve-kaspolar`. Fayl buna uyğunlaşdırıldı, köhnə slug isə redirektə əlavə olundu.
> Yenidən idxaldan əvvəl prod ağacı ilə adları müqayisə edin; slug-ın uyğun gəlməməsi də yoxlanılmalıdır.

**Gözləyir.**
- **221 «Hamam xalatı».** Excel-də kartı yoxdur, parametrləri müştəri göndərməlidir.
- **Təkrarlanan siniflər** (394/389, 392/390, 405/432). Qərarı müştəri verəcək.

## Landşaft auditi (03.12.2026)

Mənbə: `TZ_Landsaft_bolmesi_02.12.2026.docx`. Miqrasiyalar: `2026_12_03_110000_rename_landsaft_slugs`, `2026_12_03_110100_apply_landsaft_audit`.

**Xidmətlər (§2).** Hər kart yalnız öz xidmətlərini soruşur (`landsaft.php`, `$serviceOf` / `$serviceSets`):
- **Bitkilər və qazon:** çatdırılma, əkin, hazırlıq.
- **Torpaq, malç və çınqıl:** çatdırılma, hazırlıq.
- **Örtük, bordür, terras, hasar, darvaza, çardaq, hovuz, süni qazon:** çatdırılma, montaj, hazırlıq.
- **Qalan kartlar:** çatdırılma, montaj.

**Vahid və adlar (§3).**
- **Vahid rəqəmin yanında.** «Qablaşdırmada miqdar», «Yük həddi» və L12_4 «Materialın miqdarı» vahidi ilə bir sətirdə göstərilir («10 ədəd», «150 kg»): `rules.unit_from`.
- **Hündürlük / Qalınlıq.** Plitə, bordür və terras kartlarında (L01_1–L01_3, L02_1, L03_1) üçüncü ölçü «Qalınlıq» adlanır: `kart-ls-qalinliq`, `$dims(..., thick: true)`. Qalan kartlarda «Hündürlük»dür.
- **Uzunluq vahidi.** «cm» yerinə «sm» yazılır. Hazır hovuzun ölçüləri mm ilədir.
- **Min/maks adları.** ru/en adlarda da «минимум / maximum» yazılır.
- **Nasos.** Sahələr «İş nöqtəsində sərf / basqı» adlanır.

**Aralıq sətri.** `lte` cütü yalnız adı aralıq olanda bir sətirdə göstərilir: aşağı sahə «…, minimum» və ya yuxarı sahə «…, maksimum» adlanmalıdır. Nasosun iş nöqtəsi ilə «Maksimum sərf», üst qatın qalınlığı ilə «Ümumi qalınlıq» kimi yoxlama cütləri ayrı sətirlərdə qalır. Əvvəl bunlar səhvən «3–14 mm» kimi göstərilirdi.

**Slug-lar (§4).** 4 qrupun və 15 sinfin slug-ı dəyişdi. Sinif 226-nın slug-ında daxili qeyd var idi; indi `terras-lovheleri`dir.

**Gözləyir.**
- **Kartsız 11 sinif** (229, 230, 231, 239, 240, 242–245, 252, 253): Excel-də yoxdur.
- **Kəsişən siniflər:** 243 ↔ Santexnika, 244/245 ↔ Elektrik, 228/415 ↔ Döşəmə «İdman örtüyü».

## Agent yoxlaması (18.11.2026)

Üç Excel üzrə 6 agent (3 admin, 3 satıcı+alıcı) lokal saytda məhsul əlavə etdi. Düzəlişlər
(miqrasiya `2026_11_18_120000_apply_card_test_fixes`):
- Səbət səhifəsi kataloq qiymətini (m²) yox, satılan vahidin qiymətini (`salePrice`) göstərir,
  vahidin adı ilə («36.96 ₼ / paket»); «Sifarişlə» məhsulun sayı stokla məhdudlaşmır.
- Qiymət, endirim və stok nişanı bir yerdən: `Product::priceLabel()` («28.00 ₼ / m²»,
  «Qiymət sorğu ilə»), `discountLabel()` (iki qiymətdən hesablanır — köhnə `discount_percent`
  sütunu yox), `stockBadge()` («Sifarişlə», «Sorğu ilə»).
- Döşəmə və Tavan ölçüləri də açıq siyahıdır (Excel: «Hazır ölçü və ya rəqəmlər»).
- Fərdi ölçü (W01_2, W07, W10, W12_1, W12_2) yalnız «Sifarişlə» (`on_order_when`).
- Admin: yeni məhsulda çoxseçim boş siyahı ilə başlayır (əvvəl bir qutu hamısını işarələyirdi);
  sorğu ilə məhsula qiymət tələb olunmur; stok tam rəqəmdir; gizlənmiş sahənin cavabı
  asılı sahələri açıq saxlamır (server də); siyahısız ölçünün izahı görünür.
- Satıcı: «Qaralama saxla» brauzer yoxlamasız göndərilir; tək mümkün satış vahidi özü seçilir;
  kartlı sinifdə «Brend *».

Açıq qalanlar (növbəti mərhələ): kataloq filtrləri kart parametrlərinə görə deyil (brend
siyahısı və «Səth / Ölçü» filtrləri ümumidir); bir məhsulun bir neçə kateqoriyada göstərilməsi;
admin formasında şəkil məcburi deyil; kəsr stok (m² kəsim) üçün stok sütunu tam rəqəmdir.

## Kart faylının formatı

```php
'classes' => [
    'laminat' => [                       // sub_category slug (yoxdursa yaradılır)
        'code' => 'D01',
        'name' => ['az' => …, 'ru' => …, 'en' => …],
        'sale' => 'area',                // area | board
        'quote_when' => [...],           // (ixtiyari) bu cavabda qiymət yox, sorğu
        'fields' => [ <sahə>, … ],
    ],
],
'plain' => [...],                        // qrupa köçən, kartsız siniflər
// Bir bölmədə bir neçə qrup: 'groups' => [[slug, name, classes, plain], …]
// Sinif ayarları: sale (area | board | unit), units (unit üçün icazəli vahidlər:
// piece, lm, pack, set, pair, roll, m2), unit_when (vahid → şərt: həmin vahid yalnız
// bu cavabda seçilə bilər), on_order_when (bu cavabda mövcudluq yalnız «Sifarişlə»),
// cut_unit (rulondan kəsim: lm | m2),
// Fayl səviyyəsində: open_size_lists => true — fayldakı bütün siyahılı ölçülər açıqdır.
// quote_when (bir şərt və ya şərtlər siyahısı — hər hansı biri), country_required.
'merge' => ['köhnə' => 'yeni'],          // məhsullar köçür, köhnə sinif bağlanır
// və ya 'köhnə' => ['into' => 'yeni', 'set' => [<atribut> => <seçim>]] — köçən məhsula
// cavab yazılır («Növ» = köhnə sinif); köhnə ?class= / ?group= linkləri 301 ilə yeni
// sinfə gedir (card_settings.merged_into → CatalogController::mergedTarget).
'move_values' => ['köhnə-atribut' => 'yeni-atribut'], // dublikatların cavabları: seçim eyni
                                         // mətnli seçimə, rəqəm / mətn olduğu kimi
'retire_classes' => [...],               // məhsulu yoxdursa bağlanan siniflər
'retire_groups' => [...],                // boş qalanda bağlanan qruplar
```

Sahə: `slug`, `name`, `type` (`dropdown`, `multiselect`, `decimal`, `size`, `text`,
`textarea`, `document` — fayl (public disk, `product-docs/`, PDF/şəkil ≤ 10 MB) və ya
`https://` link), `options` — atributun özünə aiddir və eyni slug bir neçə sinifdə
işlədilirsə **eyni olmalıdır** (importer fərqi görəndə dayanır). Sinfə aid olanlar:

| Açar | Mənası |
|---|---|
| `required` | Dərc üçün məcburidir (qaralama boş saxlanıla bilər) |
| `unit`, `hint` | Vahid və izah |
| `presets` | Seçim siyahısı: rəqəmlər və ya `"600×600"`. Varsa sahə **select**-dir və yalnız siyahıdakı dəyər qəbul olunur (server də yoxlayır); ölçüdə bir «L × W» seçimi (`card[id][pair]`), qarışıq uzunluqda min/maks uzunluq və en siyahının hissələrindən seçilir. Admin: Məhsul sinifləri → Atributlar → «Seçim siyahısı». Ölçülən dəyərlərə (qablaşdırmanın sahəsi) siyahı qoyulmur |
| `when` | `['attr' => <sahə slug>, 'in' => [<seçim slug>…]]` — sahə yalnız bu cavabda görünür. Şərtlər siyahısı = hər hansı biri (OR); `['all' => [şərt, şərt]]` = hamısı (AND), məs. «Növ = platforma» **və** «Forma = dairəvi» |
| `filter` | Kataloqda sinif səhifəsində filtr (`is_filterable`, `filter_priority = top` — açıq görünür; `'filter' => 'secondary'` yığılmış blokda). Seçim sahələri seçim kimi, rəqəm min–maks kimi süzülür (CatalogController::applyAttributeFilters). Bütün 8 faylda kart başına 1–6 filtr var (24.11) |
| `rules.lt` / `rules.lte` | Başqa rəqəm sahəsindən kiçik / böyük deyil |
| `rules.only` | Yalnız bu seçimlərlə dərc olunur («Döşəmədə istifadə» → Bəli) |
| `rules.mixed_when` | Ölçüdə min–maks uzunluq (qarışıq uzunluqlar) |
| `rules.square_when` | Kvadrat formada uzunluq = en |
| `rules.integer` | Tam rəqəm (boru sayı, asqı nöqtəsi sayı) |
| `rules.open` | Ölçü siyahısı açıqdır: siyahıdan seçim və ya «Başqa ölçü» (`__other__`) ilə yazılmış uzunluq × en |
| `rules.min` / `rules.max` | Rəqəmin sərhədləri (səsudma əmsalı ≤ 1,5). `min` ≤ 0 mənfi dəyərləri açır |
| `maps_to` | Məhsul hesabına gedir: `package_size`, `package_unit`, `roll_width`, `length_mm`, `width_mm` |

Seçim: `value` (az/ru/en), `slug`, `prompt` (seçiləndə mətn soruşulur: «Digər» →
dəqiq ad, «Bəli» → mənbə), `when` (seçim yalnız bu cavabda var), `exclusive`
(«Göstərilməyib» başqa seçimlə birlikdə olmur).

## Kod

| Sinif | Məsuliyyət |
|---|---|
| `Services\ProductCard\CardSchema` | Sinfin kartını massiv kimi qaytarır; şərtlərin yoxlanması |
| `Services\ProductCard\CardInput` | Kart cavablarını yoxlayır → `product_attribute_values` sətirləri |
| `Services\ProductCard\CardProduct` | Ümumi sahələr (brend, ölkə, kolleksiya, mövcudluq), satış vahidinin hesabı, saxlama |
| `Services\ProductCard\CardPresenter` | Məhsul səhifəsi: parametrlər, paket qiyməti, stokun m²-si |
| `Services\ProductCard\CardImporter` | Kart faylını bazaya yükləyir |
| `Filament\Resources\ProductResource\CardForm` | Admin formunda eyni kart |
| `resources/js/pages/business-product-card.js` | Satıcı formunda kartın göstərilməsi, canlı şərtlər |

## Qiymət və satış vahidi

Qiymət satıcının yazdığı kimi saxlanılır (AZN/m², teras taxtasında seçilmiş baza).
Bir **satılan vahidin** qiyməti `price × sale_factor`-dur (`Product::salePrice()`),
səbət və sifariş onu istifadə edir:

- **Qablaşdırma** (`package_size` var): `sale_factor` = qablaşdırmanın m²-si.
  Stok — qablaşdırma sayı; məhsul səhifəsi stokun m²-sini də göstərir.
- **Rulon** (`roll_width` var, qablaşdırma yox): `sale_factor` = rulonun eni, satış
  poqon metrlə; stok metrlə.
- **Taxta** (`board`): baza `piece` → 1, `lm` → uzunluq (m), `m2` → uzunluq × en.
- **Rulon tam** (`roll_width` + `roll_length`): `sale_factor` = en × uzunluq, vahid rulon.
  `cut_unit: m2` olan sinifdə kəsim m² ilə satılır (dartma tavan).
- **Satıcının vahidi** (`unit`): satıcı icazəli vahidlərdən birini seçir (`price_basis`
  sahəsi), qiymət və stok həmin vahidlədir; «Örtmə sahəsi» (`package_size`) yazılsa,
  səhifədə ≈ AZN/m² də göstərilir. `unit_when` olan sinifdə formada yalnız cavablara
  uyğun vahidlər qalır, server də yoxlayır; sorğu ilə qiymətdə vahid avtomatik seçilir.
- **Sorğu** (`quote_when`): qiymət yoxdur, səbətə əlavə olunmur; məhsul səhifəsində
  «Hesablama tələb et» forması `consultation_requests`-ə (`source = product`) yazır.

`availability`: `in_stock` (stok sayı ilə), `on_order` (stok məhdudlaşdırmır,
`lead_time_days` göstərilir), `unavailable` (alınmır).

## Növbəti bölmə üçün

1. Excel-i oxu (`xlsx` → PHP DOM ilə, kitabxana yoxdur), alt kateqoriyaları mövcud
   siniflərlə tutuşdur və istifadəçiyə xülasə ver.
2. `database/seeders/data/product_cards/<bölmə>.php` yaz; ortaq atributları
   (`kart-zemanet`, `kart-isti-doseme` …) yenidən istifadə et.
3. Fayla miqrasiya yaz (`2026_11_18_110000_import_divar_product_cards.php` nümunədir —
   tərcümələri `firstOrCreate` ilə əlavə edir, admin redaktələri qalır) və
   `ProductCardSeeder::FILES`-a əlavə et. Slug toqquşmasını əvvəlcə yoxla: importer
   eyni slug-lu sinfi başqa bölmədən köçürər.
4. `tests/Feature/ProductCardTest.php` nümunəsi ilə yeni qaydaları testlə.

## Tamamlayıcı məhsullar (07.12.2026)

Mənbə: `TZ_Tamamlayici_mehsullar_04.12.2026.docx`.

**Tamamlayıcı siniflər.**
- **Cədvəl.** Əlaqələr `sub_category_complements` cədvəlindədir: əsas sinif, tamamlayıcı sinif, `kind` (`required` / `recommended`), `sort_order`, `quantity_rule`, `calculator_material_norm_id`.
- **Admin.** Sinfin redaktə səhifəsində «Tamamlayıcı siniflər» bölməsi var (`ComplementsRelationManager`).
- **İdxal.** Müştərinin xlsx cədvəlindən idxal hələ edilməyib, fayl gözlənilir.

**«Unutma, bunu da al» bloku.** Seçimi `App\Services\Complements` edir:
- `forProduct()` — məhsul səhifəsi üçün:
  - əvvəl məhsulda əl ilə seçilmiş aksessuarlar gəlir;
  - sonra hər tamamlayıcı sinifdən bir məhsul: «Mütləq» siniflər «Tövsiyə»dən əvvəl;
  - sinif daxilində üstünlük: eyni brend → stokda olan → ən çox satılan;
  - ən çox 6 kart; məhsulu olmayan sinif göstərilmir.
- `forCart()` — səbət üçün: eyni qayda, amma səbətdə artıq olan siniflər çıxarılır.
- **Şablon.** Hər iki səhifə eyni partial-dan istifadə edir: `pages/partials/complements-block.blade.php`. Səbət səhifəsi onu `GET /cart/complements?ids=…` ilə alır.
- **JS.** «Səbətə əlavə et» düyməsini `resources/js/shared/complements.js` idarə edir.

**Usta bloku.** Məhsul səhifəsində yalnız `sub_categories.specialist_specialty_id`-də göstərilən ixtisasın ustaları çıxır:
- sahə boşdursa, blok gizlənir;
- ixtisas «Mebel şirkəti»dirsə (`furniture_company`), blokun başlığı «Sifarişlə hazırlayan mebel şirkətləri» olur.

**Mebel şirkətləri.** `SpecialistCategory::FurnitureCompany` kataloqda ayrıca bölmədir.
- **Detallar.** `hasDetails()` true qaytarır, ona görə profilin `details` bloku var: `furniture_types`, `own_production`, `made_to_order`, `lead_time_days`.
- **Qeydiyyat.** Ayrıca qeydiyyat kartı yoxdur (`hasOwnKind()` false), mütəxəssis «Mebel şirkəti» ixtisasını «Usta / Mütəxəssis» siyahısından seçir.
- **Sinifləri.** 9 sifarişli mebel sinfi bu ixtisasa bağlanıb (miqrasiya 2026_12_07_100100).

**Otaq bitkiləri.** Yeni kart T15_7 Tekstil → İnteryer dekoru qrupundadır, «Süni bitkilər» sinfinin yanında.

## Kataloq — yekun (22.12.2026)

TZ «Kataloq — yekun» (16.12.2026). Fayllar: `catalog_yekun_tree.php` (prod admində
yaradılan 2 bölmə, qruplar, 535–594 + 529–533 sinifləri — `CatalogTree::ensure` yalnız
çatışmayanı yaradır), `product_cards/yekun.php` (66 kart, `parts` formatı, Y529–Y594 +
Y068), `material_dictionary.php` (26 material), `yekun_synonyms.php` (axtarış sinonimləri),
`yekun_translations.php`. Miqrasiyalar `2026_12_22_100000/120000/130000`.

- **Material lüğəti** (`App\Support\MaterialCatalog`): 8 sinfin öz material atributu
  (`tezgah-materiali`, `onluk-materiali`, `eluzyuyan-materiali`, `canaq-materiali`,
  `vanna-materiali`, `dus-altligi-materiali`, `pencere-altligi-materiali`; `slab-materiali`
  slab sinfi yaranana qədər bağlanmayıb) eyni slug-lu variantlarla. Köhnə «Material»
  sahələri çıxarılıb, cavablar köçürülüb. `/catalog?material=<slug>` — siniflərarası səhifə;
  məhsul kartında material dəyəri ora linkdir.
- **Yönləndirmə**: söndürülmüş sinfin `card_settings.merged_into` (sinif, məhsullar da köçür)
  və ya `redirect_group` (qrup, yalnız link). Admində sinif söndürüləndə «Yönləndirmə hədəfi».
- **Qiymət sorğusu**: `quote_when: {all: []}` — şərt həmişə doğrudur (553, 556, 591–593).
  `digital: true` (594) — məhsul səhifəsində «Rəqəmsal məhsul» qeydi.
- Satıcı formasında «Sinfi axtar»: sinfin adları, yolu, `search_synonyms` və material
  sözləri (`BusinessProductController::formCatalog`); passiv bölmə/qrupun sinifləri gizlidir.