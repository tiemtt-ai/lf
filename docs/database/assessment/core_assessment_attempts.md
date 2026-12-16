# Table: core_assessment_attempts

Version: 2.7

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-16

Document Path: database/assessment/core_assessment_attempts.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D3, D10, 2026-11-27:
>   lượt làm của đề Luyện tập, số lần nghe. Không đổi cột.
> * ADR-0036 D4, 2026-11-27: lượt làm của lượt giao khoá phiên bản chốt; Bài tập
>   khoá khi hết hạn giới hạn `deadline_at`. Không đổi cột; migration
>   `2026_11_27_000500_create_assessment_quiz_assignments`.
> * ADR-0036 D5, 2026-11-27: lượt làm Bài thi tổ hợp, cột `attempt_stage_id`,
>   migration `2026_11_27_000600_create_assessment_composite_exams`.
> * ADR-0036 Amendment 1.2, D10.6–D10.7, 2026-11-27: cột `paper_order`, rời trang
>   khi thi, migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`.
> * [ADR-0042](../../adr/ADR-0042-Assessment-Question-Variants.md) D8, 2026-12-16: đọc `paper_order` ở phiên bản có câu tương đương; không đổi cột. Migration
>   `2026_12_16_000100_add_assessment_question_variants`; ràng buộc đã thử trên MariaDB 11.4.

## Purpose

Một lần học viên làm một phiên bản đề, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D7, D8, D10.

## Relationships

`Quiz Version 1 → N Attempts`; `Registration 1 → N Attempts`;
`Attempt 1 → N Answers / Gradings`.

## Business Rules

* Mọi bảng liên quan cùng tenant; `user_id` là học viên của nguồn quyền.
* **Đúng một nguồn quyền.** Giai đoạn 1: `quiz_registration_id` có giá trị,
  `enrollment_id` NULL. Các cột `enrollment_id`, `product_id`,
  `template_version_id`, `version_activity_id` dành cho lúc gắn khoá học; khi
  dùng, quy tắc Enrollment / Version Activity của ADR-0003 áp dụng cho chúng.
* **Bắt đầu** trong một transaction: khoá dòng ghi danh; ghi danh `active`; nếu
  đã có lần làm `in_progress` thì trả lại lần đó (làm tiếp); nếu không, kiểm
  `attempts_used < max_attempts` của phiên bản hiện hành (bỏ qua khi
  `max_attempts` NULL, ADR-0036 D3), tạo attempt với `quiz_version_id` = phiên
  bản hiện hành (ghi danh lượt giao: phiên bản chốt, Amendment D4),
  `attempt_no = attempts_used + 1`,
  `started_at` và `deadline_at` theo giờ server, tăng `attempts_used`.
* Một ghi danh có tối đa một lần làm `in_progress`.
* `deadline_at = started_at + duration_minutes` của phiên bản; NULL khi không
  giới hạn. Sau hạn (cộng khoảng trễ mạng ngắn theo cấu hình), server không nhận
  câu trả lời mới và kết thúc lần làm với `submit_reason = timeout` khi học viên
  quay lại hoặc khi tác vụ định kỳ `assessment:close-overdue` (mỗi phút) quét.
  Lần làm kết thúc vì hết giờ có `submitted_at = deadline_at` (không phải lúc
  đóng) và `time_spent_seconds` bằng thời lượng đề (ADR-0025 Amendment 1.3).
* **Nộp**: `submitted_at`, tự chấm các câu tự chấm từ snapshot; nếu không có câu
  cần chấm tay thì `status = graded`, `grading_status = not_required`; ngược lại
  `status = submitted`, `grading_status = pending`.
* Khi câu chấm tay cuối cùng có điểm: `status = graded`,
  `grading_status = completed`, `graded_at`.
* `score` = tổng `answers.score`; `max_score` = `total_points` của phiên bản;
  `score_percentage` = `score / max_score × 100` (0 khi `max_score = 0`);
  `passed` chỉ tính khi `status = graded` và phiên bản có ngưỡng đạt. Chấm lại
  tính lại cả bốn giá trị.
* Allowed `status`: `in_progress`, `submitted`, `graded`. Allowed
  `grading_status`: `not_required`, `pending`, `completed`. Allowed
  `submit_reason`: `student`, `timeout`, `enrollment_cancelled` (Amendment
  2026-11-27).
* Học viên chỉ đọc attempt của chính mình. Giáo viên đọc attempt của đề mình
  tạo hoặc ghi danh mình cấp; `customer_admin` đọc mọi attempt của tenant.
* Score / passed là bằng chứng đánh giá; không tự đổi trạng thái miền khác.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_id | BIGINT UNSIGNED NOT NULL | Đề (lineage, để lọc). |
| quiz_version_id | BIGINT UNSIGNED NOT NULL | Phiên bản đã khoá. |
| quiz_registration_id | BIGINT UNSIGNED NULL | Nguồn quyền: ghi danh. |
| enrollment_id | BIGINT UNSIGNED NULL | Nguồn quyền: khoá học (sau này). |
| product_id | BIGINT UNSIGNED NULL | Ngữ cảnh khoá học (sau này). |
| template_version_id | BIGINT UNSIGNED NULL | Ngữ cảnh khoá học (sau này). |
| version_activity_id | BIGINT UNSIGNED NULL | Ngữ cảnh khoá học (sau này). |
| user_id | BIGINT UNSIGNED NOT NULL | Học viên. |
| attempt_no | INT UNSIGNED NOT NULL | Lần làm thứ mấy trong nguồn quyền. |
| status | VARCHAR(20) NOT NULL DEFAULT 'in_progress' | Trạng thái. |
| grading_status | VARCHAR(20) NOT NULL DEFAULT 'not_required' | Trạng thái chấm. |
| submit_reason | VARCHAR(30) NULL | Học viên nộp / hết giờ / ghi danh khóa học bị hủy / ghi danh hoặc lượt giao bị huỷ (rộng 30 từ Amendment 2026-12-02). |
| started_at | TIMESTAMP NOT NULL | Bắt đầu (giờ server). |
| deadline_at | TIMESTAMP NULL | Hạn nộp (giờ server). |
| submitted_at | TIMESTAMP NULL | Thời điểm nộp; hết giờ thì là `deadline_at`. |
| graded_at | TIMESTAMP NULL | Thời điểm chấm xong. |
| time_spent_seconds | INT UNSIGNED NULL | `submitted_at - started_at`. |
| score | DECIMAL(10,2) NULL | Tổng điểm. |
| max_score | DECIMAL(10,2) NOT NULL | Điểm tối đa của phiên bản. |
| score_percentage | DECIMAL(5,2) NULL | Phần trăm 0–100. |
| passed | BOOLEAN NULL | Đạt / không đạt. |
| metadata | JSON NULL | Audit (user agent, IP rút gọn...). |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |
| in_progress_flag | TINYINT STORED GENERATED | `1` khi `status = 'in_progress'`, ngược lại NULL. |

## Constraints

```sql
CHECK ((quiz_registration_id IS NOT NULL) + (enrollment_id IS NOT NULL) = 1);
CHECK (status IN ('in_progress','submitted','graded'));
CHECK (grading_status IN ('not_required','pending','completed'));
CHECK (submit_reason IS NULL OR submit_reason IN ('student','timeout','enrollment_cancelled'));
CHECK ((status = 'in_progress') = (submitted_at IS NULL));
CHECK (attempt_no >= 1);
CHECK (score_percentage IS NULL OR (score_percentage >= 0 AND score_percentage <= 100));
```

## Indexes

```sql
INDEX (customer_id, quiz_id, status);
INDEX (customer_id, quiz_version_id);
INDEX (customer_id, user_id, status);
INDEX (customer_id, grading_status);
INDEX (customer_id, status, deadline_at);
UNIQUE (customer_id, quiz_registration_id, attempt_no);
UNIQUE (customer_id, quiz_registration_id, in_progress_flag);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id);
FOREIGN KEY (quiz_version_id, customer_id) REFERENCES core_assessment_quiz_versions(id, customer_id);
FOREIGN KEY (quiz_registration_id, customer_id) REFERENCES core_assessment_quiz_registrations(id, customer_id);
FOREIGN KEY (user_id) REFERENCES users(id);
```

Khoá ngoại tới Enrollment / Product / Template Version / Version Activity thêm
khi làm phần gắn khoá học. Phiên bản thuộc đúng `quiz_id` do ứng dụng kiểm.

## Amendment 2026-11-11 (Approved, [ADR-0032](../../adr/ADR-0032-Course-Quiz-Activity.md)) — lần làm trong khóa học

* Nguồn quyền Enrollment: `enrollment_id`, `product_id`, `template_version_id`
  (= `version_id` của Enrollment), `version_activity_id` đều có giá trị;
  `quiz_registration_id` NULL. `quiz_id` / `quiz_version_id` lấy từ
  `assessment_quiz_id_snapshot` / `assessment_quiz_version_id_snapshot` của Version
  Activity; `user_id` = `student_id` của Enrollment. Ứng dụng kiểm Product,
  Template Version khớp Enrollment và Version Activity thuộc Template Version đó.
* **Bắt đầu**: khóa dòng Enrollment; trả lại lần `in_progress` của cùng
  Enrollment + Version Activity nếu có; nếu không, kiểm số lần đã có
  `< max_attempts` của phiên bản đã chốt; `attempt_no` = số lần đã có + 1. Không có
  bộ đếm riêng.
* Lần làm có nguồn ghi danh để NULL cả bốn cột ngữ cảnh khóa học.
* Học viên đọc lần làm của mình theo `user_id`; luật chấm như cũ (ADR-0027).

```sql
CHECK chk_asm_att_course_ctx (
    enrollment_id IS NULL
    OR (product_id IS NOT NULL AND template_version_id IS NOT NULL AND version_activity_id IS NOT NULL)
);
CHECK chk_asm_att_registration_ctx (
    quiz_registration_id IS NULL
    OR (product_id IS NULL AND template_version_id IS NULL AND version_activity_id IS NULL)
);
UNIQUE uk_asm_att_enrollment_no (customer_id, enrollment_id, version_activity_id, attempt_no);
UNIQUE uk_asm_att_enrollment_open (customer_id, enrollment_id, version_activity_id, in_progress_flag);
FOREIGN KEY fk_asm_att_enrollment (enrollment_id, customer_id)
    REFERENCES core_course_enrollments (id, customer_id) ON DELETE RESTRICT;
FOREIGN KEY fk_asm_att_version_activity (version_activity_id, customer_id)
    REFERENCES core_course_template_version_activities (id, customer_id) ON DELETE RESTRICT;
FOREIGN KEY fk_asm_att_product (product_id) REFERENCES core_course_products (id) ON DELETE RESTRICT;
FOREIGN KEY fk_asm_att_template_version (template_version_id)
    REFERENCES core_course_template_versions (id) ON DELETE RESTRICT;
```

`uk_asm_att_enrollment_open` cũng là chỉ mục tra cứu theo Enrollment + Activity.
Product và Template Version dùng khóa ngoại một cột vì hai bảng chưa có
`UNIQUE (id, customer_id)`; tenant được giữ qua khóa ngoại Enrollment và kiểm ứng
dụng. Dữ liệu hiện có không có lần làm gắn khóa học.

## Amendment 2026-11-27 (Approved, Owner) — kết thúc khi Enrollment bị hủy

Lần làm trong khóa học không nhận câu trả lời và không cho học viên nộp khi
Enrollment đã `cancelled` (ADR-0032 D2); trước đây chỉ hết giờ mới đóng nó, nên lần
làm không giới hạn thời gian nằm `in_progress` mãi.

* Enrollment chuyển `cancelled` (một dòng hay hàng loạt) thì sau khi transaction
  của Enrollment commit, mọi lần làm `in_progress` của Enrollment đó kết thúc như
  một lần nộp: chấm từ câu trả lời đã lưu, `submit_reason = enrollment_cancelled`,
  `submitted_at` = lúc đóng, `time_spent_seconds` = `submitted_at - started_at`.
  Câu tự luận / nói có bài thì vào Chờ chấm như mọi lần nộp.
* Tác vụ `assessment:close-overdue` cũng đóng các lần làm như vậy còn sót (dữ liệu
  có trước Amendment, hoặc lần đóng sau commit bị lỗi).
* Kết quả không cộng vào tiến độ khóa học: Course Progress bỏ qua Enrollment
  `cancelled` như trước.
* Không đổi cột hay chỉ mục; chỉ mở rộng `chk_asm_att_reason`:

```sql
CHECK chk_asm_att_reason (submit_reason IS NULL
    OR submit_reason IN ('student','timeout','enrollment_cancelled'));
```

Migration `2026_11_27_000100_allow_enrollment_cancelled_submit_reason`. `down`
đổi các dòng `enrollment_cancelled` về `student` trước khi dựng lại CHECK cũ.

## Amendment 2026-12-02 (ADR-0036 Amendment 1.13, D4.15, Approved — Owner 2026-12-02, Đã làm 2026-12-02) — dừng khi huỷ ghi danh / lượt giao

Không thêm cột hay chỉ mục. Nới `submit_reason` từ VARCHAR(20) lên VARCHAR(30)
(bằng cột cùng tên của core_assessment_attempt_stages) vì `registration_cancelled`
dài 22 ký tự (Owner 2026-12-02, khi MariaDB tạm bắt được), và mở rộng
`chk_asm_att_reason`:

```sql
submit_reason VARCHAR(30) NULL
CHECK chk_asm_att_reason (submit_reason IS NULL
    OR submit_reason IN ('student','timeout','enrollment_cancelled','registration_cancelled'));
```

* Ghi danh chuyển `cancelled` (huỷ riêng, hoặc huỷ lượt giao) thì sau khi
  transaction huỷ commit, mọi lượt làm `in_progress` có `quiz_registration_id` là
  ghi danh đó kết thúc như một lần nộp: chấm từ câu đã lưu,
  `submit_reason = registration_cancelled`, `submitted_at` = lúc đóng,
  `time_spent_seconds` = `submitted_at - started_at`.
* Lượt làm Bài thi tổ hợp kết thúc qua các chặng (core_assessment_attempt_stages,
  Amendment 2026-12-02); lượt làm con của chặng nhận cùng lý do.
* Lượt làm của ghi danh `cancelled` không nhận câu trả lời và không nộp được;
  `assessment:close-overdue` đóng nốt lượt làm còn sót.
* Lượt làm đã nộp không đổi.
* Migration `2026_12_02_000200_allow_registration_cancelled_submit_reason`.
  `down` đổi các dòng `registration_cancelled` về `student` trước khi dựng lại
  CHECK cũ và trả cột về VARCHAR(20).

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — lượt làm Luyện tập, số lần nghe

Không đổi cột. Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D3, D10 (đợt 3):

* Chế độ của lượt làm là `assessment_type` của phiên bản nó khoá; bảng này không
  chép lại.
* Lượt làm của phiên bản `practice` không tính vào Kết quả học tập (ADR-0031):
  service bỏ qua chúng khi gom kết quả. Trang "Đề thi của tôi" và kết quả của
  chính lượt làm vẫn hiện như thường.
* Luyện tập: học viên kiểm tra từng câu trong lúc làm (xem
  [core_assessment_answers](core_assessment_answers.md) Amendment D3–D11). Nộp
  bài và chấm như hiện nay; câu đã kiểm giữ điểm lúc kiểm.
* Số lần nghe của lượt làm ghi ở
  [core_assessment_attempt_media_plays](core_assessment_attempt_media_plays.md).

## Amendment 2026-11-27 (D5, Approved — Owner 2026-11-27) — lượt làm Bài thi tổ hợp

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D5 (đợt 5) và bảng mới
[core_assessment_attempt_stages](core_assessment_attempt_stages.md).

* **Lượt làm tổ hợp** là lượt làm thường của phiên bản `composite`: nguồn quyền
  là ghi danh (tự đăng ký hoặc Lượt giao), đếm `attempts_used`,
  `deadline_at = started_at + duration_minutes` (tổng giờ các chặng), luật giờ
  mở / giờ đóng của Lượt giao như Đề thi. Không có câu trả lời. Khi chặng cuối
  kết thúc: `submitted_at` = lúc đó, `submit_reason` của chặng cuối.
  `score` = tổng `score` các chặng, `max_score` = `total_points` của phiên bản;
  `status = graded` khi mọi lượt làm con đã chấm xong; `grading_status` là
  `pending` khi còn lượt làm con chờ chấm, `completed` hoặc `not_required` theo
  các lượt làm con.
* **Lượt làm con** của một đề thành phần trong một chặng: `attempt_stage_id` có
  giá trị; `quiz_registration_id`, `enrollment_id` NULL; `quiz_id`,
  `quiz_version_id` là đề thành phần và phiên bản đã chốt
  (`component_version_id`); `user_id` của lượt làm tổ hợp; `attempt_no = 1`;
  `deadline_at` = `deadline_at` của chặng. Làm, nộp, tự chấm, chấm tay, phân
  công chấm như lượt làm thường. Không đếm vào ghi danh nào.
* Học viên đọc lượt làm con của chính mình; quyền đọc của giáo viên như lượt làm
  thường (đề mình tạo, đề mình được giao chấm, bài mình giữ), cộng với giáo viên
  tạo bài thi tổ hợp.

| Field | Type | Meaning |
|---|---|---|
| attempt_stage_id | BIGINT UNSIGNED NULL | Chặng của lượt làm tổ hợp khi đây là lượt làm con. |

```sql
-- thay CHECK một nguồn quyền
CHECK ((quiz_registration_id IS NOT NULL) + (enrollment_id IS NOT NULL) + (attempt_stage_id IS NOT NULL) = 1);
UNIQUE uk_asm_attempt_stage_version (customer_id, attempt_stage_id, quiz_version_id);
FOREIGN KEY fk_asm_attempt_stage (attempt_stage_id, customer_id)
    REFERENCES core_assessment_attempt_stages(id, customer_id);
```

Khoá tròn giữa hai bảng (lượt làm tổ hợp → chặng → lượt làm con) không chặn
xoá vì lượt làm không bị xoá cứng.

## Sample Data

`id=3000, customer_id=1, quiz_id=2000, quiz_version_id=2500, quiz_registration_id=2700, user_id=100, attempt_no=1, status=submitted, grading_status=pending, submit_reason=student, started_at=2026-11-10T02:00:00Z, deadline_at=2026-11-10T03:00:00Z, submitted_at=2026-11-10T02:45:00Z, time_spent_seconds=2700, score=62.50, max_score=100.00`

## Design Notes

So với ADR-0003: Attempt khoá `quiz_version_id` thay vì `quiz_id` + `quiz_snapshot`
(phiên bản đã bất biến nên không cần chép lại); nguồn quyền mở rộng sang ghi danh;
thêm `deadline_at`, `submit_reason`, `max_score`; bỏ trạng thái `expired`,
`cancelled` (hết giờ là `submitted`/`graded` với `submit_reason = timeout`).

## Amendment 2026-11-27 (D4, Approved — Owner 2026-11-27) — lượt làm của lượt giao

Đã làm 2026-11-27: migration `2026_11_27_000500_create_assessment_quiz_assignments`,
kiểm trên MariaDB 11.4; test `AssessmentAssignmentTest`.

Không đổi cột, ràng buộc hay chỉ mục. Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D4 (đợt 4), với lượt làm
có ghi danh `source = assigned` (xem
[core_assessment_quiz_assignments](core_assessment_quiz_assignments.md)):

* `quiz_version_id` là phiên bản chốt của lượt giao, không phải
  `current_version_id` của đề tại lúc bắt đầu.
* Điều kiện bắt đầu thêm (giờ mở, giờ đóng của Đề thi, khoá khi hết hạn của Bài
  tập, còn trong lớp): xem Amendment D4 của
  [core_assessment_quiz_registrations](core_assessment_quiz_registrations.md).
* `deadline_at` = `started_at + duration_minutes` như cũ. Đề thi không cắt theo
  giờ đóng (D4.3). Bài tập khoá khi hết hạn: `deadline_at = due_at` khi đề không
  có giờ, hoặc `LEAST(started_at + duration_minutes, due_at)`; hết hạn thì đóng
  như hết giờ (`submit_reason = timeout`, tác vụ `assessment:close-overdue`). Đổi
  `due_at` của lượt giao cập nhật `deadline_at` các lượt đang làm của nó.
* "Nộp muộn" (Bài tập không khoá): `submitted_at > due_at` của lượt giao, tính
  lúc đọc; giáo viên tự quyết khi chấm (D4.2).
* Học viên rời lớp: lượt đang làm vẫn lưu và nộp được.

## Amendment 2026-11-27 (D10.6–D10.7, Approved — Owner 2026-11-27) — thứ tự của lượt làm, rời trang

Đã làm 2026-11-27: migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`,
kiểm trên MariaDB 11.4; test `AssessmentShuffleAndLeavesTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.2 (đợt 3A).

| Field | Type | Meaning |
|---|---|---|
| paper_order | JSON NULL | Thứ tự học viên thấy: `{"questions": [version_question_id…], "options": {"<version_question_id>": [key…]}}`. NULL = thứ tự của phiên bản. |

```sql
CHECK (paper_order IS NULL OR JSON_VALID(paper_order));
```

* Ghi một lần trong transaction tạo lượt làm (ghi danh, hoạt động Quiz, lượt làm
  con của Bài thi tổ hợp), khi phiên bản có `shuffle_questions` hoặc
  `shuffle_options`; không bao giờ sửa sau đó. Lượt làm tổ hợp luôn NULL.
* `questions` liệt kê đủ mọi câu của phiên bản: phần giữ thứ tự; trong phần,
  câu lẻ và nhóm câu cùng ngữ liệu được trộn, câu trong nhóm giữ thứ tự. Khi chỉ
  trộn lựa chọn thì `questions` theo thứ tự phiên bản.
* `options` chỉ có câu Trắc nghiệm một / nhiều đáp án không
  `keep_option_order`; giá trị là các `key` của `options_snapshot` theo thứ tự
  hiện. Nhãn gán lại theo vị trí: lựa chọn ở vị trí thứ n nhận nhãn thứ n của
  snapshot. Câu trả lời vẫn lưu `key`, nên chấm không đổi.
* Trang làm bài, trang kết quả của học viên và trang chấm đọc cùng `paper_order`;
  số câu theo thứ tự này. Xem trước đề, Thống kê, Xuất kết quả theo thứ tự phiên
  bản.
* Đọc an toàn: câu có trong phiên bản mà thiếu trong `paper_order` hiện cuối phần
  của nó; `key` lạ bị bỏ qua.
* Các lần rời trang khi thi nằm ở bảng mới
  [core_assessment_attempt_leaves](core_assessment_attempt_leaves.md). Lượt làm
  kết thúc thì lần rời đang mở được đóng ở `submitted_at` trong cùng transaction.

Một cột JSON thay vì bảng thứ tự: dữ liệu ghi một lần, đọc cả khối cùng lượt làm,
không cần ràng buộc từng dòng. Không dùng hạt giống ngẫu nhiên để tính lại: thứ
tự phải giữ đúng như học viên đã thấy kể cả khi code đổi.

## Amendment 2026-12-02 (ADR-0036 Amendment 1.15 D4.16, Approved — Owner 2026-12-02) — Cộng giờ, hạn riêng

Không đổi cột, ràng buộc hay chỉ mục.

* **Cộng giờ.** Người giao (hoặc quản trị) cộng thêm số phút cho một lượt làm
  `in_progress` có `deadline_at` của ghi danh trong lượt giao, không phải bài thi tổ
  hợp: `deadline_at = max(deadline_at, now) + số phút`, khoá dòng lượt làm. Bài nộp
  sau đó so với `deadline_at` mới.
* **Hạn riêng.** Với ghi danh có `personal_due_at`
  ([core_assessment_quiz_registrations](core_assessment_quiz_registrations.md)),
  `due_at` ở Amendment D4 phía trên đọc là thời điểm muộn hơn giữa `due_at` của lượt
  giao và `personal_due_at`: `deadline_at` của Bài tập khoá khi hết hạn và "Nộp muộn"
  theo hạn đó.

## Amendment 2026-12-10 (ADR-0039 D7, Approved — Owner 2026-12-10) — bộ câu của lượt làm

Không đổi cột. Ở phiên bản bốc câu (`core_assessment_quiz_versions.draw_rules` có giá trị):

* `paper_order` luôn có giá trị, ghi lúc tạo lượt làm: `questions` là bộ câu đã bốc, theo thứ tự học
  viên thấy. Câu của kho không có trong `questions` không thuộc lượt làm: không hiện, không lưu, không
  Kiểm tra, không chấm (thay cho "đọc an toàn" của D10.6 ở phiên bản này).
* Câu trả lời chỉ có cho câu trong bộ; `max_score` = `total_points` của phiên bản như mọi lượt làm.

## Amendment 2026-12-10 (ADR-0036 Amendment 1.22, D9.8, Approved — Owner 2026-12-10) — nhãn xếp loại

| Field | Type | Meaning |
|---|---|---|
| grade_label | VARCHAR(50) NULL | Nhãn xếp loại của lượt làm, tra từ `grade_scale` của phiên bản theo `score`. |

* Đặt sau `passed`. Lượt làm có sẵn NULL, không tính lại.
* Ghi ở cùng chỗ ghi `passed`: có giá trị chỉ khi `status = graded`, phiên bản có `grade_scale` và
  lượt làm không phải lượt con của một chặng (`attempt_stage_id` NULL); còn lại NULL. Nhãn là của dòng
  có `from` lớn nhất ≤ `score` (bài thi tổ hợp: tổng đã làm tròn).
* Chấm tay, chấm lại, sửa đáp án ghi lại nhãn cùng `score`. Không ràng buộc với `passed`: bài thi tổ
  hợp có chặng liệt vẫn có nhãn.
* Nhãn là chuỗi chép từ phiên bản (không khoá ngoại); đổi thang của đề không đổi nhãn lượt làm cũ.
* Không thêm chỉ mục: lọc theo nhãn luôn đi kèm lọc một đề (chỉ mục sẵn có theo `quiz_id`).

## Amendment 2026-12-16 (ADR-0042 D6, D8.4; Approved — Owner 2026-12-16, sau rà kiến trúc) — câu tương đương trong lượt làm

Đã triển khai 2026-12-16. Không đổi cột. Ở phiên bản có câu tương đương (có câu
`core_assessment_quiz_version_questions.variant_slot` khác NULL):

* Lượt làm của phiên bản đó (chỉ phiên bản Luyện tập, Bài tập có câu tương đương),
  trừ lượt con của chặng (xem dưới): `paper_order`
  luôn có giá trị, ghi lúc tạo lượt làm. `questions` gồm câu `variant_slot` NULL và
  đúng **một** câu (hoặc một cụm câu con của một ngữ liệu) ở mỗi vị trí, theo thứ
  tự học viên thấy (trộn câu, trộn lựa chọn của D10.6 áp dụng sau khi chọn).
* Câu có `variant_slot` khác NULL mà không có trong `questions` không thuộc lượt
  làm: không hiện, không lưu, không Kiểm tra, không chấm (như ADR-0039 D7).
* Lượt con của chặng Bài thi tổ hợp (`attempt_stage_id` khác NULL): chỉ câu gốc
  (`variant_slot` NULL hoặc `= sort_order`); `paper_order` theo D10.6 như hôm nay.
  Chế độ là `core_assessment_quiz_versions.assessment_type` (ADR-0036 D5.1).
* Ưu tiên câu chưa gặp: theo `question_id` của các câu trong `paper_order` của
  lượt trước của cùng `user_id` trên cùng `quiz_id` (mọi phiên bản); gặp hết thì
  chọn câu có lần gặp gần nhất cách xa nhất. Không thêm cột, không thêm chỉ mục.
* Câu trả lời chỉ có cho câu trong bộ; `max_score` = `total_points` của phiên bản.
