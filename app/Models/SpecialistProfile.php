<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SpecialistProfile extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (SpecialistProfile $profile): void {
            if ($profile->specialist_specialty_id) {
                // craft stays a denormalized snapshot of the Azerbaijani name.
                $profile->craft = SpecialistSpecialty::query()
                    ->find($profile->specialist_specialty_id)
                    ?->getTranslation('name', 'az', false) ?: $profile->craft;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'skills' => 'array',
            // Kind-specific block (Briqadir crew / Makler agency) — shape owned by
            // App\Support\SpecialistDetails, null for every other specialist.
            'details' => 'array',
            'is_on_vacation' => 'boolean',
            'is_featured' => 'boolean',
            'is_verified' => 'boolean',
            'show_on_homepage' => 'boolean',
            'rating_avg' => 'float',
            'reviews_count' => 'integer',
        ];
    }

    /**
     * Profiles complete enough to be offered in the public directory and in search.
     *
     * Account approval used to be the de facto publication gate: a master waited in
     * `UserStatus::Pending` until an admin let them in, and by then they had usually
     * filled the profile in. Registration is approved automatically now, so without
     * this scope a master who signed up ten seconds ago would be listed next to a
     * professional with a portfolio — no avatar, no description, no price, nothing a
     * visitor could act on. The onboarding page has always promised exactly this
     * behaviour ("tamamla, axtarışda görünsün"); the scope makes the promise true.
     *
     * The bar is deliberately low and is about usefulness, not quality: a way to make
     * contact, and a word about the work. It is NOT moderation — nobody approves a
     * profile, the master clears it themselves by filling the form, and their own
     * profile URL keeps working the whole time so they can preview and share it.
     *
     * Applied to the automatic listings only — the directory and search. The homepage
     * row is not gated on purpose: it needs both `is_featured` and `show_on_homepage`,
     * which are two explicit admin choices, and an editor who picks somebody has
     * already made the judgement this scope exists to make on their behalf.
     */
    public function scopeListable(Builder $query): Builder
    {
        return $query
            ->where(fn (Builder $q) => $q->whereNotNull('phone')->where('phone', '!=', '')
                ->orWhere(fn (Builder $w) => $w->whereNotNull('whatsapp')->where('whatsapp', '!=', '')))
            ->where(fn (Builder $q) => $q->whereNotNull('about')->where('about', '!=', '')
                ->orWhereHas('services', fn (Builder $s) => $s->where('is_active', true)));
    }

    /**
     * Copy the account phone into the contact phone when the profile has no way of
     * contact yet. Registration only stores users.phone, the cabinet form pre-fills it and
     * the phone API already falls back to it — so a master who filled every onboarding
     * step but never pressed Save on the main tab believed the number was on the profile,
     * while scopeListable (which reads only the profile columns) kept them out of the
     * directory. Called when the master saves the portfolio / services / schedule tab.
     * It publishes nothing new: the phone API already hands this number out when the
     * profile has none.
     */
    public function adoptAccountPhone(): void
    {
        if (filled($this->phone) || filled($this->whatsapp)) {
            return;
        }

        $accountPhone = \App\Support\Phone::normalize($this->user?->phone);

        if ($accountPhone !== null) {
            $this->update(['phone' => $accountPhone]);
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(SpecialistSpecialty::class, 'specialist_specialty_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(SpecialistService::class)->orderBy('sort_order');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(SpecialistSchedule::class)->orderBy('day_of_week');
    }

    public function portfolioItems(): HasMany
    {
        return $this->hasMany(SpecialistPortfolioItem::class)->orderBy('sort_order');
    }

    public function approvedPortfolioItems(): HasMany
    {
        return $this->portfolioItems()->approved();
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    /**
     * Display label for the trade. The specialty relation is the source of
     * truth; translate_craft() only rescues legacy rows that never got one.
     */
    public function getCraftLabelAttribute(): ?string
    {
        return $this->specialty?->name ?: translate_craft($this->craft);
    }

    /**
     * Denormalized — see App\Observers\ReviewObserver. Previously an AVG() and
     * a COUNT() query per specialist, which the specialists grid paid once per
     * card. The count keeps an accessor so the camelCase `$s->reviewsCount`
     * form the views use still resolves.
     */
    /**
     * The featured badge in the words of the profile's kind (TZ Mütəxəssislər 30.11.2026 §5):
     * «Top usta» for a craftsman or a crew, «Top şirkət» for a company, «Top mütəxəssis» for
     * an architect, a designer or an agent.
     */
    public function topBadgeLabel(): string
    {
        return match ($this->specialty?->category) {
            \App\Enums\SpecialistCategory::Company, \App\Enums\SpecialistCategory::FurnitureCompany => (string) t('specialists.card.badge_top_company'),
            \App\Enums\SpecialistCategory::Architect, \App\Enums\SpecialistCategory::Designer, \App\Enums\SpecialistCategory::Realtor => (string) t('specialists.card.badge_top_specialist'),
            default => (string) t('specialists.card.badge_top'),
        };
    }

    /**
     * «Bu həftə N boş yer» is a booking slot of someone who comes to do the job; an agent
     * or a company is not booked by the week (TZ Mütəxəssislər 30.11.2026 §6).
     */
    public function showsWeeklySlots(): bool
    {
        return ! in_array($this->specialty?->category, [\App\Enums\SpecialistCategory::Company, \App\Enums\SpecialistCategory::FurnitureCompany, \App\Enums\SpecialistCategory::Realtor], true);
    }

    public function getAverageRatingAttribute(): float
    {
        return round((float) $this->rating_avg, 1);
    }

    public function getReviewsCountAttribute(): int
    {
        return (int) ($this->attributes['reviews_count'] ?? 0);
    }
}
