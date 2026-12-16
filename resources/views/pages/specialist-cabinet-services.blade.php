{{-- Specialist cabinet — services & prices (Figma 831:12139) --}}
<x-layout page="specialist-cabinet-services" :title="t('specialist-cabinet-services.title')" bodyClass="bg-gray-soft2">

@php
    // The seven specialist-cabinet tabs — identical on every specialist-cabinet-* page
    // (ARCHITECTURE.md 4.9.1); only `active` differs.
    $portfolioCount = $profile ? $profile->portfolioItems()->count() : 0;
    $servicesCount = $services->count();

    $specNav = [
        ['key' => 'main',          'route' => 'specialist.cabinet'],
        ['key' => 'portfolio',     'route' => 'specialist.cabinet.portfolio',     'count' => 'portfolio_count', 'count_value' => $portfolioCount],
        ['key' => 'services',      'route' => 'specialist.cabinet.services',      'count' => 'services_count', 'count_value' => $servicesCount],
        ['key' => 'schedule',      'route' => 'specialist.cabinet.schedule'],
        ['key' => 'security',      'route' => 'specialist.cabinet.security'],
    ];

    // Services loaded from DB via route closure ($services collection passed from route).
    // Price units for the <select>; the first one is the design's default.
    $units = \App\Models\SpecialistService::UNITS;
@endphp

{{-- Header, settings sidebar and the two-column body come from the cabinet shell. --}}
<x-cabinet.shell
    ns="specialist-cabinet-services"
    active="services"
    :nav-items="$specNav"
    :view-href="($ownProfile = auth()->user()?->specialistProfile) ? route('specialist.show', $ownProfile) : route('specialist.owner')"
    progress-fill="w-[168px]"
    class="scs-page">

  <x-cabinet.card
      layout="row"
      gap="gap-3.5"
      :title="t('specialist-cabinet-services.list.title', ['count' => count($services)])"
      :desc="t('specialist-cabinet-services.list.summary')"
      data-title-tpl="{{ t('specialist-cabinet-services.list.title', ['count' => ':n']) }}">
    <x-slot:action>
      <x-ui.button variant="primary" class="cab-btn-add" data-add>{{ t('specialist-cabinet-services.list.add') }}</x-ui.button>
    </x-slot:action>

    <div class="scs-list">
      @foreach ($services as $service)
        <x-cabinet.row data-id="{{ $service->id }}">
          {{-- The ⠿ glyph is presentational, so it lives in the CSS, not in a lang file. --}}
          <button type="button" class="scs-grip" data-grip aria-label="{{ t('specialist-cabinet-services.list.reorder') }}"></button>

          <div class="scs-info">
            <p class="n" contenteditable="true">{{ $service->name }}</p>
            <p class="d" contenteditable="true">{{ $service->description ?? '' }}</p>
          </div>

          {{-- The raw stored value, never number_format(): the input is posted back as is,
               so «1,500» failed `numeric` and 8.50 came back as 9. «1500.00» → «1500». --}}
          <input type="text" inputmode="decimal" class="scs-price" value="{{ $service->price !== null ? rtrim(rtrim((string) $service->price, '0'), '.') : '' }}"
                 aria-label="{{ t('specialist-cabinet-services.list.price_label') }}">

          <select class="scs-unit" aria-label="{{ t('specialist-cabinet-services.list.unit_label') }}">
            @foreach ($units as $unit)
              <option value="{{ $unit }}" @selected(($service->unit ?? 'sqm') === $unit)>{{ t('specialist-cabinet-services.units.' . $unit) }}</option>
            @endforeach
          </select>

          <x-ui.toggle
              :on="$service->is_active"
              size="sm"
              tone="ok"
              :aria-label="t('specialist-cabinet-services.list.toggle')" />

          <x-ui.button variant="ghost" class="scs-del" data-del>{{ t('specialist-cabinet-services.list.delete') }}</x-ui.button>
        </x-cabinet.row>
      @endforeach
    </div>

    <template id="specialistServiceRowTemplate">
      <x-cabinet.row>
        <button type="button" class="scs-grip" data-grip aria-label="{{ t('specialist-cabinet-services.list.reorder') }}"></button>
        {{-- Hints, not content: a master who only typed a name and price used to
             publish «Qısa təsvir əlavə edin» as the real description. --}}
        <div class="scs-info">
          <p class="n" contenteditable="true" data-placeholder="{{ t('specialist-cabinet-services.list.new_name') }}"></p>
          <p class="d" contenteditable="true" data-placeholder="{{ t('specialist-cabinet-services.list.new_desc') }}"></p>
        </div>
        <input type="text" inputmode="decimal" class="scs-price" value=""
               aria-label="{{ t('specialist-cabinet-services.list.price_label') }}">
        <select class="scs-unit" aria-label="{{ t('specialist-cabinet-services.list.unit_label') }}">
          @foreach ($units as $unit)
            <option value="{{ $unit }}">{{ t('specialist-cabinet-services.units.' . $unit) }}</option>
          @endforeach
        </select>
        {{-- A new service is visible by default; hiding it is the deliberate choice. --}}
        <x-ui.toggle :on="true" size="sm" tone="ok"
                     :aria-label="t('specialist-cabinet-services.list.toggle')" />
        <x-ui.button variant="ghost" class="scs-del" data-del>{{ t('specialist-cabinet-services.list.delete') }}</x-ui.button>
      </x-cabinet.row>
    </template>

    <p class="scs-hint">{{ t('specialist-cabinet-services.list.hint') }}</p>
  </x-cabinet.card>

  <x-cabinet.save-bar ns="specialist-cabinet-services" />

</x-cabinet.shell>

</x-layout>
