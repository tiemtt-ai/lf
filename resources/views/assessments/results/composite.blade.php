@extends('layouts.backend')

@section('title', __('lf.LF_assessment_result_detail'))
@section('page_title', __('lf.LF_assessment_result_detail'))

@section('page_title_hidden', '1')

@section('page_back')
    <x-page-back-link :href="route($routePrefix.'.index')" :label="__('lf.LF_navigation_menu_assessment_results')" />
@endsection

@section('vite')
    @parent
    @vite(['resources/css/admin/admin-ui-kit.css', 'resources/js/admin-ui-kit-controls.js'])
@endsection

@section('content')
@php
    $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
    $gradingClass = ['pending' => 'ui-status--inactive', 'completed' => 'ui-status--active', 'not_required' => 'ui-status--active'];
@endphp
{{-- Bài thi tổ hợp (ADR-0036 D5): each stage's score from the quizzes taken in it; those are graded on their own pages. --}}
<div id="assessment-result-page" class="lf-admin-ui lf-admin-ui--list" data-assessment-section="results" data-assessment-attempt="{{ $attempt->id }}">
    <x-ui-list-toasts />

    @if ($errors->any())
        <div class="admin-alert admin-alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <x-ui-list-head :title="$attempt->student_name.' · '.$version->title" :text="__('lf.LF_assessment_composite_result_help')" />

    <section class="mk-section ui-result-summary-section" aria-labelledby="assessment-result-summary-title">
        <div class="ui-summary-head">
            <div>
                <h2 id="assessment-result-summary-title">{{ __('lf.LF_assessment_result_summary') }}</h2>
                <p class="ui-caption">{{ __('lf.LF_assessment_composite') }} · {{ __('lf.LF_assessment_quiz_version_number', ['number' => $version->version_no]) }} · {{ __('lf.LF_assessment_result_attempt_no', ['number' => $attempt->attempt_no]) }}</p>
            </div>
            <div class="mk-table-top__actions">
                @if ($attempt->status === 'in_progress')
                    <span class="ui-status ui-status--draft">{{ __('lf.LF_assessment_result_status_in_progress') }}</span>
                @else
                    <span class="ui-status {{ $gradingClass[$attempt->grading_status] ?? '' }}">{{ __('lf.LF_assessment_result_grading_'.$attempt->grading_status) }}</span>
                @endif
            </div>
        </div>
        <dl class="ui-summary ui-quiz-summary ui-result-summary">
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_registration_student') }}</dt>
                <dd>{{ $attempt->student_name }} <span class="ui-caption ui-framework-description" title="{{ $attempt->student_email }}">{{ $attempt->student_email }}</span></dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_result_score') }}</dt>
                <dd>
                    @if ($attempt->score !== null)
                        <span class="ui-result-summary__score">{{ $trim($attempt->score) }} / {{ $trim($attempt->max_score) }}</span> ({{ $trim($attempt->score_percentage) }}%)
                        <span class="ui-caption ui-framework-description">
                            @if ($attempt->passed !== null)
                                {{ $attempt->passed ? __('lf.LF_assessment_result_passed') : __('lf.LF_assessment_result_failed') }}
                                @if ($version->pass_score_percentage !== null)
                                    ({{ __('lf.LF_assessment_result_pass_mark', ['mark' => $trim($version->pass_score_percentage)]) }})
                                @endif
                                {{-- Điểm liệt (ADR-0036 Amendment 1.20, D5.13). --}}
                                @php
                                    $eliminatedStages = $stages->filter(fn ($stage) => (int) $stage->is_eliminated === 1)->pluck('stage_no')->implode(', ');
                                @endphp
                                @if (! $attempt->passed && $eliminatedStages !== '')
                                    · {{ __('lf.LF_assessment_composite_result_eliminated', ['stages' => $eliminatedStages]) }}
                                @endif
                            @elseif ($attempt->status !== 'graded')
                                {{ __('lf.LF_assessment_result_score_provisional') }}
                            @endif
                        </span>
                    @else
                        —
                    @endif
                </dd>
            </div>
            @if ($attempt->grade_label !== null)
                {{-- Xếp loại (ADR-0036 Amendment 1.22, D9.8): the label the graded total reached. --}}
                <div class="ui-summary__item">
                    <dt>{{ __('lf.LF_assessment_grade_label') }}</dt>
                    <dd>
                        <span class="ui-grade-label" data-result-grade>{{ $attempt->grade_label }}</span>
                        @include('assessments.quizzes.partials.grade-scale-view', ['gradeScale' => $version->grade_scale ?? null, 'gradeKey' => 'attempt-'.$attempt->id,
                            'gradeVersion' => $version->version_no ?? null, 'gradeTotal' => $version->total_points ?? null, 'gradeCurrent' => $attempt->grade_label])
                    </dd>
                </div>
            @endif
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_result_started_at') }}</dt>
                <dd>{{ $date($attempt->started_at) }}</dd>
            </div>
            <div class="ui-summary__item">
                <dt>{{ __('lf.LF_assessment_result_submitted_at') }}</dt>
                <dd>{{ $date($attempt->submitted_at) }}</dd>
            </div>
            {{-- The leaves of every stage's quizzes, added up (ADR-0036 D10.7.5). --}}
            @include('assessments.results.partials.leaves', ['leaves' => $leaves])
        </dl>
    </section>

    <section class="mk-section" aria-labelledby="assessment-composite-result-stages">
        <div class="mk-tablebar">
            <h2 id="assessment-composite-result-stages" class="ui-passage-section-title">{{ __('lf.LF_assessment_composite_tab_stages') }}</h2>
        </div>
        <div class="mk-table-scroll" role="region" aria-label="{{ __('lf.LF_assessment_composite_tab_stages') }}" tabindex="0">
            <table aria-labelledby="assessment-composite-result-stages">
                <colgroup>
                    <col class="mk-col-sequence">
                    <col>
                    <col class="mk-col-count">
                    <col class="mk-col-status">
                    <col class="mk-col-action">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="mk-sequence">{{ __('lf.table_no') }}</th>
                        <th scope="col" class="mk-text-cell">{{ __('lf.LF_assessment_registration_quiz') }}</th>
                        <th scope="col" class="mk-count-cell">{{ __('lf.LF_assessment_result_score') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.LF_assessment_category_status') }}</th>
                        <th scope="col" class="ux-action-cell">{{ __('lf.table_actions') }}</th>
                    </tr>
                </thead>
                @foreach ($stages as $stage)
                    <tbody>
                        <tr class="ui-quiz-section-row">
                            <th scope="rowgroup" colspan="2" class="mk-text-cell">
                                <span class="ui-quiz-section-title">{{ __('lf.LF_assessment_composite_stage_number', ['number' => $stage->stage_no]) }}: {{ $stage->version->title }}</span>
                                <span class="ui-caption">
                                    {{ __('lf.LF_assessment_quiz_minutes', ['count' => $stage->version->duration_minutes]) }}
                                    @if ($stage->started_at) · {{ $date($stage->started_at) }} – {{ $date($stage->submitted_at) }} @endif
                                    @if ($stage->interview_due_at !== null)
                                        · {{ __('lf.LF_assessment_composite_stage_type_interview') }}
                                        @if (in_array($stage->submit_reason, ['absent', 'timeout'], true)) · {{ __('lf.LF_assessment_interview_reason_'.$stage->submit_reason) }} @endif
                                    @elseif ($stage->submit_reason === 'timeout') · {{ __('lf.LF_assessment_result_reason_timeout') }} @endif
                                    @if (($stage->version->score_method ?? 'raw') !== 'raw' && $stage->raw_max_score !== null && (float) $stage->raw_max_score > 0)
                                        · {{ __('lf.LF_assessment_composite_result_raw', ['score' => $trim($stage->raw_score), 'max' => $trim($stage->raw_max_score)]) }}
                                    @endif
                                </span>
                            </th>
                            <td class="mk-count-cell"><strong>{{ $stage->score !== null ? $trim($stage->score) : '—' }}</strong> / {{ $trim($stage->max_score) }}
                                @if ((int) $stage->is_eliminated === 1)
                                    <span class="ui-status ui-status--inactive ui-tip" tabindex="0" data-tooltip="{{ __('lf.LF_assessment_composite_tip_eliminated', ['score' => $trim($stage->version->eliminatory_score)]) }}"
                                          aria-description="{{ __('lf.LF_assessment_composite_tip_eliminated', ['score' => $trim($stage->version->eliminatory_score)]) }}" data-tooltip-placement="bottom">{{ __('lf.LF_assessment_composite_stage_eliminated') }}</span>
                                @endif
                            </td>
                            <td class="ux-action-cell">
                                <span @class(['ui-status', 'ui-status--active' => $stage->status === 'submitted', 'ui-status--draft' => $stage->status !== 'submitted'])>{{ __('lf.LF_assessment_composite_stage_status_'.$stage->status) }}</span>
                            </td>
                            <td class="ux-action-cell"></td>
                        </tr>
                        @forelse ($stage->children as $child)
                            <tr>
                                <td class="mk-sequence">{{ $loop->iteration }}</td>
                                <td class="mk-text-cell">{{ $stage->version->items->firstWhere('component_version_id', $child->quiz_version_id)?->title }}</td>
                                <td class="mk-count-cell">{{ $child->score !== null ? $trim($child->score).' / '.$trim($child->max_score) : '—' }}</td>
                                <td class="ux-action-cell">
                                    @if ($child->status === 'in_progress')
                                        <span class="ui-status ui-status--draft">{{ __('lf.LF_assessment_result_status_in_progress') }}</span>
                                    @else
                                        <span class="ui-status {{ $gradingClass[$child->grading_status] ?? '' }}">{{ __('lf.LF_assessment_result_grading_'.$child->grading_status) }}</span>
                                    @endif
                                </td>
                                <td class="ux-action-cell">
                                    @if (in_array((int) $child->id, $reachable, true))
                                        {{-- Chấm on a quiz waiting for grading, as in the list (rà Kết quả 2026-12-09). --}}
                                        @php $gradeChild = $child->status !== 'in_progress' && $child->grading_status === 'pending'; @endphp
                                        <a class="ux-row-edit cursor-interaction" href="{{ route($routePrefix.'.show', $child->id) }}"
                                           aria-label="{{ __($gradeChild ? 'lf.LF_assessment_result_grade' : 'lf.LF_assessment_result_view') }}" data-tooltip="{{ __($gradeChild ? 'lf.LF_assessment_result_grade' : 'lf.LF_assessment_result_view') }}">
                                            <x-backend-icon :name="$gradeChild ? 'square-pen' : 'eye'" class="ui-icon" />
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr class="mk-empty-row">
                                <td class="mk-empty" colspan="5"><div role="status"><p class="ui-caption">{{ $stage->status === 'pending' ? __('lf.LF_assessment_composite_stage_status_pending') : __('lf.LF_assessment_composite_learner_not_chosen') }}</p></div></td>
                            </tr>
                        @endforelse
                    </tbody>
                @endforeach
            </table>
        </div>
    </section>

    @if ($interview)
        @include('assessments.interviews.partials.attempt', ['interviewRoute' => $routePrefix.'.interview'])
    @endif
</div>
@endsection
