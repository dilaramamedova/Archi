<?php

namespace App\Http\Controllers;

use App\Enums\AttributeFieldType;
use App\Enums\UserStatus;
use App\Models\Product;
use App\Models\SpecialistProfile;
use App\Models\Wishlist;
use App\Services\Laminate\LaminateCatalog;
use App\Services\Laminate\LaminatePresenter;
use App\Services\ProductCard\CardPresenter;
use App\Services\ProductCard\CardUnits;
use App\Services\Complements;
use App\Support\ProductViewCounter;
use Illuminate\Support\Collection;

class ProductController extends Controller
{
    public function show(string $slug)
    {
        $product = Product::where('slug', $slug)
            ->visible()
            ->approved()
            ->with(['images', 'category', 'user.sellerProfile', 'badges', 'subCategory', 'attributeValues.attribute', 'attributeValues.option'])
            ->firstOrFail();

        // Only the reviews the page actually renders. This used to load EVERY
        // approved review into memory to show five of them and to count the
        // stars — fine for a product with four reviews, a few thousand rows per
        // request for a popular one. The star breakdown is now a GROUP BY, and
        // the total comes from the denormalized reviews_count column.
        $product->load(['reviews' => fn ($q) => $q->where('status', 'approved')->with('user')->latest()->limit(5)]);

        $ratingCounts = $product->reviews()
            ->where('status', 'approved')
            ->groupBy('rating')
            ->selectRaw('rating, count(*) as total')
            ->pluck('total', 'rating');

        // Structured classifier specs (EAV attribute values), rendered above the
        // legacy flat specifications rows on the specs tab.
        $attributeSpecs = $this->buildAttributeSpecs($product);

        // Laminate renders its typed card (TZ «Ламинат» §9) instead.
        $laminateCard = null;
        if (LaminateCatalog::isLaminateClass($product->sub_category_id)) {
            $product->loadMissing(['brand', 'laminateSpec']);
            $laminateCard = (new LaminatePresenter)->present($product);
        }

        // Category card (docs/product-cards.md): its own rows, prices and stock.
        $card = $laminateCard ? null : CardPresenter::present($product);

        ProductViewCounter::record($product->id);

        // The two heart buttons used to render data-liked="false" unconditionally,
        // so a product the visitor had already favourited came back looking
        // un-favourited and the next click silently REMOVED it (the API is a
        // toggle) while the icon turned on.
        $isWished = auth()->check() && Wishlist::where('user_id', auth()->id())
            ->where('product_id', $product->id)
            ->exists();

        // «Unutma, bunu da al» (TZ Tamamlayıcı məhsullar 04.12.2026 §2): the accessories an admin
        // picked on the product first, then one product per complement class of its class.
        $complements = Complements::forProduct($product);

        $related = Product::visible()->approved()
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->with(['images', 'category'])
            ->take(4)
            ->get();

        // «Ən çox tələb olunan ustalar» only of the trade that installs this class (TZ §3):
        // laminate → «Laminat/parket ustası». No trade on the class (a sofa, a vase) — no
        // block. A furniture class made to order points at the furniture companies (§4).
        $specialty = $product->subCategory?->specialistSpecialty;
        $specialists = $specialty && $specialty->is_active
            ? SpecialistProfile::query()
                ->where('specialist_specialty_id', $specialty->id)
                ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active))
                ->listable()
                ->with(['user', 'specialty'])
                // The card prints a project count; without this the block cost one
                // COUNT per specialist on every product page render.
                ->withCount(['approvedPortfolioItems as portfolio_count'])
                ->orderByDesc('is_featured')
                ->orderByDesc('rating_avg')
                ->orderBy('id')
                ->take(4)
                ->get()
            : collect();
        $specialistsKind = $specialty?->category;
        return view('pages.product', compact('product', 'related', 'specialists', 'specialistsKind', 'specialty', 'complements', 'attributeSpecs', 'ratingCounts', 'isWished', 'laminateCard', 'card'));
    }

    /**
     * Rows for the specs tab from the product's structured attribute values:
     * one row per attribute — multiselect options joined, option values and
     * booleans translated, units and ordering taken from the product class's
     * attribute pivot, tooltip carried along for the professional attributes.
     *
     * @return Collection<int, array{name: string, value: string, tooltip: string}>
     */
    private function buildAttributeSpecs(Product $product): Collection
    {
        if ($product->attributeValues->isEmpty()) {
            return collect();
        }

        // Per-class attribute settings (unit + display order) live on the pivot.
        $classAttributes = $product->subCategory
            ? $product->subCategory->attributes()->get()->keyBy('id')
            : collect();

        return $product->attributeValues
            ->filter(fn ($row) => $row->attribute !== null)
            ->groupBy('attribute_id')
            ->map(function ($rows) use ($classAttributes) {
                $attribute = $rows->first()->attribute;
                $pivot = $classAttributes->get($attribute->id)?->pivot;

                $value = match (true) {
                    $attribute->field_type->hasOptions() => $rows->map(fn ($r) => $r->option?->value)->filter()->implode(', '),
                    $attribute->field_type === AttributeFieldType::Boolean => $rows->first()->value_bool !== null
                        ? t('catalog-classifier.specs.'.($rows->first()->value_bool ? 'yes' : 'no'))
                        : '',
                    $attribute->field_type === AttributeFieldType::Range => $this->formatSpecRange($rows->first()),
                    in_array($attribute->field_type, [AttributeFieldType::Numeric, AttributeFieldType::Decimal], true) => $this->trimNumber($rows->first()->value_numeric),
                    default => (string) $rows->first()->value_text,
                };

                if (trim($value) === '') {
                    return null;
                }

                if ($pivot?->unit) {
                    $value .= ' '.CardUnits::label($pivot->unit);
                }

                return [
                    'name' => $attribute->name,
                    'value' => $value,
                    'tooltip' => (string) $attribute->tooltip,
                    'sort' => $pivot->sort_order ?? PHP_INT_MAX,
                ];
            })
            ->filter()
            ->sortBy('sort')
            ->values();
    }

    private function formatSpecRange($row): string
    {
        $min = $this->trimNumber($row->value_min);
        $max = $this->trimNumber($row->value_max);

        if ($min === '' && $max === '') {
            return $this->trimNumber($row->value_numeric);
        }

        if ($min !== '' && $max !== '') {
            return $min.' – '.$max;
        }

        return $min !== '' ? $min : $max;
    }

    /**
     * decimal:3 casts render "8.000" — cut the meaningless zeros for display.
     */
    private function trimNumber($value): string
    {
        if ($value === null) {
            return '';
        }

        $s = (string) $value;

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }
}
