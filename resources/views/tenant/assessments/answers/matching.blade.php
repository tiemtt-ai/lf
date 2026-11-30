{{-- Nối cặp (ADR-0036 D8.4): each left item to one right item; the right items are listed once with their letters. --}}
@php $right = collect($question->structure['right'] ?? []); @endphp
<ul class="lf-exam-match__right" aria-label="{{ __('lf.LF_assessment_question_pairs') }}">
    @foreach ($right as $item)
        <li><span class="lf-exam-option__label">{{ $item['label'] }}</span> <span class="lf-exam-option__text">{{ \App\Services\Assessment\AssessmentMarkup::line($item['text'], $question->format) }}</span></li>
    @endforeach
</ul>
<div class="lf-exam-match" role="group">
    @foreach ($question->structure['left'] ?? [] as $left)
        @php $value = $question->response[(string) $left['key']] ?? null; @endphp
        <div class="lf-exam-match__row">
            <span class="lf-exam-option__label">{{ $left['key'] }}</span>
            <span class="lf-exam-option__text" id="match-{{ $question->id }}-{{ $left['key'] }}">{{ \App\Services\Assessment\AssessmentMarkup::line($left['text'], $question->format) }}</span>
            <select class="lf-exam-blank lf-exam-blank--select" name="{{ $name }}[response][{{ $left['key'] }}]" aria-labelledby="match-{{ $question->id }}-{{ $left['key'] }}">
                <option value="">—</option>
                @foreach ($right as $item)
                    <option value="{{ $item['key'] }}" @selected($value === (int) $item['key'])>{{ $item['label'] }}. {{ \Illuminate\Support\Str::limit(\App\Services\Assessment\AssessmentMarkup::plain($item['text'], $question->format), 60) }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
</div>
