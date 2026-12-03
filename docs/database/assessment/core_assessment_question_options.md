# Table: core_assessment_question_options

Version: 2.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-01

Document Path: database/assessment/core_assessment_question_options.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D7, 2026-11-27: cột
>   `media_file_id` (ảnh của lựa chọn), migration `2026_11_27_000200_add_assessment_formatted_content_and_images`.
> * ADR-0036 D8, 2026-11-27: cột `option_role`, `group_no`; Đúng / Sai cũ đổi sang
>   dạng ý, migration `2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.

## Purpose

Lựa chọn của câu trắc nghiệm / đúng-sai và danh sách đáp án chấp nhận của câu
`short_answer`.

## Relationships

`Question 1 → N Options`.

## Business Rules

* Option và Question phải cùng tenant; `locale` trùng locale của content.
* Điều kiện để câu chuyển `published`
  ([ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D5):

  | `question_type` | Options |
  |---|---|
  | `single_choice` | ≥ 2 lựa chọn, đúng 1 `is_correct` |
  | `multiple_choice` | ≥ 2 lựa chọn, ≥ 1 `is_correct` |
  | `true_false` | 1–6 ý `statement` (Amendment 2026-11-27, D8–D9) |
  | `short_answer` | ≥ 1 dòng, tất cả `is_correct = true`; mỗi dòng là một đáp án chấp nhận, không hiện cho học viên |
  | `essay`, `speaking` | không có option |

* `option_text` của lựa chọn đọc theo `content_format` của content cùng câu;
  đáp án chấp nhận là văn bản thuần (Amendment 2026-11-27, D7).
* `sort_order` duy nhất theo câu và locale; nhãn A/B/C do giao diện sinh theo
  thứ tự nếu `option_label` trống. Từ 2026-12-03 (Owner, rà UI form câu hỏi) ô
  "Đánh số" của câu trắc nghiệm ghi `option_label` cho lựa chọn (`choice`):
  `1`, `2`…; kiểu A, B, C để trống. Nhãn chụp vào
  `options_snapshot` khi xuất bản; Excel vẫn ghi đáp án bằng A–F theo vị trí.
* `is_correct` là đáp án soạn thảo, không bao giờ gửi cho học viên; bài đã làm
  đọc `correct_answer_snapshot` của phiên bản đề.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| question_id | BIGINT UNSIGNED NOT NULL | Câu hỏi. |
| locale | VARCHAR(10) NOT NULL | Locale. |
| option_text | TEXT NOT NULL | Nội dung lựa chọn hoặc đáp án chấp nhận. |
| option_label | VARCHAR(50) NULL | Nhãn A/B/C nếu muốn đặt tay. |
| is_correct | BOOLEAN NOT NULL DEFAULT false | Đáp án đúng. |
| sort_order | INT UNSIGNED NOT NULL DEFAULT 1 | Thứ tự. |
| feedback | TEXT NULL | Nhận xét khi chọn lựa chọn này (hiện theo `show_result_mode`). |
| metadata | JSON NULL | Thuộc tính mở rộng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Indexes

```sql
INDEX (customer_id, question_id, locale);
UNIQUE (customer_id, question_id, locale, sort_order);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (question_id, customer_id) REFERENCES core_assessment_questions(id, customer_id) ON DELETE CASCADE;
```

## Amendment 2026-11-27 (D7, Approved — Owner 2026-11-27) — ảnh trong lựa chọn

Thay dòng "`option_text` của lựa chọn là HTML làm sạch ở server" ở Business
Rules: `option_text` đọc theo `content_format` của
[content](core_assessment_question_contents.md) cùng câu; đáp án chấp nhận của
`short_answer` luôn là chữ thường. Thêm cột:

| Field | Type | Meaning |
|---|---|---|
| media_file_id | BIGINT UNSIGNED NULL | Ảnh kèm lựa chọn (D7.5), tối đa một. |

```sql
INDEX idx_asm_qo_media (customer_id, media_file_id);
FOREIGN KEY fk_asm_qo_media (media_file_id, customer_id) REFERENCES media_files(id, customer_id);
```

* Chỉ lựa chọn của dạng chọn do người soạn viết (`single_choice`,
  `multiple_choice`) có ảnh; Đúng / Sai và `short_answer` để NULL. Lựa chọn có
  thể chỉ có ảnh: `option_text` khi đó là chuỗi rỗng.
* Ảnh phải `ready` khi xuất bản câu và khi xuất bản đề, như ảnh đề bài.
* Ghi `media_file_usages` với `owner_type = assessment_question`,
  `owner_id` = câu, `usage_type = image` (chung khoá idempotent với ảnh đề bài).
  Gỡ ảnh khỏi một lựa chọn chỉ gỡ usage khi không còn chỗ nào trong câu dùng ảnh
  đó.
* Lưu câu vẫn ghi lại toàn bộ option (xoá rồi chèn); ảnh đi theo dòng option nên
  không mất khi đổi thứ tự.

## Amendment 2026-11-27 (D8–D9, Approved — Owner 2026-11-27) — đáp án của mọi dạng câu

Đã triển khai 2026-11-27: migration
`2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D8 (đợt 2).
Bảng này đã giữ cả lựa chọn lẫn đáp án chấp nhận; nay mỗi dòng ghi rõ vai trò
của nó, để các dạng mới đi chung một đường lưu và chụp snapshot.

### Cột mới

| Field | Type | Meaning |
|---|---|---|
| option_role | VARCHAR(20) NOT NULL DEFAULT 'choice' | Vai trò của dòng (bảng dưới). |
| group_no | SMALLINT UNSIGNED NULL | Số của ô trống (`fill_blank`) hoặc của cặp (`matching`). |

```sql
CHECK (option_role IN ('choice','statement','accepted','accepted_number',
                       'blank_accepted','blank_choice','match_left','match_right','order_item'));
CHECK (group_no IS NULL OR option_role IN ('blank_accepted','blank_choice','match_left','match_right'));
CHECK (group_no IS NOT NULL OR option_role NOT IN ('blank_accepted','blank_choice','match_left'));
CHECK (group_no IS NULL OR group_no >= 1);
CHECK (media_file_id IS NULL OR option_role = 'choice');
```

### Dòng của từng dạng

| `question_type` | `option_role` | `group_no` | `option_text` | `is_correct` | Giới hạn |
|---|---|---|---|---|---|
| `single_choice`, `multiple_choice` | `choice` | NULL | Lựa chọn | Lựa chọn đúng | Như cũ (2–20) |
| `true_false` | `statement` | NULL | Ý (có định dạng) | Ý này **Đúng** | 1–6 ý |
| `short_answer` kiểu chữ | `accepted` | NULL | Đáp án chấp nhận | luôn true | ≥ 1 |
| `short_answer` kiểu số | `accepted_number` | NULL | Số dạng chuẩn (`-12.5`) | luôn true | ≥ 1 |
| `fill_blank`, ô gõ | `blank_accepted` | Số ô | Đáp án chấp nhận của ô | luôn true | ≥ 1 mỗi ô |
| `fill_blank`, ô chọn | `blank_choice` | Số ô | Lựa chọn của ô | Lựa chọn đúng | 2–10 mỗi ô, đúng 1 |
| `matching`, vế trái | `match_left` | Số cặp | Vế trái | false | 2–10 cặp |
| `matching`, vế phải | `match_right` | Số cặp; NULL = mục gây nhiễu | Vế phải | false | 0–5 mục nhiễu |
| `ordering` | `order_item` | NULL | Mục | false | 2–10 mục |
| `essay`, `speaking` | — | — | không có dòng | — | — |

* **Đúng / Sai nhiều ý (D8.1):** đề bài là câu dẫn, mỗi ý là một dòng; nhãn
  a, b, c… do giao diện sinh theo `sort_order`. Câu chỉ một ý được để trống
  `option_text`: khi đó đề bài chính là ý cần nhận định (đúng như câu Đúng / Sai
  hiện nay). Câu nhiều ý thì mọi ý phải có chữ.
* **Đáp án số (D8.2):** người soạn gõ `0,5` hay `0.5` đều được; server lưu dạng
  chuẩn: dấu chấm thập phân, không dấu phân cách hàng nghìn, không số 0 thừa, tối
  đa 12 chữ số phần nguyên và 6 chữ số thập phân. Một câu không trộn `accepted` với `accepted_number`; kiểu của câu
  là vai trò của các dòng (câu nháp chưa có dòng nào thì form mở ở kiểu chữ). Sai
  số ở `core_assessment_questions.numeric_tolerance`. Chưa nhận phân số.
* **Điền chỗ trống (D8.3):** đề bài chứa ô `[[1]]`, `[[2]]`…; mọi số ô trong đề
  bài phải có dòng, mọi `group_no` phải có trong đề bài, đánh số liền từ 1, tối
  đa 20 ô. Mỗi ô chỉ một loại: toàn `blank_accepted` (ô gõ) hoặc toàn
  `blank_choice` (ô chọn). Đáp án ô gõ so như Đáp án ngắn kiểu chữ.
* **Nối cặp (D8.4):** mỗi số cặp có đúng một `match_left` và một `match_right`;
  học viên nối mỗi vế trái với một vế phải, một vế phải dùng tối đa một lần.
* **Sắp xếp (D8.4):** `sort_order` là thứ tự đúng.
* Lựa chọn và ý có định dạng theo `content_format` của câu; đáp án chấp nhận
  (`accepted`, `accepted_number`, `blank_accepted`) luôn là chữ thường.
* Đổi dạng câu thì service ghi lại toàn bộ dòng theo dạng mới (như hiện nay).
* Các giới hạn trên kiểm ở service khi chuyển `published`; câu nháp được thiếu.

### Dữ liệu cũ

* Migration đặt `option_role` cho dòng hiện có: `choice` cho trắc nghiệm,
  `accepted` cho `short_answer`.
* **Đúng / Sai cũ** (hai dòng cố định Đúng, Sai; dòng nào `is_correct` là đáp
  án) đổi thành **một ý không chữ**: `option_role = statement`,
  `option_text = ''`, `is_correct` = dòng Đúng có `is_correct` hay không. Câu
  nháp chưa chọn đáp án thì không còn dòng nào (form mở với một ý trống). Câu hiển
  thị và chấm như cũ; phiên bản đề đã xuất bản không đổi (giữ snapshot cũ, xem
  [quiz_version_questions](core_assessment_quiz_version_questions.md)).
* `down` đổi ngược câu một ý về hai dòng Đúng / Sai và từ chối chạy khi đã có câu
  nhiều ý hay dạng mới (không có cách lưu cũ tương ứng).

### Nhập / Xuất Excel (D8.7)

Giữ các cột hiện có, thêm "Mức độ nhận thức" và "Cách tính điểm" (xem
[questions](core_assessment_questions.md) Amendment D8–D9).

| Dạng | Cột A–F | Cột "Đáp án" |
|---|---|---|
| Đúng / Sai một ý | trống | `Đúng` / `Sai` như hiện nay |
| Đúng / Sai nhiều ý | các ý | Đ hoặc S theo thứ tự ý, ví dụ `Đ,S,Đ,S` |
| Đáp án ngắn kiểu số | trống | Dạng câu "Đáp án số"; đáp án, ví dụ `2,5`, có thể kèm sai số `2,5 ± 0,05` |
| Điền chỗ trống | trống | Mỗi ô một dòng: ô gõ `[1] Hà Nội \| Ha Noi`; ô chọn `[2] mèo \| *chó \| gà` (`*` đánh dấu lựa chọn đúng; ô chọn của câu nháp chưa đánh dấu: `[2]* mèo \| chó`) |

Nối cặp và Sắp xếp chỉ soạn bằng form: Nhập báo lỗi dòng; Xuất bỏ qua và báo số
câu bị bỏ qua.

## Sample Data

`id=1201, customer_id=1, question_id=100, locale=vi, option_role=choice, option_text=Thời tiết mùa thu, is_correct=true, sort_order=1`
`id=1210, customer_id=1, question_id=102, locale=vi, option_role=accepted, option_text=서울, is_correct=true, sort_order=1` (short_answer)

## Design Notes

Dùng chung bảng cho đáp án chấp nhận của `short_answer` để mọi đáp án tự chấm
đi một đường snapshot. Ảnh trong lựa chọn có từ Amendment 2026-11-27 (D7).
