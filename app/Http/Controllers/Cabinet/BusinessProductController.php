<?php

namespace App\Http\Controllers\Cabinet;

use App\Enums\AttributeComplexity;
use App\Enums\AttributeFieldType;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\DictionaryRequest;
use App\Models\LaminateSpec;
use App\Models\LaminateSpecDocument;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductImage;
use App\Models\SubCategory;
use App\Models\User;
use App\Services\Laminate\LaminateCatalog;
use App\Services\Laminate\LaminateDocuments;
use App\Services\Laminate\LaminateFormSchema;
use App\Services\Laminate\LaminateRequestException;
use App\Services\Laminate\LaminateSpecService;
use App\Services\ProductCard\CardProduct;
use App\Services\ProductCard\CardSchema;
use App\Services\ProductCard\CardText;
use App\Services\SearchService;
use App\Support\IsoCountries;
use App\Support\ClassifierFields;
use App\Support\MaterialCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class BusinessProductController extends Controller
{
    public function __construct(
        private readonly LaminateSpecService $laminate,
        private readonly LaminateDocuments $laminateDocuments,
    ) {}

    /** Stock quantity at or below which a product counts as "running low". */
    public const LOW_STOCK_THRESHOLD = 10;

    /** Maximum number of products a single seller may own. Admins are exempt. */
    public const MAX_PRODUCTS_PER_SELLER = 5;

    /** Photos per product, kept and new together. */
    public const MAX_IMAGES = 5;

    /** products.price / old_price are decimal(10,2). */
    public const MAX_PRICE = '99999999.99';

    /**
     * Units a product may be sold in. Structural, so it lives here rather than
     * being read back out of the translations that render the dropdown — an
     * admin editing a label must not be able to widen what the API accepts.
     * Keep in step with the `business-product-edit.pricing.units` keys.
     */
    public const UNITS = ['kg', 'litre', 'lm', 'm2', 'pack', 'piece', 'roll', 'set', 'pallet', 'pair', 'sheet', 'm3', 'ton'];

    // ---------------------------------------------------------------- pages

    public function index(Request $request)
    {
        app()->setLocale(session('locale', config('app.locale')));

        // Eloquent builder (not the HasMany relation) so SearchService can decorate it.
        $query = Product::query()->where('user_id', $request->user()->id)->with(['images', 'category']);

        // `name` is a JSON column, so a plain LIKE would be case-sensitive.
        // Query params are read as scalars only: `?q[]=x` must not 500.
        if ($search = $this->queryString($request, 'q')) {
            $query = SearchService::buildSellerProductQuery($query, $search);
        }

        if ($category = (int) $this->queryString($request, 'category')) {
            $query->where('category_id', $category);
        }

        $query = match ($this->queryString($request, 'status')) {
            'published' => $query->where('is_approved', true)->where('is_visible', true),
            'pending' => $query->pendingReview()->where('is_visible', true),
            'rejected' => $query->rejected(),
            'draft' => $query->where('is_visible', false),
            default => $query,
        };

        $products = $query->latest()->paginate(15)->withQueryString();
        $categories = Category::roots()->active()->ordered()->get();

        $counts = [
            'all' => $request->user()->products()->count(),
            'published' => $request->user()->products()->where('is_approved', true)->where('is_visible', true)->count(),
            'pending' => $request->user()->products()->pendingReview()->where('is_visible', true)->count(),
            'rejected' => $request->user()->products()->rejected()->count(),
        ];

        $quota = $this->productQuota($request->user());

        return view('pages.business-profile-products', compact('products', 'categories', 'counts', 'quota'));
    }

    /**
     * The form's catalog (TZ «Kataloq — yekun» §9): only what is live on the site — a
     * group of a switched-off section and a class of a switched-off group are left
     * out — plus, per class, the text «Sinfi axtar» matches: its path, its search
     * synonyms and the materials of its material attribute («akril» → worktops, basins…).
     *
     * @return array{categories: Collection, groups: Collection, subCategories: Collection, classSearch: array<int, string>}
     */
    private function formCatalog(): array
    {
        $categories = Category::roots()->active()->ordered()->get();
        $groups = Category::active()->ordered()->whereIn('parent_id', $categories->pluck('id'))->get();
        $subCategories = SubCategory::active()->ordered()->whereIn('category_id', $groups->pluck('id'))->get();

        $synonyms = DB::table('search_synonyms')->whereIn('sub_category_id', $subCategories->pluck('id'))
            ->get(['sub_category_id', 'phrase'])->groupBy('sub_category_id');
        $materialPhrases = (require database_path('seeders/data/yekun_synonyms.php'))['materials'] ?? [];
        $materialsOf = [];
        foreach (MaterialCatalog::ATTRIBUTES as [$classSlug, $slugs]) {
            if ($classSlug !== null) {
                $materialsOf[$classSlug] = collect($slugs)->flatMap(fn (string $m) => [
                    ...array_map(fn ($l) => (string) $l, MaterialCatalog::dictionary()[$m] ?? []),
                    ...($materialPhrases[$m] ?? []),
                ])->all();
            }
        }

        $byId = $groups->keyBy('id');
        $sections = $categories->keyBy('id');
        $classSearch = [];
        foreach ($subCategories as $class) {
            $group = $byId[$class->category_id] ?? null;
            $classSearch[$class->id] = mb_strtolower(implode(' | ', array_filter([
                ...array_values($class->getTranslations('name')),
                $group?->name, $sections[$group?->parent_id]?->name ?? null,
                ...($synonyms[$class->id] ?? collect())->pluck('phrase')->all(),
                ...($materialsOf[$class->slug] ?? []),
            ])));
        }

        return compact('categories', 'groups', 'subCategories', 'classSearch');
    }

    public function create(Request $request)
    {
        app()->setLocale(session('locale', config('app.locale')));

        return view('pages.business-product-edit', [
            'product' => null,
            ...$this->formCatalog(),
            'brands' => Brand::orderBy('name->az')->get(),
            'quota' => $this->productQuota($request->user()),
            'countries' => IsoCountries::options(),
            'cardInitial' => null,
        ]);
    }

    public function edit(Request $request, Product $product)
    {
        $this->authorizeProduct($request, $product);
        app()->setLocale(session('locale', config('app.locale')));

        $product->load(['images', 'category.parent', 'attributeValues', 'applications']);

        return view('pages.business-product-edit', [
            'product' => $product,
            ...$this->formCatalog(),
            'brands' => Brand::orderBy('name->az')->get(),
            // Editing an existing product never consumes quota.
            'quota' => ['limit' => null, 'used' => 0, 'remaining' => null, 'reached' => false],
            // The laminate card in the payload's own shape, for the form to pre-fill.
            'laminateInitial' => LaminateCatalog::isLaminateClass($product->sub_category_id)
                ? $this->laminate->formValues($product->laminateSpec()->first(), $product)
                : null,
            'countries' => IsoCountries::options(),
            // Category card: stored answers in the form's own input shape.
            'cardInitial' => ($schema = CardSchema::for($product->sub_category_id))
                ? CardProduct::formState($product, $schema)
                : null,
        ]);
    }

    public function inventory(Request $request)
    {
        app()->setLocale(session('locale', config('app.locale')));

        $base = $request->user()->products();

        // Made-to-order and price-on-request products keep no stock count, so they are
        // never «running low» or «out of stock» (the table shows «Sifarişlə» for them).
        $stocked = fn ($q) => $q->where('quote_only', false)->where('availability', '!=', Product::ON_ORDER);

        $stats = [
            'total' => (clone $base)->count(),
            'low' => (clone $base)->where($stocked)->where('stock', '>', 0)->where('stock', '<=', self::LOW_STOCK_THRESHOLD)->count(),
            'out' => (clone $base)->where($stocked)->where('stock', '<=', 0)->count(),
        ];

        $query = Product::query()->where('user_id', $request->user()->id)->with(['images']);

        // `name` is a JSON column, so a plain LIKE would be case-sensitive.
        // Query params are read as scalars only: `?q[]=x` / `?filter[]=x` must not 500.
        $search = $this->queryString($request, 'q');
        if ($search !== '') {
            $query = SearchService::buildSellerProductQuery($query, $search);
        }

        $filter = $this->queryString($request, 'filter');
        $filter = in_array($filter, ['low', 'out', 'unpublished'], true) ? $filter : null;

        $query = match ($filter) {
            'low' => $query->where($stocked)->where('stock', '>', 0)->where('stock', '<=', self::LOW_STOCK_THRESHOLD),
            'out' => $query->where($stocked)->where('stock', '<=', 0),
            'unpublished' => $query->where(fn ($q) => $q->where('is_visible', false)->orWhere('is_approved', false)),
            default => $query,
        };

        $products = $query->orderBy('stock')->paginate(20)->withQueryString();

        return view('pages.business-inventory', compact('products', 'stats', 'filter', 'search'));
    }

    // ---------------------------------------------------------------- API

    /**
     * Class form definition for the dynamic "Məhsul xüsusiyyətləri" section:
     * the attributes a product class carries (with per-class pivot settings)
     * plus its suggested application areas. Cached client-side per class id.
     */
    public function subCategoryForm(SubCategory $subCategory): JsonResponse
    {
        app()->setLocale(session('locale', config('app.locale')));
        $locale = app()->getLocale();

        // A class with a category card (docs/product-cards.md) gets exactly that card,
        // whatever the retired classifier switch says.
        if ($card = CardSchema::for($subCategory->id)) {
            return response()->json([
                'id' => $subCategory->id,
                'name' => (string) $subCategory->name,
                'fields' => [],
                'applications' => [],
                'card' => $card,
            ]);
        }

        // Class-specific fields are switched off: every class gets the plain form.
        if (! ClassifierFields::enabled()) {
            return response()->json([
                'id' => $subCategory->id,
                'name' => (string) $subCategory->name,
                'fields' => [],
                'applications' => [],
            ]);
        }

        // Laminate has its own typed card (TZ «Ламинат»), not generic class fields.
        if (LaminateCatalog::isLaminateClass($subCategory->id)) {
            return response()->json([
                'id' => $subCategory->id,
                'name' => (string) $subCategory->name,
                'fields' => [],
                'applications' => [],
                'laminate' => (new LaminateFormSchema)->build(),
            ]);
        }

        $subCategory->load([
            'attributes' => fn ($q) => $q->where('attributes.is_active', true),
            'attributes.options',
            'applications' => fn ($q) => $q->where('applications.is_active', true),
        ]);

        return response()->json([
            'id' => $subCategory->id,
            'name' => (string) $subCategory->name,
            'fields' => $subCategory->attributes->map(fn ($a) => [
                'id' => $a->id,
                'name' => (string) $a->name,
                // Always the az name, lowercased: the form hides a generic field
                // (Ölçü/Material/Rəng/Ölkə) when a class field asks the same thing,
                // and that comparison must not depend on the viewing locale.
                'match' => mb_strtolower($a->getTranslation('name', 'az')),
                'tooltip' => trim((string) $a->getTranslation('tooltip', $locale)) ?: null,
                'type' => $a->field_type->value,
                'complexity' => $a->complexity->value,
                'required' => (bool) $a->pivot->is_required,
                'unit' => $a->pivot->unit ?: null,
                'options' => $a->field_type->hasOptions()
                    ? $a->options->map(fn ($o) => ['id' => $o->id, 'value' => (string) $o->value])->values()
                    : [],
            ])->values(),
            'applications' => $subCategory->applications->map(
                fn ($app) => ['id' => $app->id, 'name' => (string) $app->name],
            )->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->guardProductQuota($request->user());

        $card = $this->cardSchema($request);
        $validated = $this->validateProduct($request, null);

        if ($card) {
            return $this->saveCard($request, $validated, $card, null);
        }

        if (LaminateCatalog::isLaminateClass(isset($validated['sub_category_id']) ? (int) $validated['sub_category_id'] : null)) {
            return $this->storeLaminate($request, $validated);
        }

        $attrPlan = $this->validateClassAttributes($request, isset($validated['sub_category_id']) ? (int) $validated['sub_category_id'] : null);

        // Publishing requires at least one image and a real price; drafts may be saved without.
        $publish = (bool) ($validated['publish'] ?? false);
        $this->guardImages($request, null, $publish);
        $this->guardPlainPrices($validated, $publish);

        // Re-check the quota under a row lock: the check above is a plain count(), so two
        // concurrent submissions could both pass it and push the seller over the cap.
        $product = DB::transaction(function () use ($request, $validated, $attrPlan): Product {
            User::whereKey($request->user()->id)->lockForUpdate()->first();
            $this->guardProductQuota($request->user()->fresh());

            $product = Product::create([
                ...$this->productAttributes($validated),
                'user_id' => $request->user()->id,
                'slug' => $this->uniqueSlug($validated['name']),
                // Publish → pending admin review; draft → hidden, no review needed yet.
                'is_visible' => ($validated['publish'] ?? false) ? true : false,
                'is_approved' => false,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            $this->syncClassAttributes($product, $attrPlan);
            $this->syncApplications($request, $product);

            return $product;
        });

        $this->syncImages($request, $product);

        return response()->json([
            'success' => true,
            'message' => ($validated['publish'] ?? false)
                ? t('business-cabinet.product_submitted')
                : t('business-cabinet.draft_saved'),
            'redirect' => route('business.profile.products'),
        ]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $product);
        $card = $this->cardSchema($request);
        $validated = $this->validateProduct($request, $product);

        if ($card) {
            return $this->saveCard($request, $validated, $card, $product);
        }

        if (LaminateCatalog::isLaminateClass(isset($validated['sub_category_id']) ? (int) $validated['sub_category_id'] : null)) {
            return $this->updateLaminate($request, $product, $validated);
        }

        $attrPlan = $this->validateClassAttributes($request, isset($validated['sub_category_id']) ? (int) $validated['sub_category_id'] : null);

        // A published product must keep at least one image (survivors + new uploads)
        // and a real price; never more than MAX_IMAGES in total.
        $willBeVisible = ($validated['publish'] ?? false) || $product->is_visible;
        $this->guardImages($request, $product, $willBeVisible);
        $this->guardPlainPrices($validated, $willBeVisible);

        $wasApproved = $product->is_approved;

        // A card's document files the plain save drops (class changed) go with it.
        $oldDocuments = $this->documentPaths($product);

        DB::transaction(function () use ($request, $product, $validated, $attrPlan): void {
            // Switching the product to another class orphans the old class's values —
            // wipe them all before writing the new definition's rows.
            $classChanged = (int) ($product->sub_category_id ?? 0) !== (int) ($validated['sub_category_id'] ?? 0);

            $product->update([
                ...$this->productAttributes($validated, product: $product),
                ...$this->plainSaleColumns(),
                'is_visible' => ($validated['publish'] ?? false) ? true : $product->is_visible,
                // Substantive edits send the product back to moderation.
                'is_approved' => false,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            if ($classChanged) {
                $product->attributeValues()->delete();

                // Moved out of laminate: its typed card no longer describes it, and its
                // pending dictionary proposals are moot.
                LaminateSpec::query()->where('product_id', $product->id)->delete();
                DictionaryRequest::query()->where('product_id', $product->id)->pending()->delete();
            }

            $this->syncClassAttributes($product, $attrPlan);
            $this->syncApplications($request, $product);
        });

        $this->syncImages($request, $product);
        $this->deleteUnusedDocuments($oldDocuments);

        return response()->json([
            'success' => true,
            'message' => $wasApproved
                ? t('business-cabinet.product_resubmitted')
                : t('business-cabinet.saved'),
            'redirect' => route('business.profile.products'),
        ]);
    }

    // ---------------------------------------------------------------- category card

    /**
     * Collection names already used with a brand on published products — the
     * suggestions behind the card's «Kolleksiya» field ("brendə aid siyahıdan").
     */
    public function collections(Request $request): JsonResponse
    {
        $brandId = (int) $this->queryString($request, 'brand_id');

        if ($brandId <= 0) {
            return response()->json([]);
        }

        return response()->json(
            Product::query()
                ->where('brand_id', $brandId)
                ->whereNotNull('collection')
                ->where(fn ($q) => $q->where(fn ($p) => $p->visible()->approved())->orWhere('user_id', $request->user()->id))
                ->distinct()
                ->orderBy('collection')
                ->limit(100)
                ->pluck('collection')
                ->values(),
        );
    }

    /**
     * The card of the class the form posts, or null. A card asks for its own price
     * and stock block, so the generic "stock is required" and "price is required"
     * get neutral defaults here — the card decides what is really needed (a draft
     * may be incomplete, a custom-size stone has no price, a made-to-order item no
     * stock).
     */
    private function cardSchema(Request $request): ?array
    {
        $schema = CardSchema::for((int) $request->input('sub_category_id'));

        if ($schema) {
            $request->merge([
                'stock' => $request->filled('stock') ? $request->input('stock') : 0,
                'price' => $request->filled('price') ? $request->input('price') : 0,
                'unit' => null,
                'attributes' => [],
            ]);
        }

        return $schema;
    }

    /**
     * The card input with every document field resolved to one value: a new upload
     * (stored on the public disk under product-docs/), a typed https link, or — on
     * an edit — the document the product already has. A stored path is only kept
     * when it really is this product's, so a form cannot point at another file.
     *
     * @return array<int|string, mixed>
     */
    private function cardWithDocuments(Request $request, array $schema, ?Product $product, array &$stored = []): array
    {
        $card = (array) $request->input('card', []);

        foreach ($schema['fields'] as $field) {
            if ($field['type'] !== 'document') {
                continue;
            }

            $id = $field['id'];
            $file = $request->file("card.{$id}.file");
            $raw = is_array($card[$id] ?? null) ? $card[$id] : [];
            $url = is_scalar($raw['url'] ?? null) ? trim((string) $raw['url']) : '';
            $keep = is_scalar($raw['keep'] ?? null) ? (string) $raw['keep'] : '';

            if ($file instanceof UploadedFile) {
                $check = validator(['file' => $file], ['file' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240']], [], ['file' => $field['name']]);
                if ($check->fails()) {
                    $this->deleteUnusedDocuments($stored);
                    throw ValidationException::withMessages(["card.{$id}" => $check->errors()->first('file')]);
                }
                $value = $file->store('product-docs', 'public');
                $stored[] = $value;
            } elseif ($url !== '') {
                // The link box takes web links only. A stored path (product-docs/…)
                // arrives through an upload or `keep`, which checks it is this
                // product's own — typed in here it could name another seller's file.
                if (! str_starts_with(strtolower($url), 'https://')) {
                    $this->deleteUnusedDocuments($stored);
                    throw ValidationException::withMessages([
                        "card.{$id}" => CardText::get('document_invalid', ':name: fayl yükləyin və ya https:// ilə başlayan link yazın', ['name' => $field['name']]),
                    ]);
                }
                $value = $url;
            } elseif ($keep !== '' && $product
                && ProductAttributeValue::where('product_id', $product->id)->where('attribute_id', $id)->where('value_text', $keep)->exists()) {
                $value = $keep;
            } else {
                $value = '';
            }

            $card[$id] = ['value' => $value];
        }

        return $this->savedOffListSizes($card, $schema, $product);
    }

    /**
     * An open size list takes an off-list size only through «Başqa ölçü» + length ×
     * width. The edit form shows a product's saved off-list size as its own option and
     * posts it back as a pair ("1234×195"), which the list would refuse — so the seller
     * had to retype the size on every edit. That one pair (the product's own saved size)
     * is turned back into the typed shape; any other off-list pair is still refused.
     *
     * @param  array<int|string, mixed>  $card
     * @return array<int|string, mixed>
     */
    private function savedOffListSizes(array $card, array $schema, ?Product $product): array
    {
        if (! $product) {
            return $card;
        }

        $saved = null;
        $numbers = fn (string $pair): array => array_map('floatval', array_pad(CardSchema::splitSize($pair), 2, '0'));

        foreach ($schema['fields'] as $field) {
            if ($field['type'] !== 'size' || empty($field['rules']['open']) || $field['presets'] === []) {
                continue;
            }

            $raw = is_array($card[$field['id']] ?? null) ? $card[$field['id']] : [];
            $pair = is_scalar($raw['pair'] ?? null) ? trim((string) $raw['pair']) : '';
            $lengthMax = is_scalar($raw['length_max'] ?? null) ? trim((string) $raw['length_max']) : '';

            if ($pair === '' || $pair === CardSchema::OTHER_SIZE || $lengthMax !== '') {
                continue;
            }

            $saved ??= CardProduct::formState($product, $schema);
            $stored = $saved[$field['id']]['pair'] ?? null;

            if (! is_string($stored) || $stored === '') {
                continue;
            }

            [$l, $w] = $numbers($pair);
            [$sl, $sw] = $numbers($stored);

            if (abs($l - $sl) < 0.0001 && abs($w - $sw) < 0.0001) {
                $card[$field['id']] = ['pair' => CardSchema::OTHER_SIZE, 'length' => (string) $l, 'width' => (string) $w] + $raw;
            }
        }

        return $card;
    }

    /**
     * Create ($product = null) or update a product of a card class. Publishing — or
     * editing a product that is already public — is strict: every required card
     * field must be filled. A draft saves whatever is there and answers with what
     * still blocks publishing.
     */
    private function saveCard(Request $request, array $validated, array $schema, ?Product $product): JsonResponse
    {
        $extra = $request->validate([
            'origin_country' => ['nullable', 'string', 'size:2'],
            'is_unbranded' => ['nullable', 'boolean'],
            'collection' => ['nullable', 'string', 'max:120'],
            'availability' => ['nullable', 'string', 'max:16'],
            'lead_time_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'price_basis' => ['nullable', 'string', 'max:8'], // board basis or sales unit
            'card' => ['nullable', 'array'],
        ], [], [
            // Named fields, not «lead time days ən azı 1 olmalıdır».
            'origin_country' => CardText::get('country', 'İstehsal ölkəsi'),
            'collection' => CardText::get('collection', 'Kolleksiya'),
            'availability' => CardText::get('availability', 'Mövcudluq'),
            'lead_time_days' => CardText::get('lead_time', 'Hazırlanma müddəti, gün'),
            'price_basis' => CardText::get('price_basis', 'Qiymət bazası'),
        ]);

        $publish = (bool) ($validated['publish'] ?? false);
        $strict = $publish || (bool) $product?->is_visible;

        // Never more than MAX_IMAGES in total (kept + new); the "at least one" rule
        // for publishing is reported with the card's other gaps below.
        $images = $this->guardImages($request, $product, false);

        $oldDocuments = $product ? $this->documentPaths($product) : [];
        $stored = [];
        $check = CardProduct::check($schema, $validated + $extra, $this->cardWithDocuments($request, $schema, $product, $stored), $strict);
        $errors = $check['errors'];

        if ($images === 0) {
            $check['missing'][] = $this->msg('product-card.images', 'Şəkil');
            if ($strict) {
                $errors['images'] = $this->msg('business-product-edit.save.error_image', 'Ən azı 1 şəkil əlavə edin');
            }
        }

        if ($errors !== []) {
            // Uploads of a refused save are not kept.
            $this->deleteUnusedDocuments($stored);

            throw ValidationException::withMessages($errors);
        }

        $columns = $check['columns'];
        $unbranded = $columns['is_unbranded'];
        if ($unbranded) {
            $validated['brand_id'] = null;
            $validated['new_brand'] = null;
        }

        $attributes = [
            ...$this->productAttributes($validated, product: $product),
            ...$columns,
            // The card replaces the generic size / material / colour / country fields
            // and the free rows; only the logistics notes stay.
            'specifications' => array_filter([
                'barcode' => $validated['barcode'] ?? null,
                'shelf' => $validated['shelf'] ?? null,
            ]),
            'price' => $columns['quote_only'] ? 0 : $validated['price'],
            'old_price' => $columns['quote_only'] ? null : ($validated['old_price'] ?? null),
            'stock' => $columns['availability'] === Product::IN_STOCK ? (int) $validated['stock'] : 0,
        ];

        $wasApproved = (bool) $product?->is_approved;

        $product = DB::transaction(function () use ($request, $product, $attributes, $publish, $check): Product {
            if ($product === null) {
                User::whereKey($request->user()->id)->lockForUpdate()->first();
                $this->guardProductQuota($request->user()->fresh());

                $product = Product::create([
                    ...$attributes,
                    'user_id' => $request->user()->id,
                    'slug' => $this->uniqueSlug($request->input('name')),
                    'is_visible' => $publish,
                    'is_approved' => false,
                    'rejected_at' => null,
                    'rejection_reason' => null,
                ]);
            } else {
                $product->update([
                    ...$attributes,
                    'is_visible' => $publish ? true : $product->is_visible,
                    // Substantive edits send the product back to moderation.
                    'is_approved' => false,
                    'rejected_at' => null,
                    'rejection_reason' => null,
                ]);

                // A laminate typed card from before no longer describes it.
                LaminateSpec::query()->where('product_id', $product->id)->delete();
                DictionaryRequest::query()->where('product_id', $product->id)->pending()->delete();
                $product->applications()->detach();
            }

            CardProduct::saveValues($product, $check['rows']);

            return $product;
        });

        $this->syncImages($request, $product);
        // A replaced or removed document file is no longer referenced by anything.
        $this->deleteUnusedDocuments($oldDocuments);

        $message = match (true) {
            $wasApproved => t('business-cabinet.product_resubmitted'),
            $publish => t('business-cabinet.product_submitted'),
            default => t('business-cabinet.draft_saved'),
        };

        return response()->json([
            'success' => true,
            'message' => $message,
            // A draft may still lack what publishing needs — the form lists it.
            'missing' => $publish ? [] : array_values(array_unique($check['missing'])),
            'redirect' => route('business.profile.products'),
        ]);
    }

    // ---------------------------------------------------------------- laminate

    /**
     * Create a laminate product (TZ «Ламинат»). The generic class-attribute path is
     * not used: the card is typed, validated by LaminateSpecService, and the colour,
     * free-form rows and "where to use" blocks the TZ excludes are never stored.
     *
     * A draft may be incomplete; publishing requires the TZ's fields, and the response
     * always reports what is still missing so the form can say so.
     */
    private function storeLaminate(Request $request, array $validated): JsonResponse
    {
        $claim = $this->claimIdempotency($request);
        if ($claim instanceof JsonResponse) {
            return $claim;
        }

        try {
            $user = $request->user();
            $plan = $this->laminate->validate($this->laminateInput($request), null);
            $documents = $this->laminateDocuments->validate($request, $plan['values'], $plan['warranties'], null);
            $this->guardLaminateUnit($validated);
            [$brandId, $brandProposal] = $this->laminateBrand($validated);

            $publish = (bool) ($validated['publish'] ?? false);
            $missing = $this->laminate->missingForPublish($plan['values'], $brandId, count($request->file('images') ?? []));

            if ($publish && $missing !== []) {
                throw $this->laminate->publishException($missing);
            }

            $product = DB::transaction(function () use ($validated, $plan, $brandId, $brandProposal, $publish, $user): Product {
                User::whereKey($user->id)->lockForUpdate()->first();
                $this->guardProductQuota($user->fresh());

                $product = Product::create([
                    ...$this->productAttributes($validated, true, $brandId, $plan['values']['pack_area_m2']),
                    'user_id' => $user->id,
                    'slug' => $this->uniqueSlug($validated['name']),
                    'is_visible' => $publish,
                    'is_approved' => false,
                    'rejected_at' => null,
                    'rejection_reason' => null,
                ]);

                $this->laminate->save($product, $plan, $user->id);
                $this->laminate->syncBrandRequest($product, $brandProposal, $user->id);

                return $product;
            });

            $this->syncImages($request, $product);
            $spec = $product->laminateSpec()->first();
            $this->laminateDocuments->sync($spec, $documents, $user->id);

            $response = [
                'success' => true,
                'message' => $publish ? t('business-cabinet.product_submitted') : t('business-cabinet.draft_saved'),
                'redirect' => route('business.profile.products'),
                'missing_fields' => $missing,
                'laminate_version' => $spec->version,
            ];

            $this->completeIdempotency($claim, $response);

            return response()->json($response);
        } catch (Throwable $e) {
            $this->releaseIdempotency($claim);

            throw $e;
        }
    }

    private function updateLaminate(Request $request, Product $product, array $validated): JsonResponse
    {
        $user = $request->user();
        $current = $product->laminateSpec()->first();

        $plan = $this->laminate->validate($this->laminateInput($request), $current);
        $documents = $this->laminateDocuments->validate($request, $plan['values'], $plan['warranties'], $current);
        $this->guardLaminateUnit($validated);
        [$brandId, $brandProposal] = $this->laminateBrand($validated);

        $imageCount = $this->guardImages($request, $product, false);

        // Saving a visible product re-submits it for moderation, so the publication
        // rule applies to it exactly as to a first publish.
        $publish = (bool) ($validated['publish'] ?? false);
        $willBeVisible = $publish || $product->is_visible;
        $missing = $this->laminate->missingForPublish($plan['values'], $brandId, $imageCount);

        if ($willBeVisible && $missing !== []) {
            throw $this->laminate->publishException($missing);
        }

        $wasApproved = $product->is_approved;

        DB::transaction(function () use ($product, $validated, $plan, $brandId, $brandProposal, $publish, $user): void {
            $classChanged = (int) ($product->sub_category_id ?? 0) !== (int) ($validated['sub_category_id'] ?? 0);

            $product->update([
                ...$this->productAttributes($validated, true, $brandId, $plan['values']['pack_area_m2'], $product),
                'is_visible' => $publish ? true : $product->is_visible,
                'is_approved' => false,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            if ($classChanged) {
                $product->attributeValues()->delete();
            }

            // Laminate carries no "where to use" tags (TZ §1).
            $product->applications()->detach();

            $this->laminate->save($product, $plan, $user->id);
            $this->laminate->syncBrandRequest($product, $brandProposal, $user->id);
        });

        $this->syncImages($request, $product);
        $spec = $product->laminateSpec()->first();
        $this->laminateDocuments->sync($spec, $documents, $user->id);

        return response()->json([
            'success' => true,
            'message' => $wasApproved ? t('business-cabinet.product_resubmitted') : t('business-cabinet.saved'),
            'redirect' => route('business.profile.products'),
            'missing_fields' => $missing,
            'laminate_version' => $spec->version,
        ]);
    }

    /**
     * Seller-side search by brand + manufacturer article (TZ §1 scenario, §6
     * «Дубли»): an approved card of another seller with the same article, so its
     * characteristics can be copied instead of retyped. Documents are not copied —
     * they belong to the other seller's card.
     */
    public function laminateLookup(Request $request): JsonResponse
    {
        $brandId = (int) $this->queryString($request, 'brand_id');
        $sku = $this->queryString($request, 'sku');

        if ($brandId <= 0 || $sku === '' || mb_strlen($sku) > 100) {
            return response()->json(['matches' => []]);
        }

        $specs = LaminateSpec::query()
            ->where('sku_normalized', LaminateSpecService::normalizeSku($sku))
            ->whereHas('product', fn ($q) => $q->visible()->approved()
                ->where('brand_id', $brandId)
                ->where('user_id', '!=', $request->user()->id))
            ->with(['product', 'heatingTypes', 'warranties'])
            ->limit(3)
            ->get();

        return response()->json([
            'matches' => $specs->map(function (LaminateSpec $spec): array {
                $values = $this->laminate->formValues($spec);
                unset($values['documents'], $values['version'], $values['brand_proposed']);
                foreach (array_keys(LaminateCatalog::OPTION_FIELDS) as $field) {
                    unset($values[$field.'_proposed']);
                }

                return [
                    'product_id' => $spec->product_id,
                    'name' => (string) $spec->product->name,
                    'values' => $values,
                ];
            })->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function laminateInput(Request $request): array
    {
        $input = $request->input('laminate', []);

        return is_array($input) ? $input : [];
    }

    /** TZ §5: a laminate price is per m² or per pack — nothing else. */
    private function guardLaminateUnit(array $validated): void
    {
        $unit = $validated['unit'] ?? null;

        if ($unit !== null && ! in_array($unit, LaminateCatalog::PRICE_UNITS, true)) {
            throw new LaminateRequestException(
                ['unit' => (string) t('laminate.errors.PRICE_UNIT')],
                ['unit' => 'PRICE_UNIT'],
            );
        }
    }

    /**
     * Brand of a laminate product. A listed brand is used as is; a typed name that
     * matches a listed brand is that brand; any other typed name becomes a pending
     * dictionary request and the product has no brand until a moderator approves it
     * (TZ §3 №1, acceptance 3). Unlike other classes, nothing is created in `brands`.
     *
     * @return array{0: ?int, 1: ?string} [brand id, proposed name]
     */
    private function laminateBrand(array $validated): array
    {
        if (! empty($validated['brand_id'])) {
            return [(int) $validated['brand_id'], null];
        }

        $name = trim((string) ($validated['new_brand'] ?? ''));
        if ($name === '') {
            return [null, null];
        }

        $slug = Str::slug($name) ?: 'brand-'.substr(md5(mb_strtolower($name)), 0, 8);
        $existing = Brand::query()->where('slug', $slug)->value('id');

        return $existing ? [(int) $existing, null] : [null, $name];
    }

    /**
     * Idempotent creation (TZ §6 «Повторная отправка»): the same Idempotency-Key with
     * the same body returns the first result instead of a second product; the same
     * key with a different body is a 409.
     *
     * @return array{cache_key: string, hash: string}|JsonResponse|null
     */
    private function claimIdempotency(Request $request): array|JsonResponse|null
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));

        if ($key === '' || strlen($key) > 128) {
            return null;
        }

        $cacheKey = 'idem:product-store:'.$request->user()->id.':'.hash('sha256', $key);
        $hash = $this->requestFingerprint($request);

        if (Cache::add($cacheKey, ['hash' => $hash, 'state' => 'pending'], now()->addMinutes(10))) {
            return ['cache_key' => $cacheKey, 'hash' => $hash];
        }

        $entry = Cache::get($cacheKey);

        if (($entry['hash'] ?? null) !== $hash) {
            return $this->idempotencyError('IDEMPOTENCY_KEY_REUSED');
        }

        if (($entry['state'] ?? null) === 'done') {
            return response()->json($entry['response'])->header('Idempotent-Replayed', 'true');
        }

        return $this->idempotencyError('REQUEST_IN_PROGRESS');
    }

    private function completeIdempotency(?array $claim, array $response): void
    {
        if ($claim) {
            Cache::put($claim['cache_key'], ['hash' => $claim['hash'], 'state' => 'done', 'response' => $response], now()->addDay());
        }
    }

    private function releaseIdempotency(array|JsonResponse|null $claim): void
    {
        if (is_array($claim)) {
            Cache::forget($claim['cache_key']);
        }
    }

    private function idempotencyError(string $code): JsonResponse
    {
        return response()->json([
            'message' => (string) t('laminate.errors.'.$code),
            'errors' => ['idempotency' => [(string) t('laminate.errors.'.$code)]],
            'codes' => ['idempotency' => $code],
        ], 409);
    }

    /** Body fingerprint: every field plus each upload's name, size and content hash. */
    private function requestFingerprint(Request $request): string
    {
        // input() carries no uploads; those are fingerprinted separately below.
        $data = $request->input();
        unset($data['_token']);
        $files = [];
        $uploads = $request->allFiles();

        array_walk_recursive($uploads, function ($file) use (&$files): void {
            if ($file instanceof UploadedFile) {
                $files[] = [$file->getClientOriginalName(), $file->getSize(), @sha1_file($file->getRealPath()) ?: ''];
            }
        });

        $sort = function (array &$a) use (&$sort): void {
            ksort($a);
            foreach ($a as &$v) {
                if (is_array($v)) {
                    $sort($v);
                }
            }
        };
        $sort($data);

        return hash('sha256', json_encode([$data, $files]));
    }

    public function toggleVisibility(Request $request, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $product);

        // Making a product visible is a publish action, so it has to pass the same check
        // as publishing from the form — otherwise an incomplete draft (no image, no
        // price, a half-filled category card) could be flipped straight into moderation.
        if (! $product->is_visible) {
            $this->guardPublishable($product);
        }

        $product->update(['is_visible' => ! $product->is_visible]);

        return response()->json(['success' => true, 'is_visible' => $product->is_visible]);
    }

    /**
     * The publish check against the stored product: at least one image, and for a
     * category card the strict card check (CardProduct::check, the same one the form's
     * «Dərc et» runs) over the stored values; for a plain product a price above 0.
     * Answers 422 with the list of what is missing.
     */
    private function guardPublishable(Product $product): void
    {
        $missing = [];
        $errors = [];
        $noImage = $product->images()->doesntExist();

        if ($noImage) {
            $missing[] = $this->msg('product-card.images', 'Şəkil');
        }

        if ($schema = CardSchema::for((int) $product->sub_category_id)) {
            $data = [
                'brand_id' => $product->brand_id,
                'new_brand' => null,
                'is_unbranded' => $product->is_unbranded,
                'origin_country' => $product->origin_country,
                'collection' => $product->collection,
                'availability' => $product->availability,
                'lead_time_days' => $product->lead_time_days,
                // The form posts the board basis / sales unit in one field (saveCard).
                'price_basis' => match ($schema['sale']['type']) {
                    CardSchema::SALE_BOARD => $product->unit,
                    CardSchema::SALE_UNIT => $product->sale_unit,
                    default => null,
                },
                'price' => $product->price,
                'old_price' => $product->old_price,
                'stock' => $product->stock,
            ];

            $card = $this->savedOffListSizes(CardProduct::formState($product, $schema), $schema, $product);
            $check = CardProduct::check($schema, $data, $card, true);
            $missing = [...$missing, ...$check['missing']];
            $errors = array_values($check['errors']);
        } elseif (! $product->quote_only && (float) $product->price <= 0) {
            $missing[] = CardText::get('price', 'Qiymət');
        }

        if ($missing === [] && $errors === []) {
            return;
        }

        $lines = $missing !== [] ? array_values(array_unique($missing)) : array_values(array_unique($errors));

        // One message listing everything; filed under `images` when the photo is what is
        // missing (the field the form points at), else under `publish`.
        throw ValidationException::withMessages([
            ($noImage ? 'images' : 'publish') => CardText::get('missing_title', 'Dərc etmək üçün bunlar doldurulmalıdır:')
                ."\n".implode("\n", array_map(fn ($line) => '• '.$line, $lines)),
        ]);
    }

    public function updateStock(Request $request, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $product);

        $validated = $request->validate([
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        $product->update(['stock' => $validated['stock']]);

        return response()->json(['success' => true, 'stock' => $product->stock]);
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $product);

        foreach ($product->images as $image) {
            if ($image->path && ! str_starts_with($image->path, 'assets/')) {
                Storage::disk('public')->delete($image->path);
            }
        }

        // Laminate passports and conditions, detached ones included. Once the product
        // is gone no card points at them, and the rows cascade away with it — the
        // files would otherwise sit on the private disk for good.
        $documentKeys = LaminateSpecDocument::query()
            ->whereHas('spec', fn ($q) => $q->where('product_id', $product->id))
            ->whereNotNull('storage_key')
            ->pluck('storage_key')
            ->all();

        // Category-card documents uploaded for this product (product-docs/ on the
        // public disk) — their rows cascade away with the product.
        $cardDocuments = $this->documentPaths($product);

        $product->delete();

        if ($documentKeys !== []) {
            Storage::disk(LaminateSpecDocument::DISK)->delete($documentKeys);
        }
        $this->deleteUnusedDocuments($cardDocuments);

        return response()->json([
            'success' => true,
            // Deleting frees a slot of the per-seller product allowance.
            'message' => $this->msg('business-product-edit.delete.done', 'Məhsul silindi.'),
            'redirect' => route('business.profile.products'),
        ]);
    }

    // ---------------------------------------------------------------- internals

    /**
     * Translate a UI string, falling back to `$fallback` while the key is still
     * missing from the translations table (t() echoes the key back otherwise).
     */
    private function msg(string $key, string $fallback, array $replace = []): string
    {
        $value = t($key, $replace);

        return is_string($value) && $value !== $key ? $value : strtr($fallback, [':limit' => (string) ($replace['limit'] ?? '')]);
    }

    /**
     * Remaining product allowance for a seller. Admins are never capped, and get
     * a null limit/remaining so the UI can render an "unlimited" state.
     *
     * @return array{limit: int|null, used: int, remaining: int|null, reached: bool}
     */
    private function productQuota(User $user): array
    {
        $used = $user->products()->count();

        if ($user->isAdmin()) {
            return ['limit' => null, 'used' => $used, 'remaining' => null, 'reached' => false];
        }

        $remaining = max(0, self::MAX_PRODUCTS_PER_SELLER - $used);

        return [
            'limit' => self::MAX_PRODUCTS_PER_SELLER,
            'used' => $used,
            'remaining' => $remaining,
            'reached' => $remaining === 0,
        ];
    }

    private function guardProductQuota(User $user): void
    {
        if ($this->productQuota($user)['reached']) {
            throw ValidationException::withMessages([
                'name' => $this->msg(
                    'business-product-edit.limit.reached',
                    'Maksimum :limit məhsul əlavə edə bilərsiniz.',
                    ['limit' => self::MAX_PRODUCTS_PER_SELLER],
                ),
            ]);
        }
    }

    /**
     * @param  ?Product  $product  on an edit: a legacy product may keep the group/class it
     *                             already has even if that has been switched off since
     */
    private function validateProduct(Request $request, ?Product $product): array
    {
        $scalar = fn (string $key): ?string => is_scalar($v = $request->input($key)) ? (string) $v : null;
        $categoryId = $scalar('category_id');
        $subCategoryId = $scalar('sub_category_id');

        // Only active groups/classes are offered; an inactive one is accepted only as
        // the value the edited product already carries.
        $categoryRule = Rule::exists('categories', 'id');
        if (! ($product && $categoryId !== null && (int) $categoryId === (int) $product->category_id)) {
            $categoryRule->where('is_active', true);
        }
        $subCategoryRule = Rule::exists('sub_categories', 'id')->where('category_id', (int) $categoryId);
        if (! ($product && $subCategoryId !== null && (int) $subCategoryId === (int) $product->sub_category_id)) {
            $subCategoryRule->where('is_active', true);
        }

        // Fully empty attribute rows (both fields blank) are UI leftovers, not input —
        // drop them before validation so they can't fail the pair rule below.
        $rows = array_values(array_filter(
            (array) $request->input('attributes', []),
            fn ($row) => is_array($row)
                && (trim((string) ($row['key'] ?? '')) !== '' || trim((string) ($row['value'] ?? '')) !== ''),
        ));
        $request->merge(['attributes' => $rows]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // Bölmə (section, a root category). Informational only — products keep
            // storing the GROUP in category_id — but when sent it pins the chain check.
            'section_id' => ['bail', 'nullable', 'integer', Rule::exists('categories', 'id')->whereNull('parent_id')],
            // `bail` + integer first: an array-shaped id (`category_id[]=25`) is a
            // validation error, not a TypeError further down.
            'category_id' => ['bail', 'required', 'integer', $categoryRule],
            'sub_category_id' => [
                'bail',
                'nullable',
                'integer',
                // The class must belong to the chosen group, otherwise a stale
                // id from a previously selected group could slip through.
                $subCategoryRule,
            ],
            'brand_id' => ['bail', 'nullable', 'integer', 'exists:brands,id'],
            'new_brand' => ['nullable', 'string', 'max:100'],
            'applications' => ['nullable', 'array', 'max:50'],
            'applications.*' => ['integer', 'exists:applications,id'],
            'attrs' => ['nullable', 'array'],
            'attributes' => ['nullable', 'array', 'max:30'],
            'attributes.*.key' => ['nullable', 'string', 'max:60'],
            'attributes.*.value' => ['nullable', 'string', 'max:255'],
            // Özəlliklər: one bullet per line, stored as a JSON list.
            'features' => ['nullable', 'string', 'max:1500'],
            'sku' => ['nullable', 'string', 'max:64'],
            'barcode' => ['nullable', 'string', 'max:64'],
            // The columns are decimal(10,2): anything larger is a 422, not a 500.
            'price' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_PRICE],
            'old_price' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_PRICE],
            // Stays optional — that is the established contract and the API has
            // callers that rely on it. What changed is that it can no longer be
            // WRONG: the select had no empty option, so an untouched field
            // posted whichever unit sorted first ("Kq") and parquet was
            // published by the kilogram. The form now starts blank and the
            // fallback below is a neutral "ədəd" rather than a guess.
            'unit' => ['nullable', Rule::in(self::UNITS)],
            // Packaging and logistics data the renovation calculator bills by: how
            // much one pack covers, and what one unit weighs and takes up. Optional,
            // because most catalogues do not have it — the estimate then quotes the
            // required quantity and flags its logistics as incomplete instead of
            // inventing a delivery price.
            'package_size' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'package_unit' => ['nullable', 'string', 'max:24'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'volume_m3' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'min_order' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'shelf' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:5000'],
            'dimensions' => ['nullable', 'string', 'max:100'],
            'material' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'publish' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'kept_image_ids' => ['nullable', 'array'],
            'kept_image_ids.*' => ['integer'],
        ], [], [
            'price' => $this->msg('business-product-edit.pricing.price', 'Qiymət'),
            'old_price' => $this->msg('business-product-edit.pricing.old_price', 'Köhnə qiymət'),
            'min_order' => $this->msg('business-product-edit.pricing.min_order', 'Minimum sifariş'),
            'stock' => $this->msg('business-product-edit.pricing.stock', 'Stok'),
        ]);

        // Section → group chain: when the three-level cascade is used, the chosen
        // group must be a child of the chosen section. Legacy products may still
        // carry a root category directly (section_id === category_id passes).
        if (! empty($validated['section_id']) && (int) $validated['section_id'] !== (int) $validated['category_id']) {
            $isChild = Category::whereKey($validated['category_id'])
                ->where('parent_id', (int) $validated['section_id'])
                ->exists();

            if (! $isChild) {
                throw ValidationException::withMessages([
                    'category_id' => $this->msg(
                        'product-form-attrs.validation.group_mismatch',
                        'Qrup seçilmiş bölməyə aid deyil',
                    ),
                ]);
            }
        }

        // A half-filled row (name without value or vice versa) is always a mistake.
        foreach ($validated['attributes'] ?? [] as $row) {
            if (trim((string) ($row['key'] ?? '')) === '' || trim((string) ($row['value'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'attributes' => $this->msg(
                        'business-product-edit.attributes.error_pair',
                        'Xüsusiyyətin həm adı, həm dəyəri doldurulmalıdır',
                    ),
                ]);
            }
        }

        return $validated;
    }

    /**
     * Validate attrs[<attribute_id>] input against the selected class definition
     * and turn it into a persistence plan for product_attribute_values.
     *
     * MVP decision (classifier sheet 8): `is_required` blocks saving only for
     * complexity=basic attributes. Professional required fields are badged in the
     * UI but never block — quick publish must stay possible.
     *
     * Unknown attribute ids (not in the class definition) are ignored.
     *
     * @return array{submitted: list<int>, rows: list<array<string, mixed>>}
     */
    private function validateClassAttributes(Request $request, ?int $subCategoryId): array
    {
        // Switched off: nothing is asked, nothing is required, and an empty plan
        // leaves the values already stored on a product untouched.
        if (! $subCategoryId || ! ClassifierFields::enabled()) {
            return ['submitted' => [], 'rows' => []];
        }

        $input = $request->input('attrs');
        $input = is_array($input) ? $input : [];

        $subCategory = SubCategory::with([
            'attributes' => fn ($q) => $q->where('attributes.is_active', true),
            'attributes.options',
        ])->find($subCategoryId);

        if (! $subCategory) {
            return ['submitted' => [], 'rows' => []];
        }

        $errors = [];
        $rows = [];
        $submitted = [];

        foreach ($subCategory->attributes as $attribute) {
            $type = $attribute->field_type;
            $key = 'attrs.'.$attribute->id;
            $name = (string) $attribute->name;
            $raw = $input[$attribute->id] ?? null;

            if (array_key_exists($attribute->id, $input)) {
                // "Submitted" = the form rendered this field, so its stored values
                // are fully replaced (an emptied field deletes without re-insert).
                $submitted[] = $attribute->id;
            }

            $isEmpty = match ($type) {
                AttributeFieldType::Multiselect => array_filter(
                    (array) $raw,
                    fn ($v) => ! is_array($v) && trim((string) $v) !== '',
                ) === [],
                AttributeFieldType::Range => ! is_array($raw)
                    || (trim((string) ($raw['min'] ?? '')) === '' && trim((string) ($raw['max'] ?? '')) === ''),
                default => $raw === null || is_array($raw) || trim((string) $raw) === '',
            };

            if ($isEmpty) {
                if ($attribute->complexity === AttributeComplexity::Basic && $attribute->pivot->is_required) {
                    $errors[$key] = $this->attrMsg('validation.required', ':name sahəsi doldurulmalıdır', $name);
                }

                continue;
            }

            $optionIds = $attribute->options->pluck('id')->all();
            $base = ['attribute_id' => $attribute->id];

            switch ($type) {
                case AttributeFieldType::Dropdown:
                    if (! in_array((int) $raw, $optionIds, true)) {
                        $errors[$key] = $this->attrMsg('validation.invalid_option', ':name üçün yanlış seçim', $name);
                        break;
                    }
                    $rows[] = $base + ['attribute_option_id' => (int) $raw];
                    break;

                case AttributeFieldType::Multiselect:
                    $picked = [];
                    foreach ((array) $raw as $v) {
                        if (is_array($v) || trim((string) $v) === '') {
                            continue;
                        }
                        if (! in_array((int) $v, $optionIds, true)) {
                            $errors[$key] = $this->attrMsg('validation.invalid_option', ':name üçün yanlış seçim', $name);

                            // Skip the whole attribute (outer foreach): level 1 is this
                            // foreach, level 2 the switch, level 3 the attribute loop.
                            continue 3;
                        }
                        $picked[] = (int) $v;
                    }
                    // One row per chosen option — the EAV contract for multiselect.
                    foreach (array_unique($picked) as $optionId) {
                        $rows[] = $base + ['attribute_option_id' => $optionId];
                    }
                    break;

                case AttributeFieldType::Boolean:
                    $bool = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($bool === null) {
                        $errors[$key] = $this->attrMsg('validation.invalid_option', ':name üçün yanlış seçim', $name);
                        break;
                    }
                    $rows[] = $base + ['value_bool' => $bool];
                    break;

                case AttributeFieldType::Numeric:
                case AttributeFieldType::Decimal:
                    if (! is_numeric($raw)) {
                        $errors[$key] = $this->attrMsg('validation.numeric', ':name rəqəm olmalıdır', $name);
                        break;
                    }
                    $rows[] = $base + ['value_numeric' => $raw + 0];
                    break;

                case AttributeFieldType::Range:
                    $min = trim((string) ($raw['min'] ?? ''));
                    $max = trim((string) ($raw['max'] ?? ''));
                    if (($min !== '' && ! is_numeric($min)) || ($max !== '' && ! is_numeric($max))) {
                        $errors[$key] = $this->attrMsg('validation.numeric', ':name rəqəm olmalıdır', $name);
                        break;
                    }
                    if ($min !== '' && $max !== '' && (float) $min > (float) $max) {
                        $errors[$key] = $this->attrMsg('validation.range', ':name üçün minimum maksimumdan böyük ola bilməz', $name);
                        break;
                    }
                    $rows[] = $base + [
                        'value_min' => $min === '' ? null : $min + 0,
                        'value_max' => $max === '' ? null : $max + 0,
                    ];
                    break;

                case AttributeFieldType::Text:
                case AttributeFieldType::Textarea:
                    $limit = $type === AttributeFieldType::Text ? 255 : 5000;
                    $value = trim((string) $raw);
                    if (mb_strlen($value) > $limit) {
                        $errors[$key] = $this->attrMsg('validation.text_long', ':name çox uzundur', $name);
                        break;
                    }
                    $rows[] = $base + ['value_text' => $value];
                    break;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['submitted' => $submitted, 'rows' => $rows];
    }

    /**
     * Translated attr validation message with a :name placeholder, falling back
     * to the literal while the key is missing from the translations table.
     */
    private function attrMsg(string $key, string $fallback, string $name): string
    {
        $full = 'product-form-attrs.'.$key;
        $value = t($full, ['name' => $name]);

        return is_string($value) && $value !== $full ? $value : strtr($fallback, [':name' => $name]);
    }

    /**
     * Replace the stored EAV values of every attribute the form actually rendered
     * (delete then insert — multiselect fans out to one row per option).
     */
    private function syncClassAttributes(Product $product, array $attrPlan): void
    {
        if ($attrPlan['submitted'] === []) {
            return;
        }

        ProductAttributeValue::where('product_id', $product->id)
            ->whereIn('attribute_id', $attrPlan['submitted'])
            ->delete();

        foreach ($attrPlan['rows'] as $row) {
            ProductAttributeValue::create(['product_id' => $product->id] + $row);
        }
    }

    /**
     * Sync "Tətbiq sahəsi" checkboxes. `applications_present` marks that the block
     * was rendered, so un-checking every chip clears product_applications; forms
     * that never rendered the block (legacy clients) leave the pivot untouched.
     */
    private function syncApplications(Request $request, Product $product): void
    {
        if (! ClassifierFields::enabled()) {
            return;
        }

        if (! $request->exists('applications') && ! $request->exists('applications_present')) {
            return;
        }

        $ids = array_values(array_unique(array_map(
            'intval',
            array_filter((array) $request->input('applications', []), fn ($v) => ! is_array($v) && trim((string) $v) !== ''),
        )));

        $product->applications()->sync($ids);
    }

    /**
     * @param  bool  $laminate  the laminate card replaces the generic size / material /
     *                          colour / country / pack fields and the free-form rows, so
     *                          none of those is stored for it (TZ «Ламинат» §1)
     * @param  ?int  $laminateBrandId  already resolved — laminate never auto-creates a brand
     * @param  ?string  $packArea  canonical m² per pack; it is also the calculator's pack size
     * @param  ?Product  $product  the edited product (null on create) — see localized()
     */
    private function productAttributes(array $validated, bool $laminate = false, ?int $laminateBrandId = null, ?string $packArea = null, ?Product $product = null): array
    {
        // Custom key-value rows live in the same flat `specifications` array the
        // Filament KeyValue field edits, so admin and the product page render both
        // sources identically. Fixed-field keys win a collision (`+` keeps the left).
        $custom = [];
        if (! $laminate) {
            foreach ($validated['attributes'] ?? [] as $row) {
                $custom[trim((string) $row['key'])] = trim((string) $row['value']);
            }
        }

        $fixed = array_filter($laminate
            ? [
                'barcode' => $validated['barcode'] ?? null,
                'shelf' => $validated['shelf'] ?? null,
            ]
            : [
                'barcode' => $validated['barcode'] ?? null,
                'shelf' => $validated['shelf'] ?? null,
                'dimensions' => $validated['dimensions'] ?? null,
                'material' => $validated['material'] ?? null,
                'color' => $validated['color'] ?? null,
                'country' => $validated['country'] ?? null,
            ]);

        return [
            'category_id' => $validated['category_id'],
            'sub_category_id' => $validated['sub_category_id'] ?? null,
            'brand_id' => $laminate ? $laminateBrandId : $this->resolveBrandId($validated),
            'sku' => $validated['sku'] ?? null,
            'name' => $this->localized('name', $validated['name'], $product),
            'description' => $this->localized('description', $validated['description'] ?? '', $product),
            'price' => $validated['price'],
            'old_price' => $validated['old_price'] ?? null,
            'unit' => $laminate ? ($validated['unit'] ?? 'm2') : ($validated['unit'] ?? 'piece'),
            'package_size' => $laminate ? $packArea : ($validated['package_size'] ?? null),
            'package_unit' => $laminate ? ($packArea !== null ? 'm2' : null) : ($validated['package_unit'] ?? null),
            'weight_kg' => $validated['weight_kg'] ?? null,
            'volume_m3' => $validated['volume_m3'] ?? null,
            'stock' => $validated['stock'],
            'min_order' => $validated['min_order'] ?? 1,
            'specifications' => $fixed + $custom,
            'features' => $this->featureLines($validated['features'] ?? null),
        ];
    }

    /**
     * A translatable text in the UI locale. Azerbaijani is the fallback locale every
     * other language falls back to, so a product typed from the ru/en interface also
     * gets the text as its az value — otherwise the az site shows it nameless. An az
     * value that was only a copy of this locale's previous text follows the edit; one
     * written separately (in az, or by an admin) is left alone.
     *
     * @return array<string, string>
     */
    private function localized(string $field, ?string $value, ?Product $product): array
    {
        $locale = app()->getLocale();
        $value = (string) $value;
        $values = [$locale => $value];

        if ($locale !== 'az') {
            $stored = $product ? $product->getTranslations($field) : [];
            $az = (string) ($stored['az'] ?? '');

            if ($az === '' || $az === (string) ($stored[$locale] ?? '')) {
                $values['az'] = $value;
            }
        }

        return $values;
    }

    /**
     * Columns only a category card sets, reset for a product saved through the plain
     * form: it has no field for them, so a value left over from a card class (price on
     * request, «Sifarişlə», a pack/roll factor on the cart price, the ISO origin) could
     * never be undone. Only the card form (seller or admin) ever sets them, so a plain
     * product carries the defaults. The plain form's own country is the free-text
     * `specifications.country`.
     *
     * @return array<string, mixed>
     */
    private function plainSaleColumns(): array
    {
        return [
            'quote_only' => false,
            'availability' => Product::IN_STOCK,
            'lead_time_days' => null,
            'sale_factor' => null,
            'sale_unit' => null,
            'origin_country' => null,
            'collection' => null,
            'is_unbranded' => false,
        ];
    }

    /**
     * Plain-form prices: a product put on sale needs a price above 0 (a card checks
     * the same in CardProduct::check), and an «old price» is a real, higher one.
     */
    private function guardPlainPrices(array $validated, bool $strict): void
    {
        $errors = [];
        $price = (float) $validated['price'];

        if ($strict && $price <= 0) {
            $errors['price'] = $this->msg('business-product-edit.save.error_price', 'Dərc etmək üçün qiymət 0-dan böyük olmalıdır');
        }

        $old = $validated['old_price'] ?? null;
        if ($old !== null && $old !== '' && (float) $old > 0 && (float) $old <= $price) {
            $errors['old_price'] = CardText::get('old_price', 'Əvvəlki qiymət cari qiymətdən böyük olmalıdır');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Images the product will have after this save, checked against the cap (and, when
     * strict, the «at least one» rule). Returns the count.
     */
    private function guardImages(Request $request, ?Product $product, bool $strict): int
    {
        $count = $this->imageCountAfterSave($request, $product);

        if ($count > self::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => $this->msg('business-product-edit.save.error_image_max', 'Ən çoxu :limit şəkil əlavə etmək olar', ['limit' => self::MAX_IMAGES]),
            ]);
        }

        if ($strict && $count === 0) {
            throw ValidationException::withMessages([
                'images' => $this->msg('business-product-edit.save.error_image', 'Ən azı 1 şəkil əlavə edin'),
            ]);
        }

        return $count;
    }

    /**
     * Kept images (only ids that really are this product's) plus new uploads. A request
     * that says nothing about images leaves the stored ones as they are.
     */
    private function imageCountAfterSave(Request $request, ?Product $product): int
    {
        $new = count((array) ($request->file('images') ?? []));

        if (! $product) {
            return $new;
        }

        if (! $this->touchesImages($request)) {
            return $product->images()->count();
        }

        return $product->images()->whereIn('id', $this->keptImageIds($request))->count() + $new;
    }

    /**
     * The form always sends `kept_image_ids_present` with its survivors, so removing
     * every photo (an empty list) is told apart from a client that sends no list.
     */
    private function touchesImages(Request $request): bool
    {
        return $request->has('kept_image_ids') || $request->boolean('kept_image_ids_present') || $request->hasFile('images');
    }

    /** @return list<int> */
    private function keptImageIds(Request $request): array
    {
        return array_values(array_map('intval', array_filter((array) $request->input('kept_image_ids', []), 'is_scalar')));
    }

    /**
     * Category-card document files the product's stored values point at.
     *
     * @return list<string>
     */
    private function documentPaths(Product $product): array
    {
        return ProductAttributeValue::query()
            ->where('product_id', $product->id)
            ->where('value_text', 'like', 'product-docs/%')
            ->pluck('value_text')
            ->unique()
            ->values()
            ->all();
    }

    /** Delete document files no product value refers to any more. */
    private function deleteUnusedDocuments(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            if (! is_string($path) || ! str_starts_with($path, 'product-docs/') || str_contains($path, '..')) {
                continue;
            }

            if (ProductAttributeValue::query()->where('value_text', $path)->doesntExist()) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /** A query parameter as a trimmed string; an array-shaped one (`?q[]=x`) is ''. */
    private function queryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * The Özəlliklər textarea → the `features` JSON list. Blank lines are dropped
     * and an empty box stores null, which is what makes the product page fall back
     * to the marketplace-wide default bullets.
     *
     * @return list<string>|null
     */
    private function featureLines(?string $raw): ?array
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/', (string) $raw) ?: []),
            fn ($line) => $line !== '',
        ));

        return $lines === [] ? null : array_slice($lines, 0, 15);
    }

    /**
     * Brand for the product: an existing id from the combobox, or the typed name
     * of a brand that is not in the list yet. New names are matched against
     * existing brands by slug first (so "KALE" and "Kale" don't create duplicates)
     * and only then created — active, but NOT shown in catalog filters until an
     * admin opts them in (show_in_filters stays false, as in Filament's default).
     */
    private function resolveBrandId(array $validated): ?int
    {
        if (! empty($validated['brand_id'])) {
            return (int) $validated['brand_id'];
        }

        $name = trim((string) ($validated['new_brand'] ?? ''));
        if ($name === '') {
            return null;
        }

        $base = Str::slug($name) ?: 'brand-'.substr(md5(mb_strtolower($name)), 0, 8);

        if ($existing = Brand::where('slug', $base)->first()) {
            return $existing->id;
        }

        // Brand names are proper nouns — store the same value for every locale so
        // the brand renders in az/ru/en (matches how translatable JSON is queried).
        $brand = Brand::create([
            'name' => ['az' => $name, 'ru' => $name, 'en' => $name],
            'slug' => $base,
            'sort_order' => 0,
            'is_active' => true,
            'show_in_filters' => false,
        ]);

        return $brand->id;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $i = 1;

        while (Product::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function syncImages(Request $request, Product $product): void
    {
        // Remove images the seller deleted in the form (kept_image_ids = survivors; an
        // empty list with the `kept_image_ids_present` marker removes them all).
        if ($this->touchesImages($request)) {
            $kept = $this->keptImageIds($request);

            foreach ($product->images()->whereNotIn('id', $kept)->get() as $stale) {
                if ($stale->path && ! str_starts_with($stale->path, 'assets/')) {
                    Storage::disk('public')->delete($stale->path);
                }
                $stale->delete();
            }
        }

        if ($request->hasFile('images')) {
            $sort = ($product->images()->max('sort_order') ?? -1) + 1;

            foreach ($request->file('images') as $file) {
                ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $file->store('products', 'public'),
                    'is_main' => false,
                    'sort_order' => $sort++,
                ]);
            }
        }

        // Guarantee exactly one main image.
        if ($product->images()->count() > 0 && $product->images()->where('is_main', true)->doesntExist()) {
            $product->images()->orderBy('sort_order')->first()->update(['is_main' => true]);
        }
    }

    private function authorizeProduct(Request $request, Product $product): void
    {
        abort_unless($product->user_id === $request->user()->id, 403);
    }
}
