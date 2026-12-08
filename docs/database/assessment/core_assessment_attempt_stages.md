# Table: core_assessment_attempt_stages

Version: 1.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-02

Document Path: database/assessment/core_assessment_attempt_stages.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.5, D5.9,
>   2026-11-28: giờ nghỉ giữa chặng, migration
>   `2026_11_28_000400_add_assessment_stage_break_minutes`. Bảng này không đổi cột.
> * [ADR-0038](../../adr/ADR-0038-Assessment-Speaking-Interview-Stage.md) D3–D5, 2026-11-28:
>   chặng Nói hẹn giờ, cột `interview_due_at`, lý do kết thúc `examiner`, `absent`,
>   migration `2026_11_28_000500_create_assessment_interview_stage`.

## Purpose

Từng chặng trong một lượt làm Bài thi tổ hợp
([ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D5.2–D5.5,
đợt 5): giờ bắt đầu và hết của chặng, chặng đã xong chưa, điểm chặng. Câu trả lời
nằm trong lượt làm con của từng đề thành phần
([core_assessment_attempts](core_assessment_attempts.md) Amendment D5).

## Relationships

`Attempt (composite) 1 → N Attempt Stages`; `Version Stage 1 → N Attempt Stages`;
`Attempt Stage 1 → N Attempts (con)`.

## Business Rules

* Cùng tenant với lượt làm tổ hợp. Lượt làm tổ hợp là lượt làm của phiên bản
  `composite`; mọi chặng của phiên bản có một dòng, tạo cùng lúc với lượt làm:
  chặng 1 `in_progress`, các chặng sau `pending`.
* **Đồng hồ liên tục (D5.2, D5.3).** Chặng bắt đầu khi chặng trước kết thúc:
  `started_at` = `submitted_at` của chặng trước cộng giờ nghỉ (Amendment D5.9;
  chặng 1: `started_at` của lượt làm), `deadline_at = started_at +
  duration_minutes`. Chặng Nói hẹn giờ nằm ngoài chuỗi này (Amendment
  ADR-0038). Nộp sớm thì chặng sau (hoặc giờ nghỉ) bắt đầu ngay; giờ thừa không
  cộng dồn. Hết giờ thì chặng kết thúc ở `deadline_at` (`submit_reason =
  timeout`) và chặng sau bắt đầu ở đúng lúc đó cộng giờ nghỉ, dù thí sinh có
  mặt hay không. Server tính dồn khi thí sinh quay lại hoặc khi
  `assessment:close-overdue` quét, trong transaction khoá lượt làm tổ hợp.
* Chặng đã `submitted` không mở lại, trừ Hẹn lại chặng Nói (Amendment ADR-0038).
  Thí sinh chỉ làm chặng `in_progress`.
* **Lượt làm con.** Chặng cố định: lượt làm con của đề thành phần tạo khi chặng
  bắt đầu. Chặng tự chọn: thí sinh chọn K đề trong chặng đang `in_progress`, tạo
  K lượt làm con cùng lúc; chọn rồi không đổi. Mọi lượt làm con có
  `deadline_at` = `deadline_at` của chặng; chặng kết thúc thì lượt làm con còn
  dở được nộp với cùng `submit_reason`.
* **Vắng mặt.** Chặng cố định trôi qua: lượt làm con không có câu trả lời, 0
  điểm. Chặng tự chọn chưa chọn khi hết giờ: không có lượt làm con, `score = 0`.
  Quay lại giữa chặng tự chọn vẫn chọn được và làm phần giờ còn lại.
* **Điểm (D5.5).** Khi mọi lượt làm con của chặng đã chấm xong: `raw_score` và
  `raw_max_score` là tổng `score` và `max_score` của lượt làm con; `score` =
  `raw_score / raw_max_score × converted_points` khi chặng có điểm quy đổi
  (0 khi `raw_max_score = 0`), ngược lại `raw_score`. `max_score` chép từ
  `max_points` của chặng phiên bản. Chấm lại lượt làm con tính lại chặng và lượt
  làm tổ hợp.
* Allowed `status`: `pending`, `in_progress`, `submitted`. Allowed
  `submit_reason`: `student`, `timeout`, `enrollment_cancelled`, `examiner`,
  `absent` (hai giá trị này từ Amendment ADR-0038), `registration_cancelled`
  (Amendment 2026-12-02).

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| attempt_id | BIGINT UNSIGNED NOT NULL | Lượt làm tổ hợp. |
| version_stage_id | BIGINT UNSIGNED NOT NULL | Chặng của phiên bản. |
| stage_no | SMALLINT UNSIGNED NOT NULL | Thứ tự chặng (chép từ chặng phiên bản). |
| status | VARCHAR(20) NOT NULL DEFAULT 'pending' | Trạng thái chặng. |
| started_at | TIMESTAMP NULL | Lúc chặng bắt đầu. |
| deadline_at | TIMESTAMP NULL | Lúc chặng hết giờ. |
| submitted_at | TIMESTAMP NULL | Lúc chặng kết thúc. |
| submit_reason | VARCHAR(30) NULL | Lý do kết thúc. |
| raw_score | DECIMAL(10,2) NULL | Tổng điểm gốc các lượt làm con. |
| raw_max_score | DECIMAL(10,2) NULL | Tổng điểm tối đa gốc các lượt làm con. |
| score | DECIMAL(10,2) NULL | Điểm chặng tính vào tổng; NULL khi chưa chấm xong. |
| max_score | DECIMAL(10,2) NOT NULL | Điểm tối đa chặng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK chk_asm_ats_no (stage_no >= 1);
CHECK chk_asm_ats_status (status IN ('pending','in_progress','submitted'));
CHECK chk_asm_ats_started ((status = 'pending') = (started_at IS NULL));
CHECK chk_asm_ats_deadline ((started_at IS NULL) = (deadline_at IS NULL));
CHECK chk_asm_ats_submitted ((status = 'submitted') = (submitted_at IS NOT NULL));
CHECK chk_asm_ats_reason (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled'));
CHECK chk_asm_ats_scores (max_score >= 0 AND (score IS NULL OR score >= 0) AND (raw_score IS NULL OR raw_score >= 0) AND (raw_max_score IS NULL OR raw_max_score >= 0));
```

## Indexes

```sql
UNIQUE uk_asm_ats_tenant (id, customer_id);
UNIQUE uk_asm_ats_no (customer_id, attempt_id, stage_no);
INDEX idx_asm_ats_due (customer_id, status, deadline_at);
INDEX idx_asm_ats_version_stage (customer_id, version_stage_id);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_ats_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_ats_attempt (attempt_id, customer_id) REFERENCES core_assessment_attempts(id, customer_id);
FOREIGN KEY fk_asm_ats_version_stage (version_stage_id, customer_id) REFERENCES core_assessment_quiz_version_stages(id, customer_id);
```

## Amendment 2026-11-28 (ADR-0036 Amendment 1.5, D5.9, Approved — Owner 2026-11-28, Đã làm 2026-11-28) — giờ nghỉ

Không thêm cột. Thay quy tắc "Đồng hồ liên tục":

* Chặng sau bắt đầu ở `submitted_at` của chặng trước cộng `break_minutes` của
  chặng phiên bản trước (0 thì như cũ). Trong khoảng đó chặng sau vẫn `pending`:
  thí sinh đang nghỉ.
* "Vào chặng sau" trong giờ nghỉ: chặng sau bắt đầu ở lúc bấm (`started_at`
  sớm hơn giờ hết nghỉ).
* Server tính dồn như cũ: thí sinh vắng qua giờ nghỉ thì `started_at` là giờ hết
  nghỉ; vắng qua cả chặng thì chặng đóng `timeout` ở `deadline_at`.
* Vì vậy `started_at` của chặng sau luôn nằm trong [`submitted_at` của chặng
  trước, `submitted_at` + `break_minutes`]; kiểm ở ứng dụng.

## Amendment 2026-11-28 (ADR-0038 D3–D5, Approved — Owner 2026-11-28) — chặng Nói hẹn giờ

| Field | Type | Meaning |
|---|---|---|
| interview_due_at | TIMESTAMP NULL | Hạn thi Nói của chặng `interview`; NULL ở chặng làm liền. |

Thay CHECK `chk_asm_ats_reason`:

```sql
CHECK chk_asm_ats_reason (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled','examiner','absent'));
INDEX idx_asm_ats_interview_due (customer_id, status, interview_due_at);
```

* Đặt sau cột `deadline_at`. Dòng có sẵn nhận NULL.
* Tạo lượt làm: chặng của phiên bản có `stage_mode = interview` nhận
  `interview_due_at = started_at của lượt làm + interview_due_days` và ở `pending`.
  Chuỗi đồng hồ liên tục (D5.3, D5.9) bỏ qua chặng này: chặng làm liền cuối kết
  thúc thì lượt làm tổ hợp `submitted` / `pending` nếu chặng Nói chưa xong.
* Giám khảo **Bắt đầu hỏi**: chặng `in_progress`, `started_at` = lúc bấm,
  `deadline_at` = `started_at` + `duration_minutes` của chặng (chỉ để thoả
  `chk_asm_ats_deadline`; `assessment:close-overdue` bỏ qua chặng `interview`).
  **Hoàn tất**: `submitted`, `submit_reason = examiner`. **Vắng**: `submitted`,
  `submit_reason = absent`, `score = 0`: chỉ ghi được khi chưa Bắt đầu hỏi, nên
  không có lượt làm con; `started_at = deadline_at = submitted_at` = lúc ghi.
* Quá `interview_due_at` mà chặng `pending` không có lịch `booked`:
  `close-overdue` đóng `timeout`, `score = 0` (cùng cách ghi giờ như Vắng).
* **Hẹn lại** (quản trị, chặng `absent` / `timeout`): `status = pending`, xoá
  `started_at`, `deadline_at`, `submitted_at`, `submit_reason`, điểm;
  `interview_due_at` = lúc hẹn lại + `interview_due_days`. Chặng `absent` /
  `timeout` không có lượt làm con nên không có gì phải bỏ.
* **Huỷ Enrollment** (ADR-0038 D5.4): chặng Nói chưa `submitted` đóng
  `enrollment_cancelled` (đang hỏi thì nộp lượt làm con), lịch `booked` huỷ cùng
  lý do. **Huỷ ghi danh / huỷ Lượt giao**: cả bài thi kết thúc với
  `registration_cancelled` (Amendment 2026-12-02 bên dưới), lịch huỷ với
  `enrollment_cancelled`. Việc đóng chạy sau khi lệnh huỷ commit. Ghi danh đã huỷ
  không đặt ca và không Hẹn lại được.
* Lịch đặt: [core_assessment_interview_bookings](core_assessment_interview_bookings.md).

## Amendment 2026-12-02 (ADR-0036 Amendment 1.13, D4.15, Approved — Owner 2026-12-02, Đã làm 2026-12-02) — dừng khi huỷ ghi danh / lượt giao

Không đổi cột; mở rộng `chk_asm_ats_reason`:

```sql
CHECK chk_asm_ats_reason (submit_reason IS NULL
    OR submit_reason IN ('student','timeout','enrollment_cancelled','examiner','absent','registration_cancelled'));
```

* Ghi danh của lượt làm tổ hợp chuyển `cancelled`: sau khi lệnh huỷ commit, các
  chặng được bắt kịp đồng hồ, rồi chặng đang chạy kết thúc lúc đóng cùng lượt làm
  con đang mở, chặng chưa bắt đầu kết thúc không làm (0 điểm), mọi chặng ghi
  `submit_reason = registration_cancelled`; lượt làm tổ hợp kết thúc cùng lý do.
* Chặng Nói hẹn giờ chưa xong đóng cùng lý do `registration_cancelled` (thay
  `enrollment_cancelled` dùng từ 2026-12-01 cho trường hợp này); lịch `booked` huỷ
  với `cancel_reason = enrollment_cancelled` như ADR-0038 D5.4.

## Amendment 2026-12-08 (ADR-0036 Amendment 1.20, D5.11–D5.13, Approved — Owner 2026-12-08) — chặng bị liệt

Đã làm 2026-12-08: migration `2026_12_08_000100_add_assessment_composite_scoring`, kiểm trên MariaDB 11.4.

| Field | Type | Meaning |
|---|---|---|
| is_eliminated | TINYINT(1) NULL | 1 = chặng bị liệt; 0 = không; NULL khi `score` NULL hoặc chặng phiên bản không có `eliminatory_score`. |

* Đặt sau cột `max_score`. Dòng có sẵn nhận NULL.
* `score` tính theo `score_method` của chặng phiên bản (`table`: tra `score_table` bằng `raw_score`).
  `is_eliminated` ghi cùng lúc với `score`, cùng lúc tính lại tổng (chấm lại, sửa đáp án).
* Lượt làm tổ hợp `passed` (D5.13): chặng nào `is_eliminated = 1` thì 0; có chặng đặt Điểm liệt thì
  luôn xét đạt kể cả khi `pass_score_percentage` NULL. Khoá học đọc cột này để xét Đạt (ADR-0032).

```sql
CHECK chk_asm_ats_eliminated (is_eliminated IS NULL OR is_eliminated IN (0,1));
```

## Sample Data

`id=4400, customer_id=1, attempt_id=9000, version_stage_id=4200, stage_no=1, status=submitted, started_at=2026-12-05 01:00:00, deadline_at=2026-12-05 02:15:00, submitted_at=2026-12-05 02:05:00, submit_reason=student, raw_score=38.00, raw_max_score=50.00, score=38.00, max_score=50.00`
`id=4401, customer_id=1, attempt_id=9000, version_stage_id=4201, stage_no=2, status=in_progress, started_at=2026-12-05 02:05:00, deadline_at=2026-12-05 03:05:00`

## Design Notes

* `idx_asm_ats_due` cho tác vụ đóng chặng quá giờ.
* Không lưu lựa chọn của chặng tự chọn ở bảng riêng: lựa chọn là các lượt làm
  con của chặng.
