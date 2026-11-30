{{-- A question checked in practice (ADR-0036 D10.5): its result in place of the answer fields; it can no longer change. --}}
@php
    $trim ??= fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $chosen = collect(json_decode((string) ($answer?->selected_option_keys ?? '[]'), true) ?: [])->map(fn ($k) => (int) $k);
    $right = collect($question->correct['option_keys'] ?? [])->map(fn ($k) => (int) $k);
    $partial = $answer && (float) $answer->score > 0 && ! $answer->is_correct;
    $fileUrls ??= collect();
    $attachments ??= collect();
@endphp
<div class="lf-exam-checked" data-checked>
    <p @class(['lf-exam-state', 'lf-exam-checked__verdict', 'is-active' => (bool) $answer?->is_correct, 'is-pending' => $partial, 'is-wrong' => ! $answer?->is_correct && ! $partial]) role="status">
        {{ __($answer?->is_correct ? 'lf.LF_assessment_learner_check_right' : ($partial ? 'lf.LF_assessment_result_partial' : 'lf.LF_assessment_learner_check_wrong')) }}
        · {{ $trim($answer?->score ?? 0) }} / {{ $trim($question->points) }}
    </p>
    @include('tenant.assessments.partials.answer-review')
    @include('tenant.assessments.partials.answer-explain')
</div>
