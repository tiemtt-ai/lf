@extends('layouts.backend')

@section('title', __('lf.LF_navigation_menu_assessment_results'))
@section('page_title', __('lf.LF_navigation_menu_assessment_results'))

@section('page_title_hidden', '1')

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
@php
    $isAdmin = auth()->user()->role === 'customer_admin';
    $defaultGrader = ! $isAdmin && $filters['tab'] === 'pending' ? 'mine_unassigned' : 'all';
    $hasActiveFilters = $filters['keyword'] !== '' || $filters['quiz_id'] || $filters['status'] || $filters['grade'] || $filters['grader'] !== $defaultGrader;
    $graderOptions = $isAdmin
        ? ['all' => __('lf.LF_assessment_grader_filter_all'), 'unassigned' => __('lf.LF_assessment_grader_filter_unassigned')] + $teachers->pluck('name', 'id')->all()
        : ['all' => __('lf.LF_assessment_grader_filter_all'), 'mine_unassigned' => __('lf.LF_assessment_grader_filter_mine_unassigned'),
           'mine' => __('lf.LF_assessment_grader_filter_mine'), 'unassigned' => __('lf.LF_assessment_grader_filter_unassigned')];
    // Xếp loại (ADR-0036 Amendment 1.22, D9.8.10): a column once a row has a label or the chosen quiz has a scale.
    $gradeShown = $gradeOptions !== [] || $attempts->getCollection()->contains(fn ($attempt) => $attempt->grade_label !== null);
    $columns = $gradeShown ? 10 : 9;
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_filters')).'"';
    // Decimal comma in Vietnamese, as on the student's pages (rà Kết quả 2026-12-09).
    $trim = \App\Support\ScoreNumber::format(...);
    $interviewsShown = \App\Services\Assessment\AssessmentInterviewService::shownTo(auth()->user());
@endphp
<div id="assessment-result-list" class="lf-admin-ui lf-admin-ui--list" data-assessment-section="results" data-ui-dialog-form-scope data-ui-row-actions
     data-csrf="{{ csrf_token() }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />

    <x-ui-list-head :title="__('lf.LF_navigation_menu_assessment_results')" :text="__('lf.LF_assessment_results_help')" />

    <div class="ui-result-tabbar">
        @include('assessments.results.partials.tabs', ['activeTab' => $filters['tab']])
    </div>

    <section class="mk-section" aria-labelledby="admin-page-title">
        {{-- Foldable filter bar, as Giao bài (Owner 2026-12-21): the filters and "Xóa bộ lọc" on one row. --}}
        <div class="mk-tablebar mk-tablebar--filters mk-tablebar--fold ui-result-filterbar">
            <form class="mk-filter-form" method="GET" action="{{ route($routePrefix.'.index') }}" role="search" data-ui-live-filter>
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-result-keyword">{{ __('lf.LF_common_button_search') }}</label>
                    <div class="ui-search">
                        <input id="assessment-result-keyword" type="search" name="keyword" maxlength="255" value="{{ $filters['keyword'] }}"
                               placeholder="{{ __('lf.LF_assessment_registration_search_placeholder') }}">
                        <button type="submit" class="ui-button cursor-interaction" aria-label="{{ __('lf.LF_common_button_search') }}">
                            <x-backend-icon name="search" class="ui-icon" />
                        </button>
                    </div>
                </div>
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-result-quiz">{{ __('lf.LF_assessment_registration_quiz') }}</label>
                    <select id="assessment-result-quiz" name="quiz_id" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_registration_all_quizzes') }}</option>
                        @foreach ($quizzes as $quiz)
                            <option value="{{ $quiz->id }}" @selected($filters['quiz_id'] === (int) $quiz->id)>{{ $quiz->title }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- Live slot: the Xếp loại filter comes with a quiz that has a grade scale (ADR-0036 Amendment 1.22). --}}
                <span class="ui-live-slot" data-ui-live-region="grade-filter">
                    @if ($gradeOptions !== [])
                        <span class="ui-field mk-search">
                            <label class="ui-field__label ui-sr-only" for="assessment-result-grade">{{ __('lf.LF_assessment_grade_label') }}</label>
                            <select id="assessment-result-grade" name="grade" data-ui-kit-select {!! $selectLabels !!}>
                                <option value="">{{ __('lf.LF_assessment_grade_filter_all') }}</option>
                                @foreach ($gradeOptions as $gradeOption)
                                    <option value="{{ $gradeOption }}" @selected($filters['grade'] === $gradeOption)>{{ $gradeOption }}</option>
                                @endforeach
                            </select>
                        </span>
                    @endif
                </span>
                @if ($filters['tab'] !== 'pending')
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-result-status">{{ __('lf.LF_assessment_category_status') }}</label>
                    <select id="assessment-result-status" name="status" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_category_all_statuses') }}</option>
                        {{-- The states the Trạng thái column shows; Chờ thi Nói once the centre uses chặng Nói hẹn giờ. --}}
                        @foreach (\App\Http\Controllers\Assessment\AssessmentResultController::STATES as $statusOption)
                            @continue($statusOption === 'interview' && ! $interviewsShown)
                            <option value="{{ $statusOption }}" @selected($filters['status'] === $statusOption)>{{ __('lf.LF_assessment_result_state_'.$statusOption) }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                {{-- data-filter-idle: the list's own default (a teacher's pending list) is no filter in use, so it does not open the bar. --}}
                <div class="ui-field mk-search" @if ($filters['grader'] === $defaultGrader) data-filter-idle @endif>
                    <label class="ui-field__label ui-sr-only" for="assessment-result-grader">{{ __('lf.LF_assessment_grader_column') }}</label>
                    <select id="assessment-result-grader" name="grader" data-ui-kit-select {!! $selectLabels !!} @if ($defaultGrader === 'all') data-ui-all-value="all" @endif>
                        @foreach ($graderOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['grader'] === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <span class="ui-live-slot" data-ui-live-region="clear-filters">
                    @if ($hasActiveFilters)
                        <a class="ui-button ui-button--text cursor-interaction" href="{{ route($routePrefix.'.index', $filters['tab'] === 'pending' ? ['tab' => 'pending'] : []) }}">
                            {{ __('lf.LF_assessment_category_clear_filters') }}
                        </a>
                    @endif
                </span>
                @if ($filters['tab'] === 'pending')
                    <input type="hidden" name="tab" value="pending">
                @endif

                <x-ui-filter-more />
            </form>

            <div class="mk-table-top__actions">
                {{-- The list buttons, as on the other lists (UI Kit, rà UI 2026-12-12): Xuất Excel follows the
                     current tab and filters after a live search (live slot). --}}
                <span class="ui-live-slot" data-ui-live-region="export">
                    <a class="ui-button ui-button--outline cursor-interaction" download
                       href="{{ route($routePrefix.'.export', array_filter($filters, fn ($value, $key) => match ($key) { 'tab' => $value === 'pending', 'grader' => $value !== $defaultGrader, default => $value !== null && $value !== '' }, ARRAY_FILTER_USE_BOTH)) }}">
                        <x-backend-icon name="file-output" class="ui-icon" />
                        {{ __('lf.LF_export_excel') }}
                    </a>
                </span>
            </div>
        </div>

        <div class="mk-table-scroll" data-ui-live-region="table" role="region" aria-label="{{ __('lf.LF_navigation_menu_assessment_results') }}" tabindex="0">
            <table @class(['ui-asm-table', 'ui-asm-table--wide', 'ui-result-table', 'ui-result-table--grade' => $gradeShown]) aria-labelledby="admin-page-title">
                <colgroup>
                    <col class="ui-result-col-sequence">
                    <col class="ui-result-col-student">
                    <col>
                    <col class="ui-asm-col-date">
                    <col class="ui-asm-col-score">
                    <col class="ui-result-col-rate">
                    @if ($gradeShown)
                        <col class="ui-result-col-grade">
                    @endif
                    <col class="ui-result-col-status">
                    <col class="ui-result-col-grader">
                    <col class="ui-result-col-action">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_registration_student') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_registration_quiz') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_result_submitted_at') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_result_score') }}</th>
                        {{-- Its own column, labelled, not a bare caption under the score (rà UI 2026-12-17). --}}
                        <th scope="col" class="mk-count-cell"><span class="ui-field__label--tip">{{ __('lf.LF_assessment_learner_score_rate_label') }} <x-info-tip :text="__('lf.LF_assessment_learner_score_rate_help')" align="end" /></span></th>
                        @if ($gradeShown)
                            <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_grade_label') }}</th>
                        @endif
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_grader_column') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($attempts as $attempt)
                        @php
                            $held = $attempt->holder_id !== null && $attempt->holder_status === 'active';
                            $mine = $held && (int) $attempt->holder_id === (int) auth()->id();
                            // A Bài thi tổ hợp is graded through the quizzes of its stages (ADR-0036 D5). Until it is graded its
                            // total is not a score yet: "—", not "0 / 100" (rà Kết quả 2026-12-09).
                            $isComposite = $attempt->quiz_kind === 'composite';
                            $state = match (true) {
                                $attempt->status === 'in_progress' => 'in_progress',
                                (int) ($attempt->interview_waiting ?? 0) > 0 => 'interview',
                                default => $attempt->grading_status,
                            };
                            $showScore = $attempt->score !== null && ! ($isComposite && $attempt->grading_status === 'pending');
                        @endphp
                        <tr>
                            <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $attempts->firstItem() + $loop->index }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_registration_student') }}">
                                <span class="mk-name-line"><span class="mk-name-text">{{ $attempt->student_name }}</span></span>
                                <p class="ui-caption ui-result-email" title="{{ $attempt->student_email }}">{{ $attempt->student_email }}</p>
                            </td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_registration_quiz') }}">
                                <span class="ui-result-quiz-title" title="{{ $attempt->quiz_title }}">{{ $attempt->quiz_title }}</span>
                                <p class="ui-caption">{{ __('lf.LF_assessment_quiz_version_number', ['number' => $attempt->version_no]) }} · {{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}</p>
                                @if ($attempt->composite_title)
                                    <p class="ui-caption" data-result-composite>{{ __('lf.LF_assessment_composite_result_in', ['exam' => $attempt->composite_title, 'number' => $attempt->composite_stage_no]) }}</p>
                                @elseif ($isComposite)
                                    <p class="ui-caption">{{ __('lf.LF_assessment_composite') }}</p>
                                @endif
                                @if ($attempt->enrollment_id || $attempt->composite_enrollment_id)
                                    @php $courseLine = __('lf.LF_assessment_result_course_source', ['course' => $attempt->course_title ?? '—']); @endphp
                                    <p class="ui-caption ui-result-course" title="{{ $courseLine }}" data-result-course>{{ $courseLine }}</p>
                                @endif
                            </td>
                            <td class="mk-text-cell ui-asm-nowrap" data-label="{{ __('lf.LF_assessment_result_submitted_at') }}">
                                {{ $attempt->submitted_at ? \Illuminate\Support\Carbon::parse($attempt->submitted_at)->format('d/m/Y H:i') : '—' }}
                                @if (\App\Services\Assessment\AssessmentAssignmentService::isLate($attempt->assessment_type, \App\Services\Assessment\AssessmentAssignmentService::dueFor($attempt->assignment_due_at, $attempt->personal_due_at ?? null), $attempt->submitted_at))
                                    <p class="ui-caption ui-asm-late">{{ __('lf.LF_assessment_assignment_late') }}</p>
                                @endif
                            </td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_result_score') }}">
                                @if ($showScore)
                                    {{-- The score, then the verdict or "Tạm tính"; the rate has its own column (rà UI 2026-12-17). --}}
                                    <strong class="ui-result-score">{{ $trim($attempt->score) }} / {{ $trim($attempt->max_score) }}</strong>
                                    @if ($attempt->passed !== null || $attempt->grading_status === 'pending')
                                    <span class="ui-result-score-meta">
                                        @if ($attempt->passed !== null)
                                            <span @class(['ui-status', 'ui-result-verdict', 'ui-status--active' => $attempt->passed, 'ui-status--danger' => ! $attempt->passed])>{{ $attempt->passed ? __('lf.LF_assessment_result_passed') : __('lf.LF_assessment_result_failed') }}</span>
                                        @else
                                            <span class="ui-caption ui-result-provisional ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_result_score_provisional') }}" aria-description="{{ __('lf.LF_assessment_result_score_provisional') }}">{{ __('lf.LF_assessment_result_provisional_short') }}</span>
                                        @endif
                                    </span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_learner_score_rate_label') }}" data-result-rate>
                                @if ($showScore)
                                    <strong class="ui-result-score">{{ $trim($attempt->score_percentage) }}%</strong>
                                @else
                                    —
                                @endif
                            </td>
                            @if ($gradeShown)
                                <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_grade_label') }}">
                                    @if ($showScore && $attempt->grade_label !== null)
                                        <span class="ui-grade-label" data-result-grade>{{ $attempt->grade_label }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                            <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                <span @class(['ui-status', 'ui-status--draft' => $state === 'in_progress', 'ui-status--inactive' => in_array($state, ['interview', 'pending'], true),
                                              'ui-status--active' => in_array($state, ['completed', 'not_required'], true)])>{{ __('lf.LF_assessment_result_state_'.$state) }}</span>
                                @if ($isComposite && $filters['tab'] !== 'pending' && (int) ($attempt->stage_pending ?? 0) > 0)
                                    {{-- Its stages' quizzes are graded one by one (Chờ chấm lists them): the link opens the exam's stages. --}}
                                    <a class="ui-caption ui-result-stage-pending" data-result-stage-pending
                                       href="{{ route($routePrefix.'.show', $attempt->id) }}#assessment-composite-result-stages">{{ __('lf.LF_assessment_result_stage_pending', ['count' => (int) $attempt->stage_pending]) }}</a>
                                @endif
                            </td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_grader_column') }}">
                                @if ($attempt->holder_id !== null)
                                    <span @class(['ui-result-grader', 'is-mine' => $mine])>{{ $mine ? __('lf.LF_assessment_grader_you') : $attempt->holder_name }}</span>
                                    @if ($held && $attempt->grading_status === 'pending')
                                        <p class="ui-caption">{{ __('lf.LF_assessment_grader_holding') }}</p>
                                    @endif
                                @elseif (! $isComposite && $attempt->status !== 'in_progress' && $attempt->grading_status === 'pending')
                                    <span class="ui-caption">{{ __('lf.LF_assessment_grader_unassigned') }}</span>
                                @elseif ($isComposite && $attempt->status !== 'in_progress' && $attempt->grading_status === 'pending')
                                    {{-- Each quiz of each stage has its own grader, in Chờ chấm. --}}
                                    <span class="ui-caption">{{ __('lf.LF_assessment_grader_by_stage') }}</span>
                                @else
                                    <span class="ui-caption">—</span>
                                @endif
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                @if (! $isComposite && ! $isAdmin && $mayGrade && ! $held && $attempt->grading_status === 'pending' && $attempt->status !== 'in_progress')
                                    <form method="POST" action="{{ route($routePrefix.'.claim', $attempt->id) }}" class="ui-inline-form">
                                        @csrf
                                        <button type="submit" class="ux-row-edit cursor-interaction"
                                                aria-label="{{ __('lf.LF_assessment_grader_claim') }}: {{ $attempt->student_name }}"
                                                data-tooltip="{{ __('lf.LF_assessment_grader_claim') }}">
                                            <x-backend-icon name="clipboard-check" class="ui-icon" />
                                        </button>
                                    </form>
                                @endif
                                @if (! $isComposite && $attempt->grading_status === 'pending' && $attempt->status !== 'in_progress')
                                    <a class="ux-row-edit cursor-interaction" href="{{ route($routePrefix.'.show', $attempt->id) }}"
                                       aria-label="{{ __('lf.LF_assessment_result_grade') }}: {{ $attempt->student_name }}"
                                       data-tooltip="{{ __('lf.LF_assessment_result_grade') }}">
                                        <x-backend-icon name="square-pen" class="ui-icon" />
                                    </a>
                                @else
                                    <a class="ux-row-edit cursor-interaction" href="{{ route($routePrefix.'.show', $attempt->id) }}"
                                       aria-label="{{ __('lf.LF_assessment_result_view') }}: {{ $attempt->student_name }}"
                                       data-tooltip="{{ __('lf.LF_assessment_result_view') }}">
                                        <x-backend-icon name="eye" class="ui-icon" />
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="{{ $columns }}">
                                <div role="status">
                                    <strong>{{ $filters['tab'] === 'pending' ? __('lf.LF_assessment_result_pending_empty') : ($hasActiveFilters ? __('lf.LF_assessment_result_filter_empty') : __('lf.LF_assessment_result_empty')) }}</strong>
                                    <p class="ui-caption">{{ __('lf.LF_assessment_result_empty_help') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-ui-list-foot :paginator="$attempts"
            :label="__('lf.LF_navigation_menu_assessment_results')"
            :page-size-label="__('lf.LF_assessment_category_page_size')"
            :page-size-option="__('lf.LF_assessment_category_page_size_option', ['count' => $attempts->perPage()])" />
    </section>

</div>
@endsection
