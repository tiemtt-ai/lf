@php
    $searchText = fn (...$parts) => mb_strtolower(implode(' ', array_filter($parts)));
    $userId = (int) auth()->id();
    $isAdmin = auth()->user()?->role === 'customer_admin';
    // Lọc Được chia sẻ (ADR-0041 D6.4): what someone else shared with a teacher; what reaches anyone, for an admin.
    $sharedFlag = fn (object $row) => $isAdmin ? ($row->is_shared || (int) $row->share_people > 0) : (int) $row->created_by !== $userId;
    $badge = fn (object $row) => \App\Services\Assessment\AssessmentSharing::badge((bool) $row->is_shared, (int) $row->share_people, $isAdmin || (int) $row->created_by === $userId);
@endphp
{{-- Rows of the Thêm câu hỏi popup: on opening, and the matches of the whole bank its filter appends to a cut list. --}}
@if ($kind === 'passages')
    @foreach ($rows as $passage)
        @php $text = $searchText($passage->title, $passage->category_name); @endphp
        <label class="ui-pick-row cursor-interaction" data-search="{{ $text }}" data-mine="{{ (int) $passage->created_by === $userId ? 1 : 0 }}"
               data-shared="{{ $sharedFlag($passage) ? 1 : 0 }}" x-show="show($el)">
            <input type="checkbox" class="ui-bulk-box" name="passage_ids[]" value="{{ $passage->id }}">
            <span>
                <span class="mk-name-line"><span class="ui-passage-prompt">{{ $passage->title }}</span>@if ($badge($passage))<span class="ui-shared-badge">{{ $badge($passage) }}</span>@endif</span>
                <span class="ui-caption">{{ $passage->skill_type ? __('lf.LF_assessment_question_skill_'.$passage->skill_type) : __('lf.LF_assessment_question_not_set') }} · {{ $passage->category_name ?? __('lf.LF_assessment_question_no_category') }}</span>
            </span>
            <span class="ui-caption">{{ trans_choice('lf.LF_assessment_quiz_picker_ready_count', (int) $passage->ready_count, ['count' => $passage->ready_count]) }}</span>
        </label>
    @endforeach
@else
    @foreach ($rows as $question)
        @php $text = $searchText($question->prompt, $question->category_name, __('lf.LF_assessment_question_type_'.$question->question_type)); @endphp
        <label class="ui-pick-row cursor-interaction" data-search="{{ $text }}" data-mine="{{ (int) $question->created_by === $userId ? 1 : 0 }}"
               data-shared="{{ $sharedFlag($question) ? 1 : 0 }}" x-show="show($el)">
            <input type="checkbox" class="ui-bulk-box" name="question_ids[]" value="{{ $question->id }}">
            <span>
                <span class="mk-name-line"><span class="ui-passage-prompt">{{ $question->prompt }}</span>@if ($badge($question))<span class="ui-shared-badge">{{ $badge($question) }}</span>@endif</span>
                <span class="ui-caption">{{ __('lf.LF_assessment_question_type_'.$question->question_type) }} · {{ $question->category_name ?? __('lf.LF_assessment_question_no_category') }}</span>
            </span>
            {{-- The popup shows the quota points of the chosen section instead, when it has some (rà UI 2026-12-03). --}}
            @php $own = __('lf.LF_assessment_quiz_points_value', ['points' => rtrim(rtrim(number_format((float) $question->default_points, 2, '.', ''), '0'), '.')]); @endphp
            <span class="ui-caption" data-points="{{ $own }}" x-text="points($el.dataset.points)">{{ ($quota ?? null) !== null ? __('lf.LF_assessment_quiz_points_quota', ['points' => $quota]) : $own }}</span>
        </label>
    @endforeach
@endif
