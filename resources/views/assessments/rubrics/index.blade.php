@extends('layouts.backend')

@section('title', __('lf.LF_navigation_menu_assessment_rubrics'))
@section('page_title', __('lf.LF_navigation_menu_assessment_rubrics'))

@section('page_title_hidden', '1')

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/admin-ui-kit-row-actions.js'])
@endsection

@section('content')
<div id="assessment-rubric-list" class="lf-admin-ui lf-admin-ui--list" data-ui-dialog-form-scope data-ui-row-actions
     data-assessment-section="rubrics"
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_category_delete_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    @php
        $hasActiveFilters = $keyword !== '' || $status || $skill || $categoryId || $source;
        $listFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
    @endphp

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

    <x-ui-list-head :title="__('lf.LF_navigation_menu_assessment_bank')" :text="__('lf.LF_assessment_rubrics_help')" />

    @include('assessments.partials.bank-tabs', ['activeTab' => 'rubrics'])

    <section class="mk-section" aria-labelledby="admin-page-title">
        {{-- Foldable filter bar (Owner 2026-12-21, as the other two bank tabs): one row of filters, the rest behind "Thêm bộ lọc". --}}
        <div class="mk-tablebar mk-tablebar--filters mk-tablebar--fold">
            <form class="mk-filter-form" method="GET" action="{{ route($routePrefix.'.index') }}" role="search" data-ui-live-filter>
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-rubric-keyword">{{ __('lf.LF_common_button_search') }}</label>
                    <div class="ui-search">
                        <input id="assessment-rubric-keyword" type="search" name="keyword" maxlength="255" value="{{ $keyword }}"
                               placeholder="{{ __('lf.LF_assessment_rubric_search_placeholder') }}">
                        <button type="submit" class="ui-button cursor-interaction" aria-label="{{ __('lf.LF_common_button_search') }}">
                            <x-backend-icon name="search" class="ui-icon" />
                        </button>
                    </div>
                </div>

                {{-- Lọc Danh mục (ADR-0026 Amendment 1.1, D8.4): the category chosen only, not its children. --}}
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-rubric-category">{{ __('lf.LF_assessment_question_category') }}</label>
                    <select id="assessment-rubric-category" name="category_id" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_question_all_categories') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($categoryId === (int) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-rubric-skill">{{ __('lf.LF_assessment_question_skill') }}</label>
                    <select id="assessment-rubric-skill" name="skill_type" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_passage_all_skills') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentQuestionService::SKILLS as $skillOption)
                            <option value="{{ $skillOption }}" @selected($skill === $skillOption)>{{ __('lf.LF_assessment_question_skill_'.$skillOption) }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Nguồn (ADR-0041 D6.4). --}}
                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-rubric-source">{{ __('lf.LF_assessment_share_source') }}</label>
                    <select id="assessment-rubric-source" name="source" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_share_source_all') }}</option>
                        <option value="mine" @selected($source === 'mine')>{{ __('lf.LF_assessment_share_source_mine') }}</option>
                        <option value="shared" @selected($source === 'shared')>{{ \App\Services\Assessment\AssessmentSharing::sourceLabel('shared', auth()->user()) }}</option>
                    </select>
                </div>

                <div class="ui-field mk-search">
                    <label class="ui-field__label ui-sr-only" for="assessment-rubric-status">{{ __('lf.LF_assessment_category_status') }}</label>
                    <select id="assessment-rubric-status" name="status" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_filters') }}">
                        <option value="">{{ __('lf.LF_assessment_category_all_statuses') }}</option>
                        @foreach (\App\Services\Assessment\AssessmentRubricService::STATUSES as $statusOption)
                            <option value="{{ $statusOption }}" @selected($status === $statusOption)>{{ __('lf.LF_assessment_rubric_status_label_'.$statusOption) }}</option>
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
                :confirm-title="__('lf.LF_assessment_rubric_bulk_delete_title')"
                :confirm-message="__('lf.LF_assessment_rubric_bulk_delete_confirm', ['count' => ':count'])"
                :confirm-label="__('lf.LF_assessment_category_bulk_delete')"
                :blocked-hint="__('lf.LF_assessment_rubric_bulk_delete_blocked')">
                <x-slot:create>
                    <button type="button" class="ui-button ui-button--outline cursor-interaction"
                            data-ui-dialog-form-open data-ui-dialog-form-for="assessment-rubric-list"
                            data-url="{{ route($routePrefix.'.create') }}" aria-haspopup="dialog">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_rubric_create') }}
                    </button>
                </x-slot:create>
                {{-- Chia sẻ (ADR-0041 D9): the rubrics checked, or every one of the filters that the user may change. --}}
                <button type="button" class="ui-button ui-button--outline cursor-interaction"
                        data-ui-bulk-open data-ui-bulk-open-any data-ui-bulk-open-all
                        data-url-base="{{ route($routePrefix.'.share.create', $listFilters) }}" data-url="{{ route($routePrefix.'.share.create', $listFilters) }}"
                        data-ui-dialog-form-open data-ui-dialog-form-for="assessment-rubric-list" aria-haspopup="dialog">
                    <x-backend-icon name="share-2" class="ui-icon" />
                    {{ __('lf.LF_assessment_share_button') }}<span data-ui-bulk-open-count data-text-selected=" (:count)" aria-live="polite"></span>
                </button>
                {{-- Excel (Owner 2026-12-12): one row per criterion; Xuất gives the rubrics of the filters the user may change. --}}
                <x-ui-menu-button :label="__('lf.LF_assessment_question_excel')" icon="file-spreadsheet">
                    <button type="button" class="ui-menu-button__item cursor-interaction"
                            data-ui-dialog-form-open data-ui-dialog-form-for="assessment-rubric-list"
                            data-url="{{ route($routePrefix.'.import.create') }}" aria-haspopup="dialog">
                        <x-backend-icon name="file-input" class="ui-icon" />
                        {{ __('lf.LF_assessment_question_import') }}
                    </button>
                    <span class="ui-live-slot" data-ui-live-region="export">
                        <a class="ui-menu-button__item cursor-interaction" download href="{{ route($routePrefix.'.export', $listFilters) }}">
                            <x-backend-icon name="file-output" class="ui-icon" />
                            {{ __('lf.LF_assessment_question_export') }}
                        </a>
                    </span>
                </x-ui-menu-button>
            </x-ui-list-toolbar>
        </div>

        <div class="mk-table-scroll" data-ui-live-region="table" role="region" aria-label="{{ __('lf.LF_navigation_menu_assessment_rubrics') }}" tabindex="0">
            <table class="ui-asm-table ui-asm-table--wide ui-asm-table--bank" aria-labelledby="admin-page-title">
                <colgroup>
                    <col class="ui-col-check">
                    <col class="mk-col-sequence">
                    <col>
                    <col class="ui-asm-col-author">
                    <col class="ui-asm-col-points">
                    <col class="ui-asm-col-count">
                    <col class="ui-asm-col-status">
                    <col class="mk-col-action">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="ui-check-cell">
                            <input type="checkbox" class="ui-bulk-box" data-ui-bulk-select-all aria-label="{{ __('lf.LF_assessment_rubric_select_all') }}">
                        </th>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_rubric_title') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_author') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_rubric_total_short') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_category_question_count') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rubrics as $rubric)
                        @php
                            $editable = $canEdit($rubric);
                            $isActive = $rubric->status === 'active';
                            $lockReason = ! $editable ? __('lf.LF_assessment_rubric_admin_owned') : null;
                            $deleteBlocker = (int) $rubric->question_count > 0
                                ? trans_choice('lf.LF_assessment_rubric_delete_blocked', (int) $rubric->question_count, ['count' => (int) $rubric->question_count])
                                : null;
                        @endphp
                        <tr>
                            <td class="ui-check-cell" data-label="{{ __('lf.LF_assessment_rubric_select') }}">
                                {{-- One in use is still chosen for Chia sẻ (the one place a level is set, ADR-0041 Amendment 1.3),
                                     never for Xóa. --}}
                                @if ($lockReason)
                                    <span class="ui-bulk-lock" tabindex="0" data-tooltip="{{ $lockReason }}" data-tooltip-align="start">
                                        <input type="checkbox" class="ui-bulk-box" disabled aria-label="{{ $lockReason }}">
                                    </span>
                                @elseif ($deleteBlocker)
                                    <span class="ui-bulk-lock ui-bulk-hint" data-tooltip="{{ $deleteBlocker }}" data-tooltip-align="start">
                                        <input type="checkbox" class="ui-bulk-box" data-ui-bulk-item data-ui-bulk-no-delete value="{{ $rubric->id }}"
                                               aria-label="{{ __('lf.LF_assessment_rubric_select') }}: {{ $rubric->title }}" aria-description="{{ $deleteBlocker }}">
                                    </span>
                                @else
                                    <input type="checkbox" class="ui-bulk-box" data-ui-bulk-item value="{{ $rubric->id }}"
                                           aria-label="{{ __('lf.LF_assessment_rubric_select') }}: {{ $rubric->title }}">
                                @endif
                            </td>
                            <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $rubrics->firstItem() + $loop->index }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_rubric_title') }}">
                                <span class="mk-name-line"><span class="mk-name-text" title="{{ $rubric->title }}">{{ $rubric->title }}</span>@if ($rubric->share_badge)<span class="ui-shared-badge">{{ $rubric->share_badge }}</span>@endif</span>
                                <p class="ui-caption">
                                    {{ trans_choice('lf.LF_assessment_rubric_item_count', (int) $rubric->item_count, ['count' => (int) $rubric->item_count]) }}@if ($rubric->skill_type) · {{ __('lf.LF_assessment_question_skill_'.$rubric->skill_type) }}@endif
                                </p>
                                {{-- Danh mục under the title, not a column (ADR-0026 Amendment 1.1, D8.4). --}}
                                @if ($rubric->category_id && isset($paths[(int) $rubric->category_id]))
                                    <p class="ui-caption" data-rubric-category>{{ implode(\App\Services\Assessment\AssessmentCategoryService::PATH_SEPARATOR, $paths[(int) $rubric->category_id]) }}</p>
                                @endif
                            </td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_author') }}">{{ $rubric->author_name }}</td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_rubric_total_short') }}">{{ \App\Support\ScoreNumber::format($rubric->total_points) }}</td>
                            <td @class(['mk-count-cell', 'mk-na' => (int) $rubric->question_count === 0]) data-label="{{ __('lf.LF_assessment_category_question_count') }}">
                                {{ number_format((int) $rubric->question_count) }}
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                @if ($editable)
                                    <form method="POST" action="{{ route($routePrefix.'.toggle-status', $rubric->id) }}">
                                        @csrf
                                        <button type="submit" class="ux-row-switch cursor-interaction" role="switch"
                                                aria-checked="{{ $isActive ? 'true' : 'false' }}"
                                                aria-label="{{ __('lf.LF_assessment_rubric_toggle_status') }}: {{ $rubric->title }}"
                                                title="{{ __('lf.LF_assessment_rubric_status_label_'.$rubric->status) }}"></button>
                                    </form>
                                @else
                                    <button type="button" class="ux-row-switch" role="switch" disabled
                                            aria-checked="{{ $isActive ? 'true' : 'false' }}"
                                            aria-label="{{ __('lf.LF_assessment_rubric_status_label_'.$rubric->status) }}: {{ $rubric->title }}"
                                            title="{{ __('lf.LF_assessment_rubric_admin_owned') }}"></button>
                                @endif
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                @if ($editable)
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                            data-url="{{ route($routePrefix.'.edit', $rubric->id) }}" aria-haspopup="dialog"
                                            aria-label="{{ __('lf.LF_assessment_rubric_edit') }}: {{ $rubric->title }}"
                                            data-tooltip="{{ __('lf.LF_assessment_rubric_edit') }}">
                                        <x-backend-icon name="square-pen" class="ui-icon" />
                                    </button>
                                @else
                                    {{-- Xem (rà Kiểm tra 2026-12-05): an admin's rubric a teacher may use, read only. --}}
                                    <button type="button" class="ux-row-edit cursor-interaction" data-ui-dialog-form-open
                                            data-url="{{ route($routePrefix.'.show', $rubric->id) }}" aria-haspopup="dialog"
                                            aria-label="{{ __('lf.LF_assessment_rubric_view') }}: {{ $rubric->title }}"
                                            data-tooltip="{{ __('lf.LF_assessment_rubric_view') }}">
                                        <x-backend-icon name="eye" class="ui-icon" />
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row">
                            <td class="mk-empty" colspan="8">
                                <div role="status">
                                    <strong>{{ $hasActiveFilters ? __('lf.LF_assessment_category_filter_empty') : __('lf.LF_assessment_rubric_empty') }}</strong>
                                    <p class="ui-caption">{{ $hasActiveFilters ? __('lf.LF_assessment_category_filter_empty_help') : __('lf.LF_assessment_rubric_empty_help') }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-ui-list-foot :paginator="$rubrics"
            :label="__('lf.LF_navigation_menu_assessment_rubrics')"
            :page-size-label="__('lf.LF_assessment_category_page_size')"
            :page-size-option="__('lf.LF_assessment_category_page_size_option', ['count' => $rubrics->perPage()])" />
    </section>

    <dialog class="ui-modal" data-columns="2" aria-labelledby="assessment-rubric-dialog-title assessment-share-dialog-title" data-ui-dialog-form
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
