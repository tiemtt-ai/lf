@php
    // Phân bố xếp loại (ADR-0036 Amendment 1.22, D9.8.10): the official attempts by the label they reached.
    $gradePeak = max(1, max(array_column($stats['grades'], 'count')));
    $gradeShare = fn (float $value) => rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',').'%';
@endphp
<section class="mk-section" aria-labelledby="assessment-statistics-grades-title" data-statistics-grades>
    <div class="ui-summary-head">
        <div>
            <h2 id="assessment-statistics-grades-title" class="ui-passage-section-title ui-field__label--tip">
                <span>{{ __('lf.LF_assessment_grade_distribution') }}</span>
                <x-info-tip :text="__('lf.LF_assessment_grade_distribution_help')" />
            </h2>
            @if ($gradeScale)
                @include('assessments.quizzes.partials.grade-scale-view', ['gradeScale' => $gradeScale->grade_scale, 'gradeKey' => 'statistics-'.$quizId,
                    'gradeVersion' => $gradeScale->version_no, 'gradeTotal' => $gradeScale->total_points, 'gradeCurrent' => null])
            @endif
        </div>
    </div>
    <div class="mk-table-scroll" role="region" aria-label="{{ __('lf.LF_assessment_grade_distribution') }}" tabindex="0">
        <table class="ui-asm-table ui-asm-dist">
            <colgroup>
                <col class="ui-asm-dist__col-band">
                <col class="ui-asm-dist__col-count">
                <col class="ui-asm-dist__col-count">
                <col>
            </colgroup>
            <thead>
                <tr>
                    <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_grade_label') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_grade_count') }}</th>
                    <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_grade_share') }}</th>
                    <th scope="col" class="mk-text-cell"><span class="ui-sr-only">{{ __('lf.LF_assessment_grade_distribution') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($stats['grades'] as $grade)
                    <tr>
                        <th scope="row" class="mk-text-cell">{{ $grade['label'] }}</th>
                        <td class="mk-count-cell">{{ $grade['count'] }}</td>
                        <td class="mk-count-cell">{{ $gradeShare($grade['share']) }}</td>
                        <td class="mk-text-cell" aria-hidden="true">
                            @if ($grade['count'] > 0)
                                <span class="ui-asm-dist__bar" style="--ui-asm-dist: {{ round($grade['count'] / $gradePeak * 100, 1) }}%" title="{{ $grade['label'] }}: {{ $grade['count'] }}"></span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
