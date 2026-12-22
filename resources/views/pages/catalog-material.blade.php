{{--
  Cross-class material page (TZ «Kataloq — yekun» §8): /catalog?material=akril-das.
  Every product whose class's material attribute answers this dictionary slug, one
  block per class; the block links to the class page filtered by that material.
--}}
<x-layout page="catalog" :title="t('catalog.material.title', ['name' => $materialName]) . ' — ARCHİ'">
<main class="wrap catalog">

  <x-ui.breadcrumbs class="cat-crumbs" :items="[
      ['label' => t('common.home'), 'href' => route('home')],
      ['label' => t('common.catalog'), 'href' => route('catalog')],
      ['label' => $materialName],
  ]" />

  <div class="cat-head">
    <div class="cat-head-l">
      <x-ui.eyebrow variant="flat" class="mb-3.5" :label="t('catalog.head.eyebrow')" />
      <div class="title-row">
        <h1>{{ t('catalog.material.title', ['name' => $materialName]) }}</h1>
        <span class="count">{{ $blocks->sum('count') }}</span>
      </div>
      <p class="cat-mat-lead">{{ t('catalog.material.lead') }}</p>
    </div>
  </div>

  @if ($blocks->isEmpty())
    <p class="cat-empty">{{ t('catalog.material.empty') }}</p>
  @endif

  @foreach ($blocks as $block)
    <section class="cat-mat-block">
      <div class="cat-mat-head">
        <h2>{{ $block['class']->name }} <span class="n">{{ $block['count'] }}</span></h2>
        <a class="cat-mat-more" href="{{ $block['href'] }}">{{ t('catalog.material.all_in_class') }}</a>
      </div>
      <div class="cat-grid">
        @foreach ($block['products'] as $product)
          <x-pcard
              :href="route('product.show', $product->slug)"
              :product="$product"
              :img="$product->mainImageUrl"
              :cat="$product->category?->name"
              :name="$product->name"
              :now="number_format($product->price, 2, '.', '') . ' ₼'"
              :old="$product->old_price && $product->old_price > $product->price ? number_format($product->old_price, 2, '.', '') . ' ₼' : null"
              :off="$product->old_price && $product->old_price > $product->price && $product->discount_percent ? '-' . $product->discount_percent . '%' : null"
              :rate="$product->averageRating ? number_format($product->averageRating, 1, '.', '') : null"
              :reviews="$product->reviewsCount ? $product->reviewsCount : null" />
        @endforeach
      </div>
    </section>
  @endforeach

</main>
</x-layout>
