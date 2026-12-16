{{-- What the learner can do with a test now: go on, start or start again, or why not. Shared by Bài kiểm tra của tôi
     and Lịch sử làm bài; the caller sets $open, $canStart, $assignmentCancelled, $issue and $left. --}}
@if ($open)
    <a class="student-button" href="{{ route('student.assessments.attempts.show', $open->id) }}">{{ __('lf.LF_assessment_learner_continue') }}</a>
@elseif ($canStart)
    <form method="POST" action="{{ route('student.assessments.start', $registration->id) }}">
        @csrf
        <button class="student-button" type="submit">
            {{ $registration->attempts->isEmpty() ? __('lf.LF_assessment_learner_start') : __('lf.LF_assessment_learner_retry') }}
        </button>
    </form>
    @if ($registration->duration_minutes)
        <p class="student-section-copy">{{ __('lf.LF_assessment_learner_timer_note', ['minutes' => $registration->duration_minutes]) }}</p>
    @endif
@elseif ($assignmentCancelled)
    <p class="student-section-copy">{{ __('lf.LF_assessment_assignment_issue_cancelled') }}</p>
@elseif ($issue && $registration->status === 'active' && $left > 0)
    <p class="student-section-copy">{{ __('lf.LF_assessment_assignment_issue_'.$issue['reason'], ['time' => $issue['at']?->format('d/m/Y H:i')]) }}</p>
@elseif ($registration->status === 'exhausted')
    {{-- No registering again (ADR-0036 D4.9): the number of attempts is a limit; the teacher gives more. --}}
    <p class="student-section-copy">{{ __('lf.LF_assessment_learner_attempts_used_up') }}</p>
@endif
