# Table: core_assessment_user_preferences

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-27

Document Path: database/assessment/core_assessment_user_preferences.md

## Purpose

Lựa chọn "Đang soạn cho: …" của từng người soạn (admin, giáo viên) trong module
Kiểm tra, theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md)
D6.1 (đợt 3): lựa chọn được nhớ theo người dùng, trên mọi thiết bị.

## Relationships

`User 1 → 0..1 Assessment Preference` trong một tenant.

## Business Rules

* Dòng và người dùng cùng tenant; mỗi người một dòng.
* `current_framework` là một bộ khung đang bật của tenant (xem
  [core_assessment_categories](core_assessment_categories.md) Amendment D3–D11).
  Bộ khung đó bị tắt sau này (không còn danh mục gốc `active` nào mang nó) thì
  service coi như chưa chọn và mở bộ khung đầu tiên đang bật; dòng được ghi lại
  khi người dùng chọn lần sau.
* Chưa có dòng: mở bộ khung đầu tiên đang bật theo thứ tự của registry.
* Tenant chỉ bật một bộ khung thì ô "Đang soạn cho" không hiện và bảng này không
  được đọc.
* Chỉ tác động lúc soạn (lọc danh sách, mở form theo bộ khung); lõi làm bài,
  chấm và thống kê không đọc bảng này (D1 quy tắc 1).

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| user_id | BIGINT UNSIGNED NOT NULL | Người soạn. |
| current_framework | VARCHAR(30) NOT NULL | Bộ khung đang soạn: `language`, `primary`, `lower_secondary`, `upper_secondary`, `general`. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Lần đổi gần nhất. |

## Constraints

```sql
CHECK (current_framework IN ('language','primary','lower_secondary','upper_secondary','general'));
```

## Indexes

```sql
UNIQUE uk_asm_up_user (customer_id, user_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;
```

## Sample Data

`id=1, customer_id=1, user_id=20, current_framework=upper_secondary`

## Design Notes

LF chưa có nơi lưu tuỳ chọn theo người dùng; `saas_customer_settings` là cấu hình
của tenant, còn session mất khi đăng xuất. Bảng chỉ giữ một cột để không thành
kho cấu hình chung; tuỳ chọn khác của module cần database docs riêng.
