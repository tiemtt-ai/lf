@extends('layouts.backend')

@section('title', $version->title)
@section('page_title', $version->title)

@section('page_title_hidden', '1')

@section('page_back')
    <x-page-back-link :href="route($routePrefix.'.index')" :label="__('lf.LF_assessment_assignment_tab_assignments')" />
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
@php
    $time = fn (?string $value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : null;
    $trim = \App\Support\ScoreNumber::format(...);
    $active = $assignment->status === 'active';
    // D4.14 (ADR-0036 Amendment 1.12): changes are the one who gave it and the admins'; the others see and remind.
    $manages = \App\Services\Assessment\AssessmentAssignmentService::manages(auth()->user(), $assignment);
    $dueLabel = $version->assessment_type === 'exam' ? __('lf.LF_assessment_assignment_closes_at') : __('lf.LF_assessment_assignment_due_at');
@endphp
<div id="assessment-assignment-page" class="lf-admin-ui lf-admin-ui--list" data-ui-dialog-form-scope data-ui-row-actions
     data-assessment-section="registrations"
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_assignment_cancel_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />

    <form method="GET" action="{{ route($routePrefix.'.show', $assignment->id) }}" data-ui-live-filter hidden></form>

    {{-- Rà Giao bài 2026-12-06: title and buttons on one row, the details in a grid below; three columns squeezed five buttons. --}}
    <section class="mk-section ui-assignment-head" aria-labelledby="assessment-assignment-title" data-ui-live-region="identity">
        <div class="ui-framework__identity">
            <div class="ui-version__identity">
                <p class="ui-version__eyebrow">
                    {{ __('lf.LF_assessment_quiz_type_'.$version->assessment_type) }} · {{ __('lf.LF_assessment_assignment_version', ['number' => $version->version_no]) }}
                </p>
                <h2 id="assessment-assignment-title">{{ $version->title }}</h2>
                <div class="ui-version__chips">
                    <span @class(['ui-status', 'ui-status--active' => $active, 'ui-status--archived' => ! $active])>{{ __('lf.LF_assessment_assignment_status_'.$assignment->status) }}</span>
                </div>
            </div>
            @if ($active || $previewUrl)
                <div class="ui-enroll-head__actions">
                    @if ($previewUrl)
                        <a class="ui-button ui-button--outline cursor-interaction" href="{{ $previewUrl }}" target="_blank" rel="noopener">
                            <x-backend-icon name="eye" class="ui-icon" />
                            {{ __('lf.LF_assessment_preview') }}
                        </a>
                    @endif
                    @if ($active)
                    @if ($manages && $assignment->target_type === 'students')
                        <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-dialog-form-open
                                data-url="{{ route($routePrefix.'.students', $assignment->id) }}" aria-haspopup="dialog">
                            <x-backend-icon name="user-plus" class="ui-icon" />
                            {{ __('lf.LF_assessment_assignment_add_students') }}
                        </button>
                    @endif
                    {{-- Nhắc học viên chưa nộp (ADR-0037 D4.3): off with its reason under "Nhắc học viên". --}}
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-confirm-post
                            data-url="{{ route($routePrefix.'.remind', $assignment->id) }}"
                            data-confirm-title="{{ __('lf.LF_assessment_assignment_remind_title') }}"
                            data-confirm-message="{{ __('lf.LF_assessment_assignment_remind_confirm', ['quiz' => $version->title, 'count' => $reminder['pending']]) }}"
                            data-confirm-label="{{ __('lf.LF_assessment_assignment_remind_send') }}" data-confirm-tone="primary"
                            @disabled($reminder['issue'] !== null)>
                        <x-backend-icon name="bell" class="ui-icon" />
                        {{ __('lf.LF_assessment_assignment_remind') }}
                    </button>
                    @if ($manages)
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-dialog-form-open
                            data-url="{{ route($routePrefix.'.edit', $assignment->id) }}" aria-haspopup="dialog">
                        <x-backend-icon name="square-pen" class="ui-icon" />
                        {{ __('lf.LF_assessment_assignment_edit') }}
                    </button>
                    <button type="button" class="ui-button ui-button--danger-outline cursor-interaction" data-ui-confirm-post
                            data-url="{{ route($routePrefix.'.cancel', $assignment->id) }}"
                            data-confirm-title="{{ __('lf.LF_assessment_assignment_cancel_title') }}"
                            data-confirm-message="{{ __('lf.LF_assessment_assignment_cancel_confirm', ['quiz' => $version->title]) }} {{ trans_choice('lf.LF_assessment_assignment_cancel_open', $openCount, ['count' => $openCount]) }} @if ($interviewCount > 0) {{ trans_choice('lf.LF_assessment_assignment_cancel_interviews', $interviewCount, ['count' => $interviewCount]) }}@endif"
                            data-confirm-label="{{ __('lf.LF_assessment_assignment_cancel') }}">
                        {{ __('lf.LF_assessment_assignment_cancel') }}
                    </button>
                    @endif
                    @endif
                </div>
            @endif
        </div>
        <dl class="ui-summary ui-assignment-facts">
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_assignment_target') }}</dt>
                <dd>{{ $assignment->target_type === 'cohort' ? $cohort : __('lf.LF_assessment_assignment_target_students') }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_assignment_opens_at') }}</dt>
                <dd>{{ $time($assignment->opens_at) }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ $dueLabel }}</dt>
                <dd>{{ $time($assignment->due_at) ?? __('lf.LF_assessment_assignment_no_due') }}@if ($assignment->lock_after_due) · {{ __('lf.LF_assessment_assignment_locked') }}@endif</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_quiz_max_attempts') }}</dt>
                <dd>{{ $version->max_attempts === null ? __('lf.LF_assessment_quiz_attempts_unlimited') : trans_choice('lf.LF_assessment_quiz_attempts_count', (int) $version->max_attempts, ['count' => $version->max_attempts]) }}</dd>
            </div>
            @if ($version->grade_scale !== null)
                {{-- Xếp loại (ADR-0036 Amendment 1.22, D9.8.12): the scale this version froze, read only. --}}
                <div class="ui-summary__item" data-assignment-grade-scale>
                    <dt>{{ __('lf.LF_assessment_grade_label') }}</dt>
                    <dd>
                        {{ trans_choice('lf.LF_assessment_grade_scale_levels', count(\App\Services\Assessment\GradeScale::decode($version->grade_scale)), ['count' => count(\App\Services\Assessment\GradeScale::decode($version->grade_scale))]) }}
                        @include('assessments.quizzes.partials.grade-scale-view', ['gradeScale' => $version->grade_scale, 'gradeKey' => 'assignment-'.$assignment->id,
                            'gradeVersion' => $version->version_no, 'gradeTotal' => $version->total_points, 'gradeCurrent' => null])
                    </dd>
                </div>
            @endif
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_assignment_assigned_by') }}</dt>
                <dd>{{ $assigner }} · {{ $time($assignment->created_at) }}</dd>
            </div>
            @if ($active || $reminder['last_at'])
                <div class="ui-summary__item">
                    <dt>{{ __('lf.LF_assessment_assignment_remind_label') }}</dt>
                    <dd>
                        {{ $reminder['last_at'] ? __('lf.LF_assessment_assignment_remind_last', ['time' => $reminder['last_at']->format('d/m/Y H:i'), 'name' => $reminder['last_by'] ?? '—']) : __('lf.LF_assessment_assignment_remind_never') }}
                        @if ($active)
                            <p class="ui-caption">{{ $reminder['issue'] === null
                                ? trans_choice('lf.LF_assessment_assignment_remind_pending', $reminder['pending'], ['count' => $reminder['pending']])
                                : __('lf.LF_assessment_assignment_remind_issue_'.$reminder['issue'], ['time' => $reminder['next_at']?->format('d/m/Y H:i')]) }}</p>
                        @endif
                    </dd>
                </div>
            @endif
            @if (filled($assignment->note))
                <div class="ui-summary__item ui-summary__item--wide">
                    <dt>{{ __('lf.LF_assessment_registration_note') }}</dt>
                    <dd>{{ $assignment->note }}</dd>
                </div>
            @endif
        </dl>
    </section>

    <section class="mk-section" aria-labelledby="assessment-assignment-students-heading">
        <div class="mk-tablebar">
            <h2 id="assessment-assignment-students-heading" class="ui-passage-section-title">{{ __('lf.LF_assessment_assignment_progress') }}</h2>
        </div>
        <div class="mk-table-scroll" data-ui-live-region="table" role="region" aria-labelledby="assessment-assignment-students-heading" tabindex="0">
            <table class="ui-asm-table ui-asm-table--wide">
                <colgroup>
                    <col class="mk-col-sequence">
                    <col>
                    <col class="ui-asm-col-status">
                    <col class="ui-asm-col-attempts">
                    <col class="ui-asm-col-score">
                    <col class="ui-asm-col-date">
                    <col class="mk-col-action">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_registration_student') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_registration_attempts') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_assignment_score') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_assignment_submitted_at') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($students as $student)
                        @php
                            $last = $student->last;
                            $state = match (true) {
                                $student->registration_id === null => 'waiting',
                                $student->registration_status === 'cancelled' => 'cancelled',
                                $last === null => 'not_started',
                                $last->status === 'in_progress' => 'in_progress',
                                default => 'submitted',
                            };
                        @endphp
                        <tr>
                            <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_registration_student') }}">
                                <span class="mk-name-line"><span class="mk-name-text">{{ $student->name }}</span></span>
                                <p class="ui-caption">{{ $student->email }}</p>
                                {{-- Sat this quiz before, outside this assignment (ADR-0036 D4.11). --}}
                                @if ($student->earlier_attempts > 0)
                                    <p class="ui-caption" data-earlier-attempts>{{ trans_choice('lf.LF_assessment_assignment_earlier_attempts', $student->earlier_attempts, ['count' => $student->earlier_attempts]) }}</p>
                                @endif
                            </td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                <span @class(['ui-status', 'ui-status--active' => $state === 'submitted', 'ui-status--draft' => $state === 'in_progress', 'ui-status--archived' => in_array($state, ['cancelled', 'waiting', 'not_started'], true)])>{{ __('lf.LF_assessment_assignment_state_'.$state) }}</span>
                                @if ($student->late)
                                    <p class="ui-caption ui-asm-late">{{ __('lf.LF_assessment_assignment_late') }}</p>
                                @endif
                                {{-- ADR-0036 Amendment 1.15 (D4.16): when the open attempt began, and a hạn riêng given by Cho làm lại. --}}
                                @if ($state === 'in_progress')
                                    <p class="ui-caption">{{ __('lf.LF_assessment_assignment_in_progress_since', ['time' => $time($last->started_at)]) }}</p>
                                @endif
                                @if ($student->personal_due_at && $assignment->due_at && \Illuminate\Support\Carbon::parse($student->personal_due_at)->gt(\Illuminate\Support\Carbon::parse($assignment->due_at)))
                                    <p class="ui-caption">{{ __('lf.LF_assessment_assignment_personal_due', ['time' => $time($student->personal_due_at)]) }}</p>
                                @endif
                            </td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_registration_attempts') }}">
                                {{ $student->attempts_used }}@if ($version->max_attempts) / {{ $version->max_attempts + $student->extra_attempts }}@endif
                            </td>
                            {{-- Điểm chính thức (ADR-0036 Amendment 1.14, D9.7): the best graded attempt. --}}
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_assignment_score') }}">
                                @if ($student->official)
                                    {{ $trim($student->official->score) }} / {{ $trim($student->official->max_score) }}
                                    @if ($student->official->grade_label !== null)
                                        {{-- Xếp loại (ADR-0036 Amendment 1.22, D9.8.10). --}}
                                        <p class="ui-caption" data-assignment-grade>{{ $student->official->grade_label }}</p>
                                    @endif
                                @elseif ($student->attempts->contains('status', 'submitted'))
                                    <span class="ui-caption">{{ __('lf.LF_assessment_result_grading_pending') }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="mk-text-cell ui-asm-nowrap" data-label="{{ __('lf.LF_assessment_assignment_submitted_at') }}">{{ $time($last?->submitted_at) ?? '—' }}</td>
                            <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                @if ($manages && $student->can_extend)
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open aria-haspopup="dialog"
                                            data-url="{{ route($routePrefix.'.extend', [$assignment->id, $student->student_id]) }}"
                                            aria-label="{{ __('lf.LF_assessment_assignment_extend') }}: {{ $student->name }}" data-tooltip="{{ __('lf.LF_assessment_assignment_extend') }}">
                                        <x-backend-icon name="clock" class="ui-icon" />
                                    </button>
                                @endif
                                @if ($manages && $student->can_retake)
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open aria-haspopup="dialog"
                                            data-url="{{ route($routePrefix.'.retake', [$assignment->id, $student->student_id]) }}"
                                            aria-label="{{ __('lf.LF_assessment_assignment_retake') }}: {{ $student->name }}" data-tooltip="{{ __('lf.LF_assessment_assignment_retake') }}">
                                        <x-backend-icon name="rotate-ccw" class="ui-icon" />
                                    </button>
                                @endif
                                @if ($student->official || ($last && $last->status !== 'in_progress'))
                                    <a class="ux-row-edit cursor-interaction" href="{{ route($resultRoute.'.show', ($student->official ?? $last)->id) }}"
                                       aria-label="{{ __('lf.LF_assessment_assignment_view_result') }}: {{ $student->name }}" data-tooltip="{{ __('lf.LF_assessment_assignment_view_result') }}">
                                        <x-backend-icon name="eye" class="ui-icon" />
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="7">
                                <div role="status"><strong>{{ __('lf.LF_assessment_assignment_no_students') }}</strong></div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('assessments.passages.partials.dialog-host', ['dialogTitleId' => 'assessment-assignment-dialog-title assessment-assignment-students-title assessment-assignment-student-action-title'])
</div>
@endsection
