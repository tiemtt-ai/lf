# Table: core_assessment_quiz_version_stages

Version: 1.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-01

Document Path: database/assessment/core_assessment_quiz_version_stages.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.5, D5.9,
>   2026-11-28: cột `break_minutes` (giờ nghỉ sau chặng), migration
>   `2026_11_28_000400_add_assessment_stage_break_minutes`.
> * [ADR-0038](../../adr/ADR-0038-Assessment-Speaking-Interview-Stage.md) D1, 2026-11-28: chặng
>   Nói hẹn giờ, cột `stage_mode`, `interview_due_days`, migration
>   `2026_11_28_000500_create_assessment_interview_stage`.

## Purpose

Chặng đã đóng băng trong phiên bản của Bài thi tổ hợp
([ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D5.6, đợt 5).
Lượt làm tổ hợp đọc thứ tự, giờ và điểm từ đây.

## Relationships

`Quiz Version (composite) 1 → N Version Stages`; `Version Stage 1 → N Version
Stage Items`; `Version Stage 1 → N Attempt Stages`.

## Business Rules

* Cùng tenant với phiên bản. Bất biến sau khi tạo, như phiên bản.
* Tạo trong transaction xuất bản, chép từ
  [core_assessment_quiz_stages](core_assessment_quiz_stages.md); `stage_no` liên
  tục từ 1 theo `sort_order`.
* `max_points` = `converted_points` nếu có; ngược lại `total_points` của phiên
  bản đề thành phần (chặng cố định). Tổng `max_points` là `total_points` của
  phiên bản tổ hợp. `duration_minutes` của phiên bản tổ hợp là tổng
  `duration_minutes` các chặng `timed` cộng giờ nghỉ giữa chúng (Amendment D5.9,
  ADR-0038).

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_version_id | BIGINT UNSIGNED NOT NULL | Phiên bản tổ hợp. |
| stage_no | SMALLINT UNSIGNED NOT NULL | Thứ tự chặng, từ 1. |
| title | VARCHAR(255) NOT NULL | Tên chặng. |
| duration_minutes | SMALLINT UNSIGNED NOT NULL | Giờ của chặng. |
| choose_count | TINYINT UNSIGNED NULL | K của chặng tự chọn; NULL = cố định. |
| converted_points | DECIMAL(8,2) NULL | Điểm quy đổi; NULL = điểm gốc. |
| max_points | DECIMAL(10,2) NOT NULL | Điểm tối đa chặng tính vào tổng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Không đổi sau tạo. |

## Constraints

```sql
CHECK chk_asm_qvs_no (stage_no >= 1);
CHECK chk_asm_qvs_duration (duration_minutes BETWEEN 1 AND 600);
CHECK chk_asm_qvs_choose (choose_count IS NULL OR choose_count BETWEEN 1 AND 9);
CHECK chk_asm_qvs_points (converted_points IS NULL OR converted_points > 0);
CHECK chk_asm_qvs_elective_points (choose_count IS NULL OR converted_points IS NOT NULL);
CHECK chk_asm_qvs_max (max_points >= 0);
```

## Indexes

```sql
UNIQUE uk_asm_qvs_tenant (id, customer_id);
UNIQUE uk_asm_qvs_no (customer_id, quiz_version_id, stage_no);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_qvs_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_qvs_version (quiz_version_id, customer_id) REFERENCES core_assessment_quiz_versions(id, customer_id);
```

## Amendment 2026-11-28 (ADR-0036 Amendment 1.5, D5.9, Approved — Owner 2026-11-28, Đã làm 2026-11-28) — giờ nghỉ

| Field | Type | Meaning |
|---|---|---|
| break_minutes | SMALLINT UNSIGNED NOT NULL DEFAULT 0 | Giờ nghỉ sau chặng này, chép từ chặng nháp; chặng cuối luôn 0. |

```sql
CHECK chk_asm_qvs_break (break_minutes BETWEEN 0 AND 60);
```

* Đặt sau cột `duration_minutes`. Phiên bản có sẵn nhận 0, không đổi gì với lượt
  làm cũ.
* `duration_minutes` của phiên bản tổ hợp = tổng `duration_minutes` + tổng
  `break_minutes` các chặng (thay quy tắc "tổng `duration_minutes`" ở Business
  Rules); đây là hạn của lượt làm tổ hợp.

## Amendment 2026-11-28 (ADR-0038 D1, Approved — Owner 2026-11-28) — chặng Nói hẹn giờ

| Field | Type | Meaning |
|---|---|---|
| stage_mode | VARCHAR(20) NOT NULL DEFAULT 'timed' | `timed` = chặng làm liền (như hiện nay); `interview` = chặng Nói hẹn giờ. |
| interview_due_days | TINYINT UNSIGNED NULL | Hạn thi Nói, số ngày tính từ lúc bắt đầu bài thi; chỉ có ở chặng `interview`. |

```sql
CHECK chk_asm_qvs_mode (stage_mode IN ('timed','interview'));
CHECK chk_asm_qvs_interview ((stage_mode = 'interview') = (interview_due_days IS NOT NULL));
CHECK chk_asm_qvs_due_days (interview_due_days IS NULL OR interview_due_days BETWEEN 1 AND 60);
CHECK chk_asm_qvs_interview_shape (stage_mode = 'timed' OR (choose_count IS NULL AND break_minutes = 0 AND duration_minutes <= 120));
```

* Đặt sau cột `break_minutes`. Dòng có sẵn nhận `timed`. Xuất bản chép từ chặng nháp.
* Chặng `interview`: `duration_minutes` là thời lượng mỗi buổi hỏi (1–120, mặc
  định 15), không tính vào thời gian của bài thi; đúng một đề thành phần, đề chỉ
  có câu Nói; không tự chọn, không giờ nghỉ.
* `duration_minutes` của phiên bản tổ hợp (`core_assessment_quiz_versions`) chỉ
  cộng các chặng `timed` và giờ nghỉ giữa chúng.

## Amendment 2026-12-08 (ADR-0036 Amendment 1.20, D5.11–D5.13, Approved — Owner 2026-12-08) — cách tính điểm chặng, điểm liệt

Đã làm 2026-12-08: migration `2026_12_08_000100_add_assessment_composite_scoring`, kiểm trên MariaDB 11.4.

| Field | Type | Meaning |
|---|---|---|
| score_method | VARCHAR(20) NOT NULL DEFAULT 'raw' | Cách tính điểm chặng: `raw` điểm gốc, `proportional` quy đổi tỉ lệ (`converted_points`), `table` theo bảng (`score_table`). |
| score_table | JSON NULL | Bảng quy đổi, chỉ khi `table`: `[{"from":0,"score":0},{"from":30,"score":7},{"from":39,"score":9}]`. |
| eliminatory_score | DECIMAL(10,2) NULL | Điểm liệt: điểm chặng ≤ giá trị này là liệt; NULL = không có. |

```sql
CHECK chk_asm_qvs_score_method (score_method IN ('raw','proportional','table'));
CHECK chk_asm_qvs_method_points ((score_method = 'proportional') = (converted_points IS NOT NULL));
CHECK chk_asm_qvs_method_table ((score_method = 'table') = (score_table IS NOT NULL));
CHECK chk_asm_qvs_elective_method (choose_count IS NULL OR score_method <> 'raw');
CHECK chk_asm_qvs_eliminatory (eliminatory_score IS NULL OR eliminatory_score >= 0);
```

* Đặt sau cột `converted_points`. Dòng có sẵn: có `converted_points` thì `proportional`, còn lại `raw`.
  `chk_asm_qvs_elective_method` thay `chk_asm_qvs_elective_points`.
* `score_table` (kiểm ở ứng dụng, cột JSON tự có `json_valid`): 2–201 dòng; dòng đầu `from = 0`;
  `from` tăng dần; `score` không giảm, ≥ 0, tối đa hai chữ số thập phân. Tra: dòng có `from` lớn nhất
  ≤ điểm gốc.
* `eliminatory_score` < điểm tối đa của chặng (kiểm ở ứng dụng).
* Xuất bản chép từ chặng nháp. Chặng `table`: các đề thành phần (phiên bản hiện hành) phải cùng
  `total_points`, và `from` của dòng cuối ≤ điểm tối đa gốc (chặng Tự chọn: K × `total_points`).
* `max_points` = `converted_points` (`proportional`), `score` của dòng cuối (`table`), hoặc
  `total_points` của đề thành phần (`raw`; thay quy tắc ở Business Rules).
* Phiên bản có sẵn không đổi kết quả: `raw` / `proportional` tính như trước.

## Sample Data

`id=4200, customer_id=1, quiz_version_id=2600, stage_no=1, title=Tư duy định lượng, duration_minutes=75, choose_count=NULL, converted_points=50.00, max_points=50.00`

## Design Notes

* Bảng thay vì JSON trong phiên bản vì lượt làm cần khoá ngoại tới chặng
  ([core_assessment_attempt_stages](core_assessment_attempt_stages.md)).
