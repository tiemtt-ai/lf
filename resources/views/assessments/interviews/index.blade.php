@extends('layouts.backend')

@section('title', __('lf.LF_navigation_menu_assessment_interviews'))
@section('page_title', __('lf.LF_navigation_menu_assessment_interviews'))

@section('page_title_hidden', '1')

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
@php
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_filters')).'"';
    $hour = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('H:i');
    $day = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
    $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $view = $filters['view'];
    $keep = array_filter(['quiz_id' => $filters['quiz_id'], 'examiner_id' => $filters['examiner_id']]);
    $hasActiveFilters = $filters['quiz_id'] || $filters['examiner_id'] || $filters['date'];
    $state = function (object $booking): array {
        return match (true) {
            $booking->status === 'done' => ['done', 'ui-status--completed'],
            $booking->status === 'absent' => ['absent', 'ui-status--danger'],
            $booking->stage_status === 'in_progress' => ['running', 'ui-status--inactive'],
            default => ['booked', 'ui-status--active'],
        };
    };
@endphp
{{-- Lịch hỏi thi (ADR-0038 D4): the ca of a chặng Nói hẹn giờ with their students; the examiner records each. --}}
<div id="assessment-interview-schedule" class="lf-admin-ui lf-admin-ui--list" data-ui-row-actions data-assessment-section="interviews"
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_interview_action_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />

    {{-- A tab of Kết quả & Chấm bài (ADR-0036 Amendment 1.21); Hôm nay | Sắp tới | Đã qua chưa ghi are chips of the tab. --}}
    <x-ui-list-head :title="__('lf.LF_navigation_menu_assessment_results')" :text="__('lf.LF_assessment_interview_schedule_help')" />

    <div class="ui-result-tabbar">
        @include('assessments.results.partials.tabs', ['activeTab' => 'interviews'])
    </div>

    <section class="mk-section" aria-labelledby="admin-page-title">
        <nav class="ui-chip-list ui-interview-views" aria-label="{{ __('lf.LF_navigation_menu_assessment_interviews') }}">
            @foreach (['today', 'upcoming', 'unrecorded'] as $tab)
                <a href="{{ route($routePrefix.'.index', ['view' => $tab] + $keep) }}" @class(['ui-chip', 'cursor-interaction', 'is-active' => $view === $tab])
                   @if ($view === $tab) aria-current="page" @endif>
                    {{ __('lf.LF_assessment_interview_view_'.$tab) }}
                    @if ($tab === 'unrecorded')<span class="ui-tab-count">{{ $unrecorded }}</span>@endif
                </a>
            @endforeach
        </nav>
        {{-- Foldable filter bar, as the other tabs of Kết quả (Owner 2026-12-21). --}}
        <div class="mk-tablebar mk-tablebar--filters mk-tablebar--fold ui-result-filterbar">
            <form class="mk-filter-form" method="GET" action="{{ route($routePrefix.'.index') }}" data-ui-live-filter
                  x-data x-on:change="$event.target.name === 'date' && $el.requestSubmit()">
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-interview-filter-quiz">{{ __('lf.LF_assessment_registration_quiz') }}</label>
                    <select id="assessment-interview-filter-quiz" name="quiz_id" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_registration_all_quizzes') }}</option>
                        @foreach ($quizzes as $quiz)
                            <option value="{{ $quiz->id }}" @selected($filters['quiz_id'] === (int) $quiz->id)>{{ $quiz->title }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($examiners->isNotEmpty())
                    <div class="ui-field mk-search">
                        <label class="ui-field__label ui-sr-only" for="assessment-interview-filter-examiner">{{ __('lf.LF_assessment_interview_examiner') }}</label>
                        <select id="assessment-interview-filter-examiner" name="examiner_id" data-ui-kit-select {!! $selectLabels !!}>
                            <option value="">{{ __('lf.LF_assessment_interview_all_examiners') }}</option>
                            @foreach ($examiners as $examiner)
                                <option value="{{ $examiner->id }}" @selected($filters['examiner_id'] === (int) $examiner->id)>{{ $examiner->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @if ($view === 'today')
                    <div class="ui-field mk-search">
                        <label class="ui-field__label ui-sr-only" for="assessment-interview-filter-date">{{ __('lf.LF_assessment_interview_slot_date') }}</label>
                        <x-ui-date-input id="assessment-interview-filter-date" name="date" :value="$filters['date']" />
                    </div>
                @endif
                <span class="ui-live-slot" data-ui-live-region="clear-filters">
                    @if ($hasActiveFilters)
                        <a class="ui-button ui-button--text cursor-interaction" href="{{ route($routePrefix.'.index', ['view' => $view]) }}">{{ __('lf.LF_assessment_category_clear_filters') }}</a>
                    @endif
                </span>
                <input type="hidden" name="view" value="{{ $view }}">

                <x-ui-filter-more />
            </form>
        </div>

        <div class="mk-table-scroll" data-ui-live-region="table" role="region" aria-label="{{ __('lf.LF_navigation_menu_assessment_interviews') }}" tabindex="0">
            <table aria-labelledby="admin-page-title">
                <colgroup>
                    <col class="mk-col-sequence">
                    <col>
                    <col class="mk-col-status">
                    <col class="mk-col-action-wide">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_interview_student') }}</th>
                        {{-- Each state of a candidate in the header's tip, names bold (rà Kiểm tra 2026-12-09). --}}
                        @php
                            $stateHelp = collect(['booked', 'running', 'done', 'absent'])
                                ->map(fn ($state) => '• '.__('lf.LF_assessment_interview_state_'.$state)."\t".__('lf.LF_assessment_interview_state_'.$state.'_help'))->implode("\n");
                        @endphp
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}
                            <x-info-tip class="lf-info-tip--wide" align="end" :text="$stateHelp" /></th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                @forelse ($slots as $slot)
                    @php $begun = now()->gte($slot->starts_at); @endphp
                    <tbody data-interview-slot="{{ $slot->id }}">
                        <tr class="ui-quiz-section-row">
                            <th scope="rowgroup" colspan="4" class="mk-text-cell">
                                <span class="ui-quiz-section-title">{{ $hour($slot->starts_at) }}–{{ $hour($slot->ends_at) }} · {{ $day($slot->starts_at) }} · {{ $slot->quiz_title }}</span>
                                <span class="ui-caption">
                                    {{ $slot->examiner_name }}
                                    · {{ $slot->place_type === 'online' ? __('lf.LF_assessment_interview_place_online') : $slot->place }}
                                    · {{ __('lf.LF_assessment_interview_seats', ['taken' => $slot->taken, 'capacity' => $slot->capacity]) }}
                                    @if ($slot->meeting_url)
                                        · <a href="{{ $slot->meeting_url }}" target="_blank" rel="noopener noreferrer">{{ __('lf.LF_assessment_interview_open_link') }}</a>
                                    @endif
                                </span>
                            </th>
                        </tr>
                        @forelse ($slot->bookings as $booking)
                            @php [$key, $class] = $state($booking); @endphp
                            <tr data-interview-booking="{{ $booking->id }}">
                                <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                                <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_interview_student') }}">
                                    <span class="mk-name-line"><span class="mk-name-text">{{ $booking->student_name }}</span></span>
                                    <p class="ui-caption">{{ $booking->student_email }}</p>
                                </td>
                                <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                    <span class="ui-status {{ $class }}">
                                        {{ __('lf.LF_assessment_interview_state_'.$key) }}@if ($key === 'done' && $booking->stage_score !== null) · {{ $trim($booking->stage_score) }} / {{ $trim($booking->stage_max) }}@endif
                                    </span>
                                </td>
                                <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                    <a class="ux-row-edit cursor-interaction" href="{{ route($routePrefix.'.show', $booking->id) }}"
                                       aria-label="{{ __('lf.LF_assessment_interview_open') }}: {{ $booking->student_name }}" data-tooltip="{{ __('lf.LF_assessment_interview_open') }}">
                                        <x-backend-icon name="arrow-right" class="ui-icon" />
                                    </a>
                                    @if ($booking->status === 'booked')
                                        @if ($begun && $booking->stage_status === 'pending')
                                            <button type="button" class="ux-row-edit cursor-interaction" data-ui-confirm-post
                                                    data-url="{{ route($routePrefix.'.absent', $booking->id) }}"
                                                    data-confirm-title="{{ __('lf.LF_assessment_interview_absent') }}"
                                                    data-confirm-message="{{ __('lf.LF_assessment_interview_absent_confirm', ['name' => $booking->student_name]) }}"
                                                    data-confirm-label="{{ __('lf.LF_assessment_interview_absent') }}"
                                                    aria-label="{{ __('lf.LF_assessment_interview_absent') }}: {{ $booking->student_name }}"
                                                    data-tooltip="{{ __('lf.LF_assessment_interview_absent') }}">
                                                <x-backend-icon name="user" class="ui-icon" />
                                            </button>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr class="mk-empty-row">
                                <td class="mk-empty" colspan="4"><div role="status"><p class="ui-caption">{{ __('lf.LF_assessment_interview_slot_no_students') }}</p></div></td>
                            </tr>
                        @endforelse
                    </tbody>
                @empty
                    <tbody>
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="4">
                                <div role="status">
                                    <strong>{{ __('lf.LF_assessment_interview_no_schedule_'.$view) }}</strong>
                                    <p class="ui-caption">{{ __('lf.LF_assessment_interview_no_schedule_help') }}</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                @endforelse
            </table>
        </div>
    </section>
</div>
@endsection
