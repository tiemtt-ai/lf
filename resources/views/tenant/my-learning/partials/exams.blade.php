{{-- Test cards of "Bài thi của tôi" (student-exam-card of the standard B2B site); the full attempt history stays on
     "Bài kiểm tra của tôi" (student.assessments.mine). --}}
@php
    $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
@endphp
<div class="student-products__grid">
    @foreach ($items as $registration)
        @php
            $open = $registration->attempts->firstWhere('status', 'in_progress');
            // No limit (ADR-0036 D3): attempts never run out.
                    $left = $registration->max_attempts === null ? PHP_INT_MAX : max(0, ((int) $registration->max_attempts + (int) ($registration->extra_attempts ?? 0)) - (int) $registration->attempts_used);
            $issue = $registration->assignment_issue;
            $canStart = $registration->status === 'active' && $registration->quiz_status !== 'archived' && $registration->title !== null && $left > 0 && ! $issue;
            $last = $registration->attempts->where('status', '!=', 'in_progress')->last();
            // Điểm chính thức (ADR-0036 Amendment 1.14, D9.7): the best graded attempt whose score may be seen.
            $official = \App\Services\Assessment\AssessmentAttemptService::official($registration->attempts->filter(fn ($attempt) => (bool) ($attempt->visible['score'] ?? false)));
            $badge = match (true) {
                $registration->status !== 'active' => __('lf.LF_assessment_registration_status_'.$registration->status),
                $registration->quiz_status === 'archived' && ! $open => __('lf.LF_my_learning_exam_quiz_archived'),
                $left === 0 && ! $open => __('lf.LF_my_learning_exam_used_up'),
                $issue !== null && ! $open => __('lf.LF_assessment_assignment_issue_'.$issue['reason'], ['time' => $issue['at']?->format('d/m/Y H:i')]),
                default => __('lf.LF_my_learning_exam_in_use'),
            };
        @endphp
        <article class="student-products__card" data-learn-exam="{{ $registration->id }}">
            <a href="{{ route('student.assessments.mine') }}" class="student-products__image" tabindex="-1" aria-hidden="true">
                @if (isset($covers[$registration->quiz_id]))
                    {{-- Ảnh bìa của đề (ADR-0036 Amendment 1.24, D3.1): decoration, the title is right below. --}}
                    <img src="{{ $covers[$registration->quiz_id] }}" alt="" loading="lazy" data-quiz-cover>
                @else
                    <div class="student-exam-placeholder">{!! $icon('exams', 48) !!}</div>
                @endif
            </a>
            <div class="student-products__body">
                <button type="button" class="student-products__like" data-coming-soon aria-disabled="true" aria-label="{{ __('lf.LF_my_learning_favorite') }}"></button>
                <div class="student-products__badge">{{ $badge }} · {{ __('lf.LF_assessment_quiz_type_'.($registration->assessment_type ?? 'exam')) }}</div>
                <h2><a href="{{ route('student.assessments.mine') }}">{{ $registration->title ?? '—' }}</a></h2>
                <p class="student-exam-facts">
                    <span>{{ __('lf.LF_my_learning_exam_duration_fact') }} <strong>{{ $registration->duration_minutes ? __('lf.LF_assessment_learner_fact_minutes', ['minutes' => $registration->duration_minutes]) : __('lf.LF_assessment_learner_fact_untimed') }}</strong></span>
                    <span>{{ $registration->max_attempts === null ? __('lf.LF_my_learning_exam_attempts_fact_unlimited', ['used' => (int) $registration->attempts_used]) : __('lf.LF_my_learning_exam_attempts_fact', ['used' => (int) $registration->attempts_used, 'max' => ((int) $registration->max_attempts + (int) ($registration->extra_attempts ?? 0))]) }}</span>
                    @if ($registration->assignment_id && $registration->assignment_due_at)
                        <span>{{ __($registration->assessment_type === 'exam' ? 'lf.LF_assessment_learner_closes_at' : 'lf.LF_assessment_learner_due_at', ['time' => \Illuminate\Support\Carbon::parse($registration->assignment_due_at)->format('d/m/Y H:i')]) }}</span>
                    @endif
                    @if ($official)
                        <span>{{ __('lf.LF_my_learning_exam_score') }}: <strong>{{ $trim($official->score) }} / {{ $trim($official->max_score) }}</strong></span>
                    @endif
                </p>
                <div class="student-exam-actions student-exam-actions--pair">
                    @if ($open)
                        <a class="student-exam-actions__start" href="{{ route('student.assessments.attempts.show', $open->id) }}">{{ __('lf.LF_my_learning_exam_continue') }} <span aria-hidden="true">→</span></a>
                    @elseif ($canStart)
                        <form method="POST" action="{{ route('student.assessments.start', $registration->id) }}">
                            @csrf
                            <button class="student-exam-actions__start" type="submit" data-learn-exam-start>{{ __('lf.LF_my_learning_exam_start') }} <span aria-hidden="true">→</span></button>
                        </form>
                    @else
                        <button type="button" class="student-exam-actions__start" disabled>{{ __('lf.LF_my_learning_exam_start') }} {!! $lock !!}</button>
                    @endif
                    @if ($last)
                        <a class="student-exam-actions__results" href="{{ route('student.assessments.attempts.result', $last->id) }}"><span>{{ __('lf.LF_my_learning_exam_result') }}</span><span aria-hidden="true">→</span></a>
                    @else
                        <button type="button" class="student-exam-actions__results" disabled>{{ __('lf.LF_my_learning_exam_result') }} {!! $lock !!}</button>
                    @endif
                </div>
            </div>
        </article>
    @endforeach
</div>
