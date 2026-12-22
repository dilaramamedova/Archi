<?php

declare(strict_types=1);

namespace App\Services\ProductCard;

use App\Models\Product;
use App\Support\IsoCountries;
use App\Support\MaterialCatalog;

/**
 * What the buyer sees of a card product (TZ «Alıcı kartında»): brand, country, the
 * card's parameters in card order, and the price / stock of what is actually sold —
 * the pack price and the m² behind the stock are computed from what the seller
 * entered, never stored twice.
 */
final class CardPresenter
{
    /**
     * @return array{rows: list<array{name: string, value: string}>, sale: array<string, mixed>}|null
     */
    public static function present(Product $product): ?array
    {
        $schema = CardSchema::for($product->sub_category_id);

        if (! $schema) {
            return null;
        }

        $product->loadMissing(['brand', 'attributeValues']);
        $values = $product->attributeValues->groupBy('attribute_id');

        $rows = [];

        $brand = $product->brand?->name ?? ($product->is_unbranded ? CardText::get('unbranded', 'Brendsiz') : null);
        if ($brand) {
            $rows[] = ['name' => CardText::get('page.brand', 'Brend'), 'value' => (string) $brand];
        }
        if ($product->origin_country) {
            $rows[] = ['name' => CardText::get('country', 'İstehsal ölkəsi'), 'value' => IsoCountries::name($product->origin_country)];
        }
        if ($product->collection) {
            $rows[] = ['name' => CardText::get('collection', 'Kolleksiya'), 'value' => $product->collection];
        }
        if ($product->sku) {
            $rows[] = ['name' => CardText::get('page.sku', 'Artikul'), 'value' => $product->sku];
        }

        // A min field tied to its max (rules lte / lt) shows as one range row when both
        // are filled: «Nominal gərginlik — 220–240 V»; equal values show once.
        $bySlug = collect($schema['fields'])->keyBy('slug');
        $merged = [];

        // `rules.unit_from`: a dropdown answer is the unit of a number («Yaş vahidi = İl»
        // → «Yaş: 3–6 il»), so it shows next to the number, not as a row of its own.
        $fields = [];
        foreach ($schema['fields'] as $field) {
            $from = $field['rules']['unit_from'] ?? null;
            $source = is_string($from) ? $bySlug->get($from) : null;
            if ($source) {
                $merged[$source['slug']] = true;
                $picked = collect($source['options'])->firstWhere('id', $values->get($source['id'])?->first()?->attribute_option_id);
                $field['unit'] = $picked ? (CardUnits::knows($picked['slug']) ? CardUnits::label($picked['slug']) : mb_strtolower($picked['value'])) : $field['unit'];
            }
            $fields[] = $field;
        }
        $bySlug = collect($fields)->keyBy('slug');

        foreach ($fields as $field) {
            if (isset($merged[$field['slug']])) {
                continue;
            }

            $maxSlug = $field['rules']['lte'] ?? $field['rules']['lt'] ?? null;
            $max = is_string($maxSlug) ? $bySlug->get($maxSlug) : null;
            // Only a pair whose upper field is named «…, maksimum»: a pump's duty point is
            // checked against its «Maksimum sərf» (lte) but is no range (TZ Landşaft §3).
            // «Üst qatın qalınlığı ≤ Ümumi qalınlıq» is a check, not a range either.
            $isRange = $max && (self::rangeName($field['name']) !== $field['name']
                || preg_match('/[,(:—–]\s*(maks\.?|maksimum|макс\.?|максимум|max\.?|maximum)\)?(\s*\([^()]*\))?\s*$/iu', (string) $max['name']));
            if ($max && $isRange && in_array($field['type'], ['decimal', 'numeric'], true) && in_array($max['type'], ['decimal', 'numeric'], true)) {
                $low = $values->get($field['id'])?->first()?->value_numeric;
                $high = $values->get($max['id'])?->first()?->value_numeric;
                if ($low !== null && $high !== null) {
                    $num = fn ($v) => str_replace('.', ',', (string) CardProduct::trim($v));
                    $unit = ($field['unit'] ?: $max['unit']) ? ' '.($field['unit'] ?: $max['unit']) : '';
                    $rows[] = [
                        'name' => self::rangeName($field['name']),
                        'value' => ((float) $low === (float) $high ? $num($low) : $num($low).'–'.$num($high)).$unit,
                    ];
                    $merged[$max['slug']] = true;

                    continue;
                }
            }

            // A document is a link: an uploaded file on the public disk or the URL.
            if ($field['type'] === 'document') {
                $doc = (string) ($values->get($field['id'])?->first()?->value_text ?? '');
                if ($doc !== '') {
                    $rows[] = [
                        'name' => $field['name'],
                        'value' => CardText::get('page.document', 'Sənədə bax'),
                        'url' => str_starts_with($doc, 'https://') ? $doc : storage_url($doc),
                    ];
                }

                continue;
            }

            $value = self::value($field, $values->get($field['id']));
            if ($value !== null) {
                $row = ['name' => $field['name'], 'value' => $value];
                // A dictionary material links to every product in it (TZ «Kataloq — yekun» §8).
                if (in_array($field['slug'], MaterialCatalog::attributeSlugs(), true)) {
                    $picked = collect($field['options'] ?? [])->firstWhere('id', $values->get($field['id'])?->first()?->attribute_option_id);
                    if ($picked && $picked['slug'] !== 'diger' && MaterialCatalog::name($picked['slug']) !== null) {
                        $row['material'] = route('catalog', ['material' => $picked['slug']]);
                    }
                }
                $rows[] = $row;
            }
        }

        return ['rows' => $rows, 'sale' => self::sale($product)];
    }

    /**
     * What the product page's delivery / return blocks may promise (TZ Mebel 02.12.2026
     * §7): the card's own «Çatdırılma» answer wins over the product's free_delivery flag,
     * and a made-to-size / made-to-order item has no 14-day return.
     *
     * @return array{delivery: ?string, free_delivery: bool, returns: bool}
     */
    public static function assurance(Product $product): array
    {
        $product->loadMissing(['attributeValues.attribute', 'attributeValues.option']);

        $answer = fn (string $pattern) => $product->attributeValues
            ->first(fn ($v) => $v->attribute && preg_match($pattern, (string) $v->attribute->slug) && $v->option)
            ?->option->slug;

        $delivery = $answer('/^kart-[a-z0-9-]*catdirilma$/');
        $custom = $answer('/^kart-mb-istehsal-varianti$/') === 'ferdi' || $answer('/^kart-mf-hazirlanma$/') === 'sifaris';

        return [
            // daxildir | ayrica | teklif-edilmir | tetbiq-edilmir | null (no such answer)
            'delivery' => $delivery,
            'free_delivery' => $delivery === null && (bool) $product->free_delivery,
            'returns' => (bool) $product->return_14_days && ! $custom,
        ];
    }

    /** «Asqı hündürlüyü, min» → «Asqı hündürlüyü»: the range row is named by the measure. */
    private static function rangeName(string $name): string
    {
        return trim((string) preg_replace('/(?:[,(:—–]\s*|\s+)(min\.?|minimum|мин\.?|минимум|from|от)\)?\s*$/iu', '', $name)) ?: $name;
    }

    private static function value(array $field, $rows): ?string
    {
        if (! $rows || $rows->isEmpty()) {
            return null;
        }

        $unit = $field['unit'] ? ' '.$field['unit'] : '';
        $num = fn ($v) => str_replace('.', ',', (string) CardProduct::trim($v));

        if (in_array($field['type'], ['dropdown', 'multiselect'], true)) {
            $options = collect($field['options'])->keyBy('id');

            $parts = $rows->map(function ($row) use ($options) {
                $option = $options->get($row->attribute_option_id);
                // A service the seller does not offer is no feature (TZ Tekstil 02.12.2026 §1).
                if (! $option || $option['slug'] === 'teklif-edilmir') {
                    return null;
                }
                // «Digər» shows what the seller wrote; «Bəli» with a source shows both.
                if ($row->value_text) {
                    return str_starts_with($option['slug'], 'diger') ? $row->value_text : $option['value'].' ('.$row->value_text.')';
                }

                return $option['value'];
            })->filter();

            return $parts->isEmpty() ? null : $parts->implode(', ');
        }

        $row = $rows->first();

        return match ($field['type']) {
            'size' => $row->value_max !== null
                ? $num($row->value_min).'–'.$num($row->value_max).' × '.$num($row->value_numeric).$unit
                : $num($row->value_min).' × '.$num($row->value_numeric).$unit,
            'decimal', 'numeric' => $num($row->value_numeric).$unit,
            default => $row->value_text ?: null,
        };
    }

    /**
     * @return array{quote: bool, price_unit: string, sold_unit: ?string, sold_price: ?float, sold_old_price: ?float, sold_area: ?float, stock_area: ?float, availability: string, lead_time_days: ?int}
     */
    public static function sale(Product $product): array
    {
        $factor = $product->sale_factor !== null ? (float) $product->sale_factor : null;
        $soldUnit = $product->sale_unit;
        // Sold by the m² itself (or the running metre): no «≈ m²» beside the stock.
        $area = $product->unit === 'm2' && $soldUnit && ! in_array($soldUnit, ['lm', 'm2'], true) ? $factor : null;

        return [
            'quote' => (bool) $product->quote_only,
            'price_unit' => (string) $product->unit,
            'sold_unit' => $soldUnit,
            // Only when one sold unit differs from the priced one.
            'sold_price' => $factor !== null && abs($factor - 1.0) > 0.000001 ? $product->salePrice() : null,
            'sold_old_price' => $factor !== null && $product->old_price && (float) $product->old_price > (float) $product->price
                ? $product->salePrice((float) $product->old_price) : null,
            'sold_area' => $area,
            'stock_area' => $area !== null && (int) $product->stock > 0 ? round($area * (int) $product->stock, 2) : null,
            // Sold by the piece / pack with a known coverage: the m² figure beside it.
            'per_m2' => $product->unit !== 'm2' && $product->sale_unit === $product->unit
                && (float) $product->package_size > 0 && (float) $product->price > 0
                ? round((float) $product->price / (float) $product->package_size, 2) : null,
            'coverage' => $product->unit !== 'm2' && (float) $product->package_size > 0 ? (float) $product->package_size : null,
            'availability' => (string) ($product->availability ?: Product::IN_STOCK),
            'lead_time_days' => $product->lead_time_days,
        ];
    }
}
