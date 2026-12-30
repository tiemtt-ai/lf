{{-- A question as it was read, made or stored: its text, then the answers of its type. $unanswered: statements show "?". --}}
@php
    use App\Services\Assessment\AssessmentMarkup;
    $line = fn (?string $text) => AssessmentMarkup::line((string) $text, 'markup');
@endphp
{{ AssessmentMarkup::prompt($content['prompt'] ?? '', 'markup', $content['question_type'] ?? null, $images) }}
@if ($content['options'] ?? [])
    <ol class="ui-capture-options">
        @foreach ($content['options'] as $option)
            <li @class(['is-correct' => $option['correct']])>{{ $line($option['text']) }} @if ($option['correct'])<span class="ui-sr-only">({{ __('lf.LF_assessment_capture_correct') }})</span>@endif</li>
        @endforeach
    </ol>
@endif
@if ($content['statements'] ?? [])
    <ol class="ui-capture-options ui-capture-options--statements">
        @foreach ($content['statements'] as $statement)
            <li>{{ $line($statement['text']) }} — <b>{{ $unanswered ? '?' : __('lf.LF_assessment_question_'.$statement['answer']) }}</b></li>
        @endforeach
    </ol>
@endif
@foreach ($content['blanks'] ?? [] as $blank)
    <p class="ui-capture-answer">({{ $blank['no'] }})
        @if ($blank['kind'] === 'select')
            @foreach ($blank['choices'] as $choice)<span @class(['ui-capture-choice', 'is-correct' => $choice['correct']])>{{ $line($choice['text']) }}</span>@endforeach
        @else <b>{{ implode(' / ', $blank['accepted']) ?: '?' }}</b> @endif
    </p>
@endforeach
@if ($content['accepted_answers'] ?? [])
    <p class="ui-capture-answer">{{ __('lf.LF_assessment_capture_answer') }}: <b>{{ implode(' / ', $content['accepted_answers']) }}</b></p>
@endif
@if ($content['pairs'] ?? [])
    <ul class="ui-capture-pairs">
        @foreach ($content['pairs'] as $pair)<li>{{ $line($pair['left']) }} → {{ $line($pair['right']) }}</li>@endforeach
        @foreach ($content['distractors'] as $extra)<li>{{ __('lf.LF_assessment_capture_extra') }}: {{ $line($extra) }}</li>@endforeach
    </ul>
@endif
@if ($content['order_items'] ?? [])
    <ol class="ui-capture-pairs">@foreach ($content['order_items'] as $step)<li>{{ $line($step) }}</li>@endforeach</ol>
@endif
@if (filled($content['reference_answer'] ?? null) || filled($content['explanation'] ?? null))
    <details class="ui-capture-more">
        <summary class="cursor-interaction">{{ __('lf.LF_assessment_capture_explanation') }}</summary>
        @if (filled($content['reference_answer'] ?? null)) {{ AssessmentMarkup::html($content['reference_answer'], 'markup') }} @endif
        @if (filled($content['explanation'] ?? null)) {{ AssessmentMarkup::html($content['explanation'], 'markup') }} @endif
    </details>
@endif
