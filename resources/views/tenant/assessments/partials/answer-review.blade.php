{{-- What the learner gave and, when it may be seen, the right answer: result page, and a question checked in practice. --}}
@if ($question->review !== null)
    {{-- Answered part by part (ADR-0036 D8): each statement, blank, pair or position with what was given. --}}
    <ul class="lf-exam-parts">
        @foreach ($question->review as $part)
            {{-- A part left blank is grey, not red: red is for an answer given and wrong (rà UI 2026-12-15). --}}
            @php
                $blank = $part['given'] === null || $part['given'] === '';
                // Đúng/Sai: a one-word answer, so it sits on the statement's line, as a choice of Trắc nghiệm does.
                $inline = $question->type === 'true_false' && filled($part['text']);
                // Đúng/Sai of one statement without text: the prompt is the statement, so no "a" (rà UI 2026-12-16).
                $single = $question->type === 'true_false' && count($question->review) === 1 && blank($part['text']);
            @endphp
            <li @class(['lf-exam-part', 'is-inline' => $inline, 'is-right' => $question->reveal && $part['right'], 'is-wrong' => $question->reveal && ! $part['right'] && ! $blank, 'is-blank' => $question->reveal && ! $part['right'] && $blank])>
                @unless ($single)
                    <span class="lf-exam-option__label">{{ $part['label'] }}</span>
                @endunless
                @if ($inline)
                    <span class="lf-exam-option__text">{{ \App\Services\Assessment\AssessmentMarkup::line($part['text'], $question->format) }}</span>
                    <span class="lf-exam-option__note">{{ collect([
                        $blank ? __('lf.LF_assessment_result_part_blank') : __('lf.LF_assessment_learner_your_choice').': '.$part['given'],
                        $part['expected'] !== null ? __('lf.LF_assessment_result_part_expected').': '.$part['expected'] : null,
                    ])->filter()->implode(' · ') }}</span>
                @else
                <span class="lf-exam-part__body">
                    @if (filled($part['text']))
                        <span class="lf-exam-option__text">{{ \App\Services\Assessment\AssessmentMarkup::line($part['text'], $question->format) }}</span>
                    @endif
                    @if ($blank)
                        <span class="lf-exam-part__given is-blank">{{ __('lf.LF_assessment_result_part_blank') }}</span>
                    @else
                        <span class="lf-exam-part__given">{{ __('lf.LF_assessment_result_part_given') }}: {{ $part['given'] }}</span>
                    @endif
                    @if ($part['expected'] !== null)
                        <span class="lf-exam-option__note">{{ __('lf.LF_assessment_result_part_expected') }}: {{ $part['expected'] }}</span>
                    @endif
                </span>
                @endif
            </li>
        @endforeach
    </ul>
@elseif ($question->options !== [])
    <ul class="lf-exam-options">
        @foreach ($question->options as $option)
            @php $isChosen = $chosen->contains($option['key']); $isRight = $right->contains($option['key']); @endphp
            <li @class(['lf-exam-option', 'is-right' => $isRight, 'is-wrong' => $isChosen && ! $isRight])>
                <span class="lf-exam-option__label">{{ $option['label'] }}</span>
                <span class="lf-exam-option__text">{{ \App\Services\Assessment\AssessmentMarkup::line($option['text'], $question->format) }}</span>
                @include('tenant.assessments.partials.option-image')
                <span class="lf-exam-option__note">{{ collect([
                    $isChosen ? __('lf.LF_assessment_learner_your_choice') : null,
                    $isRight ? __('lf.LF_assessment_result_correct_answer') : null,
                ])->filter()->implode(' · ') }}</span>
            </li>
        @endforeach
    </ul>
    {{-- Nothing chosen: the card's head already says "Chưa trả lời", so no line under the choices repeats it (rà UI
         2026-12-17). --}}
@elseif ($question->type === 'speaking')
    <div class="lf-exam-answer">
        <p class="lf-exam-answer__label">{{ __('lf.LF_assessment_learner_your_answer') }}</p>
        @if ($answer && ($fileUrls[$answer->id] ?? null))
            <audio class="lf-exam-media" controls preload="metadata" src="{{ $fileUrls[$answer->id] }}"></audio>
        @elseif (($composite ?? null)?->stage->interview_due_at !== null)
            <p class="student-section-copy">{{ __('lf.LF_assessment_result_interviewed') }}</p>
        @elseif ($question->answered)
            <p class="student-section-copy">{{ __('lf.LF_assessment_passage_media_processing') }}</p>
        @else
            <p class="student-section-copy">{{ __('lf.LF_assessment_result_no_recording') }}</p>
        @endif
    </div>
@else
    <div class="lf-exam-answer">
        <p class="lf-exam-answer__label">{{ __('lf.LF_assessment_learner_your_answer') }}</p>
        @php $answerFiles = $attachments->get($question->id, collect()); @endphp
        @if (filled($answer?->answer_text) || $answerFiles->isEmpty())
            <p class="lf-exam-text">{{ filled($answer?->answer_text) ? $answer->answer_text : __('lf.LF_assessment_result_no_answer') }}</p>
        @endif
        @if ($answerFiles->isNotEmpty())
            <ul class="lf-exam-files__list">
                @foreach ($answerFiles as $file)
                    <li class="lf-exam-file">
                        <span class="lf-exam-file__thumb" aria-hidden="true">
                            @if ($file['url'] && $file['kind'] === 'image')
                                <img src="{{ $file['url'] }}" alt="" loading="lazy">
                            @else
                                {{ mb_substr(pathinfo($file['name'], PATHINFO_EXTENSION), 0, 4) }}
                            @endif
                        </span>
                        @if ($file['url'])
                            <a class="lf-exam-file__name" href="{{ $file['url'] }}" target="_blank" rel="noopener">{{ $file['name'] }}</a>
                        @else
                            <span class="lf-exam-file__name">{{ $file['name'] }}</span>
                            <span class="lf-exam-file__note">{{ __('lf.LF_assessment_learner_files_checking') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
    @if ($question->accepted_text !== null)
        <p class="student-section-copy">{{ __('lf.LF_assessment_result_accepted', ['answers' => $question->accepted_text]) }}</p>
    @endif
@endif
