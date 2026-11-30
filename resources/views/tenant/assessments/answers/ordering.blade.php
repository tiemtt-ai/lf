{{--
    Sắp xếp (ADR-0036 D8.4): move the items into order with the up / down buttons. The order is sent only once an item
    has been moved (or it was saved before), so an untouched question stays unanswered.
--}}
@php
    $items = collect($question->options)->keyBy('key');
    $saved = collect($question->response)->map(fn ($key) => (int) $key)->filter(fn (int $key) => $items->has($key));
    $order = $saved->count() === $items->count() && $items->isNotEmpty() ? $saved : $items->keys();
@endphp
<p class="student-section-copy">{{ __('lf.LF_assessment_learner_order_help') }}</p>
<ol class="lf-exam-order" data-order-list>
    @foreach ($order as $key)
        <li class="lf-exam-order__item" data-order-item>
            <input type="hidden" name="{{ $name }}[response][]" value="{{ $key }}" @disabled($saved->isEmpty())>
            <span class="lf-exam-option__text">{{ \App\Services\Assessment\AssessmentMarkup::line($items[$key]['text'], $question->format) }}</span>
            <span class="lf-exam-order__moves">
                <button type="button" class="lf-exam-order__move" data-order-move="up" aria-label="{{ __('lf.LF_assessment_learner_order_up') }}">↑</button>
                <button type="button" class="lf-exam-order__move" data-order-move="down" aria-label="{{ __('lf.LF_assessment_learner_order_down') }}">↓</button>
            </span>
        </li>
    @endforeach
</ol>
