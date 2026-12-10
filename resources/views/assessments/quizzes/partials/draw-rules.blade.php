{{--
    Bốc câu mỗi lượt (ADR-0039 D2, D6): the rule lines of the draft, read-only, each with what the bank lets it draw now;
    Sửa luật opens the editor. The notes say what is drawn and why Tự luận, Nói and passage questions are not.
--}}
@php
    $trimPoints = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
@endphp
{{-- One live region: saving Sửa luật refreshes the totals, the table and the notes together. --}}
<div data-ui-live-region="draw">
<div class="mk-tablebar">
    <div>
        <h2 id="assessment-quiz-questions-title" class="ui-passage-section-title">{{ __('lf.LF_assessment_draw_rules') }}</h2>
        <p class="ui-caption">{{ __('lf.LF_assessment_draw_per_attempt', ['count' => $itemCount, 'points' => str_replace('.', ',', $trimPoints($totalPoints))]) }}</p>
    </div>
    @unless ($quiz->status === 'archived')
        <div class="mk-table-top__actions">
            <button type="button" class="ui-button ui-button--outline cursor-interaction" data-ui-dialog-form-open
                    data-ui-dialog-form-for="assessment-quiz-page"
                    data-url="{{ route($routePrefix.'.draw-rules.edit', $quiz->id) }}" aria-haspopup="dialog">
                <x-backend-icon name="square-pen" class="ui-icon" />
                {{ __('lf.LF_assessment_draw_edit') }}
            </button>
        </div>
    @endunless
</div>
<p class="ui-caption ui-draw-kinds">
    {{ __('lf.LF_assessment_draw_kinds') }}
    <x-info-tip :text="__('lf.LF_assessment_draw_kinds_tip')" :label="__('lf.LF_assessment_draw_kinds_label')" />
</p>
<div class="mk-table-scroll" role="region" aria-label="{{ __('lf.LF_assessment_draw_rules') }}" tabindex="0">
    <table class="ui-draw-rules" aria-labelledby="assessment-quiz-questions-title" data-assessment-draw-rules>
        <thead>
            <tr>
                <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_category') }}</th>
                <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_level') }}</th>
                <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_skill') }}</th>
                <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_draw_count') }}</th>
                <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_draw_points') }}</th>
                <th scope="col" class="mk-count-cell">
                    {{ __('lf.LF_assessment_draw_bank') }}
                    <x-info-tip :text="__('lf.LF_assessment_draw_bank_tip')" :label="__('lf.LF_assessment_draw_bank')" />
                </th>
            </tr>
        </thead>
        <tbody>
            @forelse ($drawRules as $i => $line)
                @php $found = $drawCounts[$i + 1] ?? 0; @endphp
                <tr data-assessment-draw-line="{{ $i + 1 }}">
                    <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $i + 1 }}</td>
                    <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_category') }}">
                        {{ $line['category_id'] === null ? __('lf.LF_assessment_draw_all_categories') : ($categoryNames[$line['category_id']] ?? '#'.$line['category_id']) }}
                    </td>
                    <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_level') }}">
                        {{ $line['difficulty'] === null ? __('lf.LF_assessment_draw_all') : __('lf.LF_assessment_question_level_'.$line['difficulty']) }}
                    </td>
                    <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_skill') }}">
                        {{ $line['skill'] === null ? __('lf.LF_assessment_draw_all') : __('lf.LF_assessment_question_skill_'.$line['skill']) }}
                    </td>
                    <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_draw_count') }}">{{ $line['count'] }}</td>
                    <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_draw_points') }}">{{ str_replace('.', ',', $trimPoints($line['points'])) }}</td>
                    <td @class(['mk-count-cell', 'ui-draw-bank', 'is-short' => $found < $line['count']]) data-label="{{ __('lf.LF_assessment_draw_bank') }}">
                        {{ __('lf.LF_assessment_draw_bank_count', ['count' => $found]) }}
                    </td>
                </tr>
            @empty
                <tr class="mk-empty-row">
                    <td class="mk-empty" colspan="7">
                        <div role="status">
                            <strong>{{ __('lf.LF_assessment_draw_empty') }}</strong>
                            <p class="ui-caption">{{ __('lf.LF_assessment_draw_empty_help') }}</p>
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="ui-draw-foot">
    <p class="ui-caption">{{ __('lf.LF_assessment_draw_unseen_note') }}</p>
    @if (collect($drawRules)->contains(fn ($line, $i) => ($drawCounts[$i + 1] ?? 0) < $line['count']))
        <p class="ui-quiz-notice" role="status" data-assessment-draw-short>
            <x-backend-icon name="circle-alert" class="ui-icon" />
            {{ __('lf.LF_assessment_draw_short_note') }}
        </p>
    @endif
</div>
</div>
