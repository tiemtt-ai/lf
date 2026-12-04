# Table: core_assessment_quiz_registrations

Version: 1.4

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-04

Document Path: database/assessment/core_assessment_quiz_registrations.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D3, 2026-11-27:
>   phiên bản có thể không giới hạn số lượt. Không đổi cột.
> * ADR-0036 D4, 2026-11-27: nguồn `assigned`, cột `assignment_id` tham chiếu
>   [lượt giao](core_assessment_quiz_assignments.md), khoá "một ghi danh `active`"
>   tính riêng theo lượt giao, migration
>   `2026_11_27_000500_create_assessment_quiz_assignments`.
> * ADR-0036 Amendment 1.7, D4.9–D4.10, 2026-11-30: tự đăng ký một đề một lần; Đề
>   thi không vừa Mở đăng ký vừa được giao. Không đổi cột.
> * ADR-0036 Amendment 1.15, D4.16, 2026-12-02: Cho làm lại — cột `extra_attempts`
>   và `personal_due_at`, migration
>   `2026_12_02_000300_add_retake_to_assessment_quiz_registrations`.

> **Liên quan — ADR-0036 D5 (đợt 5, Approved — Owner 2026-11-27):** ghi danh vào
> Bài thi tổ hợp như một đề; `attempts_used` chỉ đếm lượt làm tổ hợp, không đếm
> lượt làm con của đề thành phần. Không đổi schema.

## Purpose

Ghi danh một học viên vào một đề: nguồn quyền làm bài khi đề là sản phẩm riêng,
theo [ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D7, D8.
Trang "Đề thi của tôi" đọc từ bảng này.

## Relationships

`Quiz 1 → N Registrations`; `Student 1 → N Registrations`;
`Registration 1 → N Attempts`.

## Business Rules

* Registration, Quiz, học viên và người cấp phải cùng tenant. Học viên phải có
  vai trò `student` (kiểm ở ứng dụng).
* Allowed `source`: `self_registered` (học viên tự đăng ký miễn phí khi đề
  `registration_open`), `granted` (admin hoặc giáo viên cấp), `assigned` (ghi
  danh của lượt giao, Amendment D4). `purchase` và nguồn từ khoá học thêm sau.
* `granted_by` có giá trị khi và chỉ khi `source = granted`.
* Chỉ ghi danh vào đề có `current_version_id`. Giáo viên chỉ cấp đề do mình tạo;
  admin cấp mọi đề.
* Mỗi học viên có tối đa một ghi danh `active` cho mỗi đề (tính riêng theo lượt
  giao, Amendment D4).
* Số lượt: mỗi ghi danh có `max_attempts` của phiên bản hiện hành tại lúc bắt
  đầu lần làm bài. Bắt đầu lần làm bài khoá dòng ghi danh, kiểm tra
  `attempts_used < max_attempts` (bỏ qua khi `max_attempts` NULL, Amendment
  D3–D11), tăng `attempts_used`, cùng một transaction.
  Dùng hết lượt (và không còn lần làm bài `in_progress`) thì chuyển `exhausted`.
  Xuất bản phiên bản mới cũng kiểm lại: ghi danh `active` đã dùng đủ
  `max_attempts` mới (và không có lần làm `in_progress`) chuyển `exhausted` ngay,
  để học viên được cấp hoặc giao lại (ADR-0025 Amendment 1.3; tự đăng ký chỉ một
  lần, Amendment 2026-11-30). Lưu trữ đề
  không đổi trạng thái ghi danh; khôi phục thì làm tiếp.
* Huỷ đặt `status = cancelled`, `cancelled_at`, `cancelled_by`; chặn bắt đầu lần
  làm bài mới; lần làm bài đã nộp giữ nguyên, lần đang làm dừng ngay
  (`registration_cancelled`, ADR-0036 Amendment 1.13 D4.15), chặng Nói hẹn giờ chưa
  xong đóng và lịch đặt bị huỷ (ADR-0038 D5.4). Không xoá cứng ghi danh.
* Allowed `status`: `active`, `exhausted`, `cancelled`.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_id | BIGINT UNSIGNED NOT NULL | Đề được ghi danh. |
| student_id | BIGINT UNSIGNED NOT NULL | Học viên. |
| source | VARCHAR(30) NOT NULL | Nguồn ghi danh. |
| granted_by | BIGINT UNSIGNED NULL | Người cấp khi `source = granted`. |
| status | VARCHAR(20) NOT NULL DEFAULT 'active' | Trạng thái. |
| attempts_used | INT UNSIGNED NOT NULL DEFAULT 0 | Số lần làm bài đã bắt đầu. |
| registered_at | TIMESTAMP NOT NULL | Thời điểm ghi danh. |
| cancelled_at | TIMESTAMP NULL | Thời điểm huỷ. |
| cancelled_by | BIGINT UNSIGNED NULL | Người huỷ. |
| note | VARCHAR(500) NULL | Ghi chú nội bộ của người cấp. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |
| active_flag | TINYINT STORED GENERATED | `1` khi `status = 'active'`, ngược lại NULL; chỉ để làm khoá duy nhất. |

## Constraints

```sql
CHECK (source IN ('self_registered','granted'));
CHECK ((source = 'granted') = (granted_by IS NOT NULL));
CHECK (status IN ('active','exhausted','cancelled'));
CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL));
```

## Indexes

```sql
INDEX (customer_id, quiz_id, status);
INDEX (customer_id, student_id, status);
INDEX (customer_id, granted_by);
UNIQUE (customer_id, quiz_id, student_id, active_flag);
UNIQUE (id, customer_id);
```

`active_flag` theo cùng mẫu `media_file_shares`: MariaDB không có unique index
một phần, NULL không xung đột, nên có nhiều ghi danh cũ và tối đa một ghi danh
`active`.

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id);
FOREIGN KEY (student_id) REFERENCES users(id);
FOREIGN KEY (granted_by) REFERENCES users(id);
FOREIGN KEY (cancelled_by) REFERENCES users(id);
```

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — số lượt không giới hạn

Không đổi cột. Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D3 (đợt 3), `max_attempts` của phiên bản có thể NULL
(mặc định của Luyện tập):

* Bắt đầu lượt làm khi phiên bản hiện hành có `max_attempts` NULL thì bỏ bước
  kiểm `attempts_used < max_attempts`; vẫn khoá dòng ghi danh và tăng
  `attempts_used` trong cùng transaction.
* Ghi danh không chuyển `exhausted` khi phiên bản hiện hành không giới hạn. Xuất
  bản lại từ không giới hạn sang có số lượt thì áp quy tắc kiểm lại hiện có.
* Luyện tập cũng đi qua ghi danh (tự đăng ký đề *Mở đăng ký* hoặc được cấp); D3
  "học viên tự làm" nghĩa là không cần Lượt giao (đợt 4), không bỏ ghi danh.

## Amendment 2026-11-27 (D4, Approved — Owner 2026-11-27) — ghi danh của lượt giao

Đã làm 2026-11-27: migration `2026_11_27_000500_create_assessment_quiz_assignments`,
kiểm trên MariaDB 11.4; test `AssessmentAssignmentTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D4 (đợt 4) và
bảng mới [core_assessment_quiz_assignments](core_assessment_quiz_assignments.md):

* Thêm nguồn `assigned`: ghi danh của một học viên trong một lượt giao.
  `assignment_id` có giá trị khi và chỉ khi `source = assigned`; `granted_by`
  NULL (người giao ở lượt giao). Học viên, lượt giao, đề cùng tenant;
  `quiz_id` bằng `quiz_id` của lượt giao (kiểm ở ứng dụng).
* `granted` giữ cho dòng cũ; từ đợt 4 "Cấp cho học viên" tạo lượt giao chọn tay,
  ứng dụng không tạo `granted` mới. Không backfill.
* **Một ghi danh `active` cho mỗi đề, tính riêng theo lượt giao:** tối đa một
  ghi danh `active` không qua lượt giao (tự đăng ký hoặc `granted` cũ) và tối đa
  một ghi danh `active` cho mỗi lượt giao. Giao một học viên đã có ghi danh
  `active` (hoặc `exhausted`, ADR-0036 Amendment 1.19) của chính lượt giao đó thì
  bỏ qua người đó.
* **Phiên bản và số lượt.** Ghi danh `assigned` dùng phiên bản chốt của lượt
  giao (`quiz_version_id`), không dùng `current_version_id` của đề: lượt làm
  khoá phiên bản đó, `max_attempts` đọc từ phiên bản đó. Xuất bản phiên bản mới
  chỉ kiểm lại `exhausted` cho ghi danh không qua lượt giao.
* **Bắt đầu lượt làm** của ghi danh `assigned` kiểm thêm, sau khi khoá dòng ghi
  danh: lượt giao `active`; `now >= opens_at`; Đề thi thì `now < due_at` (khi có
  `due_at`); Bài tập khoá khi hết hạn thì `now < due_at`; lượt giao theo lớp thì
  học viên còn là thành viên `active` của lớp.
* Huỷ lượt giao huỷ mọi ghi danh `active` của nó (luật huỷ hiện có).
* Ghi danh tạo muộn cho học viên vào lớp sau khi giao: xem Business Rules của
  lượt giao.

Cột mới, ràng buộc và chỉ mục:

| Field | Type | Meaning |
|---|---|---|
| assignment_id | BIGINT UNSIGNED NULL | Lượt giao khi `source = assigned`. |
| assignment_key | BIGINT UNSIGNED STORED GENERATED | `COALESCE(assignment_id, 0)`; chỉ để làm khoá duy nhất. |

```sql
-- thay chk_asm_reg_source
CHECK chk_asm_reg_source (source IN ('self_registered','granted','assigned'));
CHECK chk_asm_reg_assigned ((source = 'assigned') = (assignment_id IS NOT NULL));

-- thay uk_asm_reg_active (customer_id, quiz_id, student_id, active_flag)
UNIQUE uk_asm_reg_active (customer_id, quiz_id, student_id, assignment_key, active_flag);
INDEX idx_asm_reg_assignment (customer_id, assignment_id, status);

FOREIGN KEY fk_asm_reg_assignment (assignment_id, customer_id)
    REFERENCES core_assessment_quiz_assignments(id, customer_id);
```

`assignment_key` dùng 0 thay NULL vì NULL không xung đột trong khoá duy nhất,
sẽ để lọt hai ghi danh `active` không qua lượt giao. Rollback chỉ chạy được khi
chưa có dòng `assigned`.

## Amendment 2026-11-30 (D4.9–D4.10, Approved — Owner 2026-11-30, Đã làm 2026-11-30) — tự đăng ký một lần

Không đổi cột, khoá hay CHECK. Quy tắc ứng dụng, thay câu "hết lượt thì đăng ký
lại" của ADR-0025 D8:

* **Tự đăng ký một lần (D4.9).** Mỗi học viên có tối đa một ghi danh
  `source = self_registered` cho mỗi đề, ở mọi trạng thái. Đã có một ghi danh
  như vậy (`exhausted` hoặc `cancelled`) thì `AssessmentLearnerService::register()`
  từ chối; ghi danh `active` không qua lượt giao vẫn được trả lại như trước.
  Khoá duy nhất `uk_asm_reg_active` không đổi: quy tắc này kiểm ở ứng dụng, dưới
  khoá dòng đề.
* **Lượt mới** đến từ một lượt giao (`source = assigned`): mỗi lượt giao là một
  ghi danh mới với đủ `max_attempts` của phiên bản nó chốt.
* **Đề thi (D4.10).** Đề có phiên bản hiện hành ở chế độ `exam`: đang
  `registration_open` thì không tạo lượt giao; có lượt giao `active` chưa qua
  `due_at` (hoặc `due_at` NULL), hoặc có chuỗi giao lặp `active`
  ([core_assessment_assignment_series](core_assessment_assignment_series.md),
  từ 2026-12-02), thì không bật `registration_open`. Dòng có từ
  trước ở cả hai trạng thái giữ nguyên.
* Ghi danh có trước ngày này giữ nguyên, kể cả học viên có nhiều ghi danh
  `self_registered` của một đề.

## Amendment 2026-12-02 (ADR-0036 Amendment 1.15 D4.16, Approved — Owner 2026-12-02) — Cho làm lại

Người giao (hoặc quản trị) bấm **Cho làm lại** cho một học viên trên trang lượt
giao khi học viên hết lượt hoặc lượt giao đã đóng với họ:

* **Số lượt.** Số lượt được làm là `max_attempts + extra_attempts` (bỏ qua khi
  `max_attempts` NULL). Cho làm lại tăng `extra_attempts` vừa đủ để còn đúng một
  lượt; ghi danh `exhausted` trở lại `active` (khoá `uk_asm_reg_active` không đổi:
  mỗi lượt giao chỉ có một ghi danh của mỗi học viên). Hết lượt cộng thêm thì
  chuyển `exhausted` như luật cũ.
* **Hạn riêng.** Lượt giao có `due_at` thì Cho làm lại đặt `personal_due_at` (sau
  thời điểm hiện tại). Với học viên đó, hạn của lượt giao là thời điểm muộn hơn
  giữa `due_at` và `personal_due_at`: dùng ở bước kiểm bắt đầu lượt làm, ở
  `deadline_at` của Bài tập khoá khi hết hạn và ở "Nộp muộn". Lượt giao không có
  `due_at` thì `personal_due_at` để NULL.
* Học viên của lớp chưa có ghi danh (chưa mở trang) thì ghi danh `assigned` được
  tạo cùng lúc. Ghi danh `cancelled` không cho làm lại.
* Ghi danh có trước ngày này có `extra_attempts = 0`, `personal_due_at` NULL.

| Field | Type | Meaning |
|---|---|---|
| extra_attempts | SMALLINT UNSIGNED NOT NULL DEFAULT 0 | Số lượt cộng thêm (Cho làm lại). |
| personal_due_at | TIMESTAMP NULL | Hạn riêng của học viên trong lượt giao. |

```sql
CHECK chk_asm_reg_personal_due (personal_due_at IS NULL OR assignment_id IS NOT NULL);
```

Không thêm chỉ mục. Rollback xoá hai cột và CHECK; lượt cộng thêm và hạn riêng
đã cấp mất theo.

## Sample Data

`id=2700, customer_id=1, quiz_id=2000, student_id=100, source=self_registered, granted_by=NULL, status=active, attempts_used=1`
`id=2701, customer_id=1, quiz_id=2000, student_id=101, source=granted, granted_by=20, status=exhausted, attempts_used=2`
`id=2702, customer_id=1, quiz_id=2000, student_id=101, source=assigned, assignment_id=3100, granted_by=NULL, status=active, attempts_used=0` (D4)

## Design Notes

Không phải Course Enrollment. Khi đề hoặc gói đề được bán hay gắn vào khoá học,
nguồn mới được thêm vào `source` hoặc lần làm bài dùng `enrollment_id`; luồng
thanh toán dùng chung với khoá học, không lưu trong bảng này.
