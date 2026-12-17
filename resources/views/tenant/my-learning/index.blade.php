@extends('layouts.tenant')

@section('title', __('lf.LF_my_learning_tab_'.$tab).' | '.($tenant?->name ?? __('lf.LF_common_brand_student_name')))

{{-- "Khóa học của tôi" in the standard B2B look (docs/ui-demo/learner-my-learning-design). --}}
@section('content')
@php
    $variant = ['courses' => 'mk', 'classes' => 'mklive', 'exams' => 'exam'][$tab];
    $icon = fn (string $name, int $size = 23) => \App\Support\LearnerHubIcon::svg($name, $size);
    $lock = '<svg class="student-exam-lock" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><path d="M12 14v3"/></svg>';
@endphp
    <section class="student-products student-products--{{ $variant }}">
        @include('tenant.my-learning.partials.hub-nav', ['tab' => $tab])
        @include('tenant.my-learning.partials.learn-notice')
        {{-- "Đã đăng ký" after registering for a test, which leads here (rà UI 2026-12-15). --}}
        @if (session('success'))
            <div class="student-alert is-success" role="status">{{ session('success') }}</div>
        @endif

        @include('tenant.my-learning.partials.live-sessions-block')

        <h1>{{ __('lf.LF_my_learning_tab_'.$tab) }}</h1>
        <p class="student-products__description">{{ __('lf.LF_my_learning_help_'.$tab) }}</p>

        <div class="student-products__tabbar">
            <nav class="student-products__tabs" aria-label="{{ __('lf.LF_my_learning_tab_'.$tab) }}">
                @foreach ($views as $subView)
                    <a href="{{ route('student.courses.index', ['tab' => $tab, 'view' => $subView]) }}" @class(['is-active' => $view === $subView])
                       @if ($view === $subView) aria-current="page" @endif data-learn-view="{{ $subView }}">
                        {{ __('lf.LF_my_learning_view_'.$tab.'_'.$subView) }}
                        <span class="student-products__tab-count">{{ $groups[$subView]->count() }}</span>
                    </a>
                @endforeach
                @unless (in_array('favorite', $views, true))
                    <button type="button" data-coming-soon aria-disabled="true">{{ __('lf.LF_my_learning_view_favorite') }} {!! $lock !!}</button>
                @endunless
            </nav>
            {{-- The filter on the tab row itself, not behind a "Lọc" button (Owner 2026-12-17): a category filters at once,
                 the name on Enter; the category whenever a card below has one, a single category included (Owner 2026-12-17). --}}
            {{-- No "Xóa bộ lọc" (Owner 2026-12-17): the name clears with its own ×, the category with "Tất cả danh mục". --}}
            <form class="student-learn-filter" method="GET" action="{{ route('student.courses.index') }}" role="search"
                  x-data="{ q: '' }" x-init="q = $refs.q.value" data-learn-filter>
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input type="hidden" name="view" value="{{ $view }}">
                <label class="sr-only" for="learn-filter-q">{{ __('lf.LF_my_learning_filter_search_'.$tab) }}</label>
                <span class="student-learn-filter__field">
                    <input id="learn-filter-q" class="student-learn-filter__search" type="search" name="q" value="{{ $filter['q'] }}"
                           placeholder="{{ __('lf.LF_my_learning_filter_placeholder') }}" maxlength="120" x-ref="q" x-model="q">
                    <button type="button" class="student-learn-filter__clear-search" data-learn-filter-clear-search
                            title="{{ __('lf.LF_my_learning_filter_clear_search') }}" aria-label="{{ __('lf.LF_my_learning_filter_clear_search') }}"
                            @if ($filter['q'] === '') hidden @endif x-bind:hidden="q === ''"
                            x-on:click="q = ''; $nextTick(() => {{ $filter['q'] !== '' ? '$el.form.requestSubmit()' : '$refs.q.focus()' }})">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                    </button>
                </span>
                @if ($filter['categories'] !== [] || $filter['category'] !== '')
                    <label class="sr-only" for="learn-filter-category">{{ __('lf.LF_my_learning_filter_category') }}</label>
                    <select id="learn-filter-category" class="student-learn-filter__category" name="category" x-on:change="$el.form.requestSubmit()">
                        {{-- "Danh mục" on a phone, where "Tất cả danh mục" is cut short (Owner 2026-12-17). --}}
                        <option value="" x-data="{ phone: window.matchMedia('(max-width: 575px)') }"
                                x-init="const label = () => $el.textContent = phone.matches ? @js(__('lf.LF_my_learning_filter_all_categories_short')) : @js(__('lf.LF_my_learning_filter_all_categories')); label(); phone.addEventListener('change', label)">{{ __('lf.LF_my_learning_filter_all_categories') }}</option>
                        @foreach ($filter['categories'] as $category)
                            <option value="{{ $category }}" @selected($filter['category'] === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                @endif
            </form>
        </div>
        @if ($filter['count'])
            <p class="student-products__description" data-learn-found>{{ __('lf.LF_my_learning_found', ['count' => $items->count()]) }}</p>
        @endif

        @if ($items->isEmpty())
            <div @class(['my-course-list' => $tab === 'classes', 'student-products__grid' => $tab !== 'classes'])>
                <div class="student-products__empty" role="status">
                    {!! $icon($tab, 48) !!}
                    <p>{{ __($view === 'favorite' ? 'lf.LF_my_learning_empty_favorite' : 'lf.LF_my_learning_empty_'.$tab) }}</p>
                    @if ($tab === 'courses')
                        <a class="sb2b-learn-browse" href="{{ route('tenant.courses.index') }}">{{ __('lf.LF_my_learning_empty_browse_courses') }} <span aria-hidden="true">→</span></a>
                    @elseif ($tab === 'exams')
                        <a class="sb2b-learn-browse" href="{{ route('tenant.assessments') }}">{{ __('lf.LF_my_learning_empty_browse_exams') }} <span aria-hidden="true">→</span></a>
                    @endif
                </div>
            </div>
        @else
            @include('tenant.my-learning.partials.'.($view === 'favorite' ? 'favorites' : $tab), ['items' => $items, 'lock' => $lock, 'icon' => $icon, 'favoriteIds' => $favoriteIds, 'covers' => $covers ?? []])
        @endif
    </section>
@endsection
