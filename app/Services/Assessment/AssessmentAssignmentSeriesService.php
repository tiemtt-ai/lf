<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\TeacherPermissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Giao lặp lại (ADR-0036 Amendment 1.4, D4.7, core_assessment_assignment_series): a weekly schedule that gives a quiz
 * to a class. It is only a schedule: at each opening time run() makes an ordinary Lượt giao through
 * AssessmentAssignmentService::create() with the quiz's current version, as the series' creator, so every rule of D4
 * holds for each date. A date that cannot be made stops the series with its reason.
 */
final class AssessmentAssignmentSeriesService
{
    public const TABLE = 'core_assessment_assignment_series';

    public const MIN_DUE_MINUTES = 15;

    public const MAX_DUE_MINUTES = 43200;

    public const MAX_DAYS = 366;

    /** A missed date without a due time is still made within this many hours of its opening (D4.7.4). */
    public const CATCH_UP_HOURS = 24;

    public const REASONS = ['manual', 'quiz_unavailable', 'cohort_inactive', 'no_permission', 'invalid_window'];

    public function __construct(
        private readonly AssessmentAssignmentService $assignments,
        private readonly AssessmentQuizService $quizzes,
    ) {}

    /**
     * Series this user may see, joined to their quiz as `z`: admins the tenant's; a teacher those of their quizzes and
     * those they made, a đề chung included (ADR-0036 Amendment 1.12, D4.13, D4.14.3).
     */
    public function scoped(int $customerId, User $user, string $alias = 's'): Builder
    {
        return DB::table(self::TABLE.' as '.$alias)
            ->join(AssessmentQuizService::TABLE.' as z', function ($join) use ($alias): void {
                $join->on('z.id', '=', $alias.'.quiz_id')->on('z.customer_id', '=', $alias.'.customer_id');
            })
            ->where($alias.'.customer_id', $customerId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where(fn ($query) => $query
                ->where('z.created_by', $user->id)->orWhere($alias.'.created_by', $user->id)));
    }

    /** The series of the list, newest first, with their class and creator. */
    public function list(int $customerId, User $user): Collection
    {
        return $this->scoped($customerId, $user)
            ->join('core_course_cohorts as c', function ($join): void {
                $join->on('c.id', '=', 's.cohort_id')->on('c.customer_id', '=', 's.customer_id');
            })
            ->leftJoin('users as u', 'u.id', '=', 's.created_by')
            ->orderByRaw("CASE WHEN s.status = 'active' THEN 0 ELSE 1 END")->orderByDesc('s.id')
            ->limit(50)
            ->get(['s.*', 'z.title as quiz_title', 'c.name as cohort_name', 'u.name as creator_name']);
    }

    /**
     * Starts a series. The first date is the first opening time from now on; there must be one before `ends_on`.
     *
     * @param  array{quiz_id: int, cohort_id: int, weekdays: list<int>, open_time: string, due_after_minutes: int|null,
     *     lock_after_due: bool, starts_on: string, ends_on: string, note: string|null}  $data  weekdays 1 (Thứ Hai) … 7
     */
    public function create(int $customerId, User $user, array $data): object
    {
        return DB::transaction(function () use ($customerId, $user, $data): object {
            $quiz = $this->quizzes->findAssignable($customerId, $user, $data['quiz_id'], true);
            if ($quiz->status !== 'published' || $quiz->current_version_id === null) {
                throw ValidationException::withMessages(['quiz_id' => __('lf.LF_assessment_registration_error_quiz_not_published')]);
            }
            if (! $this->assignments->cohorts($customerId, $user)->contains('id', $data['cohort_id'])) {
                throw ValidationException::withMessages(['cohort_id' => __('lf.LF_assessment_assignment_error_cohort')]);
            }
            $startsOn = Carbon::parse($data['starts_on'])->startOfDay();
            $endsOn = Carbon::parse($data['ends_on'])->startOfDay();
            if ($endsOn->lt($startsOn) || $startsOn->diffInDays($endsOn) > self::MAX_DAYS) {
                throw ValidationException::withMessages(['ends_on' => __('lf.LF_assessment_series_error_dates', ['days' => self::MAX_DAYS])]);
            }
            $mask = array_reduce(array_unique($data['weekdays']), fn (int $mask, int $day) => $mask | (1 << ($day - 1)), 0);
            $series = (object) [
                'weekdays' => $mask,
                'open_time' => substr($data['open_time'], 0, 5).':00',
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
            ];
            // The times of one date must suit the mode of the quiz (D4.2, D4.3), as each date will be checked again.
            $type = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)->where('id', $quiz->current_version_id)->value('assessment_type');
            // An exam open for registration is not given (ADR-0036 Amendment 1.7, D4.10), so not scheduled either.
            if ($type === 'exam' && $quiz->registration_open) {
                throw ValidationException::withMessages(['quiz_id' => AssessmentAssignmentService::examOpenMessage($user, $quiz)]);
            }
            $sample = now()->startOfMinute();
            try {
                $this->assignments->assertWindow($type, $sample,
                    $data['due_after_minutes'] === null ? null : $sample->copy()->addMinutes($data['due_after_minutes']), $data['lock_after_due']);
            } catch (ValidationException $exception) {
                // A series has no "Giờ đóng" field: its closing time is the "Đóng sau giờ mở" pair, so the message goes there.
                $errors = $exception->errors();
                if (isset($errors['due_at'])) {
                    $errors['due_days'] = $errors['due_at'];
                    unset($errors['due_at']);
                }
                throw ValidationException::withMessages($errors);
            }

            $first = $this->nextOpening($series, now());
            if ($first === null) {
                throw ValidationException::withMessages(['ends_on' => __('lf.LF_assessment_series_error_none')]);
            }
            $now = now();
            $id = DB::table(self::TABLE)->insertGetId([
                'customer_id' => $customerId,
                'quiz_id' => $quiz->id,
                'cohort_id' => $data['cohort_id'],
                'weekdays' => $mask,
                'open_time' => $series->open_time,
                'due_after_minutes' => $data['due_after_minutes'],
                'lock_after_due' => $data['lock_after_due'],
                'starts_on' => $series->starts_on,
                'ends_on' => $series->ends_on,
                'next_opens_at' => $first,
                'status' => 'active',
                'note' => $data['note'],
                'created_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return (object) ['id' => $id, 'next_opens_at' => $first];
        });
    }

    /** Dừng: the creator or an admin. The assignments already made stay. */
    public function stop(int $customerId, User $user, int $id): void
    {
        DB::transaction(function () use ($customerId, $user, $id): void {
            $series = $this->scoped($customerId, $user)->where('s.id', $id)->lockForUpdate()->first(['s.*']);
            abort_if(! $series || ($user->role !== 'customer_admin' && (int) $series->created_by !== (int) $user->id), 404);
            if ($series->status !== 'active') {
                throw ValidationException::withMessages(['series' => __('lf.LF_assessment_series_error_not_active')]);
            }
            $now = now();
            DB::table(self::TABLE)->where('id', $id)->update([
                'status' => 'stopped', 'stop_reason' => 'manual', 'stopped_at' => $now, 'stopped_by' => $user->id,
                'next_opens_at' => null, 'updated_at' => $now,
            ]);
        });
    }

    /**
     * Makes every date whose opening time has come, of every tenant (the scheduled task). Returns how many assignments
     * were made.
     */
    public function run(?Carbon $now = null): int
    {
        $now ??= now();
        $made = 0;
        $ids = DB::table(self::TABLE)->where('status', 'active')->where('next_opens_at', '<=', $now)->orderBy('next_opens_at')->pluck('id');
        foreach ($ids as $id) {
            try {
                $made += $this->runOne((int) $id, $now);
            } catch (Throwable $exception) {
                // One series must not hold up the others; it is tried again on the next run.
                Log::warning('Assessment assignment series run failed.', ['series_id' => $id, 'exception' => $exception::class, 'message' => $exception->getMessage()]);
            }
        }

        return $made;
    }

    private function runOne(int $id, Carbon $now): int
    {
        return DB::transaction(function () use ($id, $now): int {
            $series = DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->first();
            $made = 0;
            while ($series->status === 'active' && $series->next_opens_at !== null && Carbon::parse($series->next_opens_at)->lte($now)) {
                $opensAt = Carbon::parse($series->next_opens_at);
                $dueAt = $series->due_after_minutes === null ? null : $opensAt->copy()->addMinutes((int) $series->due_after_minutes);
                $missed = $dueAt === null ? $opensAt->copy()->addHours(self::CATCH_UP_HOURS)->lte($now) : $dueAt->lte($now);
                if (! $missed) {
                    $reason = $this->makeDate($series, $opensAt, $dueAt);
                    if ($reason !== null) {
                        DB::table(self::TABLE)->where('id', $id)->update([
                            'status' => 'stopped', 'stop_reason' => $reason, 'stopped_at' => $now, 'next_opens_at' => null, 'updated_at' => $now,
                        ]);

                        return $made;
                    }
                    $made++;
                }
                $next = $this->nextOpening($series, $opensAt->copy()->addMinute());
                DB::table(self::TABLE)->where('id', $id)->update([
                    'next_opens_at' => $next,
                    'status' => $next === null ? 'finished' : 'active',
                    'updated_at' => $now,
                ]);
                $series->next_opens_at = $next;
                $series->status = $next === null ? 'finished' : 'active';
            }

            return $made;
        });
    }

    /**
     * Giving a quiz is authoring work (ADR-0033 D3): the routes ask for `assessment.authoring`, and so does each date
     * of a series. Read from the creator's group as it is now: this runs in a scheduled task, outside the request
     * whose answer TeacherPermissions::may() remembers.
     */
    private function mayAuthor(User $creator): bool
    {
        if ($creator->role === 'customer_admin') {
            return true;
        }
        $permissions = app(TeacherPermissions::class);
        $customerId = (int) $creator->customer_id;
        $groupId = (int) ($creator->teacher_permission_group_id ?? $permissions->defaultGroup($customerId)->id);

        return $creator->role === 'teacher' && in_array('assessment.authoring', $permissions->keysOfGroup($customerId, $groupId), true);
    }

    /** One date as an assignment, by the series' creator; the reason the series stops when it cannot be made. */
    private function makeDate(object $series, Carbon $opensAt, ?Carbon $dueAt): ?string
    {
        $customerId = (int) $series->customer_id;
        $creator = User::query()->where('customer_id', $customerId)->find($series->created_by);
        if (! $creator || $creator->status !== 'active' || ! $this->mayAuthor($creator)) {
            return 'no_permission';
        }
        $quiz = DB::table(AssessmentQuizService::TABLE)->where('customer_id', $customerId)->where('id', $series->quiz_id)->first();
        if (! $quiz || $quiz->status !== 'published' || $quiz->current_version_id === null) {
            return 'quiz_unavailable';
        }
        $cohortStatus = DB::table('core_course_cohorts')->where('customer_id', $customerId)->where('id', $series->cohort_id)->value('status');
        if ($cohortStatus !== 'active') {
            return 'cohort_inactive';
        }

        try {
            $this->assignments->create($customerId, $creator, [
                'quiz_id' => (int) $series->quiz_id,
                'target_type' => 'cohort',
                'cohort_id' => (int) $series->cohort_id,
                'student_ids' => [],
                'opens_at' => $opensAt,
                'due_at' => $dueAt,
                'lock_after_due' => (bool) $series->lock_after_due,
                'note' => $series->note,
                'series_id' => (int) $series->id,
                'series_date' => $opensAt->toDateString(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // This date was made already.
        } catch (ValidationException $exception) {
            $field = array_key_first($exception->errors());

            return match ($field) {
                'quiz_id' => 'quiz_unavailable',
                'cohort_id' => 'no_permission',
                default => 'invalid_window',
            };
        } catch (HttpExceptionInterface) {
            // The creator can no longer see the quiz.
            return 'no_permission';
        }

        return null;
    }

    /** The first opening time at or after `$from` on a chosen weekday within the series' dates, or null. */
    public function nextOpening(object $series, Carbon $from): ?Carbon
    {
        $endsOn = Carbon::parse($series->ends_on)->startOfDay();
        $day = Carbon::parse($series->starts_on)->startOfDay()->max($from->copy()->startOfDay());
        [$hour, $minute] = array_map('intval', explode(':', (string) $series->open_time));
        for (; $day->lte($endsOn); $day->addDay()) {
            $opening = $day->copy()->setTime($hour, $minute);
            if (((int) $series->weekdays & (1 << ($day->dayOfWeekIso - 1))) && $opening->gte($from)) {
                return $opening;
            }
        }

        return null;
    }

    /** @return list<int> the weekdays of a mask, 1 (Thứ Hai) … 7 (Chủ nhật) */
    public static function days(int $mask): array
    {
        return array_values(array_filter(range(1, 7), fn (int $day) => (bool) ($mask & (1 << ($day - 1)))));
    }
}
