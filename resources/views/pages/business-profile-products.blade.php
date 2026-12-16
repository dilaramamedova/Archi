{{-- Business cabinet — products (Figma 1105:24229). Dynamic: rows come from
     BusinessProductController@index ($products paginated, $categories, $counts). --}}
<x-layout page="business-profile-products" :title="t('business-profile-products.title')" bodyClass="bg-gray-soft2">

@php
  $businessNav = [
    ['key' => 'orders', 'route' => 'business.orders'],
    ['key' => 'company', 'route' => 'business.profile.company'],
    ['key' => 'contact', 'route' => 'business.profile.contact'],
    ['key' => 'showrooms', 'route' => 'business.profile.showrooms', 'count' => 'showrooms_count', 'count_value' => auth()->user()->sellerProfile?->showrooms()->count() ?? 0],
    ['key' => 'products', 'route' => 'business.profile.products', 'count' => 'products_count', 'count_value' => $counts['all']],
    ['key' => 'inventory', 'route' => 'business.inventory'],
    ['key' => 'security', 'route' => 'business.profile.security'],
  ];
@endphp
<x-cabinet.shell ns="business-profile-products" active="products" class="bpp-page"
    :nav-items="$businessNav" :show-status="false">

  <x-cabinet.card
      layout="row"
      gap="gap-3.5"
      :title="t('business-profile-products.nav.products')">
    <x-slot:action>
      {{-- A seller may own at most MAX_PRODUCTS_PER_SELLER products, so the entry point
           has to disappear at the cap rather than lead to a form that 422s. --}}
      @if (($quota['reached'] ?? false))
        <span class="text-[13px] font-medium text-black/45">
          {{ t('business-product-edit.limit.reached', ['limit' => $quota['limit']]) }}
        </span>
      @else
        <x-ui.button variant="primary" class="cab-btn-add" :href="route('business.products.create')">{{ t('business-profile-products.list.add') }}</x-ui.button>
      @endif
    </x-slot:action>

    @php
      $tOr = function (string $key, string $fallback, array $replace = []) {
          $v = t($key, $replace);
          return is_string($v) && $v !== $key ? $v : strtr($fallback, array_combine(
              array_map(fn ($k) => ':'.$k, array_keys($replace)),
              array_map('strval', array_values($replace)),
          ));
      };
    @endphp

    {{-- The allowance counts every product the seller owns — drafts and rejected ones
         too — so the page says so, and that deleting one frees its slot. Admins have
         no limit (limit null) and see nothing. --}}
    @if (isset($quota) && $quota['limit'] !== null)
      <p class="text-[13px] leading-[normal] text-black/50">
        @unless ($quota['reached'])
          {{ t('business-product-edit.limit.remaining', [
              'remaining' => $quota['remaining'],
              'used' => $quota['used'],
              'limit' => $quota['limit'],
          ]) }}
        @endunless
        {{ $tOr('business-product-edit.limit.note', 'Bir satıcı ən çoxu :limit məhsul yerləşdirə bilər (qaralamalar və rədd edilənlər daxil). Məhsulu silmək yer boşaldır.', ['limit' => $quota['limit']]) }}
      </p>
    @endif

    {{-- Filters: server-side via GET. Status chips only. --}}
    @php $curStatus = is_string(request('status')) ? request('status') : null; @endphp
    <div class="flex flex-wrap gap-2">
      @foreach ([
        'all' => t('business-inventory.filters.all') . ' · ' . $counts['all'],
        'pending' => t('business-product-edit.badge.pending') . ' · ' . $counts['pending'],
        'rejected' => t('business-product-edit.badge.rejected') . ' · ' . $counts['rejected'],
      ] as $sk => $label)
        @php $isActive = ($sk === 'all' && ! $curStatus) || $curStatus === $sk; @endphp
        <a href="{{ route('business.profile.products', array_filter(['status' => $sk === 'all' ? null : $sk])) }}"
           class="flex h-[34px] items-center rounded px-3.5 text-[13px] transition
                  {{ $isActive ? 'bg-[#111] font-semibold text-white' : 'border border-black/15 bg-white font-medium text-black/70 hover:border-black/40' }}">
          {{ $label }}
        </a>
      @endforeach
    </div>

    @forelse ($products as $product)
      @php
        $modStatus = $product->is_visible ? $product->moderation_status : 'draft';
        $badgeTone = match ($modStatus) { 'approved' => 'ok', 'rejected' => 'error', 'pending' => 'warn', default => 'muted' };
      @endphp
      <x-cabinet.row data-product-id="{{ $product->id }}">
        <div class="bpp-thumb"><img src="{{ $product->mainImageUrl ?? '/assets/product-marble-tile.png' }}" alt=""></div>
        <div class="bpp-info">
          <p class="n">{{ $product->name }}</p>
          <p class="c">{{ $product->category?->name ?? '—' }}@if($product->sku) · {{ $product->sku }}@endif</p>
        </div>
        <p class="bpp-price">{{ $product->priceLabel() }}</p>
        <x-ui.badge :tone="$badgeTone === 'error' ? 'warn' : $badgeTone" size="sm">{{ t('business-product-edit.badge.' . $modStatus) }}</x-ui.badge>
        <x-ui.toggle
            :on="$product->is_visible"
            size="sm"
            tone="ok"
            data-visibility-toggle
            data-product-id="{{ $product->id }}"
            :aria-label="t('business-profile-products.list.toggle')" />
        <x-ui.button variant="outline" class="cab-btn-edit items-start text-xs" :href="route('business.products.edit', $product)">{{ t('business-profile-products.list.edit') }}</x-ui.button>
        <button type="button" class="bpp-del" data-product-delete data-product-id="{{ $product->id }}"
                data-confirm="{{ $tOr('business-product-edit.delete.confirm', '«:name» məhsulu silinsin? Bu əməliyyat geri qaytarıla bilməz.', ['name' => (string) $product->name]) }}"
                data-confirm-text="{{ $tOr('business-product-edit.delete.button', 'Sil') }}"
                aria-label="{{ $tOr('business-product-edit.delete.button', 'Sil') }}"
                title="{{ $tOr('business-product-edit.delete.button', 'Sil') }}">
          <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/></svg>
        </button>
      </x-cabinet.row>
    @empty
      <p class="bpp-empty">{{ t('business-profile-products.list.empty') }}</p>
    @endforelse

    @if ($products->hasPages())
      {{-- w-full is required, not decorative: `.cab-card` is a flex column with
           align-items:flex-start, so without it this box shrinks to its content and
           justify-center centres inside ~50px — the pagination ends up hard left. --}}
      <div class="flex w-full justify-center pt-2">{{ $products->links() }}</div>
    @endif
  </x-cabinet.card>

</x-cabinet.shell>

</x-layout>
