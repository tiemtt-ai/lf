# Table: core_assessment_captures

Version: 1.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-30

Document Path: database/assessment/core_assessment_captures.md

## Purpose

Một lần nhờ AI tạo câu hỏi: từ ảnh, PDF, DOCX, hoặc từ câu đã có
([ADR-0046](../../adr/ADR-0046-Assessment-Question-Capture.md)).

## Relationships

`User 1 → N Captures`; `Capture 1 → N Capture Items`; `Capture N → 1 Quiz` (đề nháp đã
tạo). Tệp gốc và ảnh trang thuộc Media, gắn qua `media_file_usages`
(`owner_type = assessment_capture`, `usage_type = source_material | image`).

## Business Rules

* Chỉ người tạo (`created_by`) thấy và thao tác.
* `capture_uuid` do form sinh; gửi lại cùng mã thì trả về lần nạp cũ.
* `task`: `transcribe` (Chép đề), `compose` (Soạn câu mới từ trang), `variant` (Câu tương tự, ADR-0046
  D9). `variant` không có `sources`, `pages`, `quiz_id` và không qua `preparing`.
* `options`: lựa chọn của người soạn, NULL khi `transcribe`. `compose`: `{levels: {mức độ: số câu},
  types: [dạng câu], note}`. `variant`: `{question_ids, per, changes: [numbers|context|wording], note,
  quiz_id, dropped}`; `quiz_id` là đề nơi bấm nút, `dropped` là số ứng viên bị bỏ.
* `status`: `queued`, `preparing`, `reading`, `checking`, `review`, `completed`, `failed`.
  `error_code` chỉ có khi `failed`.
* `attempt_no` tăng mỗi lần Thử lại và là một phần của mã lần gọi AI.
* `sources`: danh sách `{kind, media_file_id, name, from, to}`; `pages`: danh sách
  `{media_file_id, text}` theo thứ tự trang, tối đa 20.
* `expires_at` là 7 ngày sau lần sửa cuối. Đến hạn thì xoá tệp, `sources`, `pages`, `options` và
  ghi `purged_at`.
* `category_id`, `quiz_id` cùng tenant, kiểm ở ứng dụng; xoá danh mục hay đề thì cột về
  NULL, không chặn việc xoá.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| capture_uuid | CHAR(36) NOT NULL | Mã lần nạp do form sinh. |
| title | VARCHAR(255) NOT NULL | Tên đề nháp sẽ tạo. |
| category_id | BIGINT UNSIGNED NULL | Danh mục của câu và đề. |
| task | VARCHAR(30) NOT NULL DEFAULT 'transcribe' | Việc cần làm. |
| options | JSON NULL | Lựa chọn của người soạn cho việc đó. |
| status | VARCHAR(30) NOT NULL DEFAULT 'queued' | Bước đang ở. |
| error_code | VARCHAR(60) NULL | Lý do dừng. |
| attempt_no | SMALLINT UNSIGNED NOT NULL DEFAULT 1 | Lần chạy thứ mấy. |
| page_count | SMALLINT UNSIGNED NOT NULL DEFAULT 0 | Số trang đã chuẩn bị. |
| sources | JSON NULL | Tệp đã nạp. |
| pages | JSON NULL | Ảnh trang và lớp chữ. |
| read_run_uuid | CHAR(36) NULL | Lần gọi đọc trang (`ai_model_runs.run_uuid`). |
| check_run_uuid | CHAR(36) NULL | Lần gọi kiểm đáp án; NULL khi lượt kiểm không chạy được. |
| quiz_id | BIGINT UNSIGNED NULL | Đề nháp đã tạo. |
| created_by | BIGINT UNSIGNED NOT NULL | Người nạp. |
| expires_at | TIMESTAMP NULL | Hạn dọn. |
| purged_at | TIMESTAMP NULL | Lúc đã dọn. |
| created_at | TIMESTAMP NULL | Lúc tạo. |
| updated_at | TIMESTAMP NULL | Lúc sửa cuối. |

## Constraints

```sql
CHECK chk_asm_cap_task (task IN ('transcribe','compose','variant'));
CHECK chk_asm_cap_status (status IN ('queued','preparing','reading','checking','review','completed','failed'));
CHECK chk_asm_cap_error ((status = 'failed') = (error_code IS NOT NULL));
CHECK chk_asm_cap_pages (page_count <= 20);
```

## Indexes

```sql
UNIQUE uk_asm_cap_tenant (id, customer_id);
UNIQUE uk_asm_cap_uuid (customer_id, capture_uuid);
INDEX idx_asm_cap_author (customer_id, created_by, created_at);
INDEX idx_asm_cap_expires (purged_at, expires_at);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_cap_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_cap_author (created_by) REFERENCES users(id);
FOREIGN KEY fk_asm_cap_category (category_id) REFERENCES core_assessment_categories(id) ON DELETE SET NULL;
FOREIGN KEY fk_asm_cap_quiz (quiz_id) REFERENCES core_assessment_quizzes(id) ON DELETE SET NULL;
```

## Sample Data

`id=1, customer_id=1, title=Đề giữa kỳ Toán 7, status=review, page_count=4, created_by=3`
