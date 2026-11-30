{{-- Answer by picking options (single / multiple choice, Đúng / Sai); a multiple choice question takes checkboxes. --}}
@if ($question->type === 'multiple_choice')
    <p class="student-section-copy">{{ __('lf.LF_assessment_learner_choose_many') }}</p>
@endif
<div class="lf-exam-options">
    @foreach ($question->options as $option)
        <label class="lf-exam-option">
            <input type="{{ $question->type === 'multiple_choice' ? 'checkbox' : 'radio' }}" name="{{ $name }}[option_keys][]"
                   value="{{ $option['key'] }}" @checked($chosen->contains($option['key']))>
            <span class="lf-exam-option__label">{{ $option['label'] }}</span>
            <span class="lf-exam-option__text">{{ \App\Services\Assessment\AssessmentMarkup::line($option['text'], $question->format) }}</span>
            @include('tenant.assessments.partials.option-image')
        </label>
    @endforeach
</div>
