{{-- Theo dòng luật (ADR-0039 D5.3): each rule line of the newest version that draws, how often its questions were met in
     the official attempts and how often they were right; a weak line shows where learners need work. --}}
<section class="mk-section" aria-labelledby="assessment-statistics-draw-title" data-statistics-draw>
    <div class="ui-summary-head">
        <div>
            <h2 id="assessment-statistics-draw-title" class="ui-passage-section-title">{{ __('lf.LF_assessment_draw_statistics_lines') }}</h2>
            <p class="ui-caption">{{ __('lf.LF_assessment_draw_statistics_lines_help', ['version' => $stats['draw']['version_no']]) }}</p>
        </div>
    </div>
    <div class="mk-table-scroll" role="region" aria-label="{{ __('lf.LF_assessment_draw_statistics_lines') }}" tabindex="0">
        <table class="ui-asm-table ui-asm-table--even">
            <colgroup>
                <col class="mk-col-sequence">
                <col>
                <col class="ui-asm-col-figure">
                <col class="ui-asm-col-figure">
            </colgroup>
            <thead>
                <tr>
                    <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_draw_statistics_line') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_draw_statistics_seen') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_rate_heading') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($stats['draw']['lines'] as $line)
                    <tr data-draw-line="{{ $line['line'] }}">
                        <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $line['line'] }}</td>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_draw_statistics_line') }}">
                            {{ \App\Services\Assessment\AssessmentDrawRules::label($line['rule'], $drawNames) }}
                            <p class="ui-caption">{{ trans_choice('lf.LF_assessment_quiz_totals', $line['rule']['count'], ['count' => $line['rule']['count'], 'points' => \App\Support\ScoreNumber::format($line['rule']['count'] * (float) $line['rule']['points'])]) }}</p>
                        </td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_draw_statistics_seen') }}">{{ $line['seen'] }}</td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_rate_heading') }}">{{ $percent($line['rate']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
