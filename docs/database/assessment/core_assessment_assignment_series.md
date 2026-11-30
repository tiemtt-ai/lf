# Table: core_assessment_assignment_series

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-28

Document Path: database/assessment/core_assessment_assignment_series.md

> Migration `2026_11_28_000200_create_assessment_assignment_series` (2026-11-28),
> kiểm trên MariaDB 11.4. Service `AssessmentAssignmentSeriesService`, tác vụ
> `assessment:run-assignment-series` (mỗi phút).

## Purpose

Chuỗi giao lặp hằng tuần một đề cho một lớp
([ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.4,
D4.7, đợt 3C-1). Chuỗi chỉ là lịch: mỗi lần đến giờ mở, server tạo một lượt giao
thường ở [core_assessment_quiz_assignments](core_assessment_quiz_assignments.md)
(`series_id`, `series_date`). Làm bài, chấm và thống kê đi qua lượt giao đó.

## Relationships

`Quiz 1 → N Series`; `Cohort 1 → N Series`; `Series 1 → N Assignments`.

## Business Rules

* Chuỗi, đề, lớp, người tạo và người dừng cùng tenant.
* **Chỉ giao cho lớp** (`cohort_id` bắt buộc). Quyền như D4.6: quản trị cho mọi
  lớp; giáo viên cho đề mình tạo và lớp mình dạy. Kiểm khi tạo chuỗi và khi tạo
  từng lần, theo `created_by`.
* **Lịch.** `weekdays` là các thứ trong tuần (bit 0 = Thứ Hai … bit 6 = Chủ
  nhật). Mỗi ngày trong `[starts_on, ends_on]` có thứ được chọn là một lần, mở
  lúc `open_time` theo múi giờ hệ thống (Asia/Ho_Chi_Minh).
  `ends_on − starts_on` tối đa 366 ngày.
* **Hạn mỗi lần.** `due_after_minutes` sau giờ mở (15 phút đến 30 ngày); NULL là
  không hạn. `lock_after_due` như lượt giao (chỉ Bài tập, cần hạn).
* **Chế độ** theo phiên bản hiện hành của đề, kiểm bằng luật của lượt giao (D4.2,
  D4.3: Đề thi không khoá, Luyện tập không hạn) khi tạo chuỗi và khi tạo từng
  lần.
* **Lần đầu** là lần đầu tiên có giờ mở từ lúc tạo chuỗi trở đi.
  `next_opens_at` giữ giờ mở của lần kế tiếp.
* **Tạo từng lần.** Tác vụ định kỳ `assessment:run-assignment-series` (mỗi phút)
  lấy chuỗi `active` có `next_opens_at <= now()`, khoá dòng chuỗi, rồi trong một
  transaction:
  * tạo lượt giao `target_type = cohort` với `opens_at = next_opens_at`,
    `due_at = opens_at + due_after_minutes`, `lock_after_due`, `note`,
    `assigned_by = created_by`, phiên bản hiện hành của đề lúc này,
    `series_id`, `series_date` (ngày của lần đó); thành viên lớp nhận ghi danh
    như D4.1;
  * đặt `next_opens_at` sang lần kế tiếp, hoặc `status = finished`,
    `next_opens_at` NULL khi đã qua `ends_on`.
* **Lần bị lỡ** (tác vụ không chạy đúng giờ): tạo bù nếu `due_at` còn ở tương lai;
  lần không hạn tạo bù nếu giờ mở chưa quá 24 giờ. Quá thế thì bỏ qua, chỉ đẩy
  `next_opens_at`. Khoá duy nhất `(series_id, series_date)` ở bảng lượt giao chặn
  tạo trùng.
* **Tự dừng.** Lần không tạo được thì chuỗi `stopped` với `stop_reason`:
  `quiz_unavailable` (đề lưu trữ hoặc không có phiên bản), `cohort_inactive`
  (lớp không còn `active`), `no_permission` (người tạo không còn quyền hoặc tài
  khoản không hoạt động), `invalid_window` (giờ không hợp lệ với chế độ của
  phiên bản). `stopped_by` NULL.
* **Dừng tay.** Người tạo hoặc `customer_admin` bấm "Dừng": `status = stopped`,
  `stop_reason = manual`, `stopped_at`, `stopped_by`, `next_opens_at` NULL. Lượt
  giao đã tạo giữ nguyên; huỷ riêng từng lượt như D4.
* Chuỗi không sửa được (đổi lịch thì dừng và tạo chuỗi mới). Không xoá cứng.
* Allowed `status`: `active`, `stopped`, `finished`.
* Quyền xem: admin thấy mọi chuỗi của tenant; giáo viên thấy chuỗi của đề mình
  tạo.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_id | BIGINT UNSIGNED NOT NULL | Đề được giao. |
| cohort_id | BIGINT UNSIGNED NOT NULL | Lớp được giao. |
| weekdays | TINYINT UNSIGNED NOT NULL | Các thứ trong tuần, bit 0 = Thứ Hai … bit 6 = Chủ nhật. |
| open_time | TIME NOT NULL | Giờ mở mỗi lần (múi giờ hệ thống). |
| due_after_minutes | INT UNSIGNED NULL | Hạn mỗi lần, tính từ giờ mở; NULL = không hạn. |
| lock_after_due | BOOLEAN NOT NULL DEFAULT 0 | Bài tập: khoá khi hết hạn. |
| starts_on | DATE NOT NULL | Ngày bắt đầu. |
| ends_on | DATE NOT NULL | Ngày kết thúc (tính cả ngày này). |
| next_opens_at | TIMESTAMP NULL | Giờ mở của lần kế tiếp; NULL khi chuỗi đã dừng hoặc kết thúc. |
| status | VARCHAR(20) NOT NULL DEFAULT 'active' | `active`, `stopped`, `finished`. |
| stop_reason | VARCHAR(30) NULL | Lý do dừng. |
| note | VARCHAR(500) NULL | Ghi chú nội bộ, chép vào từng lượt giao. |
| created_by | BIGINT UNSIGNED NOT NULL | Người tạo chuỗi. |
| stopped_at | TIMESTAMP NULL | Lúc dừng. |
| stopped_by | BIGINT UNSIGNED NULL | Người dừng tay; NULL khi tự dừng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK chk_asm_as_weekdays (weekdays BETWEEN 1 AND 127);
CHECK chk_asm_as_due (due_after_minutes IS NULL OR due_after_minutes BETWEEN 15 AND 43200);
CHECK chk_asm_as_lock (lock_after_due = 0 OR due_after_minutes IS NOT NULL);
CHECK chk_asm_as_dates (ends_on >= starts_on AND DATEDIFF(ends_on, starts_on) <= 366);
CHECK chk_asm_as_status (status IN ('active','stopped','finished'));
CHECK chk_asm_as_next ((status = 'active') = (next_opens_at IS NOT NULL));
CHECK chk_asm_as_stopped ((status = 'stopped') = (stopped_at IS NOT NULL AND stop_reason IS NOT NULL));
CHECK chk_asm_as_reason (stop_reason IS NULL OR stop_reason IN ('manual','quiz_unavailable','cohort_inactive','no_permission','invalid_window'));
CHECK chk_asm_as_stopped_by (stopped_by IS NULL OR stop_reason = 'manual');
```

Chế độ của phiên bản và quyền của người tạo nằm ở bảng khác nên kiểm ở ứng dụng.

## Indexes

```sql
UNIQUE uk_asm_as_tenant (id, customer_id);
INDEX idx_asm_as_due (status, next_opens_at);
INDEX idx_asm_as_quiz (customer_id, quiz_id, status);
INDEX idx_asm_as_cohort (customer_id, cohort_id, status);
```

`idx_asm_as_due` phục vụ tác vụ định kỳ quét mọi tenant.

## Foreign Keys

```sql
FOREIGN KEY fk_asm_as_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_as_quiz (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id);
FOREIGN KEY fk_asm_as_cohort (cohort_id, customer_id) REFERENCES core_course_cohorts(id, customer_id);
FOREIGN KEY fk_asm_as_created_by (created_by) REFERENCES users(id);
FOREIGN KEY fk_asm_as_stopped_by (stopped_by) REFERENCES users(id);
```

## Sample Data

`id=1, customer_id=1, quiz_id=40, cohort_id=27, weekdays=5 (Thứ Hai, Thứ Tư), open_time=19:00:00, due_after_minutes=2880, lock_after_due=0, starts_on=2026-12-01, ends_on=2027-02-28, next_opens_at=2026-12-02 19:00:00, status=active`

## Design Notes

* Lịch nằm ở bảng riêng, không thêm cột lặp vào lượt giao: mỗi lần vẫn là một
  lượt giao trọn vẹn (sửa, huỷ, thống kê riêng), còn chuỗi chỉ sinh lượt giao.
* Tạo từng lần đúng giờ mở (không tạo trước cả chuỗi) để mỗi lần chốt phiên bản
  mới nhất và lớp lúc đó; học viên không thấy các lần chưa mở.
* Bitmask thay vì bảng con cho các thứ: bảy giá trị cố định, kiểm được bằng CHECK.
