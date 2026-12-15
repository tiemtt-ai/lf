{{-- Giải thích and Lời thoại (ADR-0036 D10.2): shown only once the answer may be seen. --}}
{{-- Đáp án mẫu of a Tự luận in Luyện tập (Amendment 1.26): open, so it is read right after Kiểm tra. --}}
@if (filled($question->reference_answer ?? null))
    <details class="lf-exam-details lf-exam-details--model" open data-reference-answer>
        <summary>{{ __('lf.LF_assessment_learner_reference_answer') }}</summary>
        <div class="lf-exam-text">{{ \App\Services\Assessment\AssessmentMarkup::html($question->reference_answer, $question->format) }}</div>
    </details>
@endif
@if (filled($question->explanation))
    <details class="lf-exam-details">
        <summary>{{ __('lf.LF_assessment_question_explanation') }}</summary>
        <div class="lf-exam-text">{{ \App\Services\Assessment\AssessmentMarkup::html($question->explanation, $question->format) }}</div>
    </details>
@endif
@if (filled($question->transcript ?? null))
    <details class="lf-exam-details">
        <summary>{{ __('lf.LF_assessment_learner_transcript') }}</summary>
        <p class="lf-exam-text">{{ \App\Services\Assessment\AssessmentMarkup::line($question->transcript, $question->format) }}</p>
    </details>
@endif
{{-- Sửa đáp án (ADR-0036 Amendment 1.8, D9.6.8): said once the answers may be seen; the reason is the teachers' only. --}}
@if ($question->reveal && $question->corrected)
    <p class="student-section-copy" data-key-corrected>{{ __($question->corrected['full_credit'] ? 'lf.LF_assessment_learner_key_full_credit' : 'lf.LF_assessment_learner_key_corrected', ['date' => $question->corrected['date']]) }}</p>
@endif
