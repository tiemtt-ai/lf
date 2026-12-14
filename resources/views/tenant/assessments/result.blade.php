@extends('layouts.tenant')

@section('title', __('lf.LF_assessment_learner_result_title').' | '.$version->title)

{{-- A course quiz belongs to "Khóa học của tôi", not to the "Bài đánh giá" menu (ADR-0032 D4); so does a stage of a
     course exam (Amendment 1.3). --}}
@if ($course || ($composite && $composite->attempt->enrollment_id))
    @section('student_course_context', '1')
@endif

@section('content')
@php
    $trim = \App\Support\ScoreNumber::format(...);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
    $lastSection = null;
    $lastPassage = null;
    $graded = $attempt->status === 'graded';
    // Luyện tập shows no score (ADR-0036 Amendment 1.25): each question says right or wrong instead.
    $practice = $version->assessment_type === 'practice';
@endphp
    @if ($course)
        <a class="lf-exam-back" href="{{ $course['back'] }}">← {{ $course['back_label'] }}</a>
    @elseif ($composite)
        {{-- A quiz of a stage of a Bài thi tổ hợp (ADR-0036 D5): back to the whole exam. --}}
        <a class="lf-exam-back" href="{{ route('student.assessments.attempts.result', $composite->attempt->id) }}">← {{ $composite->version->title }}</a>
    @else
        <a class="lf-exam-back" href="{{ route('student.assessments.mine') }}">← {{ __('lf.LF_assessment_learner_tab_mine') }}</a>
    @endif

    @if (session('success'))
        <div class="student-alert is-success" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="student-alert is-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="student-card lf-exam-result" aria-labelledby="exam-result-title">
        <div class="lf-exam-result__head">
            <div>
                <p class="student-eyebrow">
                    @if ($composite)
                        {{ __('lf.LF_assessment_composite_stage_number', ['number' => $composite->stage->stage_no]) }}: {{ $composite->stage->title }} · {{ $composite->version->title }}
                    @else
                        {{ __('lf.LF_assessment_learner_result_title') }} · {{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}
                    @endif
                </p>
                <h1 id="exam-result-title">{{ $version->title }}</h1>
            </div>
            <span @class(['lf-exam-state', 'is-active' => $graded, 'is-pending' => ! $graded])>
                {{ $graded ? __('lf.LF_assessment_learner_graded') : __('lf.LF_assessment_learner_waiting_grading') }}
            </span>
        </div>

        @unless ($practice)
        <div class="lf-exam-score">
            @if ($visible['score'] && ! $graded)
                {{-- Rà học viên 2026-12-06: a big "0 / 15" read as the final mark; the mark stays open until graded. --}}
                <p class="lf-exam-score__value" data-exam-score-pending>—<span> / {{ $trim($attempt->max_score) }}</span></p>
                <p class="lf-exam-score__meta">
                    @php
                        $waiting = $answers->where('grading_status', 'pending')->count();
                    @endphp
                    {{ $waiting > 0
                        ? __('lf.LF_assessment_learner_score_provisional_count', ['score' => $trim($attempt->score), 'count' => $waiting])
                        : __('lf.LF_assessment_learner_score_provisional', ['score' => $trim($attempt->score)]) }}
                </p>
            @elseif ($visible['score'])
                <p class="lf-exam-score__value">{{ $trim($attempt->score) }}<span> / {{ $trim($attempt->max_score) }}</span></p>
                <p class="lf-exam-score__meta">
                    {{ $trim($attempt->score_percentage) }}%
                    @php
                        // In a course the Activity's threshold decides (ADR-0032 Amendment 1.1); a standalone exam keeps its own.
                        // A quiz of a stage has no verdict of its own: the Bài thi tổ hợp has.
                        $verdict = $course !== null ? ($course['verdict'] ?? null)
                            : ($attempt->passed !== null && ! $composite ? ['passed' => (bool) $attempt->passed, 'threshold' => $version->pass_score_percentage] : null);
                    @endphp
                    @if ($verdict !== null)
                        · <strong @class(['is-pass' => $verdict['passed'], 'is-fail' => ! $verdict['passed']]) data-exam-verdict="{{ $verdict['passed'] ? 'passed' : 'failed' }}">{{ $verdict['passed'] ? __('lf.LF_assessment_result_passed') : __('lf.LF_assessment_result_failed') }}</strong>
                        ({{ __('lf.LF_assessment_result_pass_mark', ['mark' => $trim($verdict['threshold'])]) }})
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
        @endunless

        <dl class="tenant-detail-grid lf-exam-result__facts">
            <div><dt>{{ __('lf.LF_assessment_result_started_at') }}</dt><dd>{{ $date($attempt->started_at) }}</dd></div>
            <div><dt>{{ __('lf.LF_assessment_result_submitted_at') }}</dt><dd>{{ $date($attempt->submitted_at) }}@if (in_array($attempt->submit_reason, ['timeout', 'enrollment_cancelled', 'registration_cancelled'], true)) · {{ __('lf.LF_assessment_result_reason_'.$attempt->submit_reason) }}@endif@if ($assignmentCancelled ?? false) · {{ __('lf.LF_assessment_assignment_cancelled_label') }}@endif</dd></div>
            <div><dt>{{ __('lf.LF_assessment_learner_time_spent') }}</dt><dd>{{ __('lf.LF_assessment_learner_duration', ['minutes' => intdiv((int) $attempt->time_spent_seconds, 60), 'seconds' => (int) $attempt->time_spent_seconds % 60]) }}</dd></div>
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
                <a class="student-button is-outline" href="{{ route('student.assessments.mine') }}">{{ __('lf.LF_assessment_learner_tab_mine') }}</a>
            @endif
            @if ($canRetry)
                <form method="POST" action="{{ route('student.assessments.start', $attempt->quiz_registration_id) }}">
                    @csrf
                    <button class="student-button" type="submit">{{ __('lf.LF_assessment_learner_retry') }}</button>
                </form>
            @endif
        </div>
    </section>

    @if ($visible['answers'])
        <section class="lf-exam-review" aria-labelledby="exam-review-title">
            <h2 id="exam-review-title" class="student-section-title">{{ __('lf.LF_assessment_learner_review') }}</h2>
            {{-- The colour key only means something when a question shows choices to colour. --}}
            @if ($questions->contains(fn ($question) => $question->options !== []))
                <p class="student-section-copy">{{ __('lf.LF_assessment_learner_review_help') }}</p>
            @endif

            @foreach ($questions as $question)
                @include('tenant.assessments.partials.passage-and-section', ['showTranscript' => $visible['answers']])
                @php
                    $lastSection = $question->section_key;
                    $lastPassage = $question->passage_id;
                    $answer = $answers->get($question->id);
                    $chosen = collect(json_decode((string) ($answer?->selected_option_keys ?? '[]'), true) ?: [])->map(fn ($k) => (int) $k);
                    $right = collect($question->correct['option_keys'] ?? [])->map(fn ($k) => (int) $k);
                    $pending = $answer?->grading_status === 'pending';
                    // Đúng một phần (ADR-0036 D9): some of the points, derived from the score.
                    $partial = ! $pending && ! $question->manual && $answer && (float) $answer->score > 0 && ! $answer->is_correct;
                @endphp
                <article class="student-card lf-exam-question" aria-labelledby="review-{{ $question->id }}">
                    <header class="lf-exam-question__head">
                        <h3 id="review-{{ $question->id }}" class="lf-exam-question__number">{{ __('lf.LF_assessment_quiz_question_number', ['number' => $question->number]) }}</h3>
                        <span @class([
                            'lf-exam-state',
                            'is-pending' => $pending || $partial,
                            'is-active' => ! $pending && $answer && ($question->manual ? true : (bool) $answer->is_correct),
                            'is-wrong' => ! $pending && ! $question->manual && ! ($answer?->is_correct) && ! $partial,
                        ])
                              @if ($partial) title="{{ __('lf.LF_assessment_result_partial') }}" @endif>
                            @if ($pending)
                                {{ __('lf.LF_assessment_learner_waiting_grading') }}@unless ($practice) · {{ $trim($question->points) }}@endunless
                            @elseif ($practice)
                                {{ __($question->manual ? 'lf.LF_assessment_learner_graded' : ($answer?->is_correct ? 'lf.LF_assessment_learner_check_right' : ($partial ? 'lf.LF_assessment_result_partial' : 'lf.LF_assessment_learner_check_wrong'))) }}
                            @else
                                {{ $trim($answer?->score ?? 0) }} / {{ $trim($question->points) }}
                            @endif
                        </span>
                    </header>
                    <div class="lf-exam-text lf-exam-question__prompt">{{ \App\Services\Assessment\AssessmentMarkup::prompt($question->prompt, $question->format, $question->type, \App\Services\Assessment\AssessmentMarkup::figures($question->media, $mediaUrls)) }}</div>
                    @foreach (\App\Services\Assessment\AssessmentMarkup::unplaced($question->media, $question->prompt, $question->format) as $media)
                        @include('tenant.assessments.partials.media', ['media' => $media, 'url' => $mediaUrls[$media['media_file_id']] ?? null])
                    @endforeach

                    @include('tenant.assessments.partials.answer-review')

                    @if ($question->rubric && $answer && $rubricScores->has($answer->id))
                        @php $criterionScores = $rubricScores->get($answer->id); @endphp
                        <div class="lf-exam-rubric">
                            <p class="lf-exam-answer__label">{{ __('lf.LF_assessment_learner_rubric', ['title' => $question->rubric['title']]) }}</p>
                            <ul class="lf-exam-rubric__list">
                                @foreach ($question->rubric['items'] as $item)
                                    <li>
                                        <span>{{ $item['title'] }}</span>
                                        @unless ($practice)<strong>{{ $trim($criterionScores[$item['key']] ?? 0) }} / {{ $trim($item['max_points']) }}</strong>@endunless
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if ($visible['feedback'] && filled($answer?->feedback))
                        <div class="lf-exam-feedback">
                            <p class="lf-exam-answer__label">{{ __('lf.LF_assessment_learner_teacher_feedback') }}</p>
                            <p class="lf-exam-text">{{ $answer->feedback }}</p>
                        </div>
                    @endif
                    @include('tenant.assessments.partials.answer-explain')
                </article>
            @endforeach
        </section>
    @endif
@endsection
