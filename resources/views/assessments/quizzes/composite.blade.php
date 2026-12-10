@extends('layouts.backend')

@section('title', $quiz->title)
@section('page_title', $quiz->title)

@section('page_title_hidden', '1')

@section('page_back')
    <x-page-back-link :href="route($routePrefix.'.index')" :label="__('lf.LF_navigation_menu_assessment_quizzes')" />
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
@php
    $statusClass = ['draft' => 'ui-status--draft', 'published' => 'ui-status--active', 'archived' => 'ui-status--archived'];
    // Bài thi tổ hợp (ADR-0036 D5): stages instead of sections and questions; graded through its component quizzes.
    $tabs = [
        'info' => __('lf.LF_assessment_quiz_tab_info'),
        'stages' => __('lf.LF_assessment_composite_tab_stages'),
        'publish' => __('lf.LF_assessment_quiz_tab_publish'),
    ];
    // Ca hỏi thi (ADR-0038 D2): once a version with a chặng Nói hẹn giờ is published.
    if ($interviewStage) {
        $tabs['interviews'] = __('lf.LF_assessment_interview_tab_slots');
    }
    $activeTab = array_key_exists((string) request()->query('tab'), $tabs) ? (string) request()->query('tab') : 'info';
    $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    // The sitting: timed stages and the breaks between them; a chặng Nói hẹn giờ is outside the clock (ADR-0038 D1.4).
    $timedStages = $stages->where('stage_mode', 'timed')->values();
    $minutes = (int) $timedStages->sum('duration_minutes') + (int) $timedStages->slice(0, -1)->sum('break_minutes');
    $scoring = \App\Services\Assessment\CompositeScoring::class;
    // What a stage gives (ADR-0036 Amendment 1.20, D5.11) and the exam: sum or average of them (D5.12).
    $stageMax = fn ($stage) => $scoring::stageMax($stage, (float) ($stage->items->first()->total_points ?? 0));
    $examMax = $scoring::totalMax($stages->map($stageMax)->values()->all(), $quiz->total_method);
@endphp
<div id="assessment-quiz-page" class="lf-admin-ui lf-admin-ui--list" data-ui-dialog-form-scope data-ui-row-actions
     data-assessment-section="quizzes" data-assessment-quiz="{{ $quiz->id }}"
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_question_delete_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />

    @if ($errors->any())
        <div class="admin-alert admin-alert-danger" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="GET" action="{{ route($routePrefix.'.show', $quiz->id) }}" data-ui-live-filter hidden>
        <input type="hidden" name="tab" value="{{ $activeTab }}">
    </form>

    {{-- The whole quiz: name, state, and the buttons that change the state of the whole quiz. --}}
    <section class="mk-section ui-framework__identity ui-quiz-identity" aria-labelledby="assessment-quiz-identity-title" data-ui-live-region="identity">
        <div class="ui-version__identity">
            <p class="ui-version__eyebrow">
                {{ __('lf.LF_assessment_composite') }} ·
                @if ($currentVersion)
                    {{ __('lf.LF_assessment_quiz_current_version', ['number' => $currentVersion->version_no, 'date' => \Illuminate\Support\Carbon::parse($currentVersion->published_at)->format('d/m/Y H:i')]) }}
                @else
                    {{ __('lf.LF_assessment_quiz_never_published') }}
                @endif
            </p>
            <h2 id="assessment-quiz-identity-title">{{ $quiz->title }}</h2>
            <div class="ui-version__chips">
                <span class="ui-status {{ $statusClass[$quiz->status] ?? '' }}">{{ __('lf.LF_assessment_quiz_status_'.$quiz->status) }}</span>
                <span @class(['ui-status', 'ui-status--active' => $quiz->registration_open, 'ui-status--archived' => ! $quiz->registration_open])>
                    {{ $quiz->registration_open ? __('lf.LF_assessment_quiz_registration_open') : __('lf.LF_assessment_quiz_registration_closed_state') }}
                </span>
                <span class="ui-caption">{{ trans_choice('lf.LF_assessment_registration_active_count', $activeRegistrations, ['count' => $activeRegistrations]) }}</span>
            </div>
        </div>
        @if ($quiz->status !== 'draft')
            <div class="ui-enroll-head__actions">
                @if ($quiz->status === 'published')
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-dialog-form-open
                            data-ui-dialog-form-for="assessment-quiz-page"
                            data-url="{{ route(str_replace('quizzes', 'assignments', $routePrefix).'.create', ['quiz_id' => $quiz->id]) }}" aria-haspopup="dialog">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_assignment_create') }}
                    </button>
                    <form method="POST" action="{{ route($routePrefix.'.registration', $quiz->id) }}" class="ui-inline-form">
                        @csrf
                        <input type="hidden" name="open" value="{{ $quiz->registration_open ? 0 : 1 }}">
                        <button type="submit" class="ui-button ui-button--outline cursor-interaction">
                            {{ $quiz->registration_open ? __('lf.LF_assessment_quiz_close_registration') : __('lf.LF_assessment_quiz_open_registration') }}
                        </button>
                    </form>
                    <form method="POST" action="{{ route($routePrefix.'.archive', $quiz->id) }}" class="ui-inline-form">
                        @csrf
                        <button type="submit" class="ui-button ui-button--outline cursor-interaction">{{ __('lf.LF_assessment_quiz_archive') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route($routePrefix.'.restore', $quiz->id) }}" class="ui-inline-form">
                        @csrf
                        <button type="submit" class="ui-button ui-button--outline cursor-interaction">{{ __('lf.LF_assessment_quiz_restore') }}</button>
                    </form>
                @endif
            </div>
        @endif
    </section>

    {{-- Always present, so a dialog save can show or hide the notice. --}}
    <div data-ui-live-region="changes">
        @if ($hasChanges && $quiz->status !== 'archived')
            <div class="ui-quiz-notice" role="status">
                <x-backend-icon name="circle-alert" class="ui-icon" />
                <span>
                    {{ __('lf.LF_assessment_quiz_unpublished_changes') }}
                    @if ($activeTab !== 'publish')
                        <a href="{{ route($routePrefix.'.show', ['id' => $quiz->id, 'tab' => 'publish']) }}">{{ __('lf.LF_assessment_quiz_go_publish') }}</a>
                    @endif
                </span>
            </div>
        @endif
    </div>

    <nav class="course-template-tabs ui-quiz-tabs" data-ui-live-region="tabs" aria-label="{{ __('lf.LF_assessment_quiz_tabs_label') }}">
        @foreach ($tabs as $tab => $label)
            <a href="{{ route($routePrefix.'.show', ['id' => $quiz->id, 'tab' => $tab]) }}"
               @class(['course-template-tab', 'is-active' => $activeTab === $tab])
               @if ($activeTab === $tab) aria-current="page" @endif>
                {{ $label }}
                @if ($tab === 'stages')<span class="ui-tab-count">{{ $stages->count() }}</span>@endif
                @if ($tab === 'publish' && $versions->isNotEmpty())<span class="ui-tab-count">{{ $versions->count() }}</span>@endif
                @if ($tab === 'interviews' && ! $pastSlots)<span class="ui-tab-count">{{ $slots->where('status', 'open')->count() }}</span>@endif
            </a>
        @endforeach
    </nav>

    {{-- Thông tin: the settings a new version carries; the time is the stages'. --}}
    <section id="assessment-quiz-tab-info" class="mk-section" aria-labelledby="assessment-quiz-info-title" data-ui-live-region="info"
             @if ($activeTab !== 'info') hidden @endif>
        <div class="ui-summary-head">
            <div>
                <h2 id="assessment-quiz-info-title">{{ __('lf.LF_assessment_quiz_info') }}</h2>
                <p class="ui-caption">{{ __('lf.LF_assessment_composite_info_help') }}</p>
            </div>
            <div class="mk-table-top__actions">
                <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-dialog-form-open
                        data-ui-dialog-form-for="assessment-quiz-page" data-ui-dialog-form-hash-open
                        data-url="{{ route($routePrefix.'.edit', $quiz->id) }}" aria-haspopup="dialog">
                    <x-backend-icon name="square-pen" class="ui-icon" />
                    {{ __('lf.LF_assessment_composite_edit') }}
                </button>
            </div>
        </div>
        {{-- Three columns (rà Kiểm tra 2026-12-09), the first two rows as on an Đề / Bài tập: Loại, Danh mục, Thời gian;
             Số lượt làm, Hiện kết quả, Điểm đạt. Then Cách tính tổng and Làm tròn tổng, as in the form; Giới thiệu
             across. --}}
        <dl class="ui-summary ui-quiz-summary">
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_quiz_type') }}</dt>
                <dd>{{ __('lf.LF_assessment_composite') }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_question_category') }}</dt>
                <dd>{{ $category ?? __('lf.LF_assessment_question_no_category') }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_quiz_duration') }}</dt>
                <dd>{{ $minutes > 0 ? __('lf.LF_assessment_composite_duration_total', ['count' => $minutes]) : __('lf.LF_assessment_composite_no_stages') }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_quiz_max_attempts') }}</dt>
                <dd>{{ $quiz->max_attempts === null ? __('lf.LF_assessment_quiz_attempts_unlimited') : trans_choice('lf.LF_assessment_quiz_attempts_count', (int) $quiz->max_attempts, ['count' => $quiz->max_attempts]) }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_quiz_show_result') }}</dt>
                <dd>{{ __('lf.LF_assessment_quiz_result_'.$quiz->show_result_mode) }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_quiz_pass_score') }}</dt>
                <dd>
                    {{ $quiz->pass_score_percentage !== null ? $trim($quiz->pass_score_percentage).'%' : __('lf.LF_assessment_quiz_no_pass_score') }}
                    @if ($quiz->pass_score_percentage !== null && $examMax > 0)
                        {{-- The mark in points too (D5.12.3): "≈ 6,5 / 9". --}}
                        <span class="ui-caption">{{ __('lf.LF_assessment_composite_pass_points', ['points' => $scoring::show($scoring::round($examMax * (float) $quiz->pass_score_percentage / 100, $quiz->total_rounding ?? '0.01')), 'max' => $scoring::show($examMax)]) }}</span>
                    @endif
                </dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_composite_total_method') }}</dt>
                <dd>{{ __('lf.LF_assessment_composite_total_method_'.($quiz->total_method ?? 'sum')) }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_composite_total_rounding') }}</dt>
                <dd>{{ $quiz->total_rounding !== null ? __('lf.LF_assessment_composite_total_rounding_step', ['step' => $scoring::show((float) $quiz->total_rounding)]) : __('lf.LF_assessment_composite_total_rounding_none') }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_grade_scale') }}</dt>
                <dd>{{ \App\Services\Assessment\GradeScale::summary($quiz->grade_scale) ?? __('lf.LF_assessment_grade_scale_none') }}</dd>
            </div>
            @if (filled($quiz->description))
                <div class="ui-summary__item ui-summary__item--wide">
                    <dt>{{ __('lf.LF_assessment_quiz_description') }}</dt>
                    <dd class="ui-passage-content">{{ $quiz->description }}</dd>
                </div>
            @endif
        </dl>
    </section>

    {{-- Chặng: each stage with its clock, rule and quizzes; done in order, one after the other. --}}
    <section id="assessment-quiz-tab-stages" class="mk-section" aria-labelledby="assessment-composite-stages-title"
             @if ($activeTab !== 'stages') hidden @endif>
        <div class="mk-tablebar ui-composite-stagebar">
            <div>
                <h2 id="assessment-composite-stages-title" class="ui-passage-section-title">{{ __('lf.LF_assessment_composite_tab_stages') }}</h2>
                <div data-ui-live-region="totals">
                    <p class="ui-caption">{{ __('lf.LF_assessment_composite_stages_help', ['max' => \App\Services\Assessment\AssessmentCompositeService::MAX_STAGES]) }}</p>
                    @if ($stages->isNotEmpty())
                        {{-- The sitting at a glance (rà UI 2026-12-07): stages, clock with its breaks, the most the exam can give. --}}
                        @php
                            $breakMinutes = (int) $timedStages->slice(0, -1)->sum('break_minutes');
                            $totalPoints = $examMax;
                        @endphp
                        <p class="ui-composite-totals">
                            <span>{{ trans_choice('lf.LF_assessment_composite_stage_count', $stages->count(), ['count' => $stages->count()]) }}</span>
                            <span class="ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_composite_tip_total_minutes') }}" aria-description="{{ __('lf.LF_assessment_composite_tip_total_minutes') }}" data-tooltip-align="start" data-tooltip-placement="bottom">{{ __('lf.LF_assessment_quiz_minutes', ['count' => $minutes]) }}@if ($breakMinutes > 0) ({{ __('lf.LF_assessment_composite_totals_breaks', ['count' => $breakMinutes]) }})@endif</span>
                            <span class="ui-tip" tabindex="0" data-tooltip="{{ __(($quiz->total_method ?? 'sum') === 'average' ? 'lf.LF_assessment_composite_tip_total_points_average' : 'lf.LF_assessment_composite_tip_total_points') }}" aria-description="{{ __(($quiz->total_method ?? 'sum') === 'average' ? 'lf.LF_assessment_composite_tip_total_points_average' : 'lf.LF_assessment_composite_tip_total_points') }}" data-tooltip-align="start" data-tooltip-placement="bottom">{{ __('lf.LF_assessment_composite_totals_points', ['points' => $trim($totalPoints)]) }}</span>
                        </p>
                    @endif
                </div>
            </div>
            <div class="mk-table-top__actions">
                <button type="button" class="ui-button ui-button--outline cursor-interaction"
                        data-ui-dialog-form-open data-ui-dialog-form-for="assessment-quiz-page"
                        data-url="{{ route($routePrefix.'.stages.create', $quiz->id) }}" aria-haspopup="dialog"
                        @disabled($stages->count() >= \App\Services\Assessment\AssessmentCompositeService::MAX_STAGES)>
                    <x-backend-icon name="plus" class="ui-icon" />
                    {{ __('lf.LF_assessment_composite_stage_create') }}
                </button>
            </div>
        </div>

        <div class="mk-table-scroll" data-ui-live-region="stages" role="region" aria-label="{{ __('lf.LF_assessment_composite_tab_stages') }}" tabindex="0">
            {{-- Số thứ tự, Điểm, Trạng thái and Thao tác are centred (rà Kiểm tra 2026-12-09). The actions sit on a grid of
                 five, the trash of a quiz in the last place, so it is right under the stage's. --}}
            <table class="ui-composite-stages" aria-labelledby="assessment-composite-stages-title">
                <colgroup>
                    <col class="mk-col-sequence">
                    <col>
                    <col class="mk-col-count">
                    <col class="mk-col-status">
                    <col class="mk-col-action-wide">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_registration_quiz') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_question_points') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                @forelse ($stages as $stage)
                    @php
                        $interview = $stage->stage_mode === 'interview';
                        $nextIsInterview = ($stages->values()->get($loop->index + 1)?->stage_mode ?? null) === 'interview';
                        $elective = $stage->choose_count !== null;
                        $full = $elective ? $stage->items->count() >= \App\Services\Assessment\AssessmentCompositeService::MAX_ELECTIVE : $stage->items->isNotEmpty();
                    @endphp
                    <tbody data-composite-stage="{{ $stage->id }}">
                        <tr class="ui-quiz-section-row">
                            <th scope="rowgroup" colspan="2" class="mk-text-cell">
                                <span class="ui-quiz-section-title">{{ __('lf.LF_assessment_composite_stage_number', ['number' => $loop->iteration]) }}: {{ $stage->title }}</span>
                                @php
                                    // Each fact of the stage names itself in a tooltip (rà UI 2026-12-07): [text, explanation].
                                    $converted = $stage->converted_points !== null ? $trim($stage->converted_points) : null;
                                    $meta = [];
                                    if ($interview) {
                                        $meta[] = [__('lf.LF_assessment_composite_stage_type_interview'), __('lf.LF_assessment_composite_stage_type_interview_help')];
                                        $meta[] = [__('lf.LF_assessment_composite_interview_minutes_value', ['count' => $stage->duration_minutes]), __('lf.LF_assessment_composite_tip_interview_minutes')];
                                        $meta[] = [__('lf.LF_assessment_composite_interview_due_value', ['count' => (int) $stage->interview_due_days]), __('lf.LF_assessment_composite_tip_interview_due', ['count' => (int) $stage->interview_due_days])];
                                    } else {
                                        $meta[] = [__('lf.LF_assessment_quiz_minutes', ['count' => $stage->duration_minutes]), __('lf.LF_assessment_composite_tip_minutes')];
                                        if (! $loop->last && ! $nextIsInterview && (int) $stage->break_minutes > 0) {
                                            $meta[] = [__('lf.LF_assessment_composite_stage_break_value', ['count' => (int) $stage->break_minutes]), __('lf.LF_assessment_composite_tip_break')];
                                        }
                                        $meta[] = $elective
                                            ? [__('lf.LF_assessment_composite_stage_rule_elective', ['choose' => $stage->choose_count, 'count' => $stage->items->count()]), __('lf.LF_assessment_composite_tip_elective', ['choose' => $stage->choose_count])]
                                            : [__('lf.LF_assessment_composite_stage_type_fixed'), __('lf.LF_assessment_composite_stage_type_fixed_help')];
                                    }
                                    $method = $stage->score_method ?? ($converted !== null ? 'proportional' : 'raw');
                                    $meta[] = match ($method) {
                                        'proportional' => [__('lf.LF_assessment_composite_stage_points_value', ['points' => $converted]), __('lf.LF_assessment_composite_tip_converted', ['points' => $converted])],
                                        'table' => [__('lf.LF_assessment_composite_stage_table_value', ['count' => count($scoring::decode($stage->score_table))]), __('lf.LF_assessment_composite_tip_table')],
                                        default => [__('lf.LF_assessment_composite_stage_points_raw'), __('lf.LF_assessment_composite_tip_raw')],
                                    };
                                    if ($stage->eliminatory_score !== null) {
                                        $meta[] = [__('lf.LF_assessment_composite_stage_eliminatory_value', ['score' => $scoring::show((float) $stage->eliminatory_score)]),
                                            __('lf.LF_assessment_composite_tip_eliminatory', ['score' => $scoring::show((float) $stage->eliminatory_score)])];
                                    }
                                    // What publishing will refuse for this stage (AssessmentCompositeService::problems()), shown where it is fixed.
                                    $count = $stage->items->count();
                                    $missing = $elective ? ($count < 2 || (int) $stage->choose_count >= $count) : $count !== 1;
                                @endphp
                                <span class="ui-caption ui-composite-meta">
                                    @foreach ($meta as [$text, $tip])
                                        <span class="ui-tip" tabindex="0" data-tooltip="{{ $tip }}" aria-description="{{ $tip }}" data-tooltip-align="start" data-tooltip-placement="bottom">{{ $text }}</span>@unless ($loop->last)<span aria-hidden="true"> · </span>@endunless
                                    @endforeach
                                </span>
                            </th>
                            <td class="mk-count-cell">
                                @if ($stage->items->isNotEmpty() || $method !== 'raw')
                                    @php
                                        $pointsTip = $method === 'raw' ? __('lf.LF_assessment_composite_tip_stage_points_raw') : __('lf.LF_assessment_composite_tip_stage_points_converted');
                                    @endphp
                                    <span class="ui-tip" tabindex="0" data-tooltip="{{ $pointsTip }}" aria-description="{{ $pointsTip }}" data-tooltip-placement="bottom"><strong>{{ $trim($stageMax($stage)) }}</strong></span>
                                @else
                                    <span class="mk-na">—</span>
                                @endif
                            </td>
                            <td class="ux-action-cell">
                                @if ($missing)
                                    @php
                                        $missingTip = $elective ? __('lf.LF_assessment_composite_tip_missing_elective', ['min' => max(2, (int) $stage->choose_count + 1)]) : __('lf.LF_assessment_composite_tip_missing_fixed');
                                    @endphp
                                    <span class="ui-status ui-status--inactive ui-tip" tabindex="0" data-tooltip="{{ $missingTip }}" aria-description="{{ $missingTip }}" data-tooltip-placement="bottom">{{ __('lf.LF_assessment_composite_stage_missing') }}</span>
                                @endif
                            </td>
                            <td class="ux-action-cell">
                                <span class="ui-composite-actions">
                                <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                        data-url="{{ route($routePrefix.'.stages.quizzes.pick', [$quiz->id, $stage->id]) }}" aria-haspopup="dialog"
                                        @disabled($full)
                                        aria-label="{{ __('lf.LF_assessment_composite_add_quizzes') }}: {{ $stage->title }}"
                                        data-tooltip="{{ $full ? __('lf.LF_assessment_composite_stage_full') : __('lf.LF_assessment_composite_add_quizzes') }}">
                                    <x-backend-icon name="plus" class="ui-icon" />
                                </button>
                                <span class="ui-passage-move">
                                    @foreach (['up' => ! $loop->first && ! $interview, 'down' => ! $loop->last && ! $interview && ! $nextIsInterview] as $direction => $enabled)
                                        <form method="POST" action="{{ route($routePrefix.'.stages.move', [$quiz->id, $stage->id]) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                            <button type="submit" class="ux-row-edit cursor-interaction" @disabled(! $enabled)
                                                    aria-label="{{ __('lf.LF_assessment_passage_move_'.$direction) }}: {{ $stage->title }}"
                                                    data-tooltip="{{ __('lf.LF_assessment_passage_move_'.$direction) }}">
                                                <x-backend-icon name="chevron-down" @class(['ui-icon', 'ui-icon--flip' => $direction === 'up']) />
                                            </button>
                                        </form>
                                    @endforeach
                                </span>
                                <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                        data-url="{{ route($routePrefix.'.stages.edit', [$quiz->id, $stage->id]) }}" aria-haspopup="dialog"
                                        aria-label="{{ __('lf.LF_assessment_composite_stage_edit') }}: {{ $stage->title }}"
                                        data-tooltip="{{ __('lf.LF_assessment_composite_stage_edit') }}">
                                    <x-backend-icon name="square-pen" class="ui-icon" />
                                </button>
                                <button type="button" class="ux-row-edit cursor-interaction" data-ui-row-delete
                                        data-url="{{ route($routePrefix.'.stages.destroy', [$quiz->id, $stage->id]) }}"
                                        data-confirm-title="{{ __('lf.LF_assessment_composite_stage_delete') }}"
                                        data-confirm-message="{{ __('lf.LF_assessment_composite_stage_delete_confirm', ['title' => $stage->title]) }}"
                                        data-confirm-label="{{ __('lf.LF_assessment_category_bulk_delete') }}"
                                        aria-label="{{ __('lf.LF_assessment_composite_stage_delete') }}: {{ $stage->title }}"
                                        data-tooltip="{{ __('lf.LF_assessment_composite_stage_delete') }}">
                                    <x-backend-icon name="trash-2" class="ui-icon" />
                                </button>
                                </span>
                            </td>
                        </tr>
                        @forelse ($stage->items as $item)
                            @php $ready = $item->status === 'published' && $item->current_version_id !== null; @endphp
                            <tr data-composite-item="{{ $item->id }}">
                                <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                                <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_registration_quiz') }}">
                                    <span class="mk-name-line"><a class="mk-name-text" href="{{ route($routePrefix.'.show', $item->component_quiz_id) }}">{{ $item->title }}</a></span>
                                    <p class="ui-caption">
                                        @if ($item->assessment_type){{ __('lf.LF_assessment_quiz_type_'.$item->assessment_type) }}@endif
                                        @if ($item->version_no) · {{ __('lf.LF_assessment_quiz_version_number', ['number' => $item->version_no]) }} · {{ trans_choice('lf.LF_assessment_quiz_totals', (int) $item->question_count, ['count' => $item->question_count, 'points' => $trim($item->total_points)]) }} @endif
                                    </p>
                                </td>
                                <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_question_points') }}">
                                    @if ($item->total_points !== null && $converted !== null)
                                        <span class="ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_composite_tip_item_points', ['points' => $trim($item->total_points), 'converted' => $converted]) }}" aria-description="{{ __('lf.LF_assessment_composite_tip_item_points', ['points' => $trim($item->total_points), 'converted' => $converted]) }}" data-tooltip-placement="bottom">{{ $trim($item->total_points) }}</span>
                                    @else
                                        {{ $item->total_points !== null ? $trim($item->total_points) : '—' }}
                                    @endif
                                </td>
                                <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                    @if ($ready)
                                        <span class="ui-status ui-status--active ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_composite_tip_item_ready', ['number' => $item->version_no]) }}" aria-description="{{ __('lf.LF_assessment_composite_tip_item_ready', ['number' => $item->version_no]) }}" data-tooltip-placement="bottom">{{ __('lf.LF_assessment_quiz_status_published') }}</span>
                                    @else
                                        <span class="ui-status ui-status--inactive ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_composite_item_not_ready_help') }}" aria-description="{{ __('lf.LF_assessment_composite_item_not_ready_help') }}" data-tooltip-placement="bottom">{{ __('lf.LF_assessment_quiz_status_'.$item->status) }}</span>
                                    @endif
                                </td>
                                <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                    <span class="ui-composite-actions">
                                    <button type="button" class="ux-row-edit ui-composite-actions__last cursor-interaction" data-ui-row-delete
                                            data-url="{{ route($routePrefix.'.stage-items.destroy', [$quiz->id, $item->id]) }}"
                                            data-confirm-title="{{ __('lf.LF_assessment_composite_quiz_remove') }}"
                                            data-confirm-message="{{ __('lf.LF_assessment_composite_quiz_remove_confirm', ['title' => $item->title]) }}"
                                            data-confirm-label="{{ __('lf.LF_assessment_quiz_remove') }}"
                                            aria-label="{{ __('lf.LF_assessment_composite_quiz_remove') }}: {{ $item->title }}"
                                            data-tooltip="{{ __('lf.LF_assessment_composite_quiz_remove') }}">
                                        <x-backend-icon name="trash-2" class="ui-icon" />
                                    </button>
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr class="mk-empty-row">
                                <td class="mk-empty" colspan="5">
                                    <div role="status"><p class="ui-caption">{{ $stage->choose_count !== null ? __('lf.LF_assessment_composite_stage_empty_elective') : __('lf.LF_assessment_composite_stage_empty') }}</p></div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                @empty
                    <tbody>
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="5">
                                <div role="status">
                                    <strong>{{ __('lf.LF_assessment_composite_no_stages') }}</strong>
                                    <p class="ui-caption">{{ __('lf.LF_assessment_composite_no_stages_help') }}</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                @endforelse
            </table>
        </div>
    </section>

    @if ($interviewStage)
        @include('assessments.interviews.partials.slots')
    @endif

    {{-- Xuất bản: freezes the stages and each component's current version. --}}
    <section id="assessment-quiz-tab-publish" class="mk-section" aria-labelledby="assessment-quiz-versions-title" data-ui-live-region="versions"
             @if ($activeTab !== 'publish') hidden @endif>
        <div class="ui-summary-head">
            <div>
                <h2 id="assessment-quiz-versions-title">{{ __('lf.LF_assessment_quiz_versions') }}</h2>
                <p class="ui-caption">{{ __('lf.LF_assessment_composite_versions_help') }}</p>
            </div>
            @unless ($quiz->status === 'archived')
                <div class="mk-table-top__actions">
                    @php $publishLabel = $currentVersion ? __('lf.LF_assessment_quiz_publish_again') : __('lf.LF_assessment_quiz_publish'); @endphp
                    {{-- A version cannot be changed or deleted once published, so the button asks first and says what it publishes. --}}
                    <form method="POST" action="{{ route($routePrefix.'.publish', $quiz->id) }}" class="ui-inline-form"
                          data-lf-confirm-title="{{ __('lf.LF_assessment_quiz_publish_confirm_title', ['number' => (int) $versions->max('version_no') + 1]) }}"
                          data-lf-confirm="{{ __($currentVersion ? 'lf.LF_assessment_quiz_publish_confirm_again' : 'lf.LF_assessment_quiz_publish_confirm_first', ['summary' => trans_choice('lf.LF_assessment_composite_publish_summary', $stages->count(), ['count' => $stages->count()])]) }}"
                          data-lf-confirm-label="{{ $publishLabel }}">
                        @csrf
                        <button type="submit" class="ui-button ui-button--primary cursor-interaction" @disabled($problems !== [])
                                @if ($problems !== []) data-tooltip="{{ $problems[0] }}" @endif>
                            <x-backend-icon name="check" class="ui-icon" />
                            {{ $publishLabel }}
                        </button>
                    </form>
                </div>
            @endunless
        </div>
        @if ($problems !== [] && $quiz->status !== 'archived')
            <div class="ui-quiz-notice" role="status">
                <x-backend-icon name="circle-alert" class="ui-icon" />
                <ul class="ui-composite-problems">
                    @foreach ($problems as $problem)
                        <li>{{ $problem }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="mk-table-scroll" role="region" aria-label="{{ __('lf.LF_assessment_quiz_versions') }}" tabindex="0">
            {{-- Phiên bản reads left; the date, the publisher and the numbers are centred in even columns (rà Kiểm tra 2026-12-09). --}}
            <table class="ui-quiz-versions" aria-labelledby="assessment-quiz-versions-title">
                <thead>
                    <tr>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_quiz_version') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_quiz_published_at') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_quiz_published_by') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_quiz_total_points') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($versions as $version)
                        <tr>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_quiz_version') }}">
                                {{ __('lf.LF_assessment_quiz_version_number', ['number' => $version->version_no]) }}
                                @if ((int) $version->id === (int) $quiz->current_version_id)
                                    <span class="ui-status ui-status--active">{{ __('lf.LF_assessment_quiz_version_current') }}</span>
                                @endif
                            </td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_quiz_published_at') }}">{{ \Illuminate\Support\Carbon::parse($version->published_at)->format('d/m/Y H:i') }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_quiz_published_by') }}">{{ $version->publisher_name }}</td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_quiz_total_points') }}">{{ $trim($version->total_points) }}</td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="4">
                                <div role="status"><p class="ui-caption">{{ __('lf.LF_assessment_quiz_versions_empty') }}</p></div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('assessments.passages.partials.dialog-host', ['dialogTitleId' => 'assessment-quiz-dialog-title assessment-composite-stage-dialog-title assessment-composite-picker-title assessment-assignment-dialog-title assessment-interview-slot-dialog-title'])
</div>
@endsection
