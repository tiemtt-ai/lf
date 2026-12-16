@extends('layouts.tenant')

@section('title', __('lf.LF_assessment_learner_result_title').' | '.$version->title)

{{-- A course exam belongs to "Khóa học của tôi", not to the "Bài đánh giá" menu (ADR-0032 D4, Amendment 1.3). --}}
@if ($course)
    @section('student_course_context', '1')
@endif

@section('content')
@php
    $trim = \App\Support\ScoreNumber::format(...);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
    $graded = $attempt->status === 'graded';
    // Chờ thi Nói (ADR-0038 D7): the timed stages are done, the interview is not.
    $waitingInterview = $interview && $interview->stage->status !== 'submitted';
    // In a course the Activity's threshold decides (ADR-0032 Amendment 1.1, 1.3); a standalone exam keeps its own.
    $verdict = $course !== null ? ($course['verdict'] ?? null)
        : ($attempt->passed !== null ? ['passed' => (bool) $attempt->passed, 'threshold' => $version->pass_score_percentage] : null);
    // Điểm liệt (ADR-0036 Amendment 1.20, D5.13): the stages that fail the exam, named beside Chưa đạt.
    $eliminatedStages = $stages->filter(fn ($stage) => (int) $stage->is_eliminated === 1)->pluck('stage_no')->implode(', ');
@endphp
    <a class="lf-exam-back" href="{{ $course['back'] ?? $listBack['url'] }}">← {{ $course['back_label'] ?? $listBack['label'] }}</a>

    @if (session('success'))
        <div class="student-alert is-success" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="student-alert is-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    {{-- Bài thi tổ hợp (ADR-0036 D5): the total and each stage, as the exam's result mode allows. --}}
    <section class="student-card lf-exam-result" aria-labelledby="exam-result-title">
        <div class="lf-exam-result__head">
            <div>
                <p class="student-eyebrow">{{ __('lf.LF_assessment_composite') }} · {{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}</p>
                <h1 id="exam-result-title">{{ $version->title }}</h1>
            </div>
            <span @class(['lf-exam-state', 'is-active' => $graded, 'is-pending' => ! $graded])>
                {{ $graded ? __('lf.LF_assessment_learner_graded') : ($waitingInterview ? __('lf.LF_assessment_interview_learner_waiting') : __('lf.LF_assessment_learner_waiting_grading')) }}
            </span>
        </div>

        <div class="lf-exam-score">
            @if ($visible['score'] && ! $graded)
                {{-- Rà học viên 2026-12-06: the mark stays open until every stage is graded. --}}
                <p class="lf-exam-score__value" data-exam-score-pending>—<span> / {{ $trim($attempt->max_score) }}</span></p>
                <p class="lf-exam-score__meta">{{ __('lf.LF_assessment_learner_score_provisional', ['score' => $trim($attempt->score)]) }}</p>
            @elseif ($visible['score'])
                <p class="lf-exam-score__value">{{ $trim($attempt->score) }}<span> / {{ $trim($attempt->max_score) }}</span></p>
                <p class="lf-exam-score__meta">
                    {{ $trim($attempt->score_percentage) }}%
                    @if ($verdict !== null)
                        · <strong @class(['is-pass' => $verdict['passed'], 'is-fail' => ! $verdict['passed']]) data-exam-verdict="{{ $verdict['passed'] ? 'passed' : 'failed' }}">{{ $verdict['passed'] ? __('lf.LF_assessment_result_passed') : __('lf.LF_assessment_result_failed') }}</strong>
                        @if ($verdict['threshold'] !== null)
                            ({{ __('lf.LF_assessment_result_pass_mark', ['mark' => $trim($verdict['threshold'])]) }})
                        @endif
                        @if (! $verdict['passed'] && $eliminatedStages !== '')
                            · <span data-exam-eliminated>{{ __('lf.LF_assessment_composite_result_eliminated', ['stages' => $eliminatedStages]) }}</span>
                        @endif
                    @endif
                </p>
                @if ($attempt->grade_label !== null)
                    {{-- Xếp loại (ADR-0036 Amendment 1.22, D9.8.10): beside the score, only where the score is shown. --}}
                    <p class="lf-exam-score__grade" data-exam-grade>{{ __('lf.LF_assessment_grade_label') }}: <strong>{{ $attempt->grade_label }}</strong></p>
                @endif
            @else
                <p class="lf-exam-score__hidden">
                    {{ $version->show_result_mode === 'hidden' ? __('lf.LF_assessment_learner_result_hidden') : __('lf.LF_assessment_learner_result_after_grading') }}
                </p>
            @endif
            {{-- An exam being given keeps its answers until its assignment has closed for everyone (ADR-0036 D4.8). --}}
            @if ($visible['answers_at'] ?? null)
                <p class="lf-exam-score__meta" data-answers-at>{{ __('lf.LF_assessment_learner_answers_at', ['time' => $visible['answers_at']->format('d/m/Y H:i')]) }}</p>
            @endif
        </div>

        <dl class="tenant-detail-grid lf-exam-result__facts">
            <div><dt>{{ __('lf.LF_assessment_result_started_at') }}</dt><dd>{{ $date($attempt->started_at) }}</dd></div>
            <div><dt>{{ __('lf.LF_assessment_result_submitted_at') }}</dt><dd>{{ $date($attempt->submitted_at) }}@if (in_array($attempt->submit_reason, ['timeout', 'enrollment_cancelled', 'registration_cancelled'], true)) · {{ __('lf.LF_assessment_result_reason_'.$attempt->submit_reason) }}@endif</dd></div>
            <div><dt>{{ __('lf.LF_assessment_learner_time_spent') }}</dt><dd>{{ ($s = (int) $attempt->time_spent_seconds) >= 3600 ? __('lf.LF_assessment_learner_duration_hours', ['hours' => intdiv($s, 3600), 'minutes' => intdiv($s % 3600, 60)]) : __('lf.LF_assessment_learner_duration', ['minutes' => intdiv($s, 60), 'seconds' => $s % 60]) }}</dd></div>
        </dl>

        <div class="tenant-course-actions">
            @if ($course)
                <a class="student-button is-outline" href="{{ $course['back'] }}">{{ $course['back_label'] }}</a>
                @if ($course['retry'])
                    <form method="POST" action="{{ $course['retry'] }}">
                        @csrf
                        <button class="student-button" type="submit">{{ __('lf.LF_assessment_learner_retry') }}</button>
                    </form>
                @endif
            @else
                <a class="student-button is-outline" href="{{ $listBack['url'] }}">{{ $listBack['label'] }}</a>
            @endif
            @if ($canRetry)
                <form method="POST" action="{{ route('student.assessments.start', $attempt->quiz_registration_id) }}">
                    @csrf
                    <button class="student-button" type="submit">{{ __('lf.LF_assessment_learner_retry') }}</button>
                </form>
            @endif
        </div>
    </section>

    <section class="lf-exam-review" aria-labelledby="exam-stages-title">
        <h2 id="exam-stages-title" class="student-section-title">{{ __('lf.LF_assessment_composite_tab_stages') }}</h2>
        <ol class="lf-exam-stages">
            @foreach ($stages as $stage)
                @php $isInterview = $stage->interview_due_at !== null; @endphp
                <li @class(['student-card', 'lf-exam-stage', 'is-done' => $stage->status === 'submitted', 'is-running' => $isInterview && $stage->status !== 'submitted'])
                    aria-labelledby="exam-stage-{{ $stage->id }}">
                    <div class="lf-exam-stage__head">
                        <h3 id="exam-stage-{{ $stage->id }}" class="lf-exam-card__title">{{ __('lf.LF_assessment_composite_stage_number', ['number' => $stage->stage_no]) }}: {{ $stage->version->title }}</h3>
                        @if ($visible['score'] && $stage->score !== null)
                            @php
                                // The score of a converted stage is not the quiz's own (2 / 3 → 33,33 / 50): say how it came (ADR-0036 D5.11).
                                $method = $stage->version->score_method ?? 'raw';
                                $scoreTip = $method !== 'raw' && $stage->raw_max_score !== null && (float) $stage->raw_max_score > 0
                                    ? __('lf.LF_assessment_composite_learner_tip_'.$method, ['score' => $trim($stage->raw_score), 'max' => $trim($stage->raw_max_score), 'points' => $trim($stage->max_score)])
                                    : null;
                                $eliminatedTip = (int) $stage->is_eliminated === 1
                                    ? __('lf.LF_assessment_composite_tip_eliminated', ['score' => $trim($stage->version->eliminatory_score)]) : null;
                            @endphp
                            <strong class="lf-exam-stage__score">
                                @if ($scoreTip)
                                    <span class="lf-exam-tip" tabindex="0" data-tooltip="{{ $scoreTip }}" aria-description="{{ $scoreTip }}">{{ $trim($stage->score) }} / {{ $trim($stage->max_score) }}</span>
                                @else
                                    {{ $trim($stage->score) }} / {{ $trim($stage->max_score) }}
                                @endif
                                @if ($eliminatedTip)<span class="lf-exam-stage__eliminated lf-exam-tip is-fail" tabindex="0" data-stage-eliminated data-tooltip="{{ $eliminatedTip }}" aria-description="{{ $eliminatedTip }}">{{ __('lf.LF_assessment_composite_stage_eliminated') }}</span>@endif
                            </strong>
                        @endif
                    </div>
                    @if ($isInterview && $interview)
                        @include('tenant.assessments.partials.interview-stage')
                    @endif
                    <ul class="lf-exam-stage__quizzes">
                        @forelse ($stage->children as $child)
                            <li>
                                <span>{{ $stage->version->items->firstWhere('component_version_id', $child->quiz_version_id)?->title }}</span>
                                @if ($visible['score'] && $child->status === 'graded')
                                    <span>{{ $trim($child->score) }} / {{ $trim($child->max_score) }}</span>
                                @elseif ($child->status !== 'graded')
                                    <span class="lf-exam-state is-pending">{{ __('lf.LF_assessment_learner_waiting_grading') }}</span>
                                @endif
                                <a class="student-text-link" href="{{ route('student.assessments.attempts.result', $child->id) }}">{{ __('lf.LF_assessment_learner_view_result') }}</a>
                            </li>
                        @empty
                            @unless ($isInterview)
                                <li><span class="student-section-copy">{{ __('lf.LF_assessment_composite_learner_not_chosen') }}</span></li>
                            @endunless
                        @endforelse
                    </ul>
                </li>
            @endforeach
        </ol>
    </section>
@endsection
