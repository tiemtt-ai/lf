{{-- What is left to decide, and the two buttons for all of it. --}}
<section class="mk-section ui-capture-bar">
    <p class="ui-capture-bar__text" role="status">
        <strong>{{ trans_choice('lf.LF_assessment_capture_count_total', $counts['total'], ['count' => $counts['total']]) }}</strong>
        · {{ __('lf.LF_assessment_capture_count_accepted', ['count' => $counts['accepted']]) }}
        · {{ __('lf.LF_assessment_capture_count_flagged', ['count' => $counts['flagged']]) }}
        · {{ __('lf.LF_assessment_capture_count_clean', ['count' => $counts['clean']]) }}
    </p>
    <div class="mk-table-top__actions">
        @if ($capture->status === 'review')
            @if ($counts['clean'] > 0)
                <button type="button" class="ui-button ui-button--outline cursor-interaction" data-capture-action data-url="{{ route($routePrefix.'.accept-clean', $capture->id) }}">
                    <x-backend-icon name="check-check" class="ui-icon" />{{ __('lf.LF_assessment_capture_accept_clean', ['count' => $counts['clean']]) }}
                </button>
            @endif
            @unless ($origin)
            <button type="button" class="ui-button ui-button--primary cursor-interaction" data-capture-quiz-open data-capture-pending="{{ $counts['pending'] }}"
                    data-confirm-title="{{ __('lf.LF_assessment_capture_quiz') }}"
                    data-confirm-message="{{ trans_choice('lf.LF_assessment_capture_quiz_pending', $counts['pending'], ['count' => $counts['pending']]) }}"
                    data-confirm-label="{{ __('lf.LF_assessment_capture_quiz_continue') }}" @disabled($counts['ready'] === 0)>
                <x-backend-icon name="plus" class="ui-icon" />{{ __('lf.LF_assessment_capture_quiz_count', ['count' => $counts['ready']]) }}
            </button>
            @endunless
        @elseif ($capture->quiz_id)
            <a class="ui-button ui-button--primary cursor-interaction" href="{{ route(\Illuminate\Support\Str::beforeLast($routePrefix, '.').'.show', ['id' => $capture->quiz_id]) }}">{{ __('lf.LF_assessment_capture_quiz_view') }}</a>
        @endif
        @if ($origin)
            <a class="ui-button cursor-interaction" href="{{ $origin }}">{{ __(isset($capture->options['quiz_id']) ? 'lf.LF_assessment_similar_open_quiz' : 'lf.LF_assessment_similar_open_group') }}</a>
        @endif
        @include('assessments.captures.partials.delete', ['rowIcon' => false])
    </div>
</section>
