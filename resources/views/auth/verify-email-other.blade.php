<x-auth-layout :title="__('lf.LF_auth_verify_other_title')">
    <section class="auth-card auth-notice-card" aria-labelledby="verify-other-title">
        <div class="auth-page-heading">
            <h1 id="verify-other-title">{{ __('lf.LF_auth_verify_other_title') }}</h1>
        </div>

        <p class="auth-description">
            {{ __('lf.LF_auth_verify_other_message', ['email' => auth()->user()->email]) }}
        </p>

        <div class="auth-actions">
            <form method="POST" action="{{ route('logout') }}">
                @csrf

                <button class="auth-button" type="submit">{{ __('lf.LF_navigation_menu_student_logout') }}</button>
            </form>

            <a class="auth-link-button" href="{{ route('dashboard') }}">{{ __('lf.LF_auth_verify_other_stay') }}</a>
        </div>
    </section>
</x-auth-layout>
