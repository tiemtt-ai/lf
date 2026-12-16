{{-- Đúng / Sai (ADR-0036 D8.1): each statement answered Đúng or Sai; one statement without text is the prompt itself. --}}
@php $single = count($question->options) === 1 && trim((string) $question->options[0]['text']) === ''; @endphp
<div @class(['lf-exam-statements', 'lf-exam-statements--single' => $single]) role="group" aria-label="{{ __('lf.LF_assessment_question_statements') }}">
    @foreach ($question->options as $statement)
        @php $value = $question->response[(string) $statement['key']] ?? null; @endphp
        <div class="lf-exam-statement">
            @unless ($single)
                <span class="lf-exam-option__label">{{ $statement['label'] }}</span>
                <span class="lf-exam-option__text">{{ \App\Services\Assessment\AssessmentMarkup::line($statement['text'], $question->format) }}</span>
            @endunless
            <span class="lf-exam-statement__choices" role="radiogroup" aria-label="{{ $single ? __('lf.LF_assessment_learner_your_answer') : __('lf.LF_assessment_question_statement_text', ['label' => $statement['label']]) }}">
                <label class="lf-exam-truth"><input type="radio" name="{{ $name }}[response][{{ $statement['key'] }}]" value="true" @checked($value === true)> {{ __('lf.LF_assessment_question_true') }}</label>
                <label class="lf-exam-truth"><input type="radio" name="{{ $name }}[response][{{ $statement['key'] }}]" value="false" @checked($value === false)> {{ __('lf.LF_assessment_question_false') }}</label>
            </span>
        </div>
    @endforeach
</div>
