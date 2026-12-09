{{-- Lớp học (admin, Owner 2026-12-09): with attendance switched on, the class list and Quy tắc điểm danh are two tabs of
     the one menu item, page tab style. $activeTab: cohorts | policies. Shows nothing when attendance is off. --}}
@if (config('liveclass.attendance_enabled') && auth()->user()?->role === 'customer_admin')
    <div class="ui-result-tabbar">
        <nav class="course-template-tabs ui-result-tabs" aria-label="{{ __('lf.LF_navigation_menu_admin_course_cohorts') }}">
            @foreach (['cohorts' => ['admin.course-cohorts.index', 'LF_navigation_menu_admin_cohort_list'], 'policies' => ['admin.attendance-policies.index', 'LF_navigation_menu_admin_attendance_policies']] as $cohortTab => [$cohortRoute, $cohortLabel])
                <a href="{{ route($cohortRoute) }}" @class(['course-template-tab', 'cursor-interaction', 'is-active' => $activeTab === $cohortTab])
                   @if ($activeTab === $cohortTab) aria-current="page" @endif>
                    {{ __('lf.'.$cohortLabel) }}
                </a>
            @endforeach
        </nav>
    </div>
@endif
