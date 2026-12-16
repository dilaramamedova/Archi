{{--
  «Unutma, bunu da al» (TZ Tamamlayıcı məhsullar 04.12.2026 §2) — on the product page and,
  fetched from /cart/complements, on the cart page. Expects $complements: the items of
  App\Services\Complements ({product, class, required}); renders nothing when empty.

  Each card: the product card, a «Mütləq» mark for a required class, «Səbətə əlavə et»
  (resources/js/shared/complements.js writes it into the same localStorage cart as the
  product page) and «Hamısına bax» to the complement class.
--}}
@if ($complements->isNotEmpty())
<section class="cmp" data-complements>
  <div class="sec-tag"><span class="line"></span><p>{{ t('product.complements.tag') }}</p></div>
  <div class="sec-title mb-2.5">{{ t('product.complements.title') }}</div>
  <p class="pdb-lead">{{ t('product.complements.lead') }}</p>

  <div class="cmp-cards">
    @foreach ($complements as $item)
      @php
          /** @var \App\Models\Product $cp */
          $cp = $item['product'];
          $cpUnit = $cp->sale_unit ?: $cp->unit;
          $cpUnitName = $cpUnit ? mb_strtolower((string) t('business-product-edit.pricing.units.'.$cpUnit)) : '';
          $cpBadges = [['label' => $cp->stockBadge()]];
          if ($item['required']) {
              array_unshift($cpBadges, ['label' => t('product.complements.required'), 'mine' => true, 'class' => 'cmp-req']);
          }
      @endphp
      <div class="cmp-item" data-required="{{ $item['required'] ? 'true' : 'false' }}">
        <x-pcard :product-id="$cp->id" :href="route('product.show', $cp->slug)"
                 :img="$cp->mainImageUrl"
                 :badges="$cpBadges"
                 :rate="$cp->reviewsCount > 0 ? number_format($cp->averageRating, 1) : null"
                 :reviews="$cp->reviewsCount > 0 ? $cp->reviewsCount . ' ' . t('product.fbt.card_reviews') : null"
                 :cat="$item['class']?->name ?? $cp->category?->name"
                 :name="$cp->name"
                 :now="$cp->priceLabel()"
                 :old="$cp->oldPriceLabel()"
                 :off="$cp->discountLabel()" />
        <div class="cmp-actions">
          <button type="button" class="cmp-add" data-cmp-add
                  data-product-id="{{ $cp->id }}"
                  data-name="{{ $cp->name }}"
                  data-cat="{{ $item['class']?->name ?? $cp->category?->name }}"
                  data-cart-price="{{ number_format((float) $cp->salePrice(), 2, '.', '') }}"
                  data-cart-qty="{{ max(1, (int) $cp->min_order) }}"
                  data-cart-unit="{{ $cpUnitName }}"
                  data-cart-brand="{{ $cp->brand?->name ?? $cp->category?->name ?? t('common.site_name') }}"
                  data-cart-img="{{ $cp->mainImageUrl }}"
                  data-cart-stock="{{ $cp->stockBadge() }}"
                  data-label-added="{{ t('product.info.added') }}"
                  data-label-in-cart="{{ t('product.info.in_cart') }}">
            <img src="/assets/icon-cart.svg" alt=""><span>{{ t('product.complements.add') }}</span>
          </button>
          @if ($item['class'])
            <a class="cmp-all" href="{{ route('catalog', ['class' => $item['class']->slug]) }}">{{ t('product.complements.view_all') }}</a>
          @endif
        </div>
      </div>
    @endforeach
  </div>
</section>
@endif
