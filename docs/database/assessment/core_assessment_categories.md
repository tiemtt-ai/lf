# Table: core_assessment_categories

Version: 2.4

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-06

Document Path: database/assessment/core_assessment_categories.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D6, 2026-11-27: cột
>   `framework` ở danh mục gốc, migration `2026_11_27_000400_add_assessment_modes_frameworks_and_templates`.
> * ADR-0036 Amendment 1.10, 2026-12-02 (thay Amendment 1.9): bộ khung theo danh
>   mục, form tự đổi; bỏ "Đang soạn cho" và bộ khung mặc định; migration
>   `2026_12_02_000100_drop_assessment_user_preferences`. Không đổi cột.
>   Amendment 1.16, 2026-12-02: **bỏ Bộ khung**. Cột `framework` không còn được
>   đọc và không còn trong form; service ghi `general` cho danh mục gốc, NULL cho
>   danh mục con để giữ hai CHECK bên dưới. Không đổi cột; bỏ cột là một đợt
>   schema sau, cần duyệt riêng. Các mục về bộ khung bên dưới chỉ còn là lịch sử.

> **Liên quan — [ADR-0027](../../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) D2 (Approved 2026-11-07):** giáo viên chấm theo danh mục
> nằm ở [core_assessment_grader_scopes](core_assessment_grader_scopes.md), kế
> thừa xuống danh mục con. Bảng này không đổi schema.

## Purpose

Cây danh mục của tenant, dùng làm "nhóm câu hỏi" duy nhất ở giai đoạn 1 theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D3. Gắn trực
tiếp vào câu hỏi, ngữ liệu và đề. Sau này đề động chọn câu theo danh mục.

## Relationships

`Customer 1 → N Categories`; `Category 1 → N Child Categories`;
`Category 1 → N Questions / Passages / Quizzes`; `Category 1 → N Rubrics`
(Amendment 1.1 của [ADR-0026](../../adr/ADR-0026-Assessment-Rubric.md), Approved
2026-12-06).

## Business Rules

* Category và parent phải cùng `customer_id`; `parent_id` không được tạo cycle.
* `slug` duy nhất trong tenant. Allowed `status`: `active`, `archived`.
* Chỉ `customer_admin` tạo, sửa, lưu trữ danh mục; giáo viên chỉ chọn danh mục
  `active`.
* Danh mục đang được câu hỏi, ngữ liệu, đề, bộ tiêu chí chấm (ADR-0026
  Amendment 1.1) hoặc danh mục con dùng chỉ được lưu trữ, không xoá cứng.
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
gợi ý; và cách tính điểm mặc định của câu mới (THPT: Đúng / Sai dùng Lũy tiến, trước gọi Thang THPT;
các bộ khung khác: Chia đều, như đợt 2).

### Quy tắc

* **Một danh mục gốc một bộ khung** (D6.3); danh mục con không có giá trị riêng
  và thuộc bộ khung của gốc. Câu hỏi, ngữ liệu, đề thuộc bộ khung của gốc chứa
  danh mục của chúng; không có danh mục thì thuộc Tổng quát. Xem Amendment
  2026-12-02 bên dưới.
* **Danh mục gốc đã có** nhận `general` khi chạy migration; admin đổi trong form
  danh mục. Đổi bộ khung của danh mục đã có câu hỏi được phép; câu, ngữ liệu, đề
  giữ nguyên mọi giá trị, kể cả trường bị ẩn (D6.6).
* Đổi cha: danh mục gốc chuyển thành con thì service đặt `framework` NULL; danh
  mục con chuyển lên gốc thì form bắt chọn bộ khung, gợi ý bộ khung của gốc cũ.
* Bộ khung không giới hạn nội dung: đề thuộc bộ khung này vẫn thêm được câu của
  bộ khung khác (D6.4). Luôn có lối "hiện tất cả dạng".
* Lõi không đọc cột này (D1 quy tắc 1): làm bài, chấm, thống kê, phiên bản đề
  không có nhánh theo bộ khung.

## Amendment 2026-12-02 (D6.10–D6.11, Approved — ADR-0036 Amendment 1.10, Owner 2026-12-02)

Không đổi schema của bảng này. Thay Amendment 2026-12-01 (Amendment 1.9), chưa
từng phát hành.

* Bộ khung chọn một lần ở danh mục gốc; form danh mục mới mở ở Tổng quát. Câu
  hỏi, ngữ liệu, đề soạn theo bộ khung của danh mục của chính nó; form đổi ngay
  khi chọn hoặc đổi danh mục.
* Mọi danh mục `active` đều được đưa ra để chọn ở form và bộ lọc; danh sách không
  lọc theo bộ khung. Không có "Đang soạn cho", "Trung tâm dạy gì?" hay bộ khung
  mặc định.
* Bảng `core_assessment_user_preferences` (lựa chọn "Đang soạn cho" của từng
  người) bị xoá trong migration `2026_12_02_000100_drop_assessment_user_preferences`.
  Không có bảng cài đặt bộ khung của tenant.
* Trang Danh mục có hai tab: Danh mục và Bộ khung; tab Bộ khung chỉ để xem.

## Sample Data

`id=1, customer_id=1, parent_id=NULL, name=TOPIK I, slug=topik-i, sort_order=1, status=active, framework=language`
`id=3, customer_id=1, parent_id=1, name=Đọc hiểu, slug=topik-i-doc-hieu, sort_order=2, status=active`

## Design Notes

ADR-0003 gắn danh mục vào Question Bank; ADR-0025 hoãn Question Bank nên danh
mục gắn thẳng vào câu hỏi, ngữ liệu và đề. Khoá ngoại kép `(id, customer_id)`
theo cùng mẫu Media để chặn tham chiếu chéo tenant ở database.
