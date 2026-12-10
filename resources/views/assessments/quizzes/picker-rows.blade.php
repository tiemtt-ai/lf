@php
    $searchText = fn (...$parts) => mb_strtolower(implode(' ', array_filter($parts)));
    $userId = (int) auth()->id();
@endphp
{{-- Rows of the Thêm câu hỏi popup: on opening, and the matches of the whole bank its filter appends to a cut list. --}}
@if ($kind === 'passages')
    @foreach ($rows as $passage)
        @php $text = $searchText($passage->title, $passage->category_name); @endphp
        <label class="ui-pick-row cursor-interaction" data-search="{{ $text }}" data-mine="{{ (int) $passage->created_by === $userId ? 1 : 0 }}"
               data-shared="{{ $passage->is_shared ? 1 : 0 }}" x-show="show($el)">
            <input type="checkbox" class="ui-bulk-box" name="passage_ids[]" value="{{ $passage->id }}">
            <span>
                <span class="mk-name-line"><span class="ui-passage-prompt">{{ $passage->title }}</span>@if ($passage->is_shared)<span class="ui-shared-badge">{{ __('lf.LF_assessment_share_badge') }}</span>@endif</span>
                <span class="ui-caption">{{ $passage->skill_type ? __('lf.LF_assessment_question_skill_'.$passage->skill_type) : __('lf.LF_assessment_question_not_set') }} · {{ $passage->category_name ?? __('lf.LF_assessment_question_no_category') }}</span>
            </span>
            <span class="ui-caption">{{ trans_choice('lf.LF_assessment_quiz_picker_ready_count', (int) $passage->ready_count, ['count' => $passage->ready_count]) }}</span>
        </label>
    @endforeach
@else
    @foreach ($rows as $question)
        @php $text = $searchText($question->prompt, $question->category_name, __('lf.LF_assessment_question_type_'.$question->question_type)); @endphp
        <label class="ui-pick-row cursor-interaction" data-search="{{ $text }}" data-mine="{{ (int) $question->created_by === $userId ? 1 : 0 }}"
               data-shared="{{ $question->is_shared ? 1 : 0 }}" x-show="show($el)">
            <input type="checkbox" class="ui-bulk-box" name="question_ids[]" value="{{ $question->id }}">
            <span>
                <span class="mk-name-line"><span class="ui-passage-prompt">{{ $question->prompt }}</span>@if ($question->is_shared)<span class="ui-shared-badge">{{ __('lf.LF_assessment_share_badge') }}</span>@endif</span>
                <span class="ui-caption">{{ __('lf.LF_assessment_question_type_'.$question->question_type) }} · {{ $question->category_name ?? __('lf.LF_assessment_question_no_category') }}</span>
            </span>
            {{-- The popup shows the quota points of the chosen section instead, when it has some (rà UI 2026-12-03). --}}
            @php $own = __('lf.LF_assessment_quiz_points_value', ['points' => rtrim(rtrim(number_format((float) $question->default_points, 2, '.', ''), '0'), '.')]); @endphp
            <span class="ui-caption" data-points="{{ $own }}" x-text="points($el.dataset.points)">{{ ($quota ?? null) !== null ? __('lf.LF_assessment_quiz_points_quota', ['points' => $quota]) : $own }}</span>
        </label>
    @endforeach
@endif
