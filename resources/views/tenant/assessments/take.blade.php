@extends('layouts.tenant')

@section('title', $version->title.' | '.($tenant?->name ?? __('lf.LF_common_brand_student_name')))

{{-- A course quiz belongs to "Khóa học của tôi", not to the "Bài đánh giá" menu (ADR-0032 D4); so does a stage of a
     course exam (Amendment 1.3). --}}
@if ($course || ($composite && $composite->attempt->enrollment_id))
    @section('student_course_context', '1')
@endif

{{-- No floating AI Speak or back-to-top button over the answers (rà UI 2026-12-15). --}}
@section('student_focus', '1')

@section('content')
@if ($course)
    <a class="lf-exam-back" href="{{ $course['back'] }}">← {{ $course['back_label'] }}</a>
@elseif ($composite)
    {{-- A quiz of a stage of a Bài thi tổ hợp (ADR-0036 D5): its clock is the stage's. --}}
    {{-- Back to the exam's own page is not leaving it (ADR-0036 D10.7.2). --}}
    <a class="lf-exam-back" href="{{ route('student.assessments.attempts.show', $composite->attempt->id) }}" data-exam-own-link>← {{ $composite->version->title }}</a>
@endif
@php
    // Xem thử (ADR-0036 Amendment 1.11, D12.4): the draft as a student sees it; nothing is sent or saved.
    $preview ??= false;
    $trim = \App\Support\ScoreNumber::format(...);
    $lastSection = null;
    $lastPassage = null;
    $answeredCount = $questions->where('answered', true)->count();
    // Trắc nghiệm needs no word on how to answer it; the other types keep their name as a hint (rà UI 2026-12-15).
    $plainTypes = ['single_choice', 'multiple_choice'];
@endphp
<div class="lf-exam-take" data-exam-attempt
     @if ($preview)
         data-exam-preview
     @else
     data-save-url="{{ route('student.assessments.attempts.save', $attempt->id) }}"
     data-check-url="{{ route('student.assessments.attempts.check', $attempt->id) }}"
     data-play-url="{{ route('student.assessments.attempts.play', [$attempt->id, '__MEDIA__']) }}"
     data-media-url="{{ route('student.assessments.attempts.media', $attempt->id) }}"
     data-record-url="{{ route('student.assessments.attempts.record', [$attempt->id, '__QUESTION__']) }}"
     data-prepare-url="{{ route('student.assessments.attempts.prepare', [$attempt->id, '__QUESTION__']) }}"
     data-files-url="{{ route('student.assessments.attempts.files.store', [$attempt->id, '__QUESTION__']) }}"
     @endif
     @if ($watchLeaves)
         data-leave-url="{{ route('student.assessments.attempts.leave', $attempt->id) }}"
         data-back-url="{{ route('student.assessments.attempts.back', $attempt->id) }}"
         data-leave-count="{{ $leaveCount ?? '' }}"
         data-label-leave-message="{{ __('lf.LF_assessment_learner_leave_message') }}"
     @endif
     data-label-nav-right="{{ __('lf.LF_assessment_learner_nav_right') }}"
     data-label-nav-partial="{{ __('lf.LF_assessment_learner_nav_partial') }}"
     data-label-nav-wrong="{{ __('lf.LF_assessment_learner_nav_wrong') }}"
     data-label-nav-pending="{{ __('lf.LF_assessment_learner_nav_pending') }}"
     data-label-check-failed="{{ __('lf.LF_assessment_learner_check_failed') }}"
     data-label-listen-left="{{ __('lf.LF_assessment_learner_listen_left_js') }}"
     data-label-listen-none="{{ __('lf.LF_assessment_learner_listen_none') }}"
     data-label-length-words="{{ __('lf.LF_assessment_learner_length_words') }}"
     data-label-length-characters="{{ __('lf.LF_assessment_learner_length_characters') }}"
     data-label-length-short="{{ __('lf.LF_assessment_learner_length_short') }}"
     data-label-length-long="{{ __('lf.LF_assessment_learner_length_long') }}"
     data-label-record-left="{{ __('lf.LF_assessment_learner_record_left') }}"
     data-label-prepare-left="{{ __('lf.LF_assessment_learner_prepare_left') }}"
     data-label-preparing="{{ __('lf.LF_assessment_learner_preparing') }}"
     data-label-record-retry="{{ __('lf.LF_assessment_learner_record_retry') }}"
     data-label-files-remove="{{ __('lf.LF_assessment_learner_files_remove') }}"
     data-label-files-remove-label="{{ __('lf.LF_assessment_learner_files_remove_label') }}"
     data-label-files-full="{{ __('lf.LF_assessment_learner_files_full', ['max' => $maxAttachments]) }}"
     data-label-files-wrong-type="{{ __('lf.LF_assessment_learner_files_wrong_type') }}"
     data-label-files-checking="{{ __('lf.LF_assessment_learner_files_checking') }}"
     data-label-files-saved="{{ __('lf.LF_assessment_learner_files_saved') }}"
     data-label-files-removed="{{ __('lf.LF_assessment_learner_files_removed') }}"
     data-label-files-count="{{ __('lf.LF_assessment_learner_files_count', ['max' => $maxAttachments]) }}"
     data-remaining="{{ $remainingSeconds ?? '' }}" data-total="{{ $totalSeconds ?? '' }}"
     data-upload-limit="{{ $uploadLimitBytes }}"
     data-label-saving="{{ __('lf.LF_assessment_learner_saving') }}"
     data-label-saved="{{ __('lf.LF_assessment_learner_saved_at') }}"
     data-label-save-failed="{{ __('lf.LF_assessment_learner_save_failed') }}"
     data-label-recording="{{ __('lf.LF_assessment_learner_recording') }}"
     data-label-uploading="{{ __('lf.LF_assessment_learner_uploading') }}"
     data-label-recorded="{{ __('lf.LF_assessment_learner_recorded') }}"
     data-label-mic-error="{{ __('lf.LF_assessment_learner_mic_error') }}"
     data-label-upload-failed="{{ __('lf.LF_assessment_learner_upload_failed') }}"
     data-label-too-large="{{ __('lf.LF_assessment_learner_too_large') }}"
     data-label-confirm-all="{{ __('lf.LF_assessment_learner_confirm_all') }}"
     data-label-confirm-missing="{{ __('lf.LF_assessment_learner_confirm_missing') }}"
     data-label-match-moved="{{ __('lf.LF_assessment_learner_match_moved') }}"
     data-label-time-up="{{ __('lf.LF_assessment_learner_time_up') }}">

    <header class="lf-exam-take__head">
        <div>
            <p class="student-eyebrow">
                @if ($preview)
                    {{ __('lf.LF_assessment_quiz_type_'.$version->assessment_type) }} · {{ __('lf.LF_assessment_preview') }}
                @elseif ($composite)
                    {{ __('lf.LF_assessment_composite_stage_number', ['number' => $composite->stage->stage_no]) }}: {{ $composite->stage->title }} · {{ $composite->version->title }}
                @else
                    {{ __('lf.LF_assessment_quiz_type_'.$version->assessment_type) }} · {{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}
                @endif
            </p>
            <h1>{{ $version->title }}</h1>
            <p class="student-section-copy">
                {{ __('lf.LF_assessment_learner_fact_questions', ['count' => $questions->count()]) }}
                {{-- Luyện tập shows no points (ADR-0036 Amendment 1.25). --}}
                @unless ($version->assessment_type === 'practice')
                    · {{ __('lf.LF_assessment_learner_fact_points', ['points' => $trim($version->total_points)]) }}
                @endunless
                @unless ($preview)
                    · {{ __('lf.LF_assessment_learner_autosave_note') }}
                @endunless
            </p>
        </div>
    </header>
    @if ($preview)
        <div class="student-alert lf-exam-preview" role="note">
            <span>{{ __(($previewPublished ?? false) ? 'lf.LF_assessment_preview_note_published' : 'lf.LF_assessment_preview_note') }}@if (($version->draw_rules ?? null) !== null) {{ __('lf.LF_assessment_draw_preview_note') }}@endif</span>
            {{-- Câu tương đương (ADR-0042 D6.6): each opening takes another set. --}}
            @if ($previewVariants ?? false)
                <a class="lf-exam-preview__toggle" href="{{ request()->fullUrl() }}" data-preview-variants>{{ __('lf.LF_assessment_variant_preview_shuffle') }}</a>
            @endif
            <label class="lf-exam-preview__toggle"><input type="checkbox" data-preview-toggle> {{ __('lf.LF_assessment_preview_show_answers') }}</label>
        </div>
    @endif

    @if ($errors->any())
        <div class="student-alert is-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="lf-exam-take__layout">
        <form id="exam-form" class="lf-exam-paper" method="POST" action="{{ $preview ? '#' : route('student.assessments.attempts.submit', $attempt->id) }}" novalidate>
            @csrf
            @foreach ($questions as $question)
                @include('tenant.assessments.partials.passage-and-section')
                @php
                    $lastSection = $question->section_key;
                    $lastPassage = $question->passage_id;
                    // The last question of its passage closes the passage's block.
                    $groupEnds = $question->passage_id && $questions->values()->get($loop->index + 1)?->passage_id !== $question->passage_id;
                    $answer = $answers->get($question->id);
                    $chosen = collect(json_decode((string) ($answer?->selected_option_keys ?? '[]'), true) ?: [])->map(fn ($k) => (int) $k);
                    $name = 'answers['.$question->id.']';
                @endphp

                <fieldset id="q-{{ $question->id }}" class="student-card lf-exam-question" data-question="{{ $question->id }}" data-type="{{ $question->type }}" data-answer="{{ $question->answer_type }}"
                          data-answered="{{ $question->answered ? '1' : '0' }}">
                    <legend class="lf-exam-question__head">
                        <span class="lf-exam-question__number">{{ __('lf.LF_assessment_quiz_question_number', ['number' => $question->number]) }}</span>
                        @php
                            $meta = array_filter([
                                in_array($question->type, $plainTypes, true) ? null : __('lf.LF_assessment_question_type_'.$question->type),
                                $version->assessment_type === 'practice' ? null : __('lf.LF_assessment_learner_fact_points', ['points' => $trim($question->points)]),
                            ]);
                        @endphp
                        @if ($meta)
                            <span class="lf-exam-question__meta">{{ implode(' · ', $meta) }}</span>
                        @endif
                    </legend>
                    {{-- Điền chỗ trống draws its prompt itself, with the blanks in it. --}}
                    {{-- Images the prompt places are drawn in it; the others below it (ADR-0036 D7.11), so below the answer
                         fields when those draw the prompt. --}}
                    @php
                        $figures = \App\Services\Assessment\AssessmentMarkup::figures($question->media, $mediaUrls);
                        $unplaced = \App\Services\Assessment\AssessmentMarkup::unplaced($question->media, $question->prompt, $question->format);
                        $unplacedBelow = $question->draws_prompt;
                    @endphp
                    @unless ($question->draws_prompt)
                        <div class="lf-exam-text lf-exam-question__prompt">{{ \App\Services\Assessment\AssessmentMarkup::html($question->prompt, $question->format, null, $figures) }}</div>
                    @endunless
                    @unless ($unplacedBelow)
                        @foreach ($unplaced as $media)
                            @include('tenant.assessments.partials.media', ['media' => $media, 'url' => $mediaUrls[$media['media_file_id']] ?? null])
                        @endforeach
                    @endunless

                    @if ($question->checked)
                        @include('tenant.assessments.partials.checked')
                    @else
                        <div data-answer-fields>
                            @if ($question->answer_type !== 'audio')
                                <input type="hidden" name="{{ $name }}[present]" value="1">
                                {{-- The answer as this page knows it saved; autosave updates it. Submit leaves alone what it still matches. --}}
                                <input type="hidden" name="{{ $name }}[saved]" value="{{ $question->fingerprint }}" data-answer-saved>
                            @endif

                            @include($question->answer_view)
                        </div>
                    @endif
                    {{-- A checked Điền chỗ trống keeps its sentence (partials.checked), so these stay below it too. --}}
                    @if ($unplacedBelow)
                        @foreach ($unplaced as $media)
                            @include('tenant.assessments.partials.media', ['media' => $media, 'url' => $mediaUrls[$media['media_file_id']] ?? null])
                        @endforeach
                    @endif
                    @unless ($question->checked)
                        @if ($preview)
                            {{-- Hiện đáp án (D12.4.4): the right answer and the explanation, as the result page shows them. --}}
                            @php
                                $chosen = collect();
                                $right = collect($question->correct['option_keys'] ?? [])->map(fn ($k) => (int) $k);
                            @endphp
                            {{-- A question graded by hand has no key to show; its explanation, if any, still shows. --}}
                            <div class="lf-exam-preview__answer" data-preview-answer>
                                @unless ($question->manual)
                                    @include('tenant.assessments.partials.answer-review')
                                @endunless
                                @include('tenant.assessments.partials.answer-explain')
                            </div>
                        @endif
                        @if ($question->checkable)
                            {{-- Luyện tập (ADR-0036 D10.5): the answer is graded at once and then locked. --}}
                            <div class="lf-exam-check">
                                <button type="button" class="student-button is-small lf-exam-check__button" data-check @disabled(! $question->answered)>{{ __('lf.LF_assessment_learner_check') }}</button>
                                <span class="student-section-copy" data-check-status role="status"></span>
                            </div>
                        @endif
                    @endunless
                </fieldset>
                @if ($groupEnds)
                    </div>
                @endif
            @endforeach
        </form>

        <aside class="lf-exam-panel" aria-label="{{ __('lf.LF_assessment_learner_panel') }}">
            <div class="student-card lf-exam-panel__card">
                @if ($remainingSeconds !== null)
                    <p class="lf-exam-panel__label">{{ __('lf.LF_assessment_learner_time_left') }}</p>
                    <p class="lf-exam-timer" data-exam-timer data-low-label="{{ __('lf.LF_assessment_learner_time_low') }}" role="timer" aria-live="off">{{ sprintf('%02d:%02d', intdiv($remainingSeconds, 60), $remainingSeconds % 60) }}</p>
                @else
                    {{-- A row like the count under it: label left, value right (rà UI 2026-12-15). --}}
                    <p class="lf-exam-panel__label">{{ __('lf.LF_assessment_learner_time') }} <strong>{{ __('lf.LF_assessment_learner_untimed') }}</strong></p>
                @endif
                <p class="lf-exam-panel__label lf-exam-panel__progress">
                    {{ __('lf.LF_assessment_learner_progress') }}
                    <strong><span data-exam-answered>{{ $answeredCount }}</span> / {{ $questions->count() }}</strong>
                </p>
                {{-- On a small screen the panel is one bar: this opens its question list (rà UI 2026-12-15). --}}
                <button type="button" class="lf-exam-panel__toggle" data-exam-nav-toggle aria-expanded="false" aria-controls="exam-nav">
                    {{ __('lf.LF_assessment_learner_progress') }}
                    <strong><span data-exam-answered>{{ $answeredCount }}</span> / {{ $questions->count() }}</strong>
                    <span class="lf-exam-panel__chevron" aria-hidden="true"></span>
                </button>
                <span class="lf-exam-progressbar" aria-hidden="true"><span data-exam-progress style="width: {{ $questions->count() ? round($answeredCount * 100 / $questions->count(), 1) : 0 }}%"></span></span>
                {{-- Each box: answered, or how its Kiểm tra went (đúng, chưa đúng hết hoặc chờ chấm, sai); the one in view is marked. --}}
                <nav id="exam-nav" class="lf-exam-nav" aria-label="{{ __('lf.LF_assessment_learner_jump') }}">
                    @foreach ($questions as $question)
                        <a href="#q-{{ $question->id }}" @class([
                            'lf-exam-nav__item',
                            'is-answered' => $question->answered,
                            'is-right' => $question->verdict === 'right',
                            'is-wrong' => $question->verdict === 'wrong',
                            'is-pending' => in_array($question->verdict, ['partial', 'pending'], true),
                        ]) data-nav="{{ $question->id }}"
                           @if ($question->verdict) title="{{ __('lf.LF_assessment_learner_nav_'.$question->verdict, ['number' => $question->number]) }}" @endif>{{ $question->number }}</a>
                    @endforeach
                </nav>
                {{-- What the colours of the boxes say, where Kiểm tra gives them (Luyện tập; rà UI 2026-12-15). --}}
                @if (! $preview && $questions->contains('checkable', true))
                    <ul class="lf-exam-legend" aria-label="{{ __('lf.LF_assessment_learner_legend') }}">
                        <li><span class="lf-exam-legend__dot is-right" aria-hidden="true"></span>{{ __('lf.LF_assessment_learner_legend_right') }}</li>
                        <li><span class="lf-exam-legend__dot is-pending" aria-hidden="true"></span>{{ __('lf.LF_assessment_learner_legend_pending') }}</li>
                        <li><span class="lf-exam-legend__dot is-wrong" aria-hidden="true"></span>{{ __('lf.LF_assessment_learner_legend_wrong') }}</li>
                        <li><span class="lf-exam-legend__dot is-answered" aria-hidden="true"></span>{{ __('lf.LF_assessment_learner_legend_unchecked') }}</li>
                    </ul>
                @endif
                <p class="lf-exam-save" data-exam-save role="status" aria-live="polite"></p>
                @unless ($preview)
                    <button type="submit" form="exam-form" class="student-button lf-exam-submit" data-exam-submit>{{ __('lf.LF_assessment_learner_submit') }}</button>
                @endunless
            </div>
        </aside>
    </div>

    <dialog class="lf-exam-dialog" data-exam-confirm aria-labelledby="exam-confirm-title">
        <h2 id="exam-confirm-title">{{ __('lf.LF_assessment_learner_submit') }}</h2>
        <p data-exam-confirm-message></p>
        <div class="lf-exam-dialog__actions">
            <button type="button" class="student-button is-outline" data-exam-confirm-cancel>{{ __('lf.LF_assessment_learner_keep_working') }}</button>
            <button type="button" class="student-button" data-exam-confirm-accept>{{ __('lf.LF_assessment_learner_submit') }}</button>
        </div>
    </dialog>
    @if ($watchLeaves)
        {{-- Rời trang (ADR-0036 D10.7.4): shown when the student is back; recorded, never submitted. --}}
        <dialog class="lf-exam-dialog" data-exam-leave aria-labelledby="exam-leave-title">
            <h2 id="exam-leave-title">{{ __('lf.LF_assessment_learner_leave_title') }}</h2>
            <p data-exam-leave-message></p>
            <div class="lf-exam-dialog__actions">
                <button type="button" class="student-button" data-exam-leave-close>{{ __('lf.LF_assessment_learner_keep_working') }}</button>
            </div>
        </dialog>
    @endif
</div>
@endsection
