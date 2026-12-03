<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpecialistService extends Model
{
    /**
     * Price units of a service (TZ Mütəxəssislər 30.11.2026 §2): the trades' m² / xətti metr
     * / saat / ədəd, plus ay (author's supervision), layihə and xidmət (a fixed price) for
     * architects, designers and building companies. The label is
     * `specialist-cabinet-services.units.<key>` («₼/m²»).
     */
    public const UNITS = ['sqm', 'linear', 'hour', 'piece', 'month', 'project', 'service'];

    /** Azerbaijani names for the admin panel. */
    public const UNIT_NAMES = [
        'sqm' => 'm²',
        'linear' => 'xətti metr',
        'hour' => 'saat',
        'piece' => 'ədəd',
        'month' => 'ay',
        'project' => 'layihə',
        'service' => 'xidmət (sabit qiymət)',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function specialistProfile(): BelongsTo
    {
        return $this->belongsTo(SpecialistProfile::class);
    }

    /** «₼/m²», «₼/ay» … in the current language; a unit we do not know shows as «₼». */
    public static function unitLabel(?string $unit): string
    {
        return $unit !== null && in_array($unit, self::UNITS, true)
            ? (string) t('specialist-cabinet-services.units.'.$unit)
            : (string) t('sell.form.currency');
    }

    /** «≈ 400 ₼/ay», or null without a price. */
    public function priceLabel(): ?string
    {
        return $this->price ? '≈ '.number_format((float) $this->price, 0).' '.self::unitLabel($this->unit) : null;
    }
}
