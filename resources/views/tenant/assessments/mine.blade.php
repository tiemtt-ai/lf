@extends('layouts.tenant')

@section('title', __('lf.LF_assessment_learner_tab_mine').' | '.($tenant?->name ?? __('lf.LF_common_brand_student_name')))

@section('content')
@php
    $trim = \App\Support\ScoreNumber::format(...);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
@endphp
    <header class="student-page-heading tenant-page-heading">
        <p class="student-eyebrow">{{ __('lf.LF_assessment_learner_eyebrow') }}</p>
        <h1>{{ __('lf.LF_assessment_learner_tab_mine') }}</h1>
        <p>{{ __('lf.LF_assessment_learner_mine_help') }}</p>
    </header>

    @include('tenant.assessments.partials.tabs')

    @if (session('success'))
        <div class="student-alert is-success" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="student-alert is-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($registrations->isEmpty())
        <section class="student-card lf-exam-empty" role="status">
            <h2 class="student-section-title">{{ __('lf.LF_assessment_learner_mine_empty') }}</h2>
            <p class="student-section-copy">{{ __('lf.LF_assessment_learner_mine_empty_help') }}</p>
            <a class="student-button" href="{{ route('tenant.assessments') }}">{{ __('lf.LF_assessment_learner_browse') }}</a>
        </section>
    @else
        <div class="lf-exam-list">
            @foreach ($registrations as $registration)
                @php
                    $open = $registration->attempts->firstWhere('status', 'in_progress');
                    // No limit (ADR-0036 D3): attempts never run out.
                    $left = $registration->max_attempts === null ? PHP_INT_MAX : max(0, ((int) $registration->max_attempts + (int) ($registration->extra_attempts ?? 0)) - (int) $registration->attempts_used);
                    // Lượt giao (ADR-0036 D4): not open yet, closed, or no longer in the class.
                    $issue = $registration->assignment_issue;
                    $canStart = $registration->status === 'active' && $registration->quiz_status !== 'archived' && $registration->title !== null && $left > 0 && ! $issue;
                    // A cancelled Lượt giao says so, used up or not (rà học viên 2026-12-06): the teacher gives no more attempts to it.
                    $assignmentCancelled = $registration->assignment_id && $registration->assignment_status === 'cancelled';
                    // Điểm chính thức (ADR-0036 Amendment 1.14, D9.7) once there are two attempts or more; none for Luyện tập.
                    $official = $registration->assessment_type !== 'practice' && $registration->attempts->where('status', '!=', 'in_progress')->count() > 1
                        ? \App\Services\Assessment\AssessmentAttemptService::official($registration->attempts->filter(fn ($attempt) => (bool) ($attempt->visible['score'] ?? false)))
                        : null;
                @endphp
                {{-- #assignment-{id}: where a reminder of the assignment leads (ADR-0037 D4.4). --}}
                <article class="student-card lf-exam-row" aria-labelledby="registration-{{ $registration->id }}" @if ($registration->assignment_id) id="assignment-{{ $registration->assignment_id }}" @endif>
                    {{-- Ảnh bìa của đề (ADR-0036 Amendment 1.24, D3.1): decoration, the title is beside it; none keeps the icon. --}}
                    <div class="lf-exam-row__cover" aria-hidden="true">
                        @if (isset($covers[$registration->quiz_id]))
                            <img src="{{ $covers[$registration->quiz_id] }}" alt="" loading="lazy" data-quiz-cover>
                        @else
                            <div class="student-exam-placeholder">{!! \App\Support\LearnerHubIcon::svg('exams', 40) !!}</div>
                        @endif
                    </div>
                    <div class="lf-exam-row__main">
                        <div class="lf-exam-card__top">
                            <span @class(['student-badge', 'is-green' => in_array($registration->assessment_type, ['exercise', 'practice'], true)])>{{ $registration->quiz_kind === 'composite' ? __('lf.LF_assessment_composite') : __('lf.LF_assessment_quiz_type_'.($registration->assessment_type ?? 'exam')) }}</span>
                            @if ($assignmentCancelled && ! $open)
                                <span class="lf-exam-state is-cancelled" data-assignment-cancelled>{{ __('lf.LF_assessment_assignment_cancelled_label') }}</span>
                            @elseif ($registration->status === 'active' && $registration->quiz_status === 'archived' && ! $open)
                                <span class="lf-exam-state is-cancelled">{{ __('lf.LF_my_learning_exam_quiz_archived') }}</span>
                            @else
                                <span @class(['lf-exam-state', 'is-'.$registration->status])>{{ __('lf.LF_assessment_registration_status_'.$registration->status) }}</span>
                            @endif
                        </div>
                        <h2 id="registration-{{ $registration->id }}" class="lf-exam-card__title">{{ $registration->title ?? '—' }}</h2>
                        <ul class="lf-exam-facts">
                            @if ($registration->quiz_kind === 'composite')
                                <li>{{ trans_choice('lf.LF_assessment_composite_stage_count', (int) $registration->stage_count, ['count' => (int) $registration->stage_count]) }}</li>
                            @else
                                <li>{{ __('lf.LF_assessment_learner_fact_questions', ['count' => (int) $registration->question_count]) }}@if (($registration->draw_rules ?? null) !== null) · <span data-draw-note>{{ __('lf.LF_assessment_draw_learner_note') }}</span>@endif</li>
                            @endif
                            <li>{{ $registration->duration_minutes ? __('lf.LF_assessment_learner_fact_minutes', ['minutes' => $registration->duration_minutes]) : __('lf.LF_assessment_learner_fact_untimed') }}</li>
                            <li>{{ $registration->max_attempts === null ? __('lf.LF_assessment_learner_attempts_used_unlimited', ['used' => $registration->attempts_used]) : __('lf.LF_assessment_learner_attempts_used', ['used' => $registration->attempts_used, 'max' => ((int) $registration->max_attempts + (int) ($registration->extra_attempts ?? 0))]) }}</li>
                            <li>{{ __('lf.LF_assessment_learner_source_'.$registration->source) }} · {{ $date($registration->registered_at) }}</li>
                            @if ($registration->assignment_id && $registration->assignment_due_at && ! $assignmentCancelled)
                                <li>{{ __($registration->assessment_type === 'exam' ? 'lf.LF_assessment_learner_closes_at' : 'lf.LF_assessment_learner_due_at', ['time' => $date($registration->assignment_due_at)]) }}</li>
                            @endif
                            @if ($official)
                                <li data-official-score>{{ __('lf.LF_my_learning_exam_score') }}: <strong>{{ $trim($official->score) }} / {{ $trim($official->max_score) }}</strong>@if (($official->grade_label ?? null) !== null) · <span data-official-grade>{{ $official->grade_label }}</span>@endif</li>
                            @endif
                        </ul>

                        @if ($registration->attempts->isNotEmpty())
                            <ol class="lf-exam-attempts">
                                @foreach ($registration->attempts as $attempt)
                                    <li>
                                        <span class="lf-exam-attempts__no">{{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}</span>
                                        <span>
                                            @if ($attempt->status === 'in_progress')
                                                {{ __('lf.LF_assessment_result_status_in_progress') }}
                                            @elseif ($attempt->visible['score'] && $attempt->status !== 'graded')
                                                {{-- Rà học viên 2026-12-06: "0 / 15 · Chờ chấm" read as a mark of 0. --}}
                                                {{ __('lf.LF_assessment_learner_pending_score', ['max' => $trim($attempt->max_score)]) }}
                                            @elseif ($attempt->visible['score'])
                                                {{ $trim($attempt->score) }} / {{ $trim($attempt->max_score) }}
                                                @if ($attempt->passed !== null) · {{ $attempt->passed ? __('lf.LF_assessment_result_passed') : __('lf.LF_assessment_result_failed') }}
                                                @endif
                                                @if (($attempt->grade_label ?? null) !== null) · <span data-attempt-grade>{{ $attempt->grade_label }}</span>
                                                @endif
                                            @else
                                                {{ $attempt->status === 'graded' ? __('lf.LF_assessment_learner_submitted_short') : __('lf.LF_assessment_learner_waiting_grading') }}
                                            @endif
                                        </span>
                                        <span class="lf-exam-attempts__date">{{ $date($attempt->submitted_at ?? $attempt->started_at) }}@if ($attempt->late) · {{ __('lf.LF_assessment_assignment_late') }}@endif</span>
                                        @if ($attempt->status !== 'in_progress')
                                            <a class="student-text-link" href="{{ route('student.assessments.attempts.result', $attempt->id) }}">{{ __('lf.LF_assessment_learner_view_result') }}</a>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>

                    <div class="lf-exam-row__actions">
                        @if ($open)
                            <a class="student-button" href="{{ route('student.assessments.attempts.show', $open->id) }}">{{ __('lf.LF_assessment_learner_continue') }}</a>
                        @elseif ($canStart)
                            <form method="POST" action="{{ route('student.assessments.start', $registration->id) }}">
                                @csrf
                                <button class="student-button" type="submit">
                                    {{ $registration->attempts->isEmpty() ? __('lf.LF_assessment_learner_start') : __('lf.LF_assessment_learner_retry') }}
                                </button>
                            </form>
                            @if ($registration->duration_minutes)
                                <p class="student-section-copy">{{ __('lf.LF_assessment_learner_timer_note', ['minutes' => $registration->duration_minutes]) }}</p>
                            @endif
                        @elseif ($assignmentCancelled)
                            <p class="student-section-copy">{{ __('lf.LF_assessment_assignment_issue_cancelled') }}</p>
                        @elseif ($issue && $registration->status === 'active' && $left > 0)
                            <p class="student-section-copy">{{ __('lf.LF_assessment_assignment_issue_'.$issue['reason'], ['time' => $issue['at']?->format('d/m/Y H:i')]) }}</p>
                        @elseif ($registration->status === 'exhausted')
                            {{-- No registering again (ADR-0036 D4.9): the number of attempts is a limit; the teacher gives more. --}}
                            <p class="student-section-copy">{{ __('lf.LF_assessment_learner_attempts_used_up') }}</p>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        @include('tenant.partials.catalog-pages', ['pages' => $registrations])
    @endif
@endsection
