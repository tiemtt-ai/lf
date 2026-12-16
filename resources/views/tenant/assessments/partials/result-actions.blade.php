{{-- Back to the list and Làm lại: in the result card, or under the question list when it is shown (rà UI 2026-12-15). --}}
<div @class(['tenant-course-actions', 'lf-exam-result-actions', 'is-side' => $side ?? false])>
    @if ($course)
        <a class="student-button is-outline" href="{{ $course['back'] }}">{{ $course['back_label'] }}</a>
        @if ($course['retry'])
            <form method="POST" action="{{ $course['retry'] }}">
                @csrf
                <button class="student-button" type="submit">{{ __('lf.LF_assessment_learner_retry') }}</button>
            </form>
        @endif
    @else
        {{-- Every attempt of this test, to compare them (rà UI 2026-12-15); the way back to the list is the link above. --}}
        @if ($attempt->quiz_registration_id)
            <a class="student-button is-outline" href="{{ route('student.assessments.history', $attempt->quiz_registration_id) }}">{{ __('lf.LF_assessment_learner_history') }}</a>
        @else
            <a class="student-button is-outline" href="{{ $listBack['url'] }}">{{ $listBack['label'] }}</a>
        @endif
    @endif
    @if ($canRetry)
        <form method="POST" action="{{ route('student.assessments.start', $attempt->quiz_registration_id) }}">
            @csrf
            <button class="student-button" type="submit">{{ __('lf.LF_assessment_learner_retry') }}</button>
        </form>
    @endif
</div>
