<x-auth-layout :title="__('lf.LF_auth_verify_resend')">
    <section class="auth-card auth-notice-card" aria-labelledby="verify-email-title">
        <div class="auth-page-heading">
            <h1 id="verify-email-title">{{ __('lf.LF_auth_verify_resend') }}</h1>
        </div>

        @php
            $email = auth()->user()->email;
            $notice = [
                'verification-link-sent' => 'LF_auth_verify_sent',
                'verification-link-failed' => 'LF_auth_verify_failed',
                'verification-link-expired' => 'LF_auth_verify_expired',
                \App\Support\VerificationMail::SENT => 'LF_auth_verify_email_changed',
                \App\Support\VerificationMail::NOT_SENT => 'LF_auth_verify_email_changed_unsent',
            ][session('status')] ?? null;
        @endphp
        @unless ($notice === 'LF_auth_verify_expired')
            <p class="auth-description">
                {{ __('lf.LF_auth_verify_message', ['email' => $email]) }}
            </p>
        @endunless

        @if ($notice)
            <div @class(['auth-session-status auth-notice-status', 'is-error' => in_array($notice, ['LF_auth_verify_expired', 'LF_auth_verify_failed', 'LF_auth_verify_email_changed_unsent'], true)]) role="status">
                {{ __('lf.'.$notice, ['email' => $email]) }}
            </div>
        @endif

        <div class="auth-actions">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf

                <button class="auth-button" type="submit">
                    {{ __('lf.LF_auth_verify_resend') }}
                </button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf

                <button type="submit" class="auth-link-button">
                    {{ __('lf.LF_navigation_menu_student_logout') }}
                </button>
            </form>
        </div>
    </section>
</x-auth-layout>
