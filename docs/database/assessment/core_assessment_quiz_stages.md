# Table: core_assessment_quiz_stages

Version: 1.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-01

Document Path: database/assessment/core_assessment_quiz_stages.md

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

Chặng của bản nháp một Bài thi tổ hợp theo
[ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D5 (đợt 5). Mỗi
chặng có giờ riêng và một đề (chặng cố định) hoặc N đề để chọn K (chặng tự chọn).
Bài thi tổ hợp là một đề có `quiz_kind = composite`
([core_assessment_quizzes](core_assessment_quizzes.md) Amendment D5); bảng này
thay phần và câu của bản nháp đề đơn.

## Relationships

`Quiz (composite) 1 → N Stages`; `Stage 1 → N Stage Items`
([core_assessment_quiz_stage_items](core_assessment_quiz_stage_items.md)).

## Business Rules

* Chặng và đề cùng tenant; đề có `quiz_kind = composite`, kiểm ở ứng dụng.
* Cấu trúc soạn thảo, sửa được. Xuất bản chép sang
  [core_assessment_quiz_version_stages](core_assessment_quiz_version_stages.md).
* Thứ tự làm là `sort_order` (duy nhất trong đề). Tối đa 10 chặng.
* `duration_minutes` là đồng hồ của chặng (D5.1): thời lượng của đề thành phần
  không dùng.
* `choose_count` NULL: chặng cố định, đúng một đề. `choose_count = K`: chặng tự
  chọn, có N đề với 2 ≤ N ≤ 10 và 1 ≤ K < N; thí sinh chọn K đề khi bắt đầu
  chặng (D5.4). N và K kiểm khi lưu và khi xuất bản.
* `converted_points`: số điểm quy đổi của chặng (D5.5), điểm chặng = điểm gốc ÷
  điểm tối đa gốc × `converted_points`. NULL: tính điểm gốc. Chặng tự chọn bắt
  buộc có điểm quy đổi (Owner xác nhận 2026-11-27).
* Xoá chặng xoá các đề trong chặng (bản nháp), không ảnh hưởng phiên bản đã xuất
  bản.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_id | BIGINT UNSIGNED NOT NULL | Bài thi tổ hợp. |
| title | VARCHAR(255) NOT NULL | Tên chặng, ví dụ "Tư duy định lượng". |
| sort_order | SMALLINT UNSIGNED NOT NULL | Thứ tự chặng, từ 1. |
| duration_minutes | SMALLINT UNSIGNED NOT NULL | Giờ của chặng. |
| choose_count | TINYINT UNSIGNED NULL | K của chặng tự chọn; NULL = chặng cố định. |
| converted_points | DECIMAL(8,2) NULL | Điểm quy đổi; NULL = điểm gốc. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK chk_asm_qs_order (sort_order >= 1);
CHECK chk_asm_qs_duration (duration_minutes BETWEEN 1 AND 600);
CHECK chk_asm_qs_choose (choose_count IS NULL OR choose_count BETWEEN 1 AND 9);
CHECK chk_asm_qs_points (converted_points IS NULL OR converted_points > 0);
CHECK chk_asm_qs_elective_points (choose_count IS NULL OR converted_points IS NOT NULL);
```

## Indexes

```sql
UNIQUE uk_asm_qs_tenant (id, customer_id);
UNIQUE uk_asm_qs_order (customer_id, quiz_id, sort_order);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_qs_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_qs_quiz (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id) ON DELETE CASCADE;
```

## Amendment 2026-11-28 (ADR-0036 Amendment 1.5, D5.9, Approved — Owner 2026-11-28, Đã làm 2026-11-28) — giờ nghỉ

| Field | Type | Meaning |
|---|---|---|
| break_minutes | SMALLINT UNSIGNED NOT NULL DEFAULT 0 | Giờ nghỉ sau chặng này, phút; 0 = không nghỉ. |

```sql
CHECK chk_asm_qs_break (break_minutes BETWEEN 0 AND 60);
```

* Đặt sau cột `duration_minutes`. Dòng có sẵn nhận 0.
* Chặng cuối không có giờ nghỉ: màn soạn không hiện giờ nghỉ của chặng cuối, và
  khi xuất bản chặng cuối chép 0 (thứ tự chặng đổi được nên ô vẫn nhập được và
  không chặn ở đây).

## Amendment 2026-11-28 (ADR-0038 D1, Approved — Owner 2026-11-28) — chặng Nói hẹn giờ

| Field | Type | Meaning |
|---|---|---|
| stage_mode | VARCHAR(20) NOT NULL DEFAULT 'timed' | `timed` = chặng làm liền (như hiện nay); `interview` = chặng Nói hẹn giờ. |
| interview_due_days | TINYINT UNSIGNED NULL | Hạn thi Nói, số ngày tính từ lúc bắt đầu bài thi; chỉ có ở chặng `interview`. |

```sql
CHECK chk_asm_qs_mode (stage_mode IN ('timed','interview'));
CHECK chk_asm_qs_interview ((stage_mode = 'interview') = (interview_due_days IS NOT NULL));
CHECK chk_asm_qs_due_days (interview_due_days IS NULL OR interview_due_days BETWEEN 1 AND 60);
CHECK chk_asm_qs_interview_shape (stage_mode = 'timed' OR (choose_count IS NULL AND break_minutes = 0 AND duration_minutes <= 120));
```

* Đặt sau cột `break_minutes`. Dòng có sẵn nhận `timed`.
* Chặng `interview`: `duration_minutes` là thời lượng mỗi buổi hỏi (1–120, mặc
  định 15), không tính vào thời gian của bài thi; đúng một đề thành phần, đề chỉ
  có câu Nói; không tự chọn, không giờ nghỉ.
* Mỗi bài thi tối đa một chặng `interview`, đứng cuối (`sort_order` lớn nhất), và
  ít nhất một chặng `timed`: kiểm ở ứng dụng khi lưu chặng và khi xuất bản.

## Amendment 2026-12-08 (ADR-0036 Amendment 1.20, D5.11–D5.13, Approved — Owner 2026-12-08) — cách tính điểm chặng, điểm liệt

Đã làm 2026-12-08: migration `2026_12_08_000100_add_assessment_composite_scoring`, kiểm trên MariaDB 11.4.

| Field | Type | Meaning |
|---|---|---|
| score_method | VARCHAR(20) NOT NULL DEFAULT 'raw' | Cách tính điểm chặng: `raw` điểm gốc, `proportional` quy đổi tỉ lệ (`converted_points`), `table` theo bảng (`score_table`). |
| score_table | JSON NULL | Bảng quy đổi, chỉ khi `table`: `[{"from":0,"score":0},{"from":30,"score":7},{"from":39,"score":9}]`. |
| eliminatory_score | DECIMAL(10,2) NULL | Điểm liệt: điểm chặng ≤ giá trị này là liệt; NULL = không có. |

```sql
CHECK chk_asm_qs_score_method (score_method IN ('raw','proportional','table'));
CHECK chk_asm_qs_method_points ((score_method = 'proportional') = (converted_points IS NOT NULL));
CHECK chk_asm_qs_method_table ((score_method = 'table') = (score_table IS NOT NULL));
CHECK chk_asm_qs_elective_method (choose_count IS NULL OR score_method <> 'raw');
CHECK chk_asm_qs_eliminatory (eliminatory_score IS NULL OR eliminatory_score >= 0);
```

* Đặt sau cột `converted_points`. Dòng có sẵn: có `converted_points` thì `proportional`, còn lại `raw`.
  `chk_asm_qs_elective_method` thay `chk_asm_qs_elective_points`.
* `score_table` (kiểm ở ứng dụng, cột JSON tự có `json_valid`): 2–201 dòng; dòng đầu `from = 0`;
  `from` tăng dần; `score` không giảm, ≥ 0, tối đa hai chữ số thập phân. Tra: dòng có `from` lớn nhất
  ≤ điểm gốc.
* `eliminatory_score` < điểm tối đa của chặng (kiểm ở ứng dụng).
* Kiểm khi lưu chặng; với `raw` thì Điểm liệt kiểm khi xuất bản (lúc đó mới biết điểm tối đa gốc).

## Sample Data

`id=4000, customer_id=1, quiz_id=2100, title=Tư duy định lượng, sort_order=1, duration_minutes=75, choose_count=NULL, converted_points=50.00`
`id=4002, customer_id=1, quiz_id=2100, title=Khoa học, sort_order=3, duration_minutes=60, choose_count=3, converted_points=50.00`

## Design Notes

* Đổi thứ tự chặng đi qua giá trị tạm như phần của đề đơn, để không vướng
  `uk_asm_qs_order`.
