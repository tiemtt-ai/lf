{{-- What can be done with one session. $slotProposal is set when its date still comes from the Schedule; it opens in the same form. --}}
@php
    $slotProposal = $slotProposal ?? null;
    $slotEditLabel = $slotEditLabel ?? __('lf.LF_course_cohort_session_edit');
    // False on an activity row: its session is edited on the lesson row.
    $slotEditable = $slotEditable ?? true;
    $sessionEndsLifecycleOpen = in_array($session->status, ['scheduled', 'live'], true);
    // Session status là thao tác vận hành nên chỉ mở khi lớp đang hoạt động.
    // Bắt đầu, kết thúc buổi và mở bảng ở đây là của quản trị; giáo viên làm ở Buổi học trực tiếp (ADR-0033 D7).
    $cohortAdminArea = $cohortAdmin ?? true;
    $sessionLifecycle = $cohort->status !== 'active' || $slotProposal ? [] : array_filter([
        // Buổi chưa có giáo viên không bắt đầu được (LiveClassSessionLifecycleService).
        'start' => $cohortAdminArea && ($session->can_start ?? false) && collect($session->teacher_ids ?? [])->isNotEmpty(),
        'complete' => $cohortAdminArea && $session->status === 'live',
        'cancel' => $sessionEndsLifecycleOpen,
        // Nobody teaches a self-study session, so it cannot "not take place"; it is cancelled or ends by its timetable.
        'no-show' => ($session->can_no_show ?? false) && ! \App\Services\LiveClassSelfStudySession::is($session),
    ]);
@endphp
<button type="button" class="ux-row-edit cursor-interaction" aria-haspopup="dialog"
        aria-label="{{ __('lf.LF_course_cohort_session_details') }}: {{ $session->title }}" data-tooltip="{{ __('lf.LF_course_cohort_session_details') }}"
        @foreach (array_keys($sessionLifecycle) as $action) data-lifecycle-{{ $action }}="{{ route($routePrefix.'.sessions.'.$action, [$cohort->id, $session->id]) }}" @endforeach
        @if ($cohortAdminArea && $cohort->status === 'active' && ! $slotProposal && $session->status === 'live' && ! \App\Services\LiveClassPracticeSession::isType($session->lesson_type ?? null)) data-board-url="{{ route($routePrefix.'.sessions.board', [$cohort->id, $session->id]) }}" @endif
        x-on:click="openDetail(@js($session), $el)">
    <x-backend-icon name="eye" class="ui-icon" />
</button>
@if ($session->can_reschedule && ! $session->can_edit && $cohort->is_mutable)
    <button type="button" class="ux-row-edit cursor-interaction" aria-haspopup="dialog"
            aria-label="{{ __('lf.LF_course_cohort_session_change_schedule') }}: {{ $session->title }}" data-tooltip="{{ __('lf.LF_course_cohort_session_change_schedule') }}"
            x-on:click="openReschedule(@js($session))">
        <x-backend-icon name="calendar" class="ui-icon" />
    </button>
@endif
@if ($slotEditable && $slotProposal && $canCreateSession)
    <button type="button" class="ux-row-edit cursor-interaction" aria-haspopup="dialog"
            aria-label="{{ $slotEditLabel }}: {{ $session->title }}" data-tooltip="{{ $slotEditLabel }}"
            x-on:click="openProposal(@js($slotProposal))">
        <x-backend-icon name="square-pen" class="ui-icon" />
    </button>
@endif
@if ($slotEditable && $session->can_edit && $cohort->is_mutable)
    <button type="button" class="ux-row-edit cursor-interaction" aria-haspopup="dialog"
            aria-label="{{ $slotEditLabel }}: {{ $session->title }}" data-tooltip="{{ $slotEditLabel }}"
            x-on:click="editSession(@js($session))">
        <x-backend-icon name="square-pen" class="ui-icon" />
    </button>
@endif
@if (($session->can_edit_link ?? false) && ! $slotProposal)
    @include('course-cohorts.partials.tabs.session-meeting-link', ['session' => $session])
@endif
@if ($session->can_assign_teachers)
    <button type="button" class="ux-row-edit cursor-interaction" aria-haspopup="dialog"
            aria-label="{{ __('lf.LF_course_cohort_session_assign_teachers') }}: {{ $session->title }}" data-tooltip="{{ __('lf.LF_course_cohort_session_assign_teachers') }}"
            x-on:click="openAssign(@js($session))">
        <x-backend-icon name="users" class="ui-icon" />
    </button>
@endif
