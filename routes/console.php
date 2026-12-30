<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Job-state recovery only; this does not schedule Media storage deletion.
Schedule::command('media:recover-document-processing')->everyMinute()->withoutOverlapping(2);
Schedule::command('media:recover-audio-processing')->everyMinute()->withoutOverlapping(2);

// Backstop for the MediaFileDeleted listener (ADR-0020 D5); local database only.
Schedule::command('ai:vision-reconcile-media-deletion')->everyFifteenMinutes()->withoutOverlapping(15);

// Backstop for Step 7 Authoring Proposal erasure; local database only.
Schedule::command('ai:authoring-reconcile-erasure')->everyFifteenMinutes()->withoutOverlapping(15);

// Media → Knowledge sync (Knowledge Sync Contract): source of truth for create,
// stale/archive and delete; the Media events only shorten the delay.
Schedule::command('ai:knowledge-sync')->everyTenMinutes()->withoutOverlapping(30);

// Expiry is a system-owned Enrollment transition (LF-Core-Course, Enrollment lifecycle).
Schedule::command('course:expire-enrollments')->everyFiveMinutes()->withoutOverlapping(10);

// Time-out of attempts the student left open (ADR-0025 Amendment 1.3, D10a); local database only.
Schedule::command('assessment:close-overdue')->everyMinute()->withoutOverlapping(5);

// Giao lặp lại (ADR-0036 Amendment 1.4, D4.7): each series date becomes an assignment at its opening time.
Schedule::command('assessment:run-assignment-series')->everyMinute()->withoutOverlapping(5);

// Nhắc Lượt giao (ADR-0037 D4): "Bài đã mở" and "Sắp hết hạn" when their time comes, missed ones while still in time.
Schedule::command('assessment:notify-assignments')->everyMinute()->withoutOverlapping(5);

// Unpacked question-import .zip folders a fatal error left behind (ADR-0036 Amendment 1.23); local disk only.
Schedule::command('assessment:prune-import-temp')->hourly()->withoutOverlapping(30);

// ADR-0046 D7: uploads and drafts of Tạo đề từ ảnh go after 7 days; a capture a dropped worker left is stopped.
Schedule::command('assessment:capture-prune')->everyTenMinutes()->withoutOverlapping(30);

// Thông báo trong web giữ 90 ngày (ADR-0037 D6).
Schedule::command('notifications:prune')->dailyAt('03:30')->withoutOverlapping(60);

// An active class ends after 23:59 of its end date (ADR-0022 Amendment 1.4, "Lớp tự kết thúc theo ngày"); local database only.
Schedule::command('course:complete-ended-cohorts')->everyMinute()->withoutOverlapping(5);

// A live Session is over when its timetable says so (LF-Core-LiveClass § Bắt đầu và kết thúc buổi); local database only.
Schedule::command('liveclass:complete-overdue')->everyMinute()->withoutOverlapping(5);

// Learners without a result are marked absent once the Session's planned end plus the policy's delay has passed
// (LF-Core-LiveClass § Tự ghi vắng); local database only.
Schedule::command('liveclass:mark-absent')->everyMinute()->withoutOverlapping(5);

// Sửa đáp án (ADR-0036 Amendment 1.8, D9.6.5): attempts a correction's save had no time to grade again.
Schedule::command('assessment:apply-key-corrections')->everyMinute()->withoutOverlapping(10);

// Sắp đến giờ thi Nói (ADR-0038 D6.1): 24 hours before each booked ca of a chặng Nói hẹn giờ.
Schedule::command('assessment:notify-interviews')->everyMinute()->withoutOverlapping(5);

// Đăng ký trung tâm quá 7 ngày chưa xác minh email thì nhả địa chỉ và email (LF-Core-Auth § Tenant Registration).
Schedule::command('tenant:release-unverified')->dailyAt('03:45')->withoutOverlapping(60);
