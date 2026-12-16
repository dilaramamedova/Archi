<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use App\Models\SubCategory;
use App\Models\SubCategoryComplement;
use Illuminate\Support\Collection;

/**
 * «Unutma, bunu da al» (TZ Tamamlayıcı məhsullar 04.12.2026 §1–§2): what a buyer of a
 * product — or of a cart — also needs.
 *
 * - The accessories an admin picked on the product come first (they are the more specific
 *   rule), then one product per complement class of the product's class: «Mütləq» classes
 *   before «Tövsiyə», each in its sort order.
 * - Per class the product is the same brand as the one being bought, then one in stock,
 *   then the most sold. A class with no live product is left out.
 * - At most six cards.
 *
 * An item: ['product' => Product, 'class' => ?SubCategory, 'required' => bool].
 */
final class Complements
{
    public const LIMIT = 6;

    /** @return Collection<int, array{product: Product, class: ?SubCategory, required: bool}> */
    public static function forProduct(Product $product, int $limit = self::LIMIT): Collection
    {
        $items = collect();

        $accessories = $product->accessoryProducts()->visible()->approved()->with(['images', 'category', 'subCategory', 'user'])->get();
        if ($accessories->isEmpty() && ! empty($product->frequently_bought_together)) {
            $accessories = Product::query()->whereIn('id', $product->frequently_bought_together)
                ->visible()->approved()->with(['images', 'category', 'subCategory'])->get();
        }
        // Only what can be put in the cart (QA 16.12.2026): no quote-only, unavailable or
        // sold-out product next to an «add to cart» button.
        $accessories = $accessories->filter(fn (Product $p): bool => self::buyable($p))->values();
        foreach ($accessories as $accessory) {
            $items->push(['product' => $accessory, 'class' => $accessory->subCategory, 'required' => false]);
        }

        if ($product->sub_category_id) {
            $taken = $items->pluck('product.sub_category_id')->filter()->push($product->sub_category_id)->all();
            $rules = SubCategoryComplement::query()->where('sub_category_id', $product->sub_category_id)
                ->orderByRaw("kind = 'required' desc")->orderBy('sort_order')->orderBy('id')->get();
            $items = $items->concat(self::pick($rules, $taken, array_filter([$product->brand_id]), $limit - $items->count(), [$product->id]));
        }

        return $items->take($limit)->values();
    }

    /**
     * The same block for a cart: the complements of every class in it, minus the classes
     * already there.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, array{product: Product, class: ?SubCategory, required: bool}>
     */
    public static function forCart(Collection $products, int $limit = self::LIMIT): Collection
    {
        $classes = $products->pluck('sub_category_id')->filter()->unique()->values()->all();
        if ($classes === []) {
            return collect();
        }

        // One rule per complement class; «Mütləq» for any cart class wins.
        $rules = SubCategoryComplement::query()->whereIn('sub_category_id', $classes)
            ->orderByRaw("kind = 'required' desc")->orderBy('sort_order')->orderBy('id')->get()
            ->unique('complement_sub_category_id')->values();

        return self::pick($rules, $classes, $products->pluck('brand_id')->filter()->unique()->values()->all(), $limit, $products->pluck('id')->all());
    }

    /** In stock (or made to order) and orderable. */
    private static function buyable(Product $product): bool
    {
        return $product->isOrderable() && ((int) $product->stock > 0 || $product->availability === Product::ON_ORDER);
    }

    /**
     * @param  Collection<int, SubCategoryComplement>  $rules
     * @param  list<int>  $skipClasses
     * @param  list<int>  $brands
     * @param  list<int>  $skipProducts
     * @return Collection<int, array{product: Product, class: ?SubCategory, required: bool}>
     */
    private static function pick(Collection $rules, array $skipClasses, array $brands, int $limit, array $skipProducts): Collection
    {
        $items = collect();
        if ($limit <= 0) {
            return $items;
        }

        $classes = SubCategory::query()->whereIn('id', $rules->pluck('complement_sub_category_id'))->where('is_active', true)->get()->keyBy('id');

        foreach ($rules as $rule) {
            $class = $classes->get($rule->complement_sub_category_id);
            if (! $class || in_array($class->id, $skipClasses, true)) {
                continue;
            }

            $query = Product::query()->visible()->approved()
                ->where('sub_category_id', $class->id)
                ->where('quote_only', false)
                ->where(fn ($q) => $q->whereNull('availability')->orWhere('availability', '<>', Product::UNAVAILABLE))
                ->where(fn ($q) => $q->where('stock', '>', 0)->orWhere('availability', Product::ON_ORDER))
                ->whereNotIn('id', $skipProducts)
                ->with(['images', 'category', 'subCategory']);
            if ($brands !== []) {
                $query->orderByRaw('case when brand_id in ('.implode(',', array_fill(0, count($brands), '?')).') then 0 else 1 end', $brands);
            }
            $product = $query->orderByRaw('case when stock > 0 then 0 else 1 end')
                ->orderByDesc('sold_count')
                ->orderByDesc('id')
                ->first();

            if (! $product) {
                continue;
            }

            $skipClasses[] = $class->id;
            $items->push(['product' => $product, 'class' => $class, 'required' => $rule->isRequired()]);
            if ($items->count() >= $limit) {
                break;
            }
        }

        return $items;
    }
}
