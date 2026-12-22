@extends('layouts.backend')

@section('title', __('lf.LF_assessment_result_detail'))
@section('page_title', __('lf.LF_assessment_result_detail'))

@section('page_title_hidden', '1')

@section('page_back')
    @if (! $mayRead)
        <x-page-back-link :href="route(str_replace('.results', '.interviews', $routePrefix).'.index')" :label="__('lf.LF_navigation_menu_assessment_interviews')" />
    @else
    <x-page-back-link :href="route($routePrefix.'.index', $attempt->grading_status === 'pending' ? ['tab' => 'pending'] : [])" :label="__('lf.LF_navigation_menu_assessment_results')" />
    @endif
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js', 'resources/js/assessment-markup.js', 'resources/js/assessment-grading.js'])
@endsection

@section('content')
@php
    $trim = \App\Support\ScoreNumber::format(...);
    // A number input takes a dot whatever the language.
    $input = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
    $multiSection = $sections->count() > 1;
    $lastSection = null;
    $lastPassage = null;
    $pendingAnswers = $answers->where('grading_status', 'pending')->count();
    // "còn N câu" leads to the first of them in the order of the paper (rà UI 2026-12-03).
    $firstPending = $questions->map(fn ($question) => $answers->get($question->id))->first(fn ($answer) => $answer?->grading_status === 'pending');
    // Thôi chấm lets go of one's own hold; Gỡ người chấm, someone else's, asks first.
    $releasesOther = $holder && (int) $holder->user_id !== (int) auth()->id();
@endphp
<div id="assessment-result-page" class="lf-admin-ui lf-admin-ui--list" data-assessment-section="results" data-assessment-attempt="{{ $attempt->id }}"
     data-ui-dialog-form-scope data-msg-grade-error="{{ __('lf.LF_assessment_result_grade_error') }}"
     data-msg-session-expired="{{ __('lf.LF_course_template_session_expired') }}">
    <x-ui-list-toasts />

    @if ($errors->any())
        <div class="admin-alert admin-alert-danger" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-ui-list-head :title="$attempt->student_name.' · '.$version->title" :text="__('lf.LF_assessment_result_detail_help')" />
    @if ($composite)
        {{-- A quiz of a stage of a Bài thi tổ hợp (ADR-0036 D5): graded as any attempt; the exam adds it up. --}}
        <p class="ui-quiz-notice ui-result-composite" role="status" data-result-composite>
            <x-backend-icon name="info" class="ui-icon" />
            <span>
                {{ __('lf.LF_assessment_composite_result_in', ['exam' => $composite->version->title, 'number' => $composite->stage->stage_no]) }}
                @if ($mayRead) · <a href="{{ route($routePrefix.'.show', $composite->attempt->id) }}">{{ __('lf.LF_assessment_composite_result_open') }}</a>@endif
            </span>
        </p>
    @endif

    <section class="mk-section ui-result-summary-section" aria-labelledby="assessment-result-summary-title">
        <div class="ui-summary-head">
            <div>
                <h2 id="assessment-result-summary-title">{{ __('lf.LF_assessment_result_summary') }}</h2>
                <p class="ui-caption">{{ __('lf.LF_assessment_quiz_version_number', ['number' => $version->version_no]) }} · {{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}</p>
                @if (($version->draw_rules ?? null) !== null)
                    {{-- Bốc câu mỗi lượt (ADR-0039 D5.2): the questions below are this attempt's own set. --}}
                    <p class="ui-caption" data-draw-paper-note>{{ __('lf.LF_assessment_draw_paper_note', ['version' => $version->version_no]) }}</p>
                @endif
            </div>
            <div class="mk-table-top__actions">
                @if ($attempt->status === 'in_progress')
                    <span class="ui-status ui-status--draft">{{ __('lf.LF_assessment_result_status_in_progress') }}</span>
                @else
                    @if ($firstPending)
                        <a class="ui-status ui-status--inactive ui-status--link" href="#answer-{{ $firstPending->id }}" data-result-first-pending>
                            {{ __('lf.LF_assessment_result_grading_'.$attempt->grading_status) }}
                            · {{ trans_choice('lf.LF_assessment_result_pending_count', $pendingAnswers, ['count' => $pendingAnswers]) }}
                        </a>
                    @else
                        <span @class(['ui-status', 'ui-status--inactive' => $attempt->grading_status === 'pending', 'ui-status--active' => $attempt->grading_status !== 'pending'])>
                            {{ __('lf.LF_assessment_result_grading_'.$attempt->grading_status) }}
                        </span>
                    @endif
                @endif
                @if ($canClaim)
                    <form method="POST" action="{{ route($routePrefix.'.claim', $attempt->id) }}" class="ui-inline-form">
                        @csrf
                        <button type="submit" class="ui-button ui-button--primary cursor-interaction">
                            <x-backend-icon name="clipboard-check" class="ui-icon" />
                            {{ __('lf.LF_assessment_grader_claim') }}
                        </button>
                    </form>
                @endif
                @if ($canRelease)
                    <form method="POST" action="{{ route($routePrefix.'.release', $attempt->id) }}" class="ui-inline-form"
                          @if ($releasesOther)
                              data-lf-confirm="{{ __('lf.LF_assessment_grader_unassign_confirm', ['name' => $holder->name]) }}"
                              data-lf-confirm-title="{{ __('lf.LF_assessment_grader_unassign') }}" data-lf-confirm-label="{{ __('lf.LF_assessment_grader_unassign') }}"
                              data-lf-confirm-tone="danger"
                          @endif>
                        @csrf
                        <button type="submit" class="ui-button ui-button--outline cursor-interaction">{{ __($releasesOther ? 'lf.LF_assessment_grader_unassign' : 'lf.LF_assessment_grader_release') }}</button>
                    </form>
                @endif
                @if ($nextPending)
                    <a class="ui-button ui-button--outline cursor-interaction" href="{{ route($routePrefix.'.show', $nextPending) }}" data-result-next-pending>
                        {{ __('lf.LF_assessment_result_next_pending') }}
                        <x-backend-icon name="arrow-right" class="ui-icon" />
                    </a>
                @endif
            </div>
        </div>
        @unless ($canGrade)
            <div class="ui-quiz-notice" role="status">
                <x-backend-icon name="lock" class="ui-icon" />
                {{-- Held by someone else, or a teacher without `assessment.grading` reading an attempt nobody holds (ADR-0033 D3). --}}
                {{ $activeHolder ? __('lf.LF_assessment_grader_view_only', ['name' => $activeHolder->name]) : __('lf.LF_assessment_grader_view_only_no_permission') }}
            </div>
        @endunless
        <dl class="ui-summary ui-quiz-summary ui-result-summary">
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_registration_student') }}</dt>
                <dd>{{ $attempt->student_name }} <span class="ui-caption ui-framework-description" title="{{ $attempt->student_email }}">{{ $attempt->student_email }}</span></dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_result_score') }}</dt>
                <dd>
                    @if ($attempt->score !== null)
                        <span class="ui-result-summary__score">{{ $trim($attempt->score) }} / {{ $trim($attempt->max_score) }}</span>
                        <span class="ui-caption ui-framework-description">
                            @if ($attempt->passed !== null)
                                {{ $attempt->passed ? __('lf.LF_assessment_result_passed') : __('lf.LF_assessment_result_failed') }}
                                ({{ __('lf.LF_assessment_result_pass_mark', ['mark' => $trim($version->pass_score_percentage)]) }})
                            @elseif ($attempt->status !== 'graded')
                                {{ __('lf.LF_assessment_result_score_provisional') }}
                            @endif
                        </span>
                    @else
                        —
                    @endif
                </dd>
            </div>
            @if ($attempt->score !== null)
                {{-- The rate as an item of its own, labelled, as on the learner's result page (rà UI 2026-12-17). --}}
                <div class="ui-summary__item" data-result-rate>
                    <dt class="ui-field__label--tip">{{ __('lf.LF_assessment_learner_score_rate_label') }} <x-info-tip :text="__('lf.LF_assessment_learner_score_rate_help')" /></dt>
                    <dd><span class="ui-result-summary__score">{{ $trim($attempt->score_percentage) }}%</span></dd>
                </div>
            @endif
            @if ($attempt->grade_label !== null)
                {{-- Xếp loại (ADR-0036 Amendment 1.22, D9.8): the label the graded total reached. --}}
                <div class="ui-summary__item">
                    <dt>{{ __('lf.LF_assessment_grade_label') }}</dt>
                    <dd>
                        <span class="ui-grade-label" data-result-grade>{{ $attempt->grade_label }}</span>
                        @include('assessments.quizzes.partials.grade-scale-view', ['gradeScale' => $version->grade_scale ?? null, 'gradeKey' => 'attempt-'.$attempt->id,
                            'gradeVersion' => $version->version_no ?? null, 'gradeTotal' => $version->total_points ?? null, 'gradeCurrent' => $attempt->grade_label])
                    </dd>
                </div>
            @endif
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_grader_column') }}</dt>
                <dd>
                    @if ($holder)
                        {{ (int) $holder->user_id === (int) auth()->id() ? __('lf.LF_assessment_grader_you') : $holder->name }}
                        <span class="ui-caption ui-framework-description">
                            @if ($holder->status === 'completed')
                                {{ __('lf.LF_assessment_grader_completed') }}
                            @elseif ($holder->assignment_type === 'claimed')
                                {{ __('lf.LF_assessment_grader_claimed_at', ['date' => $date($holder->created_at)]) }}
                            @else
                                {{ __('lf.LF_assessment_grader_assigned_by', ['name' => $holder->assigned_by_name, 'date' => $date($holder->created_at)]) }}
                            @endif
                        </span>
                    @else
                        {{ $attempt->status !== 'in_progress' && $attempt->grading_status === 'pending' ? __('lf.LF_assessment_grader_unassigned') : '—' }}
                    @endif
                </dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_result_started_at') }}</dt>
                <dd>{{ $date($attempt->started_at) }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_result_submitted_at') }}</dt>
                <dd>
                    {{ $date($attempt->submitted_at) }}
                    @if ($late)
                        <span class="ui-caption ui-asm-late">{{ __('lf.LF_assessment_assignment_late') }}</span>
                    @endif
                    @if ($assignmentCancelled ?? false)
                        <span class="ui-caption ui-asm-late">{{ __('lf.LF_assessment_assignment_cancelled_label') }}</span>
                    @endif
                    @if ($attempt->submit_reason)
                        <span class="ui-caption ui-framework-description">
                            {{ __('lf.LF_assessment_result_reason_'.$attempt->submit_reason) }}
                            @if ($attempt->time_spent_seconds !== null) · {{ __('lf.LF_assessment_result_time_spent', ['minutes' => intdiv((int) $attempt->time_spent_seconds, 60), 'seconds' => (int) $attempt->time_spent_seconds % 60]) }} @endif
                        </span>
                    @endif
                </dd>
            </div>
            @if ($version->assessment_type === 'exam')
                @include('assessments.results.partials.leaves', ['leaves' => $leaves])
            @endif
        </dl>
    </section>

    <section class="mk-section ui-result-questions" aria-labelledby="assessment-result-answers-title">
        <div class="ui-summary-head">
            <div>
                {{-- The colour key, in a tip by the heading as the other pages explain a section (rà Kiểm tra 2026-12-09); only
                     when a question shows choices to colour. --}}
                <h2 id="assessment-result-answers-title" class="ui-passage-section-title ui-field__label--tip">
                    <span>{{ __('lf.LF_assessment_result_answers') }}</span>
                    @if ($questions->contains(fn ($question) => (json_decode((string) $question->options_snapshot, true) ?: []) !== []))
                        <x-info-tip :text="__('lf.LF_assessment_result_answers_help')" />
                    @endif
                </h2>
            </div>
        </div>

        @foreach ($questions as $question)
            @php
                $snapshot = json_decode((string) $question->question_snapshot, true) ?: [];
                $options = collect(json_decode((string) $question->options_snapshot, true) ?: []);
                $correct = json_decode((string) $question->correct_answer_snapshot, true) ?: [];
                $answer = $answers->get($question->id);
                $chosen = collect(json_decode((string) ($answer?->selected_option_keys ?? '[]'), true) ?: [])->map(fn ($k) => (int) $k);
                $correctKeys = collect($correct['option_keys'] ?? [])->map(fn ($k) => (int) $k);
                $manual = (bool) $question->requires_manual_grading;
                $type = \App\Services\Assessment\QuestionTypes\QuestionTypes::get($question->question_type);
                // Answered part by part (ADR-0036 D8), and whether a teacher may change the system's score (D8.5).
                $review = $type->review($question, $answer, true);
                // A choice question left blank: grey "Chưa trả lời" by its score, as on the learner's page (rà UI 2026-12-17).
                $blankChoice = $review === null && $options->isNotEmpty() && $chosen->isEmpty();
                $overridable = ! $manual && $type->allowsScoreOverride();
                $partial = ! $manual && $answer && $answer->score !== null && (float) $answer->score > 0 && ! $answer->is_correct;
                $rubric = json_decode((string) $question->rubric_snapshot, true);
                $currentGrading = $answer ? $history->get($answer->id)?->firstWhere('is_current', true) : null;
                $rubricScores = collect(json_decode((string) ($currentGrading?->rubric_result ?? '[]'), true) ?: [])->pluck('score', 'key');
            @endphp

            @if ($multiSection && $question->section_key !== $lastSection)
                @php $lastSection = $question->section_key; $section = $sections->get($question->section_key); @endphp
                <h3 class="ui-result-section-title">{{ $section['title'] ?? '' }}</h3>
                @if (filled($section['description'] ?? null))
                    <p class="ui-caption ui-passage-content">{{ $section['description'] }}</p>
                @endif
            @endif

            {{-- A passage opens a block with its questions, closed after the last of them ($groupEnds): the passage is shown
                 whole in its place; once it has scrolled up, a short copy (about 15% of the screen) is held at the top
                 while they scroll by, with Xem thêm to open it all, as on the learner's pages (rà UI 2026-12-17). --}}
            @if ($question->passage_id && $question->passage_id !== $lastPassage)
                <div class="ui-result-group" data-exam-group>
                @php $passage = $passages->get((string) $question->passage_id); @endphp
                @if ($passage)
                    {{-- A sight aid, hidden from screen readers; no images, audio or video (a passage with images opens in its place). --}}
                    <div class="ui-result-pin" data-exam-pin aria-hidden="true" @if (\App\Services\Assessment\AssessmentMarkup::figures($passage['media'] ?? [], $mediaUrls) !== []) data-exam-pin-jump @endif>
                        <div class="ui-result-pin__panel" data-exam-pin-panel>
                            <div class="ui-result-pin__body" data-exam-pin-body>
                                <p class="ui-result-passage__title">{{ $passage['title'] }}</p>
                                @if (filled($passage['content'] ?? null))
                                    <div class="ui-passage-content">{{ \App\Services\Assessment\AssessmentMarkup::html($passage['content'], $passage['content_format'] ?? 'plain') }}</div>
                                @endif
                            </div>
                            <button type="button" class="ui-result-pin__more" tabindex="-1" data-exam-pin-more
                                    data-label-more="{{ __('lf.LF_assessment_passage_more') }}" data-label-less="{{ __('lf.LF_assessment_passage_less') }}" hidden>{{ __('lf.LF_assessment_passage_more') }}</button>
                        </div>
                    </div>
                    <div class="ui-result-passage" data-exam-passage>
                        <p class="ui-result-passage__title">{{ $passage['title'] }}</p>
                        @foreach (\App\Services\Assessment\AssessmentMarkup::unplaced($passage['media'] ?? [], $passage['content'] ?? null, $passage['content_format'] ?? 'plain') as $media)
                            @include('assessments.results.partials.media', ['media' => $media, 'url' => $mediaUrls[$media['media_file_id']] ?? null])
                        @endforeach
                        @if (filled($passage['content'] ?? null))
                            <div class="ui-passage-content">{{ \App\Services\Assessment\AssessmentMarkup::html($passage['content'], $passage['content_format'] ?? 'plain', null, \App\Services\Assessment\AssessmentMarkup::figures($passage['media'] ?? [], $mediaUrls)) }}</div>
                        @endif
                    </div>
                @endif
            @endif
            @php
                $lastPassage = $question->passage_id;
                $groupEnds = $question->passage_id && $questions->values()->get($loop->index + 1)?->passage_id !== $question->passage_id;
            @endphp

            <article id="answer-{{ $answer?->id }}" class="ui-result-question" aria-labelledby="result-question-{{ $question->id }}">
                <header class="ui-result-question__head">
                    <h3 id="result-question-{{ $question->id }}">
                        {{ __('lf.LF_assessment_quiz_question_number', ['number' => $question->sort_order]) }}
                        <span class="ui-caption">· {{ __('lf.LF_assessment_question_type_'.$question->question_type) }}</span>
                        @if ($question->variant_of_position ?? null)
                            <span class="ui-caption" data-variant-of-position>· {{ __('lf.LF_assessment_variant_of_position', ['position' => $question->variant_of_position]) }}</span>
                        @endif
                    </h3>
                    <div class="ui-result-question__tools">
                    {{-- Sửa đáp án sits by the score it changes (rà UI 2026-12-03), not between the head and the prompt. --}}
                    @if ($mayCorrect && ! $manual && $attempt->status !== 'in_progress')
                        <button type="button" class="ui-link-button cursor-interaction" data-ui-dialog-form-open aria-haspopup="dialog"
                                data-url="{{ route($routePrefix.'.corrections.edit', $question->id) }}">{{ __('lf.LF_assessment_correction_title') }}</button>
                    @endif
                    <span @class([
                        'ui-status',
                        'ui-status--active' => ! $manual && $answer?->is_correct,
                        'ui-status--danger' => ! $manual && $answer && ! $answer->is_correct && ! $partial && ! $blankChoice && $answer->grading_status !== 'pending',
                        'ui-status--inactive' => $answer?->grading_status === 'pending' || $partial,
                        // Grey: blank is neither wrong (red) nor waiting (amber), as on the learner's page.
                        'ui-status--archived' => $blankChoice && ! $manual,
                        'ui-status--completed' => $manual && $answer?->grading_status === 'graded',
                    ])>
                        @if ($answer?->grading_status === 'pending')
                            {{-- "— / 5", like "3 / 5" once graded: a bare "· 5" read as a score (rà Kết quả 2026-12-06). --}}
                            {{ __('lf.LF_assessment_result_grading_pending') }} · — / {{ $trim($question->points) }} {{ __('lf.LF_assessment_result_points_unit') }}
                        @elseif ($answer && $answer->score !== null)
                            {{-- Said here, not in a line under the choices; "điểm" after the numbers, as on the learner's page
                                 (rà UI 2026-12-17). --}}
                            @if ($blankChoice)<span data-result-blank>{{ __('lf.LF_assessment_result_part_blank') }}</span> · @endif{{ $trim($answer->score) }} / {{ $trim($question->points) }} {{ __('lf.LF_assessment_result_points_unit') }}
                        @else
                            — / {{ $trim($question->points) }} {{ __('lf.LF_assessment_result_points_unit') }}
                        @endif
                    </span>
                    </div>
                </header>

                {{-- Sửa đáp án (ADR-0036 Amendment 1.8, D9.6): the correction in force, and the button for an admin or the quiz's author. --}}
                @if ($question->key_correction ?? null)
                    <p class="ui-caption" data-key-correction="{{ $question->key_correction->correction_type }}">
                        <x-backend-icon name="info" class="ui-icon" />
                        {{ __('lf.LF_assessment_correction_note_'.$question->key_correction->correction_type, ['date' => $date($question->key_correction->created_at), 'reason' => $question->key_correction->reason]) }}
                    </p>
                @endif

                <div class="ui-passage-content ui-result-question__prompt">{{ \App\Services\Assessment\AssessmentMarkup::prompt($snapshot['prompt'] ?? '', $snapshot['content_format'] ?? 'plain', $question->question_type, \App\Services\Assessment\AssessmentMarkup::figures($snapshot['media'] ?? [], $mediaUrls)) }}</div>
                @foreach (\App\Services\Assessment\AssessmentMarkup::unplaced($snapshot['media'] ?? [], $snapshot['prompt'] ?? '', $snapshot['content_format'] ?? 'plain') as $media)
                    @include('assessments.results.partials.media', ['media' => $media, 'url' => $mediaUrls[$media['media_file_id']] ?? null])
                @endforeach

                @if ($partial)
                    <p class="ui-caption">{{ __('lf.LF_assessment_result_partial') }}</p>
                @endif
                @if ($review !== null)
                    <ul class="ui-result-options">
                        @foreach ($review as $part)
                            <li @class(['ui-result-option', 'is-right' => $part['right'], 'is-wrong' => ! $part['right']])>
                                <span class="ui-result-option__label">{{ $part['label'] }}</span>
                                <span>
                                    @if (filled($part['text']))
                                        {{ \App\Services\Assessment\AssessmentMarkup::line($part['text'], $snapshot['content_format'] ?? 'plain') }}<br>
                                    @endif
                                    <span class="ui-caption">{{ __('lf.LF_assessment_result_part_given') }}: {{ $part['given'] ?? __('lf.LF_assessment_result_part_blank') }}
                                        · {{ __('lf.LF_assessment_result_part_expected') }}: {{ $part['expected'] }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($options->isNotEmpty())
                    <ul class="ui-result-options">
                        @foreach ($options as $option)
                            @php $isChosen = $chosen->contains((int) $option['key']); $isRight = $correctKeys->contains((int) $option['key']); @endphp
                            <li @class(['ui-result-option', 'is-chosen' => $isChosen, 'is-right' => $isRight, 'is-wrong' => $isChosen && ! $isRight])>
                                <span class="ui-result-option__label">{{ $option['label'] }}</span>
                                <span>{{ \App\Services\Assessment\AssessmentMarkup::line($option['text'], $snapshot['content_format'] ?? 'plain') }}</span>
                                @if (isset($option['media']['media_file_id']) && ($mediaUrls[$option['media']['media_file_id']] ?? null))
                                    <img class="ui-result-option__image" src="{{ $mediaUrls[$option['media']['media_file_id']] }}" alt="{{ __('lf.LF_assessment_question_choice_image') }} {{ $option['label'] }}" loading="lazy">
                                @endif
                                <span class="ui-caption">{{ implode(' · ', array_filter([$isChosen ? __('lf.LF_assessment_result_chosen') : null, $isRight ? __('lf.LF_assessment_result_correct_answer') : null])) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($question->question_type === 'speaking')
                    <div class="ui-result-answer">
                        <p class="ui-result-answer__label">{{ __('lf.LF_assessment_result_student_answer') }}</p>
                        @if ($answer && ($fileUrls[$answer->id] ?? null))
                            <audio class="ui-passage-media" controls preload="metadata" src="{{ $fileUrls[$answer->id] }}"></audio>
                        @elseif (($composite ?? null)?->stage->interview_due_at !== null)
                            <p class="ui-caption">{{ __('lf.LF_assessment_result_interviewed') }}</p>
                        @else
                            <p class="ui-caption">{{ __('lf.LF_assessment_result_no_recording') }}</p>
                        @endif
                    </div>
                @else
                    <div class="ui-result-answer">
                        <p class="ui-result-answer__label">{{ __('lf.LF_assessment_result_student_answer') }}</p>
                        @php $answerFiles = $answer ? $attachments->get($answer->id, collect()) : collect(); @endphp
                        @if (filled($answer?->answer_text))
                            <p class="ui-passage-content">{{ $answer->answer_text }}</p>
                            @if ($length = $snapshot['answer_length'] ?? null)
                                {{-- Giới hạn độ dài (ADR-0036 D10.3): a warning beside the essay, never a refusal. --}}
                                @php
                                    $lengthCount = \App\Services\Assessment\AnswerLength::count($answer->answer_text, $length['unit']);
                                    $lengthProblem = \App\Services\Assessment\AnswerLength::problem($answer->answer_text, $length);
                                @endphp
                                <p class="ui-caption ui-result-length {{ $lengthProblem ? 'is-off' : '' }}">
                                    {{ __('lf.LF_assessment_learner_length_'.$length['unit'], ['count' => $lengthCount]) }}
                                    · {{ \App\Services\Assessment\AnswerLength::describe($length) }}
                                </p>
                            @endif
                        @elseif ($answerFiles->isEmpty())
                            <p class="ui-caption">{{ __('lf.LF_assessment_result_no_answer') }}</p>
                        @endif
                        @if ($answerFiles->isNotEmpty())
                            {{-- Bài Viết nộp bằng tệp (ADR-0027 D5): images inline (click opens full size), PDF / DOCX as links. --}}
                            <p class="ui-result-answer__label">{{ __('lf.LF_assessment_result_files') }}</p>
                            <ul class="ui-result-files">
                                @foreach ($answerFiles as $file)
                                    <li class="ui-result-file">
                                        @if ($file['url'] && $file['kind'] === 'image')
                                            <a class="ui-result-file__image cursor-interaction" href="{{ $file['url'] }}" target="_blank" rel="noopener"
                                               aria-label="{{ __('lf.LF_assessment_result_file_open', ['name' => $file['name']]) }}">
                                                <img src="{{ $file['url'] }}" alt="{{ $file['name'] }}" loading="lazy">
                                            </a>
                                        @endif
                                        <span class="ui-result-file__row">
                                            <span class="ui-result-file__kind">{{ strtoupper(pathinfo($file['name'], PATHINFO_EXTENSION) ?: $file['kind']) }}</span>
                                            @if ($file['url'])
                                                <a class="ui-result-file__name" href="{{ $file['url'] }}" target="_blank" rel="noopener">{{ $file['name'] }}</a>
                                            @else
                                                <span class="ui-result-file__name">{{ $file['name'] }}</span>
                                                <span class="ui-caption">· {{ __('lf.LF_assessment_result_file_checking') }}</span>
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    @if ($question->question_type === 'short_answer')
                        <p class="ui-caption">{{ __('lf.LF_assessment_result_accepted', ['answers' => \App\Services\Assessment\QuestionTypes\ShortAnswer::acceptedText($question)]) }}</p>
                    @endif
                @endif

                @if (filled($snapshot['reference_answer'] ?? null))
                    <details class="ui-details">
                        <summary>{{ __('lf.LF_assessment_question_reference_answer') }}</summary>
                        <div class="ui-passage-content">{{ \App\Services\Assessment\AssessmentMarkup::html($snapshot['reference_answer'], $snapshot['content_format'] ?? 'plain') }}</div>
                    </details>
                @endif
                @if (filled($snapshot['explanation'] ?? null))
                    <details class="ui-details">
                        <summary>{{ __('lf.LF_assessment_question_explanation') }}</summary>
                        <div class="ui-passage-content">{{ \App\Services\Assessment\AssessmentMarkup::html($snapshot['explanation'], $snapshot['content_format'] ?? 'plain') }}</div>
                    </details>
                @endif

                @if (($manual || $overridable) && $answer && $attempt->status !== 'in_progress' && $canGrade)
                    {{-- A score the system gave is changed rarely: its form waits behind Sửa điểm (rà UI 2026-12-03). --}}
                    @if ($overridable)
                    <details class="ui-details ui-result-override">
                        <summary>{{ __('lf.LF_assessment_result_override') }}</summary>
                    @endif
                    <form @class(['ui-result-grade', 'ui-result-grade--rubric' => is_array($rubric)]) method="POST" action="{{ route($routePrefix.'.grade', [$attempt->id, $answer->id]) }}" novalidate
                          @if (is_array($rubric))
                              x-data="{ scores: @js($rubricScores->map(fn ($v) => $input($v))->all()), total: {{ (float) $rubric['total_points'] }}, points: {{ (float) $question->points }},
                                  get sum() { return Object.values(this.scores).reduce((a, v) => a + (parseFloat(v) || 0), 0); },
                                  get converted() { return this.total > 0 ? Math.round(this.sum / this.total * this.points * 100) / 100 : 0; } }"
                          @endif>
                        @csrf
                        @if (is_array($rubric))
                        <fieldset class="ui-field ui-result-rubric">
                            {{-- How the criteria make the question's score, in the legend's tip (rà Kiểm tra 2026-12-09). --}}
                            <legend class="ui-field__label ui-field__label--tip"><span>{{ __('lf.LF_assessment_result_rubric', ['title' => $rubric['title']]) }}</span>
                                <x-info-tip :text="__('lf.LF_assessment_result_rubric_help', ['total' => $trim($rubric['total_points']), 'points' => $trim($question->points)])" /></legend>
                            @foreach ($rubric['items'] as $item)
                                <div class="ui-result-rubric__row">
                                    <label for="grade-criterion-{{ $answer->id }}-{{ $item['key'] }}">
                                        <span class="ui-result-rubric__name"><span class="ui-field__required" aria-hidden="true">*</span>{{ $item['title'] }}</span>
                                        @if (filled($item['description'] ?? null))
                                            <span class="ui-caption">{{ $item['description'] }}</span>
                                        @endif
                                    </label>
                                    <span class="ui-result-rubric__input">
                                        <input id="grade-criterion-{{ $answer->id }}-{{ $item['key'] }}" type="number" name="criteria[{{ $item['key'] }}]"
                                               min="0" max="{{ $input($item['max_points']) }}" step="0.01" inputmode="decimal" required
                                               x-model="scores[{{ $item['key'] }}]">
                                        <span class="ui-caption">/ {{ $trim($item['max_points']) }}</span>
                                    </span>
                                </div>
                            @endforeach
                            <p class="ui-result-rubric__total" aria-live="polite">
                                {{ __('lf.LF_assessment_result_rubric_total') }}
                                <strong><span x-text="sum.toLocaleString()"></span> / {{ $trim($rubric['total_points']) }}</strong>
                                → <strong><span x-text="converted.toLocaleString()"></span> / {{ $trim($question->points) }}</strong>
                            </p>
                        </fieldset>
                        @else
                        {{-- When to change a score the system gave, in the label's tip (rà Kiểm tra 2026-12-09). --}}
                        <div class="ui-field">
                            <label @class(['ui-field__label', 'ui-field__label--tip' => $overridable]) for="grade-score-{{ $answer->id }}"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_result_score_label', ['max' => $trim($question->points)]) }}</span>
                                @if ($overridable)<x-info-tip :text="__('lf.LF_assessment_result_override_help')" />@endif</label>
                            <input id="grade-score-{{ $answer->id }}" type="number" name="score" min="0" max="{{ $input($question->points) }}" step="0.01" inputmode="decimal" required
                                   value="{{ $answer->score !== null ? $input($answer->score) : '' }}">
                        </div>
                        @endif
                        <div class="ui-field ui-result-grade__feedback">
                            <label class="ui-field__label" for="grade-feedback-{{ $answer->id }}">{{ __('lf.LF_assessment_result_feedback') }}</label>
                            <textarea id="grade-feedback-{{ $answer->id }}" name="feedback" rows="2" maxlength="5000"
                                      placeholder="{{ __('lf.LF_assessment_result_feedback_placeholder') }}">{{ $answer->feedback }}</textarea>
                        </div>
                        <button type="submit" class="ui-button ui-button--primary cursor-interaction">
                            <x-backend-icon name="check" class="ui-icon" />
                            {{ $overridable ? __('lf.LF_assessment_result_override') : ($answer->grading_status === 'graded' ? __('lf.LF_assessment_result_regrade') : __('lf.LF_assessment_result_save_grade')) }}
                        </button>
                        <p class="ui-caption ui-field__error ui-result-grade__error" role="alert" data-grade-error hidden></p>
                    </form>
                    @if ($overridable)
                    </details>
                    @endif
                    @if ($history->has($answer->id))
                        <details class="ui-details">
                            <summary>{{ __('lf.LF_assessment_result_history', ['count' => $history[$answer->id]->count()]) }}</summary>
                            @foreach ($history[$answer->id] as $entry)
                                @php $entryScores = collect(json_decode((string) $entry->rubric_result, true) ?: [])->pluck('score', 'key'); @endphp
                                <p>{{ $date($entry->graded_at) }} · {{ $entry->grading_type === 'system_auto' ? __($manual ? 'lf.LF_assessment_result_graded_blank' : 'lf.LF_assessment_result_graded_auto') : $entry->grader_name }} · {{ $trim($entry->score) }}@if (is_array($rubric) && $entryScores->isNotEmpty()) ({{ collect($rubric['items'])->map(fn ($item) => $item['title'].' '.$trim($entryScores[$item['key']] ?? 0))->implode(', ') }})@endif @if ($entry->feedback) · {{ $entry->feedback }}@endif @if ($entry->is_current) ({{ __('lf.LF_assessment_quiz_version_current') }}) @endif</p>
                            @endforeach
                        </details>
                    @endif
                @elseif (filled($answer?->feedback))
                    <p class="ui-caption">{{ __('lf.LF_assessment_result_feedback') }}: {{ $answer->feedback }}</p>
                @endif
            </article>
            @if ($groupEnds)
                </div>
            @endif
        @endforeach
    </section>

    {{-- Sửa đáp án (D9.6) opens its form here. --}}
    @include('assessments.passages.partials.dialog-host', ['dialogTitleId' => 'assessment-correction-title'])
</div>
@endsection
