# MIỀN NGHIỆP VỤ NOTIFICATION

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-28

Document Path: database/notification/README.md

> Migration `2026_11_28_000300_create_notification_inbox_and_assignment_notify` (2026-11-28,
> [ADR-0037](../../adr/ADR-0037-Notifications.md)), kiểm trên MariaDB 11.4: CHECK, migrate,
> rollback, migrate lại; `schema:drift` khớp.

> **[ADR-0037](../../adr/ADR-0037-Notifications.md) (Approved — Owner 2026-11-28):**
> chưa có migration.

Miền Notification giữ hộp thư thông báo trong web của người dùng tenant: thông
báo nào gửi tới ai, đã đọc chưa. Miền khác (Kiểm tra trước tiên) quyết định khi
nào gửi và gửi cho ai; miền này chỉ lưu, đếm chưa đọc, hiện và dọn.

---

## Tổng quan Miền nghiệp vụ

- **Trách nhiệm nghiệp vụ:** Lưu thông báo gửi tới từng người, trạng thái đã
  đọc, chống gửi trùng, dọn thông báo cũ.
- **Phạm vi:** Kênh web (chuông). Email và cài đặt nhận thông báo làm sau
  (ADR-0037 D7).
- **Sở hữu:** Hộp thư thông báo.
- **Không sở hữu:** Lượt giao, ghi danh, lượt làm (Assessment) hay bất cứ trạng
  thái nghiệp vụ nào mà thông báo nhắc tới. Thông báo không cấp quyền.
- **Miền nghiệp vụ liên quan:** Assessment (nhắc Lượt giao), User, Tenant.

---

## Bảng

| Bảng | Mô tả |
|------|------|
| [notification_inbox](notification_inbox.md) | Mỗi dòng là một thông báo gửi tới một người |

Cột hỗ trợ ở miền khác: `open_notified_at`, `due_notified_at` của
[core_assessment_quiz_assignments](../assessment/core_assessment_quiz_assignments.md)
(Amendment ADR-0037 D4).
