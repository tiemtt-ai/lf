# Table: core_assessment_quiz_sections

Version: 2.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-01

Document Path: database/assessment/core_assessment_quiz_sections.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D11, 2026-11-27: chỉ
>   tiêu của phần từ mẫu đề (cột `quota_*`), migration
>   `2026_11_27_000400_add_assessment_modes_frameworks_and_templates`.

## Purpose

Các phần của bản nháp đề, ví dụ Nghe, Đọc, Viết, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D6.

## Relationships

`Quiz 1 → N Sections`; `Section 1 → N Quiz Questions`.

## Business Rules

* Section và Quiz phải cùng tenant.
* Mỗi đề có ít nhất một phần, trừ Bài thi tổ hợp (không có phần, xem
  [core_assessment_quizzes](core_assessment_quizzes.md) Amendment D5). Đề trống
  mới tạo kèm một phần mặc định; đề tạo từ mẫu nhận các phần của mẫu (Amendment
  D3–D11 bên dưới); khi đề chỉ có một phần, giao diện ẩn khái niệm phần.
* `sort_order` duy nhất trong đề.
* Đây là cấu trúc soạn thảo, sửa được. Khi xuất bản, phần được chép vào
  `core_assessment_quiz_versions.sections_snapshot`.
* Xoá phần chỉ khi phần không còn câu.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_id | BIGINT UNSIGNED NOT NULL | Đề. |
| title | VARCHAR(255) NOT NULL | Tên phần. |
| description | TEXT NULL | Hướng dẫn của phần. |
| skill_type | VARCHAR(50) NULL | Kỹ năng của phần. |
| sort_order | INT UNSIGNED NOT NULL DEFAULT 1 | Thứ tự. |
| metadata | JSON NULL | Cấu hình mở rộng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (skill_type IS NULL OR skill_type IN ('reading','listening','writing','speaking','other'));
```

## Indexes

```sql
INDEX (customer_id, quiz_id);
UNIQUE (customer_id, quiz_id, sort_order);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id) ON DELETE CASCADE;
```

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — chỉ tiêu của phần

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D11 (đợt 3).

### Cột mới

| Field | Type | Meaning |
|---|---|---|
| quota_question_count | SMALLINT UNSIGNED NULL | Số câu dự kiến của phần; NULL = phần không có chỉ tiêu. |
| quota_question_type | VARCHAR(30) NULL | Dạng câu dự kiến; NULL = dạng nào cũng được. |
| quota_points | DECIMAL(8,2) NULL | Điểm mỗi câu dự kiến; NULL = dùng điểm mặc định của câu. |
| quota_scoring_method | VARCHAR(30) NULL | Cách tính điểm dự kiến; NULL = không đòi. |

```sql
CHECK (quota_question_count IS NULL OR quota_question_count BETWEEN 1 AND 500);
CHECK (quota_question_type IS NULL OR quota_question_type IN ('single_choice','multiple_choice','true_false',
       'short_answer','fill_blank','matching','ordering','essay','speaking'));
CHECK (quota_points IS NULL OR quota_points >= 0);
CHECK (quota_scoring_method IS NULL OR quota_scoring_method IN ('all_or_nothing','per_part','thpt_true_false'));
CHECK (quota_question_count IS NOT NULL OR (quota_question_type IS NULL AND quota_points IS NULL
       AND quota_scoring_method IS NULL));
```

### Quy tắc

* Chỉ tiêu do mẫu đề điền khi tạo đề (xem
  [core_assessment_quizzes](core_assessment_quizzes.md) Amendment D3–D11);
  người soạn sửa hoặc xoá trong form phần. Đề trống và đề cũ không có chỉ tiêu.
* **Chỉ tiêu là gợi ý, không chặn** (D11.2). Trang đề hiện tiến độ từng phần
  ("8 / 12 câu Trắc nghiệm một đáp án") và đánh dấu câu lệch dạng, lệch điểm hay
  lệch cách tính điểm (cách tính điểm là của câu trong ngân hàng, đề không đổi
  nó). Xuất bản lệch chỉ tiêu thì cảnh báo, vẫn cho.
* Thêm câu vào phần có `quota_points` thì điểm của câu trong đề là `quota_points`
  thay vì `default_points` của câu; sửa được như hiện nay.
* "Ghép tự động" của phần có chỉ tiêu điền sẵn số câu còn thiếu và dạng câu; trục
  phân loại theo bộ khung của đề (kỹ năng × độ khó, hoặc mức độ nhận thức).
* Chỉ tiêu không vào `sections_snapshot` của phiên bản.
* Nhân bản đề chép chỉ tiêu cùng phần.

## Sample Data

`id=2100, customer_id=1, quiz_id=2000, title=Đọc hiểu, skill_type=reading, sort_order=1`
`id=2101, customer_id=1, quiz_id=2010, title=Phần II. Đúng / Sai, sort_order=2, quota_question_count=4, quota_question_type=true_false, quota_points=1.00, quota_scoring_method=thpt_true_false`

## Design Notes

So với ADR-0003: phần không còn bất biến; bỏ `duration_minutes` (giới hạn theo
từng phần để sau) và `total_points` (tính từ câu).
