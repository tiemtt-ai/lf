@extends('layouts.backend')

@section('title', __('lf.LF_navigation_menu_assessment_registrations'))
@section('page_title', __('lf.LF_navigation_menu_assessment_registrations'))

@section('page_title_hidden', '1')

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
@php
    $hasActiveFilters = $filters['keyword'] !== '' || $filters['quiz_id'] || $filters['status'];
    $statusClass = ['active' => 'ui-status--active', 'cancelled' => 'ui-status--archived'];
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_filters')).'"';
    $time = fn (?string $value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : null;
@endphp
<div id="assessment-assignment-list" class="lf-admin-ui lf-admin-ui--list" data-ui-dialog-form-scope data-ui-row-actions
     data-assessment-section="registrations"
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_assignment_cancel_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />

    <x-ui-list-head :title="__('lf.LF_navigation_menu_assessment_registrations')" :text="__('lf.LF_assessment_assignments_help')" />

    <div class="ui-result-tabbar">
        @include('assessments.registrations.partials.tabs', ['activeTab' => 'assignments', 'registrationRoute' => $registrationRoute, 'assignmentRoute' => $routePrefix])
    </div>

    <section class="mk-section" aria-labelledby="admin-page-title">
        {{-- Foldable filter bar with the narrower fields of Kết quả, the same on both tabs of Giao bài (Owner 2026-12-21): the filters
             and "Xóa bộ lọc" keep one row at 1280px. --}}
        <div class="mk-tablebar mk-tablebar--filters mk-tablebar--fold ui-result-filterbar">
            <form class="mk-filter-form" method="GET" action="{{ route($routePrefix.'.index') }}" role="search" data-ui-live-filter>
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-assignment-keyword">{{ __('lf.LF_common_button_search') }}</label>
                    <div class="ui-search">
                        <input id="assessment-assignment-keyword" type="search" name="keyword" maxlength="255" value="{{ $filters['keyword'] }}"
                               placeholder="{{ __('lf.LF_assessment_assignment_search_placeholder') }}">
                        <button type="submit" class="ui-button cursor-interaction" aria-label="{{ __('lf.LF_common_button_search') }}">
                            <x-backend-icon name="search" class="ui-icon" />
                        </button>
                    </div>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-assignment-filter-quiz">{{ __('lf.LF_assessment_registration_quiz') }}</label>
                    <select id="assessment-assignment-filter-quiz" name="quiz_id" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_registration_all_quizzes') }}</option>
                        @foreach ($quizzes as $quiz)
                            <option value="{{ $quiz->id }}" @selected($filters['quiz_id'] === (int) $quiz->id)>{{ $quiz->title }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-assignment-filter-status">{{ __('lf.LF_assessment_category_status') }}</label>
                    <select id="assessment-assignment-filter-status" name="status" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_category_all_statuses') }}</option>
                        @foreach (['active', 'cancelled'] as $statusOption)
                            <option value="{{ $statusOption }}" @selected($filters['status'] === $statusOption)>{{ __('lf.LF_assessment_assignment_status_'.$statusOption) }}</option>
                        @endforeach
                    </select>
                </div>

                <span class="ui-live-slot" data-ui-live-region="clear-filters">
                    @if ($hasActiveFilters)
                        <a class="ui-button ui-button--text cursor-interaction" href="{{ route($routePrefix.'.index') }}">
                            {{ __('lf.LF_assessment_category_clear_filters') }}
                        </a>
                    @endif
                </span>

                <x-ui-filter-more />
            </form>

            <div class="mk-table-top__actions">
                <button type="button" class="ui-button ui-button--outline cursor-interaction"
                        data-ui-dialog-form-open data-url="{{ route($routePrefix.'.create') }}" aria-haspopup="dialog">
                    <x-backend-icon name="plus" class="ui-icon" />
                    {{ __('lf.LF_assessment_assignment_create') }}
                </button>
            </div>
        </div>

        <div class="mk-table-scroll" data-ui-live-region="table" role="region" aria-label="{{ __('lf.LF_assessment_assignment_tab_assignments') }}" tabindex="0">
            <table class="ui-asm-table ui-asm-table--wide ui-asm-table--assignments" aria-labelledby="admin-page-title">
                <colgroup>
                    <col class="mk-col-sequence">
                    <col>
                    <col class="ui-asm-col-target">
                    <col class="ui-asm-col-date">
                    <col class="ui-asm-col-due">
                    <col class="ui-asm-col-attempts">
                    <col class="ui-asm-col-status">
                    <col class="mk-col-action-wide">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_registration_quiz') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_assignment_target') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_assignment_opens_at') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_assignment_due_column') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_assignment_submitted') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($assignments as $assignment)
                        <tr>
                            <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $assignments->firstItem() + $loop->index }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_registration_quiz') }}">
                                <a href="{{ route($routePrefix.'.show', $assignment->id) }}">{{ $assignment->quiz_title }}</a>
                                <p class="ui-caption">{{ __('lf.LF_assessment_quiz_type_'.$assignment->assessment_type) }} · {{ __('lf.LF_assessment_assignment_version', ['number' => $assignment->version_no]) }}@if ($assignment->series_id) · {{ __('lf.LF_assessment_series_label') }}@endif</p>
                            </td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_assignment_target') }}">
                                {{ $assignment->target_type === 'cohort' ? $assignment->cohort_name : __('lf.LF_assessment_assignment_target_students') }}
                                <p class="ui-caption">{{ trans_choice('lf.LF_assessment_assignment_student_count', $assignment->student_count, ['count' => $assignment->student_count]) }}@if ($assignment->assigner_name) · {{ __('lf.LF_assessment_registration_granted_by', ['name' => $assignment->assigner_name]) }}@endif</p>
                            </td>
                            <td class="mk-text-cell ui-asm-nowrap" data-label="{{ __('lf.LF_assessment_assignment_opens_at') }}">{{ $time($assignment->opens_at) }}</td>
                            <td class="mk-text-cell ui-asm-nowrap" data-label="{{ __('lf.LF_assessment_assignment_due_column') }}">
                                {{ $time($assignment->due_at) ?? __('lf.LF_assessment_assignment_no_due') }}
                                @if ($assignment->lock_after_due)
                                    <p class="ui-caption">{{ __('lf.LF_assessment_assignment_locked') }}</p>
                                @endif
                            </td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_assignment_submitted') }}">{{ $assignment->submitted_count }} / {{ $assignment->student_count }}</td>
                            <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                <span class="ui-status {{ $statusClass[$assignment->status] ?? '' }}">{{ __('lf.LF_assessment_assignment_status_'.$assignment->status) }}</span>
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                <a class="ux-row-edit cursor-interaction" href="{{ route($routePrefix.'.show', $assignment->id) }}"
                                   aria-label="{{ __('lf.LF_assessment_assignment_view') }}: {{ $assignment->quiz_title }}" data-tooltip="{{ __('lf.LF_assessment_assignment_view') }}">
                                    <x-backend-icon name="eye" class="ui-icon" />
                                </a>
                                {{-- D4.14 (ADR-0036 Amendment 1.12): changes are the one who gave it and the admins'. --}}
                                @if ($assignment->status === 'active' && \App\Services\Assessment\AssessmentAssignmentService::manages(auth()->user(), $assignment))
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                            data-url="{{ route($routePrefix.'.edit', $assignment->id) }}" aria-haspopup="dialog"
                                            aria-label="{{ __('lf.LF_assessment_assignment_edit') }}: {{ $assignment->quiz_title }}" data-tooltip="{{ __('lf.LF_assessment_assignment_edit') }}">
                                        <x-backend-icon name="square-pen" class="ui-icon" />
                                    </button>
                                    @if ($assignment->target_type === 'students')
                                        <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                                data-url="{{ route($routePrefix.'.students', $assignment->id) }}" aria-haspopup="dialog"
                                                aria-label="{{ __('lf.LF_assessment_assignment_add_students') }}: {{ $assignment->quiz_title }}" data-tooltip="{{ __('lf.LF_assessment_assignment_add_students') }}">
                                            <x-backend-icon name="user-plus" class="ui-icon" />
                                        </button>
                                    @endif
                                    <button type="button" class="ux-row-delete cursor-interaction" data-ui-confirm-post
                                            data-url="{{ route($routePrefix.'.cancel', $assignment->id) }}"
                                            data-confirm-title="{{ __('lf.LF_assessment_assignment_cancel_title') }}"
                                            data-confirm-message="{{ __('lf.LF_assessment_assignment_cancel_confirm', ['quiz' => $assignment->quiz_title]) }} {{ trans_choice('lf.LF_assessment_assignment_cancel_open', (int) $assignment->open_count, ['count' => (int) $assignment->open_count]) }} @if ((int) $assignment->interview_count > 0) {{ trans_choice('lf.LF_assessment_assignment_cancel_interviews', (int) $assignment->interview_count, ['count' => (int) $assignment->interview_count]) }}@endif"
                                            data-confirm-label="{{ __('lf.LF_assessment_assignment_cancel') }}"
                                            aria-label="{{ __('lf.LF_assessment_assignment_cancel') }}: {{ $assignment->quiz_title }}" data-tooltip="{{ __('lf.LF_assessment_assignment_cancel') }}">
                                        <x-backend-icon name="x" class="ui-icon" />
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="8">
                                <div role="status">
                                    <strong>{{ $hasActiveFilters ? __('lf.LF_assessment_assignment_filter_empty') : __('lf.LF_assessment_assignment_empty') }}</strong>
                                    <p class="ui-caption">{{ $hasActiveFilters ? __('lf.LF_assessment_category_filter_empty_help') : __('lf.LF_assessment_assignment_empty_help') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-ui-list-foot :paginator="$assignments"
            :label="__('lf.LF_assessment_assignment_tab_assignments')"
            :page-size-label="__('lf.LF_assessment_category_page_size')"
            :page-size-option="__('lf.LF_assessment_category_page_size_option', ['count' => $assignments->perPage()])" />
    </section>

    {{-- Refetched with the table after a save or a stop (admin-ui-kit-controls.js live regions). --}}
    <div data-ui-live-region="series">
    @if ($series->isNotEmpty())
        @php
            $seriesStatusClass = ['active' => 'ui-status--active', 'stopped' => 'ui-status--archived', 'finished' => 'ui-status--archived'];
            $weekdayNames = fn (int $mask) => collect(\App\Services\Assessment\AssessmentAssignmentSeriesService::days($mask))
                ->map(fn (int $day) => __('lf.LF_course_cohort_schedule_weekday_'.$day))->implode(', ');
            $dueText = function (?int $minutes): string {
                if ($minutes === null) {
                    return __('lf.LF_assessment_assignment_no_due');
                }
                $days = intdiv($minutes, 1440);
                $hours = intdiv($minutes % 1440, 60);
                $left = $minutes % 60;

                return __('lf.LF_assessment_series_due_after', ['time' => trim(
                    ($days ? __('lf.LF_assessment_series_days', ['count' => $days]).' ' : '')
                    .($hours ? __('lf.LF_assessment_series_hours', ['count' => $hours]).' ' : '')
                    .($left ? __('lf.LF_assessment_series_minutes', ['count' => $left]) : '')
                )]);
            };
        @endphp
        <section class="mk-section" aria-labelledby="assessment-series-title">
            <div class="ui-asm-series-head">
                {{-- What a weekly series does, in a tip by the heading as the other pages explain a section (rà Kiểm tra 2026-12-09). --}}
                <h2 id="assessment-series-title" class="ui-passage-section-title ui-field__label--tip">
                    <span>{{ __('lf.LF_assessment_series_section') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_series_section_help')" />
                </h2>
            </div>
            <div class="mk-table-scroll" role="region" aria-labelledby="assessment-series-title" tabindex="0">
                <table class="ui-asm-table ui-asm-table--wide" aria-labelledby="assessment-series-title">
                    <colgroup>
                        <col class="mk-col-sequence">
                        <col>
                        <col>
                        <col>
                        <col class="ui-asm-col-date">
                        <col class="ui-asm-col-status">
                        <col class="mk-col-action">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                            <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_registration_quiz') }}</th>
                            <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_assignment_cohort') }}</th>
                            <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_series_schedule') }}</th>
                            <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_series_next') }}</th>
                            <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                            <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($series as $item)
                            <tr>
                                <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                                <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_registration_quiz') }}">
                                    {{ $item->quiz_title }}
                                    @if ($item->creator_name)
                                        <p class="ui-caption">{{ __('lf.LF_assessment_registration_granted_by', ['name' => $item->creator_name]) }}</p>
                                    @endif
                                </td>
                                <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_assignment_cohort') }}">{{ $item->cohort_name }}</td>
                                <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_series_schedule') }}">
                                    {{ $weekdayNames((int) $item->weekdays) }} · {{ substr($item->open_time, 0, 5) }}
                                    <p class="ui-caption">
                                        {{ \Illuminate\Support\Carbon::parse($item->starts_on)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($item->ends_on)->format('d/m/Y') }}
                                        · {{ $dueText($item->due_after_minutes === null ? null : (int) $item->due_after_minutes) }}@if ($item->lock_after_due) · {{ __('lf.LF_assessment_assignment_locked') }}@endif
                                    </p>
                                </td>
                                <td class="mk-text-cell ui-asm-nowrap" data-label="{{ __('lf.LF_assessment_series_next') }}">{{ $time($item->next_opens_at) ?? '—' }}</td>
                                <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                    <span class="ui-status {{ $seriesStatusClass[$item->status] ?? '' }}">{{ __('lf.LF_assessment_series_status_'.$item->status) }}</span>
                                    @if ($item->stop_reason)
                                        <p class="ui-caption">{{ __('lf.LF_assessment_series_reason_'.$item->stop_reason) }}</p>
                                    @endif
                                </td>
                                <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                    @if ($item->status === 'active' && (auth()->user()->role === 'customer_admin' || (int) $item->created_by === (int) auth()->id()))
                                        <button type="button" class="ux-row-delete cursor-interaction" data-ui-confirm-post
                                                data-url="{{ route($routePrefix.'.series.stop', $item->id) }}"
                                                data-confirm-title="{{ __('lf.LF_assessment_series_stop_title') }}"
                                                data-confirm-message="{{ __('lf.LF_assessment_series_stop_confirm', ['quiz' => $item->quiz_title, 'cohort' => $item->cohort_name]) }}"
                                                data-confirm-label="{{ __('lf.LF_assessment_series_stop') }}"
                                                aria-label="{{ __('lf.LF_assessment_series_stop') }}: {{ $item->quiz_title }}" data-tooltip="{{ __('lf.LF_assessment_series_stop') }}">
                                            <x-backend-icon name="x" class="ui-icon" />
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
    </div>

    @include('assessments.passages.partials.dialog-host', ['dialogTitleId' => 'assessment-assignment-dialog-title assessment-assignment-students-title'])
</div>
@endsection
