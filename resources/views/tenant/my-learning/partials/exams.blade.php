{{-- Test cards of "Bài thi của tôi" (student-exam-card of the standard B2B site), the one list of the learner's tests;
     every attempt of a test is on its Lịch sử làm bài, from its result (rà UI 2026-12-15). The card states only what differs from "can start now":
     the type chip always, a state box over the buttons (in progress, used up, closed…) only when there is one. --}}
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
                // A cancelled Lượt giao says so, used up or not (rà học viên 2026-12-06): the teacher gives no more attempts to it.
                ! $open && $registration->assignment_id && $registration->assignment_status === 'cancelled' => [__('lf.LF_assessment_assignment_cancelled_label'), 'muted'],
                $registration->status !== 'active' => [__('lf.LF_assessment_registration_status_'.$registration->status), 'muted'],
                (bool) $open => [__('lf.LF_my_learning_exam_in_progress'), 'progress'],
                $registration->quiz_status === 'archived' => [__('lf.LF_my_learning_exam_quiz_archived'), 'muted'],
                $left === 0 => [__('lf.LF_my_learning_exam_used_up'), 'muted'],
                $issue !== null => [__('lf.LF_assessment_assignment_issue_'.$issue['reason'], ['time' => $issue['at']?->format('d/m/Y H:i')]), 'warn'],
                default => [null, null],
            };
        @endphp
        {{-- #assignment-{id}: where a reminder of the assignment leads (ADR-0037 D4.4). --}}
        <article @class(['student-products__card', 'lf-my-exam', 'lf-my-exam--no-cover' => ! isset($covers[$registration->quiz_id])]) data-learn-exam="{{ $registration->id }}" @if ($registration->assignment_id) id="assignment-{{ $registration->assignment_id }}" @endif>
            {{-- Thẻ không dẫn tới trang khác (Owner 2026-12-15): học viên dùng các nút của thẻ. --}}
            <div class="student-products__image" aria-hidden="true">
                @if (isset($covers[$registration->quiz_id]))
                    {{-- Ảnh bìa của đề (ADR-0036 Amendment 1.24, D3.1): decoration, the title is right below. --}}
                    <img src="{{ $covers[$registration->quiz_id] }}" alt="" loading="lazy" data-quiz-cover>
                @else
                    <div class="student-exam-placeholder">{!! $icon('exams', 48) !!}</div>
                @endif
            </div>
            <div class="student-products__body lf-my-exam__body">
                <div class="lf-my-exam__chips">
                    <span class="lf-my-exam__chip lf-my-exam__chip--type">{{ __('lf.LF_assessment_quiz_type_'.($registration->assessment_type ?? 'exam')) }}</span>
                    {{-- Its Danh mục, the one "Lọc" offers (rà UI 2026-12-16), cut short when space runs out. --}}
                    @if ($registration->category_name)
                        <span class="lf-my-exam__chip lf-my-exam__chip--muted lf-my-exam__chip--category" data-learn-exam-category title="{{ $registration->category_name }}">{{ $registration->category_name }}</span>
                    @endif
                    <button type="button" class="student-products__like" data-coming-soon aria-disabled="true" aria-label="{{ __('lf.LF_my_learning_favorite') }}"></button>
                </div>
                <h2 class="lf-my-exam__title" title="{{ $registration->title }}">{{ $registration->title ?? '—' }}</h2>
                <ul class="lf-my-exam__facts">
                    <li>
                        {!! $factIcon('time') !!}
                        <span><span class="sr-only">{{ __('lf.LF_my_learning_exam_duration_fact') }}</span> {{ $registration->duration_minutes ? __('lf.LF_assessment_learner_fact_minutes', ['minutes' => $registration->duration_minutes]) : __('lf.LF_assessment_learner_fact_untimed') }}</span>
                    </li>
                    <li>
                        {!! $factIcon('attempts') !!}
                        <span>{{ $max === null ? __('lf.LF_my_learning_exam_attempts_short_unlimited', ['used' => $used]) : __('lf.LF_my_learning_exam_attempts_short', ['used' => $used, 'max' => $max]) }}
                        {{-- An attempt in progress: "Đang làm dở" after the attempts, as "Đang sử dụng" on a course card, not a box
                             over the buttons (Owner 2026-12-17); a test that can just be taken has no label. Used up, cancelled
                             or stopped the same way, in grey (Owner 2026-12-17). Inside the text, so a narrow card moves it to the next line. --}}
                        @if ($tone === 'progress')
                            <span class="lf-my-exam__open lf-my-exam__open--progress" data-learn-exam-in-progress>{{ $state }}</span>
                        @elseif ($tone === 'muted')
                            <span class="lf-my-exam__open lf-my-exam__open--muted" data-learn-exam-ended>{{ $state }}</span>
                        @endif
                        </span>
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
                {{-- A warning, longer, in a box of its own colour over the buttons, whole, not a chip cut short in the top row
                     (rà UI 2026-12-17). --}}
                @if ($state && $tone === 'warn')
                    <p class="lf-my-exam__state lf-my-exam__state--{{ $tone }}" data-learn-exam-state><span class="lf-my-exam__state-dot" aria-hidden="true"></span>{{ $state }}</p>
                @endif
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
