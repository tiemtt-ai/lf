<?php

namespace App\Services;

use App\Services\Assessment\AssessmentAttemptService;
use App\Services\Assessment\AssessmentCompositeAttemptService;
use App\Services\Assessment\AssessmentCompositeService;
use App\Services\Assessment\AssessmentLearnerService;
use App\Services\Assessment\AssessmentQuizService;
use App\Support\CourseQuizVerdict;
use App\Support\CourseType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quiz Activities of a course for the learner (ADR-0032): the quiz card of the lesson page and starting an attempt. The
 * course runtime decides access (as for every Activity); the Kiểm tra module owns the attempt itself.
 */
class LearnerCourseQuizService
{
    public function __construct(
        private readonly VersionActivityAccessService $activityAccess,
        private readonly VersionLessonAccessService $lessonAccess,
        private readonly AssessmentCompositeAttemptService $composites,
        private readonly AssessmentLearnerService $learner,
    ) {}

    /** Starts or resumes the attempt; null when the learner may not take this Activity now (the caller answers 403). */
    public function start(int $customerId, int $studentId, int $enrollmentId, int $versionActivityId): ?object
    {
        $lessonId = DB::table('core_course_template_version_activities')->where('customer_id', $customerId)
            ->where('id', $versionActivityId)->where('activity_type', 'quiz')->value('version_lesson_id');
        abort_if($lessonId === null, 404);
        // The learner's own Enrollment, not cancelled: a cancelled one takes no answer, even to an open attempt (ADR-0032 D2).
        $enrollmentStatus = DB::table('core_course_enrollments')->where('customer_id', $customerId)
            ->where('id', $enrollmentId)->where('student_id', $studentId)->value('status');
        if ($enrollmentStatus === null || $enrollmentStatus === 'cancelled') {
            return null;
        }
        $this->learner->closeOverdue($customerId, $studentId);
        $open = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)->where('user_id', $studentId)
            ->where('enrollment_id', $enrollmentId)->where('version_activity_id', $versionActivityId)
            ->where('status', 'in_progress')->exists();
        // An attempt already open may always be finished (ADR-0032): access that closed meanwhile (a lesson or
        // Activity locked again, a date passed) only stops a new one.
        if (! $open) {
            if (! $this->activityAccess->decide($studentId, $enrollmentId, $versionActivityId)->allowed
                || ! $this->lessonAccess->decide($studentId, $enrollmentId, (int) $lessonId)->allowed) {
                return null;
            }
            // A class that has ended starts no new attempt; one already open may still be finished (Amendment 1.4).
            if (CourseClassReview::only($customerId, $enrollmentId)) {
                return null;
            }
            // A class learner gets another attempt only when the class page offers one (MK Live 3.1): not after "Đạt".
            if ($this->classBased($customerId, $enrollmentId)) {
                $activity = DB::table('core_course_template_version_activities')->where('customer_id', $customerId)
                    ->where('id', $versionActivityId)->first();
                $card = $this->cards($customerId, $studentId, $enrollmentId, collect([$activity]))->first();
                if ($card === null || ! self::classOffersAttempt($card)) {
                    return null;
                }
            }
        }

        // A Bài thi tổ hợp starts its first stage with it (ADR-0032 Amendment 1.3); any other quiz as before.
        return $this->composites->startForActivity($customerId, $studentId, $enrollmentId, $versionActivityId);
    }

    private function classBased(int $customerId, int $enrollmentId): bool
    {
        return CourseType::isClassBased(DB::table('core_course_enrollments as enrollments')
            ->join('core_course_template_versions as versions', function ($join) use ($customerId): void {
                $join->on('versions.id', '=', 'enrollments.version_id')->where('versions.customer_id', $customerId);
            })
            ->where('enrollments.customer_id', $customerId)->where('enrollments.id', $enrollmentId)
            ->value('versions.course_type_snapshot'));
    }

    /**
     * The quiz card of each Quiz Activity, keyed by Version Activity id: the frozen version, attempts used / allowed, the
     * open attempt and the finished ones with what the learner may see of them (ADR-0025 D12).
     *
     * @param  Collection<int, object>  $activities  Version Activities of one Lesson
     * @return Collection<int, object>
     */
    /**
     * Whether a class learner is offered another attempt (MK Live 3.1): attempts are left, and either none was handed in
     * yet or the attempt that counts is "Chưa đạt". The class page and the result page of a class attempt both ask this.
     */
    public static function classOffersAttempt(object $card): bool
    {
        return $card->left > 0
            && ($card->finished->isEmpty() || ($card->best !== null && ! $card->best->verdict['passed']));
    }

    public function cards(int $customerId, int $studentId, int $enrollmentId, Collection $activities): Collection
    {
        $quizActivities = $activities->where('activity_type', 'quiz');
        if ($quizActivities->isEmpty()) {
            return collect();
        }
        $this->learner->closeOverdue($customerId, $studentId);
        $snapshots = DB::table('core_course_template_version_activities')->where('customer_id', $customerId)
            ->whereIn('id', $quizActivities->pluck('id'))->pluck('assessment_quiz_version_id_snapshot', 'id');
        $versions = DB::table(AssessmentQuizService::VERSIONS_TABLE)->where('customer_id', $customerId)
            ->whereIn('id', $snapshots->filter()->values())->get()->keyBy('id');
        // A Bài thi tổ hợp shows its stages instead of questions (ADR-0032 Amendment 1.3).
        $stageCounts = DB::table(AssessmentCompositeService::VERSION_STAGES_TABLE)->where('customer_id', $customerId)
            ->whereIn('quiz_version_id', $versions->keys())->groupBy('quiz_version_id')
            ->selectRaw('quiz_version_id, count(*) as stages')->pluck('stages', 'quiz_version_id');
        $attempts = DB::table(AssessmentAttemptService::TABLE)->where('customer_id', $customerId)
            ->where('user_id', $studentId)->where('enrollment_id', $enrollmentId)->whereIn('version_activity_id', $quizActivities->pluck('id'))
            ->orderBy('attempt_no')->get()->groupBy('version_activity_id');

        $eliminated = AssessmentCompositeAttemptService::eliminatedIds($customerId, $attempts->flatten(1)->pluck('id'));

        return $quizActivities->mapWithKeys(function (object $activity) use ($snapshots, $versions, $attempts, $stageCounts, $eliminated): array {
            $version = $versions->get($snapshots->get($activity->id));
            $mine = $attempts->get($activity->id, collect())->values();
            $finished = $mine->where('status', '!=', 'in_progress')->values()
                ->each(function (object $attempt) use ($version, $activity, $eliminated): void {
                    $attempt->visible = $version ? $this->learner->visibility($attempt, $version) : ['score' => false];
                    $attempt->eliminated = isset($eliminated[(int) $attempt->id]);
                    // Đạt / Chưa đạt against the Activity's threshold (ADR-0032 Amendment 1.1).
                    $attempt->verdict = CourseQuizVerdict::of($activity, $attempt, $attempt->visible);
                });
            // A version may give unlimited attempts (ADR-0036 D3): null.
            $max = $version === null ? 0 : ($version->max_attempts === null ? null : (int) $version->max_attempts);

            return [$activity->id => (object) [
                'version' => $version,
                'stages' => $version === null ? 0 : (int) ($stageCounts[$version->id] ?? 0),
                'open' => $mine->firstWhere('status', 'in_progress'),
                'finished' => $finished,
                // The attempt that counts: the graded one with the highest percentage (ADR-0032 D3), when it has a verdict.
                'best' => $finished->filter(fn (object $attempt): bool => $attempt->verdict !== null)
                    ->sortByDesc(fn (object $attempt): float => (float) $attempt->score_percentage)->first(),
                'used' => $mine->count(),
                'max' => $max,
                'left' => $max === null ? PHP_INT_MAX : max(0, $max - $mine->count()),
            ]];
        });
    }
}
