{{-- The lesson's date in its summary line: its first saved Session, otherwise its date from the Schedule. --}}
@php
    $treeLiveActivities = $lessonActivities->where('activity_type', 'live_class');
    // A self-study lesson has no live activity: the lesson itself holds the date (ADR-0023 §10).
    $treeSelfStudy = \App\Support\LessonType::normalize($lesson->lesson_type ?? null) === \App\Support\LessonType::SELF_STUDY;
    $treeSelfStudySessions = $treeSelfStudy ? $sessionTree['selfStudySessionsByLesson']->get($lesson->id, collect()) : collect();
    $treeLessonSessions = ($treeSelfStudy ? $treeSelfStudySessions : $lessonActivities
        ->flatMap(fn (object $item) => $sessionTree['sessionsByActivity']->get($item->id, collect())))
        ->filter(fn (object $session): bool => \App\Services\CourseCohortContentTree::delivers($session))
        ->sortBy('scheduled_start_at')
        ->values();
    // A cancelled session before the lesson's current date makes that date a make-up (2026-11-09).
    $treeLessonCancelled = ($treeSelfStudy ? $treeSelfStudySessions : $treeLiveActivities
        ->flatMap(fn (object $item) => $sessionTree['sessionsByActivity']->get($item->id, collect())))
        ->where('status', 'cancelled')
        ->sortByDesc('scheduled_start_at')
        ->first();
    $treeLessonProposal = $treeSelfStudy
        ? ($sessionTree['proposals']['l'.(int) $lesson->id]['occurrence'] ?? null)
        : $treeLiveActivities
            ->map(fn (object $item) => $sessionTree['proposals'][$item->id]['occurrence'] ?? null)
            ->filter()
            ->first();
@endphp
@if ($treeSelfStudy || $treeLiveActivities->isNotEmpty())
    <span data-lesson-date @class(['ui-cohort-session-unassigned' => $treeLessonSessions->isEmpty() && ! $treeLessonProposal])>
        <x-backend-icon name="calendar" class="ui-icon" />
        @if ($treeLessonSessions->isNotEmpty())
            @include('course-cohorts.partials.tabs.session-tree-date-range', ['rangeStart' => $treeLessonSessions->first()->scheduled_start_at, 'rangeEnd' => $treeLessonSessions->first()->scheduled_end_at])@if ($treeLessonSessions->count() > 1) · {{ __('lf.LF_course_cohort_session_count', ['count' => $treeLessonSessions->count()]) }}@endif
        @elseif ($treeLessonProposal)
            @include('course-cohorts.partials.tabs.session-tree-date-range', ['rangeStart' => $treeLessonProposal['date'].' '.$treeLessonProposal['start_time'], 'rangeEnd' => $treeLessonProposal['date'].' '.$treeLessonProposal['end_time']])
        @else
            {{-- A closed class will not get a date any more: "not yet" would read as unfinished work. --}}
            {{ __($cohort->is_mutable ? 'lf.LF_course_cohort_session_tree_unscheduled' : 'lf.LF_course_cohort_session_tree_no_session') }}
        @endif
    </span>
    @if ($treeSelfStudy)
        <span class="ui-session-mode" data-session-mode="self_study">{{ __(\App\Support\LessonType::labelKey(\App\Support\LessonType::SELF_STUDY)) }}</span>
    @elseif ($treeLessonSessions->isNotEmpty())
        {{-- How the lesson's session is delivered: in class, in class with remote learners, or online. --}}
        <span class="ui-session-mode ui-session-mode--{{ $treeLessonSessions->first()->delivery_mode }}" data-session-mode="{{ $treeLessonSessions->first()->delivery_mode }}">{{ __('lf.LF_course_cohort_session_mode_'.$treeLessonSessions->first()->delivery_mode) }}</span>
    @endif
    {{-- Once the lesson's session is under way or over, its status says how it went. --}}
    @php $treeLessonStatus = $treeLessonSessions->first()?->status; @endphp
    @if (in_array($treeLessonStatus, ['live', 'completed', 'no_show'], true))
        <span class="ui-status ui-status--{{ ['live' => 'active', 'completed' => 'completed', 'no_show' => 'archived'][$treeLessonStatus] }}" data-lesson-session-status="{{ $treeLessonStatus }}">{{ __('lf.LF_course_cohort_session_status_'.$treeLessonStatus) }}</span>
    @endif
    @if ($treeLessonSessions->first()?->is_past_due)
        <span class="ui-cohort-session-unassigned" data-lesson-past-due>{{ __('lf.LF_course_cohort_session_past_due') }}</span>
    @endif
    @if ($treeLessonCancelled && ($treeLessonSessions->isNotEmpty() || $treeLessonProposal))
        @php $makeupFor = \Illuminate\Support\Carbon::parse($treeLessonCancelled->scheduled_start_at); @endphp
        <span class="ui-status ui-status--draft ui-cohort-session-edited ui-tip" data-session-makeup
              data-tooltip-align="start" tabindex="0" data-tooltip="{{ __('lf.LF_course_cohort_session_makeup_for', ['date' => $makeupFor->format('d/m/Y').' · '.$makeupFor->format('H:i')]) }}">{{ __('lf.LF_course_cohort_session_makeup') }}</span>
    @endif
    @if ($treeLessonSessions->first()?->schedule_relation === 'rescheduled')
        @include('course-cohorts.partials.tabs.session-tree-date-edited', ['session' => $treeLessonSessions->first()])
    @endif
@endif
