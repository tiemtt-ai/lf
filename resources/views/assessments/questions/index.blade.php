@extends('layouts.backend')

@section('title', __('lf.LF_navigation_menu_assessment_questions'))
@section('page_title', __('lf.LF_navigation_menu_assessment_questions'))

@section('page_title_hidden', '1')

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/assessment-markup.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
@php
    $hasActiveFilters = $filters['keyword'] !== '' || $filters['category_id'] || $filters['question_type'] || $filters['cognitive_level'] || $filters['status'] || $filters['source'] || $filters['variants'];
    $statusClass = ['draft' => 'ui-status--draft', 'published' => 'ui-status--active', 'archived' => 'ui-status--archived'];
    $columns = 8;
@endphp
<div id="assessment-question-list" class="lf-admin-ui lf-admin-ui--list" data-ui-dialog-form-scope data-ui-row-actions
     data-assessment-section="questions"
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

    <x-ui-list-head :title="__('lf.LF_navigation_menu_assessment_bank')" :text="__('lf.LF_assessment_questions_help')" />

    @include('assessments.partials.bank-tabs', ['activeTab' => 'questions'])

    {{-- Nhóm câu tương đương (ADR-0042 D4.3): one original and its equivalents, where they are made, attached and detached. --}}
    @if ($group)
        <section class="mk-section ui-variant-group" aria-labelledby="assessment-variant-group-title" data-variant-group="{{ $group->id }}">
            <div class="ui-summary-head">
                <div>
                    <p class="ui-variant-group__back">
                        <a class="ui-link-button cursor-interaction" href="{{ route($routePrefix.'.index') }}">
                            <x-backend-icon name="arrow-left" class="ui-icon" />{{ __('lf.LF_assessment_variant_back') }}
                        </a>
                    </p>
                    <h2 id="assessment-variant-group-title" class="ui-passage-section-title ui-field__label--tip">
                        <span>{{ __('lf.LF_assessment_variant_group_title', ['count' => $group->variant_count, 'max' => $groupMax - 1]) }}</span>
                        <x-info-tip class="lf-info-tip--wide" :text="__('lf.LF_assessment_variant_group_help')" />
                    </h2>
                    <p class="ui-caption">{{ __('lf.LF_assessment_question_type_'.$group->question_type) }}</p>
                </div>
                @if ($group->can_edit)
                    <div class="mk-table-top__actions">
                        <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-dialog-form-open data-ui-dialog-form-for="assessment-question-list"
                                data-url="{{ route($routePrefix.'.variants.attach.create', $group->id) }}" aria-haspopup="dialog" @disabled($group->variant_count >= $groupMax - 1)>
                            <x-backend-icon name="link" class="ui-icon" />{{ __('lf.LF_assessment_variant_attach') }}
                        </button>
                        @include('assessments.captures.partials.similar-button', ['from' => 'questions', 'sourceId' => $group->id, 'scope' => 'assessment-question-list', 'disabled' => $group->variant_count >= $groupMax - 1])
                        <button type="button" class="ui-button ui-button--primary cursor-interaction" data-ui-confirm-post data-confirm-tone="primary"
                                data-url="{{ route($routePrefix.'.variants.store', $group->id) }}"
                                data-confirm-title="{{ __('lf.LF_assessment_variant_create') }}"
                                data-confirm-message="{{ __('lf.LF_assessment_variant_create_confirm') }}"
                                data-confirm-label="{{ __('lf.LF_assessment_variant_create') }}" @disabled($group->variant_count >= $groupMax - 1)>
                            <x-backend-icon name="copy-plus" class="ui-icon" />{{ __('lf.LF_assessment_variant_create') }}
                        </button>
                    </div>
                @endif
            </div>
        </section>
    @endif

    <section class="mk-section" aria-labelledby="admin-page-title">
        {{-- Foldable filter bar (Owner 2026-12-21, as the quiz list): one row of filters, the rest behind "Thêm bộ lọc". --}}
        <div class="mk-tablebar mk-tablebar--filters mk-tablebar--fold">
            <form class="mk-filter-form" method="GET" action="{{ route($routePrefix.'.index') }}" role="search" data-ui-live-filter>
                @if ($group)
                    <input type="hidden" name="variant_of" value="{{ $group->id }}">
                @endif
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-question-keyword">{{ __('lf.LF_common_button_search') }}</label>
                    <div class="ui-search">
                        <input id="assessment-question-keyword" type="search" name="keyword" maxlength="255" value="{{ $filters['keyword'] }}"
                               placeholder="{{ __('lf.LF_assessment_question_search_placeholder') }}">
                        <button type="submit" class="ui-button cursor-interaction" aria-label="{{ __('lf.LF_common_button_search') }}">
                            <x-backend-icon name="search" class="ui-icon" />
                        </button>
                    </div>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-question-category">{{ __('lf.LF_assessment_question_category') }}</label>
                    <select id="assessment-question-category" name="category_id" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_question_all_categories') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($filters['category_id'] === (int) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Dạng câu and Mức độ nhận thức open with every choice in view, as on the question form. --}}
                <div class="ui-field mk-search ui-question-type-field">
                    <label class="ui-field__label ui-sr-only" for="assessment-question-type">{{ __('lf.LF_assessment_question_type') }}</label>
                    <select id="assessment-question-type" name="question_type" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_question_all_types') }}</option>
                        @foreach (\App\Services\Assessment\QuestionTypes\QuestionTypes::keys() as $type)
                            <option value="{{ $type }}" @selected($filters['question_type'] === $type)>{{ __('lf.LF_assessment_question_type_'.$type) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="ui-field mk-search ui-question-cognitive-field">
                    <label class="ui-field__label ui-sr-only" for="assessment-question-cognitive">{{ __('lf.LF_assessment_question_cognitive') }}</label>
                    <select id="assessment-question-cognitive" name="cognitive_level" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_question_cognitive_any') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentQuestionService::COGNITIVE_LEVELS as $cognitive)
                            <option value="{{ $cognitive }}" @selected($filters['cognitive_level'] === $cognitive)>{{ __('lf.LF_assessment_question_cognitive_'.$cognitive) }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Nguồn (ADR-0040 D3.2): what the user made, or what is shared with the teachers of the centre. --}}
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-question-source">{{ __('lf.LF_assessment_share_source') }}</label>
                    <select id="assessment-question-source" name="source" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_share_source_all') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentQuestionService::SOURCES as $sourceOption)
                            <option value="{{ $sourceOption }}" @selected($filters['source'] === $sourceOption)>{{ \App\Services\Assessment\AssessmentSharing::sourceLabel($sourceOption, auth()->user()) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-question-status">{{ __('lf.LF_assessment_category_status') }}</label>
                    <select id="assessment-question-status" name="status" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_category_all_statuses') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentQuestionService::STATUSES as $statusOption)
                            <option value="{{ $statusOption }}" @selected($filters['status'] === $statusOption)>{{ __('lf.LF_assessment_question_status_'.$statusOption) }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Câu tương đương (ADR-0042): originals with a group, or lone questions without one; a group's own page has no use for it. --}}
                @unless ($group)
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-question-variants">{{ __('lf.LF_assessment_variant_label') }}</label>
                    <select id="assessment-question-variants" name="variants" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_variant_filter_all') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentQuestionService::VARIANT_FILTERS as $variantOption)
                            <option value="{{ $variantOption }}" @selected($filters['variants'] === $variantOption)>{{ __('lf.LF_assessment_variant_filter_'.$variantOption) }}</option>
                        @endforeach
                    </select>
                </div>
                @endunless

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
                :confirm-title="__('lf.LF_assessment_question_bulk_delete_title')"
                :confirm-message="__('lf.LF_assessment_question_bulk_delete_confirm', ['count' => ':count'])"
                :confirm-label="__('lf.LF_assessment_category_bulk_delete')"
                :blocked-hint="__('lf.LF_assessment_question_bulk_delete_blocked')">
                <x-slot:create>
                    <button type="button" class="ui-button ui-button--outline cursor-interaction"
                            data-ui-dialog-form-open data-ui-dialog-form-for="assessment-question-list"
                            data-url="{{ route($routePrefix.'.create') }}" aria-haspopup="dialog">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_question_create') }}
                    </button>
                    @include('assessments.captures.partials.entry')
                </x-slot:create>
                {{-- Dùng chung hàng loạt (ADR-0040 D2.3): the rows checked, or every row of the filters; the popup counts them.
                     A group follows its original (ADR-0042 D4.1): its page has neither sharing nor Excel. --}}
                @unless ($group)
                <button type="button" class="ui-button ui-button--outline cursor-interaction"
                        data-ui-bulk-open data-ui-bulk-open-any data-url-base="{{ route($routePrefix.'.share.create', array_filter($filters, fn ($value) => $value !== null && $value !== '')) }}"
                        data-url="{{ route($routePrefix.'.share.create', array_filter($filters, fn ($value) => $value !== null && $value !== '')) }}"
                        data-ui-dialog-form-open data-ui-dialog-form-for="assessment-question-list" aria-haspopup="dialog">
                    <x-backend-icon name="share-2" class="ui-icon" />
                    {{ __('lf.LF_assessment_share_button') }}<span data-ui-bulk-open-count data-text-selected=" (:count)" aria-live="polite"></span>
                </button>
                {{-- Nhập / Xuất Excel in one menu button (Owner 2026-12-12). The export follows the current filters after a live
                     search (live slot); what it leaves out is an ⓘ beside it (UI Kit, Owner 2026-12-05). --}}
                <x-ui-menu-button :label="__('lf.LF_assessment_question_excel')" icon="file-spreadsheet">
                    <button type="button" class="ui-menu-button__item cursor-interaction"
                            data-ui-dialog-form-open data-ui-dialog-form-for="assessment-question-list"
                            data-url="{{ route($routePrefix.'.import.create') }}" aria-haspopup="dialog">
                        <x-backend-icon name="file-input" class="ui-icon" />
                        {{ __('lf.LF_assessment_question_import') }}
                    </button>
                    <span class="ui-live-slot" data-ui-live-region="export">
                        <span class="ui-menu-button__row">
                            <a class="ui-menu-button__item cursor-interaction" download
                               href="{{ route($routePrefix.'.export', array_filter($filters, fn ($value) => $value !== null && $value !== '')) }}">
                                <x-backend-icon name="file-output" class="ui-icon" />
                                {{ __('lf.LF_assessment_question_export') }}
                            </a>
                            @if ($exportSkipped > 0)
                                <x-info-tip :text="__('lf.LF_assessment_question_export_skipped', ['count' => $exportSkipped])" align="end" />
                            @endif
                        </span>
                    </span>
                </x-ui-menu-button>
                @endunless
            </x-ui-list-toolbar>
        </div>

        <div class="mk-table-scroll" data-ui-live-region="table" role="region" aria-label="{{ __('lf.LF_navigation_menu_assessment_questions') }}" tabindex="0">
            <table class="ui-asm-table ui-asm-table--bank" aria-labelledby="admin-page-title">
                <colgroup>
                    <col class="ui-col-check">
                    <col class="mk-col-sequence">
                    <col>
                    <col class="ui-asm-col-category">
                    <col class="ui-asm-col-author">
                    <col class="ui-asm-col-count">
                    <col class="ui-asm-col-status">
                    <col class="mk-col-action-wide">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="ui-check-cell">
                            <input type="checkbox" class="ui-bulk-box" data-ui-bulk-select-all aria-label="{{ __('lf.LF_assessment_question_select_all') }}">
                        </th>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_prompt') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_category') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_author') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_question_points') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($questions as $question)
                        @php
                            $deleteBlocker = match (true) {
                                (int) $question->version_count > 0 => trans_choice('lf.LF_assessment_question_delete_blocked_versions', (int) $question->version_count, ['count' => $question->version_count]),
                                (int) $question->quiz_count > 0 => trans_choice('lf.LF_assessment_question_delete_blocked_quizzes', (int) $question->quiz_count, ['count' => $question->quiz_count]),
                                default => null,
                            };
                            $label = \Illuminate\Support\Str::limit((string) $question->prompt, 60);
                        @endphp
                        <tr>
                            <td class="ui-check-cell" data-label="{{ __('lf.LF_assessment_question_select') }}">
                                {{-- Another person's shared question is only used (ADR-0040 D3.3); one in a quiz is still chosen for
                                     Dùng chung, not for Xóa; a child question follows its passage for Dùng chung. --}}
                                @if (! $question->can_edit)
                                    <span class="ui-bulk-lock" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_share_not_yours') }}" data-tooltip-align="start">
                                        <input type="checkbox" class="ui-bulk-box" disabled aria-label="{{ __('lf.LF_assessment_share_not_yours') }}">
                                    </span>
                                @elseif ($deleteBlocker)
                                    <span class="ui-bulk-lock ui-bulk-hint" data-tooltip="{{ $deleteBlocker }}" data-tooltip-align="start">
                                        <input type="checkbox" class="ui-bulk-box" data-ui-bulk-item data-ui-bulk-no-delete @if ($question->passage_id) data-ui-bulk-no-open @endif value="{{ $question->id }}"
                                               aria-label="{{ __('lf.LF_assessment_question_select') }}: {{ $label }}" aria-description="{{ $deleteBlocker }}">
                                    </span>
                                @else
                                    <input type="checkbox" class="ui-bulk-box" data-ui-bulk-item @if ($question->passage_id) data-ui-bulk-no-open @endif value="{{ $question->id }}"
                                           aria-label="{{ __('lf.LF_assessment_question_select') }}: {{ $label }}">
                                @endif
                            </td>
                            <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $questions->firstItem() + $loop->index }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_prompt') }}">
                                <span class="mk-name-line"><span class="mk-name-text">{{ \Illuminate\Support\Str::limit((string) $question->prompt, 140) }}</span>@if ($question->share_badge)<span class="ui-shared-badge">{{ $question->share_badge }}</span>@endif</span>
                                <p class="ui-caption">
                                    {{ __('lf.LF_assessment_question_type_'.$question->question_type) }}
                                    @if ($question->skill_type) · {{ __('lf.LF_assessment_question_skill_'.$question->skill_type) }} @endif
                                    @if ($question->difficulty_level) · {{ __('lf.LF_assessment_question_level_'.$question->difficulty_level) }} @endif
                                    @if ($question->passage_title) · {{ __($question->passage_variant_of_id ? 'lf.LF_assessment_variant_in_passage' : 'lf.LF_assessment_question_in_passage', ['title' => $question->passage_title]) }} @endif
                                    @if ((int) $question->media_count > 0) · {{ trans_choice('lf.LF_assessment_question_media_count', (int) $question->media_count, ['count' => $question->media_count]) }} @endif
                                    {{-- Câu tương đương (ADR-0042 D4.3): an original says how many; in its group the equivalents say so. --}}
                                    @if ($question->variant_of_id)
                                        · <span data-variant-row>{{ __('lf.LF_assessment_variant_label') }}</span>
                                    @elseif ($group)
                                        · <span data-variant-original>{{ __('lf.LF_assessment_variant_original') }}</span>
                                    @elseif ((int) $question->variant_count > 0)
                                        · <a class="ui-link-button cursor-interaction" href="{{ route($routePrefix.'.index', ['variant_of' => $question->id]) }}" data-variant-count>{{ trans_choice('lf.LF_assessment_variant_count', (int) $question->variant_count, ['count' => $question->variant_count]) }}</a>
                                    @endif
                                </p>
                            </td>
                            <td @class(['mk-text-cell', 'mk-na' => ! $question->category_name]) data-label="{{ __('lf.LF_assessment_question_category') }}">
                                {{ $question->category_name ?? __('lf.LF_assessment_question_no_category') }}
                            </td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_author') }}">{{ $question->author_name }}</td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_question_points') }}">{{ rtrim(rtrim(number_format((float) $question->default_points, 2, ',', '.'), '0'), ',') }}</td>
                            <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                <span class="ui-status {{ $statusClass[$question->status] ?? '' }}">{{ __('lf.LF_assessment_question_status_'.$question->status) }}</span>
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                @php $openLabel = $question->can_edit ? __('lf.LF_assessment_question_edit') : __('lf.LF_assessment_question_view'); @endphp
                                <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                        data-url="{{ route($routePrefix.'.edit', $question->id) }}" aria-haspopup="dialog"
                                        aria-label="{{ $openLabel }}: {{ $label }}" data-tooltip="{{ $openLabel }}">
                                    <x-backend-icon :name="$question->can_edit ? 'square-pen' : 'eye'" class="ui-icon" />
                                </button>
                                {{-- Nhân bản câu (ADR-0040 D5.1): a lone question becomes a question of the user. --}}
                                @unless ($question->passage_id)
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-confirm-post data-confirm-tone="primary"
                                            data-url="{{ route($routePrefix.'.copy', $question->id) }}"
                                            data-confirm-title="{{ __('lf.LF_assessment_question_copy') }}"
                                            data-confirm-message="{{ __('lf.LF_assessment_question_copy_confirm') }}"
                                            data-confirm-label="{{ __('lf.LF_assessment_question_copy') }}"
                                            aria-label="{{ __('lf.LF_assessment_question_copy') }}: {{ $label }}" data-tooltip="{{ __('lf.LF_assessment_question_copy') }}">
                                        <x-backend-icon name="copy" class="ui-icon" />
                                    </button>
                                @endunless
                                {{-- Câu tương đương (ADR-0042 D3): the group of a lone original; an equivalent may leave it. --}}
                                @if (! $question->passage_id && ! $question->variant_of_id && ! $group)
                                    <a class="ux-row-edit cursor-interaction" href="{{ route($routePrefix.'.index', ['variant_of' => $question->id]) }}"
                                       aria-label="{{ __('lf.LF_assessment_variant_open') }}: {{ $label }}" data-tooltip="{{ __('lf.LF_assessment_variant_open') }}">
                                        <x-backend-icon name="layers" class="ui-icon" />
                                    </a>
                                @elseif ($question->variant_of_id && $question->can_edit)
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-confirm-post data-confirm-tone="primary"
                                            data-url="{{ route($routePrefix.'.variants.detach', $question->id) }}"
                                            data-confirm-title="{{ __('lf.LF_assessment_variant_detach') }}"
                                            data-confirm-message="{{ __('lf.LF_assessment_variant_detach_confirm') }}"
                                            data-confirm-label="{{ __('lf.LF_assessment_variant_detach') }}"
                                            aria-label="{{ __('lf.LF_assessment_variant_detach') }}: {{ $label }}" data-tooltip="{{ __('lf.LF_assessment_variant_detach') }}">
                                        <x-backend-icon name="unlink" class="ui-icon" />
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="{{ $columns }}">
                                <div role="status">
                                    <strong>{{ $hasActiveFilters ? __('lf.LF_assessment_question_filter_empty') : __('lf.LF_assessment_question_empty') }}</strong>
                                    <p class="ui-caption">{{ $hasActiveFilters ? __('lf.LF_assessment_category_filter_empty_help') : __('lf.LF_assessment_question_empty_help') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-ui-list-foot :paginator="$questions"
            :label="__('lf.LF_navigation_menu_assessment_questions')"
            :page-size-label="__('lf.LF_assessment_category_page_size')"
            :page-size-option="__('lf.LF_assessment_category_page_size_option', ['count' => $questions->perPage()])" />
    </section>

    <dialog class="ui-modal" data-columns="3" aria-labelledby="assessment-question-dialog-title" data-ui-dialog-form
            data-msg-load-error="{{ __('lf.LF_assessment_category_dialog_load_error') }}"
            data-msg-discard-title="{{ __('lf.LF_assessment_category_dialog_discard_title') }}"
            data-msg-discard-text="{{ __('lf.LF_assessment_category_dialog_discard_text') }}"
            data-msg-discard="{{ __('lf.LF_assessment_category_dialog_discard') }}"
            data-msg-save-error="{{ __('lf.LF_assessment_category_dialog_save_error') }}"
            data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}"
            data-msg-required-input="{{ __('lf.LF_assessment_category_dialog_required_input') }}"
            data-msg-required-select="{{ __('lf.LF_assessment_category_dialog_required_select') }}"></dialog>
</div>
@endsection
