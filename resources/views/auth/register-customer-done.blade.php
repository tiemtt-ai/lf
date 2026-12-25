@extends('layouts.public')

@php($title = __('lf.LF_auth_register_done_title', ['name' => $registration['name']]))
@section('title', $title)

@section('content')
    <section class="public-register">
        <div class="public-container">
            <div class="public-register-card" aria-labelledby="registration-done-title">
                <h1 id="registration-done-title">{{ $title }}</h1>

                @if ($registration['mail_sent'])
                    <p class="public-register-intro">{{ __('lf.LF_auth_register_done_mail_sent', ['email' => $registration['email']]) }}</p>
                @else
                    <div class="public-alert-danger" role="alert">{{ __('lf.LF_auth_register_done_mail_failed', ['email' => $registration['email']]) }}</div>
                @endif

                <section class="public-register-section" aria-labelledby="registration-done-address">
                    <header class="public-register-section-header">
                        <h2 id="registration-done-address">{{ __('lf.LF_auth_register_done_address') }}</h2>
                        <p>{{ __('lf.LF_auth_register_done_address_help', ['login' => $loginUrl]) }}</p>
                    </header>
                    <p class="public-register-address"><a href="{{ $address }}">{{ $address }}</a></p>
                    <p class="public-form-help">{{ __('lf.LF_auth_register_done_deadline') }}</p>
                </section>

                <div class="public-register-actions">
                    <a class="public-button" href="{{ $loginUrl }}">{{ __('lf.LF_auth_register_done_login') }}</a>
                </div>
            </div>
        </div>
    </section>
@endsection
