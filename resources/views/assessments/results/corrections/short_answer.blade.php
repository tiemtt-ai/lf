{{-- Đổi đáp án đúng of a Đáp án ngắn question: more accepted answers; none is taken away (D9.6.4). --}}
@php $endsFullCredit = \App\Services\Assessment\AssessmentKeyCorrectionService::fullCredit($question); @endphp
<label class="ui-field__label" for="assessment-correction-extra">@unless ($endsFullCredit)<span class="ui-field__required" aria-hidden="true">*</span>@endunless{{ __('lf.LF_assessment_correction_answer_extra') }}</label>
<p class="ui-caption">{{ __('lf.LF_assessment_correction_accepted_now', ['answers' => \App\Services\Assessment\QuestionTypes\ShortAnswer::acceptedText($question)]) }}</p>
<textarea id="assessment-correction-extra" name="extra_answers" rows="3" maxlength="12000" x-bind:disabled="kind !== 'answer_key'"
          placeholder="{{ __('lf.LF_assessment_correction_answer_extra_placeholder') }}"></textarea>
<p class="ui-caption">{{ __($endsFullCredit ? 'lf.LF_assessment_correction_answer_extra_help_full_credit' : 'lf.LF_assessment_correction_answer_extra_help') }}</p>
