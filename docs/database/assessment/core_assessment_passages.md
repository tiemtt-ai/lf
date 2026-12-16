# Table: core_assessment_passages

Version: 1.3

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-16

Document Path: database/assessment/core_assessment_passages.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D7, 2026-11-27: cột
>   `content_format`, migration `2026_11_27_000200_add_assessment_formatted_content_and_images`.
> * ADR-0036 D10.2, 2026-11-27: cột `transcript` (lời thoại), migration
>   `2026_11_27_000400_add_assessment_modes_frameworks_and_templates`.
> * ADR-0036 Amendment 1.6, 2026-11-28: `content` dạng `markup` nhận bảng và ảnh
>   xen giữa chữ ([core_assessment_question_contents](core_assessment_question_contents.md));
>   ngữ liệu có tối đa 5 ảnh ([core_assessment_question_media](core_assessment_question_media.md)).
>   Không đổi cột.
> * [ADR-0042](../../adr/ADR-0042-Assessment-Question-Variants.md) D8, 2026-12-16: cột `variant_of_id` (ngữ liệu tương đương). Migration
>   `2026_12_16_000100_add_assessment_question_variants`; ràng buộc đã thử trên MariaDB 11.4.

## Purpose

Ngữ liệu dùng chung: một đoạn đọc, bài nghe hoặc video có nhiều câu hỏi con,
theo [ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D4.
Trên giao diện gọi là **Ngữ liệu**.

## Relationships

`Customer 1 → N Passages`; `Category 1 → N Passages`; `Passage 1 → N Questions`;
`Passage 1 → N Question Media` (media của ngữ liệu).

## Business Rules

* Passage, Category và người tạo phải cùng tenant.
* Allowed `status`: `draft`, `published`, `archived`. Chỉ ngữ liệu `published`
  được thêm vào đề; `archived` không thêm vào đề mới.
* Giáo viên chỉ xem và sửa ngữ liệu do mình tạo; `customer_admin` xem và sửa mọi
  ngữ liệu của tenant. Sửa không đổi `created_by`.
* Ngữ liệu có câu con nằm trong bất kỳ phiên bản đề hay đề nháp nào chỉ được lưu
  trữ, không xoá cứng. Xoá ngữ liệu xoá luôn các câu con và trả lại media của cả
  hai.
* `content` là văn bản có đánh dấu (`content_format`, xem Amendment D7 bên dưới).
* Media (ảnh, audio, video) gắn qua `core_assessment_question_media` với
  `passage_id`; file thuộc Media Domain.
* Thứ tự câu con nằm ở `core_assessment_questions.passage_sort_order`.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| category_id | BIGINT UNSIGNED NULL | Danh mục. |
| created_by | BIGINT UNSIGNED NOT NULL | Người tạo, quyết định quyền sửa của giáo viên. |
| updated_by | BIGINT UNSIGNED NULL | Người sửa gần nhất. |
| title | VARCHAR(255) NOT NULL | Tiêu đề hiển thị trong danh sách. |
| content | LONGTEXT NULL | Nội dung đoạn đọc hoặc lời dẫn / transcript. |
| skill_type | VARCHAR(50) NULL | `reading`, `listening`, `writing`, `speaking`, `other`. |
| difficulty_level | VARCHAR(20) NULL | `easy`, `medium`, `hard`. |
| status | VARCHAR(20) NOT NULL DEFAULT 'draft' | Lifecycle. |
| metadata | JSON NULL | Thuộc tính mở rộng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (status IN ('draft','published','archived'));
CHECK (skill_type IS NULL OR skill_type IN ('reading','listening','writing','speaking','other'));
CHECK (difficulty_level IS NULL OR difficulty_level IN ('easy','medium','hard'));
```

## Indexes

```sql
INDEX (customer_id, category_id);
INDEX (customer_id, created_by);
INDEX (customer_id, status);
INDEX (customer_id, skill_type);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (category_id, customer_id) REFERENCES core_assessment_categories(id, customer_id);
FOREIGN KEY (created_by) REFERENCES users(id);
FOREIGN KEY (updated_by) REFERENCES users(id);
```

## Amendment 2026-11-27 (D7, Approved — Owner 2026-11-27) — nội dung có đánh dấu

Thay dòng "`content` là HTML từ editor" ở Business Rules (chưa từng làm; hiện là
văn bản thuần). Thêm cột:

| Field | Type | Meaning |
|---|---|---|
| content_format | VARCHAR(20) NOT NULL DEFAULT 'plain' | `plain` hoặc `markup`, cùng cú pháp với [core_assessment_question_contents](core_assessment_question_contents.md). |

```sql
CONSTRAINT chk_asm_psg_format CHECK (content_format IN ('plain','markup'));
```

Ngữ liệu cũ nhận `plain`. Ngữ liệu có một âm thanh, một video và, từ Amendment
1.6, tối đa 5 ảnh như câu hỏi.

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — lời thoại

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D10.2 (đợt 3).

| Field | Type | Meaning |
|---|---|---|
| transcript | LONGTEXT NULL | Lời thoại của bài nghe; cùng `content_format` với `content`. NULL = không có. |

* Ngữ liệu có audio (`prompt_audio`) có hai ô: "Nội dung hiện khi làm bài"
  (`content`) và "Lời thoại" (`transcript`). Form chỉ hiện ô Lời thoại khi ngữ liệu
  có audio; gỡ hết audio thì giữ giá trị nhưng không hiện và không chụp.
* Xuất bản chụp `transcript` vào `quiz_versions.passages_snapshot`. Lời thoại
  không gửi cho học viên khi đang làm bài; ở trang kết quả hiện cùng đáp án, theo
  `show_result_mode` (D10.2).
* Dữ liệu cũ giữ nguyên chỗ (D10.2): lời thoại người soạn đã viết trong `content`
  không bị tách tự động.
* Đổi `transcript` là thay đổi bản nháp như đổi `content` (cờ "có thay đổi chưa
  xuất bản").

## Amendment 2026-12-10 (ADR-0040 D6, Approved — Owner 2026-12-10) — Dùng chung

Theo [ADR-0040](../../adr/ADR-0040-Assessment-Shared-Bank.md): câu lẻ dùng chung
cho mọi giáo viên của trung tâm.

| Field | Type | Meaning |
|---|---|---|
| is_shared | BOOLEAN NOT NULL DEFAULT false | Ngữ liệu và mọi câu con dùng chung với giáo viên của trung tâm. |
| shared_by | BIGINT UNSIGNED NULL | Người bật Dùng chung; NULL khi không dùng chung. |
| shared_at | TIMESTAMP NULL | Lúc bật Dùng chung; NULL khi không dùng chung. |

```sql
CONSTRAINT chk_asm_passage_shared_stamp CHECK ((is_shared = true) = (shared_at IS NOT NULL) AND (shared_at IS NULL) = (shared_by IS NULL));
INDEX idx_asm_passages_shared (customer_id, is_shared, status);
FOREIGN KEY (shared_by) REFERENCES users(id);
```

* Giáo viên được **dùng** ngữ liệu của mình và ngữ liệu `is_shared = true`; chỉ
  **sửa** ngữ liệu của mình, không thêm câu con vào ngữ liệu của người khác
  (ADR-0040 D3).
* Tắt Dùng chung đặt cả ba cột về false / NULL; câu đã nằm trong đề giữ nguyên.
* Dữ liệu có sẵn: false.

## Amendment 2026-12-16 (ADR-0042 D8.2; Approved — Owner 2026-12-16, sau rà kiến trúc) — ngữ liệu tương đương

Đã triển khai 2026-12-16. Theo [ADR-0042](../../adr/ADR-0042-Assessment-Question-Variants.md) D2: ngữ liệu có thể có ngữ liệu tương đương;
mỗi lượt Luyện tập, Bài tập chọn một ngữ liệu trong nhóm cùng các câu con tương ứng.

| Field | Type | Meaning |
|---|---|---|
| variant_of_id | BIGINT UNSIGNED NULL | Ngữ liệu gốc của ngữ liệu tương đương này. NULL ở ngữ liệu gốc và ngữ liệu thường. |

```sql
CONSTRAINT chk_asm_passage_variant_unshared CHECK (variant_of_id IS NULL OR is_shared = false);
INDEX idx_asm_passages_variant (customer_id, variant_of_id);
CONSTRAINT fk_asm_passages_variant FOREIGN KEY (variant_of_id, customer_id)
    REFERENCES core_assessment_passages(id, customer_id);
```

* Đặt sau `status`. Dữ liệu có sẵn NULL. Không có CHECK "không tự trỏ" (lý do như
  ở bảng câu hỏi); ngữ liệu tương đương xoá trước ngữ liệu gốc.
* Kiểm ở ứng dụng: một tầng; tối đa 20 ngữ liệu một nhóm; chia sẻ, quyền sửa,
  xoá, lưu trữ theo ngữ liệu gốc như câu tương đương
  ([core_assessment_questions](core_assessment_questions.md), Amendment
  2026-12-16).
* **Khớp** (ADR-0042 D2.3) không lưu thành cột: tính lúc hiện và lúc xuất bản, so
  các câu con `published` theo `passage_sort_order` của hai ngữ liệu (cùng số câu,
  cùng `question_type` theo thứ tự). Ngữ liệu không khớp vẫn lưu được nhưng không
  vào kho khi xuất bản.
* Câu con của ngữ liệu luôn có `variant_of_id` NULL.

## Sample Data

`id=50, customer_id=1, category_id=3, created_by=20, title=Đoạn đọc: Mùa thu Seoul, skill_type=reading, difficulty_level=medium, status=published`

## Design Notes

Ngữ liệu là nguồn soạn thảo sửa được. Phiên bản đề giữ snapshot ngữ liệu trong
`core_assessment_quiz_versions.passages_snapshot`, nên sửa ngữ liệu không làm
đổi đề đã xuất bản hay bài đã làm.
