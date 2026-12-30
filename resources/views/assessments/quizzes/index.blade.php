@extends('layouts.backend')

@section('title', __('lf.LF_navigation_menu_assessment_quizzes'))
@section('page_title', __('lf.LF_navigation_menu_assessment_quizzes'))

@section('page_title_hidden', '1')

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
@php
    $hasActiveFilters = $filters['keyword'] !== '' || $filters['category_id'] || $filters['assessment_type'] || $filters['status'] || $filters['question_type'] || $filters['source'] || $filters['variants'];
    $listFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
    $statusClass = ['draft' => 'ui-status--draft', 'published' => 'ui-status--active', 'archived' => 'ui-status--archived'];
    $columns = $showAuthor ? 9 : 8;
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_filters')).'"';
@endphp
<div id="assessment-quiz-list" class="lf-admin-ui lf-admin-ui--list" data-ui-dialog-form-scope data-ui-row-actions
     data-assessment-section="quizzes"
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_question_delete_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />

    @if ($errors->any())
        <div class="admin-alert admin-alert-danger">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-ui-list-head :title="__('lf.LF_navigation_menu_assessment_quizzes')" :text="__('lf.LF_assessment_quizzes_help')">
        <x-slot:after>
            <button type="button" class="ui-question-sample__link cursor-interaction" aria-haspopup="dialog" x-data
                    x-on:click="document.getElementById('assessment-quiz-uses').showModal()">
                <x-backend-icon name="eye" class="ui-icon" />{{ __('lf.LF_assessment_uses_button') }}
            </button>
        </x-slot:after>
    </x-ui-list-head>
    @include('assessments.quizzes.uses-dialog')

    <section class="mk-section" aria-labelledby="admin-page-title">
        {{-- Foldable filter bar (rà UI 2026-12-12, as the enrollment list): one row of filters, the rest behind "Thêm bộ lọc". --}}
        <div class="mk-tablebar mk-tablebar--filters mk-tablebar--fold">
            <form class="mk-filter-form" method="GET" action="{{ route($routePrefix.'.index') }}" role="search" data-ui-live-filter>
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-quiz-keyword">{{ __('lf.LF_common_button_search') }}</label>
                    <div class="ui-search">
                        <input id="assessment-quiz-keyword" type="search" name="keyword" maxlength="255" value="{{ $filters['keyword'] }}"
                               placeholder="{{ __('lf.LF_assessment_quiz_search_placeholder') }}">
                        <button type="submit" class="ui-button cursor-interaction" aria-label="{{ __('lf.LF_common_button_search') }}">
                            <x-backend-icon name="search" class="ui-icon" />
                        </button>
                    </div>
                </div>

                {{-- Nguồn (ADR-0041 D6.4): a teacher's own quizzes, the ones shared with them (to try, give or copy), or
                     both; an admin's Đang chia sẻ. --}}
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-quiz-source">{{ __('lf.LF_assessment_share_source') }}</label>
                    <select id="assessment-quiz-source" name="source" data-ui-kit-select {!! $selectLabels !!}>
                        @if ($isTeacher)
                            <option value="">{{ __('lf.LF_assessment_quiz_source_mine') }}</option>
                            <option value="shared" @selected($filters['source'] === 'shared')>{{ \App\Services\Assessment\AssessmentSharing::sourceLabel('shared', auth()->user()) }}</option>
                            <option value="all" @selected($filters['source'] === 'all')>{{ __('lf.LF_assessment_share_source_all') }}</option>
                        @else
                            <option value="">{{ __('lf.LF_assessment_share_source_all') }}</option>
                            <option value="shared" @selected($filters['source'] === 'shared')>{{ \App\Services\Assessment\AssessmentSharing::sourceLabel('shared', auth()->user()) }}</option>
                        @endif
                    </select>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-quiz-category">{{ __('lf.LF_assessment_question_category') }}</label>
                    <select id="assessment-quiz-category" name="category_id" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_question_all_categories') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($filters['category_id'] === (int) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-quiz-type">{{ __('lf.LF_assessment_quiz_type') }}</label>
                    <select id="assessment-quiz-type" name="assessment_type" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_quiz_all_types') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentQuizService::TYPES as $type)
                            <option value="{{ $type }}" @selected($filters['assessment_type'] === $type)>{{ __('lf.LF_assessment_quiz_type_'.$type) }}</option>
                        @endforeach
                        <option value="composite" @selected($filters['assessment_type'] === 'composite')>{{ __('lf.LF_assessment_composite') }}</option>
                    </select>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-quiz-question-type">{{ __('lf.LF_assessment_quiz_filter_question_type') }}</label>
                    <select id="assessment-quiz-question-type" name="question_type" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_quiz_all_question_types') }}</option>
                        <option value="manual" @selected($filters['question_type'] === 'manual')>{{ __('lf.LF_assessment_quiz_question_type_manual') }}</option>
                        @foreach (\App\Services\Assessment\QuestionTypes\QuestionTypes::keys() as $questionType)
                            <option value="{{ $questionType }}" @selected($filters['question_type'] === $questionType)>{{ __('lf.LF_assessment_question_type_'.$questionType) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-quiz-status">{{ __('lf.LF_assessment_category_status') }}</label>
                    <select id="assessment-quiz-status" name="status" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_category_all_statuses') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentQuizService::STATUSES as $statusOption)
                            <option value="{{ $statusOption }}" @selected($filters['status'] === $statusOption)>{{ __('lf.LF_assessment_quiz_status_'.$statusOption) }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Câu tương đương (ADR-0042): as the caption of each row; Đề thi, Bài thi tổ hợp and Bốc câu mỗi lượt are in neither. --}}
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-quiz-variants">{{ __('lf.LF_assessment_variant_label') }}</label>
                    <select id="assessment-quiz-variants" name="variants" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_variant_filter_all') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentQuestionService::VARIANT_FILTERS as $variantOption)
                            <option value="{{ $variantOption }}" @selected($filters['variants'] === $variantOption)>{{ __('lf.LF_assessment_variant_filter_'.$variantOption) }}</option>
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

            <x-ui-list-toolbar :url="route($routePrefix.'.bulk-destroy')" name="ids[]"
                :label="__('lf.LF_assessment_category_bulk_delete')"
                :confirm-title="__('lf.LF_assessment_quiz_bulk_delete_title')"
                :confirm-message="__('lf.LF_assessment_quiz_bulk_delete_confirm', ['count' => ':count'])"
                :confirm-label="__('lf.LF_assessment_category_bulk_delete')"
                :blocked-hint="__('lf.LF_assessment_quiz_bulk_delete_blocked')">
                <x-slot:create>
                    <button type="button" class="ui-button ui-button--outline cursor-interaction"
                            data-ui-dialog-form-open data-ui-dialog-form-for="assessment-quiz-list"
                            data-url="{{ route($routePrefix.'.create') }}" aria-haspopup="dialog">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_quiz_create') }}
                    </button>
                    <button type="button" class="ui-button ui-button--outline cursor-interaction"
                            data-ui-dialog-form-open data-ui-dialog-form-for="assessment-quiz-list"
                            data-url="{{ route($routePrefix.'.create', ['kind' => 'composite']) }}" aria-haspopup="dialog">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_composite_create') }}
                    </button>
                    @include('assessments.captures.partials.entry')
                </x-slot:create>
                {{-- Chia sẻ (ADR-0041 D9): the single quizzes checked, or every one of the filters; the popup counts them. --}}
                <button type="button" class="ui-button ui-button--outline cursor-interaction"
                        data-ui-bulk-open data-ui-bulk-open-any data-ui-bulk-open-all
                        data-url-base="{{ route($routePrefix.'.share.create', $listFilters) }}" data-url="{{ route($routePrefix.'.share.create', $listFilters) }}"
                        data-ui-dialog-form-open data-ui-dialog-form-for="assessment-quiz-list" aria-haspopup="dialog">
                    <x-backend-icon name="share-2" class="ui-icon" />
                    {{ __('lf.LF_assessment_share_button') }}<span data-ui-bulk-open-count data-text-selected=" (:count)" aria-live="polite"></span>
                </button>
                <button type="button" class="ui-button ui-button--outline cursor-interaction" disabled
                        data-ui-bulk-open data-url-base="{{ route($routePrefix.'.graders.create') }}"
                        data-ui-dialog-form-open data-ui-dialog-form-for="assessment-quiz-list" aria-haspopup="dialog">
                    <x-backend-icon name="user-cog" class="ui-icon" />
                    {{ __('lf.LF_assessment_grader_assign') }}<span data-ui-bulk-open-count data-text-selected=" (:count)" aria-live="polite"></span>
                </button>
            </x-ui-list-toolbar>
        </div>

        <div class="mk-table-scroll" data-ui-live-region="table" role="region" aria-label="{{ __('lf.LF_navigation_menu_assessment_quizzes') }}" tabindex="0">
            {{-- rà Kiểm tra 2026-12-06: the title column comes first (the others narrower), the title wraps to two lines. --}}
            <table class="ui-asm-table ui-asm-table--bank ui-asm-table--quizzes" aria-labelledby="admin-page-title">
                <colgroup>
                    <col class="ui-col-check">
                    <col class="mk-col-sequence">
                    <col class="ui-asm-col-quiz-title">
                    <col class="ui-asm-col-category">
                    @if ($showAuthor)<col class="ui-asm-col-author">@endif
                    <col class="ui-asm-col-count">
                    <col class="ui-asm-col-quiz-graders">
                    <col class="ui-asm-col-status">
                    <col class="mk-col-action-wide">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="ui-check-cell">
                            <input type="checkbox" class="ui-bulk-box" data-ui-bulk-select-all aria-label="{{ __('lf.LF_assessment_quiz_select_all') }}">
                        </th>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_quiz_title') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_category') }}</th>
                        @if ($showAuthor)<th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_author') }}</th>@endif
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_quiz_question_count') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_grader_column') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($quizzes as $quiz)
                        @php
                            $needsGrading = in_array((int) $quiz->id, $gradable, true);
                            $deleteBlocker = (int) $quiz->version_count > 0
                                ? trans_choice('lf.LF_assessment_quiz_delete_blocked_versions', (int) $quiz->version_count, ['count' => $quiz->version_count])
                                : null;
                        @endphp
                        <tr>
                            <td class="ui-check-cell" data-label="{{ __('lf.LF_assessment_quiz_select') }}">
                                @if (! $quiz->mine)
                                    <span class="ui-bulk-lock" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_quiz_common_tip') }}" data-tooltip-align="start">
                                        <input type="checkbox" class="ui-bulk-box" disabled aria-label="{{ __('lf.LF_assessment_quiz_common_tip') }}">
                                    </span>
                                @else
                                {{-- A published quiz is chosen for Giao chấm only: it cannot be deleted (the delete button stays off). --}}
                                @if ($deleteBlocker)
                                    <span class="ui-bulk-lock ui-bulk-hint" data-tooltip="{{ $deleteBlocker }} · {{ __('lf.LF_assessment_quiz_select_graders_only') }}" data-tooltip-align="start">
                                        <input type="checkbox" class="ui-bulk-box" data-ui-bulk-item data-ui-bulk-no-delete @unless ($needsGrading) data-ui-bulk-no-open @endunless value="{{ $quiz->id }}"
                                               aria-label="{{ __('lf.LF_assessment_quiz_select') }}: {{ $quiz->title }}" aria-description="{{ $deleteBlocker }}">
                                    </span>
                                @else
                                    <input type="checkbox" class="ui-bulk-box" data-ui-bulk-item @unless ($needsGrading) data-ui-bulk-no-open @endunless value="{{ $quiz->id }}"
                                           aria-label="{{ __('lf.LF_assessment_quiz_select') }}: {{ $quiz->title }}">
                                @endif
                                @endif
                            </td>
                            <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $quizzes->firstItem() + $loop->index }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_quiz_title') }}">
                                <span class="mk-name-line">@if (! $quiz->mine)<span class="mk-name-text" title="{{ $quiz->title }}">{{ $quiz->title }}</span>@else<a class="mk-name-text" href="{{ route($routePrefix.'.show', $quiz->id) }}" title="{{ $quiz->title }}">{{ $quiz->title }}</a>@endif @if ($quiz->share_badge)<span class="ui-shared-badge">{{ $quiz->share_badge }}</span>@endif</span>
                                @php
                                    // Each part keeps to one line; the caption breaks only after a "·" (rà lại 2026-12-07).
                                    $metaParts = array_values(array_filter([
                                        $quiz->quiz_kind === 'composite' ? __('lf.LF_assessment_composite') : __('lf.LF_assessment_quiz_type_'.$quiz->assessment_type),
                                        $quiz->quiz_kind === 'composite'
                                            ? trans_choice('lf.LF_assessment_composite_stage_count', (int) $quiz->stage_count, ['count' => $quiz->stage_count])
                                            : ($quiz->duration_minutes ? __('lf.LF_assessment_quiz_minutes', ['count' => $quiz->duration_minutes]) : __('lf.LF_assessment_quiz_no_time_limit')),
                                        $quiz->max_attempts === null ? __('lf.LF_assessment_quiz_attempts_unlimited') : trans_choice('lf.LF_assessment_quiz_attempts_count', (int) $quiz->max_attempts, ['count' => $quiz->max_attempts]),
                                        $quiz->registration_open ? __('lf.LF_assessment_quiz_registration_open') : null,
                                        // Câu tương đương (ADR-0042 D10), counted as on the quiz page.
                                        $quiz->variant_positions > 0 ? __('lf.LF_assessment_variant_quiz_list', ['count' => $quiz->variant_positions, 'total' => (int) $quiz->question_count]) : null,
                                    ]));
                                @endphp
                                <p class="ui-caption">@foreach ($metaParts as $part)<span class="ui-asm-meta-part">{{ $part }}{{ $loop->last ? '' : ' ·' }}</span>{{ $loop->last ? '' : ' ' }}@endforeach</p>
                            </td>
                            <td @class(['mk-text-cell', 'mk-na' => ! $quiz->category_name]) data-label="{{ __('lf.LF_assessment_question_category') }}">
                                {{ $quiz->category_name ?? __('lf.LF_assessment_question_no_category') }}
                            </td>
                            @if ($showAuthor)
                                <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_author') }}">{{ $quiz->author_name }}</td>
                            @endif
                            <td @class(['mk-count-cell', 'mk-na' => (int) $quiz->question_count === 0]) data-label="{{ __('lf.LF_assessment_quiz_question_count') }}">{{ $quiz->quiz_kind === 'composite' ? '—' : (($quiz->draw_rules ?? null) !== null
                                ? __('lf.LF_assessment_draw_list_count', ['count' => \App\Services\Assessment\AssessmentDrawRules::count(\App\Services\Assessment\AssessmentDrawRules::decode($quiz->draw_rules))])
                                : number_format((int) $quiz->question_count)) }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_grader_column') }}">
                                {{-- Rà lại 2026-12-07: a Bài thi tổ hợp is graded in its component quizzes; "Chưa có" is a warning only
                                     once the quiz is published, a draft without graders is the normal state. --}}
                                @if ($quiz->quiz_kind === 'composite')
                                    <span class="mk-na ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_grader_composite_tip') }}" aria-description="{{ __('lf.LF_assessment_grader_composite_tip') }}">—</span>
                                @elseif (! $needsGrading)
                                    <span class="ui-caption ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_grader_not_needed_tip') }}" aria-description="{{ __('lf.LF_assessment_grader_not_needed_tip') }}">{{ __('lf.LF_assessment_grader_not_needed') }}</span>
                                @elseif ((int) $quiz->grader_count > 0)
                                    {{ trans_choice('lf.LF_assessment_grader_count', (int) $quiz->grader_count, ['count' => $quiz->grader_count]) }}
                                @else
                                    <span @class(['ui-tip', 'ui-status ui-status--inactive' => $quiz->status === 'published', 'ui-caption' => $quiz->status !== 'published']) tabindex="0" data-tooltip="{{ __('lf.LF_assessment_grader_none_tip') }}" aria-description="{{ __('lf.LF_assessment_grader_none_tip') }}">{{ __('lf.LF_assessment_grader_none_quiz') }}</span>
                                @endif
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                <span class="ui-status {{ $statusClass[$quiz->status] ?? '' }}">{{ __('lf.LF_assessment_quiz_status_'.$quiz->status) }}</span>
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                {{-- Shared with this teacher (ADR-0041 D4): only Xem thử and Nhân bản; a Bài thi tổ hợp is given from Giao bài. --}}
                                @if (! $quiz->mine && $quiz->quiz_kind === 'composite')
                                <span class="mk-na ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_quiz_shared_composite_tip') }}" aria-description="{{ __('lf.LF_assessment_quiz_shared_composite_tip') }}">—</span>
                                @elseif (! $quiz->mine)
                                <a class="ux-row-edit cursor-interaction" href="{{ route($routePrefix.'.preview', $quiz->id) }}" target="_blank" rel="noopener"
                                   aria-label="{{ __('lf.LF_assessment_preview') }}: {{ $quiz->title }}" data-tooltip="{{ __('lf.LF_assessment_preview') }}">
                                    <x-backend-icon name="eye" class="ui-icon" />
                                </a>
                                @else
                                <a class="ux-row-edit cursor-interaction" href="{{ route($routePrefix.'.show', $quiz->id) }}"
                                   aria-label="{{ __('lf.LF_assessment_quiz_manage') }}: {{ $quiz->title }}" data-tooltip="{{ __('lf.LF_assessment_quiz_manage') }}">
                                    <x-backend-icon name="sliders" class="ui-icon" />
                                </a>
                                <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                        data-url="{{ route($routePrefix.'.edit', $quiz->id) }}" aria-haspopup="dialog"
                                        aria-label="{{ __('lf.LF_assessment_quiz_edit') }}: {{ $quiz->title }}"
                                        data-tooltip="{{ __('lf.LF_assessment_quiz_edit') }}">
                                    <x-backend-icon name="square-pen" class="ui-icon" />
                                </button>
                                @endif
                                @if ($quiz->quiz_kind !== 'composite')
                                <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                        data-url="{{ route($routePrefix.'.duplicate.create', $quiz->id) }}" aria-haspopup="dialog"
                                        aria-label="{{ __('lf.LF_assessment_quiz_duplicate') }}: {{ $quiz->title }}"
                                        data-tooltip="{{ __('lf.LF_assessment_quiz_duplicate') }}">
                                    <x-backend-icon name="copy" class="ui-icon" />
                                </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="{{ $columns }}">
                                <div role="status">
                                    <strong>{{ $hasActiveFilters ? __('lf.LF_assessment_quiz_filter_empty') : __('lf.LF_assessment_quiz_empty') }}</strong>
                                    <p class="ui-caption">{{ $hasActiveFilters ? __('lf.LF_assessment_category_filter_empty_help') : __('lf.LF_assessment_quiz_empty_help') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-ui-list-foot :paginator="$quizzes"
            :label="__('lf.LF_navigation_menu_assessment_quizzes')"
            :page-size-label="__('lf.LF_assessment_category_page_size')"
            :page-size-option="__('lf.LF_assessment_category_page_size_option', ['count' => $quizzes->perPage()])" />
    </section>

    @include('assessments.passages.partials.dialog-host', ['dialogTitleId' => 'assessment-quiz-dialog-title assessment-quiz-graders-dialog-title assessment-share-dialog-title'])
</div>
@endsection
