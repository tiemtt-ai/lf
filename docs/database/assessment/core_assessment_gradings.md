# Table: core_assessment_gradings

Version: 2.4

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-01

Document Path: database/assessment/core_assessment_gradings.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D8.5, 2026-11-27:
>   giáo viên sửa điểm câu tự chấm dạng gõ chữ, có lịch sử. Không đổi cột.
> * ADR-0036 Amendment 1.8, D9.6, 2026-11-30: loại `key_correction`, cột
>   `correction_id` (điểm đổi do sửa đáp án), migration
>   `2026_11_30_000100_create_assessment_version_question_corrections`.

## Purpose

Lịch sử chấm tay theo từng câu trả lời, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D11. Mỗi lần
chấm hoặc chấm lại là một dòng. Cột `rubric_result` theo
[ADR-0026](../../adr/ADR-0026-Assessment-Rubric.md) D5, migration
`2026_11_06_000400_create_assessment_rubric_tables`.

## Relationships

`Attempt 1 → N Gradings`; `Answer 1 → N Gradings`; `User 1 → N Gradings`.

## Business Rules

* Grading, Attempt, Answer cùng tenant; Answer thuộc Attempt.
* Giáo viên chấm câu `essay`, `speaking` của Attempt đã nộp ghi
  `grading_type = teacher`. Câu `essay` / `speaking` bỏ trống được ghi
  `system_auto`, điểm 0, không có người chấm, ngay khi nộp (ADR-0025 D11,
  2026-11-07). Câu tự chấm lưu điểm thẳng trên Answer, không tạo grading.
* Người chấm được: `customer_admin`; người tạo đề; người đã cấp ghi danh của
  Attempt (khi `source = granted`); giáo viên được giao chấm đề
  ([core_assessment_grader_scopes](core_assessment_grader_scopes.md), ADR-0027).
  Một bài chỉ một giáo viên giữ tại một thời điểm
  ([core_assessment_grading_assignments](core_assessment_grading_assignments.md)).
  Kiểm ở server.
* `0 ≤ score ≤ answers.max_score`, kiểm ở server.
* Ghi một grading mới trong transaction: đặt grading cũ của Answer
  `is_current = false`, thêm dòng mới `is_current = true`, chép `score`,
  `feedback` sang Answer (`grading_status = graded`), tính lại tổng của Attempt
  (xem `core_assessment_attempts`). Không update / delete dòng cũ.
* Một Answer có tối đa một grading hiện hành.
* Câu có `quiz_version_questions.rubric_snapshot`: `rubric_result` bắt buộc, đủ
  mọi `key` của snapshot, mỗi điểm `0 ≤ score ≤ max_points` của tiêu chí; `score`
  = round(tổng điểm tiêu chí ÷ `total_points` × `answers.max_score`, 2). Câu
  không có snapshot: `rubric_result` NULL. Kiểm ở server.
* Không có AI chấm. Phân công chấm theo ADR-0027, ở các bảng trên; bảng này không
  có cột phân công.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| attempt_id | BIGINT UNSIGNED NOT NULL | Lần làm bài. |
| answer_id | BIGINT UNSIGNED NOT NULL | Câu trả lời được chấm. |
| grader_user_id | BIGINT UNSIGNED NULL | Người chấm; NULL cho `system_auto`. |
| grading_type | VARCHAR(20) NOT NULL | `teacher`, `system_auto`, `key_correction` (Amendment D9.6). |
| score | DECIMAL(10,2) NOT NULL | Điểm. |
| feedback | TEXT NULL | Nhận xét. |
| rubric_result | JSON NULL | Điểm từng tiêu chí: `[{"key":1,"score":10}]`. |
| is_current | BOOLEAN NOT NULL DEFAULT true | Grading hiện hành của Answer. |
| graded_at | TIMESTAMP NOT NULL | Thời điểm chấm. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |
| current_flag | TINYINT STORED GENERATED | `1` khi `is_current`, ngược lại NULL. |

## Constraints

```sql
CHECK (grading_type IN ('teacher','system_auto'));
CHECK ((grading_type = 'teacher') = (grader_user_id IS NOT NULL));
CHECK (score >= 0);
```

Cột JSON trên MariaDB tự có `CHECK (json_valid(rubric_result))`; nội dung
(đủ `key`, điểm trong khoảng) do service kiểm.

## Indexes

```sql
INDEX (customer_id, attempt_id);
INDEX (customer_id, grader_user_id);
UNIQUE (customer_id, answer_id, current_flag);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (attempt_id, customer_id) REFERENCES core_assessment_attempts(id, customer_id);
FOREIGN KEY (answer_id, customer_id) REFERENCES core_assessment_answers(id, customer_id);
FOREIGN KEY (grader_user_id) REFERENCES users(id);
```

## Amendment 2026-11-27 (D8–D9, Approved — Owner 2026-11-27) — sửa điểm câu tự chấm

Đã triển khai 2026-11-27: migration
`2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.

Không đổi cột. Thay dòng "Câu tự chấm lưu điểm thẳng trên Answer, không tạo
grading" ở Business Rules:

* Câu tự chấm vẫn lưu điểm thẳng trên Answer khi nộp, không tạo grading.
* Câu `short_answer`, `fill_blank` được giáo viên sửa điểm (D8.5). **Lần sửa đầu**
  ghi hai dòng trong cùng transaction: một dòng `system_auto` giữ điểm máy chấm
  (`grader_user_id` NULL, `graded_at` = lúc nộp, `is_current = false`) và một
  dòng `teacher` với điểm mới (`is_current = true`). Các lần sau chỉ thêm dòng
  `teacher` như chấm lại. Nhờ vậy lịch sử luôn bắt đầu bằng điểm máy chấm.
* Không có `rubric_result` (câu tự chấm không gắn rubric).
* Dạng chọn (trắc nghiệm, Đúng / Sai, Nối cặp, Sắp xếp) không có grading.
* Câu tự chấm được sửa không tạo phân công chấm (ADR-0027) và không làm lượt
  làm chờ chấm.

Sample:
`id=3410, customer_id=1, attempt_id=3002, answer_id=3305, grader_user_id=NULL, grading_type=system_auto, score=0.00, is_current=false`
`id=3411, customer_id=1, attempt_id=3002, answer_id=3305, grader_user_id=20, grading_type=teacher, score=1.00, feedback=Viết "Ha Noi" không dấu vẫn chấp nhận., is_current=true`

## Amendment 2026-11-30 (D9.6, Approved — Owner 2026-11-30, Đã làm 2026-11-30) — điểm đổi do sửa đáp án

Theo [core_assessment_version_question_corrections](core_assessment_version_question_corrections.md).
Kiểm trên MariaDB 11.4: dữ liệu `teacher` / `system_auto` cũ qua ba CHECK mới;
`key_correction` thiếu `correction_id` hoặc thiếu người sửa bị từ chối.

Cột mới:

| Field | Type | Meaning |
|---|---|---|
| correction_id | BIGINT UNSIGNED NULL | Bản sửa đáp án sinh ra dòng này; chỉ có ở `key_correction`. |

`grading_type` nhận thêm `key_correction`; `grader_user_id` của dòng đó là người
sửa đáp án.

```sql
-- thay chk_asm_grd_type
CHECK chk_asm_grd_type (grading_type IN ('teacher','system_auto','key_correction'));
-- thay chk_asm_grd_grader
CHECK chk_asm_grd_grader ((grading_type = 'system_auto') = (grader_user_id IS NULL));
CHECK chk_asm_grd_correction ((grading_type = 'key_correction') = (correction_id IS NOT NULL));

INDEX (customer_id, correction_id);
FOREIGN KEY (correction_id, customer_id) REFERENCES core_assessment_version_question_corrections(id, customer_id);
```

Quy tắc thêm:

* Chấm lại do sửa đáp án ghi cho mỗi câu trả lời đổi điểm, trong một
  transaction: nếu câu trả lời chưa có dòng nào thì thêm trước một dòng
  `system_auto` giữ điểm máy chấm lúc nộp (`is_current = false`, như D8.5); rồi
  một dòng `key_correction` với điểm mới, `is_current = true`,
  `feedback` NULL, `rubric_result` NULL. Dòng hiện hành cũ chuyển
  `is_current = false`.
* Câu trả lời đang có dòng hiện hành loại `teacher` không nhận dòng
  `key_correction` (D9.6.6).
* Sau `key_correction`, người chấm vẫn sửa điểm tay được ở các dạng D8.5 cho
  phép; dòng `teacher` mới thành hiện hành.
* Dòng `key_correction` áp cho mọi dạng câu tự chấm, gồm cả dạng chọn (thay câu
  "Dạng chọn … không có grading" của Amendment 2026-11-27 trong riêng trường hợp
  này).
* Dữ liệu cũ thoả cả ba CHECK mới: `teacher` có người chấm, `system_auto` không
  có, `correction_id` NULL.

## Sample Data

`id=3400, customer_id=1, attempt_id=3000, answer_id=3101, grader_user_id=20, grading_type=teacher, score=8.00, feedback=Bố cục tốt, sai chính tả 3 chỗ., is_current=false`
`id=3401, customer_id=1, attempt_id=3000, answer_id=3101, grader_user_id=20, grading_type=teacher, score=8.50, feedback=Chấm lại sau khi học viên phản hồi., is_current=true`

## Design Notes

So với ADR-0003: bỏ `grading_assignment_id`, `rubric_id`, `rubric_snapshot`,
`confidence_score`, `ai_suggestion`, `final_decision`, `score_percentage`,
`metadata` vì phân công chấm và AI hoãn (ADR-0025), còn rubric đã chụp ở phiên
bản đề nên chỉ cần `rubric_result` (ADR-0026 D4–D5). Khi làm phân công chấm hay
AI, thêm cột bằng migration mới và giữ quy tắc AI chỉ đề xuất của ADR-0003.
`answer_id` bắt buộc vì chấm theo từng câu; "bảng lịch sử, một dòng hiện hành"
thay cho chấm lại ghi đè của question_bank.

Sample có rubric:
`id=3402, customer_id=1, attempt_id=3001, answer_id=3201, grader_user_id=20, grading_type=teacher, score=8.00, rubric_result=[{"key":1,"score":10},{"key":2,"score":10},{"key":3,"score":20}]`
(40/50 điểm tiêu chí, câu 10 điểm trong đề → 8,00).
