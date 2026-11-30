{{-- Đổi đáp án đúng of a Đúng / Sai question: each frozen statement, with the answer in force chosen. --}}
@php $inForce = (array) ($correct['statements'] ?? []); @endphp
<span class="ui-field__label"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_correction_answer_statements') }}</span>
@foreach ($options as $option)
    @php $truth = (bool) ($inForce[(string) $option['key']] ?? false); @endphp
    <fieldset class="ui-field">
        <legend class="ui-caption">{{ $option['label'] ?? $loop->iteration }}) {{ \App\Services\Assessment\AssessmentMarkup::plain((string) ($option['text'] ?? ''), $format) ?: $prompt }}</legend>
        <div class="ui-radio-group__options">
            <label class="ui-check"><input type="radio" name="statements[{{ $option['key'] }}]" value="true" x-bind:disabled="kind !== 'answer_key'" @checked($truth)> {{ __('lf.LF_assessment_question_true') }}</label>
            <label class="ui-check"><input type="radio" name="statements[{{ $option['key'] }}]" value="false" x-bind:disabled="kind !== 'answer_key'" @checked(! $truth)> {{ __('lf.LF_assessment_question_false') }}</label>
        </div>
    </fieldset>
@endforeach
