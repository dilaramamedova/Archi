<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

class SubCategory extends Model
{
    use HasTranslations;

    protected $guarded = ['id'];

    public array $translatable = ['name', 'description', 'short_description'];

    protected $casts = [
        'is_active' => 'boolean',
        // Category product card (docs/product-cards.md).
        'card_enabled' => 'boolean',
        'card_settings' => 'array',
    ];

    protected static function booted(): void
    {
        // A product's group (category_id) is its class's group: moving the class to
        // another group in the admin moves its products with it.
        static::updated(function (SubCategory $class): void {
            if ($class->wasChanged('category_id') && $class->category_id) {
                Product::query()->where('sub_category_id', $class->id)->update(['category_id' => $class->category_id]);
            }
        });
    }

    /**
     * Where a switched-off class's old links go (TZ «Kataloq — yekun» §5): a class
     * (`card_settings.merged_into`, its products move there too) or a group
     * (`card_settings.redirect_group`, links only). Null: the nearest live parent.
     *
     * @return array{type: 'class'|'group', slug: string}|null
     */
    public function redirectTarget(): ?array
    {
        $settings = $this->card_settings ?? [];

        return match (true) {
            is_string($settings['merged_into'] ?? null) => ['type' => 'class', 'slug' => $settings['merged_into']],
            is_string($settings['redirect_group'] ?? null) => ['type' => 'group', 'slug' => $settings['redirect_group']],
            default => null,
        };
    }

    /** Set (or clear) the redirect target; the rest of the card settings stays. */
    public function setRedirectTarget(?string $type, ?string $slug): void
    {
        $settings = $this->card_settings ?? [];
        unset($settings['merged_into'], $settings['redirect_group']);
        if ($slug !== null && $slug !== '') {
            $settings[$type === 'group' ? 'redirect_group' : 'merged_into'] = $slug;
        }
        $this->card_settings = $settings === [] ? null : $settings;
    }

    /**
     * A switched-off class with a class target hands its products over (§5: «məhsullar
     * avtomatik köçsün»). Returns how many moved.
     */
    public function moveProductsToRedirectTarget(): int
    {
        $target = $this->redirectTarget();
        if ($this->is_active || ($target['type'] ?? null) !== 'class') {
            return 0;
        }
        $into = self::query()->where('slug', $target['slug'])->where('is_active', true)->first();
        if (! $into || $into->id === $this->id) {
            return 0;
        }

        return Product::query()->where('sub_category_id', $this->id)
            ->update(['sub_category_id' => $into->id, 'category_id' => $into->category_id]);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** «Tamamlayıcı siniflər» — what a buyer of this class also needs (required first). */
    public function complements(): HasMany
    {
        return $this->hasMany(SubCategoryComplement::class)
            ->orderByRaw("kind = 'required' desc")
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** The trade that installs this class («Usta ixtisası»); null hides the specialists block. */
    public function specialistSpecialty(): BelongsTo
    {
        return $this->belongsTo(SpecialistSpecialty::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * The class form definition: attributes this product class carries,
     * with per-class settings (required/filterable/priority/unit) on the pivot.
     */
    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, 'attribute_sub_category')
            ->using(SubCategoryAttribute::class)
            ->withPivot(['is_required', 'is_filterable', 'filter_priority', 'unit', 'sort_order', 'hint', 'presets', 'visible_when', 'rules', 'maps_to'])
            ->withTimestamps()
            ->orderBy('attribute_sub_category.sort_order');
    }

    public function applications(): BelongsToMany
    {
        return $this->belongsToMany(Application::class, 'sub_category_applications')->withTimestamps();
    }

    public function synonyms(): HasMany
    {
        return $this->hasMany(SearchSynonym::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order');
    }
}
