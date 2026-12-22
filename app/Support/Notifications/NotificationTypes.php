<?php

namespace App\Support\Notifications;

use App\Http\Controllers\Assessment\AssessmentLearnerController;
use Illuminate\Support\Carbon;

/**
 * Loại thông báo (ADR-0037 D2.6): the registry of every notification type. A row keeps only its type, subject and
 * parameters; its sentence (in the viewer's language) and its link are made here when it is shown or opened. A type
 * that is no longer here shows a generic sentence and no link.
 */
final class NotificationTypes
{
    /** Bài đã mở (ADR-0037 D4.1). */
    public const ASSIGNMENT_OPENED = 'assessment.assignment_opened';

    /** Sắp hết hạn (D4.2). */
    public const ASSIGNMENT_DUE_SOON = 'assessment.assignment_due_soon';

    /** Giáo viên nhắc (D4.3). */
    public const ASSIGNMENT_REMINDER = 'assessment.assignment_reminder';

    public const SUBJECT_ASSIGNMENT = 'assessment_assignment';

    /** Sắp đến giờ thi Nói (ADR-0038 D6.1). */
    public const INTERVIEW_REMINDER = 'assessment.interview_reminder';

    /** Lịch thi Nói bị huỷ (D6.2). */
    public const INTERVIEW_CANCELLED = 'assessment.interview_cancelled';

    /** Lịch thi Nói được đặt hộ (D6.3): staff booked the student's first ca. */
    public const INTERVIEW_BOOKED = 'assessment.interview_booked';

    /** Lịch thi Nói thay đổi (D6.3). */
    public const INTERVIEW_CHANGED = 'assessment.interview_changed';

    /** A lượt làm Bài thi tổ hợp (the chặng Nói hẹn giờ is on its page). */
    public const SUBJECT_ATTEMPT = 'assessment_attempt';

    /** Điểm đổi do sửa đáp án (ADR-0036 Amendment 1.8, D9.6.8); the subject is the attempt. */
    public const SCORE_UPDATED = 'assessment.score_updated';

    /**
     * The sentence and icon of a row.
     *
     * @return array{text: string, icon: string}
     */
    public static function present(object $row): array
    {
        $data = is_array($row->data) ? $row->data : (json_decode((string) $row->data, true) ?: []);
        $quiz = (string) ($data['quiz'] ?? '');
        $exam = ($data['mode'] ?? null) === 'exam';
        $due = isset($data['due_at']) ? self::time($data['due_at']) : null;

        return match ($row->type) {
            self::ASSIGNMENT_OPENED => [
                'text' => $due === null
                    ? __('lf.LF_notification_assignment_opened', ['quiz' => $quiz])
                    : __($exam ? 'lf.LF_notification_assignment_opened_closes' : 'lf.LF_notification_assignment_opened_due', ['quiz' => $quiz, 'time' => $due]),
                'icon' => 'open',
            ],
            self::ASSIGNMENT_DUE_SOON => [
                'text' => __($exam ? 'lf.LF_notification_assignment_due_soon_closes' : 'lf.LF_notification_assignment_due_soon', ['quiz' => $quiz, 'time' => (string) $due]),
                'icon' => 'clock',
            ],
            self::ASSIGNMENT_REMINDER => [
                'text' => trim(__('lf.LF_notification_assignment_reminder', ['actor' => (string) ($data['actor'] ?? ''), 'quiz' => $quiz]).' '
                    .($due === null ? '' : __($exam ? 'lf.LF_notification_closes_at' : 'lf.LF_notification_due_at', ['time' => $due]))),
                'icon' => 'bell',
            ],
            self::INTERVIEW_REMINDER, self::INTERVIEW_BOOKED, self::INTERVIEW_CHANGED => [
                'text' => trim(__(match ($row->type) {
                    self::INTERVIEW_REMINDER => 'lf.LF_notification_interview_reminder',
                    self::INTERVIEW_BOOKED => 'lf.LF_notification_interview_booked',
                    default => 'lf.LF_notification_interview_changed',
                }, [
                    'quiz' => $quiz, 'time' => isset($data['starts_at']) ? self::time($data['starts_at']) : '',
                ]).' '.(($data['online'] ?? false) ? __('lf.LF_notification_interview_online') : (filled($data['place'] ?? null) ? __('lf.LF_notification_interview_place', ['place' => $data['place']]) : ''))),
                'icon' => $row->type === self::INTERVIEW_REMINDER ? 'clock' : 'bell',
            ],
            self::INTERVIEW_CANCELLED => [
                'text' => __('lf.LF_notification_interview_cancelled', ['quiz' => $quiz, 'time' => isset($data['starts_at']) ? self::time($data['starts_at']) : '']),
                'icon' => 'bell',
            ],
            self::SCORE_UPDATED => ['text' => __('lf.LF_notification_score_updated', ['quiz' => $quiz]), 'icon' => 'bell'],
            default => ['text' => __('lf.LF_notification_generic'), 'icon' => 'bell'],
        };
    }

    /** Where opening a row leads; the page checks access as always (D1.3). */
    public static function url(object $row): ?string
    {
        return match ($row->type) {
            self::ASSIGNMENT_OPENED, self::ASSIGNMENT_DUE_SOON, self::ASSIGNMENT_REMINDER => AssessmentLearnerController::examsUrl((int) $row->subject_id),
            // The exam page shows the ca, or the ca to choose (ADR-0038 D3.5).
            self::INTERVIEW_REMINDER, self::INTERVIEW_CANCELLED, self::INTERVIEW_BOOKED, self::INTERVIEW_CHANGED => route('student.assessments.attempts.show', (int) $row->subject_id),
            self::SCORE_UPDATED => route('student.assessments.attempts.result', (int) $row->subject_id),
            default => null,
        };
    }

    private static function time(string $value): string
    {
        return Carbon::parse($value)->timezone(config('app.timezone'))->format('d/m/Y H:i');
    }
}
