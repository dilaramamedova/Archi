<?php

declare(strict_types=1);

namespace App\Http\Controllers\Cabinet;

use App\Enums\PortfolioStatus;
use App\Http\Controllers\Controller;
use App\Models\SpecialistPortfolioItem;
use App\Models\SpecialistProfile;
use App\Models\SpecialistSpecialty;
use App\Support\SpecialistDetails;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

final class SpecialistCabinetController extends Controller
{
    public function profile(Request $request): View
    {
        $profile = $request->user()->specialistProfile;

        // Deactivated specialties are hidden from everyone EXCEPT the master
        // already assigned to one — otherwise the select would silently fall
        // back to its first option and rewrite their trade on the next save.
        $specialtyRows = SpecialistSpecialty::query()
            ->where(fn ($q) => $q->where('is_active', true)
                ->orWhere('id', $profile?->specialist_specialty_id))
            ->orderBy('sort_order')
            ->get();

        $kind = SpecialistDetails::kindOf($profile);

        return view('pages.specialist-cabinet', [
            'user' => $request->user(),
            'profile' => $profile,
            'specialties' => $specialtyRows->mapWithKeys(fn (SpecialistSpecialty $s): array => [$s->id => $s->name]),
            // Briqadir / Makler block. The map lets specialist-cabinet.js swap the block
            // when the specialty select changes kind, before the page is saved.
            'kind' => $kind,
            'details' => SpecialistDetails::of($profile, $kind),
            'specialtyKinds' => $specialtyRows
                ->filter(fn (SpecialistSpecialty $s): bool => $s->category?->hasDetails() ?? false)
                ->mapWithKeys(fn (SpecialistSpecialty $s): array => [$s->id => $s->category->value]),
            'tradeOptions' => SpecialistDetails::tradeOptions(),
            'dealTypeOptions' => SpecialistDetails::dealTypeOptions(),
            'propertyTypeOptions' => SpecialistDetails::propertyTypeOptions(),
            'furnitureTypeOptions' => SpecialistDetails::furnitureTypeOptions(),
        ]);
    }

    public function portfolio(Request $request): View
    {
        $profile = $request->user()->specialistProfile;

        return view('pages.specialist-cabinet-portfolio', [
            'profile' => $profile,
            'portfolioItems' => $profile?->portfolioItems()->orderBy('sort_order')->get() ?? collect(),
            'maxPortfolio' => 30,
        ]);
    }

    public function services(Request $request): View
    {
        $profile = $request->user()->specialistProfile;

        return view('pages.specialist-cabinet-services', [
            'profile' => $profile,
            'services' => $profile?->services()->orderBy('sort_order')->get() ?? collect(),
        ]);
    }

    public function schedule(Request $request): View
    {
        $profile = $request->user()->specialistProfile;

        return view('pages.specialist-cabinet-schedule', [
            'profile' => $profile,
            'schedules' => $profile?->schedules()->orderBy('day_of_week')->get() ?? collect(),
        ]);
    }

    public function updatePortfolio(Request $request): JsonResponse
    {
        if (is_string($request->input('items'))) {
            $request->merge(['items' => json_decode($request->input('items'), true)]);
        }

        $validated = $request->validate([
            'items' => ['present', 'array', 'max:30'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.title' => ['nullable', 'string', 'max:120'],
            'items.*.file_index' => ['nullable', 'integer', 'min:0'],
            'images' => ['nullable', 'array', 'max:30'],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ]);

        $profile = $this->profileFor($request);

        // Everything that can fail is checked BEFORE anything is deleted: a stale id from a
        // second tab, or a new tile without its file, used to fail half-way through, after
        // the removed tiles' files were already gone from disk — the rollback restored their
        // rows and the profile was left with broken images.
        $existingIds = collect($validated['items'])->pluck('id')->filter()->map(fn ($id): int => (int) $id)->values();
        $ownedItems = $profile->portfolioItems()->whereKey($existingIds)->get()->keyBy('id');
        abort_if($ownedItems->count() !== $existingIds->unique()->count(), 404);

        foreach ($validated['items'] as $itemData) {
            if (empty($itemData['id'])) {
                $fileIndex = $itemData['file_index'] ?? null;
                abort_unless($fileIndex !== null && $request->file("images.{$fileIndex}"), 422, t('specialist-cabinet-portfolio.msg.image_missing'));
            }
        }

        $storedPaths = [];

        try {
            $removedPaths = DB::transaction(function () use ($profile, $validated, $request, $existingIds, $ownedItems, &$storedPaths): array {
                $removed = $profile->portfolioItems()->whereNotIn('id', $existingIds)->get();
                $removed->each(fn (SpecialistPortfolioItem $item) => $item->delete());

                foreach ($validated['items'] as $sortOrder => $itemData) {
                    $attributes = [
                        'title' => $itemData['title'] ?? null,
                        'sort_order' => $sortOrder,
                        'is_cover' => $sortOrder === 0,
                    ];

                    if (! empty($itemData['id'])) {
                        $item = $ownedItems->get((int) $itemData['id']);
                        // A new caption on an approved photo goes back to moderation:
                        // approval covered the text too, and it is public immediately.
                        if ($item->status === PortfolioStatus::Approved && (string) $item->title !== (string) $attributes['title']) {
                            $attributes['status'] = PortfolioStatus::Pending;
                        }
                        $item->update($attributes);

                        continue;
                    }

                    $path = $request->file("images.{$itemData['file_index']}")->store('specialists/portfolio', 'public');
                    $storedPaths[] = $path;

                    $profile->portfolioItems()->create([
                        ...$attributes,
                        'image_path' => $path,
                        'status' => PortfolioStatus::Pending,
                    ]);
                }

                return $removed->pluck('image_path')->all();
            });
        } catch (\Throwable $e) {
            // The rows of this request's uploads were rolled back; their files must go too.
            foreach ($storedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }

        // Only once the rows are really gone — a disk delete cannot be rolled back.
        foreach ($removedPaths as $path) {
            $this->deletePortfolioImage($path);
        }

        return response()->json(['success' => true, 'message' => t('specialist-cabinet-portfolio.msg.saved')]);
    }

    public function updateServices(Request $request): JsonResponse
    {
        // Masters type prices the way they read them: «1 500», «1,500», «8,50».
        if (is_array($request->input('services'))) {
            $request->merge(['services' => array_map(
                fn (mixed $row): mixed => is_array($row) && array_key_exists('price', $row)
                    ? [...$row, 'price' => self::normalizePrice($row['price'])]
                    : $row,
                $request->input('services'),
            )]);
        }

        $validated = $request->validate([
            'services' => ['present', 'array', 'max:30'],
            'services.*.id' => ['nullable', 'integer'],
            'services.*.name' => ['required', 'string', 'max:150'],
            'services.*.description' => ['nullable', 'string', 'max:255'],
            'services.*.price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'services.*.unit' => ['required', Rule::in(\App\Models\SpecialistService::UNITS)],
            'services.*.is_active' => ['required', 'boolean'],
        ]);

        $profile = $this->profileFor($request);

        DB::transaction(function () use ($profile, $validated): void {
            $ids = collect($validated['services'])->pluck('id')->filter()->map(fn ($id): int => (int) $id);
            $profile->services()->whereNotIn('id', $ids)->delete();

            foreach ($validated['services'] as $sortOrder => $serviceData) {
                $id = Arr::pull($serviceData, 'id');
                $serviceData['sort_order'] = $sortOrder;

                if ($id) {
                    $profile->services()->whereKey($id)->firstOrFail()->update($serviceData);
                } else {
                    $profile->services()->create($serviceData);
                }
            }
        });

        return response()->json(['success' => true, 'message' => t('specialist-cabinet-services.msg.saved')]);
    }

    public function updateSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['required', 'array', 'size:7'],
            'days.*.day_of_week' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.is_day_off' => ['required', 'boolean'],
            'days.*.start_time' => ['nullable', 'date_format:H:i'],
            'days.*.end_time' => ['nullable', 'date_format:H:i'],
            'available_slots' => ['required', 'integer', 'between:0,20'],
            'is_on_vacation' => ['required', 'boolean'],
        ]);

        // validated() omits a key that was absent rather than null, so a crafted request
        // without start_time/end_time was an «Undefined array key» 500.
        $validated['days'] = array_map(fn (array $day): array => [
            ...$day,
            'start_time' => $day['start_time'] ?? null,
            'end_time' => $day['end_time'] ?? null,
        ], $validated['days']);

        foreach ($validated['days'] as $day) {
            if (! $day['is_day_off'] && ($day['start_time'] === null || $day['end_time'] === null || $day['end_time'] <= $day['start_time'])) {
                return response()->json(['message' => t('specialist-cabinet-schedule.msg.end_after_start')], 422);
            }
        }

        $profile = $this->profileFor($request);

        DB::transaction(function () use ($profile, $validated): void {
            $profile->update(Arr::only($validated, ['available_slots', 'is_on_vacation']));

            foreach ($validated['days'] as $day) {
                $profile->schedules()->updateOrCreate(
                    ['day_of_week' => $day['day_of_week']],
                    [
                        'is_day_off' => $day['is_day_off'],
                        'start_time' => $day['is_day_off'] ? null : $day['start_time'],
                        'end_time' => $day['is_day_off'] ? null : $day['end_time'],
                    ],
                );
            }
        });

        return response()->json(['success' => true, 'message' => t('specialist-cabinet-schedule.msg.saved')]);
    }

    private function profileFor(Request $request): SpecialistProfile
    {
        $profile = $request->user()->specialistProfile()->firstOrCreate();
        $profile->adoptAccountPhone();

        return $profile;
    }

    /**
     * «1 500» / «1,500» → 1500, «8,50» → 8.50. A comma followed by exactly three digits
     * (and more groups like it) is a thousands separator; any other single comma is the
     * decimal one. Anything still not numeric is left for the `numeric` rule to reject.
     */
    private static function normalizePrice(mixed $price): mixed
    {
        if (! is_string($price)) {
            return $price;
        }

        $price = preg_replace('/[\s\x{00A0}\x{202F}₼]+/u', '', $price) ?? $price;

        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $price)) {
            return str_replace(',', '', $price);
        }

        if (substr_count($price, ',') === 1 && ! str_contains($price, '.')) {
            return str_replace(',', '.', $price);
        }

        return $price === '' ? null : $price;
    }

    private function deletePortfolioImage(string $path): void
    {
        if (! str_starts_with($path, 'assets/') && ! str_starts_with($path, '/assets/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
