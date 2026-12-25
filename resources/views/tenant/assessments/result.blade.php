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
    // Over an hour (Luyện tập left open overnight) reads as hours and minutes, not "1342 phút".
    $duration = fn (int $s) => $s >= 3600
        ? __('lf.LF_assessment_learner_duration_hours', ['hours' => intdiv($s, 3600), 'minutes' => intdiv($s % 3600, 60)])
        : __('lf.LF_assessment_learner_duration', ['minutes' => intdiv($s, 60), 'seconds' => $s % 60]);
    // Each question at a glance (rà UI 2026-12-15): only once the answers may be seen, since it tells right from wrong.
    $verdicts = $visible['answers'] ? $questions->countBy('verdict') : collect();
    // The teacher's comments when they may be seen without the answers ("chỉ điểm"); with the answers they sit in the review.
    $comments = $visible['feedback'] && ! $visible['answers']
        ? $questions->filter(fn ($question) => filled($answers->get($question->id)?->feedback)) : collect();
@endphp
    @if ($course)
        <a class="lf-exam-back" href="{{ $course['back'] }}">← {{ $course['back_label'] }}</a>
    @elseif ($composite)
        {{-- A quiz of a stage of a Bài thi tổ hợp (ADR-0036 D5): back to the whole exam. --}}
        <a class="lf-exam-back" href="{{ route('student.assessments.attempts.result', $composite->attempt->id) }}">← {{ $composite->version->title }}</a>
    @else
        <a class="lf-exam-back" href="{{ $listBack['url'] }}">← {{ $listBack['label'] }}</a>
    @endif

    @if (session('success'))
        <div class="student-alert is-success lf-exam-flash" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="student-alert is-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div @class(['lf-exam-result-layout' => $verdicts->isNotEmpty()])>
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
            {{-- Rà UI 2026-12-16: when the score block already says "Chờ chấm" in large type, the badge would repeat it. --}}
            @unless (! $graded && ! $practice && $visible['score'])
                <span @class(['lf-exam-state', 'is-active' => $graded, 'is-waiting' => ! $graded])>
                    {{ $graded ? __('lf.LF_assessment_learner_graded') : __('lf.LF_assessment_learner_waiting_grading') }}
                </span>
            @endunless
        </div>

        @unless ($practice)
        <div class="lf-exam-score">
            @if ($visible['score'] && ! $graded)
                {{-- Rà học viên 2026-12-06: a big "0 / 15" read as the final mark; the mark stays open until graded. Said in
                     words, not a "—" that read as nothing (rà UI 2026-12-16). --}}
                <p class="lf-exam-score__value is-pending" data-exam-score-pending>{{ __('lf.LF_assessment_learner_waiting_grading') }}</p>
                <p class="lf-exam-score__out-of">{{ __('lf.LF_assessment_learner_score_out_of', ['max' => $trim($attempt->max_score)]) }}</p>
                <p class="lf-exam-score__meta">
                    @php
                        $waiting = $answers->where('grading_status', 'pending')->count();
                    @endphp
                    {{ $waiting > 0
                        ? __('lf.LF_assessment_learner_score_provisional_count', ['score' => $trim($attempt->score), 'count' => $waiting])
                        : __('lf.LF_assessment_learner_score_provisional', ['score' => $trim($attempt->score)]) }}
                </p>
            @elseif ($visible['score'])
                {{-- The score left; its rate, labelled, in the room on the right of the same row, not a bare line under it
                     (rà UI 2026-12-17). --}}
                <div class="lf-exam-score__row">
                    {{-- Labelled as the rate beside it is (rà UI 2026-12-17). --}}
                    <div class="lf-exam-score__main">
                        <span class="lf-exam-score__rate-label" data-exam-score-label>{{ __('lf.LF_assessment_result_score') }}</span>
                        <p class="lf-exam-score__value">{{ $trim($attempt->score) }}<span> / {{ $trim($attempt->max_score) }}</span></p>
                    </div>
                    <div class="lf-exam-score__rate" data-exam-score-rate>
                        <span class="lf-exam-score__rate-label">{{ __('lf.LF_assessment_learner_score_rate_label') }}
                            <x-info-tip :text="__('lf.LF_assessment_learner_score_rate_help')" /></span>
                        <strong class="lf-exam-score__rate-value">{{ $trim($attempt->score_percentage) }}%</strong>
                        <span class="lf-exam-score__rate-bar" aria-hidden="true"><span style="width: {{ max(0, min(100, (float) $attempt->score_percentage)) }}%"></span></span>
                    </div>
                </div>
                @php
                    // In a course the Activity's threshold decides (ADR-0032 Amendment 1.1); a standalone exam keeps its own.
                    // A quiz of a stage has no verdict of its own: the Bài thi tổ hợp has.
                    $verdict = $course !== null ? ($course['verdict'] ?? null)
                        : ($attempt->passed !== null && ! $composite ? ['passed' => (bool) $attempt->passed, 'threshold' => $version->pass_score_percentage] : null);
                @endphp
                @if ($verdict !== null)
                    <p class="lf-exam-score__meta">
                        <strong @class(['is-pass' => $verdict['passed'], 'is-fail' => ! $verdict['passed']]) data-exam-verdict="{{ $verdict['passed'] ? 'passed' : 'failed' }}">{{ $verdict['passed'] ? __('lf.LF_assessment_result_passed') : __('lf.LF_assessment_result_failed') }}</strong>
                        ({{ __('lf.LF_assessment_result_pass_mark', ['mark' => $trim($verdict['threshold'])]) }})
                    </p>
                @endif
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
            <div><dt>{{ __('lf.LF_assessment_result_submitted_at') }}</dt><dd>{{ $date($attempt->submitted_at) }}@if (in_array($attempt->submit_reason, ['timeout', 'enrollment_cancelled', 'registration_cancelled'], true)) · {{ __('lf.LF_assessment_result_reason_'.$attempt->submit_reason) }}@endif @if ($assignmentCancelled ?? false) · {{ __('lf.LF_assessment_assignment_cancelled_label') }}@endif</dd></div>
            <div><dt>{{ __('lf.LF_assessment_learner_time_spent') }}</dt><dd>{{ $duration((int) $attempt->time_spent_seconds) }}</dd></div>
        </dl>

        @if ($verdicts->isEmpty())
            @include('tenant.assessments.partials.result-actions')
        @endif
    </section>

    {{-- Each question at a glance (rà UI 2026-12-15): beside the review and kept in view while it scrolls, as on the
         paper; on a small screen under the result card. Only once the answers may be seen. --}}
    @if ($verdicts->isNotEmpty())
        <aside class="lf-exam-result-side" aria-label="{{ __('lf.LF_assessment_learner_jump') }}">
            <div class="student-card lf-exam-summary" data-result-summary>
                <p class="lf-exam-summary__title">{{ __('lf.LF_assessment_learner_jump') }}</p>
                <ul class="lf-exam-summary__counts">
                    {{-- Two columns, right beside wrong; only the number bold, so the boxes stay what the eye goes to. Đúng một
                         phần amber, Chờ chấm a dashed blue box: not yet a result, not to be read as partly right (rà UI 2026-12-15). --}}
                    @foreach (['right', 'wrong', 'partial', 'pending', 'blank'] as $kind)
                        @if ($verdicts->get($kind))
                            <li><span @class(['lf-exam-legend__dot', 'is-right' => $kind === 'right', 'is-pending' => $kind === 'partial', 'is-waiting' => $kind === 'pending', 'is-wrong' => $kind === 'wrong', 'is-blank' => $kind === 'blank']) aria-hidden="true"></span><span>{!! __('lf.LF_assessment_result_summary_'.$kind, ['count' => '<strong>'.(int) $verdicts->get($kind).'</strong>']) !!}</span></li>
                        @endif
                    @endforeach
                </ul>
                <nav class="lf-exam-nav lf-exam-nav--result">
                    @foreach ($questions as $question)
                        <a href="#result-q-{{ $question->id }}" @class([
                            'lf-exam-nav__item',
                            'is-right' => $question->verdict === 'right',
                            'is-pending' => $question->verdict === 'partial',
                            'is-waiting' => $question->verdict === 'pending',
                            'is-wrong' => $question->verdict === 'wrong',
                        ]) data-result-nav="{{ $question->id }}" title="{{ __('lf.LF_assessment_learner_nav_'.$question->verdict, ['number' => $question->number]) }}">{{ $question->number }}</a>
                    @endforeach
                </nav>
                @include('tenant.assessments.partials.result-actions', ['side' => true])
            </div>
        </aside>
    @endif

    @if ($visible['answers'])
        <section class="lf-exam-review" aria-labelledby="exam-review-title">
            {{-- The heading and its colour key as one block: the review's 16px gap only between it and the cards (rà UI 2026-12-15). --}}
            <div class="lf-exam-review__head">
                <h2 id="exam-review-title" class="student-section-title">{{ __('lf.LF_assessment_learner_review') }}</h2>
                {{-- The colour key only means something when a question shows choices to colour. --}}
                @if ($questions->contains(fn ($question) => $question->options !== []))
                    <p class="student-section-copy">{{ __('lf.LF_assessment_learner_review_help') }}</p>
                @endif
            </div>

            @foreach ($questions as $question)
                @include('tenant.assessments.partials.passage-and-section', ['showTranscript' => $visible['answers']])
                @php
                    $lastSection = $question->section_key;
                    $lastPassage = $question->passage_id;
                    // The last question of its passage closes the passage's block.
                    $groupEnds = $question->passage_id && $questions->values()->get($loop->index + 1)?->passage_id !== $question->passage_id;
                    $answer = $answers->get($question->id);
                    $chosen = collect(json_decode((string) ($answer?->selected_option_keys ?? '[]'), true) ?: [])->map(fn ($k) => (int) $k);
                    $right = collect($question->correct['option_keys'] ?? [])->map(fn ($k) => (int) $k);
                    $pending = $answer?->grading_status === 'pending';
                    // Đúng một phần (ADR-0036 D9): some of the points, derived from the score.
                    $partial = ! $pending && ! $question->manual && $answer && (float) $answer->score > 0 && ! $answer->is_correct;
                    // Nothing given: "Chưa trả lời", grey, neither graded nor wrong (rà UI 2026-12-15).
                    $blank = $question->verdict === 'blank';
                @endphp
                <article class="student-card lf-exam-question" id="result-q-{{ $question->id }}" aria-labelledby="review-{{ $question->id }}">
                    <header class="lf-exam-question__head">
                        <h3 id="review-{{ $question->id }}" class="lf-exam-question__number">{{ __('lf.LF_assessment_quiz_question_number', ['number' => $question->number]) }}</h3>
                        <span @class([
                            'lf-exam-state',
                            // Chờ chấm as in the question list beside: no result yet, not amber like Đúng một phần (rà UI 2026-12-15).
                            'is-pending' => $partial,
                            'is-waiting' => $pending,
                            'is-active' => ! $blank && ! $pending && $answer && ($question->manual ? true : (bool) $answer->is_correct),
                            'is-wrong' => ! $blank && ! $pending && ! $question->manual && ! ($answer?->is_correct) && ! $partial,
                        ])
                              @if ($partial) title="{{ __('lf.LF_assessment_result_partial') }}" @endif>
                            {{-- The verdict in words, then the points with their unit: a bare "0,3 / 0,3" said nothing on its own
                                 (rà UI 2026-12-16). Luyện tập shows no points (ADR-0036 Amendment 1.25). --}}
                            @if ($blank)
                                {{ __('lf.LF_assessment_result_part_blank') }}@unless ($practice) <span class="lf-exam-state__points">{{ __('lf.LF_assessment_result_points', ['score' => $trim($answer?->score ?? 0), 'max' => $trim($question->points)]) }}</span>@endunless
                            @elseif ($pending)
                                {{ __('lf.LF_assessment_learner_waiting_grading') }}@unless ($practice) <span class="lf-exam-state__points">{{ __('lf.LF_assessment_quiz_points_value', ['points' => $trim($question->points)]) }}</span>@endunless
                            @else
                                {{ __($question->manual ? 'lf.LF_assessment_learner_graded' : ($answer?->is_correct ? 'lf.LF_assessment_learner_check_right' : ($partial ? 'lf.LF_assessment_result_partial' : 'lf.LF_assessment_learner_check_wrong'))) }}@unless ($practice) <span class="lf-exam-state__points">{{ __('lf.LF_assessment_result_points', ['score' => $trim($answer?->score ?? 0), 'max' => $trim($question->points)]) }}</span>@endunless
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
                @if ($groupEnds)
                    </div>
                @endif
            @endforeach
        </section>
    @elseif ($comments->isNotEmpty())
        {{-- "Chỉ điểm" holds back the answers and the points of each question, not what the teacher wrote: the questions
             commented on, with their comments only (points by criterion would tell a question's score, ADR-0026 D6). --}}
        <section class="lf-exam-review" aria-labelledby="exam-comments-title" data-result-comments>
            <div class="lf-exam-review__head">
                <h2 id="exam-comments-title" class="student-section-title">{{ __('lf.LF_assessment_learner_teacher_feedback') }}</h2>
            </div>
            @foreach ($comments as $question)
                <article class="student-card lf-exam-question" aria-labelledby="comment-{{ $question->id }}">
                    <header class="lf-exam-question__head">
                        <h3 id="comment-{{ $question->id }}" class="lf-exam-question__number">{{ __('lf.LF_assessment_quiz_question_number', ['number' => $question->number]) }}</h3>
                    </header>
                    <div class="lf-exam-text lf-exam-question__prompt">{{ \App\Services\Assessment\AssessmentMarkup::prompt($question->prompt, $question->format, $question->type, \App\Services\Assessment\AssessmentMarkup::figures($question->media, $mediaUrls)) }}</div>
                    <div class="lf-exam-feedback">
                        <p class="lf-exam-text">{{ $answers->get($question->id)->feedback }}</p>
                    </div>
                </article>
            @endforeach
        </section>
    @endif
    </div>
@endsection
