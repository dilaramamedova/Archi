<?php

namespace App\Models;

use App\Observers\ProductObserver;
use App\Services\SearchService;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Translatable\HasTranslations;

#[ObservedBy(ProductObserver::class)]
class Product extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    public array $translatable = ['name', 'description', 'features_text'];

    protected $casts = [
        'price' => 'decimal:2',
        'old_price' => 'decimal:2',
        // Packaging and logistics data the renovation calculator bills by.
        'package_size' => 'decimal:4',
        'weight_kg' => 'decimal:3',
        'volume_m3' => 'decimal:4',
        'rejected_at' => 'datetime',
        'is_visible' => 'boolean',
        'is_approved' => 'boolean',
        'is_featured' => 'boolean',
        'is_sale' => 'boolean',
        'show_on_homepage' => 'boolean',
        'free_delivery' => 'boolean',
        'return_14_days' => 'boolean',
        'rating_avg' => 'float',
        'reviews_count' => 'integer',
        'specifications' => 'array',
        'features' => 'array',
        'frequently_bought_together' => 'array',
        'accessories' => 'array',
        // Category product card (docs/product-cards.md).
        'is_unbranded' => 'boolean',
        'quote_only' => 'boolean',
        'sale_factor' => 'decimal:6',
        'lead_time_days' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function mainImage(): HasMany
    {
        return $this->hasMany(ProductImage::class)->where('is_main', true);
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    public function subCategory(): BelongsTo
    {
        return $this->belongsTo(SubCategory::class);
    }

    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(ProductBadge::class, 'badge_product');
    }

    public function accessoryProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_accessory', 'product_id', 'accessory_id');
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * Structured EAV values (catalog classifier). The legacy flat `specifications`
     * json column stays untouched — new products fill these instead.
     */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    public function applications(): BelongsToMany
    {
        return $this->belongsToMany(Application::class, 'product_applications')->withTimestamps();
    }

    /**
     * The typed laminate card (TZ «Ламинат»). Only products of the laminate class
     * have one; every other class keeps using attributeValues.
     */
    public function laminateSpec(): HasOne
    {
        return $this->hasOne(LaminateSpec::class);
    }

    /**
     * Shown to buyers: the seller's own switch, and a seller whose account is active — a
     * blocked, rejected or deactivated seller's products leave every listing and the
     * product page (pre-launch QA 16.12.2026).
     */
    public function scopeVisible($query)
    {
        return $query->where($query->qualifyColumn('is_visible'), true)->fromActiveSeller();
    }

    /** Products without an owner (seeded / admin-made) stay; an owner must be active. */
    public function scopeFromActiveSeller($query)
    {
        $column = $query->qualifyColumn('user_id');

        return $query->where(fn ($q) => $q->whereNull($column)
            ->orWhereIn($column, User::query()->select('id')->where('status', \App\Enums\UserStatus::Active)));
    }

    public function scopeApproved($query)
    {
        return $query->where('is_approved', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeSale($query)
    {
        return $query->where('is_sale', true);
    }

    public function scopeOnSale($query)
    {
        return $query->whereNotNull('old_price')->whereColumn('old_price', '>', 'price');
    }

    public function scopeInStock($query)
    {
        return $query->where('stock', '>', 0);
    }

    /**
     * A product may only be bought when it is published in the catalog.
     */
    public function isOrderable(): bool
    {
        return (bool) $this->is_approved && (bool) $this->is_visible
            && ! $this->quote_only && $this->availability !== self::UNAVAILABLE
            && ($this->user_id === null || $this->user?->status === \App\Enums\UserStatus::Active);
    }

    public const IN_STOCK = 'in_stock';

    public const ON_ORDER = 'on_order';

    public const UNAVAILABLE = 'unavailable';

    public const AVAILABILITIES = [self::IN_STOCK, self::ON_ORDER, self::UNAVAILABLE];

    /**
     * What one unit in the cart costs. The price is kept the way the seller typed it
     * (AZN/m² for flooring); a card class sells whole packs, running metres of a roll
     * or whole boards, and sale_factor is how much of the priced unit one of those is.
     */
    public function salePrice(?float $price = null): float
    {
        $price ??= (float) $this->price;
        $factor = $this->sale_factor !== null ? (float) $this->sale_factor : 1.0;

        return round($price * $factor, 2);
    }

    /**
     * The price as a card shows it: «28.00 ₼ / m²», «45.00 ₼ / rulon», or «Qiymət sorğu
     * ilə» for a custom size priced on request. The unit is the one the price is in.
     */
    public function priceLabel(): string
    {
        if ($this->quote_only) {
            return self::label('product-card.price_on_request', 'Qiymət sorğu ilə');
        }

        return $this->money((float) $this->price);
    }

    /** The previous price in the same unit, when it is a real discount. */
    public function oldPriceLabel(): ?string
    {
        return $this->hasDiscount() ? $this->money((float) $this->old_price) : null;
    }

    /** «-16%», computed from the two prices — the stored discount_percent can be stale. */
    public function discountLabel(): ?string
    {
        return $this->hasDiscount() ? '-'.(int) round((1 - $this->price / $this->old_price) * 100).'%' : null;
    }

    public function hasDiscount(): bool
    {
        return ! $this->quote_only && $this->old_price !== null && (float) $this->old_price > (float) $this->price && (float) $this->price > 0;
    }

    /**
     * The stock badge: in stock, made to order, on request or out of stock. A made-
     * to-order product has no stock count and is still buyable.
     */
    public function stockBadge(): string
    {
        return match (true) {
            (bool) $this->quote_only => self::label('product-card.badge_on_request', 'Sorğu ilə'),
            $this->availability === self::UNAVAILABLE => (string) t('common.badge_out_of_stock'),
            $this->isMadeToOrder() => self::label('product-card.badge_on_order', 'Sifarişlə'),
            (int) $this->stock > 0 => (string) t('common.badge_in_stock'),
            default => (string) t('common.badge_out_of_stock'),
        };
    }

    /** What one cart unit is called: «paket», «rulon», «ədəd», «m²». */
    public function saleUnitLabel(): string
    {
        $unit = $this->saleUnit();

        return $unit ? mb_strtolower(self::label('business-product-edit.pricing.units.'.$unit, $unit)) : '';
    }

    /** A translation, or the literal while the key is not seeded yet. */
    private static function label(string $key, string $fallback): string
    {
        $value = t($key);

        return is_string($value) && $value !== $key ? $value : $fallback;
    }

    private function money(float $amount): string
    {
        $unit = $this->unit ? mb_strtolower(self::label('business-product-edit.pricing.units.'.$this->unit, $this->unit)) : '';

        return number_format($amount, 2, '.', '').' ₼'.($unit !== '' ? ' / '.$unit : '');
    }

    /** Unit key of what the cart counts: the sold unit for card products, else the price unit. */
    public function saleUnit(): ?string
    {
        return $this->sale_unit ?: $this->unit;
    }

    /**
     * Made to order: stock does not cap the quantity — the seller ships after
     * lead_time_days instead.
     */
    public function isMadeToOrder(): bool
    {
        return $this->availability === self::ON_ORDER;
    }

    /**
     * Books a sold quantity against the stock. The caller is expected to hold a
     * lockForUpdate() row inside a transaction, otherwise concurrent orders may oversell.
     */
    public function applySale(int $quantity): void
    {
        $this->stock = max(0, (int) $this->stock - $quantity);
        $this->sold_count = (int) $this->sold_count + $quantity;
        $this->save();
    }

    /**
     * Search products using synonym expansion and multi-locale matching.
     * Searches the raw JSON columns so all locale values (az, ru, en) are checked.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        return SearchService::buildProductQuery($query, $term);
    }

    public function scopePopular($query)
    {
        return $query->orderByDesc('views_count');
    }

    public function scopePendingReview($query)
    {
        return $query->where('is_approved', false)->whereNull('rejected_at');
    }

    public function scopeRejected($query)
    {
        return $query->where('is_approved', false)->whereNotNull('rejected_at');
    }

    /**
     * Moderation state derived from is_approved + rejected_at:
     * 'approved' — published (visible in catalog when is_visible),
     * 'rejected' — declined by admin (rejection_reason shown to the seller),
     * 'pending'  — awaiting admin review.
     */
    public function getModerationStatusAttribute(): string
    {
        if ($this->is_approved) {
            return 'approved';
        }

        return $this->rejected_at ? 'rejected' : 'pending';
    }

    public function getMainImageUrlAttribute(): ?string
    {
        $main = $this->images->firstWhere('is_main', true) ?? $this->images->first();
        if (! $main?->path) {
            return null;
        }

        return storage_url($main->path);
    }

    /**
     * Both read denormalized columns kept current by App\Observers\ReviewObserver.
     * They used to run an AVG() and a COUNT() query each, per product — one
     * round trip per card in every catalog grid.
     *
     * getReviewsCountAttribute looks redundant next to the column of the same
     * name, but it is not: the views address these as `$product->reviewsCount`,
     * and Eloquent resolves that camelCase form through the accessor only.
     * Without it the templates silently read null and every review block
     * disappears.
     */
    public function getAverageRatingAttribute(): float
    {
        return round((float) $this->rating_avg, 1);
    }

    public function getReviewsCountAttribute(): int
    {
        return (int) ($this->attributes['reviews_count'] ?? 0);
    }
}
