# Table: core_assessment_interview_bookings

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-28

Document Path: database/assessment/core_assessment_interview_bookings.md

## Purpose

Lịch thí sinh đặt vào một ca hỏi thi cho chặng Nói hẹn giờ của lượt làm Bài thi
tổ hợp ([ADR-0038](../../adr/ADR-0038-Assessment-Speaking-Interview-Stage.md)
D3–D5). Giữ cả lịch đã huỷ, đã hỏi, vắng làm lịch sử.

## Relationships

`Interview Slot 1 → N Interview Bookings`; `Attempt Stage 1 → N Interview Bookings`
(tối đa một lịch `booked`); `User (thí sinh) 1 → N Interview Bookings`.

## Business Rules

* Cùng tenant với ca và chặng. Chặng là chặng `interview` của lượt làm tổ hợp;
  ca thuộc đúng bài thi của lượt làm đó; `student_id` = `user_id` của lượt làm.
* **Một lịch đang đặt mỗi chặng**: tối đa một dòng `status = booked` cho mỗi
  `attempt_stage_id` (UNIQUE qua `active_flag`).
* Thí sinh đặt khi chặng chưa xong (`pending`), ca `open`, còn chỗ, `starts_at`
  sau lúc hiện tại + 2 giờ và trước `interview_due_at` của chặng. Đổi ca = huỷ
  lịch cũ (`cancel_reason = student`) và đặt lịch mới trong một transaction.
  Thí sinh đặt / đổi / huỷ đến trước giờ ca 2 giờ; quản trị và giáo viên tạo bài
  thi thì không giới hạn mốc này (`booked_by` ghi người đặt).
* Giám khảo ghi kết quả từ giờ bắt đầu ca: `done` (Hoàn tất) hoặc `absent`
  (Vắng), ghi `recorded_at`, `recorded_by`. Lịch `done` / `absent` không đổi lại;
  hẹn lại tạo lịch mới (ADR-0038 D5.3).
* Huỷ: `status = cancelled`, `cancelled_at`, `cancel_reason`
  (`student`, `staff`, `slot_cancelled`, `enrollment_cancelled`).
  `enrollment_cancelled` dùng cho cả huỷ Enrollment, huỷ ghi danh và huỷ Lượt
  giao. Ghi danh đã huỷ không đặt ca mới.
* `reminded_at`: đã gửi "Sắp đến giờ thi Nói" (ADR-0038 D6.1), hoặc đã bỏ qua vì
  đặt trong vòng 24 giờ; tác vụ nhắc không quét lại.
* Allowed `status`: `booked`, `cancelled`, `done`, `absent`.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| slot_id | BIGINT UNSIGNED NOT NULL | Ca hỏi thi. |
| attempt_stage_id | BIGINT UNSIGNED NOT NULL | Chặng Nói của lượt làm tổ hợp. |
| student_id | BIGINT UNSIGNED NOT NULL | Thí sinh (`users.id`). |
| status | VARCHAR(20) NOT NULL DEFAULT 'booked' | Trạng thái lịch. |
| active_flag | TINYINT UNSIGNED GENERATED (stored) | 1 khi `booked`, NULL khi khác; dùng cho UNIQUE. |
| booked_at | TIMESTAMP NOT NULL | Lúc đặt. |
| booked_by | BIGINT UNSIGNED NOT NULL | Người đặt (thí sinh hoặc nhân viên). |
| cancelled_at | TIMESTAMP NULL | Lúc huỷ. |
| cancel_reason | VARCHAR(30) NULL | Lý do huỷ. |
| recorded_at | TIMESTAMP NULL | Lúc giám khảo ghi Hoàn tất / Vắng. |
| recorded_by | BIGINT UNSIGNED NULL | Người ghi kết quả. |
| reminded_at | TIMESTAMP NULL | Đã xử lý nhắc 24 giờ. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

`active_flag` = `CASE WHEN status = 'booked' THEN 1 ELSE NULL END` (stored, như
`active_flag` của [core_assessment_quiz_registrations](core_assessment_quiz_registrations.md)).

## Constraints

```sql
CHECK chk_asm_ib_status (status IN ('booked','cancelled','done','absent'));
CHECK chk_asm_ib_cancelled ((status = 'cancelled') = (cancelled_at IS NOT NULL));
CHECK chk_asm_ib_reason (cancel_reason IS NULL OR cancel_reason IN ('student','staff','slot_cancelled','enrollment_cancelled'));
CHECK chk_asm_ib_recorded ((status IN ('done','absent')) = (recorded_at IS NOT NULL));
```

## Indexes

```sql
UNIQUE uk_asm_ib_tenant (id, customer_id);
UNIQUE uk_asm_ib_active (customer_id, attempt_stage_id, active_flag);
INDEX idx_asm_ib_slot (customer_id, slot_id, status);
INDEX idx_asm_ib_student (customer_id, student_id, status);
INDEX idx_asm_ib_remind (status, reminded_at);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_ib_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_ib_slot (slot_id, customer_id) REFERENCES core_assessment_interview_slots(id, customer_id);
FOREIGN KEY fk_asm_ib_stage (attempt_stage_id, customer_id) REFERENCES core_assessment_attempt_stages(id, customer_id);
FOREIGN KEY fk_asm_ib_student (student_id) REFERENCES users(id);
FOREIGN KEY fk_asm_ib_booked_by (booked_by) REFERENCES users(id);
FOREIGN KEY fk_asm_ib_recorded_by (recorded_by) REFERENCES users(id);
```

## Sample Data

`id=800, customer_id=1, slot_id=500, attempt_stage_id=4402, student_id=45, status=done, booked_at=2026-12-05 03:20:00, booked_by=45, recorded_at=2026-12-08 02:14:00, recorded_by=12, reminded_at=2026-12-07 02:00:00`
`id=801, customer_id=1, slot_id=501, attempt_stage_id=4410, student_id=46, status=cancelled, booked_at=2026-12-05 04:00:00, booked_by=46, cancelled_at=2026-12-06 01:00:00, cancel_reason=student`

## Design Notes

* `uk_asm_ib_active` cho phép nhiều dòng `cancelled` / `done` / `absent` của cùng
  chặng (NULL không trùng), chỉ chặn hai lịch `booked`. Đặt lịch vẫn khoá dòng
  chặng trước, nên UNIQUE chỉ là chốt cuối.
* `student_id` chép từ lượt làm để trang học viên và danh sách thí sinh của ca
  đọc thẳng, không nối qua chặng và lượt làm.
* Kết quả buổi hỏi (điểm từng câu, nhận xét) nằm ở lượt làm con của đề Nói và
  `core_assessment_gradings`, không ở bảng này.
