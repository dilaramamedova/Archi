<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SpecialistCategory;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\SpecialistProfile;
use App\Models\SpecialistService;
use App\Models\SpecialistSpecialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TZ «Mütəxəssislər» (30.11.2026): service units, the card price with its unit, experience
 * chips that do not overlap, «Top» per kind, a title and a breadcrumb level per kind, no
 * weekly slots for an agent or a company, the empty section's CTA to the right card.
 */
class SpecialistsTzTest extends TestCase
{
    use RefreshDatabase;

    private function specialist(SpecialistCategory $category, array $profile = [], array $services = []): SpecialistProfile
    {
        $specialty = SpecialistSpecialty::query()->firstOrCreate(['slug' => 'x-'.$category->value], [
            'name' => ['az' => $category->singularLabel()], 'category' => $category, 'is_active' => true, 'sort_order' => 1,
        ]);
        $user = User::factory()->create(['role' => UserRole::Master, 'status' => UserStatus::Active]);
        $specialist = SpecialistProfile::query()->updateOrCreate(['user_id' => $user->id], $profile + [
            'specialist_specialty_id' => $specialty->id, 'craft' => $category->singularLabel(), 'city' => 'Bakı',
            'phone' => '+994501234567', 'about' => 'Haqqında',
        ]);
        foreach ($services as [$price, $unit]) {
            $specialist->services()->create(['name' => 'Xidmət '.$unit, 'price' => $price, 'unit' => $unit, 'is_active' => true]);
        }

        return $specialist;
    }

    public function test_service_units_and_the_card_price_carry_the_unit(): void
    {
        $this->assertSame(['sqm', 'linear', 'hour', 'piece', 'month', 'project', 'service'], SpecialistService::UNITS);
        $this->assertSame('xətti metr', SpecialistService::UNIT_NAMES['linear']);

        $architect = $this->specialist(SpecialistCategory::Architect, [], [[400, 'month'], [1500, 'project']]);
        $this->assertSame('≈ 400 ₼/ay', $architect->services()->where('unit', 'month')->first()->priceLabel());

        $this->get(route('specialists'))->assertOk()->assertSee('≈ 400 ₼/ay');
        $this->get(route('specialist.show', $architect))->assertOk()->assertSee('≈ 400 ₼/ay')->assertSee('≈ 1,500 ₼/layihə');
    }

    public function test_experience_chips_do_not_overlap(): void
    {
        $five = $this->specialist(SpecialistCategory::Master, ['experience_years' => 5], [[10, 'sqm']]);

        $page = $this->get(route('specialists'))->assertOk();
        $page->assertSee('data-min="3" data-max="4"', false)->assertSee('data-min="5" data-max="9"', false)->assertDontSee('data-max="5"', false);

        $this->assertNotContains($five->id, $this->get(route('specialists', ['min_years' => 3, 'max_years' => 4]))->viewData('specialists')->pluck('id')->all());
        $this->assertContains($five->id, $this->get(route('specialists', ['min_years' => 5, 'max_years' => 9]))->viewData('specialists')->pluck('id')->all());
    }

    public function test_kind_badges_titles_breadcrumbs_and_slots(): void
    {
        $company = $this->specialist(SpecialistCategory::Company, ['is_featured' => true, 'available_slots' => 3], [[10, 'service']]);
        $architect = $this->specialist(SpecialistCategory::Architect, ['is_featured' => true], [[10, 'project']]);
        $master = $this->specialist(SpecialistCategory::Master, ['is_featured' => true, 'available_slots' => 3], [[10, 'sqm']]);

        $list = $this->get(route('specialists'))->assertOk();
        $list->assertSee('Top şirkət')->assertSee('Top mütəxəssis')->assertSee('Top usta');

        $this->get(route('specialists', ['type' => 'architect']))->assertOk()->assertSee('<title>Memarlar — ARCHİ</title>', false);

        $this->get(route('specialist.show', $architect))->assertOk()
            ->assertSee('href="'.e(route('specialists', ['type' => 'architect'])).'"', false)->assertSee('Memarlar');

        // An agent or a company is not booked by the week; a craftsman is.
        $this->assertFalse($company->fresh()->load('specialty')->showsWeeklySlots());
        $this->assertTrue($master->fresh()->load('specialty')->showsWeeklySlots());
    }

    public function test_an_empty_section_sends_a_foreman_to_the_foreman_card(): void
    {
        $this->specialist(SpecialistCategory::Master, [], [[10, 'sqm']]);
        SpecialistSpecialty::query()->firstOrCreate(['slug' => 'briqadir'], [
            'name' => ['az' => 'Briqadir'], 'category' => SpecialistCategory::Foreman, 'is_active' => true, 'sort_order' => 2,
        ]);

        $this->get(route('specialists'))->assertOk()
            ->assertSee('href="'.e(route('register', ['role' => 'foreman'])).'"', false);
    }
}
