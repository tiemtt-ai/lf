@extends('layouts.backend')

@section('title', __('lf.LF_assessment_capture_entry'))
@section('page_title', __('lf.LF_assessment_capture_entry'))

@section('page_title_hidden', '1')

@section('page_back')
    <x-page-back-link :href="route(\Illuminate\Support\Str::beforeLast($routePrefix, '.').'.index')" :label="__('lf.LF_assessment_capture_back')" />
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-row-actions.js', 'resources/js/assessment-capture.js'])
@endsection

@section('content')
@php
    $statusClass = ['failed' => 'ui-status--danger', 'review' => 'ui-status--inactive', 'completed' => 'ui-status--active'];
@endphp
<div id="assessment-capture-page" class="lf-admin-ui lf-admin-ui--list" data-ui-row-actions
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_question_delete_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />
    <x-ui-list-head :title="__('lf.LF_assessment_capture_entry')" :text="__('lf.LF_assessment_capture_help')" :tip="__('lf.LF_assessment_capture_tip', ['days' => $keepDays])" />

    <section class="mk-section" aria-labelledby="capture-form-title">
        <form class="ui-capture-form" method="POST" action="{{ route($routePrefix.'.store') }}" enctype="multipart/form-data" novalidate data-capture-form
              data-max-pages="{{ $maxPages }}" data-max-mb="{{ $maxFileMb }}"
              data-msg-too-many="{{ __('lf.LF_assessment_capture_error_too_many_pages', ['max' => $maxPages]) }}"
              data-msg-too-large="{{ __('lf.LF_assessment_capture_error_too_large', ['max' => $maxFileMb]) }}"
              data-msg-unreadable="{{ __('lf.LF_assessment_capture_error_photo', ['number' => ':number']) }}"
              data-msg-no-files="{{ __('lf.LF_assessment_capture_error_no_files') }}"
              data-msg-no-title="{{ __('lf.LF_assessment_capture_error_no_title') }}"
              data-msg-error="{{ __('lf.LF_assessment_capture_error_send') }}"
              data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}"
              data-msg-uploading="{{ __('lf.LF_ui_upload_uploading') }}"
              data-msg-processing="{{ __('lf.LF_ui_upload_processing') }}"
              data-label-page="{{ __('lf.LF_assessment_capture_page', ['number' => ':number']) }}"
              data-default-title="{{ __('lf.LF_assessment_capture_default_title', ['date' => now()->format('d/m/Y')]) }}">
            @csrf
            <input type="hidden" name="capture_uuid" value="{{ $captureUuid }}">
            <h2 id="capture-form-title" class="ui-sr-only">{{ __('lf.LF_assessment_capture_entry') }}</h2>

            <fieldset class="ui-capture-task">
                <legend class="ui-sr-only">{{ __('lf.LF_assessment_capture_task') }}</legend>
                <div class="ui-framework-setup__choices">
                    @foreach (\App\Services\Assessment\Capture\AssessmentCaptureService::PAGE_TASKS as $task)
                        <label class="ui-framework-setup__choice cursor-interaction">
                            <input type="radio" name="task" value="{{ $task }}" data-capture-task data-submit="{{ __('lf.LF_assessment_capture_send_'.$task) }}" @checked($loop->first)>
                            <span>
                                <span class="ui-framework-setup__name">{{ __('lf.LF_assessment_capture_task_'.$task) }}</span>
                                <span class="ui-caption">{{ __('lf.LF_assessment_capture_task_'.$task.'_help') }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="ui-capture-pick" data-capture-pick>
                <button type="button" class="ui-capture-pick__button cursor-interaction" data-capture-camera>
                    <x-backend-icon name="camera" class="ui-icon" />
                    <strong>{{ __('lf.LF_assessment_capture_pick_camera') }}</strong>
                    <span class="ui-caption">{{ __('lf.LF_assessment_capture_pick_camera_help') }}</span>
                </button>
                <label class="ui-capture-pick__button cursor-interaction">
                    <x-backend-icon name="image" class="ui-icon" />
                    <strong>{{ __('lf.LF_assessment_capture_pick_photos') }}</strong>
                    <span class="ui-caption">{{ __('lf.LF_assessment_capture_pick_photos_help', ['max' => $maxPages]) }}</span>
                    <input class="ui-sr-only" type="file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.heic,.heif" multiple data-capture-photos>
                </label>
                <label class="ui-capture-pick__button cursor-interaction">
                    <x-backend-icon name="file-text" class="ui-icon" />
                    <strong>{{ __('lf.LF_assessment_capture_pick_document') }}</strong>
                    <span class="ui-caption">{{ __('lf.LF_assessment_capture_pick_document_help', ['max' => $maxPages]) }}</span>
                    <input class="ui-sr-only" type="file" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" data-capture-document>
                </label>
                {{-- A phone's own camera app: sharper than the page's, and it needs no permission. --}}
                <input class="ui-sr-only" type="file" accept="image/*" capture="environment" tabindex="-1" aria-hidden="true" data-capture-native>
            </div>
            <p class="ui-caption ui-caption--warning">{{ __('lf.LF_assessment_capture_blank_only') }}</p>

            <ol class="ui-capture-strip" data-capture-strip aria-label="{{ __('lf.LF_assessment_capture_photos') }}" hidden></ol>
            <template data-capture-thumb>
                <li>
                    <div class="ui-capture-thumb"><img alt=""></div>
                    <div class="ui-capture-thumb__text"><b data-thumb-label></b><span class="ui-caption ui-caption--warning" data-thumb-small hidden>{{ __('lf.LF_assessment_capture_small') }}</span></div>
                    <div class="ui-capture-thumb__actions">
                        @foreach (['left' => 'chevron-left', 'right' => 'chevron-right', 'rotate' => 'rotate-cw', 'remove' => 'trash-2'] as $action => $icon)
                            <button type="button" @class(['cursor-interaction', $action === 'remove' ? 'ux-row-delete' : 'ux-row-edit']) data-thumb-action="{{ $action }}" data-tooltip="{{ __('lf.LF_assessment_capture_thumb_'.$action) }}"><x-backend-icon :name="$icon" class="ui-icon" /></button>
                        @endforeach
                    </div>
                </li>
            </template>
            <div class="ui-capture-file" data-capture-file hidden>
                <div class="ui-capture-file__name">
                    <x-backend-icon name="file-text" class="ui-icon" />
                    <b data-capture-file-name></b>
                    <button type="button" class="ui-button cursor-interaction" data-capture-file-remove>{{ __('lf.LF_assessment_capture_thumb_remove') }}</button>
                </div>
                @include('assessments.captures.partials.range', ['values' => []])
                <p class="ui-caption">{{ __('lf.LF_assessment_capture_range_help', ['max' => $maxPages]) }}</p>
            </div>

            {{-- Soạn câu mới (D8): what to make. Disabled, so not sent, while Chép đề is chosen. --}}
            <fieldset class="ui-capture-make" data-capture-make hidden disabled>
                <legend class="ui-sr-only">{{ __('lf.LF_assessment_capture_task_compose') }}</legend>
                <div class="ui-field">
                    <span class="ui-field__label" id="capture-levels-label"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_capture_levels') }}</span>
                    <div class="ui-capture-levels" role="group" aria-labelledby="capture-levels-label">
                        @foreach (\App\Services\Assessment\AssessmentQuestionService::COGNITIVE_LEVELS as $i => $level)
                            <label>
                                <span>{{ __('lf.LF_assessment_question_cognitive_'.$level) }}</span>
                                <input type="number" name="levels[{{ $level }}]" min="0" max="{{ $composeMax }}" step="1" inputmode="numeric" value="{{ [4, 4, 2, 0][$i] }}">
                            </label>
                        @endforeach
                    </div>
                    <span class="ui-caption">{{ __('lf.LF_assessment_capture_levels_help', ['max' => $composeMax]) }}</span>
                </div>
                <div class="ui-field">
                    <span class="ui-field__label" id="capture-types-label"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_capture_types') }}</span>
                    <div class="ui-check-list ui-check-list--inline" role="group" aria-labelledby="capture-types-label">
                        @foreach (\App\Support\Ai\QuestionCaptureContract::MADE_TYPES as $type)
                            <label class="ui-check"><input type="checkbox" name="types[]" value="{{ $type }}" @checked($loop->first)><span>{{ __('lf.LF_assessment_question_type_'.$type) }}</span></label>
                        @endforeach
                    </div>
                </div>
                <div class="ui-field">
                    <label class="ui-field__label" for="capture-note">{{ __('lf.LF_assessment_capture_note') }}</label>
                    <textarea id="capture-note" name="note" rows="2" maxlength="500" placeholder="{{ __('lf.LF_assessment_capture_note_placeholder') }}"></textarea>
                </div>
            </fieldset>

            <div class="ui-capture-fields">
                <div class="ui-field">
                    <label class="ui-field__label" for="capture-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_capture_title_label') }}</label>
                    <input id="capture-title" type="text" name="title" maxlength="200" required>
                </div>
                <div class="ui-field">
                    <label class="ui-field__label" for="capture-category">{{ __('lf.LF_assessment_question_category') }}</label>
                    <select id="capture-category" name="category_id" data-ui-kit-select
                            data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}"
                            data-ui-clear-label="{{ __('lf.LF_assessment_category_clear_selection') }}">
                        <option value="">{{ __('lf.LF_assessment_question_no_category') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="ui-capture-send">
                <span class="ui-field__error" role="alert" data-capture-error></span>
                <span class="ui-caption" role="status" data-capture-progress></span>
                <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-capture-submit>
                    <x-backend-icon name="sparkles" class="ui-icon" />
                    <span data-capture-submit-text>{{ __('lf.LF_assessment_capture_send_transcribe') }}</span>
                </button>
            </div>
        </form>
    </section>

    <section class="mk-section" aria-labelledby="capture-recent-title">
        <div class="ui-summary-head"><h2 id="capture-recent-title">{{ __('lf.LF_assessment_capture_recent') }}</h2></div>
        <div class="mk-table-scroll" role="region" aria-labelledby="capture-recent-title" tabindex="0">
            <table class="ui-asm-table ui-capture-recent" aria-labelledby="capture-recent-title">
                <thead>
                    <tr>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_capture_title_label') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_capture_pages') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_capture_sent_at') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($captures as $capture)
                        <tr data-capture="{{ $capture->id }}">
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_capture_title_label') }}">
                                <span class="mk-name-line"><a class="mk-name-text" href="{{ route($routePrefix.'.show', $capture->id) }}">{{ $capture->title }}</a></span>
                                @if ($capture->task === 'compose')<p class="ui-caption">{{ __('lf.LF_assessment_capture_task_compose') }}</p>@endif
                                @if ($capture->status === 'review')
                                    <p class="ui-caption">{{ trans_choice('lf.LF_assessment_capture_waiting', (int) $capture->pending_count, ['count' => $capture->pending_count]) }}</p>
                                @elseif ($capture->status === 'failed')
                                    <p class="ui-caption">{{ __('lf.LF_assessment_capture_error_'.$capture->error_code, ['max' => $maxPages]) }}</p>
                                @endif
                            </td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_capture_pages') }}">{{ $capture->page_count ?: '—' }}</td>
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_capture_sent_at') }}">{{ \Illuminate\Support\Carbon::parse($capture->created_at)->format('H:i d/m/Y') }}</td>
                            <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_category_status') }}">
                                <span class="ui-status {{ $statusClass[$capture->status] ?? 'ui-status--draft' }}">{{ __(\App\Services\Assessment\Capture\AssessmentCaptureService::statusKey($capture->task, $capture->status)) }}</span>
                            </td>
                            <td class="ux-action-cell" data-label="{{ __('lf.table_actions') }}">
                                @unless (in_array($capture->status, \App\Services\Assessment\Capture\AssessmentCaptureService::RUNNING, true))
                                    @include('assessments.captures.partials.delete', ['rowIcon' => true])
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr class="mk-empty-row"><td class="mk-empty" colspan="5"><div role="status"><strong>{{ __('lf.LF_assessment_capture_empty') }}</strong></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- The page's own camera, for a computer or tablet with a webcam. --}}
    <dialog class="ui-modal ui-capture-camera" aria-labelledby="capture-camera-title" data-capture-camera-dialog
            data-msg-denied="{{ __('lf.LF_assessment_capture_camera_denied') }}">
        <div class="ui-modal__form">
            <header class="ui-modal__header">
                <div><h3 id="capture-camera-title">{{ __('lf.LF_assessment_capture_pick_camera') }}</h3><span class="ui-caption">{{ __('lf.LF_assessment_capture_camera_help') }}</span></div>
                <button class="ui-modal__close cursor-interaction" type="button" data-capture-camera-close aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
            </header>
            <div class="ui-modal__body"><video playsinline muted autoplay data-capture-video></video></div>
            <footer class="ui-modal__footer">
                <span class="ui-caption" role="status" data-capture-camera-count data-text="{{ __('lf.LF_assessment_capture_camera_count', ['count' => ':count']) }}"></span>
                <button type="button" class="ui-button cursor-interaction" data-capture-camera-close>{{ __('lf.LF_assessment_capture_camera_done') }}</button>
                <button type="button" class="ui-button ui-button--primary cursor-interaction" data-capture-shoot>
                    <x-backend-icon name="camera" class="ui-icon" />{{ __('lf.LF_assessment_capture_shoot') }}
                </button>
            </footer>
        </div>
    </dialog>
</div>
@endsection
