# Table: core_course_templates

Version: 2.2

Document Status: Approved

Implementation Status: Unknown

Last Updated: 2026-11-01

Document Path: database/course/core_course_templates.md

Related ADR:

* [ADR-0013 — Course Template Version Duplicate to Draft](../../adr/ADR-0013-Course-Template-Version-Duplicate-to-Draft.md)
* [ADR-0017 — AI-Assisted Learning Authoring](../../adr/ADR-0017-AI-Assisted-Learning-Authoring.md)

---

# Purpose

Lưu working blueprint/draft của khóa học để giáo viên chỉnh sửa.

Template là nguồn dữ liệu gốc duy nhất của Course Definition.

Khi publish, hệ thống tạo Course Template Version immutable.

Product tham chiếu Template Version, không tham chiếu working Template.

Template không chứa:

* Enrollment
* Progress
* Learning History

Template chỉ định nghĩa cấu trúc học tập.

---

# Relationships

core_course_categories

1

↓

N

core_course_templates

---

core_course_templates

1

↓

N

core_course_template_teachers

---

core_course_templates

1

↓

N

core_course_template_lessons

---

core_course_templates

1

↓

N

core_course_template_versions

---

# Business Rules

* Mọi template phải thuộc customer_id.
* Một template có thể có nhiều giáo viên.
* Template là working draft và có thể tiếp tục chỉnh sửa.
* Publish Template phải tạo một Template Version snapshot mới.
* Product chỉ được tham chiếu published Template Version.
* Sửa Template không làm thay đổi Version, Product, Enrollment hoặc Progress hiện có.
* Một Template chỉ có một working draft.
* Duplicate một Version về draft cập nhật chính Template hiện có và thay thế
  working Sections, Lessons và Activities trong một transaction.
* Sau duplicate, `status = draft` và `working_revision` tăng từ revision hiện
  tại; không reset về source revision của Version.
* Duplicate không thay đổi `last_version_published_at`, published Version,
  Product, Enrollment, Progress hoặc Completion.
* Template không chứa học viên.
* Template giữ tên nội bộ (`title`); tên hiển thị cho học viên thuộc Product
  (Amendment 2026-11-01, Approved, ADR-0022).
* Template sở hữu loại khóa học `course_type` (Amendment 2026-11-01, Approved,
  ADR-0022); Product không còn khai báo loại riêng.
* Không tồn tại các bảng Course Runtime legacy.
* Template là aggregate authoring nội bộ, được định danh bằng `id`; Template
  không có slug và route authoring phải resolve bằng ID.
* Course Product tiếp tục là aggregate public/catalog/SEO và giữ nguyên slug.
* Category và publisher bắt buộc nhưng không có default selection. Difficulty
  và video source là optional, không có default selection. Status mặc định
  `draft`. Placeholder UI không phải stored value hợp lệ.
* `sort_order` là metadata quản trị mutable để sắp xếp Template trong phạm vi
  `customer_id + category_id`; nó không thuộc published Version snapshot và
  không thay thế `core_course_products.sort_order`.
* Khi tạo mới, server luôn gán `MAX(sort_order) + 1` trong đúng tenant và
  Category, không tin giá trị thứ tự do client gửi; Category rỗng bắt đầu từ
  `1`. Giá trị được phép trùng khi chỉnh sửa và `id` là tie-breaker ổn định.
* Khi đổi Category mà không chỉnh `sort_order`, server đưa Template xuống cuối
  Category đích bằng `MAX(sort_order) + 1`. Không renumber Template khác.

---

# Fields

## Identity

### id

BIGINT UNSIGNED

Primary key.

### customer_id

BIGINT UNSIGNED

Tenant sở hữu template.

### category_id

BIGINT UNSIGNED

Danh mục khóa học bắt buộc; không có giá trị mặc định.

---

## Basic Information

### title

VARCHAR(255)

Tên khóa học.

### short_description

VARCHAR(500) NULL

Mô tả ngắn.

### description

LONGTEXT NULL

Mô tả chi tiết.

### publisher_name

VARCHAR(255)

Đơn vị phát hành nội dung bắt buộc; không có giá trị mặc định.

---

## Introduction Media

Ba introduction item độc lập và optional; image, video và document có thể tồn
tại đồng thời. Chỉ hai nguồn video loại trừ lẫn nhau.

### intro_image_media_file_id

BIGINT UNSIGNED NULL

FK → `media_files.id`. Một introduction image, tenant-owned.

### intro_video_source

VARCHAR(50) NULL

Giá trị `upload`, `embed`, hoặc `NULL`.

### intro_video_media_file_id

BIGINT UNSIGNED NULL

FK → `media_files.id`; required only when source is `upload`.

### intro_video_embed_url

VARCHAR(2048) NULL

Normalized HTTPS YouTube/Vimeo URL; raw iframe/HTML is forbidden.

### intro_video_provider

VARCHAR(50) NULL

Normalized provider `youtube` or `vimeo`; required only when source is
`embed`. Rendering derives a trusted embed URL from provider and normalized
URL.

### intro_document_media_file_id

BIGINT UNSIGNED NULL

FK → `media_files.id`. Private document access uses authorization and signed
URLs.

Video invariant:

| `intro_video_source` | Media ID | Embed URL/provider |
| --- | --- | --- |
| `NULL` | `NULL` | `NULL` / `NULL` |
| `upload` | required | `NULL` / `NULL` |
| `embed` | `NULL` | required / required |

---

## Course Metadata

### difficulty_level

VARCHAR(50) NULL

Giá trị:

* beginner
* intermediate
* advanced

Optional; không có default selection. Đây là learning-content metadata của
Template, không phải Product level.

### course_type

VARCHAR(50) NOT NULL — Amendment 2026-11-01 (Approved,
[ADR-0022](../../adr/ADR-0022-Course-Type-On-Template.md)); chưa có trong schema.

Giá trị:

* self_paced — Tự học
* scheduled — Theo lịch
* blended — Kết hợp

Bắt buộc chọn khi tạo, không có default trên UI. Quyết định thời điểm học hợp
lệ của mọi working Activity và được snapshot vào
`core_course_template_versions.course_type_snapshot` khi publish.

Đổi giá trị bị khóa khi có Product Item (mọi trạng thái Product) tham chiếu một
Version đã xuất bản của Template. Khi chưa khóa, đổi loại phải hợp lệ với mọi
working Activity; nếu không, từ chối và liệt kê Activity cần sửa. Không đổi khi
`archived`. Đổi loại tăng `working_revision`.

Migration backfill suy ra từ working Activity: tất cả `anytime` (hoặc chưa có
Activity) → `self_paced`; không có `anytime` → `scheduled`; lẫn lộn →
`blended`. Activity `live_class` luôn tính là theo buổi học.

Amendment 2026-11-09 (Approved, ADR-0022 Amendment 1.1): chỉ nhận `self_paced`
(Tự học) và `blended` (hiển thị **Theo lớp**) khi tạo hoặc đổi loại. Migration
`2026_11_09_000100_merge_scheduled_course_type_into_class_based` chuyển Template
`scheduled` sang `blended`, không tăng `working_revision` vì nghĩa không đổi.
CHECK giữ cả ba giá trị cho dữ liệu cũ. Không đổi schema.

### estimated_minutes_per_lesson

INT UNSIGNED NULL

Số phút dự kiến cho mỗi Lesson; là estimate, không phải duration aggregate.

### estimated_lesson_count

INT UNSIGNED NULL

Số Lesson dự kiến; không phải giới hạn authoring.

### lesson_count

INT UNSIGNED DEFAULT 0

Số lesson hiện tại.

---

## SEO

### meta_title

VARCHAR(255) NULL

### meta_description

VARCHAR(500) NULL

### meta_keywords

VARCHAR(500) NULL

---

## Business

### sort_order

INT UNSIGNED NOT NULL DEFAULT 0

Số nguyên không âm dùng cho thứ tự quản trị Template trong phạm vi
`customer_id + category_id`. Cho phép trùng; query dùng `id` tăng dần làm
tie-breaker. Giá trị này không được snapshot khi publish.

### working_revision

INT UNSIGNED DEFAULT 1

Revision counter của working draft để hỗ trợ optimistic editing/audit.

Không phải published Template Version. Lưu form mà không đổi dữ liệu Version sao chép
thì giữ nguyên số.

### status

VARCHAR(50)

Required, default `draft`.

Giá trị:

* draft
* active
* archived

---

## Learning Selection

Not Implemented until the Mapping Intent migration is authorized by the
Database/Architecture Review. This contract is authorized by the 2026-08-23
Course Template Mapping Intent amendment to ADR-0017.

### selected_learning_framework_id

BIGINT UNSIGNED NULL

Explicit Framework owner for draft Mapping Intent. It is nullable until the
Course author selects a Learning Framework and is never a `latest` resolver.

### selected_learning_framework_version_id

BIGINT UNSIGNED NULL

Exact published Framework Version selected by the Template. Together with
`selected_learning_framework_id` and `customer_id`, it references
`core_learning_framework_versions(id, customer_id, framework_id)`.

Once a Framework Version is selected, changing it (another Framework or another
Version) or detaching it is allowed only while `status = draft`; both reset the
draft Mapping Intents. The first selection is not restricted by status.

---

## Audit

### created_by

BIGINT UNSIGNED NULL

User tạo.

### last_version_published_at

TIMESTAMP NULL

Read-model timestamp của Template Version được publish gần nhất.

Source of truth:

```text
MAX(core_course_template_versions.published_at)
```

### created_at

TIMESTAMP

### updated_at

TIMESTAMP

---

# Duplicate Version To Draft Rules

The canonical workflow is defined by
[ADR-0013](../../adr/ADR-0013-Course-Template-Version-Duplicate-to-Draft.md).

Template snapshot fields are copied back to their documented editable
counterparts. `status` becomes `draft`, `working_revision` increments by one,
and `updated_at` records the operation. `created_by`, `created_at` and
`last_version_published_at` remain unchanged.

If `source_category_id` no longer identifies a same-tenant Category,
`category_id` becomes `NULL`. Missing optional Media identifiers also become
`NULL`. Required constraint failures roll back the operation without replacing
the current draft.

Amendment 2026-11-01 (Approved, ADR-0022): `course_type_snapshot` is copied back
to `course_type` only when changing the Template type is currently allowed. If
the type is locked by a Product Item and the Version type differs, duplicate is
rejected without replacing the draft.

No `duplicated_from_version_id`, `duplicated_by` or `duplicated_at` columns are
introduced. Duplicate provenance belongs to the append-only tenant audit trail.

---

# Indexes

(customer_id)

(customer_id, category_id)

(customer_id, status)

(customer_id, course_type) — Amendment 2026-11-01 (Approved, ADR-0022); popup chọn Template lọc theo loại

(customer_id, created_by)

UNIQUE (id, customer_id, selected_learning_framework_id,
selected_learning_framework_version_id) — Not Implemented; Mapping Intent migration

# Sample Data

id = 1

customer_id = 1

category_id = 2

title = TOPIK Beginner 1

publisher_name = Visang

intro_image_media_file_id = 650

intro_video_source = upload

intro_video_media_file_id = 700

intro_document_media_file_id = 710

difficulty_level = beginner

estimated_minutes_per_lesson = 75

estimated_lesson_count = 40

lesson_count = 32

working_revision = 12

status = active

---

End of Document
