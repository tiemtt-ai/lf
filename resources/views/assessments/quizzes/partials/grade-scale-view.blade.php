{{-- Xem thang (ADR-0036 Amendment 1.22, D9.8.12): a small link beside a label opens the whole scale, read only. It is the
     scale the version froze when published; changing it goes to the quiz's settings and counts from the next version, so
     the popup never edits (Owner 2026-12-10).
     In: $gradeScale (JSON), $gradeKey (unique id part), $gradeVersion (version_no), $gradeTotal (the version's points, or
     null), $gradeCurrent (the label to mark, or null), $gradeEditUrl (the quiz's settings, or null when the user may not edit). --}}
@php
    $gradeViewRows = \App\Services\Assessment\GradeScale::decode($gradeScale ?? null);
    $gradeViewShow = fn (float $value) => \App\Services\Assessment\CompositeScoring::show($value);
    $gradeViewTotal = (float) ($gradeTotal ?? 0);
    $gradeViewId = 'assessment-grade-scale-'.$gradeKey;
    $gradeViewCurrent = $gradeCurrent ?? null;
@endphp
@if ($gradeViewRows !== [])
    <span class="ui-grade-view" x-data>
        <button type="button" class="ui-question-sample__link cursor-interaction" aria-haspopup="dialog" data-grade-scale-open
                aria-controls="{{ $gradeViewId }}" x-on:click="document.getElementById(@js($gradeViewId)).showModal()">
            <x-backend-icon name="eye" class="ui-icon" />{{ __('lf.LF_assessment_grade_scale_view') }}
        </button>
        <dialog id="{{ $gradeViewId }}" class="ui-modal ui-grade-view__dialog" aria-labelledby="{{ $gradeViewId }}-title"
                x-on:click.self="$el.close()" data-grade-scale-dialog>
            <div class="ui-grade-view__frame">
                <header class="ui-modal__header">
                    <div>
                        <h3 id="{{ $gradeViewId }}-title">{{ __('lf.LF_assessment_grade_scale_rows') }}</h3>
                        <p class="ui-caption">{{ __('lf.LF_assessment_grade_scale_version', ['version' => $gradeVersion]) }}</p>
                    </div>
                    <button type="button" class="ui-modal__close cursor-interaction" aria-label="{{ __('lf.LF_common_button_close') }}"
                            x-on:click="$el.closest('dialog').close()">×</button>
                </header>
                <div class="ui-modal__body ui-grade-view__body">
                    <div class="ui-table-wrap">
                        <table class="ui-table ui-grade-view__table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('lf.LF_assessment_grade_scale_col_range') }}</th>
                                    <th scope="col">{{ __('lf.LF_assessment_grade_label') }}</th>
                                    @if ($gradeViewTotal > 0)
                                        <th scope="col" class="ui-grade-view__share">{{ __('lf.LF_assessment_grade_scale_col_share') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($gradeViewRows as $index => $gradeRow)
                                    @php
                                        $gradeNext = $gradeViewRows[$index + 1]['from'] ?? null;
                                        $gradeIsCurrent = $gradeViewCurrent !== null && $gradeRow['label'] === $gradeViewCurrent;
                                    @endphp
                                    <tr @class(['is-current' => $gradeIsCurrent]) @if ($gradeIsCurrent) aria-current="true" @endif data-grade-scale-row>
                                        <td>
                                            @if ($gradeNext !== null)
                                                {{ __('lf.LF_assessment_grade_scale_range_to', ['from' => $gradeViewShow($gradeRow['from']), 'to' => $gradeViewShow($gradeNext)]) }}
                                            @elseif ($gradeViewTotal > 0)
                                                {{ __('lf.LF_assessment_grade_scale_range_max', ['from' => $gradeViewShow($gradeRow['from']), 'max' => $gradeViewShow($gradeViewTotal)]) }}
                                            @else
                                                {{ __('lf.LF_assessment_grade_scale_range_up', ['from' => $gradeViewShow($gradeRow['from'])]) }}
                                            @endif
                                        </td>
                                        <td class="ui-grade-view__label">
                                            {{ $gradeRow['label'] }}
                                            @if ($gradeIsCurrent)
                                                <span class="ui-status ui-status--completed">{{ __('lf.LF_assessment_grade_scale_this') }}</span>
                                            @endif
                                        </td>
                                        @if ($gradeViewTotal > 0)
                                            <td class="ui-grade-view__share">≈ {{ $gradeViewShow(round($gradeRow['from'] / $gradeViewTotal * 100, 1)) }}%</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="ui-caption">{{ __('lf.LF_assessment_grade_scale_edit_note') }}</p>
                </div>
                <footer class="ui-modal__footer">
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="$el.closest('dialog').close()">{{ __('lf.LF_common_button_close') }}</button>
                    @if (filled($gradeEditUrl ?? null))
                        <a class="ui-button cursor-interaction" href="{{ $gradeEditUrl }}" data-grade-scale-edit>
                            <x-backend-icon name="square-pen" class="ui-icon" />{{ __('lf.LF_assessment_grade_scale_edit') }}
                        </a>
                    @endif
                </footer>
            </div>
        </dialog>
    </span>
@endif
