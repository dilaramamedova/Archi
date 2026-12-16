{{--
  Specialists catalogue (Figma 1105:26941). Dynamic version — data comes from the
  specialist_profiles table via SpecialistController, which hands the page one section
  per App\Enums\SpecialistCategoryGroup ($groups) alongside the paginator. Filtering and
  sorting are entirely server-side: the cards carry no data-* payload any more.
--}}
@php
    // Card tints repeat every 4 cards, exactly like the old JS array.
    $tints = ['#f5fbff', '#fdf5ff', '#f5fffb', '#fff5f5'];

    // Active filter values, sanitized by SpecialistController::filters() — never read
    // raw from request(): ?sort[]= / ?spec[]= used to 500 here as an array key or cast.
    $activeSort = $filters['sort'];
    $activeSpec = (string) ($filters['spec'] ?? '');
    $activeCities = $filters['cities'];
    $activeMinYears = (string) ($filters['min_years'] ?? '');
    $activeMaxYears = (string) ($filters['max_years'] ?? '');
    $activeVerified = request()->boolean('verified');
    $activeFree = request()->boolean('free');

    // Pluralised keys (ru has three forms, en two); the plain key is the fallback until
    // the qa_specialists data file is in the database.
    $plural = fn (string $key, string $fallback, int $n, array $replace) =>
        \Illuminate\Support\Facades\Lang::has($key) ? trans_choice($key, $n, $replace) : t($fallback, $replace);
@endphp
{{-- Each ?type= page has its own title («Memarlar — ARCHİ») — TZ Mütəxəssislər §5, SEO. --}}
<x-layout page="specialists" :title="$activeCategory ? t('specialists.title_type', ['type' => $activeCategory->label()]) : t('specialists.title')">

<main class="wrap spec-cat">

  {{-- breadcrumbs --}}
  <x-ui.breadcrumbs class="sp-crumbs" :items="[
      ['label' => t('specialists.crumb_home'), 'href' => route('home')],
      ['label' => t('specialists.crumb_current')],
  ]" />

  {{-- heading --}}
  <div class="sp-head">
    <div class="sp-head-l">
      <x-ui.eyebrow variant="flat" class="sp-eyebrow" :label="t('specialists.head.eyebrow')" />
      <div class="sp-title">
        <h1>{{ t('specialists.head.title') }}</h1>
        <span class="count">{{ $specialists->total() }}</span>
      </div>
    </div>
    {{-- Sort + the phone-only filter trigger — below 980px .sp-side is a bottom sheet. --}}
    <div class="cat-tools sp-tools">
      <button type="button" class="fsheet-btn" id="spFilterBtn" aria-expanded="false" aria-controls="spFside">
        <svg class="ic" viewBox="0 0 20 20" fill="none" aria-hidden="true">
          <path d="M3 6h14M3 10.5h9M3 15h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
        </svg>
        <span class="t">{{ t('specialists.filters.mobile_title') }}</span>
        <span class="n" hidden></span>
      </button>
      <div class="fsort sp-sort" id="spSort" data-open="false">
        <span class="lbl">{{ t('specialists.sort.label') }}</span>
        @php
          $spSortOptions = [
              'rating'   => t('specialists.sort.rating'),
              'reviews'  => t('specialists.sort.reviews'),
              'exp'      => t('specialists.sort.exp'),
              'cheap'    => t('specialists.sort.cheap'),
              'projects' => t('specialists.sort.projects'),
          ];
        @endphp
        <span class="val" id="spSortVal">{{ $spSortOptions[$activeSort] ?? t('specialists.sort.rating') }}</span>
        <img class="car" src="/assets/icon-chevron-down-small.svg" alt="">
        <ul class="fsort-menu sp-sort-menu" id="spSortMenu">
          @foreach ($spSortOptions as $key => $label)
            <li data-sort="{{ $key }}" data-on="{{ $key === $activeSort ? 'true' : 'false' }}">{{ $label }}</li>
          @endforeach
        </ul>
      </div>
    </div>
  </div>

  {{-- active filter chips (built by specialists.js from the sidebar state) --}}
  <div class="sp-chips" id="spChips">
    {{-- The category arrives from the header mega panel as ?type=, which has no
         sidebar control, so specialists.js knows nothing about it. It gets its own
         class because renderChips() clears every .sp-chip on each pass and would
         otherwise wipe this one; the ✕ is a plain link back to the unfiltered list. --}}
    @if ($activeCategory)
      <span class="sp-chip sp-chip-static">{{ $activeCategory->label() }}
        <a class="x" href="{{ route('specialists', request()->except(['type', 'page'])) }}"
           aria-label="{{ t('specialists.filters.clear_one', ['filter' => $activeCategory->label()]) }}">✕</a>
      </span>
    @endif
    <button class="sp-clear" id="spClear">{{ t('specialists.filters.clear') }}</button>
  </div>

  {{-- body --}}
  <div class="sp-body">

    {{-- filter sidebar --}}
    <aside class="fside sp-side fsheet" id="spFside" data-open="false">
     {{-- sheet handle + title: phone only (.fsheet-head is display:none above 980px) --}}
     <div class="fsheet-head">
       <span class="grip" aria-hidden="true"></span>
       <p class="ttl">{{ t('specialists.filters.mobile_title') }}</p>
       <button type="button" class="cls" id="spFilterClose" aria-label="{{ t('common.close') }}">✕</button>
     </div>
     <div class="fside-scroll sp-fs-scroll">

      {{-- specialization --}}
      <div class="sp-fs" id="spSpecBlock">
        <p class="sp-fs-title">{{ t('specialists.filters.spec_title') }}</p>
        @foreach ($specialties as $specialty)
          <div class="sp-cat" data-spec="{{ $specialty->id }}" data-on="{{ (string) $activeSpec === (string) $specialty->id ? 'true' : 'false' }}"><span class="t">{{ $specialty->name }}</span></div>
        @endforeach
        @if ($specialties->isEmpty())
          <div class="sp-cat" data-spec="tile" data-on="false"><span class="t">{{ t('specialists.filters.spec.tile') }}</span></div>
        @endif
      </div>

      <div class="sp-fs-div"></div>

      {{-- city --}}
      <div class="sp-fs" id="spCityBlock">
        <p class="sp-fs-title">{{ t('specialists.filters.city_title') }}</p>
        {{-- Canonical list from App\Enums\City — the label is both the stored value and
             the filter value, so no legacy slug can appear as an extra row. --}}
        @foreach ($cities as $city)
          <div class="sp-check" data-city="{{ $city }}" data-on="{{ in_array($city, $activeCities, true) ? 'true' : 'false' }}"><span class="fside-box sp-box"></span><span class="lbl">{{ $city }}</span></div>
        @endforeach
      </div>

      <div class="sp-fs-div"></div>

      {{-- experience --}}
      <div class="sp-fs" id="spYearBlock">
        <p class="sp-fs-title">{{ t('specialists.filters.exp_title') }}</p>
        <div class="sp-years">
          {{-- Both bounds are inclusive, so the ranges must not touch: 5 years used to
               match «3–5» and «5–10» (TZ Mütəxəssislər 30.11.2026 §4). --}}
          @foreach ([[1, 2, 'years_1_2'], [3, 4, 'years_3_4'], [5, 9, 'years_5_9'], [10, 99, 'years_10']] as [$yMin, $yMax, $yKey])
            <span class="sp-year" data-min="{{ $yMin }}" data-max="{{ $yMax }}" data-on="{{ $activeMinYears === (string) $yMin && $activeMaxYears === (string) $yMax ? 'true' : 'false' }}">{{ t('specialists.filters.'.$yKey) }}</span>
          @endforeach
        </div>
      </div>

      <div class="sp-fs-div"></div>

      {{-- switches --}}
      <div class="sp-toggle">
        <span class="lbl">{{ t('specialists.filters.verified_only') }}</span>
        <x-ui.toggle id="spVerified" :on="$activeVerified" size="sm" :hover="false"
                     :aria-label="t('specialists.filters.verified_only')" />
      </div>
      <div class="sp-toggle">
        <span class="lbl">{{ t('specialists.filters.free_this_week') }}</span>
        <x-ui.toggle id="spFree" :on="$activeFree" size="sm" :hover="false"
                     :aria-label="t('specialists.filters.free_this_week')" />
      </div>

     </div>{{-- /.fside-scroll --}}

      <div class="fside-apply-sep"></div>
      <button type="button" class="fside-apply" id="spApply">{{ t('specialists.filters.apply') }}</button>
    </aside>
    <div class="fsheet-scrim" id="spFilterScrim" hidden></div>

    {{-- Results column: grid + pagination. `.sp-body` is a flex ROW (sidebar | results),
         so both have to live in one child of it — the same shape /catalog uses, where a
         pagination block left as a direct sibling rendered as a third column beside the
         cards. --}}
    <div class="sp-main">
    {{-- Sections: one block per SpecialistCategoryGroup, in the enum's order. `#spGrid`
         is the id specialists.js guards on (it never reads the cards themselves), so it
         moves to the sections wrapper and the per-section `.sp-grid` keeps the card
         layout it always had. --}}
    <div class="sp-sections" id="spGrid">
      @forelse ($groups as $section)
        @php $sectionItems = $section['items']; @endphp
        <section class="sp-sec" data-group="{{ $section['group']->value }}">
          <div class="sp-sec-head">
            <div class="sp-sec-head-l">
              <span class="sp-sec-rule" aria-hidden="true"></span>
              <h2 class="sp-sec-title">{{ $section['group']->label() }}</h2>
              <p class="sp-sec-tag">{{ $section['group']->tagline() }}</p>
            </div>
            {{-- The section's full total, not this page's slice: paging must not make
                 the same section appear to shrink. --}}
            @if ($section['total'] > 0)
              <span class="sp-sec-count">{{ t('specialists.group.count', ['count' => $section['total']]) }}</span>
            @endif
          </div>

          @if ($sectionItems->isEmpty())
            {{-- Only the unfiltered directory keeps an empty section (the controller drops
                 them once a filter is on): it tells a visitor which trades ARCHİ covers
                 even before anyone in that trade has signed up. One quiet line, never a box
                 tall enough to compete with a section that has cards. --}}
            <p class="sp-sec-empty">
              <span class="t">{{ t('specialists.group.empty') }}</span>
              {{-- Straight to the matching card: a Briqadir / Makler has a card of their own;
                   everyone else signs up as «Usta / Mütəxəssis». --}}
              {{-- Guests only: /register is behind `guest`, so a signed-in visitor was
                   silently bounced to the home page. --}}
              @guest
                <a class="cta" href="{{ route('register', ['role' => in_array($section['group']->value, ['foreman', 'realtor'], true) ? $section['group']->value : 'master']) }}">{{ t('specialists.group.empty_cta') }}</a>
              @endguest
            </p>
          @else
            <div class="sp-grid">
              @foreach ($sectionItems as $s)
                @php
                    // Card tints repeat every 4 cards, restarting per section so the first
                    // card of every block carries the same tint.
                    $tint = $tints[$loop->index % 4];
                    $badges = [];
                    if ($s->is_featured) { $badges[] = ['class' => 'top-master', 'label' => $s->topBadgeLabel()]; }
                    // is_verified is the admin-set editorial flag, not the promotion one.
                    if ($s->is_verified) { $badges[] = ['class' => 'ok', 'label' => t('specialists.card.badge_verified')]; }
                    // Vacation mode: the schedule tab promises the card says so.
                    if ($s->is_on_vacation) { $badges[] = ['class' => 'busy', 'label' => t('specialists.card.badge_busy')]; }
                    $initials = mb_strtoupper(mb_substr($s->user->first_name ?? $s->user->name, 0, 1) . mb_substr($s->user->last_name ?? '', 0, 1));
                    // Both read denormalized columns (ReviewObserver keeps them current);
                    // the old fallback ran a COUNT query per card.
                    $avgRating = $s->average_rating;
                    $revCount = $s->reviews_count;
                @endphp
                <a class="sp-card" href="{{ route('specialist.show', $s) }}">
                  {{-- The badge row is only rendered when the card actually carries a
                       badge: on a phone it sits in the tint block's flow (see the ≤640px
                       block of specialists.css), so an empty div would still reserve a
                       row and push the avatar of an unbadged card off centre. --}}
                  <div class="top" style="background:{{ $tint }}">
                    @if ($badges)
                      <div class="badges">@foreach ($badges as $b)<span class="b {{ $b['class'] }}">{{ $b['label'] }}</span>@endforeach</div>
                    @endif
                    {{-- avatar + role + rating are one flow item, so the badge row can be
                         taken out of the absolute overlay without splitting the group. --}}
                    <div class="stack">
                      @if ($s->avatar_path)
                        <img class="avatar" src="{{ storage_url($s->avatar_path) }}" alt="{{ $s->user->name }}">
                      @else
                        <div class="avatar">{{ $initials }}</div>
                      @endif
                      <div class="role">{{ $s->craft_label ?: t('specialists.card.default_role') }}</div>
                      <div class="rate"><img class="st" src="/assets/icon-star-yellow.svg" alt=""><span class="v">{{ $avgRating > 0 ? number_format($avgRating, 1) : '0.0' }}</span><span class="r">{{ $plural('specialists.card.reviews_plural', 'specialists.card.reviews', $revCount, ['count' => $revCount]) }}</span></div>
                    </div>
                  </div>
                  <div class="name">{{ $s->user->name }}</div>
                  {{-- No «0 il təcrübə»: registration never asks for experience (a new
                       Briqadir or Makler has none on file), so an empty value is hidden,
                       as on the profile page. --}}
                  <div class="meta">@if ($s->experience_years)<span class="m">{{ $plural('specialists.card.exp_plural', 'specialists.card.exp', (int) $s->experience_years, ['years' => $s->experience_years]) }}</span><span class="d">·</span>@endif<span class="m">{{ \App\Enums\City::display($s->city) ?? '' }}</span></div>
                  {{-- Briqadir / Makler only: «Briqada: 8 nəfər» / «Agentlik: X». --}}
                  @php $kindLine = \App\Support\SpecialistDetails::summary($s); @endphp
                  @if ($kindLine)
                    <div class="kind">{{ $kindLine }}</div>
                  @endif
                  <div class="foot">
                    {{-- "from X ₼", not the "/m²" wording: the cheapest active service may be
                         priced per job just as easily as per metre. --}}
                    <span class="price">@if ($s->min_service_price !== null){{ t('specialists.card.price_from_unit', ['price' => number_format($s->min_service_price, 0), 'unit' => \App\Models\SpecialistService::unitLabel($s->min_service_unit)]) }}@endif</span>
                    <span class="ui-btn ui-btn-primary h-[38px] px-4 text-[13px] font-semibold whitespace-nowrap duration-200"
                          data-hover="true">{{ t('specialists.card.view_profile') }}</span>
                  </div>
                </a>
              @endforeach
            </div>
          @endif
        </section>
      @empty
        <p class="sp-empty">{{ t('specialists.empty') }}</p>
        {{-- A ?type= with nobody in it yet (e.g. Mebel şirkətləri) is an empty trade, not a
             failed search: offer the same sign-up line as an empty section. --}}
        @if ($activeCategory && $specialists->total() === 0)
          @guest
            <p class="sp-sec-empty">
              <a class="cta" href="{{ route('register', ['role' => in_array($activeCategory->value, ['foreman', 'realtor'], true) ? $activeCategory->value : 'master']) }}">{{ t('specialists.group.empty_cta') }}</a>
            </p>
          @endguest
        @endif
      @endforelse
      <p class="sp-empty" id="spEmpty" hidden>{{ t('specialists.empty') }}</p>
    </div>

    {{-- pagination --}}
    @if ($specialists->hasPages())
      <div class="sp-pagination">
        {{ $specialists->withQueryString()->links() }}
      </div>
    @endif
    </div>{{-- /.sp-main --}}
  </div>

</main>

</x-layout>
