# Table: core_assessment_interview_slots

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-28

Document Path: database/assessment/core_assessment_interview_slots.md

## Purpose

Ca hỏi thi của chặng Nói hẹn giờ trong Bài thi tổ hợp
([ADR-0038](../../adr/ADR-0038-Assessment-Speaking-Interview-Stage.md) D2):
giờ, giám khảo, số chỗ, nơi thi. Thí sinh đặt lịch vào ca
([core_assessment_interview_bookings](core_assessment_interview_bookings.md)).

## Relationships

`Quiz (composite) 1 → N Interview Slots`; `User (giám khảo) 1 → N Interview Slots`;
`Interview Slot 1 → N Interview Bookings`.

## Business Rules

* Cùng tenant với bài thi. Ca thuộc bài thi (`quiz_id`, `quiz_kind = composite`),
  không thuộc phiên bản; ca dùng chung cho mọi lượt giao, mở đăng ký và khóa học
  của bài thi.
* `examiner_id`: giáo viên hoặc quản trị đang hoạt động của tenant (kiểm ở ứng
  dụng). Một giám khảo không có hai ca `open` chồng giờ (kiểm ở ứng dụng, khoá
  các ca của giám khảo khi mở / sửa).
* Quản trị mở ca cho mọi bài thi; giáo viên cho bài thi mình tạo. Ca mới phải bắt
  đầu sau lúc hiện tại.
* `capacity` 1–50. Số lịch `booked` của ca không vượt `capacity`: đặt lịch khoá
  dòng ca (`lockForUpdate`), đếm rồi mới ghi.
* `place_type = center`: `place` bắt buộc. `place_type = online`: `meeting_url`
  bắt buộc, dạng `https://`.
* Ca đã có lịch `booked` chỉ sửa được `examiner_id`, `place_type`, `place`,
  `meeting_url`, `note`; không đổi `starts_at`, `ends_at`.
* Huỷ ca: `status = cancelled`, ghi `cancelled_at`, `cancelled_by`; mọi lịch
  `booked` của ca chuyển `cancelled` (`cancel_reason = slot_cancelled`). Không xoá
  ca đã có lịch; ca chưa từng có lịch xoá được.
* Allowed `status`: `open`, `cancelled`. Allowed `place_type`: `center`, `online`.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_id | BIGINT UNSIGNED NOT NULL | Bài thi tổ hợp. |
| examiner_id | BIGINT UNSIGNED NOT NULL | Giám khảo (`users.id`). |
| starts_at | TIMESTAMP NOT NULL | Giờ bắt đầu ca. |
| ends_at | TIMESTAMP NOT NULL | Giờ kết thúc ca. |
| capacity | SMALLINT UNSIGNED NOT NULL DEFAULT 1 | Số chỗ. |
| place_type | VARCHAR(20) NOT NULL | `center` hoặc `online`. |
| place | VARCHAR(255) NULL | Địa điểm tại trung tâm. |
| meeting_url | VARCHAR(500) NULL | Link phòng họp trực tuyến. |
| note | VARCHAR(500) NULL | Ghi chú cho thí sinh. |
| status | VARCHAR(20) NOT NULL DEFAULT 'open' | Trạng thái ca. |
| cancelled_at | TIMESTAMP NULL | Lúc huỷ ca. |
| cancelled_by | BIGINT UNSIGNED NULL | Người huỷ ca. |
| created_by | BIGINT UNSIGNED NOT NULL | Người mở ca. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK chk_asm_is_time (ends_at > starts_at);
CHECK chk_asm_is_capacity (capacity BETWEEN 1 AND 50);
CHECK chk_asm_is_place_type (place_type IN ('center','online'));
CHECK chk_asm_is_place ((place_type = 'center' AND place IS NOT NULL) OR (place_type = 'online' AND meeting_url IS NOT NULL));
CHECK chk_asm_is_status (status IN ('open','cancelled'));
CHECK chk_asm_is_cancelled ((status = 'cancelled') = (cancelled_at IS NOT NULL));
```

## Indexes

```sql
UNIQUE uk_asm_is_tenant (id, customer_id);
INDEX idx_asm_is_quiz (customer_id, quiz_id, status, starts_at);
INDEX idx_asm_is_examiner (customer_id, examiner_id, starts_at);
INDEX idx_asm_is_starts (status, starts_at);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_is_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_is_quiz (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id);
FOREIGN KEY fk_asm_is_examiner (examiner_id) REFERENCES users(id);
FOREIGN KEY fk_asm_is_cancelled_by (cancelled_by) REFERENCES users(id);
FOREIGN KEY fk_asm_is_created_by (created_by) REFERENCES users(id);
```

## Sample Data

`id=500, customer_id=1, quiz_id=2100, examiner_id=12, starts_at=2026-12-08 02:00:00, ends_at=2026-12-08 02:15:00, capacity=1, place_type=center, place=Phòng 203, status=open, created_by=3`
`id=501, customer_id=1, quiz_id=2100, examiner_id=12, starts_at=2026-12-08 02:15:00, ends_at=2026-12-08 02:30:00, capacity=1, place_type=online, meeting_url=https://meet.example.test/abc, status=open, created_by=3`

## Design Notes

* `idx_asm_is_starts` cho tác vụ nhắc 24 giờ trước ca (ADR-0038 D6.1).
* Không lưu số chỗ đã đặt: đếm lịch `booked` dưới khoá dòng ca, tránh lệch số.
* Không có `ON DELETE CASCADE` từ bài thi: bài thi đã xuất bản không xoá được;
  bài thi nháp chưa có ca dùng được (ca cần chặng Nói đã xuất bản).
