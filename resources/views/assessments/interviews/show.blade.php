@extends('layouts.backend')

@section('title', __('lf.LF_assessment_interview_screen'))
@section('page_title', __('lf.LF_assessment_interview_screen'))

@section('page_title_hidden', '1')

@section('page_back')
    <x-page-back-link :href="route($routePrefix.'.index', ['view' => 'today'])" :label="__('lf.LF_navigation_menu_assessment_interviews')" />
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-row-actions.js', 'resources/js/assessment-markup.js'])
@endsection

@section('content')
@php
    $trim = \App\Support\ScoreNumber::format(...);
    // A number input takes a dot whatever the language.
    $input = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $hour = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('H:i');
    $day = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
    $running = $booking->status === 'booked' && $booking->stage_status === 'in_progress' && $child?->status === 'in_progress';
    $waiting = $booking->status === 'booked' && $booking->stage_status === 'pending';
    $resultRoute = str_replace('.interviews', '.results', $routePrefix).'.show';
@endphp
{{-- Buổi hỏi (ADR-0038 D4.2): the examiner starts, asks each question of the speaking quiz and scores it, then Hoàn tất;
     or Vắng before starting. --}}
<div id="assessment-interview-screen" class="lf-admin-ui lf-admin-ui--list" data-ui-row-actions data-assessment-section="interviews"
     data-csrf="{{ csrf_token() }}"
     data-msg-delete-error="{{ __('lf.LF_assessment_interview_action_error') }}"
     data-msg-session-expired="{{ __('lf.LF_assessment_category_session_expired') }}">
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

    <section class="mk-section ui-framework__identity" aria-labelledby="assessment-interview-title">
        <div class="ui-version__identity">
            <p class="ui-version__eyebrow">{{ $booking->quiz_title }}</p>
            <h1 id="assessment-interview-title" class="ui-version__title">{{ $booking->student_name }}</h1>
            <p class="ui-caption">
                {{ $booking->student_email }}
                · {{ $hour($booking->starts_at) }}–{{ $hour($booking->ends_at) }} {{ $day($booking->starts_at) }}
                · {{ $booking->examiner_name }}
                · {{ $booking->place_type === 'online' ? __('lf.LF_assessment_interview_place_online') : $booking->place }}
                @if ($booking->meeting_url)
                    · <a href="{{ $booking->meeting_url }}" target="_blank" rel="noopener noreferrer">{{ __('lf.LF_assessment_interview_open_link') }}</a>
                @endif
            </p>
        </div>
        <div class="mk-table-top__actions">
            @if ($waiting && $started)
                <button type="button" class="ui-button ui-button--danger-outline cursor-interaction" data-ui-confirm-post
                        data-url="{{ route($routePrefix.'.absent', $booking->id) }}"
                        data-confirm-title="{{ __('lf.LF_assessment_interview_absent') }}"
                        data-confirm-message="{{ __('lf.LF_assessment_interview_absent_confirm', ['name' => $booking->student_name]) }}"
                        data-confirm-label="{{ __('lf.LF_assessment_interview_absent') }}">
                    {{ __('lf.LF_assessment_interview_absent') }}
                </button>
                <form method="POST" action="{{ route($routePrefix.'.start', $booking->id) }}">
                    @csrf
                    <button type="submit" class="ui-button ui-button--primary cursor-interaction">
                        <x-backend-icon name="play" class="ui-icon" />
                        {{ __('lf.LF_assessment_interview_start') }}
                    </button>
                </form>
            @elseif ($child && $child->status !== 'in_progress')
                <a class="ui-button ui-button--outline cursor-interaction" href="{{ route($resultRoute, $child->id) }}">{{ __('lf.LF_assessment_interview_view_result') }}</a>
            @endif
        </div>
    </section>

    @if ($waiting)
        <section class="mk-section ui-interview-note" role="status">
            <p class="ui-caption">{{ $started ? __('lf.LF_assessment_interview_ready_help') : __('lf.LF_assessment_interview_not_yet', ['time' => $hour($booking->starts_at).' '.$day($booking->starts_at)]) }}</p>
        </section>
    @elseif (! $running)
        <section class="mk-section ui-interview-note" role="status">
            <p class="ui-caption">{{ __('lf.LF_assessment_interview_recorded_'.$booking->status) }}</p>
        </section>
    @else
        <form method="POST" action="{{ route($routePrefix.'.complete', $booking->id) }}" class="mk-section ui-interview-paper" aria-labelledby="assessment-interview-paper-title">
            @csrf
            <div class="mk-tablebar">
                <div>
                    <h2 id="assessment-interview-paper-title" class="ui-passage-section-title">{{ $version->title }}</h2>
                    <p class="ui-caption">{{ trans_choice('lf.LF_assessment_quiz_totals', $questions->count(), ['count' => $questions->count(), 'points' => $trim($version->total_points)]) }}</p>
                </div>
            </div>

            @foreach ($questions as $question)
                @php
                    $snapshot = json_decode((string) $question->question_snapshot, true) ?: [];
                    $rubric = json_decode((string) $question->rubric_snapshot, true);
                    $old = old('scores.'.$question->id, []);
                @endphp
                <article class="ui-result-question" aria-labelledby="interview-question-{{ $question->id }}">
                    <header class="ui-result-question__head">
                        <h3 id="interview-question-{{ $question->id }}">
                            {{ __('lf.LF_assessment_quiz_question_number', ['number' => $loop->iteration]) }}
                            <span class="ui-caption">· {{ __('lf.LF_assessment_question_type_'.$question->question_type) }}</span>
                        </h3>
                        <span class="ui-status ui-status--inactive">{{ $trim($question->points) }}</span>
                    </header>
                    <div class="ui-passage-content ui-result-question__prompt">{{ \App\Services\Assessment\AssessmentMarkup::prompt($snapshot['prompt'] ?? '', $snapshot['content_format'] ?? 'plain', $question->question_type, \App\Services\Assessment\AssessmentMarkup::figures($snapshot['media'] ?? [], $mediaUrls)) }}</div>
                    @foreach (\App\Services\Assessment\AssessmentMarkup::unplaced($snapshot['media'] ?? [], $snapshot['prompt'] ?? '', $snapshot['content_format'] ?? 'plain') as $media)
                        @include('assessments.results.partials.media', ['media' => $media, 'url' => $mediaUrls[$media['media_file_id']] ?? null])
                    @endforeach
                    @if (filled($snapshot['reference_answer'] ?? null))
                        <details class="ui-result-reference">
                            <summary class="ui-caption">{{ __('lf.LF_assessment_question_reference_answer') }}</summary>
                            <div class="ui-passage-content">{{ \App\Services\Assessment\AssessmentMarkup::html($snapshot['reference_answer'], $snapshot['content_format'] ?? 'plain') }}</div>
                        </details>
                    @endif

                    <div @class(['ui-result-grade', 'ui-result-grade--rubric' => is_array($rubric)])>
                        @if (is_array($rubric))
                            <fieldset class="ui-field ui-result-rubric">
                                {{-- How the criteria make the question's score, as on the grading page (rà Kiểm tra 2026-12-09). --}}
                                <legend class="ui-field__label ui-field__label--tip"><span>{{ __('lf.LF_assessment_result_rubric', ['title' => $rubric['title']]) }}</span>
                                    <x-info-tip :text="__('lf.LF_assessment_result_rubric_help', ['total' => $trim($rubric['total_points']), 'points' => $trim($question->points)])" /></legend>
                                @foreach ($rubric['items'] as $item)
                                    <div class="ui-result-rubric__row">
                                        <label for="interview-criterion-{{ $question->id }}-{{ $item['key'] }}">
                                            <span class="ui-result-rubric__name"><span class="ui-field__required" aria-hidden="true">*</span>{{ $item['title'] }}</span>
                                            @if (filled($item['description'] ?? null))
                                                <span class="ui-caption">{{ $item['description'] }}</span>
                                            @endif
                                        </label>
                                        <span class="ui-result-rubric__input">
                                            <input id="interview-criterion-{{ $question->id }}-{{ $item['key'] }}" type="number" name="scores[{{ $question->id }}][criteria][{{ $item['key'] }}]"
                                                   min="0" max="{{ $input($item['max_points']) }}" step="0.01" inputmode="decimal" required value="{{ $old['criteria'][$item['key']] ?? '' }}">
                                            <span class="ui-caption">/ {{ $trim($item['max_points']) }}</span>
                                        </span>
                                    </div>
                                @endforeach
                            </fieldset>
                        @else
                            <div class="ui-field">
                                <label class="ui-field__label" for="interview-score-{{ $question->id }}"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_result_score_label', ['max' => $trim($question->points)]) }}</label>
                                <input id="interview-score-{{ $question->id }}" type="number" name="scores[{{ $question->id }}][score]" min="0" max="{{ $input($question->points) }}"
                                       step="0.01" inputmode="decimal" required value="{{ $old['score'] ?? '' }}">
                            </div>
                        @endif
                        <div class="ui-field ui-result-grade__feedback">
                            <label class="ui-field__label" for="interview-feedback-{{ $question->id }}">{{ __('lf.LF_assessment_result_feedback') }}</label>
                            <textarea id="interview-feedback-{{ $question->id }}" name="scores[{{ $question->id }}][feedback]" rows="2" maxlength="5000"
                                      placeholder="{{ __('lf.LF_assessment_result_feedback_placeholder') }}">{{ $old['feedback'] ?? '' }}</textarea>
                        </div>
                    </div>
                </article>
            @endforeach

            <div class="mk-table-top__actions">
                <p class="ui-caption">{{ __('lf.LF_assessment_interview_complete_help') }}</p>
                <button type="submit" class="ui-button ui-button--primary cursor-interaction">
                    <x-backend-icon name="check" class="ui-icon" />
                    {{ __('lf.LF_assessment_interview_complete') }}
                </button>
            </div>
        </form>
    @endif
</div>
@endsection
