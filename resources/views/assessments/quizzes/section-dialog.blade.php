@php
    $isEdit = $section !== null;
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
@endphp
{{-- Dạng câu, Điểm mỗi câu and Cách tính điểm need Số câu (the server says so too): they wait for it (rà UI 2026-12-03).
     Left off, they are not sent, so clearing Số câu clears the quota. --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2"
      x-data="{ counted: @js(filled($section?->quota_question_count)) }"
      action="{{ $isEdit ? route($routePrefix.'.sections.update', [$quizId, $section->id]) : route($routePrefix.'.sections.store', $quizId) }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-quiz-section-dialog-title">{{ $isEdit ? __('lf.LF_assessment_quiz_section_edit') : __('lf.LF_assessment_quiz_section_create') }}</h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-section-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_section_title') }}</label>
                <input id="assessment-quiz-section-title" type="text" name="title" value="{{ $section?->title }}" required maxlength="255"
                       placeholder="{{ __('lf.LF_assessment_quiz_section_title_placeholder') }}">
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-section-skill">{{ __('lf.LF_assessment_question_skill') }}</label>
                <select id="assessment-quiz-section-skill" name="skill_type" data-ui-kit-select {!! $selectLabels !!}>
                    <option value="">{{ __('lf.LF_assessment_question_not_set') }}</option>
                    @foreach (\App\Services\Assessment\AssessmentQuestionService::SKILLS as $skill)
                        <option value="{{ $skill }}" @selected($section?->skill_type === $skill)>{{ __('lf.LF_assessment_question_skill_'.$skill) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field ui-field--full">
                <label class="ui-field__label" for="assessment-quiz-section-description">{{ __('lf.LF_assessment_quiz_section_description') }}</label>
                <textarea id="assessment-quiz-section-description" name="description" rows="3" maxlength="5000"
                          placeholder="{{ __('lf.LF_assessment_quiz_section_description_placeholder') }}">{{ $section?->description }}</textarea>
            </div>
            {{-- Chỉ tiêu (ADR-0036 D11): what a template planned for the section; a guide, never a block. --}}
            <div class="ui-field ui-field--full">
                <p class="ui-field__label ui-field__label--tip"><span>{{ __('lf.LF_assessment_quiz_quota') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_quiz_quota_help')" /></p>
                <p class="ui-caption" x-show="! counted" @if (filled($section?->quota_question_count)) x-cloak @endif>{{ __('lf.LF_assessment_quiz_quota_needs_count_hint') }}</p>
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-section-quota-count">{{ __('lf.LF_assessment_quiz_quota_count') }}</label>
                <input id="assessment-quiz-section-quota-count" type="number" name="quota_question_count" min="1" max="500" step="1" inputmode="numeric"
                       value="{{ $section?->quota_question_count }}" placeholder="{{ __('lf.LF_assessment_question_not_set') }}"
                       x-on:input="counted = $event.target.value.trim() !== ''">
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-section-quota-type">{{ __('lf.LF_assessment_quiz_quota_type') }}</label>
                <select id="assessment-quiz-section-quota-type" name="quota_question_type" data-ui-kit-select {!! $selectLabels !!} :disabled="! counted" @disabled(blank($section?->quota_question_count)) x-effect="const box = document.getElementById($el.id + '-ui-kit'); if (box) box.disabled = ! counted">
                    <option value="">{{ __('lf.LF_assessment_quiz_quota_any_type') }}</option>
                    @foreach (\App\Services\Assessment\QuestionTypes\QuestionTypes::keys() as $type)
                        <option value="{{ $type }}" @selected($section?->quota_question_type === $type)>{{ __('lf.LF_assessment_question_type_'.$type) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-section-quota-points">{{ __('lf.LF_assessment_quiz_quota_points_label') }}</label>
                <input id="assessment-quiz-section-quota-points" type="number" name="quota_points" min="0" max="999999" step="0.01" inputmode="decimal" :disabled="! counted" @disabled(blank($section?->quota_question_count))
                       value="{{ $section?->quota_points !== null && $section ? rtrim(rtrim((string) $section->quota_points, '0'), '.') : '' }}" placeholder="{{ __('lf.LF_assessment_question_not_set') }}">
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-section-quota-scoring">{{ __('lf.LF_assessment_quiz_quota_scoring') }}</label>
                <select id="assessment-quiz-section-quota-scoring" name="quota_scoring_method" data-ui-kit-select {!! $selectLabels !!} :disabled="! counted" @disabled(blank($section?->quota_question_count)) x-effect="const box = document.getElementById($el.id + '-ui-kit'); if (box) box.disabled = ! counted">
                    <option value="">{{ __('lf.LF_assessment_quiz_quota_any_scoring') }}</option>
                    @foreach (\App\Services\Assessment\QuestionTypes\Scoring::METHODS as $method)
                        <option value="{{ $method }}" @selected($section?->quota_scoring_method === $method)>{{ __('lf.LF_assessment_question_scoring_'.$method) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_common_button_confirm') }}
        </button>
    </footer>
</form>
