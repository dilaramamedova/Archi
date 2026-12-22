{{--
  Product page (Figma 572:10504). Ported from the old product.html: the navbar/footer
  placeholders are gone (the layout renders them) and everything the old page built in
  JS — the "bought together" cards, the rating distribution, the review cards and the
  two card grids — is rendered server-side here. The round card cursor comes from the
  shared resources/js/shared/cursor.js.
--}}
@php
    use Illuminate\Support\Str;

    // Translate, falling back to a literal while a key is still missing from the
    // translations table (t() echoes the key back otherwise).
    $tOr = fn (string $key, string $fallback) => is_string($v = t($key)) && $v !== $key ? $v : $fallback;

    // Gallery: only this product's own images. No images → neutral placeholder,
    // never another product's photos.
    $thumbs = $product->images->map(fn ($img) => storage_url($img->path))->all();
    $mainImg = $product->mainImageUrl;

    $inStock = (int) $product->stock > 0;
    $unitLabel = $product->unit ? $tOr('business-product-edit.pricing.units.'.$product->unit, $product->unit) : '';

    // Category card (docs/product-cards.md): price per m² (or the chosen basis) as
    // the seller typed it, plus what one sold unit — a pack, a running metre of
    // roll, a board — costs and covers. Availability replaces the bare stock count.
    $card ??= null;
    $sale = $card['sale'] ?? null;
    $unitName = fn (?string $u) => $u ? mb_strtolower($tOr('business-product-edit.pricing.units.'.$u, $u)) : '';
    $num = fn ($v, $d = 2) => rtrim(rtrim(number_format((float) $v, $d, ',', ' '), '0'), ',');
    if ($sale) {
        $inStock = $sale['availability'] === 'in_stock' && (int) $product->stock > 0;
    }
    // A plain product reads the same flags from itself: out of stock, unavailable or
    // quote-only is not buyable either (QA 16.12.2026 — it used to be, for every non-card one).
    $onOrder = $sale ? $sale['availability'] === 'on_order' : $product->availability === \App\Models\Product::ON_ORDER;
    $quote = $sale ? (bool) $sale['quote'] : (bool) $product->quote_only;
    $canBuy = $product->isOrderable() && ! $quote && ($inStock || $onOrder);
    $cartUnit = $sale && $sale['sold_unit'] ? $unitName($sale['sold_unit']) : $unitName($product->unit);

    // Only the specs the seller actually filled in; rows without data are omitted.
    $specLabelKeys = [
        'dimensions' => 'product.specs.size_k',
        'material' => 'product.specs.material_k',
        'color' => 'product.specs.color_k',
        'country' => 'product.specs.country_k',
        'barcode' => 'product.specs.barcode_k',
        'shelf' => 'product.specs.shelf_k',
    ];
    $specLabel = fn (string $key) => isset($specLabelKeys[$key])
        ? $tOr($specLabelKeys[$key], Str::headline($key))
        : Str::headline($key);

    // Same array shape the admin KeyValue field / seller form saves — only the
    // display is filtered here. A value counts as empty when it is null, an empty
    // or whitespace-only string, or an array with no non-empty entries.
    $specs = collect($product->specifications ?? [])
        ->map(fn ($v) => is_array($v) ? array_values(array_filter($v, fn ($x) => $x !== null && trim((string) $x) !== '')) : $v)
        ->reject(fn ($v) => $v === null || $v === [] || (is_string($v) && trim($v) === ''));

    // Rating distribution — a GROUP BY done by ProductController, not a
    // groupBy() over every review row loaded into memory.
    $dist = [];
    for ($i = 5; $i >= 1; $i--) {
        $dist[$i] = $ratingCounts->get($i, 0);
    }
    $distMax = max(1, max($dist));
    $totalRatings = array_sum($dist);

    $avgRating = $product->averageRating;
    $reviewsCount = $product->reviewsCount;
@endphp
<x-layout page="product" :title="$product->name">

<section class="pd">
  <div class="wrap"><div class="inner">

    {{-- breadcrumb --}}
    {{-- Home / Catalog / Section / Group / Class / Product, each a catalog link (TZ
         Elektrik 30.11.2026 §3). A product without a class keeps its own category. --}}
    @php
        $crumbClass = $product->subCategory?->is_active ? $product->subCategory : null;
        $crumbGroup = $crumbClass?->category ?? $product->category;
        $crumbSection = $crumbGroup?->parent;
    @endphp
    <x-ui.breadcrumbs class="pd-crumb" :items="array_values(array_filter([
        ['label' => t('common.home'), 'href' => route('home')],
        ['label' => $tOr('catalog.head.eyebrow', 'Kataloq'), 'href' => route('catalog')],
        $crumbSection ? ['label' => $crumbSection->name, 'href' => route('catalog', ['section' => $crumbSection->slug])] : null,
        $crumbGroup
            ? ['label' => $crumbGroup->name, 'href' => route('catalog', $crumbGroup->parent_id ? ['group' => $crumbGroup->slug] : ['section' => $crumbGroup->slug])]
            : null,
        $crumbClass ? ['label' => $crumbClass->name, 'href' => route('catalog', ['class' => $crumbClass->slug])] : null,
        ['label' => $product->name],
    ]))" />

    {{-- ===================== TOP: gallery + info ===================== --}}
    <div class="pd-top">
      {{-- gallery --}}
      <div class="pd-gallery">
        @if ($thumbs)
          <div class="pd-thumbs" id="pdThumbs">
            @foreach ($thumbs as $i => $t)
              <div class="pd-thumb" data-on="{{ $i === 0 ? 'true' : 'false' }}"><img src="{{ $t }}" alt="{{ $product->name }}"></div>
            @endforeach
          </div>
        @endif
        <div class="pd-main">
          <div class="badges">
            @foreach ($product->badges as $badge)
              <span class="b" style="background:{{ $badge->bg_color }};color:{{ $badge->color }}">{{ $badge->name }}</span>
            @endforeach
            @if ($product->badges->isEmpty())
              <span class="b">{{ $product->stockBadge() }}</span>
            @endif
          </div>
          <div class="heart" id="pdHeartTop" role="button" tabindex="0" aria-pressed="{{ $isWished ? 'true' : 'false' }}" data-liked="{{ $isWished ? 'true' : 'false' }}" aria-label="{{ t('product.gallery.favorite') }}"><img src="/assets/icon-heart-pointed.svg" alt=""></div>
          @if ($mainImg)
            <img id="pdMainImg" src="{{ $mainImg }}" alt="{{ $product->name }}">
          @else
            <span class="absolute left-1/2 top-1/2 flex size-28 -translate-x-1/2 -translate-y-1/2 opacity-15" aria-hidden="true">
              <img src="/assets/icon-tower-crane.svg" alt="" class="size-full">
            </span>
          @endif
        </div>
      </div>

      {{-- info --}}
      <div class="pd-info">
        @if ($product->category?->name)<div class="cat">{{ $product->category->name }}</div>@endif
        <h1>{{ $product->name }}</h1>

        @if ($reviewsCount > 0 || $product->sold_count)
        <div class="pd-meta">
          @if($reviewsCount > 0)
          <div class="pd-stars">
            <span class="s"><x-ui.stars :rating="$avgRating" /></span>
            <b>{{ number_format($avgRating, 1) }}</b>
          </div>
          <span class="rev" data-goto="reviews">{{ $reviewsCount }} {{ t('product.info.reviews') }}</span>
          @if ($product->sold_count)<span class="dot"></span>@endif
          @endif
          {{-- Real sold count only; nothing is shown when the product never sold. --}}
          @if ($product->sold_count)
            <span class="sold">{{ number_format($product->sold_count) }} {{ $tOr('product.info.sold_suffix', 'satıldı') }}</span>
          @endif
        </div>
        @endif

        @if ($product->subCategory?->card_settings['digital'] ?? false)
        {{-- TZ «Kataloq — yekun» §7: house plans — files / a link after payment. --}}
        <div class="pd-quote">
          <p class="pd-quote-t">{{ t('product.digital.badge') }}</p>
          <p class="pd-quote-d">{{ t('product.digital.note') }}</p>
        </div>
        @endif

        @if ($quote)
        {{-- Custom size: no automatic price — the buyer asks for an estimate. --}}
        <div class="pd-quote">
          <p class="pd-quote-t">{{ $tOr('product-card.page.quote_title', 'Qiymət ölçülərə görə hesablanır') }}</p>
          <p class="pd-quote-d">{{ $tOr('product-card.page.quote_note', 'Sorğu göndərin — ölçülər, işlər və məbləğ sizinlə razılaşdırılır.') }}</p>
        </div>
        @else
        <div class="pd-price">
          <span class="now">{{ number_format($product->price, 2) }} ₼</span>
          @if ($product->old_price && $product->old_price > $product->price)
            <span class="old">{{ number_format($product->old_price, 2) }} ₼</span>
          @endif
          {{-- Computed from the two prices, like the catalog card — the stored
               discount_percent can be stale (QA 16.12.2026). --}}
          @if ($product->discountLabel())
            <span class="off">{{ $product->discountLabel() }}</span>
          @endif
        </div>
        {{-- One format for every product: «10.00 ₼ / ədəd» (TZ İqlim 30.11.2026 §3). --}}
        @if ($unitLabel)<div class="pd-unit">/ {{ $unitName($product->unit) }}</div>@endif
        @if ($sale && $sale['sold_price'] !== null)
          <div class="pd-price-alt">
            1 {{ $unitName($sale['sold_unit']) }}@if ($sale['sold_area']) ({{ $num($sale['sold_area'], 4) }} m²)@endif:
            <b>{{ number_format($sale['sold_price'], 2) }} ₼</b>
            @if ($sale['sold_old_price'])<s class="ml-1 text-black/40">{{ number_format($sale['sold_old_price'], 2) }} ₼</s>@endif
          </div>
        @endif
        @if ($sale && $sale['per_m2'] !== null)
          <div class="pd-price-alt">
            {{ $tOr('product-card.page.coverage', 'Örtmə sahəsi') }} {{ $num($sale['coverage'], 4) }} m² · ≈ <b>{{ number_format($sale['per_m2'], 2) }} ₼/m²</b>
          </div>
        @endif
        @endif
        {{-- Laminate (TZ §5): the seller's price stays the main figure; the other
             unit is derived for display only. --}}
        @if ($laminateCard && $laminateCard['prices'])
          @php
              $lamPrices = $laminateCard['prices'];
              $lamAlt = $lamPrices['source'] === 'pack'
                  ? ['label' => t('laminate.card.price_per_m2'), 'value' => $lamPrices['per_m2']]
                  : ['label' => t('laminate.card.price_per_pack'), 'value' => $lamPrices['per_pack']];
          @endphp
          <div class="pd-price-alt">{{ $lamAlt['label'] }}: <b>{{ number_format((float) $lamAlt['value'], 2) }} ₼</b></div>
        @endif

        <div class="pd-line"></div>

        {{-- Feature bullets: the seller's own first, otherwise the marketplace-wide
             ones every listing shares (editable in the admin "Tərcümələr" module,
             keys product.features.default_1..3). --}}
        @php
            $defaultFeats = collect([1, 2, 3])
                ->map(fn ($i) => trim((string) t('product.features.default_'.$i)))
                ->filter(fn ($line) => $line !== '' && ! str_starts_with($line, 'product.features.'))
                ->all();
        @endphp
        <div class="pd-feats">
          @if ($product->features_text)
            <div class="f-rich">{!! \App\Support\SafeHtml::render($product->features_text) !!}</div>
          @elseif ($product->features)
            @foreach ($product->features as $key => $feat)
              <div class="f"><span class="tick"><img src="/assets/icon-check-green.svg" alt=""></span> {{ is_string($key) ? $key . ': ' . $feat : $feat }}</div>
            @endforeach
          @else
            @foreach ($defaultFeats as $feat)
              <div class="f"><span class="tick"><img src="/assets/icon-check-green.svg" alt=""></span> {{ $feat }}</div>
            @endforeach
          @endif
        </div>

        {{-- Single source of truth for stock, built from the real quantity. --}}
        <div class="pd-stock" data-in-stock="{{ ($inStock || $onOrder) ? 'true' : 'false' }}"><i></i>
          @if ($sale && $onOrder)
            {{ $tOr('product-card.availability_on_order', 'Sifarişlə') }}@if ($sale['lead_time_days']) — {{ str_replace(':days', $sale['lead_time_days'], $tOr('product-card.page.lead_time', ':days gün ərzində hazır olur')) }}@endif
          @elseif ($sale && $sale['availability'] === 'unavailable')
            {{ $tOr('product-card.availability_unavailable', 'Mövcud deyil') }}
          @elseif ($inStock)
            {{ t('common.badge_in_stock') }} — {{ number_format($product->stock) }}@if ($cartUnit) {{ $cartUnit }}@endif
            @if ($sale && $sale['stock_area'])<span class="text-black/45">(≈ {{ $num($sale['stock_area']) }} m²)</span>@endif
          @else
            {{ t('product.info.out_of_stock') }}
          @endif
        </div>

        @if ($quote)
          {{-- «Hesablama tələb et»: a consultation request that names the product. --}}
          <form class="pd-quote-form" id="pdQuoteForm" action="{{ route('consultation-requests.store') }}" method="post"
                data-l-error="{{ t('home.lead.error') }}">
            @csrf
            <input type="hidden" name="source" value="product">
            <input type="hidden" name="product_ref" value="{{ $product->name }} — {{ url()->current() }}">
            <x-ui.input name="full_name" type="text" :placeholder="t('home.lead.name_placeholder')" required maxlength="120" />
            <x-ui.input name="phone" type="tel" :placeholder="t('home.lead.phone_placeholder')" required maxlength="25" />
            <x-ui.textarea name="message" rows="2" maxlength="1500" :placeholder="$tOr('product-card.page.quote_placeholder', 'Ölçülər, sahə, qeydlər')" />
            <x-ui.button variant="primary" type="submit" class="h-[46px] w-full rounded text-sm font-semibold">{{ $tOr('product-card.page.quote_button', 'Hesablama tələb et') }}</x-ui.button>
          </form>
        @endif

        <div class="pd-buy" @if (! $canBuy) hidden style="display:none" @endif>
          <div class="pd-qty">
            <button type="button" id="qtyMinus" aria-label="{{ t('product.info.qty_minus') }}">−</button>
            {{-- The seller's minimum order, not a flat 1. For cement (10) or brick
                 (100) the buyer used to find out only by having the whole order
                 rejected at checkout. --}}
            @php $minOrder = max(1, (int) $product->min_order); @endphp
            <input type="number" id="qtyVal" value="{{ $minOrder }}" min="{{ $minOrder }}" aria-label="{{ t('product.info.qty') }}">
            <button type="button" id="qtyPlus" aria-label="{{ t('product.info.qty_plus') }}">+</button>
          </div>
          {{-- The labels/values the "add to cart" behaviour needs come from data-* --}}
          <button class="pd-add" id="addCart" data-added="false"
                  data-product-id="{{ $product->id }}"
                  data-label-add="{{ t('product.info.add_cart') }}"
                  data-label-added="{{ t('product.info.added') }}"
                  data-label-in-cart="{{ t('product.info.in_cart') }}"
                  {{-- popup buttons shown after a successful add (shared/popup.js) --}}
                  data-btn-goto-cart="{{ t('common.go_to_cart') }}"
                  data-btn-continue="{{ t('common.continue') }}"
                  data-cart-unit="{{ $cartUnit ?: t('product.info.cart_unit') }}"
                  {{-- Always: the JS used to scrape «1,250.00 ₼» and read 1.25 (QA 16.12.2026). --}}
                  data-cart-price="{{ number_format($product->salePrice(), 2, '.', '') }}"
                  {{-- brand?->name, not the model itself (which stringifies to JSON) --}}
                  data-cart-brand="{{ $product->brand?->name ?? $product->category?->name ?? t('common.site_name') }}"
                  data-cart-img="{{ $mainImg ?? '' }}"
                  data-cart-stock="{{ $product->stockBadge() }}"><img src="/assets/icon-cart.svg" alt="">{{ t('product.info.add_cart') }}</button>
          <button class="pd-wish" id="pdWish" data-liked="{{ $isWished ? 'true' : 'false' }}" aria-pressed="{{ $isWished ? 'true' : 'false' }}" aria-label="{{ t('product.info.wish') }}"><img src="/assets/icon-heart-pointed.svg" alt=""></button>
        </div>

        {{-- Only what this product promises: its own flags, the card's «Çatdırılma»
             answer, no return on a made-to-size item (TZ Mebel 02.12.2026 §7). --}}
        @php $assure = \App\Services\ProductCard\CardPresenter::assurance($product); @endphp
        @if ($assure['delivery'] === 'daxildir' || $assure['free_delivery'] || $assure['returns'])
        <div class="pd-assure" data-assure>
          @if ($assure['delivery'] === 'daxildir')
          <div class="a" data-assure-delivery="included"><span class="ic"><img src="/assets/icon-check-green.svg" alt=""></span><div><div class="t1">{{ t('product-card.page.delivery_included') }}</div><div class="t2">{{ t('product-card.page.delivery_included_note') }}</div></div></div>
          @elseif ($assure['free_delivery'])
          <div class="a" data-assure-delivery="free"><span class="ic"><img src="/assets/icon-check-green.svg" alt=""></span><div><div class="t1">{{ t('product.info.delivery_t1') }}</div><div class="t2">{{ t('product.info.delivery_t2') }}</div></div></div>
          @endif
          @if ($assure['returns'])
          <div class="a" data-assure-return><span class="ic"><img src="/assets/icon-check-green.svg" alt=""></span><div><div class="t1">{{ t('product.info.return_t1') }}</div><div class="t2">{{ t('product.info.return_t2') }}</div></div></div>
          @endif
        </div>
        @endif

        {{-- seller / store --}}
        @php
            $seller = $product->user;
            $sellerProfile = $seller?->sellerProfile;
            $sellerSub = $sellerProfile?->brand_name ?: $sellerProfile?->legal_name;

            // Only an active seller account gets a public store page (StoreController
            // 404s everyone else) — the "Mağazaya keç" button follows the same rule.
            $sellerHasStore = $seller && $seller->isSeller() && $seller->isActive();

            $sellerProductIds = $seller?->products()->visible()->approved()->pluck('products.id') ?? collect();
            $sellerAvgRating = $sellerProductIds->isNotEmpty()
                ? \App\Models\Review::whereIn('reviewable_id', $sellerProductIds)
                    ->where('reviewable_type', \App\Models\Product::class)
                    ->where('status', 'approved')
                    ->avg('rating')
                : null;
            $sellerProductCount = $sellerProductIds->count();
        @endphp
        @if ($seller)
        <div class="pd-seller">
          <div class="ps-top">
            <div class="ps-logo"><img src="{{ $sellerProfile?->logo_path ? storage_url($sellerProfile->logo_path) : '/assets/icon-tower-crane.svg' }}" alt=""></div>
            <div class="ps-id">
              <div class="ps-name">{{ $seller->name }}</div>
              @if ($sellerSub)<div class="ps-sub">{{ $sellerSub }}</div>@endif
            </div>
            {{-- "Verified" is earned: it tracks the real tax_id_verified flag. --}}
            @if ($sellerProfile?->tax_id_verified)
              <span class="ps-vf"><img src="/assets/icon-check-green.svg" alt="">{{ t('common.badge_verified') }}</span>
            @endif
          </div>
          <div class="ps-stats">
            @if ($sellerAvgRating)
              <div class="ps-stat"><b><img src="/assets/icon-star-yellow.svg" alt="">{{ number_format($sellerAvgRating, 1) }}</b><span>{{ t('product.seller.rating_label') }}</span></div>
            @endif
            <div class="ps-stat"><b>{{ number_format($sellerProductCount) }}</b><span>{{ t('product.seller.products_label') }}</span></div>
          </div>
          @if ($sellerHasStore)
          <div class="ps-actions">
            <x-ui.button variant="primary" :href="route('store.show', $seller)"
                class="h-[46px] flex-1 rounded-none text-sm font-semibold duration-200 hover:brightness-[.93]">{{ t('product.seller.visit') }}</x-ui.button>
          </div>
          @endif
        </div>
        @endif
      </div>
    </div>

    {{-- ===================== ABOUT + SPECIFICATIONS ===================== --}}
    <div class="pd-section">
      <div class="sec-tag"><span class="line"></span><p>{{ t('product.about.tag') }}</p></div>
      <div class="sec-title mb-6">{{ t('product.about.title') }}</div>

      {{-- A product with neither structured attribute values nor filled-in legacy
           specifications gets no specs tab at all: the tab bar collapses to the
           single description tab (initTabs handles one button fine) and the specs
           pane is not rendered. --}}
      @php
          // Laminate renders its typed card instead of the generic classifier rows
          // and the legacy flat specifications.
          $hasSpecsTab = $laminateCard
              ? ($laminateCard['rows'] !== [] || $laminateCard['documents'] !== [])
              : ($card ? $card['rows'] !== [] : ($attributeSpecs->isNotEmpty() || $specs->isNotEmpty()));
      @endphp
      <div class="pd-tabs" id="pdTabs">
        <button data-on="true" data-pane="desc">{{ t('product.about.tab_desc') }}</button>
        @if ($hasSpecsTab)
          <button data-on="false" data-pane="specs">{{ t('product.about.tab_specs') }}</button>
        @endif
      </div>

      <div class="pd-pane" data-on="true" data-pane="desc">
        <div class="pd-desc">
          @if ($product->description)
            {!! \App\Support\SafeHtml::render($product->description) !!}
          @else
            <p class="text-sm text-black/45">{{ $tOr('product.about.empty', 'Bu məhsul üçün təsvir əlavə edilməyib.') }}</p>
          @endif
        </div>
      </div>

      @if ($hasSpecsTab)
      <div class="pd-pane" data-on="false" data-pane="specs">
        @if ($laminateCard)
          @if ($laminateCard['rows'] !== [])
            <p class="pd-specs-title">{{ t('laminate.card.title') }}</p>
            <div class="pd-specs pd-specs-lam">
              @foreach ($laminateCard['rows'] as $row)
                <div class="row" data-key="{{ $row['key'] }}">
                  <div class="k">{{ $row['label'] }}</div>
                  <div class="v">
                    {{ $row['value'] }}
                    @if ($row['note'])<span class="pd-spec-note">{{ $row['note'] }}</span>@endif
                    {{-- TZ §9: floor heating links the installation guide when there is one. --}}
                    @if ($row['key'] === 'floor_heating' && $laminateCard['installation_url'])
                      <a class="pd-spec-link" href="{{ $laminateCard['installation_url'] }}" target="_blank" rel="noopener noreferrer">{{ t('laminate.card.installation_guide') }} ↗</a>
                    @endif
                  </div>
                </div>
              @endforeach
            </div>
          @endif

          {{-- TZ §5: no documents → no documents block at all. --}}
          @if ($laminateCard['documents'] !== [])
            <div class="pd-docs">
              <p class="pd-docs-title">{{ t('laminate.card.documents') }}</p>
              <div class="pd-docs-list">
                @foreach ($laminateCard['documents'] as $doc)
                  <a class="pd-doc" href="{{ $doc['url'] }}" data-kind="{{ $doc['kind'] }}"
                     @if ($doc['is_link']) target="_blank" rel="noopener noreferrer" @endif>
                    <svg class="ic" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 2.75h6.5L15.25 6.5v10.75H5z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M11.25 2.75V6.75h4" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                    <span>{{ $doc['label'] }}</span>
                    @if ($doc['is_link'])<span class="ext" aria-hidden="true">↗</span>@endif
                  </a>
                @endforeach
              </div>
            </div>
          @endif
        @elseif ($card)
        {{-- Category card: brand, country, collection, then the card's parameters. --}}
        <div class="pd-specs">
          @foreach ($card['rows'] as $row)
            <div class="row"><div class="k">{{ $row['name'] }}</div><div class="v">
              @if (! empty($row['url']))
                <a class="pd-spec-link" href="{{ $row['url'] }}" target="_blank" rel="noopener noreferrer">{{ $row['value'] }} ↗</a>
              @elseif (! empty($row['material']))
                {{-- TZ «Kataloq — yekun» §8: every product in this material, across classes. --}}
                <a class="pd-spec-link" href="{{ $row['material'] }}" title="{{ t('product.material_link') }}">{{ $row['value'] }}</a>
              @else
                {{ $row['value'] }}
              @endif
            </div></div>
          @endforeach
        </div>
        @else
        <div class="pd-specs">
          {{-- Structured classifier attributes first (translated option values,
               units from the class pivot, tooltip on professional attributes)… --}}
          @foreach ($attributeSpecs as $spec)
            <div class="row">
              <div class="k">
                {{ $spec['name'] }}
                @if ($spec['tooltip'] !== '')
                  <span class="pd-spec-tip" tabindex="0" role="note" aria-label="{{ $spec['tooltip'] }}"><span class="i">?</span><span class="pop">{{ $spec['tooltip'] }}</span></span>
                @endif
              </div>
              <div class="v">{{ $spec['value'] }}</div>
            </div>
          @endforeach
          {{-- …then the legacy flat rows the seller filled in; no demo rows. --}}
          @foreach ($specs as $key => $val)
            <div class="row"><div class="k">{{ $specLabel((string) $key) }}</div><div class="v">{{ is_array($val) ? implode(', ', $val) : $val }}</div></div>
          @endforeach
        </div>
        @endif
      </div>
      @endif
    </div>

    {{-- ===================== «UNUTMA, BUNU DA AL» ===================== --}}
    {{-- Accessories picked on the product, then one product per complement class
         (App\Services\Complements). Above «Oxşar məhsullar». --}}
    @if ($complements->isNotEmpty())
    <div class="pd-section">
      @include('pages.partials.complements-block', ['complements' => $complements])
    </div>
    @endif

    {{-- ===================== RATING / REVIEWS ===================== --}}
    @if (false)
    {{-- Müştəri qiymətləndirməsi bölməsi hazırda göstərilmir. --}}
    @if ($reviewsCount > 0)
    <div class="pd-section" id="reviews">
      <div class="sec-tag"><span class="line"></span><p>{{ t('product.reviews.tag') }}</p></div>
      <div class="sec-title mb-6">{{ t('product.reviews.title') }}</div>

      <div class="flex gap-10 max-[900px]:flex-col">
        {{-- Rating summary --}}
        <div class="flex w-[240px] shrink-0 flex-col items-center gap-3 max-[900px]:w-full max-[900px]:flex-row max-[900px]:justify-center">
          <p class="text-[48px] font-bold leading-none text-ink">{{ number_format($product->averageRating, 1) }}</p>
          <x-ui.stars :rating="$product->averageRating" />
          <p class="text-sm text-black/50">{{ $reviewsCount }} {{ t('common.reviews') }}</p>
        </div>

        {{-- Rating bars --}}
        <div class="flex flex-1 flex-col gap-2">
          @for ($star = 5; $star >= 1; $star--)
            @php $count = $dist[$star]; $pct = $totalRatings > 0 ? ($count / $totalRatings) * 100 : 0; @endphp
            <div class="flex items-center gap-3">
              <span class="w-8 text-right text-sm font-medium text-ink">{{ $star }} ★</span>
              <div class="h-2 flex-1 rounded-full bg-black/8">
                <div class="h-2 rounded-full bg-yellow" style="width: {{ $pct }}%"></div>
              </div>
              <span class="w-8 text-sm text-black/50">{{ $count }}</span>
            </div>
          @endfor
        </div>
      </div>

      {{-- Review cards --}}
      <div class="mt-8 flex flex-col gap-4">
        @foreach ($product->reviews->take(5) as $review)
          <div class="rounded border border-black/8 bg-white p-5">
            <div class="mb-2 flex items-center gap-3">
              <span class="flex size-9 items-center justify-center rounded-full bg-[#f5f7f9] text-xs font-bold text-ink">{{ mb_strtoupper(mb_substr($review->user?->first_name ?? 'A', 0, 1) . mb_substr($review->user?->last_name ?? '', 0, 1)) }}</span>
              <div>
                <p class="text-sm font-semibold text-ink">{{ $review->user?->first_name }} {{ $review->user?->last_name }}</p>
                <p class="text-xs text-black/40">{{ $review->created_at->diffForHumans() }}</p>
              </div>
              <div class="ml-auto"><x-ui.stars :rating="$review->rating" size="sm" /></div>
            </div>
            @if ($review->comment)
              <p class="text-sm leading-[1.6] text-black/60">{{ $review->comment }}</p>
            @endif
          </div>
        @endforeach
      </div>
    </div>
    @endif
    @endif

  </div></div>
</section>

{{-- ===================== SIMILAR PRODUCTS ===================== --}}
{{-- Nothing to recommend in this category — the whole section stays out of the page. --}}
@if ($related->isNotEmpty())
<div class="wrap"><div class="inner section">
  <x-section-head :tag="t('product.similar.tag')" :title="t('product.similar.title')"
                  :more="$product->category ? route('catalog', ['category' => $product->category->slug ?? $product->category->id]) : route('catalog')" :more-label="t('common.view_all')" />
  <div class="grid4" id="simGrid">
    @foreach ($related as $rel)
      <x-pcard
          :href="route('product.show', $rel->slug)"
          :product="$rel"
          :img="$rel->mainImageUrl"
          :cat="$rel->category?->name"
          :name="$rel->name"
          :now="number_format($rel->price, 2) . ' ₼'"
          :old="$rel->old_price && $rel->old_price > $rel->price ? number_format($rel->old_price, 2) . ' ₼' : null"
          :off="$rel->old_price && $rel->old_price > $rel->price ? '-' . round((1 - $rel->price / $rel->old_price) * 100) . '%' : null"
          :rate="$rel->reviewsCount > 0 ? number_format($rel->averageRating, 1) : null"
          :reviews="$rel->reviewsCount > 0 ? $rel->reviewsCount . ' ' . t('product.similar.reviews') : null" />
    @endforeach
  </div>
</div></div>
@endif

{{-- ===================== SPECIALISTS FOR THIS CLASS ===================== --}}
{{-- Only the trade that installs this class (sub_categories.specialist_specialty_id —
     TZ Tamamlayıcı məhsullar §3): laminate shows laminate fitters, not tilers. A class
     with no trade (a sofa, a vase) or nobody of that trade yet shows no block. A
     made-to-order furniture class points at «Mebel şirkətləri» (§4). --}}
@if ($specialists->isNotEmpty())
@php
    $forFurniture = $specialistsKind === \App\Enums\SpecialistCategory::FurnitureCompany;
@endphp
<div class="wrap"><div class="inner section">
  <x-section-head :tag="t('product.specialists.tag')"
                  :title="$forFurniture ? t('product.specialists.title_furniture') : t('product.specialists.title')"
                  :more="route('specialists', ['spec' => $specialty->id])" />
  <div class="grid4" id="specGrid">
    @foreach ($specialists as $s)
      <x-scard :href="route('specialist.show', $s)"
               :bg="['#f5fbff', '#fdf5ff', '#f5fffb', '#fff5f5'][$loop->index % 4]"
               :avatar="$s->avatar_path ? storage_url($s->avatar_path) : ($s->user?->avatar ?? '/assets/icon-user.svg')"
               :role="$s->craft_label"
               :rate="null"
               :reviews="null"
               :name="$s->user?->name"
               :exp="$s->experience_years ? $s->experience_years . ' ' . t('home.specialists.years') : null"
               :proj="($s->portfolio_count ?? 0) . ' ' . t('home.specialists.projects')" />
    @endforeach
  </div>
</div></div>
@endif
</x-layout>
