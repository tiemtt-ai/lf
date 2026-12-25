{{-- Header of the back office door: sign-in, password and verification pages. The tenant's logo, or its name (ADR-0045). --}}
<header class="lf-login-header">
    <div class="lf-login-header-inner">
        <div class="lf-login-heading">
            {{-- A learner sees this header too, while verifying an email. --}}
            @unless (auth()->user()?->role === 'student')
                <span>ADMIN</span>
                <p>{{ __('lf.LF_auth_login_system_management') }}</p>
            @endunless
        </div>
        <div class="lf-login-brand">
            <x-tenant-logo class="lf-login-logo" name-class="lf-login-tenant" />
        </div>
        <div class="lf-login-languages" x-data="{ open: false }" x-on:click.outside="open = false"
             x-on:keydown.escape.stop="open = false; $refs.languageTrigger.focus()">
            <button class="lf-login-language-trigger" type="button" x-ref="languageTrigger"
                    aria-controls="login-language-options" aria-expanded="false" x-bind:aria-expanded="open.toString()"
                    x-on:click="open = ! open" aria-label="{{ __('lf.LF_common_language_switch') }}">
                <x-language-flag :locale="app()->getLocale()" class="lf-login-language-flag" />
                <span>{{ strtoupper(app()->getLocale()) }}</span>
                <span class="lf-login-language-caret" aria-hidden="true"></span>
            </button>
            <div id="login-language-options" class="lf-login-language-options" x-show="open" x-cloak>
                @foreach (['vi', 'en'] as $locale)
                    @continue(app()->getLocale() === $locale)
                    <form method="POST" action="{{ route('language.update', ['locale' => $locale]) }}">
                        @csrf
                        <button type="submit" class="lf-login-language-option" lang="{{ $locale }}" aria-label="{{ __('lf.LF_common_language_'.$locale) }}">
                            <x-language-flag :locale="$locale" class="lf-login-language-flag" />
                            <span>{{ strtoupper($locale) }}</span>
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    </div>
</header>
