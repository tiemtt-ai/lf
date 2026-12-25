<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - {{ $tenantName }}</title>

    @vite(['resources/css/auth.css', 'resources/js/app.js'])
</head>
<body class="auth-page lf-login-page">
@include('partials.auth.backoffice-header')

<main class="auth-main">
    {{ $slot }}
</main>

<footer class="lf-login-footer">{{ __('lf.LF_common_footer_common_copyright') }}</footer>
</body>
</html>
