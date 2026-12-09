{{-- Ngân hàng câu hỏi (ADR-0036 Amendment 1.21): one menu item, three lists of what a question is made from,
     page tab style. $activeTab: questions | passages | rubrics; $routePrefix of the page, e.g. admin.assessments.questions. --}}
@php $bankBase = \Illuminate\Support\Str::beforeLast($routePrefix, '.'); @endphp
<div class="ui-result-tabbar">
    <nav class="course-template-tabs ui-result-tabs" aria-label="{{ __('lf.LF_navigation_menu_assessment_bank') }}">
        @foreach (['questions', 'passages', 'rubrics'] as $bankTab)
            <a href="{{ route($bankBase.'.'.$bankTab.'.index') }}" @class(['course-template-tab', 'cursor-interaction', 'is-active' => $activeTab === $bankTab])
               @if ($activeTab === $bankTab) aria-current="page" @endif>
                {{ __('lf.LF_navigation_menu_assessment_'.$bankTab) }}
            </a>
        @endforeach
    </nav>
</div>
