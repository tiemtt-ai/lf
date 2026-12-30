{{-- Câu tương tự (ADR-0046 D9): each original beside what was made from it. --}}
@foreach ($items->groupBy('source_question_id') as $sourceId => $made)
    @php $original = $originals->get((int) $sourceId); @endphp
    <div class="ui-capture-similar">
        <section class="mk-section ui-capture-item ui-capture-original">
            <header class="ui-capture-item__head">
                <strong>{{ __('lf.LF_assessment_variant_original') }}{{ $original ? ' #'.$original->id : '' }}</strong>
                @if ($original)<span class="ui-caption">{{ __('lf.LF_assessment_question_type_'.$original->content['question_type']) }}</span>@endif
            </header>
            <div class="ui-capture-item__body">
                @if ($original)
                    @include('assessments.captures.partials.question', ['content' => $original->content, 'images' => [], 'unanswered' => false])
                @else
                    <p class="ui-caption">{{ __('lf.LF_assessment_similar_error_original') }}</p>
                @endif
            </div>
        </section>
        <div class="ui-capture-items">
            @foreach ($made as $item)
                @include('assessments.captures.partials.item')
            @endforeach
        </div>
    </div>
@endforeach
