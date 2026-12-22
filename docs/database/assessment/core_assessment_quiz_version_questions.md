# Table: core_assessment_quiz_version_questions

Version: 1.4

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-16

Document Path: database/assessment/core_assessment_quiz_version_questions.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment và Business Rules bên dưới:
>
> * [ADR-0027](../../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) D5,
>   2026-11-07: `question_snapshot` mang `allow_file_answer`. Không đổi cột.
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D7, 2026-11-27:
>   snapshot mang định dạng và ảnh lựa chọn. Không đổi cột.
> * ADR-0036 D8, D9, 2026-11-27: ba dạng câu mới, cột `scoring_method`, migration
>   `2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.
> * ADR-0036 D10, 2026-11-27: `question_snapshot` mang lời thoại, giới hạn độ dài
>   tự luận và thời gian ghi âm. Không đổi cột.
> * ADR-0036 Amendment 1.3, D10.9, 2026-11-28: `question_snapshot` của câu Nói mang
>   `prepare_seconds`. Không đổi cột.
> * [ADR-0042](../../adr/ADR-0042-Assessment-Question-Variants.md) D8, 2026-12-16: cột `variant_slot` (vị trí của câu tương đương). Migration
>   `2026_12_16_000100_add_assessment_question_variants`; ràng buộc đã thử trên MariaDB 11.4.

## Purpose

Câu hỏi đã đóng băng trong một phiên bản đề: thứ tự, điểm, nội dung, lựa chọn
và đáp án tại lúc xuất bản, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D6. Đây là
nguồn duy nhất để hiển thị đề cho học viên, chấm và xem lại bài. Cột
`rubric_snapshot` theo [ADR-0026](../../adr/ADR-0026-Assessment-Rubric.md) D4
(Approved 2026-11-06).

## Relationships

`Quiz Version 1 → N Version Questions`; `Question 1 → N Version Questions`
(lineage); `Version Question 1 → N Answers`.

## Business Rules

* Version Question và Quiz Version phải cùng tenant.
* Bất biến sau khi tạo; chỉ tạo trong transaction xuất bản.
* `sort_order` là thứ tự toàn đề, duy nhất trong version; `section_key` trỏ tới
  phần trong `quiz_versions.sections_snapshot`.
* `question_id` và `passage_id` chỉ là lineage để thống kê; không đọc lại nguồn
  soạn thảo để hiển thị hay chấm.
* `options_snapshot` gửi cho học viên được; `correct_answer_snapshot` và
  `explanation` trong `question_snapshot` **không bao giờ** gửi cho học viên
  trước khi lần làm bài kết thúc, sau đó chỉ theo `show_result_mode`.
* `requires_manual_grading = true` khi `question_type` là `essay` hoặc
  `speaking`.
* Thứ tự lựa chọn hiển thị theo `options_snapshot`. Từ ADR-0036 Amendment 1.2
  (D10.6), phiên bản bật `shuffle_options` thì mỗi lượt làm trộn lựa chọn của câu
  một / nhiều đáp án và từng ô chọn của Điền chỗ trống, trừ câu có `keep_option_order: true` trong
  `question_snapshot`; thứ tự lưu ở `core_assessment_attempts.paper_order`.
* `question_snapshot` có khoá `allow_file_answer` (ADR-0027 D5, true / false) khi
  xuất bản: true chỉ với câu `essay` bật "Cho nộp tệp". Snapshot cũ không có khoá
  coi là false.
* `rubric_snapshot` chụp rubric của câu nguồn trong transaction xuất bản (kể cả
  rubric đã lưu trữ); NULL khi câu không gắn rubric. Chỉ có ở câu chấm tay.
  `key` của tiêu chí là thứ tự 1..n trong snapshot. Gửi cho học viên được
  (không chứa đáp án).

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_version_id | BIGINT UNSIGNED NOT NULL | Phiên bản đề. |
| question_id | BIGINT UNSIGNED NOT NULL | Lineage tới câu hỏi nguồn. |
| passage_id | BIGINT UNSIGNED NULL | Lineage tới ngữ liệu; khoá trong `passages_snapshot`. |
| section_key | INT UNSIGNED NOT NULL | Phần chứa câu. |
| sort_order | INT UNSIGNED NOT NULL | Thứ tự trong đề. |
| question_type | VARCHAR(30) NOT NULL | Dạng câu tại lúc xuất bản. |
| skill_type | VARCHAR(50) NULL | Kỹ năng tại lúc xuất bản. |
| points | DECIMAL(8,2) NOT NULL | Điểm tối đa của câu. |
| requires_manual_grading | BOOLEAN NOT NULL DEFAULT false | Câu cần giáo viên chấm. |
| question_snapshot | JSON NOT NULL | `{"title":...,"prompt":...,"explanation":...,"reference_answer":...,"media":[{"media_file_id":..,"media_role":..,"sort_order":..}]}`; `sort_order` có từ 2026-11-28 (ADR-0036 D7.11). |
| options_snapshot | JSON NULL | `[{"key":1,"label":"A","text":"..."}]`; NULL với essay/speaking/short_answer. |
| rubric_snapshot | JSON NULL | `{"rubric_id":4000,"title":"...","total_points":50,"items":[{"key":1,"title":"Nội dung","description":"...","max_points":12}]}`. |
| correct_answer_snapshot | JSON NULL | Lựa chọn: `{"option_keys":[1]}`; short_answer: `{"accepted":["seoul"]}`; NULL với essay/speaking. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật (không đổi sau tạo). |

## Constraints

```sql
CHECK (question_type IN ('single_choice','multiple_choice','true_false','short_answer','essay','speaking'));
CHECK (points >= 0);
CHECK (requires_manual_grading = (question_type IN ('essay','speaking')));
CHECK (rubric_snapshot IS NULL OR requires_manual_grading = 1);
```

## Indexes

```sql
INDEX (customer_id, quiz_version_id);
INDEX (customer_id, question_id);
INDEX (customer_id, passage_id);
UNIQUE (customer_id, quiz_version_id, sort_order);
UNIQUE (customer_id, quiz_version_id, question_id);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (quiz_version_id, customer_id) REFERENCES core_assessment_quiz_versions(id, customer_id);
FOREIGN KEY (question_id, customer_id) REFERENCES core_assessment_questions(id, customer_id);
FOREIGN KEY (passage_id, customer_id) REFERENCES core_assessment_passages(id, customer_id);
```

Khoá ngoại tới câu hỏi và ngữ liệu nguồn hợp lệ vì nguồn chỉ được lưu trữ, không
xoá cứng, khi đã nằm trong một phiên bản (ADR-0025 D9).

## Amendment 2026-11-27 (D7, Approved — Owner 2026-11-27) — snapshot có định dạng và ảnh lựa chọn

Không đổi cột. Khi xuất bản:

* `question_snapshot` thêm `content_format` (`plain` / `markup`); `media` giữ
  mọi ảnh đề bài theo `sort_order` (tối đa 5).
* Mỗi phần tử `options_snapshot` có ảnh thì thêm
  `"media": {"media_file_id": 7003, "media_role": "option_image"}`.
* Phiên bản giữ usage riêng cho ảnh lựa chọn như cho ảnh đề bài
  (`owner_type = assessment_quiz_version`, `usage_type = image`).
* Snapshot cũ không có các khoá này: coi là `plain`, lựa chọn không ảnh.

## Amendment 2026-11-27 (D8–D9, Approved — Owner 2026-11-27) — dạng câu mới và cách tính điểm

Đã triển khai 2026-11-27: migration
`2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D8, D9 (đợt 2).

### Cột

| Field | Type | Meaning |
|---|---|---|
| scoring_method | VARCHAR(30) NOT NULL DEFAULT 'all_or_nothing' | Cách tính điểm chụp từ câu khi xuất bản (D9). |

```sql
-- thay CHECK question_type cũ
CHECK (question_type IN ('single_choice','multiple_choice','true_false','short_answer',
                         'fill_blank','matching','ordering','essay','speaking'));
CHECK (scoring_method IN ('all_or_nothing','per_part','thpt_true_false'));
CHECK (scoring_method = 'all_or_nothing'
       OR question_type IN ('multiple_choice','true_false','fill_blank','matching','ordering'));
CHECK (scoring_method <> 'thpt_true_false' OR question_type = 'true_false');
```

Dòng đã có nhận `all_or_nothing`, đúng cách chúng đã được chấm. Bài đã làm
không bị tính lại (D9).

### Snapshot theo dạng câu

`key` luôn là số thứ tự trong snapshot, không phải id dòng soạn thảo.

| Dạng | `options_snapshot` | `correct_answer_snapshot` |
|---|---|---|
| `true_false` (mới) | `[{"key":1,"label":"a","text":"..."}]` — ý; một ý không chữ thì `text` = `""` | `{"statements":{"1":true,"2":false}}` |
| `short_answer` kiểu số | NULL | `{"numbers":["2.5"],"tolerance":"0.05"}` (`tolerance` NULL khi không có) |
| `fill_blank` | `{"blanks":[{"no":1,"kind":"input"},{"no":2,"kind":"select","choices":[{"key":1,"text":"..."}]}]}` | `{"blanks":{"1":{"accepted":["Hà Nội"]},"2":{"key":2}}}` |
| `matching` | `{"left":[{"key":1,"text":"..."}],"right":[{"key":1,"label":"A","text":"..."}]}` | `{"pairs":{"1":3,"2":1}}` |
| `ordering` | `[{"key":1,"text":"..."}]` theo thứ tự hiện | `{"order":[3,1,2]}` |

* **Không lộ đáp án qua thứ tự hay `key`:** vế phải của Nối cặp (kèm mục nhiễu)
  và các mục của Sắp xếp được xáo một lần khi xuất bản, rồi đánh `key` theo thứ
  tự đã xáo; mọi học viên của phiên bản thấy cùng thứ tự (không trộn theo từng
  lượt làm, D10 "làm sau"). Sắp xếp xáo lại tới khi khác thứ tự đúng.
* **Đúng / Sai cũ:** phiên bản xuất bản trước đợt 2 giữ hai lựa chọn Đúng, Sai
  với `{"option_keys":[1]}` và tiếp tục chấm theo cách cũ. Bộ chấm phân biệt hai
  kiểu bằng khoá `statements`.
* `short_answer` kiểu chữ giữ `{"accepted":[...]}`; bộ chấm phân biệt bằng khoá
  `numbers`.
* Xuất bản từ chối câu `thpt_true_false` không đủ đúng 4 ý, như các lỗi đáp án
  khác.

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — lời thoại và giới hạn khi làm bài

Không đổi cột. Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D10 (đợt 3), khi xuất bản `question_snapshot` thêm:

| Khoá | Khi nào có | Nguồn |
|---|---|---|
| `transcript` | Câu có `prompt_audio` và có lời thoại | `question_contents.transcript` |
| `answer_length` | Câu `essay` có giới hạn: `{"unit":"words","min":150,"max":300}` | `questions.answer_length_*` |
| `recording_max_seconds` | Câu `speaking` có giới hạn | `questions.recording_max_seconds` |

* `transcript` thuộc nhóm không gửi khi đang làm bài, như `explanation` và
  `correct_answer_snapshot`.
* `answer_length` và `recording_max_seconds` gửi cho học viên được (trang làm bài
  cần để hiện bộ đếm và tự dừng ghi âm).
* Snapshot cũ không có khoá: không lời thoại, không giới hạn.

## Amendment 2026-11-28 (D10.9, Approved — Owner 2026-11-28) — thời gian chuẩn bị trong snapshot

Đã làm 2026-11-28: migration `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`,
kiểm trên MariaDB 11.4; test `AssessmentSpeakingOnceAndPrepareTest`.

Không đổi cột. Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.3, D10.9 (đợt 3B), khi xuất bản
`question_snapshot` thêm:

| Khoá | Khi nào có | Nguồn |
|---|---|---|
| `prepare_seconds` | Câu `speaking` có thời gian chuẩn bị | `questions.prepare_seconds` |

* Gửi cho học viên được (trang làm bài cần để đếm ngược), như
  `recording_max_seconds`.
* Snapshot cũ không có khoá: không có thời gian chuẩn bị.

## Amendment 2026-12-10 (ADR-0039 D7, Approved — Owner 2026-12-10) — dòng luật của câu trong kho

| Field | Type | Meaning |
|---|---|---|
| draw_line | SMALLINT UNSIGNED NULL | Dòng luật (1-based) của câu trong kho của phiên bản bốc câu; NULL ở phiên bản câu cố định. |

```sql
CHECK chk_asm_qvq_draw_line (draw_line IS NULL OR draw_line BETWEEN 1 AND 20);
```

* Ở phiên bản bốc câu mọi câu có `draw_line`; `points` là điểm mỗi câu của dòng; một phần duy nhất
  (`section_key = 1`); không câu ngữ liệu, không câu chấm tay. Tối đa 2.000 câu một phiên bản.
* Lượt làm chỉ có các câu nằm trong `core_assessment_attempts.paper_order.questions`.
* Đặt sau `sort_order`. Dữ liệu có sẵn NULL.

## Amendment 2026-12-16 (ADR-0042 D8.3; Approved — Owner 2026-12-16, sau rà kiến trúc) — vị trí của câu tương đương

Đã triển khai 2026-12-16. Theo [ADR-0042](../../adr/ADR-0042-Assessment-Question-Variants.md) D5, D6: phiên bản Luyện tập, Bài tập
(`core_assessment_quiz_versions.assessment_type` `practice`, `exercise`) của đề câu cố định chụp thêm câu
tương đương; phiên bản Đề thi (`exam`) không có. Mỗi lượt chọn một câu ở mỗi vị trí.

| Field | Type | Meaning |
|---|---|---|
| variant_slot | INT UNSIGNED NULL | Vị trí của câu trong phiên bản có câu tương đương: `sort_order` của câu gốc ở vị trí đó. NULL ở vị trí không có nhóm tương đương và ở phiên bản không có câu tương đương. |

```sql
CONSTRAINT chk_asm_qvq_variant_slot CHECK (variant_slot IS NULL OR variant_slot BETWEEN 1 AND sort_order);
CONSTRAINT chk_asm_qvq_variant_or_draw CHECK (variant_slot IS NULL OR draw_line IS NULL);
INDEX idx_asm_qvq_variant_slot (customer_id, quiz_version_id, variant_slot);
```

* Đặt sau `draw_line`. Dữ liệu có sẵn NULL.
* **Câu gốc** của vị trí có nhóm: `variant_slot = sort_order`, các cột khác như
  hôm nay. **Câu tương đương**: `variant_slot` = `sort_order` của câu gốc tương
  ứng; `section_key`, `points` của vị trí đó; `sort_order` đánh tiếp sau mọi câu gốc
  (nên `variant_slot < sort_order` và hai khoá duy nhất có sẵn giữ nguyên).
* **Ngữ liệu tương đương**: câu con thứ k (theo `passage_sort_order`) mang
  `variant_slot` của câu con thứ k của ngữ liệu gốc; chỉ chụp câu con ở đúng các
  vị trí mà đề dùng của ngữ liệu gốc. `passage_id` là ngữ liệu tương đương; ngữ
  liệu đó vào `core_assessment_quiz_versions.passages_snapshot` như ngữ liệu khác.
* Câu ở vị trí ngữ liệu được chọn **cả cụm**: mọi câu cùng `passage_id` vào hoặc
  không vào lượt làm cùng nhau.
* `question_count`, `total_points` của phiên bản đếm theo vị trí (câu
  `variant_slot` NULL hoặc `variant_slot = sort_order`), như đề thường.
* Kho tối đa 2.000 dòng một phiên bản; vượt thì mỗi vị trí giữ câu gốc và một phần
  câu tương đương theo tỉ lệ (ADR-0042 D5.5).
* Lượt làm: câu có `variant_slot` khác NULL chỉ thuộc lượt khi có trong
  `core_assessment_attempts.paper_order.questions`. Lượt không có `paper_order`
  đọc câu `variant_slot` NULL và câu `variant_slot = sort_order` (câu gốc).
* Phiên bản bốc câu (`draw_line`) không có câu tương đương.
* `question_id` của câu tương đương là lineage tới chính câu tương đương trong ngân
  hàng; "câu đã gặp" tính theo `question_id` như ADR-0039 D4.2.
* `idx_asm_qvq_variant_slot` phục vụ chọn câu theo vị trí khi tạo lượt làm và
  bảng Thống kê Theo vị trí.

## Sample Data

`id=2600, customer_id=1, quiz_version_id=2500, question_id=100, passage_id=50, section_key=1, sort_order=1, question_type=single_choice, skill_type=reading, points=2.50, requires_manual_grading=false, options_snapshot=[{"key":1,"label":"A","text":"..."}], correct_answer_snapshot={"option_keys":[1]}`

## Design Notes

`key` của lựa chọn là thứ tự trong snapshot, không phải id của
`core_assessment_question_options`, để câu trả lời không phụ thuộc dữ liệu soạn
thảo. Thay cho các cột snapshot mà ADR-0003 đặt ở `core_assessment_quiz_questions`.
