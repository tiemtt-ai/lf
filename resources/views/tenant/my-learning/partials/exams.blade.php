{{-- Test cards of "Bài thi của tôi" (student-exam-card of the standard B2B site); the full attempt history stays on
     "Bài kiểm tra của tôi" (student.assessments.mine). The card states only what differs from "can start now":
     the type chip always, a state chip (in progress, used up, closed…) only when there is one. --}}
@php
    $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $factIcon = fn (string $name) => \App\Support\LearnerHubIcon::svg($name, 17);
@endphp
<div class="student-products__grid">
    @foreach ($items as $registration)
        @php
            $open = $registration->attempts->firstWhere('status', 'in_progress');
            $max = $registration->max_attempts === null ? null : (int) $registration->max_attempts + (int) ($registration->extra_attempts ?? 0);
            $used = (int) $registration->attempts_used;
            // No limit (ADR-0036 D3): attempts never run out.
            $left = $max === null ? PHP_INT_MAX : max(0, $max - $used);
            $issue = $registration->assignment_issue;
            $canStart = $registration->status === 'active' && $registration->quiz_status !== 'archived' && $registration->title !== null && $left > 0 && ! $issue;
            $last = $registration->attempts->where('status', '!=', 'in_progress')->last();
            // Điểm chính thức (ADR-0036 Amendment 1.14, D9.7): the best graded attempt whose score may be seen.
            $official = \App\Services\Assessment\AssessmentAttemptService::official($registration->attempts->filter(fn ($attempt) => (bool) ($attempt->visible['score'] ?? false)));
            [$state, $tone] = match (true) {
                $registration->status !== 'active' => [__('lf.LF_assessment_registration_status_'.$registration->status), 'muted'],
                (bool) $open => [__('lf.LF_my_learning_exam_in_progress'), 'progress'],
                $registration->quiz_status === 'archived' => [__('lf.LF_my_learning_exam_quiz_archived'), 'muted'],
                $left === 0 => [__('lf.LF_my_learning_exam_used_up'), 'muted'],
                $issue !== null => [__('lf.LF_assessment_assignment_issue_'.$issue['reason'], ['time' => $issue['at']?->format('d/m/Y H:i')]), 'warn'],
                default => [null, null],
            };
        @endphp
        <article class="student-products__card lf-my-exam" data-learn-exam="{{ $registration->id }}">
            <a href="{{ route('student.assessments.mine') }}" class="student-products__image" tabindex="-1" aria-hidden="true">
                @if (isset($covers[$registration->quiz_id]))
                    {{-- Ảnh bìa của đề (ADR-0036 Amendment 1.24, D3.1): decoration, the title is right below. --}}
                    <img src="{{ $covers[$registration->quiz_id] }}" alt="" loading="lazy" data-quiz-cover>
                @else
                    <div class="student-exam-placeholder">{!! $icon('exams', 48) !!}</div>
                @endif
            </a>
            <div class="student-products__body lf-my-exam__body">
                <div class="lf-my-exam__chips">
                    <span class="lf-my-exam__chip lf-my-exam__chip--type">{{ __('lf.LF_assessment_quiz_type_'.($registration->assessment_type ?? 'exam')) }}</span>
                    @if ($state)
                        <span class="lf-my-exam__chip lf-my-exam__chip--{{ $tone }}" data-learn-exam-state title="{{ $state }}">{{ $state }}</span>
                    @endif
                    <button type="button" class="student-products__like" data-coming-soon aria-disabled="true" aria-label="{{ __('lf.LF_my_learning_favorite') }}"></button>
                </div>
                <h2 class="lf-my-exam__title"><a href="{{ route('student.assessments.mine') }}" title="{{ $registration->title }}">{{ $registration->title ?? '—' }}</a></h2>
                <ul class="lf-my-exam__facts">
                    <li>
                        {!! $factIcon('time') !!}
                        <span><span class="sr-only">{{ __('lf.LF_my_learning_exam_duration_fact') }}</span> {{ $registration->duration_minutes ? __('lf.LF_assessment_learner_fact_minutes', ['minutes' => $registration->duration_minutes]) : __('lf.LF_assessment_learner_fact_untimed') }}</span>
                    </li>
                    <li>
                        {!! $factIcon('attempts') !!}
                        <span>{{ $max === null ? __('lf.LF_my_learning_exam_attempts_short_unlimited', ['used' => $used]) : __('lf.LF_my_learning_exam_attempts_short', ['used' => $used, 'max' => $max]) }}</span>
                    </li>
                    @if ($registration->assignment_id && $registration->assignment_due_at)
                        <li>
                            {!! $factIcon('due') !!}
                            <span>{{ __($registration->assessment_type === 'exam' ? 'lf.LF_assessment_learner_closes_at' : 'lf.LF_assessment_learner_due_at', ['time' => \Illuminate\Support\Carbon::parse($registration->assignment_due_at)->format('d/m/Y H:i')]) }}</span>
                        </li>
                    @endif
                    @if ($official)
                        <li class="lf-my-exam__score">
                            {!! $factIcon('score') !!}
                            <span>{{ __('lf.LF_my_learning_exam_score') }}: <strong>{{ $trim($official->score) }} / {{ $trim($official->max_score) }}</strong></span>
                        </li>
                    @endif
                </ul>
                {{-- Always the pair: the main action on the left, Kết quả on the right (locked until an attempt is handed in). --}}
                <div class="lf-my-exam__actions lf-my-exam__actions--pair">
                    @if ($open)
                        <a class="lf-my-exam__btn lf-my-exam__btn--primary" href="{{ route('student.assessments.attempts.show', $open->id) }}">{{ __('lf.LF_my_learning_exam_continue') }} <span aria-hidden="true">→</span></a>
                    @elseif ($canStart)
                        <form method="POST" action="{{ route('student.assessments.start', $registration->id) }}">
                            @csrf
                            <button class="lf-my-exam__btn lf-my-exam__btn--primary" type="submit" data-learn-exam-start>{{ $used > 0 ? __('lf.LF_my_learning_exam_retake') : __('lf.LF_my_learning_exam_start') }} <span aria-hidden="true">→</span></button>
                        </form>
                    @else
                        <button type="button" class="lf-my-exam__btn" disabled>{{ __('lf.LF_my_learning_exam_start') }} {!! $lock !!}</button>
                    @endif
                    @if ($last)
                        <a class="lf-my-exam__btn" href="{{ route('student.assessments.attempts.result', $last->id) }}" data-learn-exam-result>{{ __('lf.LF_my_learning_exam_result') }} <span aria-hidden="true">→</span></a>
                    @else
                        <button type="button" class="lf-my-exam__btn" disabled>{{ __('lf.LF_my_learning_exam_result') }} {!! $lock !!}</button>
                    @endif
                </div>
            </div>
        </article>
    @endforeach
</div>
