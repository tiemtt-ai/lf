@extends('layouts.tenant')

@php $title = __('lf.LF_navigation_menu_public_teachers'); @endphp
@section('title', $title.' | '.$tenant->name)
@section('tenant_page_class', 'has-page-hero')

@section('page_hero')
    @include('tenant.partials.info-hero', ['description' => __('lf.LF_site_teachers_description', ['tenant' => $tenant->name]), 'icon' => 'teachers'])
@endsection

{{-- Names and public courses only; a teacher's photo and contact details are private (ADR-0044). --}}
@section('content')
    <div class="lf-info">
        @if ($teachers->isEmpty())
            <p class="lf-info-empty" role="status">{{ __('lf.LF_site_teachers_empty', ['tenant' => $tenant->name]) }}</p>
        @else
            <div class="lf-info-grid is-list">
                @foreach ($teachers as $teacher)
                    <article class="lf-info-card" data-info-teacher>
                        <header class="lf-info-teacher">
                            <span class="lf-info-teacher__initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($teacher->name, 0, 1)) }}</span>
                            <div>
                                <h2>{{ $teacher->name }}</h2>
                                <p>{{ trans_choice('lf.LF_site_teachers_course_count', $teacher->courses->count(), ['count' => $teacher->courses->count()]) }}</p>
                            </div>
                        </header>
                        <ul class="lf-info-teacher__courses">
                            @foreach ($teacher->courses as $course)
                                <li><a href="{{ route('tenant.courses.show', $course->slug) }}">{{ $course->title }}</a></li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>
        @endif

        @include('tenant.partials.info-cta')
    </div>
@endsection
