@extends('layouts.tenant')

@php $title = __('lf.LF_navigation_menu_public_services'); @endphp
@section('title', $title.' | '.$tenant->name)
@section('tenant_page_class', 'has-page-hero')

@section('page_hero')
    @include('tenant.partials.info-hero', ['description' => __('lf.LF_site_services_description', ['tenant' => $tenant->name]), 'icon' => 'classes'])
@endsection

{{-- A way of learning is listed only when the tenant has something open in it. --}}
@section('content')
@php
    $services = array_filter([
        ['self_paced', 'courses', $selfPacedCount, route('tenant.courses.index', ['type' => 'self_paced'])],
        ['class', 'classes', $classCount, route('tenant.courses.index', ['type' => 'class'])],
        ['exam', 'exams', $examCount, route('tenant.assessments')],
    ], fn (array $service): bool => $service[2] > 0);
@endphp
    <div class="lf-info">
        <section class="lf-info-section">
            <h2>{{ __('lf.LF_site_services_list_title') }}</h2>
            @if ($services === [])
                <p class="lf-info-empty" role="status">{{ __('lf.LF_site_services_empty', ['tenant' => $tenant->name]) }}</p>
            @else
                <div class="lf-info-grid">
                    @foreach ($services as [$key, $icon, $count, $url])
                        <article class="lf-info-card" data-info-service="{{ $key }}">
                            <span class="lf-info-card__icon">{!! \App\Support\LearnerHubIcon::svg($icon) !!}</span>
                            <h3>{{ __('lf.LF_site_services_'.$key.'_title') }}</h3>
                            <p>{{ __('lf.LF_site_services_'.$key.'_text') }}</p>
                            <a class="lf-info-link" href="{{ $url }}">{{ trans_choice('lf.LF_site_services_'.$key.'_link', $count, ['count' => $count]) }} <span aria-hidden="true">→</span></a>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="lf-info-section">
            <h2>{{ __('lf.LF_site_services_steps_title') }}</h2>
            <ol class="lf-info-steps">
                @foreach (range(1, 4) as $number)
                    <li>
                        <span class="lf-info-steps__no" aria-hidden="true">{{ $number }}</span>
                        <h3>{{ __('lf.LF_site_services_step_'.$number.'_title', ['tenant' => $tenant->name]) }}</h3>
                        <p>{{ __('lf.LF_site_services_step_'.$number.'_text') }}</p>
                    </li>
                @endforeach
            </ol>
            @if ($examCount > 0)
                <p class="lf-info-note">{{ __('lf.LF_site_services_exam_note') }}</p>
            @endif
        </section>

        @include('tenant.partials.info-cta')
    </div>
@endsection
