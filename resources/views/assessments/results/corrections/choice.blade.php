{{-- Đổi đáp án đúng of a choice question: the frozen choices, the ones in force ticked. --}}
@php
    $multiple = \App\Services\Assessment\QuestionTypes\QuestionTypes::get($question->question_type)->multipleAnswers();
    $inForce = collect($correct['option_keys'] ?? [])->map(fn ($key) => (int) $key);
@endphp
<span class="ui-field__label"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_correction_answer_choice') }}</span>
<div class="ui-pick-list" role="group" aria-label="{{ __('lf.LF_assessment_correction_answer_choice') }}">
    @foreach ($options as $option)
        <label class="ui-pick-row cursor-interaction">
            <input type="{{ $multiple ? 'checkbox' : 'radio' }}" @class(['ui-bulk-box' => $multiple]) name="option_keys[]" value="{{ $option['key'] }}"
                   x-bind:disabled="kind !== 'answer_key'" @checked($inForce->contains((int) $option['key']))>
            <span>
                <span>{{ $option['label'] ?? $loop->iteration }}. {{ \App\Services\Assessment\AssessmentMarkup::plain((string) ($option['text'] ?? ''), $format) }}</span>
                @if ($inForce->contains((int) $option['key']))
                    <span class="ui-caption">{{ __('lf.LF_assessment_correction_in_force') }}</span>
                @endif
            </span>
            <span></span>
        </label>
    @endforeach
</div>
