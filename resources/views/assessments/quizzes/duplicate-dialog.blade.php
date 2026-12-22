@php
    // A recipient copies the published version, whose sections carry no quotas (AssessmentQuizService::copySource()).
    $published = auth()->user()->role !== 'customer_admin' && (int) $quiz->created_by !== (int) auth()->id();
@endphp
{{-- Nhân bản đề (ADR-0036 D11.4): a new draft of the current user; nothing of the source's versions, registrations or graders. --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2" action="{{ route($routePrefix.'.duplicate.store', $quiz->id) }}">
    @csrf
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-quiz-duplicate-title">{{ __('lf.LF_assessment_quiz_duplicate') }}</h3>
            <p class="ui-caption">{{ __('lf.LF_assessment_quiz_duplicate_help', ['title' => $quiz->title]) }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <fieldset class="ui-field ui-field--full">
            <legend class="ui-field__label">{{ __('lf.LF_assessment_quiz_duplicate_content') }}</legend>
            <div class="ui-framework-setup__choices">
                <label class="ui-framework-setup__choice cursor-interaction">
                    <input type="radio" name="content" value="with_questions" checked>
                    <span>
                        <span class="ui-framework-setup__name">{{ __('lf.LF_assessment_quiz_duplicate_with_questions') }}</span>
                        <span class="ui-caption">{{ __($published ? 'lf.LF_assessment_quiz_duplicate_with_questions_help_published' : 'lf.LF_assessment_quiz_duplicate_with_questions_help') }}</span>
                        {{-- ADR-0040 D5.2: what the copy leaves out (archived, or not shared with the user), said beforehand. --}}
                        @if ($skipped > 0)
                            <span class="ui-caption ui-caption--warning">{{ trans_choice('lf.LF_assessment_quiz_duplicate_will_skip', $skipped, ['count' => $skipped]) }}</span>
                        @endif
                    </span>
                </label>
                <label class="ui-framework-setup__choice cursor-interaction">
                    <input type="radio" name="content" value="structure">
                    <span>
                        <span class="ui-framework-setup__name">{{ __('lf.LF_assessment_quiz_duplicate_structure') }}</span>
                        <span class="ui-caption">{{ __($published ? 'lf.LF_assessment_quiz_duplicate_structure_help_published' : 'lf.LF_assessment_quiz_duplicate_structure_help') }}</span>
                    </span>
                </label>
            </div>
        </fieldset>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="copy" class="ui-icon" />
            {{ __('lf.LF_assessment_quiz_duplicate_submit') }}
        </button>
    </footer>
</form>
