@extends('layouts.backend')

@section('title', __('lf.LF_assessment_statistics_tab'))
@section('page_title', __('lf.LF_navigation_menu_assessment_results'))

@section('page_title_hidden', '1')

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js', 'resources/js/admin-ui-kit-dialog-form.js'])
@endsection

@section('content')
@php
    // Decimal mark of the language, as elsewhere (16,7% in Vietnamese; rà UI 2026-12-17).
    $percent = fn ($value) => $value === null ? '—' : \App\Support\ScoreNumber::format($value, 1).'%';
    $trim = \App\Support\ScoreNumber::format(...);
    $levelClass = ['easy' => 'ui-status--active', 'medium' => '', 'hard' => 'ui-status--danger'];
    $summary = $stats['summary'] ?? null;
@endphp
<div id="assessment-result-statistics" class="lf-admin-ui lf-admin-ui--list" data-assessment-section="results" data-ui-dialog-form-scope>
    <x-ui-list-toasts />
    {{-- The three tabs share one heading text so the tab row stays put; how Thống kê counts sits under the quiz picker (rà Thống kê 2026-12-06). --}}
    <x-ui-list-head :title="__('lf.LF_navigation_menu_assessment_results')" :text="__('lf.LF_assessment_results_help')" />

    @include('assessments.results.partials.tabs', ['activeTab' => 'statistics'])

    @if ($quizzes->isEmpty())
        <section class="mk-section">
            <div class="mk-empty" role="status">
                <strong>{{ __('lf.LF_assessment_statistics_empty') }}</strong>
                <p class="ui-caption">{{ __('lf.LF_assessment_statistics_empty_help') }}</p>
            </div>
        </section>
    @else
        <section class="mk-section ui-asm-stats-summary" aria-labelledby="assessment-statistics-summary-title">
            <div class="mk-tablebar mk-tablebar--filters">
                <form class="mk-filter-form" method="GET" action="{{ route($routePrefix.'.statistics') }}" data-ui-live-filter>
                    <div class="ui-field mk-search ui-asm-stats-quiz">
                        <label class="ui-field__label ui-sr-only" for="assessment-statistics-quiz">{{ __('lf.LF_assessment_registration_quiz') }}</label>
                        <select id="assessment-statistics-quiz" name="quiz_id" data-ui-kit-select
                                data-ui-empty-label="{{ __('lf.LF_assessment_category_no_options') }}">
                            @foreach ($quizzes as $quiz)
                                <option value="{{ $quiz->id }}" @selected($quizId === (int) $quiz->id)>{{ $quiz->title }}</option>
                            @endforeach
                        </select>
                    </div>
                </form>
                <p class="ui-caption ui-asm-stats-help">{{ __('lf.LF_assessment_statistics_help') }}</p>
            </div>

            <div data-ui-live-region="summary">
                <h2 id="assessment-statistics-summary-title" class="ui-sr-only">{{ __('lf.LF_assessment_statistics_summary') }}</h2>
                <dl class="ui-summary ui-asm-stats">
                    <div class="ui-summary__item">
                        <dt>{{ __('lf.LF_assessment_statistics_submitted') }}</dt>
                        <dd>
                            {{ $summary['submitted'] }}
                            <span class="ui-caption">{{ trans_choice('lf.LF_assessment_statistics_attempt_count', $summary['attempts'], ['count' => $summary['attempts']]) }}</span>
                            @if ($summary['pending'] > 0)
                                <span class="ui-caption">{{ trans_choice('lf.LF_assessment_statistics_pending', $summary['pending'], ['count' => $summary['pending']]) }}</span>
                            @endif
                        </dd>
                    </div>
                    <div class="ui-summary__item">
                        <dt>{{ __('lf.LF_assessment_statistics_average') }}</dt>
                        <dd>
                            {{-- In the test's points, the rate under it, labelled (rà UI 2026-12-17). --}}
                            @if ($summary['average_points'] !== null)
                                {{ $trim($summary['average_points']) }} / {{ $trim($summary['max']) }}
                                <span class="ui-caption ui-stat-rate" data-stat-rate>{{ __('lf.LF_assessment_learner_score_rate_label') }} {{ $percent($summary['average']) }}
                                    <x-info-tip :text="__('lf.LF_assessment_learner_score_rate_help')" /></span>
                            @else
                                {{ $percent($summary['average']) }}
                            @endif
                            @if ($summary['graded'] === 0)
                                <span class="ui-caption">{{ __('lf.LF_assessment_statistics_none_graded') }}</span>
                            @elseif ($summary['pending'] > 0)
                                <span class="ui-caption">{{ trans_choice('lf.LF_assessment_statistics_based_on', $summary['graded'], ['count' => $summary['graded']]) }}</span>
                            @endif
                        </dd>
                    </div>
                    <div class="ui-summary__item">
                        <dt>{{ __('lf.LF_assessment_statistics_range') }}</dt>
                        <dd>
                            @if ($summary['lowest_points'] !== null)
                                {{ $trim($summary['lowest_points']) }} – {{ $trim($summary['highest_points']) }} / {{ $trim($summary['max']) }}
                                <span class="ui-caption ui-stat-rate">{{ __('lf.LF_assessment_learner_score_rate_label') }} {{ $percent($summary['lowest']) }} – {{ $percent($summary['highest']) }}</span>
                            @else
                                {{ $percent($summary['lowest']) }} – {{ $percent($summary['highest']) }}
                            @endif
                        </dd>
                    </div>
                    <div class="ui-summary__item">
                        <dt>{{ __('lf.LF_assessment_statistics_pass_rate') }}</dt>
                        <dd>
                            {{ $percent($summary['pass_rate']) }}
                            @if ($summary['pass_rate'] === null)
                                <span class="ui-caption">{{ __('lf.LF_assessment_statistics_pass_rate_none') }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>
        </section>

        @if (($stats['grades'] ?? []) !== [])
            @include('assessments.results.partials.grade-statistics')
        @endif

        @if ($composite)
            @include('assessments.results.partials.composite-statistics')
        @else
        @if (($stats['draw'] ?? null) !== null)
            @include('assessments.results.partials.draw-statistics')
        @endif
        @if (($stats['variants'] ?? null) !== null)
            @include('assessments.results.partials.variant-statistics')
        @endif
        <section class="mk-section" aria-labelledby="assessment-statistics-questions-title">
            <div class="ui-summary-head">
                <div>
                    {{-- What the columns mean, in a tip by the heading as the other pages explain a section (rà Kiểm tra 2026-12-09). --}}
                    <h2 id="assessment-statistics-questions-title" class="ui-passage-section-title ui-field__label--tip">
                        <span>{{ __('lf.LF_assessment_statistics_questions') }}</span>
                        <x-info-tip class="lf-info-tip--wide" :text="__('lf.LF_assessment_statistics_questions_help', ['easy' => (int) \App\Services\Assessment\AssessmentStatisticsService::EASY_AT, 'hard' => (int) \App\Services\Assessment\AssessmentStatisticsService::HARD_AT, 'min' => \App\Services\Assessment\AssessmentStatisticsService::MIN_FOR_LEVEL])" />
                    </h2>
                    {{-- The rows read fully graded students only: say so while some wait, or "3 đã nộp" above and "2" per question look wrong. A live region, so it follows the quiz picked. --}}
                    <p class="ui-caption ui-asm-stats-counted" data-ui-live-region="questions-counted">@if ($summary['pending'] > 0){{ __('lf.LF_assessment_statistics_questions_counted', ['graded' => $summary['graded'], 'pending' => $summary['pending']]) }}@endif</p>
                    @if (($stats['draw'] ?? null) !== null)
                        <p class="ui-caption" data-draw-statistics-note>{{ __('lf.LF_assessment_draw_statistics_note') }}</p>
                    @endif
                </div>
            </div>
            <div class="mk-table-scroll" data-ui-live-region="table" role="region" aria-label="{{ __('lf.LF_assessment_statistics_questions') }}" tabindex="0">
                <table class="ui-asm-table ui-asm-table--stats">
                    <colgroup>
                        <col class="mk-col-sequence">
                        <col>
                        <col class="ui-asm-col-attempts">
                        <col class="ui-asm-col-score">
                        <col class="ui-asm-col-status">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                            <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_question_prompt') }}</th>
                            <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_answered') }}</th>
                            <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_statistics_rate_heading') }}</th>
                            <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_statistics_level') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($stats['questions'] as $row)
                            <tr>
                                <td class="mk-sequence" data-label="{{ __('lf.table_no') }}">{{ $loop->iteration }}</td>
                                <td class="mk-text-cell" data-label="{{ __('lf.LF_assessment_question_prompt') }}">
                                    <span class="mk-name-line"><span class="mk-name-text" title="{{ $row['prompt'] }}">{{ $row['prompt'] }}</span></span>
                                    <p class="ui-caption">
                                        {{ __('lf.LF_assessment_question_type_'.$row['type']) }}
                                        @unless ($row['in_current']) · {{ __('lf.LF_assessment_statistics_old_version') }} @endunless
                                        @if ($row['variant_of_position'] ?? null) · {{ __('lf.LF_assessment_variant_of_position', ['position' => $row['variant_of_position']]) }} @endif
                                        @if ($row['corrected']) · <span data-key-corrected>{{ __('lf.LF_assessment_statistics_corrected') }}</span> @endif
                                        {{-- Sửa đáp án (ADR-0036 Amendment 1.8, D9.6): where a question with an odd rate is seen. --}}
                                        @if ($mayCorrect && $row['correctable'])
                                            · <button type="button" class="ui-link-button cursor-interaction" data-ui-dialog-form-open aria-haspopup="dialog"
                                                      data-url="{{ route($routePrefix.'.corrections.edit', $row['correctable']) }}">{{ __('lf.LF_assessment_correction_title') }}</button>
                                        @endif
                                    </p>
                                </td>
                                <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_answered') }}">
                                    @if ($row['manual'])
                                        {{ $row['counted'] }} / {{ $row['answered'] }}
                                        <p class="ui-caption">{{ __('lf.LF_assessment_statistics_graded_short') }}</p>
                                    @else
                                        {{ $row['answered'] }}
                                    @endif
                                </td>
                                <td class="mk-count-cell" data-label="{{ __('lf.LF_assessment_statistics_rate_heading') }}">
                                    {{ $percent($row['rate']) }}
                                    @if ($row['pending'] > 0)
                                        <p class="ui-caption">{{ trans_choice('lf.LF_assessment_statistics_pending', $row['pending'], ['count' => $row['pending']]) }}</p>
                                    @endif
                                </td>
                                <td class="ux-action-cell" data-label="{{ __('lf.LF_assessment_statistics_level') }}">
                                    @if ($row['level'])
                                        <span @class(array_filter(['ui-status', $levelClass[$row['level']]]))>{{ __('lf.LF_assessment_statistics_level_'.$row['level']) }}</span>
                                    @elseif ($row['rate'] !== null)
                                        <p class="ui-caption">{{ __('lf.LF_assessment_statistics_level_too_few') }}</p>
                                    @else
                                        <span class="mk-na">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr class="mk-empty-row">
                                <td class="mk-empty" colspan="5">
                                    <div role="status"><strong>{{ __('lf.LF_assessment_statistics_empty') }}</strong></div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @endif
    @endif
    {{-- Sửa đáp án (D9.6) opens its form here. --}}
    @include('assessments.passages.partials.dialog-host', ['dialogTitleId' => 'assessment-correction-title'])
</div>
@endsection
