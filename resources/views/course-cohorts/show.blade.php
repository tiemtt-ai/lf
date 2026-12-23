@extends('layouts.backend')

@section('title', $cohort->status === 'draft' ? __('lf.LF_course_cohort_setup_title') : ($cohort->status === 'active' ? __('lf.LF_course_cohort_management_title') : __('lf.LF_course_cohort_common_detail')))
@section('page_title', $cohort->status === 'draft' ? __('lf.LF_course_cohort_setup_title') : ($cohort->status === 'active' ? __('lf.LF_course_cohort_management_title') : __('lf.LF_course_cohort_common_detail')))

@section('page_title_hidden', '1')

@section('page_back')
    <x-page-back-link :href="$cohortIndexUrl" :label="__('lf.LF_course_cohort_common_back_to_cohorts')" />
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js'])
@endsection

@section('content')
<div class="lf-admin-ui lf-admin-ui--list ui-cohort"
     data-csrf="{{ csrf_token() }}"
     data-msg-session-expired="{{ __('lf.LF_course_template_session_expired') }}">
    <x-ui-list-toasts />

    @if ($errors->has('lifecycle'))
        <div class="admin-alert admin-alert-danger" role="alert">{{ $errors->first('lifecycle') }}</div>
    @endif

    @if (!$cohort->product_id || !$cohort->version_id)
        <div class="admin-alert admin-alert-danger" role="alert">{{ __('lf.LF_course_cohort_common_configuration_required') }}</div>
    @endif

    @include('course-cohorts.partials.identity', ['identityActions' => 'course-cohorts.partials.identity-actions'])

    @if ($cohort->status === 'active' && $cohort->end_date)
        @php
            // The class ends by itself after its end date (ADR-0022 Amendment 1.4); the last week reads as a warning.
            $autoEndDate = \Illuminate\Support\Carbon::parse($cohort->end_date, config('app.timezone'));
            $autoEndSoon = $autoEndDate->toDateString() <= now(config('app.timezone'))->addDays(7)->toDateString();
            $autoEndPassed = $autoEndDate->toDateString() < now(config('app.timezone'))->toDateString();
        @endphp
        <div class="ui-banner ui-cohort-auto-end @unless ($autoEndSoon) ui-banner--info @endunless" role="status" data-cohort-auto-end="{{ $autoEndPassed ? 'passed' : ($autoEndSoon ? 'soon' : 'later') }}">
            <x-backend-icon name="calendar" class="ui-icon ui-banner__icon" />
            <span class="ui-banner__text">{{ __($autoEndPassed ? 'lf.LF_course_cohort_auto_end_passed' : 'lf.LF_course_cohort_auto_end_notice', ['date' => $autoEndDate->format('d/m/Y')]) }}</span>
        </div>
    @endif

    @if ($cohort->status === 'draft' && $activationIssues !== [])
        <div id="cohort-activate-requirements" class="ui-cohort-alert" role="alert">
            <x-backend-icon name="circle-alert" class="ui-icon" />
            <div>
                <strong>{{ __('lf.LF_course_cohort_activation_requirements') }}</strong>
                <ul>@foreach ($activationIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
            </div>
        </div>
    @endif

    @include('course-cohorts.partials.page-tabs', ['activeKey' => $activeTab])

    @if ($activeTab === 'overview')
        <section id="overview" class="mk-section course-cohort-detail" aria-labelledby="cohort-show-information">
            <div class="ui-summary-head">
                <div>
                    <h2 id="cohort-show-information">{{ __('lf.LF_course_cohort_create_group_information') }}</h2>
                    <p class="ui-caption">{{ __($cohort->status === 'draft' ? 'lf.LF_course_cohort_tab_overview_detail_note' : 'lf.LF_course_cohort_tab_overview_running_note') }}</p>
                </div>
                @if ($cohort->is_mutable)
                    <div class="mk-table-top__actions">@include('course-cohorts.partials.edit-dialog')</div>
                @endif
            </div>
            <dl class="ui-summary ui-enroll-summary">
                @include('course-cohorts.partials.context-facts')
                <div class="ui-summary__item">
                    <dt>{{ __('lf.LF_course_cohort_overview_students') }}</dt>
                    <dd>
                        {{ trans_choice('lf.LF_course_cohort_overview_students_count', $activeMembershipCount, ['current' => $activeMembershipCount]) }}
                        @if ($cohort->capacity)
                            <span class="ui-caption ui-framework-description">{{ __('lf.LF_course_cohort_overview_students_limit', ['capacity' => $cohort->capacity]) }}</span>
                            <span class="ui-cohort-capacity" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $cohort->capacity }}" aria-valuenow="{{ $activeMembershipCount }}"
                                  aria-label="{{ __('lf.LF_course_cohort_student_capacity_summary', ['current' => $activeMembershipCount, 'capacity' => $cohort->capacity]) }}">
                                <span style="width: {{ min(100, round(($activeMembershipCount / $cohort->capacity) * 100)) }}%"></span>
                            </span>
                        @else
                            <span class="ui-caption ui-framework-description">{{ __('lf.LF_course_cohort_student_capacity_unlimited') }}</span>
                        @endif
                    </dd>
                </div>
                @include('course-cohorts.partials.product-registration-window', ['registrationWindowTitleId' => 'cohort-show-product-registration-window'])
                @if (filled($cohort->notes))
                    <div class="ui-summary__item ui-summary__item--wide">
                        <dt>{{ __('lf.LF_course_cohort_common_notes') }}</dt>
                        <dd class="ui-enroll-notes">{{ $cohort->notes }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        <section class="mk-section" aria-labelledby="cohort-show-dates">
            <div class="ui-summary-head"><h2 id="cohort-show-dates">{{ __('lf.LF_course_cohort_create_group_dates') }}</h2></div>
            <dl class="ui-summary ui-enroll-summary">
                <div class="ui-summary__item">
                    <dt>{{ __('lf.LF_course_cohort_common_start_date') }}</dt>
                    <dd>{{ $cohort->start_date ? \Illuminate\Support\Carbon::parse($cohort->start_date)->format('d/m/Y') : '—' }}</dd>
                </div>
                <div class="ui-summary__item">
                    <dt>{{ __('lf.LF_course_cohort_common_end_date') }}</dt>
                    <dd>{{ $cohort->end_date ? \Illuminate\Support\Carbon::parse($cohort->end_date)->format('d/m/Y') : '—' }}</dd>
                </div>
            </dl>
        </section>
    @elseif ($activeTab === 'students')
    <section class="mk-section course-cohort-students-readonly" aria-labelledby="cohort-show-students"
         x-data="{
             formOpen: @js($errors->hasAny(['enrollment_ids', 'enrollment_ids.*', 'roster_snapshot']) || request()->boolean('manage')),
             detail: null,
             detailTrigger: null,
             openDetail(item, event) {
                 this.detail = item; this.detailTrigger = event.currentTarget;
                 this.$refs.detailDialog.showModal()
             },
             closeDetail() {
                 this.$refs.detailDialog.close()
             },
             detailClosed() {
                 this.detail = null;
                 this.$nextTick(() => this.detailTrigger?.focus())
             }
         }"
         x-init="$watch('formOpen', open => { const dialog = $refs.manageDialog; if (! dialog) return; open ? dialog.showModal() : dialog.close() }); if (formOpen) $refs.manageDialog?.showModal()">
        <div class="ui-summary-head">
            <div>
                <h2 id="cohort-show-students">{{ __('lf.LF_course_cohort_student_view_title') }}</h2>
                {{-- A closed class only lists who studied in it: nothing is added any more. --}}
                <p class="ui-caption">{{ __($cohort->is_mutable ? 'lf.LF_course_cohort_tab_students_detail_note' : 'lf.LF_course_cohort_tab_students_detail_note_closed') }}</p>
            </div>
            <div class="mk-table-top__actions">
                @if ($cohort->is_mutable && $cohortAdmin)
                    <button type="button" class="ui-button ui-button--outline cursor-interaction"
                            aria-haspopup="dialog" x-on:click="formOpen = true">
                        <x-backend-icon name="users" class="ui-icon" />
                        {{ __('lf.LF_course_cohort_student_manage_heading') }}
                    </button>
                @endif
                <a class="ui-button ui-button--outline cursor-interaction" download
                   href="{{ route($routePrefix.'.students.export', array_filter(['id' => $cohort->id, 'student_keyword' => $studentKeyword])) }}">
                    <x-backend-icon name="file-output" class="ui-icon" />
                    {{ __('lf.LF_export_excel') }}
                </a>
            </div>
        </div>

        @if ($cohort->is_mutable && $cohortAdmin)
            @include('course-cohorts.partials.tabs.student-manager')
        @endif

        @if ($cohort->is_mutable && $cancelledSeatCount > 0)
            <div class="ui-banner ui-cohort-seat-warning" role="status">
                <x-backend-icon name="circle" class="ui-icon ui-banner__icon" />
                <span class="ui-banner__text">{{ trans_choice('lf.LF_course_cohort_student_cancelled_seat_warning', $cancelledSeatCount, ['count' => $cancelledSeatCount]) }}</span>
            </div>
        @endif

        <div class="mk-tablebar mk-tablebar--filters ui-enroll-filterbar">
            <form method="GET" action="{{ route($routePrefix.'.show', $cohort->id) }}" class="mk-filter-form cohort-student-list-filter">
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="student_keyword">{{ __('lf.LF_course_cohort_student_common_keyword') }}</label>
                    <div class="ui-search">
                        <input id="student_keyword" type="search" name="student_keyword" value="{{ $studentKeyword }}" placeholder="{{ __('lf.LF_course_cohort_student_search_placeholder') }}">
                        <button type="submit" class="ui-button cursor-interaction" aria-label="{{ __('lf.LF_common_button_search') }}">
                            <svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="8" /><path d="m21 21-4.3-4.3" /></svg>
                        </button>
                    </div>
                </div>
                @if ($studentKeyword !== '')
                    <a class="ui-button ui-button--text cursor-interaction" href="{{ route($routePrefix.'.show', ['id' => $cohort->id, 'tab' => 'students']) }}">{{ __('lf.LF_course_cohort_student_common_clear_filters') }}</a>
                @endif
                <input type="hidden" name="tab" value="students">
            </form>
        </div>

        <div class="mk-table-scroll" role="region" aria-labelledby="cohort-show-students" tabindex="0">
            <table class="ui-cohort-roster-table">
                @php($showStudentAttendance = (bool) config('liveclass.attendance_enabled'))
                <colgroup><col class="mk-col-sequence"><col><col>@if ($showStudentAttendance)<col class="ui-cohort-col-attendance">@endif<col class="mk-col-status"><col class="mk-col-action"></colgroup>
                <thead><tr>
                    <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_course_cohort_student_common_student') }}</th>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_course_cohort_student_common_enrollment') }}</th>
                    @if ($showStudentAttendance)
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_course_cohort_student_attendance') }}</th>
                    @endif
                    <th scope="col" class="ux-action-cell">{{ __('lf.LF_course_cohort_student_enrollment_status') }}</th>
                    <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                </tr></thead>
                <tbody>
                @forelse ($students as $student)
                    @php($studentTone = match ($student->enrollment_status) { 'active' => 'active', 'pending' => 'draft', 'suspended' => 'inactive', 'expired', 'cancelled' => 'danger', default => 'archived' })
                    <tr>
                        <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $students->firstItem() + $loop->index }}</td>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_course_cohort_student_common_student') }}">
                            <span class="mk-name-text">{{ $student->student_name }}</span>
                            <span class="ui-caption ui-framework-description">{{ $student->student_email }}</span>
                        </td>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_course_cohort_student_common_enrollment') }}">
                            <span class="mk-name-text">ENR-{{ str_pad((string) $student->enrollment_id, 6, '0', STR_PAD_LEFT) }}</span>
                            <span class="ui-caption ui-framework-description">{{ __('lf.LF_course_cohort_student_joined_short') }}: {{ \Illuminate\Support\Carbon::parse($student->joined_at)->format('d/m/Y H:i') }}</span>
                            @php($studentHistory = ($membershipHistory ?? collect())->get($student->membership_id, collect()))
                            @if ($studentHistory->isNotEmpty())
                                {{-- ADR-0034: the changes of the join date and the times the learner was out of the class. --}}
                                <button type="button" class="ui-cohort-join-history cursor-interaction" aria-haspopup="dialog" data-membership-history="{{ $student->membership_id }}"
                                        x-on:click="document.getElementById('cohort-membership-history-{{ $student->membership_id }}').showModal()">{{ __('lf.LF_course_cohort_student_history') }} ({{ $studentHistory->count() }})</button>
                                <dialog id="cohort-membership-history-{{ $student->membership_id }}" class="ui-modal" data-columns="2" aria-labelledby="cohort-membership-history-title-{{ $student->membership_id }}">
                                    <div class="ui-modal__form">
                                        <header class="ui-modal__header">
                                            <div>
                                                <h3 id="cohort-membership-history-title-{{ $student->membership_id }}">{{ __('lf.LF_course_cohort_student_history_title') }}</h3>
                                                <p class="ui-caption">{{ $student->student_name }} · ENR-{{ str_pad((string) $student->enrollment_id, 6, '0', STR_PAD_LEFT) }}</p>
                                            </div>
                                            <button type="button" class="ui-modal__close cursor-interaction" x-on:click="$el.closest('dialog').close()" aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
                                        </header>
                                        <div class="ui-modal__body">
                                            <div class="mk-table-scroll" role="region" aria-labelledby="cohort-membership-history-title-{{ $student->membership_id }}" tabindex="0">
                                                <table>
                                                    <colgroup><col class="mk-col-sequence"><col class="ui-cohort-col-history-time"><col class="ui-cohort-col-history-actor"><col></colgroup>
                                                    <thead><tr>
                                                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                                                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_course_cohort_attendance_history_time') }}</th>
                                                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_course_cohort_attendance_history_actor') }}</th>
                                                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_course_cohort_attendance_history_change') }}</th>
                                                    </tr></thead>
                                                    <tbody>
                                                    @foreach ($studentHistory as $change)
                                                        <tr>
                                                            <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                                                            <td class="mk-text-cell ui-enroll-nowrap" data-label="{{ __('lf.LF_course_cohort_attendance_history_time') }}">{{ \App\Services\CourseCohortMembershipHistory::at($change->created_at) }}</td>
                                                            <td class="mk-text-cell" data-label="{{ __('lf.LF_course_cohort_attendance_history_actor') }}">{{ $change->actor_name ?: __('lf.LF_course_cohort_student_history_system') }}</td>
                                                            <td class="mk-text-cell" data-label="{{ __('lf.LF_course_cohort_attendance_history_change') }}">{{ \App\Services\CourseCohortMembershipHistory::label($change) }}</td>
                                                        </tr>
                                                    @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                        <footer class="ui-modal__footer">
                                            <span></span>
                                            <button type="button" class="ui-button cursor-interaction" x-on:click="$el.closest('dialog').close()">{{ __('lf.LF_common_button_close') }}</button>
                                        </footer>
                                    </div>
                                </dialog>
                            @endif
                        </td>
                        @if ($showStudentAttendance)
                            @php($studentAttendance = ($studentAttendanceCounts ?? collect())->get($student->enrollment_id, []))
                            @php($studentAttended = ($studentAttendance['present'] ?? 0) + ($studentAttendance['late'] ?? 0))
                            @php($studentRecorded = array_sum($studentAttendance))
                            {{-- Present (late included) over the sessions that have a result for this learner. --}}
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_course_cohort_student_attendance') }}" data-student-attendance="{{ $student->enrollment_id }}">
                                @if ($studentRecorded > 0)
                                    <span class="mk-name-text">{{ __('lf.LF_course_cohort_student_attendance_value', ['attended' => $studentAttended, 'total' => $studentRecorded]) }}</span>
                                    @php($studentAttendanceOther = collect(['late', 'absent', 'excused'])->filter(fn ($status) => ($studentAttendance[$status] ?? 0) > 0)->map(fn ($status) => __('lf.LF_course_cohort_attendance_status_'.$status).' '.$studentAttendance[$status]))
                                    @if ($studentAttendanceOther->isNotEmpty())<span class="ui-caption ui-framework-description">{{ $studentAttendanceOther->implode(' · ') }}</span>@endif
                                @else
                                    <span class="ui-caption">{{ __('lf.LF_course_cohort_student_attendance_none') }}</span>
                                @endif
                            </td>
                        @endif
                        <td class="ux-action-cell" data-label="{{ __('lf.LF_course_cohort_student_enrollment_status') }}">
                            <span class="ui-status ui-status--{{ $studentTone }}">{{ __('lf.LF_course_enrollment_common_'.$student->enrollment_status) }}</span>
                            @if ($cohort->is_mutable && $student->enrollment_status === 'cancelled')
                                <span class="ui-caption ui-cohort-seat-note"><x-backend-icon name="info" class="ui-icon" />{{ __('lf.LF_course_cohort_student_holds_seat') }}</span>
                            @endif
                        </td>
                        <td class="ux-action-cell ui-cohort-roster-actions" data-label="{{ __('lf.table_actions') }}">
                            <button type="button" class="ux-row-edit cursor-interaction"
                                    aria-label="{{ __('lf.LF_course_cohort_student_view_enrollment') }}: {{ $student->student_name }}"
                                    data-tooltip="{{ __('lf.LF_course_cohort_student_view_enrollment') }}"
                                    x-on:click="openDetail(@js([
                                        'id' => $student->enrollment_id,
                                        'name' => $student->student_name,
                                        'email' => $student->student_email,
                                        'code' => 'ENR-'.str_pad((string) $student->enrollment_id, 6, '0', STR_PAD_LEFT),
                                        'status_tone' => $studentTone,
                                        'status_label' => __('lf.LF_course_enrollment_common_'.$student->enrollment_status),
                                        'source_label' => __('lf.LF_course_enrollment_common_source_'.$student->enrollment_source),
                                        'enrolled_at' => $student->enrolled_at ? \Illuminate\Support\Carbon::parse($student->enrolled_at)->format('d/m/Y H:i') : '—',
                                        // Same rule and words as the full enrollment page: a class-run enrollment with no end has no window to show.
                                        'show_windows' => ! $acceptsNewStudents || $student->access_ends_at,
                                        'access_starts_at' => $student->access_starts_at ? \Illuminate\Support\Carbon::parse($student->access_starts_at)->format('d/m/Y H:i') : __('lf.LF_bulk_enrollment_access_immediate'),
                                        'access_ends_at' => $student->access_ends_at ? \Illuminate\Support\Carbon::parse($student->access_ends_at)->format('d/m/Y H:i') : __('lf.LF_bulk_enrollment_access_unlimited'),
                                        'review_window' => ! $student->review_starts_at && ! $student->review_ends_at ? __('lf.LF_bulk_enrollment_not_configured') : null,
                                        'review_starts_at' => $student->review_starts_at ? \Illuminate\Support\Carbon::parse($student->review_starts_at)->format('d/m/Y H:i') : __('lf.LF_bulk_enrollment_not_configured'),
                                        'review_ends_at' => $student->review_ends_at ? \Illuminate\Support\Carbon::parse($student->review_ends_at)->format('d/m/Y H:i') : __('lf.LF_bulk_enrollment_not_configured'),
                                        'detail_url' => $cohortAdmin ? route('admin.course-enrollments.show', $student->enrollment_id) : null,
                                        'current' => true,
                                    ]), $event)">
                                <x-backend-icon name="eye" class="ui-icon" />
                            </button>
                            @if ($cohort->is_mutable && $cohortAdmin)
                                {{-- ADR-0034: only an administrator changes the join date, on the membership's own form. --}}
                                <button type="button" class="ux-row-edit cursor-interaction" aria-haspopup="dialog"
                                        aria-label="{{ __('lf.LF_course_cohort_student_membership_edit_title') }}: {{ $student->student_name }}"
                                        data-tooltip="{{ __('lf.LF_course_cohort_student_membership_edit_title') }}" data-membership-edit="{{ $student->membership_id }}"
                                        x-on:click="document.getElementById('cohort-membership-edit-{{ $student->membership_id }}').showModal()">
                                    <x-backend-icon name="square-pen" class="ui-icon" />
                                </button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="mk-empty-row">
                        <td class="mk-empty" colspan="{{ $showStudentAttendance ? 6 : 5 }}">
                            <div role="status">
                                <strong>{{ $studentKeyword !== '' ? __('lf.LF_course_cohort_student_filter_empty') : __('lf.LF_course_cohort_student_class_empty') }}</strong>
                                <p class="ui-caption">{{ $studentKeyword !== '' ? __('lf.LF_course_cohort_student_filter_empty_help') : __('lf.LF_course_cohort_student_class_empty_help') }}</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($students->hasPages())
            <x-ui-list-foot :paginator="$students"
                :label="__('lf.LF_course_cohort_student_view_title')"
                :page-size-label="__('lf.LF_course_template_index_page_size')"
                :page-size-option="__('lf.LF_course_template_index_page_size_option', ['count' => $students->perPage()])" />
        @endif

        @if ($cohort->is_mutable && $cohortAdmin)
            @foreach ($students as $student)
                @include('course-cohorts.partials.tabs.membership-edit-dialog')
            @endforeach
        @endif

        @include('course-cohorts.partials.enrollment-quick-view', ['cohort' => $cohort])
    </section>
    @elseif ($activeTab === 'teachers')
        @include('course-cohorts.partials.tabs.teachers')
    @elseif ($activeTab === 'schedules')
        @include('course-cohorts.partials.tabs.schedules')
    @elseif ($activeTab === 'sessions')
        @include('course-cohorts.partials.tabs.sessions')
    @elseif ($activeTab === 'attendance')
        @include('course-cohorts.partials.tabs.attendance')
    @elseif ($activeTab === 'recordings')
        @include('course-cohorts.partials.tabs.recordings')
    @endif
</div>
@endsection
