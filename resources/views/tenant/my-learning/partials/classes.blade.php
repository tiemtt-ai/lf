{{-- Class cards of "Lớp học của tôi" (standard-live-courses of the standard B2B site). --}}
@php
    $day = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y') : '—';
@endphp
<div class="my-course-list">
    <div class="course-group">
        @foreach ($items as $class)
            @if ($class->awaiting_class)
                {{-- Enrolled in a class course, no class yet: nothing to open until the academy places the learner. --}}
                @php
                    $title = $class->product_title ?: $class->version_title;
                    $level = \App\Services\LearnerMyLearningService::levelLabel($class->level);
                @endphp
                <article class="my-course-card" data-learn-awaiting="{{ $class->enrollment_id }}">
                    <span class="my-course-thumb my-course-thumb--letter" aria-hidden="true"><span>{{ mb_strtoupper(mb_substr(trim($title), 0, 1)) }}</span></span>
                    <div class="my-course-content">
                        <div class="my-course-tags">
                            @if ($class->category)<span data-learn-category>{{ $class->category }}</span>@endif
                            @if ($level)<span>{{ $level }}</span>@endif
                            <span>{{ __('lf.LF_my_learning_class_awaiting') }}</span>
                        </div>
                        <h3>{{ $title }}</h3>
                        <p>{{ __('lf.LF_my_learning_class_awaiting_help') }}</p>
                        <p>{{ __('lf.LF_course_enrollment_common_enrolled_at') }}: {{ $day($class->enrolled_at) }}</p>
                    </div>
                    {{-- No class to open until the learner is placed; the tag above says "Đang chờ xếp lớp". The one way on is the
                         course's page in the catalogue, while it is listed there (rà UI 2026-12-17). --}}
                    @if ($class->catalogue_url ?? null)
                        <div class="my-course-actions">
                            <a href="{{ $class->catalogue_url }}" class="btn-enter-class" data-learn-awaiting-course>
                                <span class="btn-enter-icon" aria-hidden="true">📖</span>
                                <span class="btn-enter-text">{{ __('lf.LF_my_learning_course_details') }}</span>
                            </a>
                        </div>
                    @endif
                </article>
                @continue
            @endif
            @php
                $title = $class->product_title ?: $class->version_title;
                $url = route('student.courses.classes.show', $class->cohort_id);
                $level = \App\Services\LearnerMyLearningService::levelLabel($class->level);
                $notStarted = $class->group === 'current' && $class->session_held === 0;
                // An Enrollment that ran out or is suspended: labelled, no way in, no next Session (display only).
                $hold = $class->access_hold ?? null;
            @endphp
            <article class="my-course-card" data-learn-class="{{ $class->cohort_id }}">
                <a class="my-course-thumb my-course-thumb--letter" href="{{ $url }}" tabindex="-1" aria-hidden="true">
                    <span>{{ mb_strtoupper(mb_substr(trim($class->name), 0, 1)) }}</span>
                </a>
                <div class="my-course-content">
                    <div class="my-course-tags">
                        @if ($class->category)<span data-learn-category>{{ $class->category }}</span>@endif
                        @if ($level)<span>{{ $level }}</span>@endif
                        @if ($class->delivery_label)<span data-learn-class-mode>{{ $class->delivery_label }}</span>@endif
                        @if ($hold)
                            <span class="{{ $hold === 'suspended' ? 'is-paused' : 'is-ended' }}" data-learn-access-hold="{{ $hold }}">{{ __('lf.LF_my_learning_class_access_'.$hold) }}</span>
                        @elseif ($class->live_session)
                            <span class="is-live">{{ __('lf.LF_my_learning_class_live_now') }}</span>
                        @endif
                    </div>
                    <h3><a href="{{ $url }}">{{ $class->name }}</a></h3>
                    <p>
                        {{ collect([$class->teachers !== [] ? implode(', ', $class->teachers) : null, $title])->filter()->implode(' · ') }}
                        @if ($class->next_session && ! $hold)
                            · {{ __('lf.LF_my_learning_class_next') }}: {{ $class->next_session->starts_at->translatedFormat('D d/m') }} {{ $class->next_session->starts_at->format('H:i') }} ~ {{ $class->next_session->ends_at->format('H:i') }}
                        @endif
                    </p>
                    <p>
                        {{ __('lf.LF_my_learning_class_code') }}: {{ $class->code }} · {{ __('lf.LF_my_learning_class_period') }}: {{ $day($class->start_date) }} ~ {{ $day($class->end_date) }}
                        {{-- A class being learnt: "Đang học" after its period, as "Đang sử dụng" on a course card (rà UI 2026-12-17). --}}
                        @if ($class->group === 'current' && ! $hold && ! $notStarted)
                            <span class="my-course-in-use" data-learn-class-in-use>{{ __('lf.LF_my_learning_class_status_active') }}</span>
                        @elseif ($class->group === 'completed')
                            {{-- Its counterpart on an ended class (rà luồng lớp kết thúc 2026-12-17). --}}
                            <span class="my-course-in-use is-ended" data-learn-class-ended>{{ __('lf.LF_my_learning_class_status_completed') }}</span>
                        @endif
                    </p>
                    <div class="my-progress-bar"><span style="width: {{ $class->schedule_rate }}%"></span></div>
                    <div class="my-progress-info">
                        @if ($class->group === 'completed')
                            <b>{{ __('lf.LF_my_learning_class_done', ['percent' => $class->schedule_rate]) }}</b>
                        @elseif ($notStarted)
                            <b>{{ __('lf.LF_my_learning_class_not_started') }}</b>
                        @else
                            <b>{{ __('lf.LF_my_learning_class_progress', ['percent' => $class->schedule_rate]) }}</b>
                        @endif
                        <span>{{ __('lf.LF_my_learning_class_sessions', ['held' => $class->session_held, 'total' => $class->session_total]) }} · {{ __('lf.LF_my_learning_class_attendance') }}: {{ $class->attendance_rate }}%</span>
                    </div>
                </div>
                <div class="my-course-actions">
                    @if ($class->group === 'current' && ! $hold)
                        <a href="{{ $url }}" class="btn-enter-class btn-live-class">
                            <span class="btn-enter-icon" aria-hidden="true"></span>
                            <span class="btn-enter-text">{{ $notStarted ? __('lf.LF_my_learning_class_upcoming') : __('lf.LF_my_learning_enter_class') }}</span>
                        </a>
                        <button type="button" class="btn-ask-teacher" data-coming-soon aria-disabled="true">
                            <span class="btn-chat-icon" aria-hidden="true">💬</span><span>{{ __('lf.LF_my_learning_ask_teacher') }}</span>
                        </button>
                    @else
                        <a href="{{ $url }}" class="btn-enter-class">
                            <span class="btn-enter-icon" aria-hidden="true">📚</span>
                            <span class="btn-enter-text">{{ __('lf.LF_my_learning_class_review') }}</span>
                        </a>
                        {{-- An ended class: its course's catalogue page too, while listed (rà UI 2026-12-17). --}}
                        @if ($class->group === 'completed' && ($class->catalogue_url ?? null))
                            <a href="{{ $class->catalogue_url }}" class="btn-enter-class btn-view-course" data-learn-class-course>
                                <span class="btn-enter-icon" aria-hidden="true">📖</span>
                                <span class="btn-enter-text">{{ __('lf.LF_my_learning_course_details') }}</span>
                            </a>
                        @endif
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</div>
