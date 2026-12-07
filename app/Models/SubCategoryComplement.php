<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * «Tamamlayıcı sinif»: buyers of `sub_category_id` also need `complement_sub_category_id`
 * (tile → tile adhesive). See App\Services\Complements.
 */
class SubCategoryComplement extends Model
{
    public const REQUIRED = 'required';

    public const RECOMMENDED = 'recommended';

    public const KINDS = [self::REQUIRED => 'Mütləq', self::RECOMMENDED => 'Tövsiyə'];

    protected $guarded = ['id'];

    protected $casts = ['sort_order' => 'integer'];

    public function subCategory(): BelongsTo
    {
        return $this->belongsTo(SubCategory::class);
    }

    public function complement(): BelongsTo
    {
        return $this->belongsTo(SubCategory::class, 'complement_sub_category_id');
    }

    public function norm(): BelongsTo
    {
        return $this->belongsTo(CalculatorMaterialNorm::class, 'calculator_material_norm_id');
    }

    public function isRequired(): bool
    {
        return $this->kind === self::REQUIRED;
    }
}
