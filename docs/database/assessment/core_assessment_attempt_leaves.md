# Table: core_assessment_attempt_leaves

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-27

Document Path: database/assessment/core_assessment_attempt_leaves.md

Đã làm 2026-11-27: migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`,
kiểm trên MariaDB 11.4; test `AssessmentShuffleAndLeavesTest`.

## Purpose

Các lần học viên rời trang làm bài khi đang làm Đề thi, để giáo viên xem xét
([ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.2,
D10.7, đợt 3A). Đây là dấu hiệu, không phải biện pháp chặn.

## Relationships

`Attempt 1 → N Leaves`.

## Business Rules

* Dòng và lượt làm cùng tenant.
* Chỉ ghi khi lượt làm `in_progress` và phiên bản nó khoá có
  `assessment_type = exam` (gồm lượt làm con của Bài thi tổ hợp và hoạt động
  Quiz của khoá học). Bài tập, Luyện tập không ghi dòng nào.
* **Rời:** trang làm bài báo khi bị ẩn hoặc cửa sổ mất tiêu điểm sang ứng dụng
  khác (không tính khi tiêu điểm vào khung nhúng của chính trang, như video).
  Server tạo dòng `left_at = now()`, `returned_at` NULL. Trang tự chuyển (nộp
  bài, Nộp chặng, về trang bài thi tổ hợp) không báo.
* **Quay lại:** trang báo khi hiện lại hoặc có lại tiêu điểm, và khi mở lại
  trang làm bài của lượt làm còn dòng đang mở (đóng hoặc tải lại trang). Server
  đặt `returned_at = now()`. Lần rời dưới 2 giây bị xoá, không tính.
* Mỗi lượt làm có nhiều nhất một dòng đang mở (`returned_at` NULL): báo rời khi
  đã có dòng mở thì bỏ qua. Lượt làm kết thúc (nộp, hết giờ, đóng do huỷ
  Enrollment) thì dòng đang mở nhận `returned_at = submitted_at` trong cùng
  transaction.
* Tối đa 100 dòng mỗi lượt làm; quá thì không ghi thêm.
* Giờ theo server; trình duyệt không gửi thời điểm.
* Học viên thấy số lần đã rời trong hộp nhắc khi quay lại. Giáo viên có quyền
  chấm lượt làm thấy số lần, tổng thời gian và từng dòng ở trang chấm; trang bài
  thi tổ hợp cộng các lượt làm con.
* Dòng là bằng chứng của lượt làm: không sửa tay, không xoá khi lượt làm đã kết
  thúc.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| attempt_id | BIGINT UNSIGNED NOT NULL | Lượt làm. |
| left_at | TIMESTAMP NOT NULL | Lúc rời trang (giờ server). |
| returned_at | TIMESTAMP NULL | Lúc quay lại, hoặc lúc lượt làm kết thúc; NULL = đang rời. |
| open_flag | TINYINT UNSIGNED GENERATED ALWAYS AS (IF(returned_at IS NULL, 1, NULL)) STORED | Chỉ để chặn hai dòng đang mở. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (returned_at IS NULL OR returned_at >= left_at);
```

Giới hạn 100 dòng và "chỉ Đề thi" không viết được bằng CHECK; service kiểm khi
khoá lượt làm (`SELECT … FOR UPDATE` trên `core_assessment_attempts`).

## Indexes

```sql
UNIQUE uk_asm_alv_open (customer_id, attempt_id, open_flag);
INDEX idx_asm_alv_attempt (customer_id, attempt_id, left_at);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (attempt_id, customer_id) REFERENCES core_assessment_attempts(id, customer_id);
```

## Sample Data

`id=1, customer_id=1, attempt_id=3100, left_at=2026-12-01 09:14:05, returned_at=2026-12-01 09:14:47`

## Design Notes

Bảng riêng thay vì đếm trong `attempts.metadata`: cần từng lần để giáo viên xem,
khoá "một dòng đang mở" và giới hạn số dòng. Không có cài đặt bật / tắt theo đề
(Owner 2026-11-27: chỉ Đề thi, luôn ghi). Không tự nộp khi rời quá số lần
(Owner chọn "ghi lại và nhắc").
