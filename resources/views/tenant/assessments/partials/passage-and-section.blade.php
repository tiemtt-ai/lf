{{-- Section title (when the paper has several) and the shared passage, each shown before its first question. --}}
@if ($sections->count() > 1 && $question->section_key !== ($lastSection ?? null))
    @php $section = $sections->get($question->section_key); @endphp
    <div class="lf-exam-section">
        <h2>{{ $section['title'] ?? '' }}</h2>
        @if (filled($section['description'] ?? null))
            <p>{{ $section['description'] }}</p>
        @endif
    </div>
@endif
{{-- A passage opens a block with its questions; the page closes it after the last of them ($groupEnds). The passage is
     shown whole in its place; once it has scrolled up, a short copy of it (title and text, about 15% of the screen) is
     held at the top while its questions scroll by, with Xem thêm to open it all (rà UI 2026-12-17). --}}
@if ($question->passage_id && $question->passage_id !== ($lastPassage ?? null))
    <div class="lf-exam-group" data-exam-group>
    @php $passage = $passages->get((string) $question->passage_id); @endphp
    @if ($passage)
        {{-- The copy at the top: a sight aid, so hidden from screen readers (the passage itself is right above the
             questions); no images, audio or video, which belong to the passage itself (a passage with images opens there). --}}
        <div class="lf-exam-pin" data-exam-pin aria-hidden="true" @if (\App\Services\Assessment\AssessmentMarkup::figures($passage['media'] ?? [], $mediaUrls) !== []) data-exam-pin-jump @endif>
            <div class="lf-exam-pin__panel" data-exam-pin-panel>
                <div class="lf-exam-pin__body" data-exam-pin-body>
                    <p class="lf-exam-passage__title">{{ $passage['title'] }}</p>
                    @if (filled($passage['content'] ?? null))
                        <div class="lf-exam-text">{{ \App\Services\Assessment\AssessmentMarkup::html($passage['content'], $passage['content_format'] ?? 'plain') }}</div>
                    @endif
                </div>
                <button type="button" class="lf-exam-pin__more" tabindex="-1" data-exam-pin-more
                        data-label-more="{{ __('lf.LF_assessment_passage_more') }}" data-label-less="{{ __('lf.LF_assessment_passage_less') }}" hidden>{{ __('lf.LF_assessment_passage_more') }}</button>
            </div>
        </div>
        <div class="lf-exam-passage" data-exam-passage>
            <p class="lf-exam-passage__title">{{ $passage['title'] }}</p>
            @foreach (\App\Services\Assessment\AssessmentMarkup::unplaced($passage['media'] ?? [], $passage['content'] ?? null, $passage['content_format'] ?? 'plain') as $media)
                @include('tenant.assessments.partials.media', ['media' => $media, 'url' => $mediaUrls[$media['media_file_id']] ?? null])
            @endforeach
            @if (filled($passage['content'] ?? null))
                <div class="lf-exam-text">{{ \App\Services\Assessment\AssessmentMarkup::html($passage['content'], $passage['content_format'] ?? 'plain', null, \App\Services\Assessment\AssessmentMarkup::figures($passage['media'] ?? [], $mediaUrls)) }}</div>
            @endif
            {{-- Lời thoại (ADR-0036 D10.2): only on the result page, with the answers. --}}
            @if (($showTranscript ?? false) && filled($passage['transcript'] ?? null))
                <details class="lf-exam-details">
                    <summary>{{ __('lf.LF_assessment_learner_transcript') }}</summary>
                    <p class="lf-exam-text">{{ \App\Services\Assessment\AssessmentMarkup::line($passage['transcript'], $passage['content_format'] ?? 'plain') }}</p>
                </details>
            @endif
        </div>
    @endif
@endif
