{{--
    Rời trang khi thi (ADR-0036 D10.7.5): how often and how long the student left the exam page, and each leave. Shown
    for an exam only; `$leaves` is a summary of AssessmentAttemptLeaveService::summaries(), or null when there was none.
--}}
@php
    $duration = fn (int $seconds) => $seconds >= 60
        ? __('lf.LF_assessment_result_leave_minutes', ['minutes' => intdiv($seconds, 60), 'seconds' => $seconds % 60])
        : __('lf.LF_assessment_result_leave_seconds', ['count' => $seconds]);
    $time = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i:s');
    // Back the same day: the time alone.
    $until = fn ($from, $to) => \Illuminate\Support\Carbon::parse($to)->isSameDay(\Illuminate\Support\Carbon::parse($from))
        ? \Illuminate\Support\Carbon::parse($to)->format('H:i:s') : $time($to);
@endphp
<div class="ui-summary__item" data-assessment-leaves>
    <dt>{{ __('lf.LF_assessment_result_leaves') }}</dt>
    <dd>
        @if ($leaves)
            <span class="ui-asm-leaves__count">{{ trans_choice('lf.LF_assessment_result_leaves_summary', $leaves->count, ['count' => $leaves->count, 'duration' => $duration($leaves->seconds)]) }}</span>
            <details class="ui-asm-leaves">
                <summary class="ui-caption">{{ __('lf.LF_assessment_result_leaves_list') }}</summary>
                <ol class="ui-caption">
                    @foreach ($leaves->leaves as $leave)
                        <li>{{ $time($leave->left_at) }} – {{ $leave->returned_at ? $until($leave->left_at, $leave->returned_at) : __('lf.LF_assessment_result_leave_open') }} ({{ $duration((int) $leave->seconds) }})</li>
                    @endforeach
                </ol>
            </details>
        @else
            {{ __('lf.LF_assessment_result_leaves_none') }}
        @endif
        <span class="ui-caption ui-framework-description">{{ __('lf.LF_assessment_result_leaves_help') }}</span>
    </dd>
</div>
