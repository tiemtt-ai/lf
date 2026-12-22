{{-- Theo vị trí (ADR-0042 D7.1): each position with câu tương đương in the newest version that has them, how many questions
     it may show, how often it was answered in the official attempts and how often right, whichever question showed. --}}
<section class="mk-section" aria-labelledby="assessment-statistics-variants-title" data-statistics-variants>
    <div class="ui-summary-head">
        <div>
            <h2 id="assessment-statistics-variants-title" class="ui-passage-section-title ui-field__label--tip">
                <span>{{ __('lf.LF_assessment_variant_statistics') }}</span>
                <x-info-tip :text="__('lf.LF_assessment_variant_statistics_help', ['version' => $stats['variants']['version_no']])" />
            </h2>
        </div>
    </div>
    <div class="mk-table-scroll" role="region" aria-label="{{ __('lf.LF_assessment_variant_statistics') }}" tabindex="0">
        <table class="ui-asm-table ui-asm-table--even">
            <colgroup>
                <col class="mk-col-sequence">
                <col>
                <col class="ui-asm-col-figure">
                <col class="ui-asm-col-figure">
                <col class="ui-asm-col-figure">
            </colgroup>
            <thead>
                <tr>
                    <th scope="col" class="mk-sequence">{{ __('lf.LF_assessment_variant_statistics_position') }}</th>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_type') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_variant_statistics_candidates') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_answered') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_rate_heading') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($stats['variants']['positions'] as $position)
                    <tr data-variant-position="{{ $position['position'] }}">
                        <td class="mk-sequence" data-label="{{ __('lf.LF_assessment_variant_statistics_position') }}">{{ $position['position'] }}</td>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_type') }}">
                            {{ __('lf.LF_assessment_question_type_'.$position['type']) }}
                            {{-- D7.5: each question of the position, on the attempts that showed it. --}}
                            <details class="ui-variant-position" data-variant-position-questions>
                                <summary class="ui-link-button cursor-interaction">{{ __('lf.LF_assessment_variant_statistics_open', ['count' => $position['candidates']]) }}</summary>
                                <ol>
                                    @foreach ($position['questions'] as $question)
                                        <li>
                                            <span class="mk-name-text" title="{{ $question['prompt'] }}">{{ $question['prompt'] }}</span>
                                            <span class="ui-caption">
                                                {{ $question['original'] ? __('lf.LF_assessment_variant_original') : __('lf.LF_assessment_variant_label') }}
                                                · {{ __('lf.LF_assessment_variant_statistics_seen', ['count' => $question['seen']]) }}
                                                · {{ $percent($question['rate']) }}
                                            </span>
                                        </li>
                                    @endforeach
                                </ol>
                            </details>
                        </td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_variant_statistics_candidates') }}">{{ $position['candidates'] }}</td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_answered') }}">{{ $position['seen'] }}</td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_rate_heading') }}">{{ $percent($position['rate']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
