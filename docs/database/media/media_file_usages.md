# Table: media_file_usages

Version: 1.6

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-24

Document Path: database/media/media_file_usages.md

## Purpose

Generic mapping giữa Media File và owner record ở Domain sử dụng.

Media File Usage là mapping thuộc Media Platform Domain. Mapping này cho phép
Course, Assessment, LiveClass, Certificate, AI hoặc các Domain khác tham chiếu
Media File mà không lưu storage path và không biết file đang nằm ở local disk
hay S3.

## Relationships

`Media File 1 → N Usages`; một external owner có thể có nhiều Media Files.

## Business Rules

* Usage và Media File phải cùng tenant.
* Media validate tenant và Media File ownership.
* Owner Domain validate owner existence, owner tenant và authorization.
* Không tạo hard foreign key tới Course, Assessment, LiveClass, AI hoặc domain khác.
* `owner_type + owner_id` là generic reference; Media không diễn giải business state của owner.
* Allowed `owner_type`: `course_template`, `course_template_version`,
  `course_product`, `course_activity`, `course_version_activity`,
  `course_cohort`, `assessment_question`, `assessment_passage`,
  `assessment_quiz`, `assessment_quiz_version`, `assessment_answer`,
  `liveclass_recording`, `certificate`, `avatar`, `customer`, `ai_knowledge`, `marketing`.
  `course_version_activity` is the published Version Activity owner required by
  [ADR-0012](../../adr/ADR-0012-Course-Template-Published-Version-Snapshot.md)
  and [ADR-0013](../../adr/ADR-0013-Course-Template-Version-Duplicate-to-Draft.md);
  it was ratified there and is recorded here under DOC-CONFLICT-0013.
  `assessment_passage` (Media của ngữ liệu) và `assessment_quiz_version` (Media
  được snapshot khi xuất bản đề, giữ cho đề đã xuất bản không mất file) được
  thêm theo [ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md).
  `assessment_quiz` (ảnh bìa của đề, chỉ với `usage_type = cover_image`, tối đa
  một usage `active` mỗi đề; không chụp vào phiên bản) được thêm theo
  [ADR-0036 Amendment 1.24](../../adr/ADR-0036-Assessment-Universal-Platform.md), 2026-12-14.
  `avatar` (ảnh đại diện, `owner_id = users.id`, chỉ với `usage_type =
  avatar_image`, tối đa một usage `active` mỗi người dùng, cùng `customer_id`
  với người dùng; gỡ hoặc đổi ảnh thì usage cũ `detached` và tệp ảnh cũ bị xoá)
  theo [ADR-0044](../../adr/ADR-0044-User-Avatar.md), 2026-12-16.
  `customer` (logo của trung tâm, `owner_id = saas_customers.id = customer_id`, chỉ
  với `usage_type = image`, tối đa một usage `active` mỗi trung tâm; gỡ hoặc đổi
  logo thì usage cũ `detached` và tệp logo cũ bị xoá) theo
  [ADR-0045](../../adr/ADR-0045-Tenant-Logo.md), 2026-12-24.
* `course_category` occurs in the development database but is named by no
  approved document. It is registered as DOC-CONFLICT-0014 and is deliberately
  absent from the list above until the Media Domain Owner ratifies it. Do not
  treat its absence as permission to write it, and do not add it without that
  decision.
* The list above has no physical backing: `owner_type` carries no CHECK
  constraint, so nothing rejects a value that was never documented. This is the
  reason the list drifted twice, and it is tracked as DOC-CONFLICT-0015.
* Allowed `usage_type`: `intro_image`, `intro_video`, `intro_document`, `cover_image`, `thumbnail`, `video`, `audio`, `document`, `attachment`, `recording`, `certificate_pdf`, `avatar_image`, `source_material`, `image`.
  `image` (ảnh trong nội dung Assessment) thêm theo ADR-0025.
* Course Template and immutable Course Template Version introduction usages use
  only `intro_image`, `intro_video`, and `intro_document`. Embedded video URLs
  create no Media usage.
* Allowed `status`: `active`, `detached`, `archived`.
* Một file có thể được nhiều Domain sử dụng; một owner có thể dùng nhiều file.
* Attach creates usage hoặc reactivates existing detached/archived usage.
* Attach phải idempotent theo `customer_id + media_file_id + owner_type + owner_id + usage_type`.
* Detach không xóa row; chỉ set `status = detached`.
* Active usage blocks hard delete/storage delete của `media_files`.
* Archived usage là historical và không được xem là active usage.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu mapping. |
| media_file_id | BIGINT UNSIGNED NOT NULL | Media File. |
| owner_type | VARCHAR(100) NOT NULL | Loại owner generic. |
| owner_id | BIGINT UNSIGNED NOT NULL | ID owner trong Domain nguồn. |
| usage_type | VARCHAR(100) NOT NULL | Vai trò file với owner. |
| status | VARCHAR(50) NOT NULL DEFAULT 'active' | Lifecycle: `active`, `detached`, `archived`. |
| metadata | JSON NULL | Caption/context không phải business state. |
| created_by | BIGINT UNSIGNED NULL | User tạo mapping. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật lifecycle/metadata. |

## Indexes

```sql
INDEX (customer_id);
INDEX (customer_id, media_file_id);
INDEX (customer_id, owner_type, owner_id);
INDEX (customer_id, owner_type, owner_id, usage_type);
INDEX (customer_id, status);
UNIQUE (customer_id, media_file_id, owner_type, owner_id, usage_type);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (media_file_id) REFERENCES media_files(id);
FOREIGN KEY (created_by) REFERENCES users(id);
```

Không tạo foreign key cho `owner_type` / `owner_id`.

## Sample Data

`id=200, customer_id=1, media_file_id=100, owner_type=course_activity, owner_id=9001, usage_type=video, status=active, created_by=10`

## Design Notes

Generic reference tránh coupling schema. Domain owner vẫn là source of truth
và tự quyết định owner existence, authorization và business relationship.
Media chỉ quản lý mapping lifecycle, tenant boundary và Media File ownership.
