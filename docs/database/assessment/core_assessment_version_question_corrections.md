# Table: core_assessment_version_question_corrections

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-30

Document Path: database/assessment/core_assessment_version_question_corrections.md

Owner duyệt tài liệu này ngày 2026-11-30 ("Duyệt, làm tiếp"), theo
[ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.8,
D9.6. Đã làm 2026-11-30: migration
`2026_11_30_000100_create_assessment_version_question_corrections`, kiểm trên
MariaDB 11.4 (lên, lùi, lên lại; từng CHECK và khoá duy nhất); test
`AssessmentKeyCorrectionTest`.

## Purpose

Bản sửa đáp án của một câu trong một phiên bản đề sau khi đã có lượt làm: "Cho
điểm tất cả" hoặc "Đổi đáp án đúng". Phiên bản đề và snapshot của câu không đổi;
bảng này đứng cạnh snapshot và nói đáp án nào đang có hiệu lực khi chấm.

## Relationships

`Quiz Version Question 1 → N Corrections` (nhiều nhất một bản hiện hành);
`Correction 1 → N Gradings` (các bản ghi chấm `key_correction` nó sinh ra);
`User 1 → N Corrections`.

## Business Rules

* Bản sửa, câu của phiên bản và phiên bản cùng tenant; câu thuộc đúng phiên bản.
* **Ai sửa:** `customer_admin` và người tạo đề (D9.6.1). Kiểm ở server.
* **Hai loại** (`correction_type`):
  * `full_credit` — mọi lượt làm phiên bản đó được trọn điểm câu, kể cả câu bỏ
    trống. Dùng cho mọi dạng câu tự chấm. `correct_answer` NULL.
  * `answer_key` — đáp án thay thế, cùng hình dạng với
    `quiz_version_questions.correct_answer_snapshot` của dạng câu đó. Chỉ cho
    `single_choice`, `multiple_choice`, `true_false` (chọn lại trong các lựa
    chọn đã chụp: mọi `key` phải có trong `options_snapshot`) và `short_answer`,
    `fill_blank` (danh sách đáp án chấp nhận phải chứa các đáp án đã chụp, chỉ
    thêm). `matching`, `ordering` chỉ nhận `full_credit`. Câu chấm tay (`essay`,
    `speaking`) không có bản sửa.
* **Đáp án hiệu lực** của một câu trong phiên bản = bản sửa có `is_current`; không
  có thì là `correct_answer_snapshot`. Chấm khi nộp, "Kiểm tra" ở Luyện tập,
  trang kết quả, trang chấm và Thống kê đều đọc đáp án hiệu lực.
* **Tạo bản sửa** trong một transaction có khoá dòng câu của phiên bản: bản hiện
  hành cũ (nếu có) chuyển `is_current = false`; thêm bản mới `is_current = true`,
  `applied_at` NULL.
* **Chấm lại** mọi câu trả lời của câu đó thuộc lượt làm đã kết thúc (không
  `in_progress`), theo lô, mỗi lượt làm một transaction có khoá dòng lượt làm:
  * Câu trả lời đang có bản ghi chấm hiện hành loại `teacher` (điểm sửa tay) được
    giữ nguyên, đếm vào `kept_count`.
  * Câu trả lời có điểm mới khác điểm cũ: ghi lịch sử theo
    [core_assessment_gradings](core_assessment_gradings.md) Amendment D9.6, cập
    nhật `answers.score`, `answers.is_correct`, tính lại tổng của lượt làm, đạt /
    không đạt, điểm chặng và lượt làm tổ hợp cha, rồi gọi ghi tiến độ khoá học
    như sau một lần chấm tay. Đếm vào `changed_count`.
  * Điểm không đổi thì không ghi gì.
* Chấm lại xong đặt `applied_at`. Chạy lại một bản sửa đã `applied_at` không đổi
  gì thêm (điểm đã bằng điểm theo đáp án hiệu lực). Lượt làm nộp sau khi có bản
  sửa được chấm theo đáp án hiệu lực ngay lúc nộp, không cần chấm lại.
* Khi một bản sửa mới thay bản đang chấm lại dở, lần chấm lại của bản cũ dừng;
  bản mới chấm lại từ đầu.
* Lúc lưu, chấm lại chạy ngay trong yêu cầu tối đa 20 giây; phần còn lại do tác
  vụ `assessment:apply-key-corrections` (mỗi phút) làm tiếp với mọi bản sửa hiện
  hành còn `applied_at` NULL. Chấm lại duyệt mọi lượt làm của phiên bản, kể cả
  lượt đang làm: khoá dòng lượt làm trước nên lượt đang nộp dở được chờ, không
  lượt nào bị chấm theo đáp án cũ rồi bỏ sót.
* Học viên có điểm đổi nhận một thông báo `assessment.score_updated`
  (ADR-0037) cho mỗi bản sửa và lượt làm, trừ khi cách hiện kết quả là "Không
  hiện"; lượt làm con của Bài thi tổ hợp báo về lượt làm tổ hợp.
* `reason` bắt buộc, 5–500 ký tự; học viên không thấy `reason`, chỉ thấy câu đã
  được sửa đáp án và ngày sửa.
* Không sửa, không xoá dòng. Muốn quay về đáp án gốc thì tạo một bản `answer_key`
  mang đáp án gốc.
* Bản sửa không đổi câu trong ngân hàng và không đổi phiên bản khác của đề.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| quiz_version_id | BIGINT UNSIGNED NOT NULL | Phiên bản đề của câu. |
| quiz_version_question_id | BIGINT UNSIGNED NOT NULL | Câu của phiên bản được sửa đáp án. |
| correction_type | VARCHAR(20) NOT NULL | `full_credit`, `answer_key`. |
| correct_answer | JSON NULL | Đáp án thay thế, hình dạng của `correct_answer_snapshot`; NULL khi `full_credit`. |
| reason | VARCHAR(500) NOT NULL | Lý do sửa, người sửa ghi. |
| is_current | BOOLEAN NOT NULL DEFAULT true | Bản sửa đang có hiệu lực của câu. |
| current_flag | TINYINT UNSIGNED GENERATED ALWAYS AS (IF(is_current, 1, NULL)) STORED | Chỉ để chặn hai bản hiện hành. |
| applied_at | TIMESTAMP NULL | Lúc chấm lại xong; NULL = đang chấm lại. |
| changed_count | INT UNSIGNED NOT NULL DEFAULT 0 | Số câu trả lời đã đổi điểm. |
| kept_count | INT UNSIGNED NOT NULL DEFAULT 0 | Số câu trả lời giữ điểm sửa tay. |
| created_by | BIGINT UNSIGNED NOT NULL | Người sửa. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK chk_asm_vqc_type (correction_type IN ('full_credit','answer_key'));
CHECK chk_asm_vqc_answer ((correction_type = 'answer_key') = (correct_answer IS NOT NULL));
CHECK chk_asm_vqc_reason (CHAR_LENGTH(reason) >= 5);
```

Cột JSON trên MariaDB tự có `CHECK (json_valid(correct_answer))`. Dạng câu được
phép, `key` thuộc `options_snapshot` và "chỉ thêm đáp án chấp nhận" không viết
được bằng CHECK; service kiểm dưới khoá dòng câu của phiên bản.

## Indexes

```sql
UNIQUE uk_asm_vqc_current (customer_id, quiz_version_question_id, current_flag);
INDEX idx_asm_vqc_version (customer_id, quiz_version_id);
UNIQUE uk_asm_vqc_tenant (id, customer_id);
```

`uk_asm_vqc_tenant` để `core_assessment_gradings` tham chiếu bằng khoá kép.

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (quiz_version_id, customer_id) REFERENCES core_assessment_quiz_versions(id, customer_id);
FOREIGN KEY (quiz_version_question_id, customer_id) REFERENCES core_assessment_quiz_version_questions(id, customer_id);
FOREIGN KEY (created_by) REFERENCES users(id);
```

## Sample Data

`id=1, customer_id=1, quiz_version_id=2100, quiz_version_question_id=2217, correction_type=answer_key, correct_answer={"keys":[3]}, reason=Đánh nhầm đáp án B, đáp án đúng là C, is_current=true, applied_at=2026-12-02 08:05:11, changed_count=143, kept_count=0, created_by=20`
`id=2, customer_id=1, quiz_version_id=2100, quiz_version_question_id=2230, correction_type=full_credit, correct_answer=NULL, reason=Đề thiếu dữ kiện, is_current=true, applied_at=2026-12-02 08:07:40, changed_count=88, kept_count=2, created_by=20`

Hình dạng `correct_answer` của mẫu chỉ minh hoạ; hình dạng thật theo dạng câu như
ở [core_assessment_quiz_version_questions](core_assessment_quiz_version_questions.md).

## Design Notes

* Bảng riêng thay vì sửa `correct_answer_snapshot`: phiên bản đề bất biến (Design
  Rule 5 của [LF-Core-Assessment](../../core/LF-Core-Assessment.md)); đáp án lúc
  thi và mọi lần sửa đều còn dấu vết.
* Không chấm lại theo phiên bản mới của đề: khoá lựa chọn giữa hai phiên bản có
  thể khác nhau (Nối cặp, Sắp xếp xáo lại khi xuất bản).
* `quiz_version_id` lặp lại từ câu của phiên bản để lọc theo phiên bản không cần
  join và để khoá ngoại kép giữ đúng tenant.
* `applied_at`, `changed_count`, `kept_count` cho popup Sửa đáp án báo "đang chấm
  lại" và kết quả; không dùng để quyết định điểm. `changed_count` đếm bản ghi
  chấm `key_correction` của bản sửa, `kept_count` đếm câu trả lời đang giữ điểm
  sửa tay, cả hai tính lại khi chấm lại xong.
* Migration rollback xoá bảng chỉ khi chưa có dòng nào; đã có bản sửa thì từ chối
  (điểm đã đổi theo nó).
