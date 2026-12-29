@extends('layouts.tenant')

@php $title = __('lf.LF_navigation_menu_public_about'); @endphp
@section('title', $title.' | '.$tenant->name)
@section('tenant_page_class', 'has-page-hero')

@section('page_hero')
    @include('tenant.partials.info-hero', ['description' => __('lf.LF_site_about_description', ['tenant' => $tenant->name]), 'icon' => 'courses'])
@endsection

{{-- Every figure is counted from what the tenant has on its website; a figure of zero is left out. --}}
@section('content')
@php
    $stats = array_filter(['self_paced' => $selfPacedCount, 'class' => $classCount, 'exam' => $examCount]);
    $methods = [1 => 'courses', 2 => 'classes', 3 => 'results'];
@endphp
    <div class="lf-info">
        <section class="lf-info-section">
            <h2>{{ __('lf.LF_site_about_intro_title', ['tenant' => $tenant->name]) }}</h2>
            <p class="lf-info-lead">{{ __('lf.LF_site_about_intro', ['tenant' => $tenant->name]) }}</p>
            @if ($stats !== [])
                <dl class="lf-info-stats" data-info-stats>
                    @foreach ($stats as $key => $count)
                        <div><dt>{{ __('lf.LF_site_about_stat_'.$key) }}</dt><dd>{{ $count }}</dd></div>
                    @endforeach
                </dl>
            @endif
            @if ($categories->isNotEmpty())
                <h3>{{ __('lf.LF_site_about_subjects') }}</h3>
                <div class="lf-info-chips">
                    @foreach ($categories as $category)
                        <a href="{{ route('tenant.courses.index', ['category' => $category]) }}">{{ $category }}</a>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="lf-info-section">
            <h2>{{ __('lf.LF_site_about_method_title') }}</h2>
            <div class="lf-info-grid">
                @foreach ($methods as $number => $icon)
                    <article class="lf-info-card">
                        <span class="lf-info-card__icon">{!! \App\Support\LearnerHubIcon::svg($icon) !!}</span>
                        <h3>{{ __('lf.LF_site_about_method_'.$number.'_title') }}</h3>
                        <p>{{ __('lf.LF_site_about_method_'.$number.'_text') }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        @include('tenant.partials.info-cta')
    </div>
@endsection
