{{-- Đáp án ngắn: one line of text. Đáp án số says how to type the number (no thousands separator). --}}
<label class="sr-only" for="answer-{{ $question->id }}">{{ __('lf.LF_assessment_learner_your_answer') }}</label>
<input id="answer-{{ $question->id }}" class="student-form-control" type="text" name="{{ $name }}[text]" maxlength="500"
       value="{{ $answer?->answer_text }}" placeholder="{{ __('lf.LF_assessment_learner_your_answer') }}" autocomplete="off"
       @if ($question->answer_hint) aria-describedby="answer-{{ $question->id }}-hint" @endif>
@if ($question->answer_hint)
    <p id="answer-{{ $question->id }}-hint" class="student-section-copy lf-exam-length">{{ __($question->answer_hint) }}</p>
@endif
