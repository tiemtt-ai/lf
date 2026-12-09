@php
    // Thống kê of a Bài thi tổ hợp (ADR-0036 D5.10): the spread of total scores, then each stage and its chosen quizzes.
    $points = fn ($value) => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $bands = \App\Services\Assessment\AssessmentStatisticsService::BANDS;
    $peak = max(1, max($stats['distribution']));
@endphp
<section class="mk-section" aria-labelledby="assessment-statistics-distribution-title">
    <div class="ui-summary-head">
        <div>
            {{-- Each section says what it counts in a tip by its heading, as the other pages do (rà Kiểm tra 2026-12-09). --}}
            <h2 id="assessment-statistics-distribution-title" class="ui-passage-section-title ui-field__label--tip">
                <span>{{ __('lf.LF_assessment_statistics_distribution') }}</span>
                <x-info-tip :text="__('lf.LF_assessment_statistics_distribution_help')" />
            </h2>
        </div>
    </div>
    <div class="mk-table-scroll" data-ui-live-region="distribution" role="region" aria-label="{{ __('lf.LF_assessment_statistics_distribution') }}" tabindex="0">
        <table class="ui-asm-table ui-asm-dist">
            <colgroup>
                <col class="ui-asm-dist__col-band">
                <col class="ui-asm-dist__col-count">
                <col>
            </colgroup>
            <thead>
                <tr>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_statistics_band') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_attempts') }}</th>
                    <th scope="col" class="mk-text-cell"><span class="ui-sr-only">{{ __('lf.LF_assessment_statistics_distribution') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($stats['distribution'] as $i => $count)
                    @php $label = __('lf.LF_assessment_statistics_band_value', ['from' => $i * (100 / $bands), 'to' => ($i + 1) * (100 / $bands)]); @endphp
                    <tr>
                        <th scope="row" class="mk-text-cell">{{ $label }}</th>
                        <td class="mk-count-cell">{{ $count }}</td>
                        <td class="mk-text-cell" aria-hidden="true">
                            @if ($count > 0)
                                <span class="ui-asm-dist__bar" style="--ui-asm-dist: {{ round($count / $peak * 100, 1) }}%" title="{{ $label }}: {{ $count }}"></span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="mk-section" aria-labelledby="assessment-statistics-stages-title">
    <div class="ui-summary-head">
        <div>
            @php
                $stagesHelp = __('lf.LF_assessment_statistics_stages_help')
                    ."\n• ".__('lf.LF_assessment_statistics_skipped')."\t".__('lf.LF_assessment_statistics_skipped_help')
                    // Always listed: picking another exam swaps the table only, not this heading.
                    ."\n• ".__('lf.LF_assessment_statistics_eliminated')."\t".__('lf.LF_assessment_statistics_eliminated_help')
                    ."\n".__('lf.LF_assessment_statistics_choices_help');
            @endphp
            <h2 id="assessment-statistics-stages-title" class="ui-passage-section-title ui-field__label--tip">
                <span>{{ __('lf.LF_assessment_statistics_stages') }}</span>
                <x-info-tip class="lf-info-tip--wide" :text="$stagesHelp" />
            </h2>
        </div>
    </div>
    <div class="mk-table-scroll" data-ui-live-region="stages" role="region" aria-label="{{ __('lf.LF_assessment_statistics_stages') }}" tabindex="0">
        <table class="ui-asm-table ui-asm-table--stats">
            <colgroup>
                <col>
                <col class="ui-asm-col-score">
                <col class="ui-asm-col-score">
                <col class="ui-asm-col-score">
                <col class="ui-asm-col-attempts">
                @if ($hasEliminatory = collect($stats['stages'])->contains(fn ($stage) => $stage['eliminated'] !== null))
                    <col class="ui-asm-col-attempts">
                @endif
            </colgroup>
            <thead>
                <tr>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_statistics_stage') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_stage_max') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_average') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_range') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_skipped') }}</th>
                    @if ($hasEliminatory)
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_eliminated') }}</th>
                    @endif
                </tr>
            </thead>
            @forelse ($stats['stages'] as $stage)
                <tbody>
                    <tr>
                        <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_statistics_stage') }}">
                            <span class="mk-name-line"><span class="mk-name-text">{{ __('lf.LF_assessment_composite_stage_number', ['number' => $stage['stage_no']]) }}: {{ $stage['title'] }}</span></span>
                            @if ($stage['count'] > 0)
                                <p class="ui-caption">{{ trans_choice('lf.LF_assessment_statistics_based_on', $stage['count'], ['count' => $stage['count']]) }}</p>
                            @endif
                        </td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_stage_max') }}">{{ $points($stage['max']) }}</td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_average') }}">{{ $points($stage['average']) }}</td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_range') }}">{{ $points($stage['lowest']) }} – {{ $points($stage['highest']) }}</td>
                        <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_skipped') }}">{{ $stage['skipped'] }}</td>
                        @if ($hasEliminatory)
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_eliminated') }}">{{ $stage['eliminated'] ?? '—' }}</td>
                        @endif
                    </tr>
                    @foreach ($stage['choices'] ?? [] as $choice)
                        <tr class="ui-asm-stats-choice">
                            <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_statistics_choice') }}">
                                <span class="mk-name-line"><span class="mk-name-text" title="{{ $choice['title'] }}">{{ $choice['title'] }}</span></span>
                                <p class="ui-caption">{{ trans_choice('lf.LF_assessment_statistics_chosen', $choice['chosen'], ['count' => $choice['chosen']]) }}</p>
                            </td>
                            <td class="mk-count-cell"></td>
                            <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_average') }}">{{ $percent($choice['average']) }}</td>
                            <td class="mk-count-cell"></td>
                            <td class="mk-count-cell"></td>
                            @if ($hasEliminatory)
                                <td class="mk-count-cell"></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody>
                    <tr class="mk-empty-row">
                        <td class="mk-empty" colspan="5"><div role="status"><strong>{{ __('lf.LF_assessment_statistics_empty') }}</strong></div></td>
                    </tr>
                </tbody>
            @endforelse
        </table>
    </div>
</section>
