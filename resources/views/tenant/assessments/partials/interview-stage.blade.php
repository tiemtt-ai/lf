{{--
    Chặng Nói hẹn giờ of a Bài thi tổ hợp (ADR-0038 D3): the student's ca, or the ca still open to choose. Inside the
    stage card of the composite page and the result page. Needs $interview (AssessmentInterviewService::forAttempt) and
    $attempt.
--}}
@php
    $at = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i');
    $hour = fn ($value) => \Illuminate\Support\Carbon::parse($value)->format('H:i');
    $stage = $interview->stage;
    $booking = $interview->booking;
    $place = fn ($row) => $row->place_type === 'online' ? __('lf.LF_assessment_interview_place_online') : $row->place;
@endphp
<div class="lf-exam-interview" data-exam-interview>
    @if ($stage->status === 'pending')
        @if ($booking)
            <div class="lf-exam-interview__booking" data-interview-booking>
                <p class="student-eyebrow">{{ __('lf.LF_assessment_interview_learner_your_slot') }}</p>
                <p class="lf-exam-interview__time">{{ $hour($booking->starts_at) }}–{{ $hour($booking->ends_at) }} · {{ \Illuminate\Support\Carbon::parse($booking->starts_at)->format('d/m/Y') }}</p>
                <ul class="lf-exam-facts">
                    <li>{{ __('lf.LF_assessment_interview_examiner') }}: {{ $booking->examiner_name }}</li>
                    <li>{{ __('lf.LF_assessment_interview_place') }}: {{ $place($booking) }}</li>
                </ul>
                @if ($booking->meeting_url)
                    @if ($booking->show_link)
                        <a class="student-button" href="{{ $booking->meeting_url }}" target="_blank" rel="noopener noreferrer">{{ __('lf.LF_assessment_interview_learner_join') }}</a>
                    @else
                        <p class="student-section-copy">{{ __('lf.LF_assessment_interview_learner_link_later', ['minutes' => \App\Services\Assessment\AssessmentInterviewService::LINK_BEFORE_MINUTES]) }}</p>
                    @endif
                @endif
                @if ($booking->note)
                    <p class="student-section-copy">{{ $booking->note }}</p>
                @endif
                @if ($interview->can_change)
                    <form method="POST" action="{{ route('student.assessments.attempts.interview.cancel', $attempt->id) }}">
                        @csrf
                        @method('DELETE')
                        <button class="student-button is-outline" type="submit">{{ __('lf.LF_assessment_interview_learner_cancel') }}</button>
                    </form>
                @else
                    <p class="student-section-copy">{{ __('lf.LF_assessment_interview_learner_locked', ['hours' => \App\Services\Assessment\AssessmentInterviewService::CUTOFF_HOURS]) }}</p>
                @endif
            </div>
        @else
            <p class="student-section-copy">{{ __('lf.LF_assessment_interview_learner_due', ['time' => $at($stage->interview_due_at)]) }}</p>
        @endif

        @if ($interview->can_change)
            @if ($interview->slots->isEmpty())
                @unless ($booking)
                    <p class="student-section-copy" data-interview-empty>{{ __('lf.LF_assessment_interview_learner_no_slot') }}</p>
                @endunless
            @else
                <form method="POST" action="{{ route('student.assessments.attempts.interview.book', $attempt->id) }}" class="lf-exam-interview__pick">
                    @csrf
                    <p class="student-section-copy">{{ $booking ? __('lf.LF_assessment_interview_learner_change_help') : __('lf.LF_assessment_interview_learner_pick_help', ['hours' => \App\Services\Assessment\AssessmentInterviewService::CUTOFF_HOURS]) }}</p>
                    <div class="lf-exam-stage__options">
                        @foreach ($interview->slots as $slot)
                            @continue($booking && (int) $booking->slot_id === (int) $slot->id)
                            <label class="lf-exam-stage__option cursor-interaction">
                                <input type="radio" name="slot_id" value="{{ $slot->id }}" required>
                                <span>
                                    <strong>{{ $hour($slot->starts_at) }}–{{ $hour($slot->ends_at) }} · {{ \Illuminate\Support\Carbon::parse($slot->starts_at)->format('d/m/Y') }}</strong>
                                    <span class="student-section-copy">{{ $place($slot) }} · {{ $slot->examiner_name }} · {{ trans_choice('lf.LF_assessment_interview_learner_left', $slot->left, ['count' => $slot->left]) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <button class="student-button" type="submit">{{ $booking ? __('lf.LF_assessment_interview_learner_change') : __('lf.LF_assessment_interview_learner_book') }}</button>
                </form>
            @endif
        @endif
    @elseif ($stage->status === 'in_progress')
        <p class="student-section-copy">{{ __('lf.LF_assessment_interview_learner_running') }}</p>
    @else
        <p class="student-section-copy" data-interview-ended="{{ $stage->submit_reason }}">{{ __('lf.LF_assessment_interview_learner_ended_'.$stage->submit_reason) }}</p>
    @endif
</div>
