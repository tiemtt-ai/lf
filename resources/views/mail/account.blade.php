{{-- Verification and password reset mail, in the name of the tenant (App\Support\AccountMail). --}}
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ $tenant }}
</x-mail::header>
</x-slot:header>

# {{ __('lf.LF_auth_mail_'.$kind.'_heading') }}

{{ __('lf.LF_auth_mail_'.$kind.'_body', ['tenant' => $tenant]) }}

<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

{{ __('lf.LF_auth_mail_expires', ['minutes' => $minutes]) }}

{{ __('lf.LF_auth_mail_'.$kind.'_ignore') }}

<x-slot:subcopy>
<x-mail::subcopy>
{{ __('lf.LF_auth_mail_link_help', ['action' => $actionText]) }} <span class="break-all">[{{ $actionUrl }}]({{ $actionUrl }})</span>
</x-mail::subcopy>
</x-slot:subcopy>

<x-slot:footer>
<x-mail::footer>
{{ __('lf.LF_auth_mail_footer', ['tenant' => $tenant, 'platform' => config('app.name')]) }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
