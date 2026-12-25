@extends('layouts.app')

@section('title', __('lf.LF_auth_login_title').' - '.\App\Support\TenantContext::customer()?->name)
@section('body_class', 'lf-login-page')
@section('vite')
    @vite(['resources/css/auth.css', 'resources/js/app.js'])
@endsection

@section('app_shell')
    @include('partials.auth.backoffice-header')
    <main class="lf-login-main">
        <section class="lf-login-panel" aria-labelledby="login-title">
            <h1 id="login-title">{{ __('lf.LF_auth_login_system_title') }}</h1>
            <p class="lf-login-description">{{ __('lf.LF_auth_login_system_description') }}</p>
            <x-auth-session-status class="lf-login-status" :status="session('status')" />
            <form method="POST" action="{{ route('login') }}">
                @csrf

                <div class="lf-login-field">
                    <label class="lf-login-label" for="email">{{ __('lf.LF_auth_login_username') }}</label>
                    <div class="lf-login-input-wrap">
                        <input id="email"
                               class="lf-login-input"
                               type="email"
                               name="email"
                               value="{{ old('email') }}"
                               placeholder="{{ __('lf.LF_auth_login_username_placeholder') }}"
                               required
                               autofocus
                               autocomplete="username"
                               aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                               @if ($errors->has('email')) aria-describedby="login-email-error" @endif>
                    </div>
                    <x-input-error id="login-email-error" :messages="$errors->get('email')" class="lf-login-error" />
                </div>

                <div class="lf-login-field" x-data="{ showPassword: false }">
                    <label class="lf-login-label" for="password">{{ __('lf.LF_auth_login_password') }}</label>
                    <div class="lf-login-input-wrap">
                        <input id="password"
                               class="lf-login-input lf-login-password"
                               type="password"
                               x-bind:type="showPassword ? 'text' : 'password'"
                               name="password"
                               placeholder="{{ __('lf.LF_auth_login_password_placeholder') }}"
                               required
                               autocomplete="current-password"
                               aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                               @if ($errors->has('password')) aria-describedby="login-password-error" @endif>
                        <button class="lf-login-password-toggle"
                                type="button"
                                x-on:click="showPassword = ! showPassword"
                                x-bind:aria-pressed="showPassword.toString()"
                                x-bind:aria-label="showPassword ? @js(__('lf.LF_auth_login_hide_password')) : @js(__('lf.LF_auth_login_show_password'))">
                            <svg x-show="! showPassword" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M3 3l18 18M10.6 10.7a2 2 0 002.7 2.7M9.9 4.2A10.8 10.8 0 0112 4c5 0 8.7 4.2 9.7 6.4a3.8 3.8 0 010 3.2 13.8 13.8 0 01-2 3M6.2 6.3A14 14 0 002.3 10.4a3.8 3.8 0 000 3.2C3.3 15.8 7 20 12 20c1.4 0 2.7-.3 3.8-.8"
                                      stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                            <svg x-show="showPassword" x-cloak viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M2.3 10.4C3.3 8.2 7 4 12 4s8.7 4.2 9.7 6.4a3.8 3.8 0 010 3.2C20.7 15.8 17 20 12 20s-8.7-4.2-9.7-6.4a3.8 3.8 0 010-3.2z"
                                      stroke="currentColor" stroke-width="2"/>
                                <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/>
                            </svg>
                        </button>
                    </div>
                    <x-input-error id="login-password-error" :messages="$errors->get('password')" class="lf-login-error" />
                </div>

                <div class="lf-login-options">
                    <label class="lf-login-remember" for="remember_me">
                        <input id="remember_me" type="checkbox" name="remember">
                        <span>{{ __('lf.LF_auth_login_remember') }}</span>
                    </label>
                    <a class="lf-login-forgot" href="{{ route('admin.password.request') }}">{{ __('lf.LF_auth_login_forgot_password') }}</a>
                </div>

                <button class="lf-login-submit" type="submit">{{ __('lf.LF_auth_login_title') }}</button>

            </form>
        </section>
    </main>
    <footer class="lf-login-footer">{{ __('lf.LF_common_footer_common_copyright') }}</footer>
@endsection
