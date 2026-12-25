@extends('layouts.tenant')

@section('title', __('lf.LF_assessment_learner_history').' | '.($registration->title ?? '—'))

@section('content')
{{-- Lịch sử làm bài of one test (rà UI 2026-12-15): the test once, then its attempts newest first, each with its result
     as a bar, the change from the attempt before, the time it took; the whole row opens its result. --}}
@php
    $trim = \App\Support\ScoreNumber::format(...);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
    $duration = fn (int $s) => $s >= 3600
        ? __('lf.LF_assessment_learner_duration_hours', ['hours' => intdiv($s, 3600), 'minutes' => intdiv($s % 3600, 60)])
        : __('lf.LF_assessment_learner_duration', ['minutes' => intdiv($s, 60), 'seconds' => $s % 60]);
    // The same rules as a row of Bài kiểm tra của tôi.
    $open = $registration->attempts->firstWhere('status', 'in_progress');
    $left = $registration->max_attempts === null ? PHP_INT_MAX : max(0, ((int) $registration->max_attempts + (int) ($registration->extra_attempts ?? 0)) - (int) $registration->attempts_used);
    $issue = $registration->assignment_issue;
    $canStart = $registration->status === 'active' && $registration->quiz_status !== 'archived' && $registration->title !== null && $left > 0 && ! $issue;
    $assignmentCancelled = $registration->assignment_id && $registration->assignment_status === 'cancelled';
    $practice = $registration->assessment_type === 'practice';

    // What each attempt can be compared by: questions right for Luyện tập (no score, Amendment 1.25), else the score
    // once it may be seen and is final.
    $rows = $registration->attempts->sortBy('attempt_no')->values()->map(function (object $attempt) {
        $measure = match (true) {
            $attempt->status === 'in_progress' => null,
            $attempt->assessment_type === 'practice' && $attempt->visible['answers'] && (int) $attempt->question_count > 0
                => ['unit' => 'questions', 'value' => (float) $attempt->right_count, 'max' => (float) $attempt->question_count],
            $attempt->assessment_type !== 'practice' && $attempt->visible['score'] && $attempt->status === 'graded' && (float) $attempt->max_score > 0
                => ['unit' => 'points', 'value' => (float) $attempt->score, 'max' => (float) $attempt->max_score],
            default => null,
        };

        return (object) ['attempt' => $attempt, 'measure' => $measure, 'delta' => null];
    });
    $previous = null;
    foreach ($rows as $row) {
        if ($row->measure) {
            $row->delta = $previous && $previous['unit'] === $row->measure['unit'] ? $row->measure['value'] - $previous['value'] : null;
            $previous = $row->measure;
        }
    }
    // The best of two or more: Điểm chính thức for a scored test (ADR-0036 Amendment 1.14, D9.7), the most right for Luyện tập.
    $measured = $rows->filter(fn ($row) => $row->measure);
    $bestId = null;
    if ($measured->count() > 1) {
        $bestId = $practice
            ? $measured->sortByDesc(fn ($row) => [$row->measure['value'] / $row->measure['max'], -$row->attempt->attempt_no])->first()->attempt->id
            : \App\Services\Assessment\AssessmentAttemptService::official($measured->pluck('attempt'))?->id;
    }
    $rows = $rows->reverse()->values();
@endphp
    <a class="lf-exam-back" href="{{ $listBack['url'] }}">← {{ $listBack['label'] }}</a>

    <section class="student-card lf-history-head" aria-labelledby="history-title">
        <div class="lf-history-head__cover" aria-hidden="true">
            @if ($cover)
                <img src="{{ $cover }}" alt="" loading="lazy" data-quiz-cover>
            @else
                <div class="student-exam-placeholder">{!! \App\Support\LearnerHubIcon::svg('exams', 32) !!}</div>
            @endif
        </div>
        <div class="lf-history-head__main">
            <p class="student-eyebrow">{{ __('lf.LF_assessment_learner_history') }}</p>
            <h1 id="history-title" class="lf-history-head__title">{{ $registration->title ?? '—' }}</h1>
            <ul class="lf-exam-facts">
                <li>
                    <span @class(['student-badge', 'is-green' => in_array($registration->assessment_type, ['exercise', 'practice'], true)])>{{ $registration->quiz_kind === 'composite' ? __('lf.LF_assessment_composite') : __('lf.LF_assessment_quiz_type_'.($registration->assessment_type ?? 'exam')) }}</span>
                    @if ($assignmentCancelled && ! $open)
                        <span class="lf-exam-state is-cancelled" data-assignment-cancelled>{{ __('lf.LF_assessment_assignment_cancelled_label') }}</span>
                    @elseif ($registration->status === 'active' && $registration->quiz_status === 'archived' && ! $open)
                        <span class="lf-exam-state is-cancelled">{{ __('lf.LF_my_learning_exam_quiz_archived') }}</span>
                    @else
                        <span @class(['lf-exam-state', 'is-'.$registration->status])>{{ __('lf.LF_assessment_registration_status_'.$registration->status) }}</span>
                    @endif
                </li>
                @if ($registration->quiz_kind === 'composite')
                    <li>{{ trans_choice('lf.LF_assessment_composite_stage_count', (int) $registration->stage_count, ['count' => (int) $registration->stage_count]) }}</li>
                @else
                    <li>{{ __('lf.LF_assessment_learner_fact_questions', ['count' => (int) $registration->question_count]) }}@if (($registration->draw_rules ?? null) !== null) · <span data-draw-note>{{ __('lf.LF_assessment_draw_learner_note') }}</span>@elseif ($registration->has_variants ?? false) · <span data-variant-note>{{ __('lf.LF_assessment_variant_learner_note') }}</span>@endif</li>
                @endif
                <li>{{ $registration->duration_minutes ? __('lf.LF_assessment_learner_fact_minutes', ['minutes' => $registration->duration_minutes]) : __('lf.LF_assessment_learner_fact_untimed') }}</li>
                <li>{{ $registration->max_attempts === null ? __('lf.LF_assessment_learner_attempts_used_unlimited', ['used' => $registration->attempts_used]) : __('lf.LF_assessment_learner_attempts_used', ['used' => $registration->attempts_used, 'max' => ((int) $registration->max_attempts + (int) ($registration->extra_attempts ?? 0))]) }}</li>
                @if ($registration->assignment_id && $registration->assignment_due_at && ! $assignmentCancelled)
                    <li>{{ __($registration->assessment_type === 'exam' ? 'lf.LF_assessment_learner_closes_at' : 'lf.LF_assessment_learner_due_at', ['time' => $date($registration->assignment_due_at)]) }}</li>
                @endif
            </ul>
        </div>
        <div class="lf-exam-row__actions lf-history-head__actions">
            @include('tenant.assessments.partials.registration-actions')
        </div>
    </section>

    <section class="lf-history" aria-labelledby="history-attempts">
        <h2 id="history-attempts" class="student-section-title">{{ __('lf.LF_assessment_history_attempts', ['count' => $rows->count()]) }}</h2>
        @if ($rows->isEmpty())
            <p class="student-section-copy">{{ __('lf.LF_assessment_history_none') }}</p>
        @else
            <ol class="lf-history__list">
                @foreach ($rows as $row)
                    @php
                        $attempt = $row->attempt;
                        $measure = $row->measure;
                        $running = $attempt->status === 'in_progress';
                        $href = $running ? route('student.assessments.attempts.show', $attempt->id) : route('student.assessments.attempts.result', $attempt->id);
                        $pct = $measure ? max(0, min(100, round($measure['value'] / $measure['max'] * 100))) : null;
                        // The rate written after the bar (rà UI 2026-12-17): of the score, or of the questions right for
                        // Luyện tập.
                        $rate = $measure ? $trim($measure['unit'] === 'questions' ? round($measure['value'] / $measure['max'] * 100, 1) : $attempt->score_percentage).'%' : null;
                    @endphp
                    <li>
                        <a @class(['lf-history__row', 'is-running' => $running, 'is-best' => $attempt->id === $bestId]) href="{{ $href }}" data-history-attempt="{{ $attempt->id }}">
                            <span class="lf-history__no">
                                <strong>{{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}</strong>
                                <span class="lf-history__date">{{ $running ? __('lf.LF_assessment_history_started', ['time' => $date($attempt->started_at)]) : __('lf.LF_assessment_history_submitted', ['time' => $date($attempt->submitted_at)]) }}@if ($attempt->late) · {{ __('lf.LF_assessment_assignment_late') }}@endif</span>
                            </span>

                            <span class="lf-history__result">
                                <span class="lf-history__value">
                                    @if ($running)
                                        {{ __('lf.LF_assessment_result_status_in_progress') }}
                                    @elseif ($measure && $measure['unit'] === 'questions')
                                        <span data-attempt-right>{{ __('lf.LF_assessment_learner_right_count', ['right' => (int) $measure['value'], 'total' => (int) $measure['max']]) }}</span>
                                    @elseif ($measure)
                                        {{ $trim($attempt->score) }} / {{ $trim($attempt->max_score) }}@if ($attempt->passed !== null) · {{ $attempt->passed ? __('lf.LF_assessment_result_passed') : __('lf.LF_assessment_result_failed') }}@endif @if (($attempt->grade_label ?? null) !== null) · <span data-attempt-grade>{{ $attempt->grade_label }}</span>@endif
                                    @elseif ($attempt->visible['score'] && $attempt->status !== 'graded')
                                        {{ __('lf.LF_assessment_learner_pending_score', ['max' => $trim($attempt->max_score)]) }}
                                    @else
                                        {{ $attempt->status === 'graded' ? __('lf.LF_assessment_learner_submitted_short') : __('lf.LF_assessment_learner_waiting_grading') }}
                                    @endif
                                    @if (! $running && $attempt->status !== 'graded' && $measure)
                                        <span class="lf-exam-state is-pending">{{ __('lf.LF_assessment_learner_waiting_grading') }}</span>
                                    @endif
                                    @if ($attempt->id === $bestId)
                                        <span class="lf-exam-state is-active" data-history-best>{{ $practice ? __('lf.LF_assessment_history_best') : __('lf.LF_my_learning_exam_score') }}</span>
                                    @endif
                                </span>
                                @if ($pct !== null)
                                    <span class="lf-history__rate" data-history-rate>
                                        <span class="lf-history__bar" aria-hidden="true"><span style="width: {{ $pct }}%"></span></span>
                                        <span class="lf-history__rate-value">{{ $rate }}</span>
                                    </span>
                                @endif
                            </span>

                            <span class="lf-history__delta">
                                @if ($row->delta !== null)
                                    {{-- Said, not only in a tooltip a phone never shows (rà UI 2026-12-15). --}}
                                    <span class="lf-history__delta-label">{{ __('lf.LF_assessment_history_vs_previous') }}</span>
                                    @php $amount = $measure['unit'] === 'questions' ? (int) abs($row->delta) : $trim(abs($row->delta)); @endphp
                                    @if ($row->delta > 0)
                                        <span class="is-up">{{ __('lf.LF_assessment_history_up_'.$measure['unit'], ['count' => $amount]) }}</span>
                                    @elseif ($row->delta < 0)
                                        <span class="is-down">{{ __('lf.LF_assessment_history_down_'.$measure['unit'], ['count' => $amount]) }}</span>
                                    @else
                                        <span>{{ __('lf.LF_assessment_history_same') }}</span>
                                    @endif
                                @endif
                            </span>

                            <span class="lf-history__time">
                                @unless ($running)
                                    <span class="lf-history__time-label">{{ __('lf.LF_assessment_learner_time_spent') }}</span>
                                    {{ $duration((int) $attempt->time_spent_seconds) }}
                                @endunless
                            </span>

                            <span class="lf-history__go">{{ $running ? __('lf.LF_assessment_learner_continue') : __('lf.LF_assessment_learner_view_result') }} <span aria-hidden="true">→</span></span>
                        </a>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
@endsection
