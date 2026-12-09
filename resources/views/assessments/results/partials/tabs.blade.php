{{-- Tabs of Kết quả & Chấm bài: all attempts, the "Chờ chấm" view, Lịch hỏi thi and Thống kê. $activeTab: all | pending |
     interviews | statistics. Same look as every page tab (Template tabs, count in ui-tab-count; Owner 2026-11-18).
     Lịch hỏi thi (ADR-0036 Amendment 1.21) shows once the centre uses chặng Nói hẹn giờ; an examiner without the
     results permission sees it alone. $routePrefix may be the results or the interviews prefix. --}}
@php
    $tabsBase = \Illuminate\Support\Str::beforeLast($routePrefix, '.');
    $tabsUser = auth()->user();
    $tabsResults = app(\App\Services\TeacherPermissions::class)->may($tabsUser, 'assessment.authoring', 'assessment.grading');
    $tabsInterviews = \App\Services\Assessment\AssessmentInterviewService::shownTo($tabsUser);
    $tabs = array_filter([
        'all' => $tabsResults ? [route($tabsBase.'.results.index'), __('lf.LF_assessment_result_tab_all')] : null,
        'pending' => $tabsResults ? [route($tabsBase.'.results.index', ['tab' => 'pending']), __('lf.LF_assessment_result_tab_pending')] : null,
        'interviews' => $tabsInterviews ? [route($tabsBase.'.interviews.index'), __('lf.LF_navigation_menu_assessment_interviews')] : null,
        'statistics' => $tabsResults ? [route($tabsBase.'.results.statistics'), __('lf.LF_assessment_statistics_tab')] : null,
    ]);
@endphp
<nav class="course-template-tabs ui-result-tabs" aria-label="{{ __('lf.LF_navigation_menu_assessment_results') }}">
    @foreach ($tabs as $tabKey => [$tabUrl, $tabLabel])
        <a href="{{ $tabUrl }}" @class(['course-template-tab', 'cursor-interaction', 'is-active' => $activeTab === $tabKey]) @if ($activeTab === $tabKey) aria-current="page" @endif>
            {{ $tabLabel }}
            @if ($tabKey === 'pending')<span class="ui-tab-count">{{ $pendingCount ?? 0 }}</span>@endif
        </a>
    @endforeach
</nav>
