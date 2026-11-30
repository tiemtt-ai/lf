# Table: core_assessment_categories

Version: 2.0

Document Status: Approved

Implementation Status: Partial

Last Updated: 2026-11-06

Document Path: database/assessment/core_assessment_categories.md

> **Liên quan — [ADR-0027](../../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) D2 (Approved 2026-11-07):** giáo viên chấm theo danh mục
> nằm ở [core_assessment_grader_scopes](core_assessment_grader_scopes.md), kế
> thừa xuống danh mục con. Bảng này không đổi schema.

> **Thay đổi đề xuất — [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D6 (đợt 3, Approved — Owner 2026-11-27):** danh mục gốc mang bộ
> khung (cột `framework`); danh mục con kế thừa. Xem mục Amendment 2026-11-27
> (D3–D11) bên dưới.

## Purpose

Cây danh mục của tenant, dùng làm "nhóm câu hỏi" duy nhất ở giai đoạn 1 theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D3. Gắn trực
tiếp vào câu hỏi, ngữ liệu và đề. Sau này đề động chọn câu theo danh mục.

## Relationships

`Customer 1 → N Categories`; `Category 1 → N Child Categories`;
`Category 1 → N Questions / Passages / Quizzes`.

## Business Rules

* Category và parent phải cùng `customer_id`; `parent_id` không được tạo cycle.
* `slug` duy nhất trong tenant. Allowed `status`: `active`, `archived`.
* Chỉ `customer_admin` tạo, sửa, lưu trữ danh mục; giáo viên chỉ chọn danh mục
  `active`.
* Danh mục đang được câu hỏi, ngữ liệu, đề hoặc danh mục con dùng chỉ được lưu
  trữ, không xoá cứng.
* Danh mục chỉ để tổ chức và lọc; không ảnh hưởng chấm điểm.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| parent_id | BIGINT UNSIGNED NULL | Danh mục cha. |
| name | VARCHAR(255) NOT NULL | Tên danh mục. |
| slug | VARCHAR(255) NOT NULL | Slug tenant-scoped. |
| description | TEXT NULL | Mô tả. |
| sort_order | INT UNSIGNED NOT NULL DEFAULT 1 | Thứ tự cùng cấp. |
| status | VARCHAR(20) NOT NULL DEFAULT 'active' | Trạng thái. |
| metadata | JSON NULL | Thuộc tính mở rộng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (status IN ('active','archived'));
```

MariaDB không cho CHECK tham chiếu cột `AUTO_INCREMENT` (lỗi 1901), nên việc chặn
danh mục làm cha của chính nó và chặn vòng lặp cây do service kiểm tra.

## Indexes

```sql
INDEX (customer_id, parent_id);
INDEX (customer_id, status);
UNIQUE (customer_id, slug);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (parent_id, customer_id) REFERENCES core_assessment_categories(id, customer_id);
```

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — bộ khung ở danh mục gốc

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D6 (đợt 3).

### Cột mới

| Field | Type | Meaning |
|---|---|---|
| framework | VARCHAR(30) NULL | Bộ khung của danh mục gốc: `language` Ngoại ngữ, `primary` Tiểu học, `lower_secondary` THCS, `upper_secondary` THPT, `general` Tổng quát. NULL ở mọi danh mục con. |

```sql
CHECK (framework IS NULL OR framework IN ('language','primary','lower_secondary','upper_secondary','general'));
CHECK ((parent_id IS NULL) = (framework IS NOT NULL));

INDEX idx_asm_cat_framework (customer_id, framework, status);
```

### Bộ khung

Bộ khung là dữ liệu hệ thống trong code (registry, như `QuestionTypes`), không
phải bảng: trung tâm chưa tự tạo bộ khung (D1 quy tắc 5). Registry quyết định
bốn thứ của bảng D6: dạng câu đưa ra trước, trường phân loại hiện trong form,
danh sách và Excel (cùng trục của "Ghép tự động"), công cụ soạn bật sẵn, mẫu đề
gợi ý; và cách tính điểm mặc định của câu mới (THPT: Đúng / Sai dùng Thang THPT;
các bộ khung khác: Chia đều, như đợt 2).

### Quy tắc

* **Một danh mục gốc một bộ khung** (D6.3); danh mục con không có giá trị riêng
  và thuộc bộ khung của gốc. Câu hỏi, ngữ liệu, đề thuộc bộ khung của gốc chứa
  danh mục của chúng; không có danh mục thì thuộc Tổng quát và hiện ở mọi lựa
  chọn "Đang soạn cho" (D6.5).
* **Bộ khung đang bật** của tenant là các giá trị `framework` của danh mục gốc
  `active`; không thêm bảng cài đặt. Không có danh mục gốc nào thì chỉ có Tổng
  quát. Chỉ một bộ khung thì ô "Đang soạn cho" không hiện. Lựa chọn của từng
  người lưu ở [core_assessment_user_preferences](core_assessment_user_preferences.md).
* **Lần đầu vào module** (tenant chưa có danh mục nào), `customer_admin` thấy màn
  "Trung tâm dạy gì?", chọn một hay nhiều bộ khung; hệ thống tạo mỗi bộ khung một
  danh mục gốc mang tên bộ khung (sửa tên được). Bỏ qua thì không tạo gì và mọi
  thứ thuộc Tổng quát. Giáo viên không thấy màn này (D6.7).
* **Danh mục gốc đã có** nhận `general` khi chạy migration; admin đổi trong form
  danh mục. Đổi bộ khung của danh mục đã có câu hỏi được phép; câu, ngữ liệu, đề
  giữ nguyên mọi giá trị, kể cả trường bị ẩn (D6.6).
* Đổi cha: danh mục gốc chuyển thành con thì service đặt `framework` NULL; danh
  mục con chuyển lên gốc thì form bắt chọn bộ khung, gợi ý bộ khung của gốc cũ.
* Bộ khung không giới hạn nội dung: đề thuộc bộ khung này vẫn thêm được câu của
  bộ khung khác (D6.4). Luôn có lối "hiện tất cả dạng".
* Lõi không đọc cột này (D1 quy tắc 1): làm bài, chấm, thống kê, phiên bản đề
  không có nhánh theo bộ khung.

## Sample Data

`id=1, customer_id=1, parent_id=NULL, name=TOPIK I, slug=topik-i, sort_order=1, status=active, framework=language`
`id=3, customer_id=1, parent_id=1, name=Đọc hiểu, slug=topik-i-doc-hieu, sort_order=2, status=active`

## Design Notes

ADR-0003 gắn danh mục vào Question Bank; ADR-0025 hoãn Question Bank nên danh
mục gắn thẳng vào câu hỏi, ngữ liệu và đề. Khoá ngoại kép `(id, customer_id)`
theo cùng mẫu Media để chặn tham chiếu chéo tenant ở database.
