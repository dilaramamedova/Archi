<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProductResource;

use App\Models\Product;
use App\Services\ProductCard\CardProduct;
use App\Services\ProductCard\CardSchema;
use App\Support\IsoCountries;
use Filament\Forms;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * The category card (docs/product-cards.md) in the admin product form — the same
 * schema, rules and stored shape as the seller form (CardSchema / CardProduct).
 * Form state: `card.<attribute id>.{option|options|text|value|length|length_max|width}`,
 * plus the product-level fields origin_country, is_unbranded, collection,
 * availability, lead_time_days and the virtual price_basis.
 */
final class CardForm
{
    /** @var array<string, array|null> per request: Livewire re-renders call this per field */
    private static array $schemas = [];

    public static function schema(mixed $subCategoryId): ?array
    {
        $id = (int) $subCategoryId;

        if ($id <= 0) {
            return null;
        }

        $key = spl_object_id(request()).':'.$id;

        if (! array_key_exists($key, self::$schemas)) {
            // Keep the memo to the current request only.
            if (count(self::$schemas) > 50) {
                self::$schemas = [];
            }
            self::$schemas[$key] = CardSchema::for($id);
        }

        return self::$schemas[$key];
    }

    public static function flush(): void
    {
        self::$schemas = [];
    }

    public static function isCard(callable $get): bool
    {
        return self::schema($get('sub_category_id')) !== null;
    }

    /**
     * Is the card priced on request for the current answers (a custom size)? Then
     * CardProduct::check does not ask for a price — same condition, same answers.
     */
    public static function quoteOnly(callable $get): bool
    {
        $schema = self::schema($get('sub_category_id'));

        return $schema !== null
            && ! empty($schema['sale']['quote_when'])
            && CardSchema::holds($schema['sale']['quote_when'], self::answers($schema, $get));
    }

    /** The price basis of a board class — shown above the price. */
    public static function basisField(): Forms\Components\Select
    {
        $type = fn (callable $get): ?string => self::schema($get('sub_category_id'))['sale']['type'] ?? null;

        // Board: the basis of the price. Unit classes: the unit the product is sold,
        // priced and stocked in — only the ones the class allows.
        return Forms\Components\Select::make('price_basis')
            ->label(fn (callable $get): string => $type($get) === CardSchema::SALE_UNIT ? 'Satış vahidi' : 'Qiymət bazası')
            ->options(function (callable $get) use ($type): array {
                if ($type($get) !== CardSchema::SALE_UNIT) {
                    return ['piece' => 'AZN/ədəd', 'lm' => 'AZN/poqon metr', 'm2' => 'AZN/m²'];
                }

                return collect(self::schema($get('sub_category_id'))['sale']['units'])
                    ->mapWithKeys(fn ($u) => [$u => CardProduct::unitName($u)])
                    ->all();
            })
            ->required(fn (callable $get): bool => in_array($type($get), [CardSchema::SALE_BOARD, CardSchema::SALE_UNIT], true))
            ->helperText(fn (callable $get): string => $type($get) === CardSchema::SALE_UNIT
                ? 'Qiymət və stok bu vahidlə yazılır.'
                : 'Teras taxtası: qiymət bir bazada yazılır, satış bütöv taxta ilədir.')
            ->visible(fn (callable $get): bool => in_array($type($get), [CardSchema::SALE_BOARD, CardSchema::SALE_UNIT], true));
    }

    /** Brand-level fields for the «Əsas» tab. */
    public static function commonFields(): array
    {
        return [
            Forms\Components\Toggle::make('is_unbranded')
                ->label('Brendsiz')
                ->helperText('Kateqoriya kartı: brend seçilmədikdə «Brendsiz» qeyd edilir.')
                // Live: the «Brend» field above disables and loses its «*» with it on.
                ->live()
                ->afterStateUpdated(fn ($state, callable $set) => $state ? $set('brand_id', null) : null)
                ->visible(fn (callable $get): bool => self::isCard($get)),

            Forms\Components\Select::make('origin_country')
                ->label('İstehsal ölkəsi')
                ->options(fn (): array => IsoCountries::options('az'))
                ->searchable()
                ->required(fn (callable $get): bool => (self::schema($get('sub_category_id'))['country_required'] ?? false) === true)
                ->helperText('Məhsulun faktiki istehsal olunduğu ölkə; brendin qeydiyyat ölkəsi deyil.')
                ->visible(fn (callable $get): bool => self::isCard($get)),

            Forms\Components\TextInput::make('collection')
                ->label('Kolleksiya')
                ->maxLength(120)
                ->visible(fn (callable $get): bool => self::isCard($get)),
        ];
    }

    /** Availability and price basis for the «Qiymət» tab. */
    public static function pricingFields(): array
    {
        return [
            Forms\Components\Select::make('availability')
                ->label('Mövcudluq')
                ->options([Product::IN_STOCK => 'Stokda', Product::ON_ORDER => 'Sifarişlə', Product::UNAVAILABLE => 'Mövcud deyil'])
                ->default(Product::IN_STOCK)
                // CardProduct::check refuses a card without one.
                ->required(fn (callable $get): bool => self::isCard($get))
                ->live()
                ->visible(fn (callable $get): bool => self::isCard($get)),

            Forms\Components\TextInput::make('lead_time_days')
                ->label('Hazırlanma müddəti, gün')
                ->numeric()->minValue(1)->maxValue(365)
                ->visible(fn (callable $get): bool => self::isCard($get) && $get('availability') === Product::ON_ORDER),

            Forms\Components\Placeholder::make('card_sale_note')
                ->label('Satış vahidi')
                ->label('Qiymət necə yazılır')
                ->content(fn (callable $get): string => match (self::schema($get('sub_category_id'))['sale']['type'] ?? null) {
                    CardSchema::SALE_UNIT => 'Qiymət və stok yuxarıda seçilmiş satış vahidi ilədir (ədəd, paket, rulon, m² …). Fərdi ölçü «Qiymət sorğu ilə» olanda qiymət yazılmır.',
                    CardSchema::SALE_BOARD => 'Qiymət seçilmiş bazaya görədir (ədəd, poqon metr və ya m²); satış bütöv taxta ilədir. Stok — taxtaların sayıdır.',
                    default => 'Qiymət m²-ə görədir; paket və ya rulonun qiyməti kartdakı sahədən avtomatik hesablanır. Stok — satılan paket / rulonların sayıdır.',
                })
                ->visible(fn (callable $get): bool => self::isCard($get)),
        ];
    }

    /** The card's own parameters for the «Xüsusiyyətlər» tab. */
    public static function section(): Section
    {
        return Section::make('Kateqoriya kartı')
            ->description('Seçilmiş alt kateqoriyanın parametrləri (müştərinin Excel kartı). Satıcı formu ilə eyni qaydalar: * olanlar məcburidir.')
            ->schema(fn (callable $get): array => self::fields(self::schema($get('sub_category_id'))))
            ->columns(2)
            ->visible(fn (callable $get): bool => self::isCard($get));
    }

    /**
     * @param  array<string, mixed>|null  $schema
     * @return list<mixed>
     */
    private static function fields(?array $schema): array
    {
        if (! $schema) {
            return [];
        }

        $components = [];

        foreach ($schema['fields'] as $f) {
            $base = "card.{$f['id']}";
            $label = $f['name'].($f['unit'] ? ", {$f['unit']}" : '');
            $shown = fn (callable $get): bool => CardSchema::holds($f['visible_when'], self::answers($schema, $get));
            $required = fn (callable $get): bool => $f['required'] && $shown($get);

            switch ($f['type']) {
                case 'dropdown':
                    $components[] = Forms\Components\Select::make("{$base}.option")
                        ->label($label)
                        ->options(fn (callable $get): array => self::options($f, self::answers($schema, $get)))
                        ->live()
                        ->required($required)
                        ->helperText($f['hint'])
                        ->visible($shown);
                    $components[] = self::promptText($f, $base, $shown, "{$base}.option");
                    break;

                case 'multiselect':
                    $components[] = Forms\Components\CheckboxList::make("{$base}.options")
                        ->label($label)
                        ->options(fn (callable $get): array => self::options($f, self::answers($schema, $get)))
                        ->columns(4)
                        ->live()
                        ->required($required)
                        ->helperText($f['hint'])
                        ->visible($shown)
                        ->columnSpanFull();
                    $components[] = self::promptText($f, $base, $shown, "{$base}.options");
                    break;

                case 'size':
                    $mixed = fn (callable $get): bool => CardSchema::holds($f['rules']['mixed_when'] ?? ['attr' => '__never__'], self::answers($schema, $get));
                    $listed = $f['presets'] !== [];
                    // Open list: the listed pairs plus «Başqa ölçü», which types the size.
                    $open = $listed && ! empty($f['rules']['open']);
                    $other = fn (callable $get): bool => $open && $get("{$base}.pair") === CardSchema::OTHER_SIZE;
                    [$lengths, $widths] = CardSchema::sizeParts($f['presets']);
                    // The parts are named by the attribute: «Kəsik ölçüsü (en × hündürlük)»
                    // asks for en and hündürlük, not «uzunluq / en».
                    [$first, $second] = self::sizePartNames($f['name']);
                    $part = fn (string $path, string $partLabel, array $values) => $listed && ! $open
                        ? Forms\Components\Select::make($path)->label($partLabel)->options(self::choices($values))
                        : Forms\Components\TextInput::make($path)->label($partLabel)->inputMode('decimal');

                    // With a list: one «L × W» choice; a mixed-length format picks min,
                    // max and width from the listed values. Without: typed numbers.
                    if ($listed) {
                        $components[] = Forms\Components\Select::make("{$base}.pair")
                            ->label($label)
                            ->options(collect($f['presets'])->mapWithKeys(fn ($p) => [(string) $p => str_replace('×', ' × ', (string) $p)])
                                ->when($open, fn ($c) => $c->put(CardSchema::OTHER_SIZE, 'Başqa ölçü'))->all())
                            ->live()
                            ->required(fn (callable $get): bool => $required($get) && ! $mixed($get))
                            ->helperText($f['hint'])
                            ->visible(fn (callable $get): bool => $shown($get) && ! $mixed($get));
                    }

                    $components[] = Grid::make(3)
                        ->schema([
                            $part("{$base}.length", $f['name'].' — '.($listed && ! $open ? 'min. '.$first : $first).($f['unit'] ? ", {$f['unit']}" : ''), $lengths)
                                // Typed sizes keep the card's hint («Birinci rəqəm en …»);
                                // a listed one shows it on the select above.
                                ->helperText($listed ? null : $f['hint'])
                                ->required($required),
                            $part("{$base}.length_max", 'maks. '.$first, $lengths)
                                ->required(fn (callable $get): bool => $required($get) && $mixed($get))
                                ->visible($mixed),
                            $part("{$base}.width", $second, $widths)
                                ->required($required),
                        ])
                        ->visible(fn (callable $get): bool => $shown($get) && (! $listed || $mixed($get) || $other($get)))
                        ->columnSpanFull();
                    break;

                case 'decimal':
                case 'numeric':
                    // A list makes it a choice from the list, nothing typed.
                    $components[] = ($f['presets'] !== []
                        ? Forms\Components\Select::make("{$base}.value")->options(self::choices($f['presets']))
                        : Forms\Components\TextInput::make("{$base}.value")->inputMode('decimal'))
                        ->label($label)
                        ->required($required)
                        ->helperText($f['hint'])
                        ->visible($shown);
                    break;

                case 'document':
                    // A file on the public disk (product-docs/) or an https link —
                    // beforeSave() folds the two into the stored value.
                    $components[] = Grid::make(2)
                        ->schema([
                            // Either one satisfies the card (CardInput::document), so
                            // both are only marked — while the other is still empty —
                            // and CardProduct::check reports a missing one under the link.
                            Forms\Components\FileUpload::make("{$base}.file")
                                ->label($label.' — fayl')
                                ->disk('public')
                                ->directory('product-docs')
                                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                                ->maxSize(10240)
                                ->live()
                                ->markAsRequired(fn (callable $get): bool => $required($get) && blank($get("{$base}.url"))),
                            Forms\Components\TextInput::make("{$base}.url")
                                ->label('və ya link')
                                ->url()
                                ->live(onBlur: true)
                                ->markAsRequired(fn (callable $get): bool => $required($get) && blank($get("{$base}.file")))
                                ->helperText($f['required'] ? 'Fayl və ya link məcburidir.' : $f['hint']),
                        ])
                        ->visible($shown)
                        ->columnSpanFull();
                    break;

                case 'textarea':
                    $components[] = Forms\Components\Textarea::make("{$base}.value")
                        ->label($label)->rows(2)
                        ->required($required)
                        ->helperText($f['hint'])
                        ->visible($shown)
                        ->columnSpanFull();
                    break;

                default:
                    $components[] = Forms\Components\TextInput::make("{$base}.value")
                        ->label($label)->maxLength(255)
                        ->required($required)
                        ->helperText($f['hint'])
                        ->visible($shown);
            }
        }

        return $components;
    }

    /** The text an option asks for («Digər» → exact name, «Bəli» → source). */
    private static function promptText(array $f, string $base, \Closure $shown, string $path): Forms\Components\TextInput
    {
        $prompt = function (callable $get) use ($f, $path): ?string {
            $picked = array_map('intval', Arr::wrap($get($path)));
            $option = collect($f['options'])->first(fn ($o) => $o['text_prompt'] && in_array($o['id'], $picked, true));

            return $option['text_prompt'] ?? null;
        };

        return Forms\Components\TextInput::make("{$base}.text")
            ->label(fn (callable $get) => $f['name'].': '.mb_strtolower((string) $prompt($get)))
            ->maxLength(255)
            ->required(fn (callable $get): bool => $shown($get) && $prompt($get) !== null)
            ->visible(fn (callable $get): bool => $shown($get) && $prompt($get) !== null);
    }

    /** @return array<int, string> */
    private static function options(array $f, array $answers): array
    {
        return collect($f['options'])
            ->filter(fn ($o) => CardSchema::holds($o['visible_when'], $answers))
            ->mapWithKeys(fn ($o) => [$o['id'] => $o['value']])
            ->all();
    }

    /**
     * «Kəsik ölçüsü (en × hündürlük)» → ['en', 'hündürlük']; a name without the
     * «(a × b)» tail keeps the default length × width.
     *
     * @return array{0: string, 1: string}
     */
    public static function sizePartNames(string $name): array
    {
        return CardSchema::partNames($name) ?? ['uzunluq', 'en'];
    }

    /** @return array<string, list<string>> */
    private static function answers(array $schema, callable $get): array
    {
        $answers = [];

        foreach ($schema['fields'] as $f) {
            // A hidden field's leftover answer must not keep its own dependants open
            // («Sınaq montajı» hidden → «Qat və boşluq ölçüsü» hides too).
            if (! CardSchema::holds($f['visible_when'], $answers)) {
                continue;
            }
            if ($f['type'] === 'dropdown') {
                $ids = [(int) $get("card.{$f['id']}.option")];
            } elseif ($f['type'] === 'multiselect') {
                $ids = array_map('intval', Arr::wrap($get("card.{$f['id']}.options")));
            } else {
                continue;
            }

            $answers[$f['slug']] = collect($f['options'])->whereIn('id', $ids)->pluck('slug')->values()->all();
        }

        return $answers;
    }

    /**
     * Select options for listed numbers, keyed the way the stored value is filled
     * back ("8", "2.5" — CardProduct::trim()).
     *
     * @return array<string, string>
     */
    private static function choices(array $values): array
    {
        return collect($values)
            ->mapWithKeys(fn ($v) => [(string) CardProduct::trim(str_replace(',', '.', (string) $v)) => str_replace('.', ',', (string) CardProduct::trim(str_replace(',', '.', (string) $v)))])
            ->all();
    }

    // ── Persistence ────────────────────────────────────────────────────────────

    /**
     * An empty card for a freshly chosen class: every multiple choice starts as an
     * empty list (a CheckboxList bound to a missing path ticks every box at once).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function blankState(mixed $subCategoryId): array
    {
        return collect(self::schema($subCategoryId)['fields'] ?? [])
            ->mapWithKeys(fn (array $f) => [$f['id'] => $f['type'] === 'multiselect' ? ['options' => [], 'text' => null] : []])
            ->all();
    }

    /** Extra fill state for the edit page. */
    public static function fillState(Product $product): array
    {
        $schema = self::schema($product->sub_category_id);

        if (! $schema) {
            return [];
        }

        $card = CardProduct::formState($product, $schema);

        // Documents: the stored value back into the file / link pair.
        foreach ($schema['fields'] as $f) {
            // An open size list: a typed size outside the list shows as «Başqa ölçü».
            if ($f['type'] === 'size' && ! empty($f['rules']['open']) && isset($card[$f['id']]['pair'])
                && ! in_array($card[$f['id']]['pair'], array_map('strval', $f['presets']), true)) {
                $card[$f['id']]['pair'] = CardSchema::OTHER_SIZE;
            }
            if ($f['type'] === 'document' && isset($card[$f['id']]['value'])) {
                $doc = (string) $card[$f['id']]['value'];
                $card[$f['id']] = str_starts_with($doc, 'https://') ? ['url' => $doc] : ['file' => $doc];
            }
        }

        return [
            'card' => $card,
            'price_basis' => in_array($schema['sale']['type'], [CardSchema::SALE_BOARD, CardSchema::SALE_UNIT], true) ? $product->unit : null,
        ];
    }

    /**
     * Validate the card (strict — an admin save is a publish-level save) and fold
     * the computed product columns into the data. Returns [data, rows to store];
     * rows are null when the product's class has no card.
     *
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>|null}
     */
    public static function beforeSave(array $data): array
    {
        $card = Arr::pull($data, 'card') ?? [];

        // Documents: an uploaded file wins over a link; either becomes the value.
        foreach ((self::schema($data['sub_category_id'] ?? null)['fields'] ?? []) as $f) {
            if ($f['type'] !== 'document') {
                continue;
            }
            $file = $card[$f['id']]['file'] ?? null;
            $file = is_array($file) ? (array_values($file)[0] ?? null) : $file;
            $card[$f['id']] = ['value' => trim((string) ($file ?: ($card[$f['id']]['url'] ?? '')))];
        }
        $basis = Arr::pull($data, 'price_basis');
        $schema = self::schema($data['sub_category_id'] ?? null);

        if (! $schema) {
            return [$data, null];
        }

        $check = CardProduct::check($schema, $data + ['price_basis' => $basis], (array) $card, true);

        if ($check['errors'] !== []) {
            throw ValidationException::withMessages(collect($check['errors'])
                ->mapWithKeys(fn ($message, $key) => [self::statePath($schema, (string) $key) => $message])
                ->all());
        }

        $columns = $check['columns'];
        $data = array_merge($data, $columns);

        if ($columns['is_unbranded']) {
            $data['brand_id'] = null;
        }
        if ($columns['quote_only']) {
            $data['price'] = 0;
            $data['old_price'] = null;
        }
        if ($columns['availability'] !== Product::IN_STOCK) {
            $data['stock'] = 0;
        }

        return [$data, $check['rows']];
    }

    public static function afterSave(Product $product, ?array $rows): void
    {
        if ($rows !== null) {
            CardProduct::saveValues($product, $rows);
        }
    }

    /** Validator key → Filament state path, so the message lands under its field. */
    private static function statePath(array $schema, string $key): string
    {
        if (preg_match('/^card\.(\d+)(\.text)?$/', $key, $m)) {
            if (! empty($m[2])) {
                return "data.card.{$m[1]}.text";
            }

            $field = collect($schema['fields'])->firstWhere('id', (int) $m[1]) ?? ['type' => 'text', 'presets' => []];

            return 'data.card.'.$m[1].'.'.match ($field['type']) {
                'dropdown' => 'option',
                'multiselect' => 'options',
                'size' => $field['presets'] !== [] ? 'pair' : 'length',
                'document' => 'url',
                default => 'value',
            };
        }

        return 'data.'.$key;
    }
}
