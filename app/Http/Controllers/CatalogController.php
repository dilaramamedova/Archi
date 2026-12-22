<?php

namespace App\Http\Controllers;

use App\Enums\AttributeFieldType;
use App\Enums\UserStatus;
use App\Models\Attribute;
use App\Models\AttributeOption;
use App\Models\Brand;
use App\Models\CatalogSlugRedirect;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\SpecialistProfile;
use App\Models\SubCategory;
use App\Services\Laminate\LaminateCatalog;
use App\Services\Laminate\LaminateFilters;
use App\Services\SearchService;
use App\Support\CatalogNavigation;
use App\Support\MaterialCatalog;
use App\Support\VersionedCache;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    /**
     * The customer's five navigation clusters live in App\Support\CatalogNavigation
     * — the catalog rail, the header mega panel and the mobile drawer all read
     * that one definition.
     */
    public function index(Request $request)
    {
        // Every filter below — and the blade's `$sortOptions[request('sort')]`
        // lookup — expects a scalar. A hand-edited or crawled URL such as
        // `?sort[]=cheap`, `?q[]=x`, `?brand[]=x` or `?size[]=x` handed them an
        // array and returned a 500. Such a value cannot mean anything here, so
        // it is dropped and the page renders unfiltered.
        $this->dropArrayParams($request);

        // TZ «Kataloq — yekun» §8: one material across classes (/catalog?material=akril-das).
        if ($request->filled('material')) {
            return $this->materialPage((string) $request->query('material'));
        }

        $query = Product::visible()->approved()->with(['images', 'category']);

        // ── Classifier drill-down: ?class= > ?group= > ?section= ──────────
        $selectedSection = null; // root category (Bölmə)
        $selectedGroup = null;   // child category (group)
        $selectedClass = null;   // SubCategory (product class)

        // A class folded into another by a card import, or a group emptied by it:
        // the old link moves permanently to where its products now live.
        if ($moved = $this->mergedTarget($request)) {
            return redirect()->route('catalog', array_merge($request->except(['class', 'group', 'section', 'page']), $moved), 301);
        }

        if ($request->filled('class')) {
            $selectedClass = SubCategory::active()->where('slug', $request->input('class'))
                ->with('category.parent')->first();
            if ($selectedClass) {
                $selectedGroup = $selectedClass->category;
                $selectedSection = $selectedGroup?->parent;
                $query->where('sub_category_id', $selectedClass->id);
            }
        } elseif ($request->filled('group')) {
            $selectedGroup = Category::active()->whereNotNull('parent_id')
                ->where('slug', $request->input('group'))->with('parent')->first();
            if ($selectedGroup) {
                $selectedSection = $selectedGroup->parent;
                $classIds = SubCategory::where('category_id', $selectedGroup->id)->pluck('id');
                $groupId = $selectedGroup->id;
                $query->where(fn ($q) => $q->where('category_id', $groupId)->orWhereIn('sub_category_id', $classIds));
            }
        } elseif ($request->filled('section')) {
            $selectedSection = Category::active()->roots()->where('slug', $request->input('section'))->first();
            if ($selectedSection) {
                $groupIds = $selectedSection->children()->pluck('id');
                $classIds = SubCategory::whereIn('category_id', $groupIds)->pluck('id');
                $categoryIds = $groupIds->push($selectedSection->id);
                $query->where(fn ($q) => $q->whereIn('category_id', $categoryIds)->orWhereIn('sub_category_id', $classIds));
            }
        }

        // Legacy ?category= filter — kept for old links (footer, home, breadcrumbs).
        // Only ACTIVE categories may filter: the seven retired root categories
        // (kafel, dam-ortukleri, laminat, elektrik, santexnika, kerpic, sement)
        // were deactivated by the classifier import, and an old link to one of
        // them used to render a 200 page titled with the retired name and zero
        // products. An unknown slug has always fallen through to the unfiltered
        // catalog, so a retired slug now behaves identically instead of
        // dead-ending on a 404 — old bookmarks and external links still land on
        // a useful page.
        $selectedCategory = null;
        if (! $selectedSection && ! $selectedGroup && ! $selectedClass && $request->filled('category')) {
            $category = Category::active()->where('slug', $request->category)->first();
            if ($category) {
                $selectedCategory = $category;
                $childIds = $category->children()->pluck('id')->push($category->id);
                $query->whereIn('category_id', $childIds);
            }
        }

        // ── Dynamic attribute filters (class pages only) ───────────────────
        $filterGroups = ['top' => collect(), 'secondary' => collect(), 'advanced' => collect()];
        $activeAttrOptions = []; // attr slug => [option slugs] (or ['1'] for boolean)
        $activeAttrRanges = [];  // attr slug => ['min' => ?, 'max' => ?]

        if ($selectedClass) {
            $classAttributes = $selectedClass->attributes()->with('options')->get()
                ->filter(fn ($a) => $a->is_active && $a->pivot->is_filterable);

            foreach ($classAttributes as $attribute) {
                $priority = $attribute->pivot->filter_priority?->value ?? 'advanced';
                $filterGroups[$priority] ??= collect();
                $filterGroups[$priority]->push($attribute);
            }

            $this->applyAttributeFilters($query, $request, $classAttributes, $activeAttrOptions, $activeAttrRanges);
        } elseif ($selectedGroup || $selectedSection) {
            // Section / group page (TZ Elektrik 30.11.2026 §2): the filters come from
            // the card attributes the products in view actually carry, not the
            // tile-shop chips; values no product has are left out.
            $scopeAttributes = $this->scopeAttributes(clone $query);
            $filterGroups['top'] = $scopeAttributes;
            $this->applyAttributeFilters($query, $request, $scopeAttributes, $activeAttrOptions, $activeAttrRanges);
        }

        // Laminate has a typed card (TZ «Ламинат»), so its filters read that card
        // instead of the generic attribute values.
        $laminateFacets = null;
        $laminateActive = [];

        if ($selectedClass && LaminateCatalog::isLaminateClass($selectedClass->id)) {
            $laminateFilters = new LaminateFilters;
            $laminateActive = $laminateFilters->apply($query, $request);
            $laminateFacets = $laminateFilters->facets($selectedClass->id);
        }

        if ($request->filled('q')) {
            $query->search($request->q);

            // Relevance first, but never override an explicit user sort.
            if (! $request->filled('sort')) {
                SearchService::orderProductsByRelevance($query, (string) $request->q);
            }
        }

        // Sort — keys match the template sort menu data-sort values
        if ($request->filled('sort')) {
            match ($request->sort) {
                'cheap' => $query->orderBy('price'),
                'exp' => $query->orderByDesc('price'),
                'new' => $query->latest(),
                // Now a real rating: rating_avg is a denormalized column kept by
                // ReviewObserver, so "ən yüksək reytinq" no longer has to stand
                // in for itself with the view counter.
                'rating' => $query->orderByDesc('rating_avg')->orderByDesc('reviews_count'),
                'pop' => $query->popular(),
                // Legacy keys kept for backwards compat
                'price_asc' => $query->orderBy('price'),
                'price_desc' => $query->orderByDesc('price'),
                'newest' => $query->latest(),
                'popular' => $query->popular(),
                default => $query->latest(),
            };
        } else {
            // Default listing: products an admin positioned by drag & drop in the
            // panel come first, in that order; everything still at 0 keeps the old
            // popularity ordering, so the catalog only changes once someone drags.
            //
            // sort_rank is the stored generated column standing in for the old
            // `ORDER BY sort_order = 0` expression — identical ordering, but an
            // expression cannot live in an index and a column can, so the
            // default page no longer filesorts the entire table.
            $query->orderBy('sort_rank')->orderBy('sort_order')->popular();
        }

        // Compared as numbers, never as the raw string: `?min_price=abc` used to
        // reach MySQL as a string and only survived because the column
        // comparison silently casts it to 0.
        if (is_numeric($request->input('min_price'))) {
            $query->where('price', '>=', (float) $request->input('min_price'));
        }

        if (is_numeric($request->input('max_price'))) {
            $query->where('price', '<=', (float) $request->input('max_price'));
        }

        if ($request->boolean('free_delivery')) {
            $query->where('free_delivery', true);
        }

        if ($request->boolean('on_sale')) {
            $query->onSale();
        }

        // Home-page "Ətraflı bax" destinations: only SALE-status products…
        if ($request->boolean('sale')) {
            $query->sale();
        }

        // …or only featured ("seçilmiş") products.
        if ($request->boolean('featured')) {
            $query->featured();
        }

        // Brands with products in the current view (before the brand filter itself,
        // so ticking one keeps the others listed).
        $brandCounts = Product::query()->whereIn('id', (clone $query)->reorder()->select('products.id'))
            ->whereNotNull('brand_id')->groupBy('brand_id')->selectRaw('brand_id, COUNT(*) AS c')->pluck('c', 'brand_id');

        // Brand filter — accepts comma-separated brand slugs
        if ($request->filled('brand')) {
            $brandSlugs = array_filter(explode(',', $request->input('brand')));
            if (! empty($brandSlugs)) {
                $brandIds = Brand::whereIn('slug', $brandSlugs)->pluck('id');
                if ($brandIds->isNotEmpty()) {
                    $query->whereIn('brand_id', $brandIds);
                }
            }
        }

        // Size and surface — the two standalone chips shown on non-class pages.
        //
        // These used to run `specifications LIKE '%value%'` against the legacy
        // flat JSON column. A leading wildcard cannot use any index, so each
        // chip cost a full scan of the products table, and it matched nothing
        // anyway: real size/surface data lives in the classifier's attribute
        // values (attributes `olcu`, `seth`, …), not in that column. Both now
        // resolve through the same indexed EAV path the class filters use.
        $this->applyOptionSlugFilter($query, $request->input('size'));
        $this->applyOptionSlugFilter($query, $request->input('surface'));

        // In-stock only filter
        if ($request->boolean('in_stock')) {
            $query->inStock();
        }

        $products = $query->paginate(24)->withQueryString();

        // ── Left rail: 5 clusters -> 12 sections -> groups -> classes ─────
        $sections = CatalogNavigation::sections();

        [$sectionCounts, $groupCounts, $classCounts] = CatalogNavigation::productCounts($sections);

        $clusters = CatalogNavigation::clusters($sections);

        // Classes are listed only for the group the visitor drilled into.
        $groupClasses = $selectedGroup
            ? SubCategory::active()->ordered()->where('category_id', $selectedGroup->id)->get()
            : collect();

        // TZ «Kataloq — yekun» §6.1: a section page lists its groups, a group page its
        // classes, as tiles above the products — even with no products yet, so a new
        // section («Alətlər və avadanlıq») shows its structure instead of looking broken.
        $tiles = match (true) {
            (bool) $selectedClass => collect(),
            (bool) $selectedGroup => $groupClasses->map(fn (SubCategory $c) => [
                'href' => route('catalog', ['class' => $c->slug]),
                'name' => $c->name,
                'count' => (int) ($classCounts[$c->id] ?? 0),
            ]),
            (bool) $selectedSection => ($sections->firstWhere('id', $selectedSection->id)?->children ?? collect())
                ->map(fn (Category $g) => [
                    'href' => route('catalog', ['group' => $g->slug]),
                    'name' => $g->name,
                    'count' => (int) ($groupCounts[$g->id] ?? 0),
                ]),
            default => collect(),
        };

        // The four blocks below are identical for every visitor and every filter
        // combination, but used to be recomputed on each request — two full
        // aggregate scans for the price slider and a COUNT per brand chip. They
        // are read-only summaries, so a short TTL is the right trade: a newly
        // approved product joins the brand counts within minutes.
        [$priceRange, $featuredSpecialists, $latestReviews, $filterBrands] = VersionedCache::remember(
            VersionedCache::CATALOG,
            'sidebar:'.app()->getLocale(),
            VersionedCache::TTL_AGGREGATE,
            fn () => [
                $this->priceRange(),

                // Featured specialists (same query as product page)
                SpecialistProfile::where('is_featured', true)
                    ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active))
                    ->with(['user', 'specialty'])
                    // The card prints a project count; without this the block
                    // cost one COUNT per specialist on every catalog render.
                    ->withCount(['approvedPortfolioItems as portfolio_count'])
                    ->take(4)
                    ->get(),

                // Latest approved reviews (across all products)
                Review::where('status', 'approved')
                    ->with('user')
                    ->latest()
                    ->take(5)
                    ->get(),

                Brand::active()->showInFilters()->ordered()
                    ->withCount(['products' => fn ($q) => $q->visible()->approved()])
                    ->get(),
            ],
        );

        // Only brands that have products here (a ticked one stays so it can be
        // unticked); the count is the one for this view, not the whole site.
        $activeBrandSlugs = array_filter(explode(',', (string) $request->input('brand', '')));
        $filterBrands = $filterBrands
            ->filter(fn (Brand $b) => $brandCounts->has($b->id) || in_array($b->slug, $activeBrandSlugs, true))
            ->map(fn (Brand $b) => tap(clone $b, fn (Brand $c) => $c->products_count = (int) ($brandCounts[$b->id] ?? 0)))
            ->values();

        return view('pages.catalog', compact(
            'products',
            'selectedCategory',
            'selectedSection',
            'selectedGroup',
            'selectedClass',
            'clusters',
            'groupClasses',
            'tiles',
            'sectionCounts',
            'groupCounts',
            'classCounts',
            'filterGroups',
            'activeAttrOptions',
            'activeAttrRanges',
            'priceRange',
            'featuredSpecialists',
            'latestReviews',
            'filterBrands',
            'laminateFacets',
            'laminateActive',
        ));
    }

    /**
     * The filters of a section or group page: the attributes that are filterable on
     * a product's own class and that the products in view have answered, most used
     * first (at most 8); each carries only the options some product has.
     *
     * @return Collection<int, Attribute>
     */
    private function scopeAttributes($query): Collection
    {
        $ids = (clone $query)->reorder()->select('products.id');

        $used = DB::table('product_attribute_values as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('attribute_sub_category as pa', fn ($j) => $j
                ->on('pa.attribute_id', '=', 'v.attribute_id')
                ->on('pa.sub_category_id', '=', 'p.sub_category_id'))
            ->whereIn('v.product_id', $ids)
            ->where('pa.is_filterable', true)
            ->groupBy('v.attribute_id')
            ->selectRaw('v.attribute_id, COUNT(DISTINCT v.product_id) AS c, MAX(pa.unit) AS unit, COUNT(DISTINCT pa.unit) AS units')
            ->orderByDesc('c')
            ->limit(8)
            ->get()
            ->keyBy('attribute_id');

        if ($used->isEmpty()) {
            return collect();
        }

        $optionIds = DB::table('product_attribute_values')
            ->whereIn('product_id', $ids)
            ->whereIn('attribute_id', $used->keys())
            ->whereNotNull('attribute_option_id')
            ->distinct()
            ->pluck('attribute_option_id')
            ->flip();

        $attributes = Attribute::query()->whereIn('id', $used->keys())->where('is_active', true)->with('options')->get()
            ->sortByDesc(fn (Attribute $a) => $used[$a->id]->c)
            ->map(function (Attribute $a) use ($used, $optionIds) {
                if ($a->field_type->hasOptions()) {
                    $a->setRelation('options', $a->options->filter(fn ($o) => $optionIds->has($o->id))->values());
                }
                $a->setRelation('pivot', new Pivot(['unit' => $used[$a->id]->unit]));

                return $a;
            })
            ->filter(fn (Attribute $a) => ! $a->field_type->hasOptions() || $a->options->isNotEmpty())
            // One number range over classes that store it in different units (W on one, kW
            // on another) filters nonsense — «max 30 W» found a 20 kW boiler (QA 16.12.2026).
            ->reject(fn (Attribute $a) => ! $a->field_type->hasOptions() && (int) $used[$a->id]->units > 1)
            ->values();

        // Two classes' own «Tip» (or «Montaj») are different attributes with one name
        // (TZ Mebel 02.12.2026): each block says whose it is — «Tip — Yemək masaları».
        $twins = $attributes->groupBy(fn (Attribute $a) => mb_strtolower((string) $a->name))->filter(fn ($g) => $g->count() > 1)->collapse();
        if ($twins->isNotEmpty()) {
            $classOf = DB::table('product_attribute_values as v')
                ->join('products as p', 'p.id', '=', 'v.product_id')
                ->whereIn('v.product_id', $ids)
                ->whereIn('v.attribute_id', $twins->pluck('id'))
                ->groupBy('v.attribute_id', 'p.sub_category_id')
                ->selectRaw('v.attribute_id, p.sub_category_id, COUNT(DISTINCT v.product_id) AS c')
                ->orderByDesc('c')
                ->get()
                ->unique('attribute_id')
                ->pluck('sub_category_id', 'attribute_id');
            $names = SubCategory::query()->whereIn('id', $classOf->values())->get()->keyBy('id');
            foreach ($twins as $a) {
                $class = $names->get($classOf->get($a->id));
                if ($class) {
                    $a->setAttribute('filter_label', $a->name.' — '.$class->name);
                }
            }
        }

        return $attributes;
    }

    /**
     * Where an old ?class= / ?group= link now points, after a card import folded the
     * class into another (`card_settings.merged_into`) or closed the group. A closed
     * class or group with no such target goes up to its nearest live parent (group,
     * then section) — it used to render the unfiltered catalog. Null when the link is
     * still live or unknown.
     *
     * @return array{class?: string, group?: string, section?: string}|null
     */
    private function mergedTarget(Request $request): ?array
    {
        $slug = $request->query('class');
        if (is_string($slug) && $slug !== '') {
            // A renamed slug (catalog_slug_redirects) moves to the current one.
            if (SubCategory::query()->where('slug', $slug)->doesntExist()
                && ($current = CatalogSlugRedirect::current(CatalogSlugRedirect::CLASS_, $slug))) {
                return ['class' => $current];
            }
            $class = SubCategory::query()->where('slug', $slug)->where('is_active', false)->with('category.parent')->first();
            if (! $class) {
                return null;
            }
            // The admin's target (TZ «Kataloq — yekun» §5): a class or a group.
            $target = $class->redirectTarget();
            if ($target && $target['type'] === 'class' && SubCategory::active()->where('slug', $target['slug'])->exists()) {
                return ['class' => $target['slug']];
            }
            if ($target && $target['type'] === 'group' && Category::active()->whereNotNull('parent_id')->where('slug', $target['slug'])->exists()) {
                return ['group' => $target['slug']];
            }

            return $this->liveParent($class->category);
        }

        $slug = $request->query('group');
        if (is_string($slug) && $slug !== '') {
            if (Category::query()->where('slug', $slug)->doesntExist()
                && ($current = CatalogSlugRedirect::current(CatalogSlugRedirect::GROUP, $slug))) {
                return ['group' => $current];
            }
            $group = Category::query()->where('slug', $slug)->whereNotNull('parent_id')->where('is_active', false)->with('parent')->first();
            if (! $group) {
                return null;
            }
            // The group its folded classes went to.
            $into = SubCategory::query()->where('category_id', $group->id)->where('is_active', false)->get()
                ->map(fn (SubCategory $c) => $c->card_settings['merged_into'] ?? null)->filter()->first();
            $target = $into ? SubCategory::active()->where('slug', $into)->with('category')->first()?->category : null;
            if ($target && $target->is_active) {
                return ['group' => $target->slug];
            }

            return $this->liveParent($group->parent);
        }

        return null;
    }

    /**
     * The nearest active level from a group upwards: the group itself, else its section.
     *
     * @return array{group?: string, section?: string}|null
     */
    private function liveParent(?Category $category): ?array
    {
        if ($category?->is_active) {
            return $category->parent_id ? ['group' => $category->slug] : ['section' => $category->slug];
        }
        $section = $category?->parent;

        return $section?->is_active && ! $section->parent_id ? ['section' => $section->slug] : null;
    }

    /**
     * Every product in one dictionary material, grouped by class: an acrylic-stone
     * worktop, basin and window sill on one page. Each block links to the class page
     * filtered by that class's own material attribute.
     */
    private function materialPage(string $slug)
    {
        $name = MaterialCatalog::name($slug);
        abort_if($name === null, 404);

        $options = AttributeOption::query()->where('slug', $slug)
            ->whereHas('attribute', fn ($q) => $q->whereIn('slug', MaterialCatalog::attributeSlugs()))
            ->with('attribute:id,slug')->get();

        $products = $options->isEmpty() ? collect() : Product::visible()->approved()
            ->whereHas('attributeValues', fn ($q) => $q->whereIn('attribute_option_id', $options->pluck('id')))
            ->with(['images', 'category', 'subCategory.category.parent', 'attributeValues' => fn ($q) => $q->whereIn('attribute_option_id', $options->pluck('id'))])
            ->latest('id')->limit(240)->get();

        $attributeOf = $options->mapWithKeys(fn (AttributeOption $o) => [$o->id => $o->attribute->slug]);
        $blocks = $products->groupBy('sub_category_id')
            ->map(function ($items) use ($slug, $attributeOf) {
                $class = $items->first()->subCategory;
                $attribute = $attributeOf[$items->first()->attributeValues->first()?->attribute_option_id] ?? null;

                return [
                    'class' => $class,
                    'href' => route('catalog', array_filter(['class' => $class?->slug, 'attr' => $attribute ? [$attribute => $slug] : null])),
                    'products' => $items->take(8),
                    'count' => $items->count(),
                ];
            })
            ->filter(fn (array $b) => $b['class']?->is_active)
            ->sortByDesc('count')->values();

        return view('pages.catalog-material', ['material' => $slug, 'materialName' => $name, 'blocks' => $blocks]);
    }

    /**
     * Strip array values from the query parameters that are read as scalars,
     * both here and in the catalog blade. `attr`, `attr_min` and `attr_max` are
     * excluded on purpose — those are arrays by contract.
     */
    private function dropArrayParams(Request $request): void
    {
        $scalarKeys = [
            'q', 'sort', 'page', 'category', 'section', 'group', 'class', 'material',
            'brand', 'size', 'surface', 'min_price', 'max_price',
            'in_stock', 'free_delivery', 'on_sale', 'sale', 'featured',
            ...LaminateFilters::PARAMS,
        ];

        // InputBag::get() itself throws on a non-scalar value, so the raw
        // arrays are what gets inspected here.
        $get = $request->query->all();
        $post = $request->request->all();

        foreach ($scalarKeys as $key) {
            if (is_array($get[$key] ?? null) || is_array($post[$key] ?? null)) {
                $request->query->remove($key);
                $request->request->remove($key);
            }
        }
    }

    /**
     * Slider bounds from the live catalog. Both aggregates are served by
     * p_live_price_index, and an empty catalogue falls back to a sane window so
     * the slider still renders.
     *
     * @return array{min: int, max: int}
     */
    private function priceRange(): array
    {
        $bounds = Product::visible()->approved()
            ->selectRaw('MIN(price) as min_price, MAX(price) as max_price')
            ->first();

        $max = (int) ($bounds->max_price ?? 0);

        return $max === 0
            ? ['min' => 0, 'max' => 100]
            : ['min' => (int) $bounds->min_price, 'max' => $max];
    }

    /**
     * Narrow the query to products carrying any of the given attribute-option
     * slugs (comma separated, as the filter chips submit them).
     *
     * Unknown slugs are ignored rather than forced to match nothing: these
     * chips are a fixed list in the template, so a value with no corresponding
     * option means the catalog has no such data yet — leaving the listing
     * unfiltered is more useful than guaranteeing an empty page.
     */
    private function applyOptionSlugFilter($query, ?string $value): void
    {
        $slugs = array_values(array_filter(explode(',', (string) $value)));

        if ($slugs === []) {
            return;
        }

        $optionIds = AttributeOption::whereIn('slug', $slugs)->pluck('id');

        if ($optionIds->isEmpty()) {
            return;
        }

        $query->whereHas('attributeValues', fn ($q) => $q->whereIn('attribute_option_id', $optionIds));
    }

    /**
     * Apply the class's filterable attributes from the request to the product
     * query. Contract: AND between attributes, OR within one attribute's
     * options (multiselect values are one row per option, so whereIn covers
     * both dropdown and multiselect). Numeric attributes filter value_numeric;
     * range attributes match when the stored min–max window overlaps the
     * requested one. Only attributes that belong to the selected class and are
     * marked filterable are honoured — anything else in the URL is ignored.
     *
     * URL contract:
     *   attr[<attr-slug>]=<option-slug>,<option-slug>   dropdown / multiselect
     *   attr[<attr-slug>]=1                             boolean
     *   attr_min[<attr-slug>]= / attr_max[<attr-slug>]= numeric / decimal / range
     */
    private function applyAttributeFilters(
        $query,
        Request $request,
        Collection $classAttributes,
        array &$activeAttrOptions,
        array &$activeAttrRanges,
    ): void {
        $attrParam = (array) $request->input('attr', []);
        $minParam = (array) $request->input('attr_min', []);
        $maxParam = (array) $request->input('attr_max', []);

        foreach ($classAttributes as $attribute) {
            $slug = $attribute->slug;

            if ($attribute->field_type->hasOptions()) {
                // attr[x][]=… (an array) used to 500 on the string cast (QA 16.12.2026).
                $raw = $attrParam[$slug] ?? '';
                $optionSlugs = is_string($raw) ? array_values(array_filter(explode(',', $raw))) : [];
                if ($optionSlugs === []) {
                    continue;
                }
                $optionIds = $attribute->options->whereIn('slug', $optionSlugs)->pluck('id');
                if ($optionIds->isEmpty()) {
                    continue;
                }
                $activeAttrOptions[$slug] = $optionSlugs;
                $query->whereHas('attributeValues', fn ($q) => $q
                    ->where('attribute_id', $attribute->id)
                    ->whereIn('attribute_option_id', $optionIds));

                continue;
            }

            if ($attribute->field_type === AttributeFieldType::Boolean) {
                if (($attrParam[$slug] ?? null) !== '1') {
                    continue;
                }
                $activeAttrOptions[$slug] = ['1'];
                $query->whereHas('attributeValues', fn ($q) => $q
                    ->where('attribute_id', $attribute->id)
                    ->where('value_bool', true));

                continue;
            }

            if (in_array($attribute->field_type, [AttributeFieldType::Numeric, AttributeFieldType::Decimal, AttributeFieldType::Range], true)) {
                $min = $minParam[$slug] ?? null;
                $max = $maxParam[$slug] ?? null;
                $min = is_numeric($min) ? (float) $min : null;
                $max = is_numeric($max) ? (float) $max : null;
                if ($min === null && $max === null) {
                    continue;
                }
                $activeAttrRanges[$slug] = ['min' => $min, 'max' => $max];
                $query->whereHas('attributeValues', function ($q) use ($attribute, $min, $max) {
                    $q->where('attribute_id', $attribute->id)->where(function ($v) use ($min, $max) {
                        $v->where(function ($n) use ($min, $max) {
                            $n->whereNotNull('value_numeric');
                            if ($min !== null) {
                                $n->where('value_numeric', '>=', $min);
                            }
                            if ($max !== null) {
                                $n->where('value_numeric', '<=', $max);
                            }
                        })->orWhere(function ($r) use ($min, $max) {
                            $r->whereNotNull('value_min');
                            if ($max !== null) {
                                $r->where('value_min', '<=', $max);
                            }
                            if ($min !== null) {
                                $r->where('value_max', '>=', $min);
                            }
                        });
                    });
                });
            }
        }
    }
}
