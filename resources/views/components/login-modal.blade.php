{{--
  Shared login modal (.lm-*), rendered by the layout on every page.

  The navbar "sign in" link (.signin .txt) and any [data-login] element open it from
  resources/js/shared/login-modal.js; the link keeps href="{{ route('login') }}" so the
  standalone /login page stays the no-JS fallback.
  Styles: resources/css/pages/login.css · strings: lang/{az,ru,en}/login.php
--}}
<div class="lm-overlay" id="lmOverlay" data-on="false" role="dialog" aria-modal="true" aria-labelledby="lmTitle">
  <div class="lm-dialog">
    <button class="lm-close" id="lmClose" type="button" aria-label="{{ t('login.modal.close') }}">&times;</button>
    <div class="lm-head">
      <div class="tag"><span class="line"></span><p>{{ t('login.head.tag') }}</p></div>
      <h2 id="lmTitle">{{ t('login.head.title') }}</h2>
      <p class="sub">{{ t('login.head.subtitle') }}</p>
    </div>
    {{-- method/action: a submit before the JS module hydrates must POST, never put the
         password in a GET URL. login-modal.js intercepts and posts JSON to the same action. --}}
    <form class="lm-form" id="lmForm" method="post" action="{{ route('login.store') }}" data-success="{{ t('login.success') }}">
      @csrf
      <div class="lm-field"><label for="lmIdentifier">{{ t('login.form.identifier_label') }}</label><input id="lmIdentifier" name="identifier" type="text" autocomplete="username" placeholder="{{ t('login.form.identifier_placeholder') }}" required></div>
      <div class="lm-field"><label for="lmPassword">{{ t('login.form.password_label') }}</label><input id="lmPassword" name="password" type="password" autocomplete="current-password" placeholder="{{ t('login.form.password_placeholder') }}" required></div>
      <div class="lm-row">
        <label class="rem"><input type="checkbox" name="remember"> {{ t('login.form.remember') }}</label>
        <a href="{{ route('password.request') }}">{{ t('login.form.forgot') }}</a>
      </div>
      <button class="lm-submit" type="submit">{{ t('login.form.submit') }}</button>
      <p class="lm-alt">{{ t('login.form.no_account') }} <a href="{{ route('register') }}">{{ t('login.form.sign_up') }}</a></p>
    </form>
  </div>
</div>

{{-- Translated texts for failed auth requests with no field errors (419 session expired,
     429 too many attempts, 5xx) — read by failureMessage() in resources/js/shared/auth.js
     for every auth form on the page (login, register, reset, password change). --}}
<span hidden id="authMsgs"
      data-expired="{{ t('auth.err_expired') }}"
      data-throttle="{{ t('auth.err_throttle') }}"
      data-server="{{ t('auth.err_server') }}"></span>
