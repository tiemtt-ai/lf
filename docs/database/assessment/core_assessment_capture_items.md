# Table: core_assessment_capture_items

Version: 1.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-30

Document Path: database/assessment/core_assessment_capture_items.md

## Purpose

Câu hỏi và ngữ liệu AI đọc hoặc soạn được, chờ người soạn duyệt
([ADR-0046](../../adr/ADR-0046-Assessment-Question-Capture.md) D1, D7–D9).

## Relationships

`Capture 1 → N Items`; `Item (passage) 1 → N Items (question)` qua `parent_id`;
`Item N → 1 Question` hoặc `Passage` sau khi nhận. Câu tương tự: `Item N → 1 Question` gốc qua
`source_question_id`.

## Business Rules

* `item_kind`: `question`, `passage`. Câu của một ngữ liệu có `parent_id`.
* `status`: `pending`, `accepted`, `dismissed`. Nhận một câu con thì ngữ liệu của nó
  được nhận cùng.
* `content` theo khuôn dữ liệu của form câu hỏi hoặc ngữ liệu; không có HTML. Câu soạn mới có thêm
  `evidence` (căn cứ trên trang), không lưu vào câu.
* `page_no` có giá trị khi câu đến từ trang; NULL ở câu tương tự.
* `source_question_id` chỉ có ở câu tương tự: câu gốc cùng tenant, kiểm ở ứng dụng. Xoá câu gốc thì
  cột về NULL và câu không nhận được nữa.
* `figures`: danh sách `{page, x, y, w, h}` theo tỉ lệ 0–1 của ảnh trang; hình thứ n là
  `[[image:n]]` trong nội dung, tối đa 5.
* `answer_source`: `document` (in trong tài liệu), `ai` (AI giải), `none`.
* `flags`: danh sách `{code, note}`; `code` thuộc `check_answer`, `unverified`,
  `no_answer`, `unsure`, `print_error`, `missing_audio`, `incomplete`. Câu có nhãn không
  được nhận hàng loạt.
* Khi dọn lần nạp: xoá dòng chưa nhận; dòng đã nhận bỏ `content`, `figures`, `flags`.
* `question_id` chỉ có ở dòng câu hỏi, `passage_id` chỉ có ở dòng ngữ liệu. Xoá câu hay ngữ
  liệu khỏi ngân hàng thì cột về NULL. Hai quy tắc này và quy tắc cùng tenant kiểm ở ứng
  dụng: MariaDB không cho cột có `ON DELETE SET NULL` nằm trong CHECK (lỗi 1901).

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| capture_id | BIGINT UNSIGNED NOT NULL | Lần nạp. |
| parent_id | BIGINT UNSIGNED NULL | Ngữ liệu chứa câu này. |
| item_kind | VARCHAR(20) NOT NULL | Câu hỏi hay ngữ liệu. |
| sort_order | SMALLINT UNSIGNED NOT NULL | Thứ tự trong tài liệu. |
| page_no | SMALLINT UNSIGNED NULL | Trang bắt đầu. |
| source_question_id | BIGINT UNSIGNED NULL | Câu gốc của câu tương tự. |
| section_title | VARCHAR(255) NULL | Phần của đề. |
| content | JSON NULL | Nội dung theo khuôn LF. |
| figures | JSON NULL | Khung hình cần cắt. |
| answer_source | VARCHAR(20) NULL | Đáp án từ đâu. |
| flags | JSON NULL | Nhãn cảnh báo. |
| status | VARCHAR(20) NOT NULL DEFAULT 'pending' | Quyết định của người soạn. |
| question_id | BIGINT UNSIGNED NULL | Câu đã lưu. |
| passage_id | BIGINT UNSIGNED NULL | Ngữ liệu đã lưu. |
| decided_at | TIMESTAMP NULL | Lúc quyết định. |
| created_at | TIMESTAMP NULL | Lúc tạo. |
| updated_at | TIMESTAMP NULL | Lúc sửa cuối. |

## Constraints

```sql
CHECK chk_asm_ci_kind (item_kind IN ('question','passage'));
CHECK chk_asm_ci_parent (item_kind = 'question' OR parent_id IS NULL);
CHECK chk_asm_ci_status (status IN ('pending','accepted','dismissed'));
CHECK chk_asm_ci_source (answer_source IS NULL OR answer_source IN ('document','ai','none'));
CHECK chk_asm_ci_page (page_no IS NULL OR page_no BETWEEN 1 AND 20);
```

## Indexes

```sql
UNIQUE uk_asm_ci_tenant (id, customer_id);
UNIQUE uk_asm_ci_order (customer_id, capture_id, sort_order);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_ci_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_ci_capture (capture_id, customer_id) REFERENCES core_assessment_captures(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY fk_asm_ci_parent (parent_id, customer_id) REFERENCES core_assessment_capture_items(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY fk_asm_ci_question (question_id) REFERENCES core_assessment_questions(id) ON DELETE SET NULL;
FOREIGN KEY fk_asm_ci_source_question (source_question_id) REFERENCES core_assessment_questions(id) ON DELETE SET NULL;
FOREIGN KEY fk_asm_ci_passage (passage_id) REFERENCES core_assessment_passages(id) ON DELETE SET NULL;
```

## Sample Data

`id=12, customer_id=1, capture_id=1, item_kind=question, sort_order=5, page_no=2, answer_source=ai, status=pending`
