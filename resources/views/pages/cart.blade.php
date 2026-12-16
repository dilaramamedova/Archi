{{--
  Cart page. Ported from the old static cart page, where the whole page (item rows, empty
  state and the order summary) was built by an inline script. Everything whose shape
  does not depend on the localStorage cart is server-rendered here, so all strings go
  through t(); only the item rows stay in JS because their count is dynamic.
  The JS-side templates are handed to the module as data-* JSON.
--}}
@php
    // Falls back to the register form labels until the cart-specific keys are seeded.
    $tf = function (string $key, string $fallbackKey) {
        $value = t($key);
        return is_string($value) && $value !== $key ? $value : t($fallbackKey);
    };

    $cities = \App\Http\Controllers\OrderController::deliveryCities();

    // Raw templates (placeholders still in place) for the strings JS composes.
    // `locale` drives Intl number grouping in the module — without it JS would format
    // every locale the Russian way.
    $strings = [
        'locale' => app()->getLocale(),
        'money' => t('cart.money'),
        'unitPrice' => t('cart.items.unit_price'),
        'remove' => t('cart.items.remove'),
        'increase' => t('cart.items.increase'),
        'decrease' => t('cart.items.decrease'),
        'subtotal' => t('cart.summary.subtotal'),
        'deliveryFree' => t('cart.summary.delivery_free'),
        'alertEmpty' => t('cart.alert.empty'),
        'alertDone' => t('cart.alert.done'),
        // Checkout form strings
        'checkoutTitle' => t('cart.checkout_form.title'),
        'checkoutName' => t('cart.checkout_form.name'),
        'checkoutPhone' => t('cart.checkout_form.phone'),
        'checkoutAddress' => t('cart.checkout_form.address'),
        'checkoutCity' => $tf('cart.checkout_form.city', 'register.form.city_label'),
        'checkoutCityPlaceholder' => $tf('cart.checkout_form.city_placeholder', 'register.form.select_placeholder'),
        'checkoutCityReq' => $tf('cart.checkout_form.city_required', 'register.form.select_placeholder'),
        'checkoutNotes' => t('cart.checkout_form.notes'),
        'checkoutSubmit' => t('cart.checkout_form.submit'),
        'checkoutCancel' => t('cart.checkout_form.cancel'),
        'checkoutNameReq' => t('cart.checkout_form.name_required'),
        'checkoutPhoneReq' => t('cart.checkout_form.phone_required'),
        'checkoutAddrReq' => t('cart.checkout_form.address_required'),
        'checkoutError' => t('cart.checkout_form.error'),
        'checkoutSending' => t('cart.checkout_form.sending'),
        // Reused verbatim from the order endpoint, so the cart warns with the same
        // wording the server would answer with. Placeholders stay in place.
        'errOutOfStock' => t('cart.errors.out_of_stock'),
    ];

    $user = auth()->user();
    $authData = $user ? [
        'id' => $user->id,
        'name' => $user->name,
        'phone' => $user->phone ?? '',
        'email' => $user->email ?? '',
    ] : null;

    // product_id => image URL for the server-side cart rows. Lets cart.js show images
    // for localStorage items saved before the `img` field existed.
    $itemImages = $items
        ->mapWithKeys(fn ($item) => [$item->product_id => $item->product?->mainImageUrl])
        ->filter();

    // The account cart as rows cart.js can merge into the localStorage cart, so a
    // logged-in visitor sees the same basket on every device — not only the rows
    // this particular browser saved. `price` is also what the row is *repriced*
    // with: the database is the only price the order will be charged at.
    $serverCart = $items
        ->filter(fn ($item) => $item->product)
        ->map(fn ($item) => [
            'id' => $item->product_id,
            'name' => $item->product->name,
            // One cart unit — a pack, a roll, a board — exactly what the order charges
            // (salePrice), not the catalogue price per m². Mirrors CartController::items().
            'price' => $item->product->salePrice(),
            'unitLabel' => $item->product->saleUnitLabel(),
            'qty' => max(1, (int) $item->quantity),
            'img' => $item->product->mainImageUrl,
            'cat' => $item->product->category?->name ?? '',
            // Made to order: stock does not cap the quantity.
            'stock' => $item->product->isMadeToOrder() ? 9999 : (int) $item->product->stock,
            // The stepper does not go below the seller's minimum (QA 16.12.2026).
            'minOrder' => max(1, (int) $item->product->min_order),
        ])
        ->values();
@endphp
<x-layout page="cart" :title="t('cart.title')">

{{-- mobile geometry follows the 375 frame: 16px gutters, 16/40 page padding and a
     16px rhythm between the crumb trail, the title, the item list and the summary --}}
<section class="min-h-[60vh] bg-gray-soft2 pt-10 pb-20 max-[560px]:pt-4 max-[560px]:pb-10" id="ctPage"
         data-cities="{{ json_encode($cities) }}"
         data-i18n="{{ json_encode($strings) }}"
         data-auth="{{ json_encode($authData) }}"
         data-images="{{ json_encode($itemImages) }}"
         data-server-cart="{{ json_encode($serverCart, JSON_UNESCAPED_UNICODE) }}"
         {{-- The delivery rule comes from OrderController, which is also what charges
              it. The JS used to keep its own copy of the two numbers. --}}
         data-delivery="{{ json_encode($deliveryRule) }}"
         data-url-cart-api="{{ route('api.cart.store') }}"
         data-url-cart-items="{{ route('api.cart.items') }}"
         data-url-cart-remove="{{ url('/api/cart/product') }}"
         data-order-url="{{ route('api.orders.store') }}">
  <div class="wrap-narrow flex flex-col gap-6 max-[560px]:gap-4 max-[560px]:px-4">
    {{-- geometry + type come from the caller; the shared .ui-crumbs owns tone and state.
         leading-5 restores the 20px line-height text-sm pairs with (.ui-crumbs sets
         --tw-leading:normal, which text-sm would otherwise pick up). --}}
    <x-ui.breadcrumbs class="gap-1.5 text-sm leading-5 max-[560px]:text-xs max-[560px]:leading-[15px]" :items="[
        ['label' => t('common.home'), 'href' => route('home')],
        ['label' => t('cart.breadcrumb')],
    ]" />
    <h1 class="text-[30px] font-bold tracking-[-0.4px] text-ink max-[560px]:text-[26px]">{{ t('cart.heading') }}</h1>
    <div class="grid grid-cols-[1fr_380px] items-start gap-6 max-[900px]:grid-cols-1 max-[560px]:gap-4">

      {{-- items: #ctRows is filled by cart.js, #ctEmpty is shown when the cart is empty --}}
      <div id="ctItems">
        <div class="flex flex-col gap-3 max-[560px]:gap-4" id="ctRows"></div>
        <div class="rounded-ds border border-black/10 bg-white px-6 py-[60px] text-center max-[560px]:px-4 max-[560px]:py-10" id="ctEmpty" hidden>
          <p class="mb-5 text-base text-black/55">{{ t('cart.empty.text') }}</p>
          {{-- inline-flex keeps the old inline-block flow inside the centered box;
               overflow-visible keeps the text baseline (a clipped inline box would
               baseline on its bottom edge and grow the line box by ~11px) --}}
          <x-ui.button variant="primary" :hover="false" :href="route('home')" class="inline-flex overflow-visible px-7 py-[13px] font-semibold">{{ t('cart.empty.cta') }}</x-ui.button>
        </div>
      </div>

      {{-- order summary — `top` clears the 140px sticky `.topbar` (+16px gap), same as `.fside` --}}
      <aside class="sticky top-[156px] flex max-h-[calc(100vh-172px)] flex-col gap-4 overflow-y-auto rounded-ds border border-black/10 bg-white p-6 shadow-[0_4px_16px_rgba(0,0,0,0.05)] max-[900px]:static max-[900px]:max-h-none max-[900px]:overflow-visible max-[560px]:gap-3.5 max-[560px]:p-4 max-[560px]:py-5" id="ctSum">
        <h3 class="text-lg font-bold text-ink max-[560px]:text-[17px]">{{ t('cart.summary.title') }}</h3>

        {{-- the figures stay empty until cart.js renders them, so no wrong totals are ever painted --}}
        <div class="flex flex-col gap-2.5 border-t border-black/8 pt-3.5 max-[560px]:gap-3.5">
          <div class="flex justify-between text-sm text-black/65 max-[560px]:text-[13px]"><span id="ctSubLabel"></span><b class="font-semibold text-ink" id="ctSub"></b></div>
          <div class="flex justify-between text-sm text-black/65 max-[560px]:text-[13px]"><span>{{ t('cart.summary.delivery') }}</span><b class="font-semibold text-ink" id="ctDeliv"></b></div>
        </div>

        <div class="flex items-baseline justify-between border-t border-black/10 pt-3.5"><span class="text-base font-bold max-[560px]:text-[15px]">{{ t('cart.summary.total') }}</span><span class="text-[26px] font-bold text-ink max-[560px]:text-2xl" id="ctTotal"></span></div>

        {{-- duration-200 / brightness-.93 keep the old timing over the .ui-btn defaults --}}
        <x-ui.button variant="primary" id="ctCheckout" class="h-[52px] text-base font-semibold duration-200 [font-family:inherit] hover:brightness-[.93] max-[560px]:text-[15px]">{{ t('cart.summary.checkout') }}</x-ui.button>
      </aside>

    </div>

    {{-- «Unutma, bunu da al»: cart.js fetches the block from /cart/complements with the
         cart's product ids after every change of the cart's contents; empty when there
         is nothing to suggest. Full width under the list and the summary so the card
         row gets the same room as on the product page. --}}
    <div id="cartComplements" data-url="{{ route('cart.complements') }}"></div>
  </div>
</section>

</x-layout>
