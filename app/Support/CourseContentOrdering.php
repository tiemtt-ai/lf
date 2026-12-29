<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Whether a content structure (a Template's Content tab, a class's programme) shows any row that can be dragged:
 * the "Sắp xếp" button is offered only then. Same conditions as the drag handles in the views.
 */
final class CourseContentOrdering
{
    private const PHASE_COLUMNS = ['available_before_session', 'available_during_session', 'available_after_session', 'available_anytime'];

    /**
     * @param  Collection<int, object>  $lessons  one group: the direct Lessons, or those of one Section
     * @param  Collection<int, Collection<int, object>>  $activitiesByLesson
     * @param  Collection<int, string>|null  $lockedLessons  keyed by Lesson id
     * @param  Collection<int, string>|null  $lockedActivities  keyed by Activity id
     */
    public static function lessonsCanMove(Collection $lessons, Collection $activitiesByLesson, ?Collection $lockedLessons = null, ?Collection $lockedActivities = null): bool
    {
        if (self::rowsCanMove($lessons, $lockedLessons)) {
            return true;
        }

        return $lessons->contains(
            fn (object $lesson): bool => self::activitiesCanMove($activitiesByLesson->get($lesson->id, collect()), $lockedActivities)
        );
    }

    /** Session activities are shown by phase tab, and a tab with one Activity has nothing to swap with. */
    private static function activitiesCanMove(Collection $activities, ?Collection $locked): bool
    {
        if ($activities->every(fn (object $activity): bool => (bool) ($activity->available_anytime ?? false))) {
            return self::rowsCanMove($activities, $locked);
        }

        return collect(self::PHASE_COLUMNS)->contains(
            fn (string $column): bool => self::rowsCanMove($activities->filter(fn (object $activity): bool => (bool) ($activity->{$column} ?? false)), $locked)
        );
    }

    private static function rowsCanMove(Collection $rows, ?Collection $locked): bool
    {
        return $rows->count() > 1
            && $rows->contains(fn (object $row): bool => ! $locked?->has((int) $row->id));
    }
}
