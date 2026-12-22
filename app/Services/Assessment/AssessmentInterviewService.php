<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use App\Services\Notifications\NotificationService;
use App\Services\TeacherPermissions;
use App\Support\Notifications\NotificationTypes;
use App\Support\ScoreNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Chặng Nói hẹn giờ of a Bài thi tổ hợp (ADR-0038): ca hỏi thi (core_assessment_interview_slots), the bookings of
 * students in them (core_assessment_interview_bookings) and what the examiner records. The stage itself moves through
 * AssessmentCompositeAttemptService, which holds the composite lock; booking locks the stage row, then the ca row.
 */
final class AssessmentInterviewService
{
    public const SLOTS_TABLE = 'core_assessment_interview_slots';

    public const BOOKINGS_TABLE = 'core_assessment_interview_bookings';

    /** A student books, changes or cancels up to this many hours before the ca (ADR-0038 D3.3). */
    public const CUTOFF_HOURS = 2;

    /** The meeting link shows from this many minutes before the ca (D3.5). */
    public const LINK_BEFORE_MINUTES = 15;

    /** "Sắp đến giờ thi Nói", hours before the ca (D6.1). */
    public const REMIND_HOURS = 24;

    public const MAX_CAPACITY = 50;

    /** Ca made at once by "Mở nhiều ca" (D2.4). */
    public const MAX_BATCH = 40;

    public function __construct(
        private readonly AssessmentCompositeService $composites,
        private readonly AssessmentCompositeAttemptService $compositeAttempts,
        private readonly AssessmentGradingService $grading,
        private readonly AssessmentAttemptService $attempts,
        private readonly NotificationService $notifications,
    ) {}

    // ---- Ca hỏi thi (D2) -------------------------------------------------------------------------------------------

    /**
     * The chặng Nói hẹn giờ ca are made for, or null: the current version's; when that has none (published again
     * without it), the newest older one students still wait on, so their ca can still be opened (D2, D5).
     */
    public function interviewStage(int $customerId, object $quiz): ?object
    {
        if ($quiz->current_version_id === null) {
            return null;
        }
        $stages = DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('customer_id', $customerId)->where('stage_mode', 'interview')
            ->whereIn('quiz_version_id', fn ($query) => $query->select('id')->from(AssessmentQuizService::VERSIONS_TABLE)
                ->where('customer_id', $customerId)->where('quiz_id', $quiz->id))
            ->orderByDesc('quiz_version_id')->get();

        return $stages->firstWhere('quiz_version_id', $quiz->current_version_id)
            ?? $stages->first(fn (object $stage) => DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
                ->where('version_stage_id', $stage->id)->whereNotNull('interview_due_at')->where('status', 'pending')->exists());
    }

    /**
     * The ca of a composite, newest first by start, each with its booked students (`bookings`) and seats taken.
     *
     * @return Collection<int, object>
     */
    public function slots(int $customerId, int $quizId, bool $past = false): Collection
    {
        $slots = DB::table(self::SLOTS_TABLE.' as sl')->leftJoin('users as ex', 'ex.id', '=', 'sl.examiner_id')
            ->where('sl.customer_id', $customerId)->where('sl.quiz_id', $quizId)
            ->when($past, fn ($query) => $query->where('sl.ends_at', '<', now()), fn ($query) => $query->where('sl.ends_at', '>=', now()))
            ->orderBy('sl.starts_at', $past ? 'desc' : 'asc')->limit(200)
            ->get(['sl.*', 'ex.name as examiner_name']);

        return $this->withBookings($customerId, $slots);
    }

    public function slot(int $customerId, int $slotId): object
    {
        $slot = DB::table(self::SLOTS_TABLE.' as sl')->leftJoin('users as ex', 'ex.id', '=', 'sl.examiner_id')
            ->where('sl.customer_id', $customerId)->where('sl.id', $slotId)->first(['sl.*', 'ex.name as examiner_name']);
        abort_if(! $slot, 404);

        return $slot;
    }

    /** Whether the user is the examiner of any ca (the menu of a teacher; D4.1). */
    public static function isExaminer(int $customerId, int $userId): bool
    {
        return DB::table(self::SLOTS_TABLE)->where('customer_id', $customerId)->where('examiner_id', $userId)->exists();
    }

    /**
     * Whether the centre uses chặng Nói hẹn giờ (ADR-0036 Amendment 1.11, D12.2): a Bài thi tổ hợp with an interview
     * stage, draft or published, or a ca made already. "Lịch hỏi thi" stays out of the menu until then.
     */
    public static function inUse(int $customerId): bool
    {
        return DB::table(AssessmentCompositeService::STAGES_TABLE)->where('customer_id', $customerId)->where('stage_mode', 'interview')->exists()
            || DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('customer_id', $customerId)->where('stage_mode', 'interview')->exists()
            || DB::table(self::SLOTS_TABLE)->where('customer_id', $customerId)->exists();
    }

    /**
     * Whether Lịch hỏi thi shows for the user (D12.2): the centre uses chặng Nói hẹn giờ, and an admin, a teacher who
     * authors, or the examiner of a ca. Since Amendment 1.21 it is a tab of Kết quả & Chấm bài, not a menu item.
     */
    public static function shownTo(?User $user): bool
    {
        if ($user === null || ! self::inUse((int) $user->customer_id)) {
            return false;
        }

        return $user->role === 'customer_admin'
            || app(TeacherPermissions::class)->may($user, 'assessment.authoring')
            || self::isExaminer((int) $user->customer_id, (int) $user->id);
    }

    /** Teachers and admins of the tenant who may be examiners (D2.2). */
    public function examiners(int $customerId): Collection
    {
        return DB::table('users')->where('customer_id', $customerId)->whereIn('role', ['teacher', 'customer_admin'])
            ->where('status', 'active')->orderBy('name')->get(['id', 'name', 'role']);
    }

    /**
     * Mở ca (D2.4): one ca, or the ca of a day from `from` to `to`, each `length` minutes.
     *
     * @param  array{date: string, from: string, to: string|null, length: int, examiner_id: int, capacity: int, place_type: string, place: string|null, meeting_url: string|null, note: string|null}  $data
     */
    public function createSlots(int $customerId, User $user, int $quizId, array $data): int
    {
        return DB::transaction(function () use ($customerId, $user, $quizId, $data): int {
            $quiz = $this->composites->find($customerId, $user, $quizId, true);
            abort_if($this->interviewStage($customerId, $quiz) === null, 404);
            $this->assertExaminer($customerId, (int) $data['examiner_id']);
            $start = Carbon::parse($data['date'].' '.$data['from'], config('app.timezone'));
            $end = $data['to'] ? Carbon::parse($data['date'].' '.$data['to'], config('app.timezone')) : $start->copy()->addMinutes($data['length']);
            if ($start->lte(now())) {
                throw ValidationException::withMessages(['from' => __('lf.LF_assessment_interview_error_past')]);
            }
            $times = [];
            for ($at = $start->copy(); $at->copy()->addMinutes($data['length'])->lte($end); $at->addMinutes($data['length'])) {
                $times[] = [$at->copy(), $at->copy()->addMinutes($data['length'])];
            }
            if ($times === []) {
                throw ValidationException::withMessages(['to' => __('lf.LF_assessment_interview_error_range')]);
            }
            if (count($times) > self::MAX_BATCH) {
                throw ValidationException::withMessages(['to' => __('lf.LF_assessment_interview_error_batch', ['max' => self::MAX_BATCH])]);
            }
            $this->assertExaminerFree($customerId, (int) $data['examiner_id'], $times[0][0], end($times)[1], null);

            $now = now();
            DB::table(self::SLOTS_TABLE)->insert(array_map(fn (array $time) => [
                'customer_id' => $customerId,
                'quiz_id' => $quizId,
                'examiner_id' => $data['examiner_id'],
                'starts_at' => $time[0],
                'ends_at' => $time[1],
                'capacity' => $data['capacity'],
                'place_type' => $data['place_type'],
                'place' => $data['place_type'] === 'center' ? $data['place'] : null,
                'meeting_url' => $data['place_type'] === 'online' ? $data['meeting_url'] : null,
                'note' => $data['note'],
                'status' => 'open',
                'created_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $times));

            return count($times);
        });
    }

    /**
     * Sửa ca (D2.5). With students booked only the examiner, the place, the link and the note change, and they are told.
     *
     * @param  array{date: string, from: string, length: int, examiner_id: int, capacity: int, place_type: string, place: string|null, meeting_url: string|null, note: string|null}  $data
     */
    public function updateSlot(int $customerId, User $user, int $quizId, int $slotId, array $data): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $slotId, $data): void {
            $this->composites->find($customerId, $user, $quizId, true);
            $slot = $this->lockSlot($customerId, $quizId, $slotId);
            if ($slot->status !== 'open') {
                throw ValidationException::withMessages(['slot' => __('lf.LF_assessment_interview_error_slot_cancelled')]);
            }
            $this->assertExaminer($customerId, (int) $data['examiner_id']);
            $booked = $this->booked($customerId, $slotId);
            $start = Carbon::parse($data['date'].' '.$data['from'], config('app.timezone'));
            $end = $start->copy()->addMinutes($data['length']);
            $moved = ! $start->equalTo(Carbon::parse($slot->starts_at)) || ! $end->equalTo(Carbon::parse($slot->ends_at));
            // A ca with a student booked, or one already heard (Hoàn tất / Vắng), keeps its time: what was recorded
            // happened then.
            if ($moved && ($booked->isNotEmpty() || DB::table(self::BOOKINGS_TABLE)->where('customer_id', $customerId)
                ->where('slot_id', $slotId)->whereIn('status', ['done', 'absent'])->exists())) {
                throw ValidationException::withMessages(['from' => __('lf.LF_assessment_interview_error_time_booked')]);
            }
            // An interview under way is recorded by its examiner (D4.2): the ca changes hands once it is finished.
            if ((int) $slot->examiner_id !== (int) $data['examiner_id'] && $this->running($customerId, $booked)) {
                throw ValidationException::withMessages(['examiner_id' => __('lf.LF_assessment_interview_error_examiner_running')]);
            }
            if ($moved && $start->lte(now())) {
                throw ValidationException::withMessages(['from' => __('lf.LF_assessment_interview_error_past')]);
            }
            if ($data['capacity'] < $booked->count()) {
                throw ValidationException::withMessages(['capacity' => __('lf.LF_assessment_interview_error_capacity', ['count' => $booked->count()])]);
            }
            $this->assertExaminerFree($customerId, (int) $data['examiner_id'], $start, $end, $slotId);
            $values = [
                'examiner_id' => $data['examiner_id'],
                'starts_at' => $start,
                'ends_at' => $end,
                'capacity' => $data['capacity'],
                'place_type' => $data['place_type'],
                'place' => $data['place_type'] === 'center' ? $data['place'] : null,
                'meeting_url' => $data['place_type'] === 'online' ? $data['meeting_url'] : null,
                'note' => $data['note'],
                'updated_at' => now(),
            ];
            DB::table(self::SLOTS_TABLE)->where('id', $slotId)->update($values);
            $changed = (int) $slot->examiner_id !== (int) $values['examiner_id'] || $slot->place_type !== $values['place_type']
                || $slot->place !== $values['place'] || $slot->meeting_url !== $values['meeting_url'];
            if ($changed && $booked->isNotEmpty()) {
                $this->notify($customerId, NotificationTypes::INTERVIEW_CHANGED, $booked, (int) $user->id);
            }
        });
    }

    /** Huỷ ca (D2.5): its bookings are cancelled and the students told; they choose another ca. Not while one is being interviewed. */
    public function cancelSlot(int $customerId, User $user, int $quizId, int $slotId): int
    {
        return DB::transaction(function () use ($customerId, $user, $quizId, $slotId): int {
            $this->composites->find($customerId, $user, $quizId, true);
            $slot = $this->lockSlot($customerId, $quizId, $slotId);
            if ($slot->status !== 'open') {
                return 0;
            }
            $booked = $this->booked($customerId, $slotId);
            // An interview under way is finished by its examiner first: cancelled, it could never be recorded (D4.2).
            if ($this->running($customerId, $booked)) {
                throw ValidationException::withMessages(['slot' => __('lf.LF_assessment_interview_error_cancel_running')]);
            }
            $now = now();
            DB::table(self::SLOTS_TABLE)->where('id', $slotId)->update(['status' => 'cancelled', 'cancelled_at' => $now,
                'cancelled_by' => $user->id, 'updated_at' => $now]);
            if ($booked->isNotEmpty()) {
                // Told before the rows change, so the notice still names the ca.
                $this->notify($customerId, NotificationTypes::INTERVIEW_CANCELLED, $booked, (int) $user->id);
                DB::table(self::BOOKINGS_TABLE)->whereIn('id', $booked->pluck('id'))->update(['status' => 'cancelled',
                    'cancelled_at' => $now, 'cancel_reason' => 'slot_cancelled', 'updated_at' => $now]);
            }

            return $booked->count();
        });
    }

    /** A ca that never had a booking is deleted; any other is cancelled instead. */
    public function deleteSlot(int $customerId, User $user, int $quizId, int $slotId): void
    {
        DB::transaction(function () use ($customerId, $user, $quizId, $slotId): void {
            $this->composites->find($customerId, $user, $quizId, true);
            $this->lockSlot($customerId, $quizId, $slotId);
            if (DB::table(self::BOOKINGS_TABLE)->where('customer_id', $customerId)->where('slot_id', $slotId)->exists()) {
                throw ValidationException::withMessages(['slot' => __('lf.LF_assessment_interview_error_delete_used')]);
            }
            DB::table(self::SLOTS_TABLE)->where('customer_id', $customerId)->where('id', $slotId)->delete();
        });
    }

    // ---- Đặt lịch (D3) ---------------------------------------------------------------------------------------------

    /**
     * What a composite attempt shows of its chặng Nói hẹn giờ: the stage, its booking (ca, examiner, place, link when
     * near) and the ca still open to it. Null for an exam without one.
     *
     * @return object{stage: object, booking: object|null, slots: Collection, history: Collection, can_change: bool}|null
     */
    public function forAttempt(int $customerId, object $attempt, bool $staff = false): ?object
    {
        $stage = DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
            ->where('attempt_id', $attempt->id)->whereNotNull('interview_due_at')->first();
        if (! $stage) {
            return null;
        }
        $bookings = DB::table(self::BOOKINGS_TABLE.' as b')
            ->join(self::SLOTS_TABLE.' as sl', function ($join): void {
                $join->on('sl.id', '=', 'b.slot_id')->on('sl.customer_id', '=', 'b.customer_id');
            })
            ->leftJoin('users as ex', 'ex.id', '=', 'sl.examiner_id')
            ->where('b.customer_id', $customerId)->where('b.attempt_stage_id', $stage->id)->orderByDesc('b.id')
            ->get(['b.*', 'sl.starts_at', 'sl.ends_at', 'sl.place_type', 'sl.place', 'sl.meeting_url', 'sl.note', 'sl.examiner_id', 'ex.name as examiner_name']);
        $booking = $bookings->firstWhere('status', 'booked');
        if ($booking) {
            $booking->show_link = $booking->meeting_url !== null
                && now()->gte(Carbon::parse($booking->starts_at)->subMinutes(self::LINK_BEFORE_MINUTES)) && now()->lt(Carbon::parse($booking->ends_at));
        }
        $open = $stage->status === 'pending' && $attempt->user_id !== null && ! AssessmentCompositeAttemptService::cancelledFor($customerId, $attempt);

        return (object) [
            'stage' => $stage,
            'booking' => $booking,
            'history' => $bookings->where('status', '<>', 'booked')->values(),
            'slots' => $open ? $this->bookable($customerId, $attempt, $stage, $staff) : collect(),
            'can_change' => $open && ($staff || ! $booking || $this->beforeCutoff($booking->starts_at)),
        ];
    }

    /**
     * Chọn ca / đổi ca (D3): the student (or staff for them, past the 2-hour mark too) books a ca of this exam for the
     * pending chặng Nói hẹn giờ. A booking already there is replaced.
     */
    public function book(int $customerId, User $actor, object $attempt, int $slotId, bool $staff): void
    {
        DB::transaction(function () use ($customerId, $actor, $attempt, $slotId, $staff): void {
            $stage = $this->lockStage($customerId, $attempt);
            // A cancelled Enrollment or registration closes the stage (D5.4); should that close have failed, no ca is taken.
            if (AssessmentCompositeAttemptService::cancelledFor($customerId, $attempt)) {
                throw ValidationException::withMessages(['slot_id' => __('lf.LF_assessment_interview_error_state')]);
            }
            $current = DB::table(self::BOOKINGS_TABLE)->where('customer_id', $customerId)->where('attempt_stage_id', $stage->id)
                ->where('status', 'booked')->lockForUpdate()->first();
            if ($current && (int) $current->slot_id === $slotId) {
                return;
            }
            if ($current && ! $staff && ! $this->beforeCutoff($this->slot($customerId, (int) $current->slot_id)->starts_at)) {
                throw ValidationException::withMessages(['slot_id' => __('lf.LF_assessment_interview_error_locked', ['hours' => self::CUTOFF_HOURS])]);
            }
            $slot = DB::table(self::SLOTS_TABLE)->where('customer_id', $customerId)->where('id', $slotId)
                ->where('quiz_id', $attempt->quiz_id)->lockForUpdate()->first();
            if (! $slot || ! $this->offers($slot, $stage, $staff) || $this->booked($customerId, $slotId)->count() >= (int) $slot->capacity) {
                throw ValidationException::withMessages(['slot_id' => __('lf.LF_assessment_interview_error_slot_full')]);
            }
            $now = now();
            if ($current) {
                DB::table(self::BOOKINGS_TABLE)->where('id', $current->id)->update(['status' => 'cancelled', 'cancelled_at' => $now,
                    'cancel_reason' => $staff ? 'staff' : 'student', 'updated_at' => $now]);
            }
            $id = DB::table(self::BOOKINGS_TABLE)->insertGetId([
                'customer_id' => $customerId,
                'slot_id' => $slotId,
                'attempt_stage_id' => $stage->id,
                'student_id' => $attempt->user_id,
                'status' => 'booked',
                'booked_at' => $now,
                'booked_by' => $actor->id,
                // Booked within REMIND_HOURS of the ca: nothing to remind of (D6.1).
                'reminded_at' => Carbon::parse($slot->starts_at)->subHours(self::REMIND_HOURS)->lte($now) ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($staff && (int) $actor->id !== (int) $attempt->user_id) {
                $this->notify($customerId, $current ? NotificationTypes::INTERVIEW_CHANGED : NotificationTypes::INTERVIEW_BOOKED,
                    DB::table(self::BOOKINGS_TABLE)->where('id', $id)->get(), (int) $actor->id);
            }
        });
    }

    /** Huỷ lịch (D3.3): by the student until 2 hours before the ca, by staff at any time (the student is told). */
    public function cancel(int $customerId, User $actor, object $attempt, bool $staff): void
    {
        DB::transaction(function () use ($customerId, $actor, $attempt, $staff): void {
            $stage = $this->lockStage($customerId, $attempt);
            $current = DB::table(self::BOOKINGS_TABLE)->where('customer_id', $customerId)->where('attempt_stage_id', $stage->id)
                ->where('status', 'booked')->lockForUpdate()->first();
            if (! $current) {
                return;
            }
            if (! $staff && ! $this->beforeCutoff($this->slot($customerId, (int) $current->slot_id)->starts_at)) {
                throw ValidationException::withMessages(['slot_id' => __('lf.LF_assessment_interview_error_locked', ['hours' => self::CUTOFF_HOURS])]);
            }
            if ($staff && (int) $actor->id !== (int) $attempt->user_id) {
                $this->notify($customerId, NotificationTypes::INTERVIEW_CANCELLED, collect([$current]), (int) $actor->id);
            }
            $now = now();
            DB::table(self::BOOKINGS_TABLE)->where('id', $current->id)->update(['status' => 'cancelled', 'cancelled_at' => $now,
                'cancel_reason' => $staff ? 'staff' : 'student', 'updated_at' => $now]);
        });
    }

    /** The booking of a stage that ends otherwise (Enrollment cancelled) is let go. Call inside the stage's lock. */
    public function releaseBooking(int $customerId, int $stageId, string $reason): void
    {
        $now = now();
        DB::table(self::BOOKINGS_TABLE)->where('customer_id', $customerId)->where('attempt_stage_id', $stageId)->where('status', 'booked')
            ->update(['status' => 'cancelled', 'cancelled_at' => $now, 'cancel_reason' => $reason, 'updated_at' => $now]);
    }

    // ---- Lịch hỏi thi (D4) -----------------------------------------------------------------------------------------

    /**
     * Lịch hỏi thi (D4.1): ca with their students; an examiner sees their own, an admin every ca, by exam, examiner and
     * day. `view`: today, upcoming, or past ca with a student not recorded yet.
     *
     * @param  array{view: string, quiz_id?: int|null, examiner_id?: int|null, date?: string|null}  $filters
     * @return Collection<int, object>
     */
    public function schedule(int $customerId, User $user, array $filters): Collection
    {
        $view = $filters['view'];
        $day = filled($filters['date'] ?? null) ? Carbon::parse($filters['date'], config('app.timezone')) : now();
        $slots = DB::table(self::SLOTS_TABLE.' as sl')
            ->join(AssessmentQuizService::TABLE.' as z', function ($join): void {
                $join->on('z.id', '=', 'sl.quiz_id')->on('z.customer_id', '=', 'sl.customer_id');
            })
            ->leftJoin('users as ex', 'ex.id', '=', 'sl.examiner_id')
            ->where('sl.customer_id', $customerId)->where('sl.status', 'open')
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where('sl.examiner_id', $user->id))
            ->when($user->role === 'customer_admin' && ($filters['examiner_id'] ?? null), fn ($query) => $query->where('sl.examiner_id', $filters['examiner_id']))
            ->when($filters['quiz_id'] ?? null, fn ($query, $id) => $query->where('sl.quiz_id', $id))
            ->when($view === 'today', fn ($query) => $query->whereBetween('sl.starts_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()]))
            ->when($view === 'upcoming', fn ($query) => $query->where('sl.starts_at', '>', now()->endOfDay()))
            ->when($view === 'unrecorded', fn ($query) => $query->where('sl.ends_at', '<', now())
                ->whereExists(fn ($sub) => $sub->selectRaw('1')->from(self::BOOKINGS_TABLE.' as ub')
                    ->whereColumn('ub.slot_id', 'sl.id')->whereColumn('ub.customer_id', 'sl.customer_id')->where('ub.status', 'booked')))
            ->orderBy('sl.starts_at', $view === 'unrecorded' ? 'desc' : 'asc')->limit(200)
            ->get(['sl.*', 'z.title as quiz_title', 'ex.name as examiner_name']);

        return $this->withBookings($customerId, $slots);
    }

    /** The composites that have ca, for the filter of Lịch hỏi thi. */
    public function scheduleQuizzes(int $customerId, User $user): Collection
    {
        return DB::table(AssessmentQuizService::TABLE.' as z')->where('z.customer_id', $customerId)
            ->whereExists(fn ($sub) => $sub->selectRaw('1')->from(self::SLOTS_TABLE.' as fs')->whereColumn('fs.quiz_id', 'z.id')
                ->whereColumn('fs.customer_id', 'z.customer_id')
                ->when($user->role !== 'customer_admin', fn ($query) => $query->where('fs.examiner_id', $user->id)))
            ->orderBy('z.title')->get(['z.id', 'z.title']);
    }

    /** How many ca of this user's still wait for a result (the tab count). */
    public function unrecordedCount(int $customerId, User $user): int
    {
        return DB::table(self::BOOKINGS_TABLE.' as b')
            ->join(self::SLOTS_TABLE.' as sl', function ($join): void {
                $join->on('sl.id', '=', 'b.slot_id')->on('sl.customer_id', '=', 'b.customer_id');
            })
            ->where('b.customer_id', $customerId)->where('b.status', 'booked')->where('sl.ends_at', '<', now())
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where('sl.examiner_id', $user->id))
            ->count();
    }

    /**
     * A booking the user may record: they are its ca's examiner, or an admin. With the stage, the ca, the student and
     * the composite attempt.
     */
    public function booking(int $customerId, User $user, int $bookingId): object
    {
        $booking = DB::table(self::BOOKINGS_TABLE.' as b')
            ->join(self::SLOTS_TABLE.' as sl', function ($join): void {
                $join->on('sl.id', '=', 'b.slot_id')->on('sl.customer_id', '=', 'b.customer_id');
            })
            ->join(AssessmentCompositeAttemptService::STAGES_TABLE.' as st', function ($join): void {
                $join->on('st.id', '=', 'b.attempt_stage_id')->on('st.customer_id', '=', 'b.customer_id');
            })
            ->join(AssessmentQuizService::TABLE.' as z', function ($join): void {
                $join->on('z.id', '=', 'sl.quiz_id')->on('z.customer_id', '=', 'sl.customer_id');
            })
            ->leftJoin('users as s', 's.id', '=', 'b.student_id')
            ->leftJoin('users as ex', 'ex.id', '=', 'sl.examiner_id')
            ->where('b.customer_id', $customerId)->where('b.id', $bookingId)
            ->when($user->role !== 'customer_admin', fn ($query) => $query->where('sl.examiner_id', $user->id))
            ->first(['b.*', 'sl.starts_at', 'sl.ends_at', 'sl.place_type', 'sl.place', 'sl.meeting_url', 'sl.examiner_id', 'sl.quiz_id',
                'st.status as stage_status', 'st.attempt_id', 'st.version_stage_id', 'st.submit_reason as stage_reason', 'z.title as quiz_title',
                's.name as student_name', 's.email as student_email', 'ex.name as examiner_name']);
        abort_if(! $booking, 404);

        return $booking;
    }

    /** "Bắt đầu hỏi" (D4.2), from the start of the ca. Returns the attempt of the speaking quiz. */
    public function start(int $customerId, User $user, int $bookingId): object
    {
        $booking = $this->booking($customerId, $user, $bookingId);
        $this->assertRecordable($booking);

        return $this->compositeAttempts->startInterview($customerId, (int) $booking->attempt_stage_id);
    }

    /**
     * "Hoàn tất" (D4.2): the examiner's score for each question (or each criterion of its rubric) and a comment become
     * the graded answers of the speaking quiz; the stage ends and the exam is counted.
     *
     * @param  array<int, array{score?: string|null, criteria?: array<int|string, mixed>, feedback?: string|null}>  $scores  version question id =>
     */
    public function complete(int $customerId, User $user, int $bookingId, array $scores): void
    {
        DB::transaction(function () use ($customerId, $user, $bookingId, $scores): void {
            $booking = $this->booking($customerId, $user, $bookingId);
            $this->assertRecordable($booking);
            // The composite first, then the paper: the order every stage change takes.
            DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('id', $booking->attempt_id)->lockForUpdate()->first();
            $child = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
                ->where('attempt_stage_id', $booking->attempt_stage_id)->lockForUpdate()->first();
            if (! $child || $booking->stage_status !== 'in_progress' || $child->status !== 'in_progress') {
                throw ValidationException::withMessages(['scores' => __('lf.LF_assessment_interview_error_state')]);
            }
            // A stage takes the originals (ADR-0042 D6.3).
            $questions = AssessmentPaperOrder::roots($this->attempts->versionQuestions($customerId, (int) $child->quiz_version_id));
            foreach ($questions as $question) {
                $given = $scores[$question->id] ?? [];
                $rubric = json_decode((string) $question->rubric_snapshot, true);
                if (is_array($rubric)) {
                    AssessmentRubricService::score($rubric, (array) ($given['criteria'] ?? []), (float) $question->points);
                } elseif (! is_numeric($given['score'] ?? null) || (float) $given['score'] < 0 || (float) $given['score'] > (float) $question->points) {
                    throw ValidationException::withMessages(['scores.'.$question->id => __('lf.LF_assessment_result_error_max', [
                        'max' => ScoreNumber::format($question->points)])]);
                }
            }

            // The paper is handed in with an answer per question, waiting for the examiner's scores below.
            $now = now();
            foreach ($questions as $question) {
                DB::table(AssessmentAttemptService::ANSWERS_TABLE)->updateOrInsert(
                    ['customer_id' => $customerId, 'attempt_id' => $child->id, 'quiz_version_question_id' => $question->id],
                    ['question_id' => $question->question_id, 'answer_type' => QuestionTypes::get($question->question_type)->answerType($question), 'max_score' => $question->points,
                        // Answered in the interview (Thống kê: not a skipped stage, ADR-0036 D5.10).
                        'answered_at' => $now, 'grading_status' => 'pending', 'score' => null, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table(AssessmentAttemptService::TABLE)->where('id', $child->id)->update([
                'status' => 'submitted', 'grading_status' => 'pending', 'submit_reason' => 'student', 'submitted_at' => $now,
                'time_spent_seconds' => max(0, $now->getTimestamp() - strtotime((string) $child->started_at)), 'updated_at' => $now,
            ]);
            $this->compositeAttempts->closeInterview($customerId, (int) $booking->attempt_stage_id, 'examiner');
            $answers = DB::table(AssessmentAttemptService::ANSWERS_TABLE)->where('customer_id', $customerId)->where('attempt_id', $child->id)
                ->pluck('id', 'quiz_version_question_id');
            foreach ($questions as $question) {
                $given = $scores[$question->id] ?? [];
                $this->grading->grade($customerId, $user, (int) $child->id, (int) $answers[$question->id],
                    isset($given['score']) ? (string) $given['score'] : null, filled($given['feedback'] ?? null) ? (string) $given['feedback'] : null,
                    isset($given['criteria']) ? (array) $given['criteria'] : null);
            }
            DB::table(self::BOOKINGS_TABLE)->where('id', $booking->id)->update(['status' => 'done', 'recorded_at' => $now,
                'recorded_by' => $user->id, 'updated_at' => $now]);
        });
    }

    /** Whether this teacher is the examiner of a finished booking whose interview made this attempt (D4.3). */
    public function examined(int $customerId, int $userId, int $attemptId): bool
    {
        return DB::table(self::BOOKINGS_TABLE.' as b')
            ->join(self::SLOTS_TABLE.' as s', fn ($join) => $join->on('s.id', '=', 'b.slot_id')->on('s.customer_id', '=', 'b.customer_id'))
            ->join(AssessmentAttemptService::TABLE.' as a', fn ($join) => $join->on('a.attempt_stage_id', '=', 'b.attempt_stage_id')->on('a.customer_id', '=', 'b.customer_id'))
            ->where('b.customer_id', $customerId)->where('b.status', 'done')->where('s.examiner_id', $userId)->where('a.id', $attemptId)->exists();
    }

    /** "Vắng" (D4.2): only before the interview started; the stage is worth 0 and the exam ends without it. */
    public function absent(int $customerId, User $user, int $bookingId): void
    {
        DB::transaction(function () use ($customerId, $user, $bookingId): void {
            $booking = $this->booking($customerId, $user, $bookingId);
            $this->assertRecordable($booking);
            if ($booking->stage_status !== 'pending') {
                throw ValidationException::withMessages(['booking' => __('lf.LF_assessment_interview_error_state')]);
            }
            $this->compositeAttempts->closeInterview($customerId, (int) $booking->attempt_stage_id, 'absent');
            $now = now();
            DB::table(self::BOOKINGS_TABLE)->where('id', $booking->id)->update(['status' => 'absent', 'recorded_at' => $now,
                'recorded_by' => $user->id, 'updated_at' => $now]);
        });
    }

    /** "Hẹn lại" (D5.3), admin only: the stage waits again with a new due time. */
    public function reopen(int $customerId, User $user, object $attempt): void
    {
        abort_unless($user->role === 'customer_admin', 403);
        $stageId = (int) DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
            ->where('attempt_id', $attempt->id)->whereNotNull('interview_due_at')->value('id');
        abort_if($stageId === 0, 404);
        $this->compositeAttempts->reopenInterview($customerId, $stageId);
    }

    // ---- Nhắc lịch (D6) --------------------------------------------------------------------------------------------

    /** "Sắp đến giờ thi Nói" for every booking within REMIND_HOURS of its ca, every tenant. Returns how many were sent. */
    public function remind(?Carbon $now = null): int
    {
        $now ??= now();
        $rows = DB::table(self::BOOKINGS_TABLE.' as b')
            ->join(self::SLOTS_TABLE.' as sl', function ($join): void {
                $join->on('sl.id', '=', 'b.slot_id')->on('sl.customer_id', '=', 'b.customer_id');
            })
            ->where('b.status', 'booked')->whereNull('b.reminded_at')->where('sl.status', 'open')
            ->where('sl.starts_at', '<=', $now->copy()->addHours(self::REMIND_HOURS))
            ->orderBy('sl.starts_at')->limit(500)->get(['b.*', 'sl.starts_at']);
        $sent = 0;
        foreach ($rows as $row) {
            try {
                $sent += DB::transaction(function () use ($row, $now): int {
                    $booking = DB::table(self::BOOKINGS_TABLE)->where('id', $row->id)->where('status', 'booked')->whereNull('reminded_at')->lockForUpdate()->first();
                    if (! $booking) {
                        return 0;
                    }
                    $count = Carbon::parse($row->starts_at)->gt($now)
                        ? $this->notify((int) $booking->customer_id, NotificationTypes::INTERVIEW_REMINDER, collect([$booking]), null, 'asm_interview:'.$booking->id)
                        : 0;
                    DB::table(self::BOOKINGS_TABLE)->where('id', $booking->id)->update(['reminded_at' => $now, 'updated_at' => $now]);

                    return $count;
                });
            } catch (Throwable $exception) {
                Log::warning('Assessment interview reminder failed.', ['booking_id' => $row->id, 'message' => $exception->getMessage()]);
            }
        }

        return $sent;
    }

    // ---- Helpers ---------------------------------------------------------------------------------------------------

    /** @param  Collection<int, object>  $slots */
    private function withBookings(int $customerId, Collection $slots): Collection
    {
        $bookings = DB::table(self::BOOKINGS_TABLE.' as b')->leftJoin('users as s', 's.id', '=', 'b.student_id')
            ->join(AssessmentCompositeAttemptService::STAGES_TABLE.' as st', function ($join): void {
                $join->on('st.id', '=', 'b.attempt_stage_id')->on('st.customer_id', '=', 'b.customer_id');
            })
            ->where('b.customer_id', $customerId)->whereIn('b.slot_id', $slots->pluck('id'))->whereIn('b.status', ['booked', 'done', 'absent'])
            ->orderBy('b.booked_at')
            ->get(['b.*', 's.name as student_name', 's.email as student_email', 'st.attempt_id', 'st.status as stage_status', 'st.score as stage_score', 'st.max_score as stage_max'])
            ->groupBy('slot_id');

        // A ca that ever had a booking keeps it in its history: it can be cancelled, not deleted.
        $used = DB::table(self::BOOKINGS_TABLE)->where('customer_id', $customerId)->whereIn('slot_id', $slots->pluck('id'))
            ->distinct()->pluck('slot_id')->map(fn ($id) => (int) $id)->flip();

        return $slots->each(function (object $slot) use ($bookings, $used): void {
            $slot->bookings = $bookings->get($slot->id, collect())->values();
            $slot->used = $used->has((int) $slot->id);
            $slot->taken = $slot->bookings->where('status', 'booked')->count() + $slot->bookings->whereIn('status', ['done', 'absent'])->count();
        });
    }

    /** @return Collection<int, object> open ca the stage may book now */
    private function bookable(int $customerId, object $attempt, object $stage, bool $staff): Collection
    {
        $slots = DB::table(self::SLOTS_TABLE.' as sl')->leftJoin('users as ex', 'ex.id', '=', 'sl.examiner_id')
            ->where('sl.customer_id', $customerId)->where('sl.quiz_id', $attempt->quiz_id)->where('sl.status', 'open')
            ->where('sl.starts_at', '>', $staff ? now() : now()->addHours(self::CUTOFF_HOURS))
            ->where('sl.starts_at', '<', $stage->interview_due_at)
            ->orderBy('sl.starts_at')->limit(200)
            ->get(['sl.*', 'ex.name as examiner_name']);
        $taken = DB::table(self::BOOKINGS_TABLE)->where('customer_id', $customerId)->whereIn('slot_id', $slots->pluck('id'))
            ->where('status', 'booked')->groupBy('slot_id')->selectRaw('slot_id, count(*) as taken')->pluck('taken', 'slot_id');

        return $slots->each(fn (object $slot) => $slot->left = (int) $slot->capacity - (int) ($taken[$slot->id] ?? 0))
            ->filter(fn (object $slot) => $slot->left > 0)->values();
    }

    private function offers(object $slot, object $stage, bool $staff): bool
    {
        $start = Carbon::parse($slot->starts_at);

        return $slot->status === 'open' && $stage->status === 'pending' && $start->lt(Carbon::parse($stage->interview_due_at))
            && $start->gt($staff ? now() : now()->addHours(self::CUTOFF_HOURS));
    }

    private function beforeCutoff(string $startsAt): bool
    {
        return now()->addHours(self::CUTOFF_HOURS)->lt(Carbon::parse($startsAt));
    }

    /** The pending chặng Nói hẹn giờ of a composite attempt, locked; 404 without one, an error once it is no longer pending. */
    private function lockStage(int $customerId, object $attempt): object
    {
        $stage = DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
            ->where('attempt_id', $attempt->id)->whereNotNull('interview_due_at')->lockForUpdate()->first();
        abort_if(! $stage, 404);
        if ($stage->status !== 'pending') {
            throw ValidationException::withMessages(['slot_id' => __('lf.LF_assessment_interview_error_state')]);
        }

        return $stage;
    }

    private function lockSlot(int $customerId, int $quizId, int $slotId): object
    {
        $slot = DB::table(self::SLOTS_TABLE)->where('customer_id', $customerId)->where('quiz_id', $quizId)->where('id', $slotId)->lockForUpdate()->first();
        abort_if(! $slot, 404);

        return $slot;
    }

    /**
     * The bookings standing on a ca, read locked: callers hold the ca's lock, and a plain read under REPEATABLE READ
     * would see the snapshot from before it, missing a booking just made (a seat counted twice).
     *
     * @return Collection<int, object>
     */
    private function booked(int $customerId, int $slotId): Collection
    {
        return DB::table(self::BOOKINGS_TABLE)->where('customer_id', $customerId)->where('slot_id', $slotId)->where('status', 'booked')
            ->lockForUpdate()->get();
    }

    /** @param  Collection<int, object>  $booked */
    private function running(int $customerId, Collection $booked): bool
    {
        return $booked->isNotEmpty() && DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('customer_id', $customerId)
            ->whereIn('id', $booked->pluck('attempt_stage_id'))->where('status', 'in_progress')->lockForUpdate()->get(['id'])->isNotEmpty();
    }

    private function assertExaminer(int $customerId, int $userId): void
    {
        if (! $this->examiners($customerId)->contains('id', $userId)) {
            throw ValidationException::withMessages(['examiner_id' => __('lf.LF_assessment_interview_error_examiner')]);
        }
    }

    /** One examiner, no two open ca at once (D2.6). */
    private function assertExaminerFree(int $customerId, int $examinerId, Carbon $start, Carbon $end, ?int $except): void
    {
        // Read locked, so a ca made or moved meanwhile is seen (not the snapshot from before the lock).
        $clash = DB::table(self::SLOTS_TABLE)->where('customer_id', $customerId)->where('examiner_id', $examinerId)
            ->lockForUpdate()->get(['id', 'status', 'starts_at', 'ends_at'])
            ->contains(fn (object $slot) => $slot->status === 'open' && (int) $slot->id !== $except
                && Carbon::parse($slot->starts_at)->lt($end) && Carbon::parse($slot->ends_at)->gt($start));
        if ($clash) {
            throw ValidationException::withMessages(['examiner_id' => __('lf.LF_assessment_interview_error_overlap')]);
        }
    }

    /** Recorded from the start of the ca, and only while the booking stands. */
    private function assertRecordable(object $booking): void
    {
        if ($booking->status !== 'booked') {
            throw ValidationException::withMessages(['booking' => __('lf.LF_assessment_interview_error_recorded')]);
        }
        if (now()->lt(Carbon::parse($booking->starts_at))) {
            throw ValidationException::withMessages(['booking' => __('lf.LF_assessment_interview_error_not_yet')]);
        }
    }

    /**
     * Tells the students of these bookings about their ca (ADR-0037 bell): the exam, the time and the place.
     *
     * @param  Collection<int, object>  $bookings
     */
    private function notify(int $customerId, string $type, Collection $bookings, ?int $actorId, ?string $dedupe = null): int
    {
        $sent = 0;
        foreach ($bookings as $booking) {
            $slot = $this->slot($customerId, (int) $booking->slot_id);
            $attemptId = (int) DB::table(AssessmentCompositeAttemptService::STAGES_TABLE)->where('id', $booking->attempt_stage_id)->value('attempt_id');
            $sent += $this->notifications->send($customerId, $type, [(int) $booking->student_id], [
                'quiz' => (string) DB::table(AssessmentQuizService::TABLE)->where('id', $slot->quiz_id)->value('title'),
                'starts_at' => Carbon::parse($slot->starts_at)->toIso8601String(),
                'place' => $slot->place_type === 'online' ? null : $slot->place,
                'online' => $slot->place_type === 'online',
            ], NotificationTypes::SUBJECT_ATTEMPT, $attemptId, $actorId, $dedupe);
        }

        return $sent;
    }
}
