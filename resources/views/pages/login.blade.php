<x-layout page="login" :title="t('login.title')">

<section class="min-h-[60vh] bg-gray-soft2 py-16">
  <div class="mx-auto max-w-[460px] px-7">
    <div class="flex flex-col gap-6 border border-black/12 bg-white p-10 shadow-[-4px_4px_4px_rgba(0,0,0,0.05)] max-[640px]:p-6">
      <div class="flex flex-col gap-2">
        <x-ui.eyebrow :label="t('login.head.tag')" />
        <h1 class="text-[32px] font-semibold tracking-[-0.4px] text-black/90 max-[640px]:text-[26px]">{{ t('login.head.title') }}</h1>
        <p class="text-base leading-[1.5] text-black/55">{{ t('login.head.subtitle') }}</p>
      </div>

      {{-- method/action: without JS (or before it hydrates) the form must POST — a GET
           would put the password in the URL. login.js intercepts and posts JSON. --}}
      <form class="flex flex-col gap-[18px]" id="loginForm" method="post" action="{{ route('login.store') }}" data-success="{{ t('login.success') }}">
        @csrf
        <x-ui.field :label="t('login.form.identifier_label')" for="loginIdentifier">
          <x-ui.input id="loginIdentifier" name="identifier" type="text" :value="is_string(old('identifier')) ? old('identifier') : null" autocomplete="username" :placeholder="t('login.form.identifier_placeholder')" required />
        </x-ui.field>
        <x-ui.field :label="t('login.form.password_label')" for="loginPassword">
          <x-ui.input id="loginPassword" name="password" type="password" autocomplete="current-password" :placeholder="t('login.form.password_placeholder')" required />
        </x-ui.field>
        <div class="flex items-center justify-between text-sm">
          <x-ui.checkbox name="remember">{{ t('login.form.remember') }}</x-ui.checkbox>
          {{-- 44px touch target, matching the shared `.ui-crumbs a` / `.foot-col a`
               convention in app.css — including its `max-width: 900px` scope, so the
               desktop line box is untouched. The rule moves onto the inner span:
               growing the <a> itself drags the underline ~20px clear of the label. --}}
          <a class="text-black/70 max-[900px]:inline-flex max-[900px]:min-h-11 max-[900px]:items-center" href="{{ route('password.request') }}"><span class="border-b border-yellow-line">{{ t('login.form.forgot') }}</span></a>
        </div>
        <x-ui.button variant="primary" type="submit"
                     class="h-[54px] rounded-none text-lg font-semibold duration-200 hover:brightness-[.93] disabled:cursor-default disabled:opacity-55 disabled:hover:brightness-100">{{ t('login.form.submit') }}</x-ui.button>
        <p class="text-center text-[15px] text-black/60">{{ t('login.form.no_account') }} <a class="font-semibold text-ink max-[900px]:inline-flex max-[900px]:min-h-11 max-[900px]:items-center" href="{{ route('register') }}"><span class="border-b-2 border-yellow-line">{{ t('login.form.sign_up') }}</span></a></p>
      </form>
    </div>
  </div>
</section>

</x-layout>
