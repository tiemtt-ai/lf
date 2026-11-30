# Table: core_assessment_quiz_version_stage_items

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-27

Document Path: database/assessment/core_assessment_quiz_version_stage_items.md

## Purpose

Đề thành phần đã chốt phiên bản trong một chặng của phiên bản tổ hợp
([ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D5.6, đợt 5).

## Relationships

`Version Stage 1 → N Version Stage Items`; `Quiz Version (single) 1 → N Version
Stage Items`.

## Business Rules

* Cùng tenant; bất biến sau khi tạo.
* `component_version_id` là `current_version_id` của đề thành phần tại lúc xuất
  bản tổ hợp và thuộc `component_quiz_id` (kiểm ở ứng dụng). Xuất bản lại đề
  thành phần không đổi tổ hợp đã xuất bản; xuất bản lại tổ hợp thì chốt bản mới.
* Lượt làm con của đề này khoá `component_version_id` (xem
  [core_assessment_attempts](core_assessment_attempts.md) Amendment D5).

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| version_stage_id | BIGINT UNSIGNED NOT NULL | Chặng của phiên bản tổ hợp. |
| component_quiz_id | BIGINT UNSIGNED NOT NULL | Đề thành phần. |
| component_version_id | BIGINT UNSIGNED NOT NULL | Phiên bản đề thành phần đã chốt. |
| sort_order | SMALLINT UNSIGNED NOT NULL | Thứ tự trong chặng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Không đổi sau tạo. |

## Constraints

```sql
CHECK chk_asm_qvsi_order (sort_order >= 1);
```

## Indexes

```sql
UNIQUE uk_asm_qvsi_tenant (id, customer_id);
UNIQUE uk_asm_qvsi_version (customer_id, version_stage_id, component_version_id);
INDEX idx_asm_qvsi_component (customer_id, component_quiz_id);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_qvsi_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_qvsi_stage (version_stage_id, customer_id) REFERENCES core_assessment_quiz_version_stages(id, customer_id);
FOREIGN KEY fk_asm_qvsi_quiz (component_quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id);
FOREIGN KEY fk_asm_qvsi_version (component_version_id, customer_id) REFERENCES core_assessment_quiz_versions(id, customer_id);
```

## Sample Data

`id=4300, customer_id=1, version_stage_id=4200, component_quiz_id=2001, component_version_id=2501, sort_order=1`
