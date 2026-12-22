# Table: core_assessment_quiz_versions

Version: 1.3

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-10

Document Path: database/assessment/core_assessment_quiz_versions.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D7, 2026-11-27:
>   `passages_snapshot` mang `content_format`. Không đổi cột.
> * ADR-0036 D3, D10, 2026-11-27: chụp chế độ `practice`, `max_attempts` NULL,
>   `listen_limit`; `passages_snapshot` mang lời thoại, migration
>   `2026_11_27_000400_add_assessment_modes_frameworks_and_templates`.
> * ADR-0036 D5, 2026-11-27: phiên bản Bài thi tổ hợp (bảng chặng ở migration
>   `2026_11_27_000600_create_assessment_composite_exams`). Không đổi cột.
> * ADR-0036 Amendment 1.2, D10.6, 2026-11-27: chụp `shuffle_questions`,
>   `shuffle_options`, migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`.
> * ADR-0036 Amendment 1.3, D10.8–D10.9, 2026-11-28: chụp `record_once`, migration
>   `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`.

## Purpose

Phiên bản xuất bản bất biến của một đề, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D6. Mỗi lần
bấm *Xuất bản* tạo một dòng mới. Lần làm bài khoá vào một phiên bản.

## Relationships

`Quiz 1 → N Quiz Versions`; `Quiz Version 1 → N Quiz Version Questions`;
`Quiz Version 1 → N Attempts`.

## Business Rules

* Version và Quiz phải cùng tenant.
* Bất biến sau khi tạo: không update, không delete. Sửa đề là sửa bản nháp và
  xuất bản lại.
* `version_no` tăng dần từ 1 trong mỗi đề.
* Xuất bản trong một transaction: khoá dòng đề, kiểm tra bản nháp hợp lệ (có ít
  nhất một câu; mọi câu và ngữ liệu đang `published`; câu cùng ngữ liệu nằm liền
  nhau; câu lựa chọn có đáp án đúng hợp lệ), tạo version và toàn bộ
  `quiz_version_questions`, rồi đặt `core_assessment_quizzes.current_version_id`.
* Chính sách (`duration_minutes`, `max_attempts`, `pass_score_percentage`,
  `show_result_mode`) được chép từ bản nháp tại lúc xuất bản.
* `total_points` = tổng `points` của các câu trong version.
* Media được snapshot (câu hỏi và ngữ liệu) được ghi `media_file_usages` với
  `owner_type = assessment_quiz_version` để không bị xoá khi tác giả gỡ khỏi câu
  hỏi.
* Allowed `assessment_type`: `exercise`, `exam`, `practice` (Amendment D3–D11
  bên dưới). Allowed `show_result_mode`:
  `immediately`, `after_grading`, `score_only`, `hidden`.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_id | BIGINT UNSIGNED NOT NULL | Đề nguồn. |
| version_no | INT UNSIGNED NOT NULL | Số phiên bản trong đề. |
| title | VARCHAR(255) NOT NULL | Tên đề tại lúc xuất bản. |
| description | TEXT NULL | Giới thiệu đề tại lúc xuất bản. |
| assessment_type | VARCHAR(20) NOT NULL | Nhãn bài tập / đề thi. |
| duration_minutes | INT UNSIGNED NULL | Giới hạn thời gian; NULL = không giới hạn. |
| max_attempts | INT UNSIGNED NOT NULL | Số lượt cho mỗi ghi danh. |
| pass_score_percentage | DECIMAL(5,2) NULL | Ngưỡng đạt; NULL = không xét đạt. |
| show_result_mode | VARCHAR(20) NOT NULL | Cách hiện kết quả cho học viên. |
| total_points | DECIMAL(10,2) NOT NULL | Tổng điểm. |
| question_count | INT UNSIGNED NOT NULL | Số câu. |
| sections_snapshot | JSON NOT NULL | Danh sách phần: `[{"key":1,"title":"Đọc","description":null,"skill_type":"reading"}]`. |
| passages_snapshot | JSON NULL | Ngữ liệu theo id: `{"50":{"title":"...","content":"...","media":[{"media_file_id":7001,"media_role":"prompt_audio","sort_order":1}]}}`; `sort_order` có từ 2026-11-28 (ADR-0036 D7.11). |
| published_by | BIGINT UNSIGNED NOT NULL | Người xuất bản. |
| published_at | TIMESTAMP NOT NULL | Thời điểm xuất bản. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật (không đổi sau tạo). |

## Constraints

```sql
CHECK (version_no >= 1);
CHECK (assessment_type IN ('exercise','exam'));
CHECK (duration_minutes IS NULL OR duration_minutes >= 1);
CHECK (max_attempts >= 1);
CHECK (pass_score_percentage IS NULL OR (pass_score_percentage >= 0 AND pass_score_percentage <= 100));
CHECK (show_result_mode IN ('immediately','after_grading','score_only','hidden'));
CHECK (total_points >= 0);
```

## Indexes

```sql
INDEX (customer_id, quiz_id);
UNIQUE (customer_id, quiz_id, version_no);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id);
FOREIGN KEY (published_by) REFERENCES users(id);
```

## Amendment 2026-11-27 (D7, Approved — Owner 2026-11-27) — định dạng của ngữ liệu

Không đổi cột. Mỗi ngữ liệu trong `passages_snapshot` thêm `content_format`
(`plain` / `markup`) khi xuất bản; snapshot cũ không có khoá coi là `plain`.

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — chế độ, số lượt, số lần nghe, lời thoại

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D3, D10
(đợt 3). Phiên bản chụp các cột mới của
[core_assessment_quizzes](core_assessment_quizzes.md) Amendment D3–D11.

| Field | Type | Meaning |
|---|---|---|
| assessment_type | VARCHAR(20) NOT NULL | Chế độ tại lúc xuất bản: `exercise`, `exam`, `practice`. |
| max_attempts | INT UNSIGNED NULL | Số lượt mỗi ghi danh; NULL = không giới hạn. |
| listen_limit | TINYINT UNSIGNED NULL | Số lần nghe mỗi audio trong một lượt làm; NULL = không giới hạn. |

```sql
-- thay CHECK assessment_type và max_attempts cũ
CHECK (assessment_type IN ('exercise','exam','practice'));
CHECK (max_attempts IS NULL OR max_attempts >= 1);
CHECK (listen_limit IS NULL OR listen_limit BETWEEN 1 AND 10);
```

* Phiên bản đã có giữ nguyên giá trị (`max_attempts` số, `listen_limit` NULL).
* Xuất bản đề `exam` cần `duration_minutes` (khoá 1 của D3); phiên bản `exam`
  cũ không giờ vẫn làm được như trước.
* Xuất bản lệch chỉ tiêu của các phần (số câu, dạng câu, điểm mỗi câu, cách tính
  điểm) thì trang đề cảnh báo rồi vẫn cho xuất bản (D11.2). Chỉ tiêu không chụp
  vào phiên bản: học viên không cần.
* Mỗi ngữ liệu trong `passages_snapshot` thêm khoá `transcript` (lời thoại, cùng
  `content_format`; NULL khi không có) khi xuất bản. Snapshot cũ không có khoá coi
  là không có lời thoại. Lời thoại không gửi cho học viên khi đang làm bài, chỉ
  hiện ở trang kết quả khi được xem đáp án (D10.2).

## Amendment 2026-11-27 (D5, Approved — Owner 2026-11-27) — phiên bản Bài thi tổ hợp

Không thêm cột. Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D5.6 (đợt 5), xuất bản một đề `composite`
([core_assessment_quizzes](core_assessment_quizzes.md) Amendment D5) tạo một
dòng ở đây và các dòng
[core_assessment_quiz_version_stages](core_assessment_quiz_version_stages.md),
[core_assessment_quiz_version_stage_items](core_assessment_quiz_version_stage_items.md)
trong cùng transaction, chốt `current_version_id` của từng đề thành phần:

* `assessment_type = exam`; `listen_limit` NULL; `sections_snapshot = []`,
  `passages_snapshot` NULL, không có `quiz_version_questions`.
* `duration_minutes` = tổng giờ các chặng (từ Amendment 1.5 D5.9, đã làm 2026-11-28: cộng tổng giờ nghỉ); `total_points` = tổng `max_points`
  của các chặng; `question_count` = 0.
* `max_attempts`, `pass_score_percentage`, `show_result_mode` chép từ đề tổ hợp
  như đề đơn.

## Amendment 2026-11-27 (D10.6, Approved — Owner 2026-11-27) — chụp cài đặt trộn thứ tự

Đã làm 2026-11-27: migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`,
kiểm trên MariaDB 11.4; test `AssessmentShuffleAndLeavesTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.2, D10.6 (đợt 3A). Phiên bản chụp hai cột mới của
[core_assessment_quizzes](core_assessment_quizzes.md) Amendment D10.6.

| Field | Type | Meaning |
|---|---|---|
| shuffle_questions | TINYINT(1) NOT NULL DEFAULT 0 | Trộn câu trong từng phần khi tạo lượt làm. |
| shuffle_options | TINYINT(1) NOT NULL DEFAULT 0 | Trộn lựa chọn của câu trắc nghiệm khi tạo lượt làm. |

```sql
CHECK (shuffle_questions IN (0,1));
CHECK (shuffle_options IN (0,1));
```

* Phiên bản đã có nhận 0: lượt làm mới của chúng vẫn theo thứ tự phiên bản.
* `question_snapshot` của câu trắc nghiệm, Điền chỗ trống thêm khoá `keep_option_order: true`
  khi xuất bản nếu câu giữ nguyên thứ tự lựa chọn; không có khoá (kể cả snapshot
  cũ) coi là false. Không đổi
  cột của [core_assessment_quiz_version_questions](core_assessment_quiz_version_questions.md).
* Thứ tự của từng lượt làm nằm ở `core_assessment_attempts.paper_order`
  ([core_assessment_attempts](core_assessment_attempts.md) Amendment D10.6–D10.7).

## Amendment 2026-11-28 (D10.8–D10.9, Approved — Owner 2026-11-28) — chụp "Chỉ ghi âm một lần" và thời gian chuẩn bị

Đã làm 2026-11-28: migration `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`,
kiểm trên MariaDB 11.4; test `AssessmentSpeakingOnceAndPrepareTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.3 (đợt 3B). Phiên bản chụp cột mới của
[core_assessment_quizzes](core_assessment_quizzes.md) Amendment D10.8.

| Field | Type | Meaning |
|---|---|---|
| record_once | TINYINT(1) NOT NULL DEFAULT 0 | Câu Nói của lượt làm chỉ lưu một bản ghi. |

```sql
CHECK (record_once IN (0,1));
```

* Phiên bản đã có nhận 0: lượt làm của chúng vẫn ghi lại được như D10.4.
* `question_snapshot` của câu Nói thêm khoá `prepare_seconds` khi câu có thời
  gian chuẩn bị ([core_assessment_quiz_version_questions](core_assessment_quiz_version_questions.md)
  Amendment D10.9). Không đổi cột của bảng đó.

## Amendment 2026-12-08 (ADR-0036 Amendment 1.20, D5.12, Approved — Owner 2026-12-08) — cách tính tổng của Bài thi tổ hợp

Đã làm 2026-12-08: migration `2026_12_08_000100_add_assessment_composite_scoring`, kiểm trên MariaDB 11.4.

| Field | Type | Meaning |
|---|---|---|
| total_method | VARCHAR(20) NULL | Bài thi tổ hợp: `sum` cộng điểm chặng, `average` trung bình; NULL ở đề đơn. |
| total_rounding | DECIMAL(3,2) NULL | Làm tròn tổng đến bội `0.25`, `0.50`, `1.00`, điểm giữa làm tròn lên; NULL = không làm tròn. |

```sql
CHECK chk_asm_qv_total_method (total_method IS NULL OR total_method IN ('sum','average'));
CHECK chk_asm_qv_total_rounding (total_rounding IS NULL OR total_rounding IN (0.25, 0.50, 1.00));
```

* Xuất bản chép từ đề. Phiên bản tổ hợp có sẵn nhận `sum`, NULL; phiên bản đề đơn NULL, NULL.
* `total_points` của phiên bản tổ hợp: `sum` = tổng `max_points` các chặng (như hiện nay); `average` =
  trung bình `max_points` các chặng (thay quy tắc của Amendment D5).
* Lượt làm tổ hợp: `score` = tổng (hoặc trung bình, chặng bỏ tính 0) điểm chặng, làm tròn theo
  `total_rounding`; `score_percentage` tính trên `score` đã làm tròn.

## Amendment 2026-12-10 (ADR-0036 Amendment 1.22, D9.8, Approved — Owner 2026-12-10) — chụp thang xếp loại

| Field | Type | Meaning |
|---|---|---|
| grade_scale | JSON NULL | Thang xếp loại chụp từ đề khi xuất bản; bất biến như các cột khác của phiên bản. |

* JSON là mảng dòng tăng dần theo `from`: `[{"from":0,"label":"Kém"},{"from":3.5,"label":"Yếu"},{"from":5,"label":"Trung bình"},{"from":6.5,"label":"Khá"},{"from":8,"label":"Giỏi"}]`.
* Kiểm ở ứng dụng (cột JSON tự có `json_valid`): 2–20 dòng; dòng đầu `from = 0`; `from` tăng dần,
  ≥ 0, tối đa hai chữ số thập phân; `label` 1–50 ký tự sau khi bỏ khoảng trắng hai đầu, không trùng
  nhau (không phân biệt hoa thường) trong một thang.
* Đặt sau `total_rounding`. Phiên bản có sẵn NULL.
* Khi xuất bản: `from` của dòng cuối ≤ `total_points` của phiên bản, không thì chặn xuất bản.
* Nhãn của lượt làm (`core_assessment_attempts.grade_label`) luôn tra thang của phiên bản lượt làm,
  không đọc thang của đề.

## Amendment 2026-12-10 (ADR-0039 D7, Approved — Owner 2026-12-10) — chụp bảng luật

| Field | Type | Meaning |
|---|---|---|
| draw_rules | JSON NULL | Bảng luật chụp từ đề khi xuất bản (ADR-0039 D3); NULL = phiên bản câu cố định. Bất biến. |

* Cùng dạng JSON với `core_assessment_quizzes.draw_rules`, luôn có ít nhất một dòng.
* Phiên bản bốc câu: `total_points` = Σ `count` × `points`; `question_count` = Σ `count` (số câu mỗi
  lượt, không phải số câu của kho). Các câu của kho là `core_assessment_quiz_version_questions` có
  `draw_line`.
* Đặt sau `grade_scale`. Phiên bản có sẵn NULL.

## Sample Data

`id=2500, customer_id=1, quiz_id=2000, version_no=2, title=TOPIK I - Đề 01, assessment_type=exam, duration_minutes=60, max_attempts=2, pass_score_percentage=70.00, show_result_mode=after_grading, total_points=100.00, question_count=40, published_by=20, listen_limit=2`

## Design Notes

Thay cho việc ADR-0003 coi `core_assessment_quizzes` là đối tượng bất biến gắn
với một Version Activity. Snapshot nằm ở version và các câu của version; bản nháp
đề không bao giờ là nguồn chấm hay hiển thị bài đã làm.
