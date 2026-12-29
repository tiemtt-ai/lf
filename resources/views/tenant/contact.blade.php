@extends('layouts.tenant')

@php $title = __('lf.LF_navigation_menu_public_contact'); @endphp
@section('title', $title.' | '.$tenant->name)
@section('tenant_page_class', 'has-page-hero')

@section('page_hero')
    @include('tenant.partials.info-hero', ['description' => __('lf.LF_site_contact_description', ['tenant' => $tenant->name]), 'icon' => 'contact'])
@endsection

{{-- Phone and email come from the tenant's Organization page (ADR-0045 D5), like the footer; an empty one is left out. --}}
@section('content')
    <div class="lf-info">
        <section class="lf-info-section">
            <h2>{{ __('lf.LF_site_contact_channels_title') }}</h2>
            @if (blank($tenant->phone) && blank($tenant->email))
                <p class="lf-info-empty" role="status">{{ __('lf.LF_site_contact_empty', ['tenant' => $tenant->name]) }}</p>
            @else
                <div class="lf-info-grid">
                    @if (filled($tenant->phone))
                        <article class="lf-info-card" data-info-contact="phone">
                            <h3>{{ __('lf.LF_site_contact_phone') }}</h3>
                            <a class="lf-info-contact" href="tel:{{ preg_replace('/[^0-9+]/', '', $tenant->phone) }}">{{ $tenant->phone }}</a>
                            <p>{{ __('lf.LF_site_contact_phone_help') }}</p>
                        </article>
                    @endif
                    @if (filled($tenant->email))
                        <article class="lf-info-card" data-info-contact="email">
                            <h3>{{ __('lf.LF_site_contact_email') }}</h3>
                            <a class="lf-info-contact" href="mailto:{{ $tenant->email }}">{{ $tenant->email }}</a>
                            <p>{{ __('lf.LF_site_contact_email_help') }}</p>
                        </article>
                    @endif
                </div>
            @endif
        </section>

        <section class="lf-info-section">
            <h2>{{ __('lf.LF_site_contact_prepare_title') }}</h2>
            <ul class="lf-info-list">
                @foreach (range(1, 3) as $number)
                    <li>{{ __('lf.LF_site_contact_prepare_'.$number) }}</li>
                @endforeach
            </ul>
        </section>

        <section class="lf-info-section">
            <h2>{{ __('lf.LF_site_contact_faq_title') }}</h2>
            <dl class="lf-info-faq">
                @foreach (range(1, 3) as $number)
                    <div>
                        <dt>{{ __('lf.LF_site_contact_faq_'.$number.'_title') }}</dt>
                        <dd>
                            {{ __('lf.LF_site_contact_faq_'.$number.'_text', ['tenant' => $tenant->name]) }}
                            @guest
                                @if ($number === 2)
                                    <a class="lf-info-link" href="{{ route('password.request') }}">{{ __('lf.LF_site_contact_faq_2_link') }} <span aria-hidden="true">→</span></a>
                                @endif
                            @endguest
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>
@endsection
