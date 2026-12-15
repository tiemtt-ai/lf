{{-- A question checked in practice (ADR-0036 D10.5): its result in place of the answer fields; it can no longer change.
     Right or wrong only: Luyện tập shows no points (Amendment 1.25). --}}
@php
    $trim ??= \App\Support\ScoreNumber::format(...);
    $chosen = collect(json_decode((string) ($answer?->selected_option_keys ?? '[]'), true) ?: [])->map(fn ($k) => (int) $k);
    $right = collect($question->correct['option_keys'] ?? [])->map(fn ($k) => (int) $k);
    $partial = $answer && (float) $answer->score > 0 && ! $answer->is_correct;
    $fileUrls ??= collect();
    $attachments ??= collect();
@endphp
{{-- Điền chỗ trống draws its sentence in the answer fields this replaces: the sentence stays, its blanks as (n) ____. --}}
@if ($question->draws_prompt)
    <div class="lf-exam-text lf-exam-question__prompt">{{ \App\Services\Assessment\AssessmentMarkup::prompt($question->prompt, $question->format, $question->type, \App\Services\Assessment\AssessmentMarkup::figures($question->media, $mediaUrls ?? [])) }}</div>
@endif
<div class="lf-exam-checked" data-checked>
    {{-- A Tự luận is not graded by Kiểm tra: it waits for its teacher, its đáp án mẫu below (Amendment 1.26). --}}
    @if ($question->manual)
        @php $waiting = $answer?->grading_status !== 'graded'; @endphp
        <div class="lf-exam-checked__head">
            <p class="lf-exam-state lf-exam-checked__verdict is-pending" role="status">{{ __($waiting ? 'lf.LF_assessment_result_state_pending' : 'lf.LF_assessment_learner_graded') }}</p>
            {{-- What Chờ chấm means to a young learner (rà UI 2026-12-15). --}}
            @if ($waiting)
                <p class="lf-exam-checked__hint" data-waiting-hint>{{ __(filled($question->reference_answer ?? null) ? 'lf.LF_assessment_learner_waiting_hint_model' : 'lf.LF_assessment_learner_waiting_hint') }}</p>
            @endif
        </div>
    @else
        <p @class(['lf-exam-state', 'lf-exam-checked__verdict', 'is-active' => (bool) $answer?->is_correct, 'is-pending' => $partial, 'is-wrong' => ! $answer?->is_correct && ! $partial]) role="status">
            {{ __($answer?->is_correct ? 'lf.LF_assessment_learner_check_right' : ($partial ? 'lf.LF_assessment_result_partial' : 'lf.LF_assessment_learner_check_wrong')) }}
        </p>
    @endif
    @include('tenant.assessments.partials.answer-review')
    @include('tenant.assessments.partials.answer-explain')
</div>
