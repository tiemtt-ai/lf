# Table: core_assessment_answers

Version: 2.3

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-22

Document Path: database/assessment/core_assessment_answers.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D8, D9, 2026-11-27:
>   `answer_type` `structured`, cột `response_data`, điểm từng phần, giáo viên sửa
>   điểm câu gõ chữ, migration
>   `2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.
> * ADR-0036 D10.5, 2026-11-27: cột `checked_at` (kiểm tra từng câu khi Luyện
>   tập), migration `2026_11_27_000400_add_assessment_modes_frameworks_and_templates`.
> * ADR-0036 Amendment 1.3, D10.8–D10.9, 2026-11-28: cột `prepare_started_at`,
>   chỉ ghi âm một lần, migration
>   `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`.
> * ADR-0036 Amendment 1.26, D10.5.1, 2026-12-14: câu gõ chữ đã kiểm tra được
>   Chờ chấm hoặc Đã chấm (Kiểm tra câu Tự luận), migration
>   `2026_12_14_000100_allow_checked_text_answers_pending`.
> * 2026-12-22: giáo viên sửa điểm được câu Điền chỗ trống đã kiểm tra, migration
>   `2026_12_22_000100_widen_assessment_checked_and_keep_order_checks`.

## Purpose

Câu trả lời cho một câu của phiên bản đề trong một lần làm bài, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D10, D11.

## Relationships

`Attempt 1 → N Answers`; `Quiz Version Question 1 → N Answers`;
`Answer 1 → N Answer Files / Gradings`.

## Business Rules

* Answer, Attempt và Version Question cùng tenant; Version Question phải thuộc
  `quiz_version_id` của Attempt.
* Một Attempt có tối đa một Answer cho mỗi câu; lưu theo từng câu trong lúc làm
  (upsert), nên mở lại thì làm tiếp.
* Chỉ ghi khi Attempt `in_progress` và chưa quá `deadline_at` (cộng khoảng trễ
  mạng ngắn).
* `answer_type` theo dạng câu: `option` (single/multiple/true_false), `text`
  (short_answer, essay), `audio` (speaking), `structured` (Đúng / Sai nhiều ý và
  ba dạng mới, Amendment D8–D9).
* `selected_option_keys` là `key` trong `options_snapshot`; server bỏ key không
  tồn tại. `selected_options_snapshot` chép nhãn và nội dung đã chọn khi nộp.
* **Tự chấm khi nộp** từ `correct_answer_snapshot`:
  * `single_choice`, `true_false`: đúng khi chọn đúng một key đúng.
  * `multiple_choice`: đúng khi tập key chọn **bằng đúng** tập key đúng.
  * `short_answer`: đúng khi câu trả lời, sau khi bỏ khoảng trắng đầu cuối, gộp
    khoảng trắng thừa và không phân biệt hoa thường, bằng một đáp án chấp nhận.
  * Đúng thì `score = max_score`, sai hoặc bỏ trống thì `0`; không có điểm từng
    phần, trừ câu có `scoring_method` khác `all_or_nothing` (Amendment D8–D9).
    `grading_status = not_required`.
* Câu `essay`, `speaking`: `grading_status = pending` khi nộp (kể cả bỏ trống);
  điểm lấy từ grading hiện hành.
* Câu không trả lời vẫn có dòng khi nộp (`answer_type` theo dạng câu, nội dung
  rỗng) để thống kê và chấm thống nhất.
* `score` luôn trong `0..max_score`.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| attempt_id | BIGINT UNSIGNED NOT NULL | Lần làm bài. |
| quiz_version_question_id | BIGINT UNSIGNED NOT NULL | Câu đã đóng băng. |
| question_id | BIGINT UNSIGNED NOT NULL | Lineage tới câu nguồn. |
| answer_type | VARCHAR(20) NOT NULL | `option`, `text`, `audio`, `structured` (Amendment D8–D9). |
| selected_option_keys | JSON NULL | Key lựa chọn đã chọn. |
| selected_options_snapshot | JSON NULL | Nhãn và nội dung đã chọn. |
| answer_text | LONGTEXT NULL | Câu trả lời văn bản (làm sạch HTML nếu essay dùng editor). |
| score | DECIMAL(10,2) NULL | Điểm hiện hành. |
| max_score | DECIMAL(10,2) NOT NULL | `points` của câu trong phiên bản. |
| is_correct | BOOLEAN NULL | Đúng / sai với câu tự chấm. |
| grading_status | VARCHAR(20) NOT NULL DEFAULT 'not_required' | `not_required`, `pending`, `graded`. |
| feedback | TEXT NULL | Nhận xét hiện hành của giáo viên. |
| answered_at | TIMESTAMP NULL | Lần lưu gần nhất. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (answer_type IN ('option','text','audio'));
CHECK (grading_status IN ('not_required','pending','graded'));
CHECK (max_score >= 0);
CHECK (score IS NULL OR (score >= 0 AND score <= max_score));
```

## Indexes

```sql
INDEX (customer_id, attempt_id);
INDEX (customer_id, quiz_version_question_id);
INDEX (customer_id, question_id);
INDEX (customer_id, grading_status);
UNIQUE (customer_id, attempt_id, quiz_version_question_id);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (attempt_id, customer_id) REFERENCES core_assessment_attempts(id, customer_id);
FOREIGN KEY (quiz_version_question_id, customer_id) REFERENCES core_assessment_quiz_version_questions(id, customer_id);
FOREIGN KEY (question_id, customer_id) REFERENCES core_assessment_questions(id, customer_id);
```

## Amendment 2026-11-27 (D8–D9, Approved — Owner 2026-11-27) — bài làm của dạng mới, điểm từng phần

Đã triển khai 2026-11-27: migration
`2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D8, D9 (đợt 2).

### Cột

| Field | Type | Meaning |
|---|---|---|
| response_data | JSON NULL | Bài làm có cấu trúc, khi `answer_type = structured`. |

```sql
-- thay CHECK answer_type cũ
CHECK (answer_type IN ('option','text','audio','structured'));
CHECK (response_data IS NULL OR answer_type = 'structured');
```

| Dạng | `answer_type` | Bài làm |
|---|---|---|
| `true_false` (snapshot mới) | `structured` | `{"1":true,"2":false}` — key của ý → Đúng / Sai |
| `true_false` (snapshot cũ) | `option` | như cũ |
| `short_answer` kiểu chữ / số | `text` | `answer_text` như cũ |
| `fill_blank` | `structured` | `{"1":"Hà Nội","2":3}` — số ô → chữ đã gõ hoặc key lựa chọn |
| `matching` | `structured` | `{"1":3,"2":1}` — key vế trái → key vế phải |
| `ordering` | `structured` | `[3,1,2]` — key theo thứ tự học viên xếp |

Server bỏ key không có trong snapshot, ý / ô / vế chưa trả lời thì không có
trong bài làm, một vế phải chỉ được nối một lần (nối lần sau thay lần trước).

### Chấm khi nộp

Mỗi câu cho ra tỉ lệ `r` từ 0 đến 1; `score = round(r × max_score, 2)`;
`is_correct = (r = 1)`. Câu có `0 < score < max_score` là **đúng một phần**
(không cần cột; suy ra từ điểm).

"Phần" của từng dạng: ý (Đúng / Sai), lựa chọn đúng (trắc nghiệm nhiều đáp án),
ô (Điền chỗ trống), vế trái (Nối cặp), mục (Sắp xếp). Gọi `n` là số phần, `d` là
số phần làm đúng.

| `scoring_method` | `r` |
|---|---|
| `all_or_nothing` | 1 khi mọi phần đúng (trắc nghiệm nhiều đáp án: tập chọn bằng đúng tập đúng), ngược lại 0 — như hiện nay |
| `per_part` | `d / n` |
| `per_part`, trắc nghiệm nhiều đáp án | `max(0, đ/C − s/W)`: `đ` số lựa chọn đúng đã chọn, `C` số lựa chọn đúng, `s` số lựa chọn sai đã chọn, `W` số lựa chọn sai (W = 0 thì bỏ vế trừ) |
| `thpt_true_false` (4 ý) | `d` = 0, 1, 2, 3, 4 → 0; 0,1; 0,25; 0,5; 1 |

* **Phần đúng:** ý chọn đúng Đúng / Sai; ô gõ khớp một đáp án chấp nhận (so như
  Đáp án ngắn) hoặc ô chọn đúng lựa chọn; vế trái nối đúng vế phải; mục nằm đúng
  vị trí. Phần bỏ trống là sai.
* **Đáp án số:** câu trả lời đọc được thành số (dấu phẩy hoặc chấm thập phân,
  có thể có dấu âm, không dấu phân cách hàng nghìn) và `|số − đáp án| ≤
  tolerance` với một đáp án của snapshot; so bằng số thập phân chính xác, không
  dùng số thực. Không đọc được thành số thì sai.
* Không có điểm âm (D9); Đáp án số, trắc nghiệm một đáp án và câu cũ chấm như
  hiện nay.

### Giáo viên sửa điểm câu tự chấm (D8.5)

* Chỉ câu `short_answer` và `fill_blank` (dạng gõ chữ) của lượt đã nộp; các dạng
  chọn không sửa. Người sửa được là người được chấm lượt làm đó (ADR-0025 D11,
  ADR-0027).
* Sửa điểm ghi lịch sử ở [core_assessment_gradings](core_assessment_gradings.md)
  (Amendment D8–D9), chép `score`, `feedback` sang Answer, đặt
  `grading_status = graded`, `is_correct = (score = max_score)`, rồi tính lại
  tổng của Attempt như khi chấm tự luận.
* Lượt làm không quay lại `pending`; câu tự chấm chưa sửa vẫn `not_required`.

### Thống kê

Tỉ lệ của câu ở tab Thống kê: câu có `scoring_method` khác `all_or_nothing`
dùng điểm trung bình đạt được ÷ điểm tối đa; câu còn lại giữ tỉ lệ làm đúng
(D9).

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — kiểm tra từng câu khi Luyện tập

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D10.5 (đợt 3).

| Field | Type | Meaning |
|---|---|---|
| checked_at | TIMESTAMP NULL | Lúc học viên bấm "Kiểm tra" câu này (chỉ Luyện tập); NULL = chưa kiểm. |

```sql
CHECK (checked_at IS NULL OR (answered_at IS NOT NULL AND score IS NOT NULL AND grading_status = 'not_required'));
```

* Chỉ có ở lượt làm của phiên bản `practice`, với câu tự chấm (mọi dạng trừ
  `essay`, `speaking`). Bài tập và Đề thi không bao giờ có `checked_at`: đáp án
  không gửi trước khi lượt làm kết thúc (ADR-0025 D10).
* "Kiểm tra" chỉ bấm được khi câu đã có câu trả lời. Trong một transaction,
  service lưu câu trả lời đang có trên trang, chấm ngay như khi nộp (`score`,
  `is_correct`, cách tính điểm của phiên bản), đặt `checked_at`, rồi trả về cho
  riêng câu đó: đúng / sai / đúng một phần, từng phần đúng sai, đáp án và giải
  thích.
* **Câu đã kiểm thì khoá**: lưu câu trả lời mới cho câu đó bị từ chối; trang làm
  bài hiện kết quả thay cho ô trả lời. Muốn làm lại thì bắt đầu lượt mới (Luyện
  tập không giới hạn lượt).
* Nộp bài: câu đã kiểm giữ nguyên điểm, câu chưa kiểm chấm như hiện nay. Sửa
  điểm câu gõ chữ (Amendment D8–D9) vẫn áp dụng sau khi nộp.
* Đáp án và giải thích của câu chưa kiểm vẫn không gửi cho học viên trước khi nộp.

## Amendment 2026-12-14 (ADR-0036 Amendment 1.26, Approved — Owner 2026-12-14) — Kiểm tra câu Tự luận

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.26,
D10.5.1. Không thêm cột; thay ràng buộc `chk_asm_ans_checked`:

```sql
CHECK (checked_at IS NULL OR (answered_at IS NOT NULL AND (
    (grading_status = 'not_required' AND score IS NOT NULL)
    OR (answer_type = 'text' AND grading_status = 'pending' AND score IS NULL)
    OR (answer_type = 'text' AND grading_status = 'graded' AND score IS NOT NULL))));
```

* Câu `essay` của phiên bản `practice` có `checked_at`: "Kiểm tra" lưu bài viết,
  khoá câu (chữ và tệp đính kèm) và để `grading_status = pending`, `score` NULL.
  Hệ thống không chấm; giáo viên chấm sau khi nộp như mọi câu Tự luận, khi đó
  `grading_status = graded` và có `score`.
* `speaking` vẫn không có `checked_at` (`answer_type = audio`).
* Nhánh `graded` của `text` cũng giữ đúng câu `short_answer` đã kiểm tra mà giáo
  viên sửa điểm sau khi nộp (Amendment D8–D9), trước đây ràng buộc cũ chặn việc này.
* Nộp bài giữ câu đã kiểm tra; lượt còn câu Chờ chấm thì `submitted` / `pending`.
* Rollback: `down()` từ chối khi còn dòng đã kiểm tra mà không phải
  `not_required`, vì ràng buộc cũ không chứa được.

## Amendment 2026-12-22 (Approved — Owner 2026-12-22) — sửa điểm câu Điền chỗ trống đã kiểm tra

Sửa điểm câu gõ chữ (Amendment D8–D9) gồm cả `fill_blank`, nhưng câu này có
`answer_type = structured` nên ràng buộc 2026-12-14 chặn khi câu đã kiểm tra: lưu
điểm báo lỗi 500. Không thêm cột; thay ràng buộc `chk_asm_ans_checked`:

```sql
CHECK (checked_at IS NULL OR (answered_at IS NOT NULL AND (
    (grading_status = 'not_required' AND score IS NOT NULL)
    OR (answer_type = 'text' AND grading_status = 'pending' AND score IS NULL)
    OR (answer_type IN ('text','structured') AND grading_status = 'graded' AND score IS NOT NULL))));
```

* Dạng nào sửa điểm được vẫn do service quyết (`QuestionType::allowsScoreOverride()`):
  `short_answer`, `fill_blank`. Đúng / Sai, Nối cặp, Sắp xếp cũng `structured`
  nhưng không sửa điểm được.
* Rollback: `down()` từ chối khi còn câu `structured` đã kiểm tra ở `graded`.

## Amendment 2026-11-28 (D10.8–D10.9, Approved — Owner 2026-11-28) — ghi âm một lần, lúc bắt đầu chuẩn bị

Đã làm 2026-11-28: migration `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`,
kiểm trên MariaDB 11.4; test `AssessmentSpeakingOnceAndPrepareTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.3 (đợt 3B).

| Field | Type | Meaning |
|---|---|---|
| prepare_started_at | TIMESTAMP NULL | Lúc học viên bấm "Bắt đầu" ở câu Nói có thời gian chuẩn bị (giờ server); NULL = chưa bắt đầu. |

```sql
CHECK (prepare_started_at IS NULL OR answer_type = 'audio');
```

* **Bắt đầu chuẩn bị:** khi học viên bấm "Bắt đầu" (đã có quyền micro), trong
  một transaction khoá lượt làm `in_progress`, service tạo dòng câu trả lời của
  câu (`answer_type = audio`, `answered_at` NULL) nếu chưa có và đặt
  `prepare_started_at = now()` nếu còn NULL. Đã có thì giữ nguyên: tải lại trang
  không được chuẩn bị lại. Chỉ cho câu `speaking` có `prepare_seconds` trong
  snapshot.
* Dòng chưa có bản ghi vẫn là "chưa trả lời" (câu Nói tính là đã trả lời khi có
  tệp ở [core_assessment_answer_files](core_assessment_answer_files.md)); nộp bài
  chấm 0 như câu bỏ trống.
* Trang làm bài tính thời gian chuẩn bị còn lại =
  `prepare_seconds − (now − prepare_started_at)` theo giờ server.
* **Chỉ ghi âm một lần (D10.8):** khi phiên bản có `record_once = 1`, lưu bản ghi
  cho câu đã có `speaking_recording` bị từ chối (trừ khi gửi lại đúng tệp đó);
  tệp vừa tải lên bị xoá nếu không được dùng. Kiểm trong transaction khoá lượt
  làm, nên hai tab không lưu được hai bản.

## Sample Data

`id=3100, customer_id=1, attempt_id=3000, quiz_version_question_id=2600, question_id=100, answer_type=option, selected_option_keys=[1], selected_options_snapshot=[{"key":1,"label":"A","text":"..."}], score=2.50, max_score=2.50, is_correct=true, grading_status=not_required`

## Design Notes

So với ADR-0003: tham chiếu `quiz_version_question_id`; lựa chọn lưu theo `key`
của snapshot thay vì id option soạn thảo; bỏ `answer_json`, `metadata`. `score`
và `feedback` là bản sao của grading hiện hành để đọc nhanh; lịch sử ở
`core_assessment_gradings`.
