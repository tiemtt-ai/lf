{{-- Tự luận: text, and files when the question allows them (ADR-0027 D5). --}}
@if ($question->allows_files)
    {{-- Bài Viết nộp bằng tệp (ADR-0027 D5): each file is uploaded as soon as it is picked. First, as most work by hand
         (a sum of fractions does not type), with the text field below for who adds to it (rà UI 2026-12-16). --}}
    <div class="lf-exam-files" data-files data-files-max="{{ $maxAttachments }}"
         data-files-initial='@json($attachments->get($question->id, collect())->values())'>
        <div class="lf-exam-files__head">
            <span class="lf-exam-files__title">{{ __('lf.LF_assessment_learner_files_title') }}</span>
            <span class="lf-exam-files__count" data-files-count></span>
        </div>
        <p class="student-section-copy" id="files-help-{{ $question->id }}">{{ __('lf.LF_assessment_learner_files_help', ['max' => $maxAttachments]) }}</p>
        <ul class="lf-exam-files__list" data-files-list></ul>
        <label class="student-button is-outline is-small lf-exam-files__pick" data-files-pick>
            {{ __('lf.LF_assessment_learner_files_pick') }}
            <input type="file" class="sr-only" accept="{{ $attachmentAccept }}" multiple data-files-input
                   aria-describedby="files-help-{{ $question->id }}">
        </label>
        <p class="student-section-copy lf-exam-files__status" data-files-status role="status"></p>
    </div>
@endif
<label class="sr-only" for="answer-{{ $question->id }}">{{ __('lf.LF_assessment_learner_your_answer') }}</label>
<textarea id="answer-{{ $question->id }}" @class(['student-form-control', 'lf-exam-essay', 'is-extra' => $question->allows_files]) name="{{ $name }}[text]" rows="{{ $question->allows_files ? 3 : 7 }}" maxlength="20000"
          placeholder="{{ $question->allows_files ? __('lf.LF_assessment_learner_essay_placeholder_extra') : __('lf.LF_assessment_learner_essay_placeholder') }}">{{ $answer?->answer_text }}</textarea>
@if ($question->answer_length)
    {{-- Giới hạn độ dài (ADR-0036 D10.3): counted as the server counts; a warning, never a block. --}}
    <p class="student-section-copy lf-exam-length" data-length data-length-unit="{{ $question->answer_length['unit'] }}"
       data-length-min="{{ $question->answer_length['min'] ?? '' }}" data-length-max="{{ $question->answer_length['max'] ?? '' }}" aria-live="polite">
        {{ \App\Services\Assessment\AnswerLength::describe($question->answer_length) }}
    </p>
@endif
