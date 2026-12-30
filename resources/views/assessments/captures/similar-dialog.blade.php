{{-- AI tạo câu tương tự (ADR-0046 D9), for one question of the bank or for the positions of a quiz. --}}
@php
    $missing = $positions?->where('has_variant', false)->count();
@endphp
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2" action="{{ $action }}" data-similar-form>
    @csrf
    <input type="hidden" name="capture_uuid" value="{{ $captureUuid }}">
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-question-dialog-title">{{ __('lf.LF_assessment_similar_entry') }}</h3>
            <p class="ui-caption">{{ $positions === null
                ? __('lf.LF_assessment_similar_lead_question', ['id' => $source->id, 'type' => __('lf.LF_assessment_question_type_'.$source->question_type)])
                : __('lf.LF_assessment_similar_lead_quiz', ['count' => $positions->count(), 'missing' => $missing]) }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        @if (! $usable)
            <p role="status">{{ __($positions === null ? 'lf.LF_assessment_similar_unusable_question' : 'lf.LF_assessment_similar_unusable_quiz') }}</p>
        @else
            <div class="ui-modal__grid">
                <div class="ui-field">
                    <label class="ui-field__label" for="similar-per">{{ __($positions === null ? 'lf.LF_assessment_similar_per' : 'lf.LF_assessment_similar_per_position') }}</label>
                    <select id="similar-per" name="per" data-ui-kit-select>
                        @foreach (range(1, 5) as $per)<option value="{{ $per }}" @selected($per === ($positions === null ? 3 : 1))>{{ $per }}</option>@endforeach
                    </select>
                </div>
                @if ($positions !== null)
                    <div class="ui-field">
                        <span class="ui-field__label">{{ __('lf.LF_assessment_similar_positions') }}</span>
                        <label class="ui-check"><input type="checkbox" name="only_missing" value="1" @checked($missing > 0)><span>{{ __('lf.LF_assessment_similar_only_missing') }}</span></label>
                    </div>
                @endif
                <div class="ui-field ui-field--full" data-ui-error-for="changes">
                    <span class="ui-field__label" id="similar-changes-label">{{ __('lf.LF_assessment_similar_changes') }}</span>
                    <div class="ui-check-list ui-check-list--inline" role="group" aria-labelledby="similar-changes-label">
                        @foreach (array_keys(\App\Support\Ai\QuestionCaptureContract::CHANGES) as $change)
                            <label class="ui-check"><input type="checkbox" name="changes[]" value="{{ $change }}" @checked($change !== 'wording')><span>{{ __('lf.LF_assessment_similar_change_'.$change) }}</span></label>
                        @endforeach
                    </div>
                </div>
                <div class="ui-field ui-field--full">
                    <label class="ui-field__label" for="similar-note">{{ __('lf.LF_assessment_capture_note') }}</label>
                    <textarea id="similar-note" name="note" rows="2" maxlength="500" placeholder="{{ __('lf.LF_assessment_similar_note_placeholder') }}"></textarea>
                </div>
                <p class="ui-caption ui-field--full">{{ __($positions === null ? 'lf.LF_assessment_similar_help' : 'lf.LF_assessment_similar_help_quiz', ['max' => $max, 'per' => $perPage]) }}</p>
            </div>
        @endif
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        @if ($usable)
            <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit><x-backend-icon name="sparkles" class="ui-icon" />{{ __('lf.LF_assessment_similar_submit') }}</button>
        @endif
    </footer>
</form>
