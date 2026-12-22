@extends('layouts.tenant')

@section('title', $version->title.' | '.($tenant?->name ?? __('lf.LF_common_brand_student_name')))

{{-- A course exam belongs to "Khóa học của tôi", not to the "Bài đánh giá" menu (ADR-0032 D4, Amendment 1.3). --}}
@if ($course)
    @section('student_course_context', '1')
@endif

{{-- As on the take page: no floating button over the stages and their clock (2026-12-22). --}}
@section('student_focus', '1')

@section('content')
@php
    $trim = \App\Support\ScoreNumber::format(...);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
    // The chặng Nói hẹn giờ is outside the clock (ADR-0038 D1): the last timed stage ends the timed part.
    $lastTimedId = (int) $stages->whereNull('interview_due_at')->last()?->id;
    $hasInterview = $stages->whereNotNull('interview_due_at')->isNotEmpty();
@endphp
<a class="lf-exam-back" href="{{ $course['back'] ?? $listBack['url'] }}">← {{ $course['back_label'] ?? $listBack['label'] }}</a>

{{-- Bài thi tổ hợp (ADR-0036 D5): stages one after the other, each on its own clock. --}}
<div class="lf-exam-composite" data-exam-composite data-remaining="{{ $remainingSeconds ?? '' }}" data-total="{{ $totalSeconds ?? '' }}"
     data-grace="{{ $breakStage ? 0 : (int) config('assessment.deadline_grace_seconds', 30) }}" @if ($breakStage) data-break @endif>
    <header class="lf-exam-take__head">
        <div>
            <p class="student-eyebrow">{{ __('lf.LF_assessment_composite') }} · {{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}</p>
            <h1>{{ $version->title }}</h1>
            <p class="student-section-copy">
                {{ trans_choice('lf.LF_assessment_composite_stage_count', $stages->count(), ['count' => $stages->count()]) }}
                · {{ __('lf.LF_assessment_learner_fact_minutes', ['minutes' => $version->duration_minutes]) }}
                · {{ __('lf.LF_assessment_learner_fact_points', ['points' => $trim($version->total_points)]) }}
            </p>
            <p class="student-section-copy">{{ __('lf.LF_assessment_composite_learner_help') }}</p>
        </div>
    </header>

    @if (session('success'))
        <div class="student-alert is-success" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="student-alert is-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <ol class="lf-exam-stages">
        @foreach ($stages as $stage)
            @php
                $elective = $stage->version->choose_count !== null;
                $isRunning = $stage->status === 'in_progress';
                $isNext = $breakStage && (int) $breakStage->id === (int) $stage->id;
                $isInterview = $stage->interview_due_at !== null;
                $isLast = (int) $stage->id === $lastTimedId;
            @endphp
            <li @class(['student-card', 'lf-exam-stage', 'is-running' => $isRunning || $isNext, 'is-done' => $stage->status === 'submitted'])
                aria-labelledby="exam-stage-{{ $stage->id }}" @if ($isRunning || $isNext) aria-current="step" @endif>
                <div class="lf-exam-stage__head">
                    <div>
                        <h2 id="exam-stage-{{ $stage->id }}" class="lf-exam-card__title">{{ __('lf.LF_assessment_composite_stage_number', ['number' => $stage->stage_no]) }}: {{ $stage->version->title }}</h2>
                        <ul class="lf-exam-facts">
                            @if ($isInterview)
                                <li>{{ __('lf.LF_assessment_composite_stage_type_interview') }}</li>
                            @endif
                            <li>{{ __('lf.LF_assessment_learner_fact_minutes', ['minutes' => $stage->version->duration_minutes]) }}</li>
                            <li>{{ __('lf.LF_assessment_learner_fact_points', ['points' => $trim($stage->max_score)]) }}</li>
                            @if ($elective)
                                <li>{{ __('lf.LF_assessment_composite_learner_choose_rule', ['choose' => $stage->version->choose_count, 'count' => $stage->version->items->count()]) }}</li>
                            @endif
                        </ul>
                    </div>
                    @if ($isRunning || $isNext)
                        <div class="lf-exam-stage__clock">
                            @if ($isNext)
                                <p class="student-eyebrow">{{ __('lf.LF_assessment_composite_learner_break') }}</p>
                            @endif
                            <p class="lf-exam-timer" data-exam-timer data-low-label="{{ __('lf.LF_assessment_learner_time_low') }}" role="timer" aria-live="off">{{ sprintf('%02d:%02d', intdiv((int) $remainingSeconds, 60), (int) $remainingSeconds % 60) }}</p>
                            <p class="student-section-copy" data-exam-time-up hidden>{{ $isNext ? __('lf.LF_assessment_composite_learner_break_over') : __('lf.LF_assessment_composite_learner_time_up') }}</p>
                        </div>
                    @else
                        <span @class(['lf-exam-state', 'is-active' => $stage->status === 'submitted', 'is-pending' => $stage->status === 'pending'])>
                            {{ __('lf.LF_assessment_composite_stage_status_'.$stage->status) }}
                        </span>
                    @endif
                </div>

                @if ($isInterview && $interview)
                    @include('tenant.assessments.partials.interview-stage')
                @elseif ($isNext)
                    {{-- Giờ nghỉ (ADR-0036 D5.9): the clock above counts down the break; the stage may be started early. --}}
                    <p class="student-section-copy">{{ __('lf.LF_assessment_composite_learner_break_help') }}</p>
                    <form method="POST" action="{{ route('student.assessments.attempts.stages.enter', [$attempt->id, $stage->id]) }}"
                          class="lf-exam-stage__submit" data-confirm="{{ __('lf.LF_assessment_composite_learner_enter_next_confirm') }}">
                        @csrf
                        <button class="student-button" type="submit">{{ __('lf.LF_assessment_composite_learner_enter_next') }}</button>
                    </form>
                @elseif ($isRunning)
                    @if ($elective && $stage->children->isEmpty())
                        <form method="POST" action="{{ route('student.assessments.attempts.stages.choose', [$attempt->id, $stage->id]) }}"
                              class="lf-exam-stage__choose" data-choose="{{ $stage->version->choose_count }}"
                              data-confirm="{{ trans_choice('lf.LF_assessment_composite_learner_choose_confirm', (int) $stage->version->choose_count, ['count' => (int) $stage->version->choose_count]) }}">
                            @csrf
                            <p class="student-section-copy">{{ __('lf.LF_assessment_composite_learner_choose_help', ['choose' => $stage->version->choose_count]) }}</p>
                            <div class="lf-exam-stage__options">
                                @foreach ($stage->version->items as $item)
                                    <label class="lf-exam-stage__option cursor-interaction">
                                        <input type="checkbox" name="quiz_ids[]" value="{{ $item->component_quiz_id }}">
                                        <span>
                                            <strong>{{ $item->title }}</strong>
                                            <span class="student-section-copy">{{ __('lf.LF_assessment_learner_fact_questions', ['count' => (int) $item->question_count]) }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <button class="student-button" type="submit" disabled>{{ __('lf.LF_assessment_composite_learner_choose', ['choose' => $stage->version->choose_count]) }}</button>
                        </form>
                    @else
                        <ul class="lf-exam-stage__quizzes">
                            @foreach ($stage->children as $child)
                                @php $title = $stage->version->items->firstWhere('component_version_id', $child->quiz_version_id)?->title; @endphp
                                <li>
                                    <span>{{ $title }}</span>
                                    @if ($child->status === 'in_progress')
                                        <a class="student-button" href="{{ route('student.assessments.attempts.show', $child->id) }}">{{ __('lf.LF_assessment_composite_learner_take') }}</a>
                                    @else
                                        <span class="lf-exam-state is-active">{{ __('lf.LF_assessment_composite_learner_quiz_done') }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form method="POST" action="{{ route('student.assessments.attempts.stages.submit', [$attempt->id, $stage->id]) }}"
                          class="lf-exam-stage__submit" data-confirm="{{ $isLast ? __($hasInterview ? 'lf.LF_assessment_composite_learner_submit_timed_confirm' : 'lf.LF_assessment_composite_learner_submit_last_confirm') : __('lf.LF_assessment_composite_learner_submit_confirm') }}">
                        @csrf
                        <button class="student-button is-outline" type="submit">{{ $isLast && ! $hasInterview ? __('lf.LF_assessment_composite_learner_submit_last') : __('lf.LF_assessment_composite_learner_submit') }}</button>
                        <p class="student-section-copy">{{ __('lf.LF_assessment_composite_learner_submit_help') }}</p>
                    </form>
                @elseif ($stage->status === 'submitted')
                    <p class="student-section-copy">
                        {{ __('lf.LF_assessment_composite_learner_ended_at', ['time' => $date($stage->submitted_at)]) }}@if (in_array($stage->submit_reason, ['timeout', 'registration_cancelled'], true)) · {{ __('lf.LF_assessment_result_reason_'.$stage->submit_reason) }}@endif
                    </p>
                @endif
            </li>
        @endforeach
    </ol>

    {{-- Chọn đề and Nộp chặng cannot be undone: the page asks first (same dialog as the paper). --}}
    <dialog class="lf-exam-dialog" data-exam-confirm aria-labelledby="exam-composite-confirm-title">
        <h2 id="exam-composite-confirm-title" data-exam-confirm-title></h2>
        <p data-exam-confirm-message></p>
        <div class="lf-exam-dialog__actions">
            <button type="button" class="student-button is-outline" data-exam-confirm-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
            <button type="button" class="student-button" data-exam-confirm-accept></button>
        </div>
    </dialog>
</div>
@endsection
