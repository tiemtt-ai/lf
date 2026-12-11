# Table: core_assessment_rubrics

Version: 2.2

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-11

Document Path: database/assessment/core_assessment_rubrics.md

> **Amendment 1.1 của [ADR-0026](../../adr/ADR-0026-Assessment-Rubric.md)
> (ADR Approved 2026-12-06; Owner duyệt tài liệu bảng này cùng ngày, "viết xong
> code luôn"):**
> thêm cột `category_id` (D8.1), khoá ngoại kép tới danh mục và index. Đã có
> migration `2026_12_06_000100_add_category_to_assessment_rubrics` (triển khai
> 2026-12-06). Rà kiến trúc:
> [LF-Assessment-Rubric-Category-Architecture-Review](../../quality/LF-Assessment-Rubric-Category-Architecture-Review.md).

## Purpose

Bộ tiêu chí chấm dùng lại được ("Tiêu chí chấm") cho câu tự luận và câu nói,
theo [ADR-0026](../../adr/ADR-0026-Assessment-Rubric.md) D1–D2. Đây là nguồn
soạn thảo; chấm và xem lại đọc `quiz_version_questions.rubric_snapshot`.

## Relationships

`Customer 1 → N Rubrics`; `Rubric 1 → N Rubric Items`;
`Rubric 1 → N Questions`; `User 1 → N Rubrics` (người tạo);
`Category 1 → N Rubrics` (Amendment 1.1, không bắt buộc).

## Business Rules

* Rubric, Item và người tạo cùng tenant.
* Allowed `status`: `active`, `archived`. Chỉ rubric `active` gắn mới được vào
  câu hỏi; câu đã gắn rubric `archived` vẫn giữ và vẫn xuất bản được. Form câu
  hỏi luôn giữ rubric đang gắn, kể cả khi người sửa không được chọn rubric đó
  (rubric của giáo viên khác do admin gắn, hoặc người tạo không còn là admin).
* Lưu rubric phải có ít nhất một tiêu chí; `total_points` = tổng `max_points`
  của các tiêu chí, service tính lại mỗi lần lưu trong cùng transaction.
* Admin (`customer_admin`) xem, sửa, lưu trữ mọi rubric của tenant. Giáo viên
  sửa rubric do mình tạo; chọn được rubric của mình và rubric có người tạo là
  `customer_admin`. Sửa không đổi `created_by`.
* Rubric đang được câu hỏi tham chiếu không xoá cứng được (khoá ngoại
  `RESTRICT`), chỉ lưu trữ.
* Sửa rubric không ảnh hưởng phiên bản đề đã xuất bản và bài đã chấm.
* `category_id` (Amendment 1.1) NULL được; NULL nghĩa là bộ dùng chung. Danh
  mục và `skill_type` là hai nhãn độc lập, chỉ để sắp xếp và lọc: không giới
  hạn rubric gắn vào câu nào, không được chụp vào `rubric_snapshot`, không ảnh
  hưởng chấm hay phân công chấm.
* Chọn mới chỉ danh mục `active` cùng tenant; danh mục đang gắn vẫn giữ khi bị
  lưu trữ. Danh mục đang được rubric dùng không xoá cứng được (`RESTRICT`).

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| created_by | BIGINT UNSIGNED NOT NULL | Người tạo, quyết định quyền sửa và ai dùng được. |
| updated_by | BIGINT UNSIGNED NULL | Người sửa gần nhất. |
| title | VARCHAR(255) NOT NULL | Tên rubric. |
| description | TEXT NULL | Mô tả, hướng dẫn chung. |
| category_id | BIGINT UNSIGNED NULL | Danh mục (Amendment 1.1); NULL là bộ dùng chung. |
| skill_type | VARCHAR(50) NULL | Kỹ năng áp dụng (để lọc). |
| total_points | DECIMAL(10,2) NOT NULL | Tổng điểm tối đa các tiêu chí. |
| status | VARCHAR(20) NOT NULL DEFAULT 'active' | Trạng thái. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (status IN ('active','archived'));
CHECK (skill_type IS NULL OR skill_type IN ('reading','listening','writing','speaking','other'));
CHECK (total_points > 0);
```

## Indexes

```sql
INDEX (customer_id, status);
INDEX (customer_id, created_by);
INDEX (customer_id, category_id); -- Amendment 1.1
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (created_by) REFERENCES users(id);
FOREIGN KEY (updated_by) REFERENCES users(id);
FOREIGN KEY (category_id, customer_id) REFERENCES core_assessment_categories(id, customer_id); -- Amendment 1.1, RESTRICT
```

## Amendment 2026-12-11 (ADR-0041 Amendment 1.1, Approved — Owner 2026-12-11) — Chia sẻ ba mức

Theo [ADR-0041](../../adr/ADR-0041-Resource-Sharing-Levels.md) D7: tiêu chí chấm có ba mức
Chỉ mình tôi / Người được chọn / Cả trung tâm. Cột dưới đây là Cả trung tâm; Người
được chọn là các dòng [`core_assessment_shares`](core_assessment_shares.md) có
`rubric_id`. Migration `2026_12_11_000200_add_quiz_rubric_sharing`.

| Field | Type | Meaning |
|---|---|---|
| is_shared | BOOLEAN NOT NULL DEFAULT false | Cả trung tâm: mọi giáo viên của trung tâm dùng được. |
| shared_by | BIGINT UNSIGNED NULL | Người đặt Cả trung tâm; NULL khi không ở mức đó. |
| shared_at | TIMESTAMP NULL | Lúc đặt Cả trung tâm; NULL khi không ở mức đó. |

```sql
CONSTRAINT chk_asm_rubric_shared_stamp CHECK ((is_shared = true) = (shared_at IS NOT NULL) AND (shared_at IS NULL) = (shared_by IS NULL));
INDEX idx_asm_rubrics_shared (customer_id, is_shared, status);
FOREIGN KEY fk_asm_rb_shared_by (shared_by) REFERENCES users(id);
```

* Giáo viên **dùng** (chọn cho câu, Xem) tiêu chí của mình, ở mức Cả trung tâm
  hoặc chọn mình; chỉ **sửa** tiêu chí của mình. Thu hẹp chia sẻ không gỡ tiêu chí
  khỏi câu đang dùng.
* Dữ liệu có sẵn: tiêu chí của quản trị nhận `is_shared = true`
  (`shared_by = created_by`); của giáo viên false.

## Sample Data

`id=4000, customer_id=1, created_by=1, title=Viết TOPIK II câu 54, category_id=1, skill_type=writing, total_points=50.00, status=active`
`id=4001, customer_id=1, created_by=1, title=Thuyết trình chung, category_id=NULL, skill_type=speaking, total_points=10.00, status=active`

## Design Notes

So với ADR-0003: bỏ `draft` (tiêu chí kiểm khi lưu) và `metadata`; thêm
`created_by`, `updated_by` để phân quyền như câu hỏi. Snapshot không nằm ở bảng
này mà ở phiên bản đề (ADR-0026 D4).

Amendment 1.1: `category_id` đặt sau `description` trong tài liệu; migration
thêm cột bằng `after('description')`. Khoá ngoại kép theo cùng mẫu
`category_id` của câu hỏi, ngữ liệu, đề, nên MariaDB tự tạo index cho cặp cột
nếu thiếu; index `(customer_id, category_id)` khai báo rõ để lọc danh sách.
Không thêm CHECK.
