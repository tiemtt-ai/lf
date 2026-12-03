{{-- Giao bài: Lượt giao | Ghi danh (ADR-0036 D4, Amendment 1.11 D12.1), two lists of the same menu item, page tab style,
     Lượt giao first. $activeTab: assignments | registrations. --}}
<nav class="course-template-tabs ui-result-tabs" aria-label="{{ __('lf.LF_navigation_menu_assessment_registrations') }}">
    <a href="{{ route($assignmentRoute.'.index') }}" @class(['course-template-tab', 'cursor-interaction', 'is-active' => $activeTab === 'assignments']) @if ($activeTab === 'assignments') aria-current="page" @endif>
        {{ __('lf.LF_assessment_assignment_tab_assignments') }}
    </a>
    <a href="{{ route($registrationRoute.'.index') }}" @class(['course-template-tab', 'cursor-interaction', 'is-active' => $activeTab === 'registrations']) @if ($activeTab === 'registrations') aria-current="page" @endif>
        {{ __('lf.LF_assessment_assignment_tab_registrations') }}
    </a>
</nav>
