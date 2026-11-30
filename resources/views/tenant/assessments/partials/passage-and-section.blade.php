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
@if ($question->passage_id && $question->passage_id !== ($lastPassage ?? null))
    @php $passage = $passages->get((string) $question->passage_id); @endphp
    @if ($passage)
        <div class="lf-exam-passage">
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
