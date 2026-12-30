@extends('layouts.backend')

@section('title', $capture->title)
@section('page_title', $capture->title)

@section('page_title_hidden', '1')

@section('page_back')
    <x-page-back-link :href="route($enabled ? $routePrefix.'.index' : \Illuminate\Support\Str::beforeLast($routePrefix, '.').'.index')" :label="__('lf.LF_assessment_capture_back_list')" />
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/assessment-markup.js', 'resources/js/admin-ui-kit-row-actions.js', 'resources/js/assessment-capture.js'])
@endsection

@section('content')
@php
    use App\Services\Assessment\Capture\AssessmentCaptureService as Captures;
    $made = $capture->task !== 'transcribe';
    $similar = $capture->task === Captures::VARIANT;
    $steps = $similar ? ['queued', 'reading', 'checking'] : ['queued', 'preparing', 'reading', 'checking'];
    $hasDocument = collect($capture->sources)->contains(fn (array $source) => $source['kind'] !== 'image');
    $ranged = collect($capture->sources)->first(fn (array $source) => $source['kind'] !== 'image');
@endphp
<div id="assessment-capture-page" class="lf-admin-ui lf-admin-ui--list" data-ui-dialog-form-scope data-ui-row-actions
     data-capture-show data-status="{{ $capture->status }}" data-status-url="{{ route($routePrefix.'.status', $capture->id) }}"
     data-review-url="{{ route($routePrefix.'.review', $capture->id) }}"
     data-csrf="{{ csrf_token() }}"
     data-msg-error="{{ __('lf.LF_assessment_capture_error_action') }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_question_delete_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
    <x-ui-list-toasts />
    <x-ui-list-head :title="$capture->title" :text="$running ? __('lf.LF_assessment_capture_running_help'.($made ? '_make' : ''))
        : ($capture->status === 'failed' ? '' : __($similar ? 'lf.LF_assessment_similar_review_help' : 'lf.LF_assessment_capture_review_help'.($made ? '_make' : '')))" />

    @if ($running)
        <section class="mk-section ui-capture-steps" aria-live="polite">
            <ol>
                @foreach ($steps as $step)
                    <li data-capture-step="{{ $step }}" @class(['is-done' => array_search($step, $steps, true) < array_search($capture->status, $steps, true), 'is-now' => $step === $capture->status])>
                        {{ __(Captures::statusKey($capture->task, $step)) }}
                    </li>
                @endforeach
            </ol>
            <p class="ui-caption">{{ __('lf.LF_assessment_capture_leave') }}</p>
        </section>
    @elseif ($capture->status === 'failed')
        <section class="mk-section ui-capture-failed">
            <div class="ui-banner" role="alert">
                <x-backend-icon name="circle-alert" class="ui-banner__icon" />
                <span class="ui-banner__text">{{ __('lf.LF_assessment_capture_error_'.$capture->error_code, ['max' => $maxPages, 'count' => $maxRunning]) }}</span>
            </div>
            <form method="POST" action="{{ route($routePrefix.'.retry', $capture->id) }}" novalidate data-capture-post>
                @csrf
                @if ($hasDocument)
                    @include('assessments.captures.partials.range', ['values' => $ranged])
                @endif
                <div class="ui-capture-send">
                    <span class="ui-field__error" role="alert" data-capture-error></span>
                    @include('assessments.captures.partials.delete', ['rowIcon' => false])
                    @if ($enabled)
                        <button type="submit" class="ui-button ui-button--primary cursor-interaction"><x-backend-icon name="refresh-cw" class="ui-icon" />{{ __('lf.LF_assessment_capture_retry') }}</button>
                    @endif
                </div>
            </form>
        </section>
    @else
        <div data-capture-bar>@include('assessments.captures.partials.bar')</div>
        @if (($capture->options['dropped'] ?? 0) > 0)
            <p class="ui-caption ui-caption--warning ui-capture-dropped">{{ trans_choice('lf.LF_assessment_similar_dropped', $capture->options['dropped'], ['count' => $capture->options['dropped']]) }}</p>
        @endif
        @if ($similar)
            <div class="ui-capture-items ui-capture-items--similar" data-capture-items>@include('assessments.captures.partials.similar')</div>
        @else
        {{-- Phones: one of the two at a time. --}}
        <div class="ui-capture-tabs" role="group" aria-label="{{ __('lf.LF_assessment_capture_view') }}">
            <button type="button" class="ui-button cursor-interaction" data-capture-tab="items" aria-pressed="true">{{ __('lf.LF_assessment_capture_tab_items') }}</button>
            <button type="button" class="ui-button cursor-interaction" data-capture-tab="pages" aria-pressed="false">{{ __('lf.LF_assessment_capture_tab_pages') }}</button>
        </div>
        <div class="ui-capture-review" data-capture-review data-tab="items">
            <section class="mk-section ui-capture-pages" aria-label="{{ __('lf.LF_assessment_capture_tab_pages') }}" data-capture-pages>
                <div class="ui-capture-pages__bar">
                    <button type="button" class="ui-button cursor-interaction" data-capture-page-step="-1" aria-label="{{ __('lf.LF_assessment_capture_page_previous') }}"><x-backend-icon name="chevron-left" class="ui-icon" /></button>
                    <span data-capture-page-label data-text="{{ __('lf.LF_assessment_capture_page_of', ['number' => ':number', 'total' => count($pages)]) }}"></span>
                    <button type="button" class="ui-button cursor-interaction" data-capture-page-step="1" aria-label="{{ __('lf.LF_assessment_capture_page_next') }}"><x-backend-icon name="chevron-right" class="ui-icon" /></button>
                    <button type="button" class="ui-button cursor-interaction" data-capture-zoom aria-pressed="false"><x-backend-icon name="zoom-in" class="ui-icon" />{{ __('lf.LF_assessment_capture_zoom') }}</button>
                </div>
                <div class="ui-capture-crop" data-capture-crop hidden>
                    <span>{{ __('lf.LF_assessment_capture_crop_help') }}</span>
                    <button type="button" class="ui-button cursor-interaction" data-capture-crop-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
                    <button type="button" class="ui-button ui-button--primary cursor-interaction" data-capture-crop-save>{{ __('lf.LF_assessment_capture_crop_save') }}</button>
                </div>
                <div class="ui-capture-pages__view" data-capture-view>
                    @foreach ($pages as $i => $url)
                        <div class="ui-capture-sheet" data-capture-page="{{ $i + 1 }}" @unless ($i === 0) hidden @endunless>
                            <img @if ($url) src="{{ $url }}" @endif alt="{{ __('lf.LF_assessment_capture_page', ['number' => $i + 1]) }}" @if ($i > 0) loading="lazy" @endif draggable="false" @unless ($url) hidden @endunless>
                            <p class="ui-caption" data-capture-page-wait @if ($url) hidden @endif>{{ __('lf.LF_assessment_capture_page_wait') }}</p>
                        </div>
                    @endforeach
                </div>
            </section>
            <div class="ui-capture-items" data-capture-items>@include('assessments.captures.partials.items')</div>
        </div>

        <dialog class="ui-modal" data-columns="2" aria-labelledby="capture-quiz-title-label" data-capture-quiz-dialog>
            <form class="ui-modal__form" method="POST" action="{{ route($routePrefix.'.quiz', $capture->id) }}" novalidate data-capture-post>
                @csrf
                <header class="ui-modal__header">
                    <div><h3 id="capture-quiz-title-label">{{ __('lf.LF_assessment_capture_quiz') }}</h3><span class="ui-caption">{{ __('lf.LF_assessment_capture_quiz_help') }}</span></div>
                    <button class="ui-modal__close cursor-interaction" type="button" data-capture-quiz-close aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
                </header>
                <div class="ui-modal__body"><div class="ui-modal__grid">
                    <div class="ui-field ui-field--full">
                        <label class="ui-field__label" for="capture-quiz-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_title') }}</label>
                        <input id="capture-quiz-title" type="text" name="title" maxlength="255" required value="{{ $capture->title }}">
                    </div>
                    <div class="ui-field ui-field--full">
                        <label class="ui-field__label" for="capture-quiz-type">{{ __('lf.LF_assessment_quiz_type') }}</label>
                        <select id="capture-quiz-type" name="assessment_type" data-ui-kit-select>
                            @foreach (['exercise', 'exam', 'practice'] as $type)
                                <option value="{{ $type }}">{{ __('lf.LF_assessment_quiz_type_'.$type) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div></div>
                <footer class="ui-modal__footer">
                    <span class="ui-caption ui-field__error" role="alert" data-capture-error></span>
                    <button type="button" class="ui-button cursor-interaction" data-capture-quiz-close>{{ __('lf.LF_common_button_cancel') }}</button>
                    <button type="submit" class="ui-button ui-button--primary cursor-interaction"><x-backend-icon name="check" class="ui-icon" />{{ __('lf.LF_assessment_capture_quiz') }}</button>
                </footer>
            </form>
        </dialog>
        @endif
        @include('assessments.passages.partials.dialog-host', ['dialogTitleId' => 'assessment-question-dialog-title'])
    @endif
</div>
@endsection
