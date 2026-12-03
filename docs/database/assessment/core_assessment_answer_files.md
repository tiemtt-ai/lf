# Table: core_assessment_answer_files

Version: 2.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-01

Document Path: database/assessment/core_assessment_answer_files.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết đã đưa vào Business Rules, Constraints và Indexes bên dưới:
>
> * [ADR-0027](../../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) D5,
>   2026-11-07: `file_role` thêm `essay_attachment` (tệp đính kèm câu tự luận),
>   khoá duy nhất theo `media_file_id`, migration
>   `2026_11_07_000100_create_assessment_grader_assignment_tables`.

## Purpose

Liên kết file bài làm của học viên (ghi âm Speaking, tệp đính kèm câu tự luận)
với câu trả lời.

## Relationships

`Answer 1 → N Answer Files`; `Media File 1 → N Answer Files`.

## Business Rules

* Answer và Media File cùng tenant; Media File do chính học viên của Attempt tải
  lên trong lúc Attempt `in_progress`.
* File gắn theo `answer_id`, không theo thứ tự câu (tránh lỗi lệch file của
  question_bank).
* Allowed `file_role`: `speaking_recording`, `essay_attachment` (ADR-0027 D5).
  `uploaded_answer`, `evidence` để sau (`file_upload`).
* Giai đoạn 1 mỗi câu Speaking có tối đa một bản ghi âm; ghi lại thì thay bản cũ
  trong lúc làm bài.
* `essay_attachment` (ADR-0027 D5): chỉ cho câu tự luận có
  `question_snapshot.allow_file_answer = true`; tối đa 3 tệp mỗi câu trả lời
  (service kiểm); cùng một tệp gửi hai lần chỉ giữ một. Ảnh (JPG, PNG, WEBP,
  HEIC), PDF, DOCX; không OCR / trích xuất / AI (ADR-0018). Học viên xoá được
  tệp khi Attempt còn `in_progress`.
* Ghi `media_file_usages` với `owner_type = assessment_answer`, `usage_type = recording`
  (ghi âm) hoặc `usage_type = attachment` (`essay_attachment`). Binary, storage,
  delivery, retention thuộc Media Domain; giáo viên nghe / xem file qua quyền đọc
  của Attempt, không qua thư viện Media.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| answer_id | BIGINT UNSIGNED NOT NULL | Câu trả lời. |
| media_file_id | BIGINT UNSIGNED NOT NULL | Media File. |
| file_role | VARCHAR(50) NOT NULL | Vai trò file. |
| metadata | JSON NULL | Thời lượng, định dạng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (file_role IN ('speaking_recording','essay_attachment'));
```

## Indexes

```sql
INDEX (customer_id, answer_id);
INDEX (customer_id, media_file_id);
UNIQUE (customer_id, answer_id, media_file_id);
```

`UNIQUE (customer_id, answer_id, media_file_id)` thay
`UNIQUE (customer_id, answer_id, file_role)` từ ADR-0027 D5 để một câu tự luận có
nhiều tệp; giới hạn một bản ghi âm mỗi câu nói do service giữ.

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (answer_id, customer_id) REFERENCES core_assessment_answers(id, customer_id);
FOREIGN KEY (media_file_id, customer_id) REFERENCES media_files(id, customer_id);
```

## Sample Data

`id=3200, customer_id=1, answer_id=3101, media_file_id=7100, file_role=speaking_recording`

## Design Notes

Bảng gốc dùng unique `(answer_id, file_role)` thay cho unique theo
`media_file_id` của ADR-0003 vì giai đoạn 1 chỉ một bản ghi âm mỗi câu; ADR-0027
D5 quay lại unique theo `media_file_id` khi câu tự luận có nhiều tệp.
