# Table: core_assessment_quiz_assignments

Version: 1.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-30

Document Path: database/assessment/core_assessment_quiz_assignments.md

> **[ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.7, D4.8, D4.10–D4.11 (Owner duyệt 2026-11-30, đã làm 2026-11-30):**
> Đề thi giao phải có `due_at`; đáp án chờ tới `due_at` + thời lượng. Không đổi
> schema. Xem mục Amendment 2026-11-30 bên dưới.

> **[ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.4, D4.7 (đợt 3C-1, Owner duyệt 2026-11-28, đã làm 2026-11-28):** lượt giao
> sinh từ chuỗi giao lặp (`series_id`, `series_date`), migration
> `2026_11_28_000200_create_assessment_assignment_series`. Xem mục Amendment D4.7 bên dưới.

> **[ADR-0037](../../adr/ADR-0037-Notifications.md) D4 (đợt 3C-2, Owner duyệt 2026-11-28, đã làm 2026-11-28):**
> mốc gửi nhắc `open_notified_at`, `due_notified_at`, migration
> `2026_11_28_000300_create_notification_inbox_and_assignment_notify`. Xem mục Amendment ADR-0037 D4 bên dưới.

> Migration `2026_11_27_000500_create_assessment_quiz_assignments` (2026-11-27), kiểm
> trên MariaDB 11.4: CHECK, khoá duy nhất `uk_asm_reg_active` theo `assignment_key`,
> rollback từ chối khi đã có lượt giao.

## Purpose

Lượt giao theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md)
D4 (đợt 4): một lần giao một đề cho một lớp hoặc một nhóm học viên chọn tay,
kèm giờ mở và hạn nộp / giờ đóng. Bảng tách vận hành (giao cho ai, khi nào) khỏi
nội dung (đề, phiên bản). Mỗi học viên của lượt giao nhận một ghi danh
([core_assessment_quiz_registrations](core_assessment_quiz_registrations.md),
`source = assigned`); làm bài, chấm và thống kê đi qua ghi danh như hiện nay.

"Cấp cho học viên" của ADR-0025 D7 trở thành lượt giao chọn tay không có hạn.

## Relationships

`Quiz 1 → N Assignments`; `Quiz Version 1 → N Assignments` (phiên bản chốt lúc
giao); `Cohort 1 → N Assignments`; `Assignment 1 → N Registrations`.

## Business Rules

* Lượt giao, đề, phiên bản, lớp, người giao và người huỷ cùng tenant.
* **Phiên bản (D4.4).** `quiz_version_id` là `current_version_id` của đề tại
  lúc giao, đề chưa lưu trữ; sau đó không đổi. Xuất bản phiên bản mới không ảnh
  hưởng lượt giao đã có; muốn dùng bản mới thì giao lượt mới. Phiên bản phải
  thuộc `quiz_id` (kiểm ở ứng dụng, như hoạt động Quiz của khoá học).
* **Giao cho ai (D4.1).** Allowed `target_type`:
  * `cohort`: một lớp `active` (`cohort_id`). Mỗi học viên đang là thành viên
    `active` của lớp nhận một ghi danh lúc giao. Học viên vào lớp sau đó nhận
    ghi danh khi mở "Đề thi của tôi" hoặc trang đề, nếu lượt giao còn `active`
    và chưa qua `due_at` (hoặc không có hạn). Học viên rời lớp giữ ghi danh và
    bài đã làm nhưng không bắt đầu lượt làm mới; lượt đang làm vẫn nộp được.
  * `students`: danh sách học viên chọn tay, thêm được sau khi giao. Gỡ một
    học viên là huỷ ghi danh của người đó.
* **Giờ mở.** `opens_at` (mặc định lúc giao). Trước giờ mở, học viên thấy đề
  kèm giờ mở nhưng chưa bắt đầu được.
* **Hạn nộp / giờ đóng** theo chế độ của phiên bản (`assessment_type`):
  * Bài tập (D4.2): `due_at` là hạn nộp. Quá hạn vẫn bắt đầu và nộp được, lượt
    làm nộp sau `due_at` là "nộp muộn" (tính ra từ `submitted_at > due_at`,
    không lưu cột). `lock_after_due = 1` thì sau `due_at` không bắt đầu được, và
    lượt làm bắt đầu trước đó có `deadline_at` không quá `due_at` (xem
    [core_assessment_attempts](core_assessment_attempts.md) Amendment D4).
  * Đề thi (D4.3): `due_at` là giờ đóng. Chỉ bắt đầu được trong
    `[opens_at, due_at)`; đã bắt đầu thì làm hết thời lượng của đề, kể cả khi
    vượt giờ đóng. `lock_after_due` luôn 0.
  * Luyện tập: không cần lượt giao (D3); giao được như "cấp" cũ nhưng không có
    `due_at`, `lock_after_due = 0`.
  * `due_at` NULL là không có hạn.
* **Số lượt (D4.5).** Theo `max_attempts` của phiên bản chốt; mỗi lượt giao
  chưa đặt riêng.
* **Ai được giao (D4.6).** `customer_admin` giao mọi đề cho mọi lớp và mọi học
  viên `student` đang hoạt động của tenant. Giáo viên giao đề mình tạo và đề
  chung (đề do `customer_admin` tạo, `published`; ADR-0036 Amendment 1.12, D4.13),
  cho lớp mình dạy (phân công `active` vai trò `primary_teacher` hoặc `teacher` ở
  [core_course_cohort_teachers](../course/core_course_cohort_teachers.md)), và
  chọn tay trong các học viên `active` của những lớp đó. Kiểm lại trong
  transaction.
* **Ai thấy, ai sửa (D4.12, D4.14, Amendment 1.12).** Thấy lượt giao và lượt làm
  của nó: admin, người tạo đề, `assigned_by`, giáo viên `active` vai trò
  `primary_teacher` / `teacher` của `cohort_id`. Sửa, thêm học viên, huỷ: chỉ
  `assigned_by` và admin.
* **Sửa.** Đổi được `opens_at`, `due_at`, `lock_after_due`, `note` khi lượt
  giao `active`; không đổi đề, phiên bản, đối tượng giao. Đổi `due_at` của lượt
  giao khoá khi hết hạn thì cập nhật `deadline_at` của các lượt làm đang làm
  trong cùng transaction.
* **Huỷ.** `status = cancelled`, `cancelled_at`, `cancelled_by`; mọi ghi danh
  `active` của lượt giao chuyển `cancelled` trong cùng transaction (luật huỷ ghi
  danh hiện có: không xoá, không đổi lượt làm đã có). Không xoá cứng lượt giao.
* Allowed `status`: `active`, `cancelled`.
* Quyền xem: như ghi danh (ADR-0025 D9). Admin thấy mọi lượt giao của tenant;
  giáo viên thấy lượt giao của đề mình tạo.
* Ngoài phạm vi đợt này (D4): nhắc nhở qua thông báo, giao lặp lại, số lượt
  riêng mỗi lượt giao, đổi lượt giao sang phiên bản mới.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_id | BIGINT UNSIGNED NOT NULL | Đề được giao. |
| quiz_version_id | BIGINT UNSIGNED NOT NULL | Phiên bản chốt lúc giao. |
| target_type | VARCHAR(20) NOT NULL | `cohort` hoặc `students`. |
| cohort_id | BIGINT UNSIGNED NULL | Lớp khi `target_type = cohort`. |
| opens_at | TIMESTAMP NOT NULL | Giờ mở. |
| due_at | TIMESTAMP NULL | Hạn nộp (Bài tập) hoặc giờ đóng (Đề thi); NULL là không hạn. |
| lock_after_due | BOOLEAN NOT NULL DEFAULT 0 | Bài tập: khoá khi hết hạn. |
| status | VARCHAR(20) NOT NULL DEFAULT 'active' | Trạng thái. |
| assigned_by | BIGINT UNSIGNED NOT NULL | Người giao. |
| cancelled_at | TIMESTAMP NULL | Thời điểm huỷ. |
| cancelled_by | BIGINT UNSIGNED NULL | Người huỷ. |
| note | VARCHAR(500) NULL | Ghi chú nội bộ của người giao. |
| created_at | TIMESTAMP NULL | Lúc giao. |
| updated_at | TIMESTAMP NULL | Lần sửa gần nhất. |

## Constraints

```sql
CHECK chk_asm_qa_target (target_type IN ('cohort','students'));
CHECK chk_asm_qa_cohort ((target_type = 'cohort') = (cohort_id IS NOT NULL));
CHECK chk_asm_qa_window (due_at IS NULL OR due_at > opens_at);
CHECK chk_asm_qa_lock (lock_after_due = 0 OR due_at IS NOT NULL);
CHECK chk_asm_qa_status (status IN ('active','cancelled'));
CHECK chk_asm_qa_cancelled ((status = 'cancelled') = (cancelled_at IS NOT NULL));
```

Chế độ của phiên bản (Đề thi không khoá, Luyện tập không hạn) nằm ở bảng khác
nên kiểm ở ứng dụng.

## Indexes

```sql
UNIQUE uk_asm_qa_tenant (id, customer_id);
INDEX idx_asm_qa_quiz (customer_id, quiz_id, status);
INDEX idx_asm_qa_cohort (customer_id, cohort_id, status);
INDEX idx_asm_qa_assigned_by (customer_id, assigned_by);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_qa_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_qa_quiz (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id);
FOREIGN KEY fk_asm_qa_version (quiz_version_id, customer_id) REFERENCES core_assessment_quiz_versions(id, customer_id);
FOREIGN KEY fk_asm_qa_cohort (cohort_id, customer_id) REFERENCES core_course_cohorts(id, customer_id);
FOREIGN KEY fk_asm_qa_assigned_by (assigned_by) REFERENCES users(id);
FOREIGN KEY fk_asm_qa_cancelled_by (cancelled_by) REFERENCES users(id);
```

## Amendment 2026-11-28 (D4.7, Approved — Owner 2026-11-28, Đã làm 2026-11-28) — lượt giao của chuỗi giao lặp

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.4, D4.7 (đợt 3C-1).

| Field | Type | Meaning |
|---|---|---|
| series_id | BIGINT UNSIGNED NULL | Chuỗi giao lặp sinh ra lượt giao này; NULL = giao tay. |
| series_date | DATE NULL | Ngày của lần đó trong chuỗi. |

```sql
CHECK chk_asm_qa_series ((series_id IS NULL) = (series_date IS NULL));
CHECK chk_asm_qa_series_target (series_id IS NULL OR target_type = 'cohort');
UNIQUE uk_asm_qa_series (customer_id, series_id, series_date);
FOREIGN KEY fk_asm_qa_series (series_id, customer_id) REFERENCES core_assessment_assignment_series(id, customer_id);
```

* Chỉ tác vụ định kỳ tạo dòng có `series_id`
  ([core_assessment_assignment_series](core_assessment_assignment_series.md));
  `assigned_by` là người tạo chuỗi. Khoá duy nhất chặn tạo trùng một lần.
* Sau khi tạo, lượt giao của chuỗi như lượt giao thường: sửa giờ, thêm ghi chú,
  huỷ riêng; huỷ không dừng chuỗi. `series_id`, `series_date` không đổi.
* Danh sách Lượt giao hiện nhãn "Lặp hằng tuần" cho dòng có `series_id`.

## Amendment 2026-11-28 (ADR-0037 D4, Approved — Owner 2026-11-28, Đã làm 2026-11-28) — mốc gửi nhắc

Theo [ADR-0037](../../adr/ADR-0037-Notifications.md) D4 (đợt 3C-2 của ADR-0036).

| Field | Type | Meaning |
|---|---|---|
| open_notified_at | TIMESTAMP NULL | Lúc xử lý thông báo "Bài đã mở" (gửi hoặc bỏ vì quá cửa sổ bù); NULL = chưa xử lý. |
| due_notified_at | TIMESTAMP NULL | Lúc xử lý thông báo "Sắp hết hạn" (gửi, bỏ, hoặc không cần vì hạn cách giờ mở không quá 24 giờ); NULL = chưa xử lý. |

```sql
CHECK chk_asm_qa_due_notified (due_notified_at IS NULL OR due_at IS NOT NULL);
INDEX idx_asm_qa_notify_open (status, open_notified_at, opens_at);
INDEX idx_asm_qa_notify_due (status, due_notified_at, due_at);
```

* Tác vụ định kỳ lấy lượt giao `active` có `open_notified_at` NULL và
  `opens_at <= now()`, gửi tới người nhận (ADR-0037 D4) rồi đặt
  `open_notified_at`; tương tự với `due_notified_at` khi `due_at − 24 giờ <= now()`.
  Mỗi lượt giao một transaction có khoá dòng.
* Sửa `opens_at` sang tương lai thì `open_notified_at` về NULL; sửa `due_at` thì
  `due_notified_at` về NULL (bỏ hạn thì NULL và không gửi). Huỷ lượt giao giữ
  nguyên hai cột; tác vụ không lấy lượt giao `cancelled`.
* Migration đặt cả hai cột bằng thời điểm migrate cho mọi dòng có sẵn (bỏ hạn thì
  `due_notified_at` NULL), để lượt giao cũ không gửi gì (ADR-0037 D4.7).
* Thời điểm "Giáo viên nhắc" lần cuối đọc từ
  [notification_inbox](../notification/notification_inbox.md), không lưu ở đây.

## Amendment 2026-11-30 (D4.8, D4.10, D4.11, Approved — Owner 2026-11-30, Đã làm 2026-11-30) — giờ đóng và giờ công bố đáp án của Đề thi

Không đổi cột, khoá hay CHECK. Quy tắc ứng dụng:

* **Giờ đóng bắt buộc (D4.8.6).** Lượt giao của phiên bản `exam` tạo từ ngày này
  phải có `due_at` (`AssessmentAssignmentService::assertWindow()`), kể cả lượt
  giao sinh từ chuỗi giao lặp (`due_after_minutes` của chuỗi phải có). Không thêm
  CHECK: dòng có trước ngày này với `due_at` NULL vẫn hợp lệ, sửa được mà vẫn để
  NULL; dòng đã có `due_at` không sửa về NULL.
* **Giờ công bố đáp án (D4.8.2)** không lưu: tính mỗi lần đọc bằng `due_at` +
  `duration_minutes` của phiên bản + `assessment.deadline_grace_seconds`
  (`AssessmentLearnerService::answersReleaseAt()`). Sửa `due_at` thì giờ công bố
  đổi theo. Dòng `due_at` NULL không giữ đáp án.
* **Không giao Đề thi đang mở đăng ký (D4.10).** Tạo lượt giao (và tạo chuỗi giao
  lặp) bị từ chối khi phiên bản hiện hành là `exam` và đề đang
  `registration_open`. Ngược lại, Đề thi có chuỗi giao lặp `active` không bật
  được `registration_open` (2026-12-02).
* **Đã làm trước đó (D4.11).** Trang lượt giao đếm lượt đã nộp của `quiz_id` đó
  theo từng học viên, không tính lượt thuộc ghi danh của chính lượt giao này. Chỉ
  đọc.

## Sample Data

`id=3100, customer_id=1, quiz_id=2000, quiz_version_id=2101, target_type=cohort, cohort_id=27, opens_at=2026-12-01 01:00:00, due_at=2026-12-08 16:59:59, lock_after_due=0, status=active, assigned_by=20`
`id=3101, customer_id=1, quiz_id=2005, quiz_version_id=2140, target_type=students, cohort_id=NULL, opens_at=2026-12-01 01:00:00, due_at=NULL, lock_after_due=0, status=active, assigned_by=1`

## Design Notes

* Học viên vào lớp sau khi giao nhận ghi danh khi họ mở trang (ghi danh tạo
  muộn), không qua hook của miền Course: Assessment chỉ đọc membership của lớp,
  Course không gọi sang Assessment. Khoá duy nhất của ghi danh chặn tạo trùng khi
  hai yêu cầu cùng lúc. Trang lượt giao của giáo viên đọc danh sách lớp trực tiếp
  để thấy cả người chưa mở trang.
* Không có bảng học viên của lượt giao: danh sách chọn tay chính là các ghi danh
  `source = assigned` của lượt giao.
* "Nộp muộn" tính từ `submitted_at` và `due_at`, nên gia hạn sau đó cũng đổi
  nhãn theo hạn mới.
* Lượt giao không thuộc khoá học: đề trong khoá học vẫn đi qua hoạt động Quiz
  (ADR-0032).

## Điểm Owner xác nhận khi duyệt (2026-11-27)

Owner duyệt tài liệu cùng bốn điểm dưới đây ngày 2026-11-27 ("Duyệt, làm tiếp").

1. Ghi danh `granted` có trước đợt 4 giữ nguyên, không tạo lượt giao cho chúng;
   từ đợt 4 ứng dụng không tạo `granted` mới.
2. Một học viên có thể cùng lúc có một ghi danh không qua lượt giao (tự đăng ký
   hoặc `granted` cũ) và một ghi danh cho mỗi lượt giao của cùng đề; mỗi ghi danh
   tính số lượt riêng. Giao lại cùng đề cho cùng lớp là cách cho làm lại.
3. "Lớp mình dạy" là phân công `primary_teacher` hoặc `teacher` đang `active`;
   trợ giảng (`assistant`) không giao được. Giao chỉ cho lớp `active`.
4. Bài tập khoá khi hết hạn: lượt làm đang dở bị đóng ở `due_at` như hết giờ
   (`submit_reason = timeout`).
