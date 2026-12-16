{{--
  Specialist profile (Figma 777:2779, `pp-` prefix). Now driven by the $specialist
  model passed from SpecialistController@show. Falls back to translation strings
  for static labels; dynamic data comes from SpecialistProfile + relations.
--}}
@php
    $user = $specialist->user;
    $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->name;
    $initials = mb_strtoupper(mb_substr($user->first_name ?? $user->name, 0, 1) . mb_substr($user->last_name ?? '', 0, 1));
    $avatarUrl = $specialist->avatar_path ? storage_url($specialist->avatar_path) : '/assets/avatar-placeholder.png';
    $skills = is_array($specialist->skills) ? $specialist->skills : [];
    $portfolioItems = $specialist->approvedPortfolioItems;
    $services = $specialist->services;
    $craft = $specialist->craft_label ?: t('specialist.id.role');
    // The portfolio holds photos, not jobs — label it as portfolio work, never as
    // "completed projects". Dropped entirely until the honest label exists.
    $hasPortfolioLabel = \Illuminate\Support\Facades\Lang::has('specialist.meta.portfolio_label');
    // Pluralised keys (ru has three forms, en two); the plain key is the fallback until
    // the qa_specialists data file is in the database.
    $hasPlural = fn (string $key): bool => \Illuminate\Support\Facades\Lang::has($key);
    $metaParts = collect([
        $specialist->experience_years
            ? ($hasPlural('specialist.meta.experience_plural')
                ? trans_choice('specialist.meta.experience_plural', (int) $specialist->experience_years, ['years' => $specialist->experience_years])
                : t('specialist.meta.experience', ['years' => $specialist->experience_years]))
            : null,
        $portfolioItems->isNotEmpty() && $hasPlural('specialist.meta.portfolio_plural')
            ? trans_choice('specialist.meta.portfolio_plural', $portfolioItems->count(), ['count' => $portfolioItems->count()])
            : null,
        $portfolioItems->isNotEmpty() && ! $hasPlural('specialist.meta.portfolio_plural') && $hasPortfolioLabel
            ? $portfolioItems->count() . ' ' . t('specialist.meta.portfolio_label', ['count' => $portfolioItems->count()])
            : null,
        \App\Enums\City::display($specialist->city),
    ])->filter()->values();
@endphp
<x-layout page="specialist" :title="$fullName . ' — ' . $craft">

<main class="pp">

  {{-- breadcrumb --}}
  {{-- 14px crumbs on desktop, 12px on the mobile comp (Figma 777:3143) --}}
  {{-- Home / Mütəxəssislər / <kind, e.g. Memarlar> / Name (TZ Mütəxəssislər 30.11.2026 §5). --}}
  @php $kindCategory = $specialist->specialty?->category; @endphp
  <x-ui.breadcrumbs class="pp-crumbs text-sm max-[640px]:text-xs" :items="array_values(array_filter([
      ['label' => t('specialist.crumb_home'), 'href' => route('home')],
      ['label' => t('specialist.crumb_specialists'), 'href' => route('specialists')],
      $kindCategory ? ['label' => $kindCategory->label(), 'href' => route('specialists', ['type' => $kindCategory->value])] : null,
      ['label' => $fullName],
  ]))" />

  {{-- header --}}
  <div class="pp-head">
    <div class="pp-head-l">

      {{-- identity --}}
      <div class="pp-id">
        <div class="pp-ava">
          {{-- NB: the legacy class name `ring` collides with Tailwind's ring
               utility, so the circle also picks up a 1px black box-shadow. The
               mobile comp (777:3143) has a clean yellow ring only — kill it at
               <=640. Desktop keeps the existing look on purpose. --}}
          <div class="ring max-[640px]:ring-0"><img src="{{ $avatarUrl }}" alt="{{ $fullName }}"></div>
          @if ($specialist->is_featured)
            <span class="pp-badge"><img src="/assets/icon-crown-gold.svg" alt="">{{ $specialist->topBadgeLabel() }}</span>
          @endif
          {{-- The favourite heart is gone until specialists can really be saved: it only
               toggled its icon and nothing was stored. --}}
        </div>
        <div class="pp-id-r">
          {{-- The chip is back: specialist_profiles.is_verified now exists and is set by
               an admin. It stayed hidden while the only candidate flag was isActive(),
               which is true for every profile the page will render at all and so said
               nothing. .pp-verified has been waiting in specialist.css for it. --}}
          @if ($specialist->is_verified)
            <span class="pp-verified"><img src="/assets/icon-shield-check.svg" alt="">{{ t('specialist.id.verified') }}</span>
          @endif
          <div class="pp-name">
            <div>
              <h1>{{ $fullName }}</h1>
              <p class="role">{{ $craft }}</p>
            </div>
            <div class="pp-rate">
              <span class="pp-stars"><x-ui.stars :rating="$avgRating" icon="/assets/icon-star-amber.svg" /></span>
              <span class="v">{{ $avgRating > 0 ? number_format($avgRating, 1) : '0.0' }}</span>
              <span class="r">({{ $hasPlural('specialist.reviews.count_plural')
                  ? trans_choice('specialist.reviews.count_plural', $reviewsCount, ['count' => $reviewsCount])
                  : $reviewsCount . ' ' . t('specialist.reviews.count_label', ['count' => $reviewsCount]) }})</span>
            </div>
          </div>
          @if ($metaParts->isNotEmpty())
            <p class="pp-meta">
              @foreach ($metaParts as $part)
                @if (! $loop->first)<span class="dot">&middot;</span>@endif
                {{ $part }}
              @endforeach
            </p>
          @endif
        </div>
      </div>

      @if (filled($specialist->about) || count($skills))
      {{-- about --}}
      <section class="pp-about">
        <div class="pp-sechead">
          <x-ui.eyebrow variant="flat" class="pp-eyebrow gap-3 max-[640px]:gap-2" :label="t('specialist.about.eyebrow')" />
          <h2>{{ t('specialist.about.title') }}</h2>
        </div>
        @if (filled($specialist->about))
          <p class="txt">{{ $specialist->about }}</p>
        @endif
        @if (count($skills))
          <div class="pp-tags">
            @foreach ($skills as $skill)
              <span class="pp-tag">{{ $skill }}</span>
            @endforeach
          </div>
        @endif
      </section>
      @endif

    </div>

    {{-- booking --}}
    <aside class="pp-book">
      @if (false)
      <div class="ph">
        <span class="lbl">{{ t('specialist.book.label') }}</span>
        @if ($services->isNotEmpty())
          @php $minPrice = $services->min('price'); @endphp
          <div class="prow"><span class="now">{{ number_format($minPrice, 0) }} {{ t('sell.form.currency') }}</span><span class="sub">{{ t('specialist.book.price_sub') }}</span></div>
        @else
          <div class="prow"><span class="now">{{ t('specialist.book.price') }}</span><span class="sub">{{ t('specialist.book.price_sub') }}</span></div>
        @endif
      </div>
      @endif
      {{-- The number itself never reaches the public HTML: signed-in visitors fetch it
           from the throttled JSON endpoint on click, guests get [data-login] and the
           shared login modal opens instead. --}}
      @php
          $contactAttrs = new \Illuminate\View\ComponentAttributeBag(auth()->check()
              ? ['data-phone-url' => url('/api/specialist/' . $specialist->id . '/phone')]
              : ['data-login' => true]);
      @endphp
      <x-ui.button variant="primary" id="ppContact" :attributes="$contactAttrs"
          data-no-phone="{{ t('specialist.contact_no_phone') }}"
          class="rounded-none px-6 py-4 text-base font-medium duration-200 max-[640px]:rounded-ds max-[640px]:py-[15px] max-[640px]:text-[15px] max-[640px]:font-bold">{{ t('specialist.contact') }}</x-ui.button>
      <a id="ppContactPhone" class="pp-contact-phone" href="#" hidden></a>
      <div class="div"></div>
      <div class="pp-stat"><span class="k">{{ t('specialist.book.member_k') }}</span><span class="v">{{ $specialist->created_at->translatedFormat('M Y') }}</span></div>
      {{-- The weekly hours from the schedule tab, which tells the master customers will
           see them («Müştərilər bu saatlarda …»); they were shown nowhere public. --}}
      @if ($specialist->schedules->isNotEmpty())
        @php $hoursByDay = $specialist->schedules->keyBy('day_of_week'); @endphp
        <div class="pp-hours">
          <p class="pp-hours-h">{{ t('specialist.book.hours_title') }}</p>
          @foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $i => $dayName)
            @php $day = $hoursByDay->get($i + 1); @endphp
            <div class="pp-stat"><span class="k">{{ t('specialist-cabinet-schedule.days.' . $dayName) }}</span><span class="v">{{ ! $day || $day->is_day_off || ! $day->start_time || ! $day->end_time
                ? t('specialist-cabinet-schedule.week.day_off')
                : \Carbon\Carbon::parse($day->start_time)->format('H:i') . '–' . \Carbon\Carbon::parse($day->end_time)->format('H:i') }}</span></div>
          @endforeach
        </div>
      @endif
      @if ($specialist->is_on_vacation)
        <div class="pp-free"><span class="d"></span>{{ t('specialist.book.on_vacation') }}</div>
      @elseif ($specialist->showsWeeklySlots() && $specialist->available_slots > 0 && \Illuminate\Support\Facades\Lang::has('specialist.book.slots_left'))
        <div class="pp-free"><span class="d"></span>{{ t('specialist.book.slots_left', ['count' => $specialist->available_slots]) }}</div>
      @endif
    </aside>
  </div>

  {{-- Briqadir / Makler block (specialist_profiles.details, App\Support\SpecialistDetails).
       Rendered only when the profile has something in it — an empty «Briqada» heading
       would read as "no crew". --}}
  @php
      $kind = \App\Support\SpecialistDetails::kindOf($specialist);
      $details = \App\Support\SpecialistDetails::of($specialist, $kind);
  @endphp
  @if ($kind === \App\Enums\SpecialistCategory::Foreman
      && (($details['crew_size'] ?? 0) > 0 || $details['crew_trades'] !== [] || $details['crew_members'] !== [] || $details['takes_full_projects']))
    @php
        $tradeNames = \App\Models\SpecialistSpecialty::query()
            ->whereIn('id', array_merge($details['crew_trades'], array_filter(array_column($details['crew_members'], 'specialty_id'))))
            ->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->name]);
    @endphp
    <section class="pp-sec pp-kind" data-kind="foreman">
      <div class="pp-sechead">
        <x-ui.eyebrow variant="flat" class="pp-eyebrow gap-3 max-[640px]:gap-2" :label="t('specialist.crew.eyebrow')" />
        <h2>{{ t('specialist.crew.title') }}</h2>
      </div>
      <div class="pp-kind-facts">
        @if (($details['crew_size'] ?? 0) > 0)
          <div class="pp-kind-fact"><span class="k">{{ t('specialist.crew.size_label') }}</span><span class="v">{{ t('specialist.crew.size_value', ['count' => $details['crew_size']]) }}</span></div>
        @endif
        @if ($details['takes_full_projects'])
          <div class="pp-kind-fact"><span class="pp-kind-flag"><img src="/assets/icon-check-green.svg" alt="">{{ t('specialist.crew.full_projects') }}</span></div>
        @endif
      </div>
      @if ($details['crew_trades'] !== [])
        <div class="pp-kind-row">
          <span class="k">{{ t('specialist.crew.trades_label') }}</span>
          <div class="pp-tags">
            @foreach ($details['crew_trades'] as $tradeId)
              @if ($tradeNames->has($tradeId))<span class="pp-tag">{{ $tradeNames[$tradeId] }}</span>@endif
            @endforeach
          </div>
        </div>
      @endif
      @if ($details['crew_members'] !== [])
        <div class="pp-kind-row">
          <span class="k">{{ t('specialist.crew.members_label') }}</span>
          <ul class="pp-crew">
            @foreach ($details['crew_members'] as $member)
              <li class="pp-crew-m">
                <span class="av">{{ mb_strtoupper(mb_substr($member['name'], 0, 1)) }}</span>
                <span class="n">{{ $member['name'] }}</span>
                @php
                    $memberLine = collect([
                        $member['specialty_id'] ? ($tradeNames[$member['specialty_id']] ?? null) : null,
                        $member['experience_years'] !== null
                            ? ($hasPlural('specialist.crew.member_years_plural')
                                ? trans_choice('specialist.crew.member_years_plural', (int) $member['experience_years'], ['years' => $member['experience_years']])
                                : t('specialist.crew.member_years', ['years' => $member['experience_years']]))
                            : null,
                    ])->filter()->implode(' · ');
                @endphp
                <span class="s">{{ $memberLine }}</span>
              </li>
            @endforeach
          </ul>
        </div>
      @endif
    </section>
  @elseif ($kind === \App\Enums\SpecialistCategory::Realtor
      && (filled($details['agency_name']) || $details['deal_types'] !== [] || $details['property_types'] !== [] || filled($details['service_areas']) || filled($details['license_no'])))
    @php
        $dealLabels = \App\Support\SpecialistDetails::dealTypeOptions();
        $propertyLabels = \App\Support\SpecialistDetails::propertyTypeOptions();
    @endphp
    <section class="pp-sec pp-kind" data-kind="realtor">
      <div class="pp-sechead">
        <x-ui.eyebrow variant="flat" class="pp-eyebrow gap-3 max-[640px]:gap-2" :label="t('specialist.realtor.eyebrow')" />
        <h2>{{ t('specialist.realtor.title') }}</h2>
      </div>
      <div class="pp-kind-facts">
        @if (filled($details['agency_name']))
          <div class="pp-kind-fact"><span class="k">{{ t('specialist.realtor.agency') }}</span><span class="v">{{ $details['agency_name'] }}</span></div>
        @endif
        @if (filled($details['license_no']))
          <div class="pp-kind-fact"><span class="k">{{ t('specialist.realtor.license') }}</span><span class="v">{{ $details['license_no'] }}</span></div>
        @endif
      </div>
      @if ($details['deal_types'] !== [])
        <div class="pp-kind-row">
          <span class="k">{{ t('specialist.realtor.deal_types') }}</span>
          <div class="pp-tags">@foreach ($details['deal_types'] as $v)<span class="pp-tag">{{ $dealLabels[$v] ?? $v }}</span>@endforeach</div>
        </div>
      @endif
      @if ($details['property_types'] !== [])
        <div class="pp-kind-row">
          <span class="k">{{ t('specialist.realtor.property_types') }}</span>
          <div class="pp-tags">@foreach ($details['property_types'] as $v)<span class="pp-tag">{{ $propertyLabels[$v] ?? $v }}</span>@endforeach</div>
        </div>
      @endif
      @if (filled($details['service_areas']))
        <div class="pp-kind-row">
          <span class="k">{{ t('specialist.realtor.service_areas') }}</span>
          <p class="txt">{{ $details['service_areas'] }}</p>
        </div>
      @endif
    </section>
  @elseif ($kind === \App\Enums\SpecialistCategory::FurnitureCompany
      && (($details['furniture_types'] ?? []) !== [] || ($details['own_production'] ?? false) || ($details['made_to_order'] ?? false)))
    {{-- «Mebel şirkəti» (TZ Tamamlayıcı məhsullar 04.12.2026 §4): production facts and
         the furniture it makes. The lead time only means something next to «made to
         order», so it is shown there. --}}
    @php
        $furnitureLabels = \App\Support\SpecialistDetails::furnitureTypeOptions();
    @endphp
    <section class="pp-sec pp-kind" data-kind="furniture_company">
      <div class="pp-sechead">
        <x-ui.eyebrow variant="flat" class="pp-eyebrow gap-3 max-[640px]:gap-2" :label="$kind->singularLabel()" />
        <h2>{{ t('specialist.furniture.heading') }}</h2>
      </div>
      <div class="pp-kind-facts">
        @if ($details['own_production'] ?? false)
          <div class="pp-kind-fact"><span class="pp-kind-flag"><img src="/assets/icon-check-green.svg" alt="">{{ t('specialist.furniture.own_production') }}</span></div>
        @endif
        @if ($details['made_to_order'] ?? false)
          <div class="pp-kind-fact">
            <span class="pp-kind-flag"><img src="/assets/icon-check-green.svg" alt="">{{ t('specialist.furniture.made_to_order') }}@if (($details['lead_time_days'] ?? 0) > 0)<span class="font-normal text-black/60">· {{ t('specialist.furniture.lead_time', ['days' => $details['lead_time_days']]) }}</span>@endif</span>
          </div>
        @endif
      </div>
      @if (($details['furniture_types'] ?? []) !== [])
        <div class="pp-kind-row">
          <span class="k">{{ t('specialist.furniture.types') }}</span>
          <div class="pp-tags">@foreach ($details['furniture_types'] as $v)<span class="pp-tag">{{ $furnitureLabels[$v] ?? $v }}</span>@endforeach</div>
        </div>
      @endif
    </section>
  @endif

  {{-- portfolio --}}
  @if ($portfolioItems->isNotEmpty())
    <section class="pp-sec">
      <div class="pp-sechead">
        <x-ui.eyebrow variant="flat" class="pp-eyebrow gap-3 max-[640px]:gap-2" :label="t('specialist.portfolio.eyebrow')" />
        <h2>{{ t('specialist.portfolio.title') }}</h2>
      </div>
      {{-- Every tile links to its full image (works without JS); specialist.js opens a
           gallery over all approved items instead — items past the fifth were otherwise
           unreachable, «Hamısına bax» included. --}}
      @php
          $gallery = $portfolioItems->values()->map(fn ($item): array => [
              'src' => storage_url($item->image_path),
              'title' => (string) ($item->title ?? ''),
          ]);
      @endphp
      <div class="pp-grid" id="ppGallery" data-gallery="{{ json_encode($gallery) }}"
           data-label-close="{{ t('common.close') }}"
           data-label-prev="{{ t('specialist.portfolio.prev') }}"
           data-label-next="{{ t('specialist.portfolio.next') }}">
        <div class="pp-grow">
          @foreach ($portfolioItems->values()->take(3) as $idx => $item)
            @if ($item->title)
              <a class="pp-tile" href="{{ storage_url($item->image_path) }}" data-gallery-index="{{ $idx }}"><img src="{{ storage_url($item->image_path) }}" alt="{{ $item->title }}"><span class="lb">{{ $item->title }}</span></a>
            @else
              <a class="pp-tile" href="{{ storage_url($item->image_path) }}" data-gallery-index="{{ $idx }}"><img src="{{ storage_url($item->image_path) }}" alt=""></a>
            @endif
          @endforeach
        </div>
        <div class="pp-grow">
          @foreach ($portfolioItems->values()->slice(3, 2) as $idx => $item)
            @if ($item->title)
              <a class="pp-tile" href="{{ storage_url($item->image_path) }}" data-gallery-index="{{ $idx }}"><img src="{{ storage_url($item->image_path) }}" alt="{{ $item->title }}"><span class="lb">{{ $item->title }}</span></a>
            @else
              <a class="pp-tile" href="{{ storage_url($item->image_path) }}" data-gallery-index="{{ $idx }}"><img src="{{ storage_url($item->image_path) }}" alt=""></a>
            @endif
          @endforeach
          @if ($portfolioItems->count() > 5)
            <a class="pp-tile more" href="{{ storage_url($portfolioItems->values()->get(5)?->image_path) }}" data-gallery-index="5">
              <img src="{{ storage_url($portfolioItems->values()->get(5)?->image_path) }}" alt="">
              <span class="ov"><b>+{{ $portfolioItems->count() - 5 }}</b><span>{{ t('specialist.portfolio.more_link') }}</span></span>
            </a>
          @endif
        </div>
      </div>
    </section>
  @endif

  {{-- services --}}
  @if ($services->isNotEmpty())
    <section class="pp-sec">
      <div class="pp-sechead">
        <x-ui.eyebrow variant="flat" class="pp-eyebrow gap-3 max-[640px]:gap-2" :label="t('specialist.services.eyebrow')" />
        <h2>{{ t('specialist.services.title') }}</h2>
      </div>
      <div class="pp-svc-list">
        @foreach ($services as $svc)
          {{-- A plain row: there is no service page to go to, so no link and no → . --}}
          <div class="pp-svc">
            <span class="l"><span class="t">{{ $svc->name }}</span><span class="s">{{ $svc->description ?? '' }}</span></span>
            <span class="rr"><span class="pr">{{ $svc->priceLabel() ?? '' }}</span></span>
          </div>
        @endforeach
      </div>
    </section>
  @endif

  @if (false)
  {{-- Müştəri rəyləri bölməsi hazırda göstərilmir. --}}
  <section class="pp-sec">
    <div class="pp-sechead">
      <x-ui.eyebrow variant="flat" class="pp-eyebrow gap-3 max-[640px]:gap-2" :label="t('specialist.reviews.eyebrow')" />
      <h2>{{ t('specialist.reviews.title') }}</h2>
    </div>
    <div class="pp-score">
      <span class="n">{{ $avgRating > 0 ? number_format($avgRating, 1) : '0.0' }}</span>
      <span class="c">
        <span class="ss"><x-ui.stars :rating="$avgRating" /></span>
        <span class="cnt">{{ $reviewsCount }} {{ t('specialist.reviews.count_label', ['count' => $reviewsCount]) }}</span>
      </span>
    </div>
    <div class="pp-revs">
      @forelse ($reviews as $rev)
        <article class="pp-rev">
          <div class="hd">
            <span class="av">{{ mb_strtoupper(mb_substr($rev->user->first_name ?? $rev->user->name ?? '?', 0, 1)) }}</span>
            <span class="nm"><span class="n">{{ $rev->user->name ?? t('specialist.reviews.anonymous') }}</span><span class="d">{{ $rev->created_at->translatedFormat('d M Y') }}</span></span>
          </div>
          <div class="st"><x-ui.stars :rating="$rev->rating" /></div>
          <p class="tx">{{ $rev->comment }}</p>
        </article>
      @empty
        <p class="text-gray-500">{{ t('specialist.reviews.empty') }}</p>
      @endforelse
    </div>
    @if ($reviewsCount > 5)
      <a class="sec-more"><p>{{ t('specialist.reviews.more') }}</p><img src="/assets/icon-arrow-right.svg" alt=""></a>
    @endif
  </section>
  @endif

</main>

</x-layout>
