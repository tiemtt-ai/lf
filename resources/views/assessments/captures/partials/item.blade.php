{{-- One question or passage waiting for its author, or already decided. --}}
@php
    use App\Services\Assessment\AssessmentMarkup;
    $open = $capture->status === 'review';
    $content = $item->content;
    $urls = collect($item->figures)->mapWithKeys(fn (array $frame, int $i) => [$i + 1 => ['url' => route($routePrefix.'.figures.show',
        ['id' => $capture->id, 'itemId' => $item->id, 'index' => $i, 'v' => substr(md5(json_encode($frame)), 0, 10)])]])->all();
@endphp
<article @class(['mk-section', 'ui-capture-item', 'ui-capture-item--passage' => $item->item_kind === 'passage', 'ui-capture-item--child' => $item->parent_id,
             'is-flagged' => $item->status === 'pending' && $item->flags !== [], 'is-'.$item->status])
         data-capture-item="{{ $item->id }}" data-page="{{ $item->page_no }}" data-figures="{{ json_encode($item->figures) }}">
    <header class="ui-capture-item__head">
        <strong>
            @if ($item->item_kind === 'passage') {{ __('lf.LF_assessment_capture_passage') }}: {{ $content['title'] ?? '' }}
            @else {{ filled($content['number'] ?? '') ? __('lf.LF_assessment_capture_question', ['number' => $content['number']]) : __('lf.LF_assessment_capture_question_plain') }}
            @endif
        </strong>
        @if ($item->item_kind === 'question' && isset($content['question_type']))
            <span class="ui-caption">{{ __('lf.LF_assessment_question_type_'.$content['question_type']) }} · @if (isset($content['cognitive_level'])){{ __('lf.LF_assessment_question_cognitive_'.$content['cognitive_level']) }} · @endif {{ __('lf.LF_assessment_capture_points', ['points' => \App\Support\ScoreNumber::format($content['default_points'])]) }}</span>
        @endif
        @if ($item->page_no)
            <button type="button" class="ui-link-button cursor-interaction" data-capture-goto="{{ $item->page_no }}">{{ __('lf.LF_assessment_capture_page', ['number' => $item->page_no]) }}</button>
        @endif
        @if ($item->status === 'accepted')
            @if ($item->item_kind === 'passage')
                <span class="ui-status ui-status--active">{{ __('lf.LF_assessment_capture_saved') }}</span>
            @elseif ($item->saved_status === null)
                <span class="ui-status ui-status--archived">{{ __('lf.LF_assessment_capture_saved_gone') }}</span>
            @else
                <span @class(['ui-status', 'ui-status--active' => $item->saved_status === 'published', 'ui-status--draft' => $item->saved_status !== 'published'])>{{ __('lf.LF_assessment_capture_saved') }} · {{ __('lf.LF_assessment_question_status_'.$item->saved_status) }}</span>
            @endif
        @elseif ($item->status === 'dismissed')
            <span class="ui-status ui-status--archived">{{ __('lf.LF_assessment_capture_status_dismissed') }}</span>
        @endif
    </header>

    @if ($item->flags !== [] && $item->status !== 'dismissed')
        <ul class="ui-capture-flags">
            @foreach ($item->flags as $flag)
                <li><strong>{{ __('lf.LF_assessment_capture_flag_'.$flag['code']) }}</strong>{{ $flag['note'] !== '' ? ': '.$flag['note'] : '' }}</li>
            @endforeach
        </ul>
    @endif

    @if ($item->status !== 'dismissed')
        <div class="ui-capture-item__body">
            @if ($item->item_kind === 'passage')
                {{ AssessmentMarkup::html($content['content'] ?? '', 'markup', null, $urls) }}
            @else
                @include('assessments.captures.partials.question', ['images' => $urls, 'unanswered' => in_array('no_answer', array_column($item->flags, 'code'), true)])
                @if (filled($content['evidence'] ?? null))
                    <p class="ui-caption">{{ __('lf.LF_assessment_capture_evidence') }}: “{{ $content['evidence'] }}”</p>
                @endif
                @if ($capture->task === 'transcribe' && $item->answer_source !== 'none')
                    <p class="ui-caption">{{ __('lf.LF_assessment_capture_source_'.$item->answer_source) }}</p>
                @endif
            @endif
        </div>
    @endif

    <footer class="ui-capture-item__foot">
        @if ($open && $item->status === 'pending')
            @foreach ($item->figures as $i => $frame)
                <button type="button" class="ui-button cursor-interaction" data-capture-frame="{{ $i }}" data-url="{{ route($routePrefix.'.figures.update', ['id' => $capture->id, 'itemId' => $item->id, 'index' => $i]) }}">
                    <x-backend-icon name="scan" class="ui-icon" />{{ __('lf.LF_assessment_capture_frame', ['number' => $i + 1]) }}
                </button>
            @endforeach
        @endif
        @if ($item->item_kind === 'question' && $open)
            @if ($item->status === 'pending')
                @php $accept = route($routePrefix.'.items.accept', ['id' => $capture->id, 'itemId' => $item->id]); @endphp
                <button type="button" class="ui-button ui-button--danger-outline cursor-interaction" data-capture-action data-url="{{ route($routePrefix.'.items.dismiss', ['id' => $capture->id, 'itemId' => $item->id]) }}">{{ __('lf.LF_assessment_capture_dismiss') }}</button>
                @if ($capture->task === 'variant')
                    <button type="button" class="ui-button cursor-interaction" data-capture-action data-draft="1" data-url="{{ $accept }}">{{ __('lf.LF_assessment_similar_accept_draft') }}</button>
                @endif
                <button type="button" class="ui-button ui-button--outline cursor-interaction" data-capture-action data-capture-then-edit data-url="{{ $accept }}"><x-backend-icon name="square-pen" class="ui-icon" />{{ __('lf.LF_assessment_capture_accept_edit') }}</button>
                <button type="button" class="ui-button ui-button--primary cursor-interaction" data-capture-action data-url="{{ $accept }}"><x-backend-icon name="check" class="ui-icon" />{{ __('lf.LF_assessment_capture_accept') }}</button>
            @elseif ($item->status === 'dismissed')
                <button type="button" class="ui-button cursor-interaction" data-capture-action data-restore="1" data-url="{{ route($routePrefix.'.items.dismiss', ['id' => $capture->id, 'itemId' => $item->id]) }}">{{ __('lf.LF_assessment_capture_restore') }}</button>
            @endif
        @endif
        @if ($item->item_kind === 'question' && $item->status === 'accepted' && $item->saved_status !== null)
            <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-open data-url="{{ route($questionRoute.'.edit', $item->question_id) }}" aria-haspopup="dialog" data-capture-edit>
                <x-backend-icon name="square-pen" class="ui-icon" />{{ __('lf.LF_assessment_question_edit') }}
            </button>
        @endif
    </footer>
</article>
