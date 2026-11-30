# Table: notification_inbox

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-28

Document Path: database/notification/notification_inbox.md

> Migration `2026_11_28_000300_create_notification_inbox_and_assignment_notify` (2026-11-28,
> [ADR-0037](../../adr/ADR-0037-Notifications.md)), kiểm trên MariaDB 11.4: CHECK, migrate,
> rollback, migrate lại; `schema:drift` khớp.

## Purpose

Hộp thư thông báo trong web
([ADR-0037](../../adr/ADR-0037-Notifications.md), D1–D3, D6). Mỗi dòng là một
thông báo gửi tới một người dùng của tenant. Dòng lưu loại, đối tượng và tham số;
câu chữ và link dựng lúc hiện.

## Relationships

`User 1 → N Inbox rows`. Đối tượng (`subject_type`, `subject_id`) trỏ tới bản ghi
của miền gửi (ví dụ một Lượt giao), không có khoá ngoại vì nhiều loại đối tượng.

## Business Rules

* Dòng, người nhận và người gây ra (`actor_id`) cùng tenant.
* Chỉ người nhận đọc, đánh dấu đã đọc dòng của mình; mọi truy vấn lọc
  `customer_id` của tenant hiện tại và `user_id` của người đăng nhập.
* **Loại** (`type`) lấy từ registry trong code, dạng `<miền>.<tên>`, ví dụ
  `assessment.assignment_opened`, `assessment.assignment_due_soon`,
  `assessment.assignment_reminder`. Registry khai báo khoá ngôn ngữ, cách dựng
  link và biểu tượng. Loại không còn trong registry hiện câu chung, không link.
* **Tham số** (`data`) là JSON object, giữ giá trị lúc gửi để hiện được khi bản
  ghi gốc đổi (tên đề, hạn, tên người nhắc). Không chứa HTML, không chứa link,
  không chứa dữ liệu nhạy cảm.
* **Chống gửi trùng.** Loại chỉ gửi một lần thì đặt `dedupe_key`; khoá duy nhất
  `(customer_id, user_id, dedupe_key)` bỏ dòng thứ hai (chèn bỏ qua trùng). Khoá
  gắn với giờ của sự việc (định dạng `Y-m-d H:i`, múi giờ hệ thống), ví dụ
  `asm_open:12:2026-12-01 19:00`, `asm_due:12:2026-12-03 19:00`, nên sửa giờ
  thì gửi lại với giờ mới.
  "Giáo viên nhắc" không đặt `dedupe_key`; giới hạn 12 giờ kiểm ở ứng dụng theo
  dòng nhắc mới nhất của lượt giao (`idx_ntf_subject`).
* `read_at` đặt khi người nhận bấm thông báo hoặc "Đánh dấu đã đọc tất cả";
  không quay về NULL.
* Giữ 90 ngày theo `created_at`, rồi xoá hẳn bằng tác vụ định kỳ hằng ngày.
  Xoá người dùng thì xoá dòng của người đó.
* Không sửa nội dung dòng sau khi chèn, trừ `read_at`.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| user_id | BIGINT UNSIGNED NOT NULL | Người nhận. |
| type | VARCHAR(60) NOT NULL | Loại thông báo trong registry. |
| subject_type | VARCHAR(40) NULL | Loại đối tượng, ví dụ `assessment_assignment`. |
| subject_id | BIGINT UNSIGNED NULL | Id đối tượng. |
| actor_id | BIGINT UNSIGNED NULL | Người gây ra thông báo (người bấm "Nhắc"); NULL khi hệ thống gửi. |
| data | JSON NOT NULL | Tham số hiện câu thông báo. |
| dedupe_key | VARCHAR(120) NULL | Khoá chống gửi trùng; NULL khi loại cho phép gửi nhiều lần. |
| read_at | TIMESTAMP NULL | Lúc đọc; NULL = chưa đọc. |
| created_at | TIMESTAMP NOT NULL | Lúc gửi. |

Không có `updated_at`: dòng chỉ đổi `read_at`.

## Constraints

```sql
CHECK chk_ntf_type (type REGEXP '^[a-z][a-z_]*\\.[a-z][a-z_]*$');
CHECK chk_ntf_subject ((subject_type IS NULL) = (subject_id IS NULL));
CHECK chk_ntf_data (JSON_VALID(data) AND JSON_TYPE(data) = 'OBJECT');
CHECK chk_ntf_dedupe (dedupe_key IS NULL OR CHAR_LENGTH(dedupe_key) > 0);
```

## Indexes

```sql
UNIQUE uk_ntf_tenant (id, customer_id);
UNIQUE uk_ntf_dedupe (customer_id, user_id, dedupe_key);
INDEX idx_ntf_inbox (customer_id, user_id, read_at, id);
INDEX idx_ntf_subject (customer_id, subject_type, subject_id, type, created_at);
INDEX idx_ntf_created (created_at);
```

* `idx_ntf_inbox` phục vụ đếm chưa đọc và 30 dòng mới nhất của một người.
* `uk_ntf_dedupe` nhận nhiều dòng `dedupe_key` NULL.
* `idx_ntf_created` phục vụ dọn mọi tenant theo tuổi.

## Foreign Keys

```sql
FOREIGN KEY fk_ntf_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_ntf_user (user_id, customer_id) REFERENCES users(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY fk_ntf_actor (actor_id) REFERENCES users(id) ON DELETE SET NULL;
```

`fk_ntf_user` dùng `uk_users_id_customer` để người nhận cùng tenant. Người gây ra
cùng tenant kiểm ở ứng dụng (khoá ngoại ghép với `ON DELETE SET NULL` sẽ đặt cả
`customer_id` về NULL).

## Sample Data

`id=1, customer_id=1, user_id=6, type=assessment.assignment_opened, subject_type=assessment_assignment, subject_id=12, actor_id=NULL, data={"quiz":"Bài tập tuần 3","mode":"exercise","due_at":"2026-12-03T19:00:00+07:00"}, dedupe_key=asm_open:12:2026-12-01 19:00, read_at=NULL`

`id=2, customer_id=1, user_id=6, type=assessment.assignment_reminder, subject_type=assessment_assignment, subject_id=12, actor_id=3, data={"quiz":"Bài tập tuần 3","mode":"exercise","due_at":"2026-12-03T19:00:00+07:00","actor":"Cô Lan"}, dedupe_key=NULL`

## Design Notes

* Bảng riêng thay bảng `notifications` của Laravel: cần `customer_id` (Tenant
  Guardrails Rule 2), khoá số, không lưu câu chữ (ADR-0037, Alternatives).
* Không lưu link: route đổi không làm hỏng thông báo cũ; trang đích tự kiểm quyền.
* Không có khoá ngoại tới đối tượng: một bảng phục vụ nhiều miền. Đối tượng mất
  thì thông báo vẫn đọc được nhờ `data`; bấm vào thì trang đích báo không còn.
