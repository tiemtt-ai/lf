# Table: core_assessment_quiz_stage_items

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-27

Document Path: database/assessment/core_assessment_quiz_stage_items.md

## Purpose

Đề thành phần của một chặng trong bản nháp Bài thi tổ hợp
([ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D5, đợt 5).

## Relationships

`Stage 1 → N Stage Items`; `Quiz (single) 1 → N Stage Items`.

## Business Rules

* Mục, chặng và đề thành phần cùng tenant.
* Đề thành phần là đề đơn (`quiz_kind = single`), không phải Luyện tập; không
  lồng tổ hợp. Lúc thêm được chọn đề đã xuất bản; lúc xuất bản tổ hợp, mọi đề
  thành phần phải đang `published` (D5.1, D5.6). Kiểm ở ứng dụng.
* Một đề xuất hiện tối đa một lần trong cả bài thi tổ hợp (mọi chặng); khoá duy
  nhất chặn trong một chặng, ứng dụng kiểm trên cả đề.
* Quản trị chọn mọi đề của tenant; giáo viên chỉ đề mình tạo (D5.8), kiểm lại
  khi xuất bản.
* Thời lượng và số lượt của đề thành phần không dùng trong tổ hợp; số lần nghe,
  câu hỏi, điểm câu và cách tính điểm vẫn theo phiên bản của đề thành phần.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| stage_id | BIGINT UNSIGNED NOT NULL | Chặng. |
| component_quiz_id | BIGINT UNSIGNED NOT NULL | Đề thành phần. |
| sort_order | SMALLINT UNSIGNED NOT NULL | Thứ tự trong chặng (thứ tự hiện khi chọn). |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK chk_asm_qsi_order (sort_order >= 1);
```

## Indexes

```sql
UNIQUE uk_asm_qsi_tenant (id, customer_id);
UNIQUE uk_asm_qsi_quiz (customer_id, stage_id, component_quiz_id);
UNIQUE uk_asm_qsi_order (customer_id, stage_id, sort_order);
INDEX idx_asm_qsi_component (customer_id, component_quiz_id);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_qsi_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_qsi_stage (stage_id, customer_id) REFERENCES core_assessment_quiz_stages(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY fk_asm_qsi_component (component_quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id);
```

## Sample Data

`id=4100, customer_id=1, stage_id=4002, component_quiz_id=2010, sort_order=1`
`id=4101, customer_id=1, stage_id=4002, component_quiz_id=2011, sort_order=2`

## Design Notes

* `idx_asm_qsi_component` cho câu hỏi "đề này đang nằm trong tổ hợp nào" khi lưu
  trữ hay sửa đề thành phần.
