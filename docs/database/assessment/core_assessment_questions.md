# Table: core_assessment_questions

Version: 2.5

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-22

Document Path: database/assessment/core_assessment_questions.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0027](../../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) D5,
>   2026-11-07: cột `allow_file_answer` ("Cho nộp tệp"), migration
>   `2026_11_07_000100_create_assessment_grader_assignment_tables`.
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D8, D9, 2026-11-27:
>   ba dạng câu mới, `scoring_method`, `cognitive_level`, `numeric_tolerance`.
> * ADR-0036 D6, D10.3, D10.4, 2026-11-27: giới hạn độ dài tự luận, thời gian
>   ghi âm, form theo bộ khung.
> * ADR-0036 Amendment 1.2, D10.6, 2026-11-27: giữ nguyên thứ tự lựa chọn; từ
>   2026-12-22 gồm cả Điền chỗ trống, migration
>   `2026_12_22_000100_widen_assessment_checked_and_keep_order_checks`.
> * ADR-0036 Amendment 1.3, D10.9, 2026-11-28: thời gian chuẩn bị trước khi nói.
> * [ADR-0042](../../adr/ADR-0042-Assessment-Question-Variants.md) D8, 2026-12-16: cột `variant_of_id` (câu tương đương). Migration
>   `2026_12_16_000100_add_assessment_question_variants`; ràng buộc đã thử trên MariaDB 11.4.

## Purpose

Câu hỏi nguồn do giáo viên hoặc admin soạn bằng form. Câu có thể đứng lẻ hoặc
thuộc một ngữ liệu, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D3–D5. Cột
`rubric_id` theo [ADR-0026](../../adr/ADR-0026-Assessment-Rubric.md) D3
(Approved 2026-11-06).

## Relationships

`Category 1 → N Questions`; `Passage 1 → N Questions`; `Rubric 1 → N Questions`;
`Question 1 → 1 Content` (giai đoạn 1); `Question 1 → N Options / Media`;
`Question 1 → N Quiz Questions / Quiz Version Questions` (lineage).

## Business Rules

* Question, Category, Passage và người tạo phải cùng tenant.
* Allowed `question_type`: `single_choice`, `multiple_choice`, `true_false`,
  `short_answer`, `essay`, `speaking`.
* Allowed `skill_type`: `reading`, `listening`, `writing`, `speaking`, `other`.
* Allowed `difficulty_level`: `easy`, `medium`, `hard`.
* Allowed `status`: `draft`, `published`, `archived`. `draft` có thể chưa đầy
  đủ; chuyển `published` phải hợp lệ theo dạng câu (xem
  `core_assessment_question_options`). Chỉ câu `published` được thêm vào đề và
  được xuất bản; `archived` không thêm vào đề mới.
* `passage_id` và `passage_sort_order` cùng có hoặc cùng NULL; thứ tự duy nhất
  trong ngữ liệu.
* Giáo viên chỉ xem và sửa câu do mình tạo; `customer_admin` xem và sửa mọi câu
  của tenant. Sửa không đổi `created_by`.
* Câu đã nằm trong bất kỳ phiên bản đề nào chỉ được lưu trữ, không xoá cứng.
  Câu chưa từng được xuất bản có thể xoá cứng nếu không nằm trong bản nháp đề nào.
* Câu là nguồn soạn thảo sửa được; sửa không làm đổi phiên bản đề hay bài đã làm.
* `rubric_id` chỉ cho `essay`, `speaking`; rubric cùng tenant. Gắn mới chỉ rubric
  `active` mà người sửa được dùng (ADR-0026 D2); giữ nguyên rubric đã gắn dù nó
  bị lưu trữ. Đổi dạng câu sang dạng khác thì service bỏ `rubric_id`.
* `allow_file_answer` (ADR-0027 D5) chỉ bật được cho `essay`; đổi dạng câu khỏi
  `essay` thì service đặt lại `false`. Nhập / Xuất Excel có cột "Cho nộp tệp";
  file thiếu cột coi là không.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| category_id | BIGINT UNSIGNED NULL | Danh mục. |
| passage_id | BIGINT UNSIGNED NULL | Ngữ liệu chứa câu; NULL = câu lẻ. |
| passage_sort_order | INT UNSIGNED NULL | Thứ tự trong ngữ liệu. |
| created_by | BIGINT UNSIGNED NOT NULL | Người tạo, quyết định quyền sửa của giáo viên. |
| updated_by | BIGINT UNSIGNED NULL | Người sửa gần nhất. |
| question_type | VARCHAR(30) NOT NULL | Dạng câu. |
| skill_type | VARCHAR(50) NULL | Kỹ năng. |
| difficulty_level | VARCHAR(20) NULL | Độ khó. |
| default_points | DECIMAL(8,2) NOT NULL DEFAULT 1.00 | Điểm mặc định khi thêm vào đề. |
| rubric_id | BIGINT UNSIGNED NULL | Tiêu chí chấm (ADR-0026); NULL = chấm một ô điểm. |
| allow_file_answer | BOOLEAN NOT NULL DEFAULT false | Cho nộp tệp cho câu tự luận (ADR-0027 D5). |
| status | VARCHAR(20) NOT NULL DEFAULT 'draft' | Lifecycle. |
| metadata | JSON NULL | Thuộc tính mở rộng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (question_type IN ('single_choice','multiple_choice','true_false','short_answer','essay','speaking'));
CHECK (skill_type IS NULL OR skill_type IN ('reading','listening','writing','speaking','other'));
CHECK (difficulty_level IS NULL OR difficulty_level IN ('easy','medium','hard'));
CHECK (status IN ('draft','published','archived'));
CHECK (default_points >= 0);
CHECK ((passage_id IS NULL) = (passage_sort_order IS NULL));
CHECK (rubric_id IS NULL OR question_type IN ('essay','speaking'));
CHECK (allow_file_answer = false OR question_type = 'essay');
```

## Indexes

```sql
INDEX (customer_id, category_id);
INDEX (customer_id, created_by);
INDEX (customer_id, status);
INDEX (customer_id, question_type);
INDEX (customer_id, skill_type, difficulty_level);
INDEX (customer_id, rubric_id);
UNIQUE (customer_id, passage_id, passage_sort_order);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (category_id, customer_id) REFERENCES core_assessment_categories(id, customer_id);
FOREIGN KEY (passage_id, customer_id) REFERENCES core_assessment_passages(id, customer_id);
FOREIGN KEY (rubric_id, customer_id) REFERENCES core_assessment_rubrics(id, customer_id);
FOREIGN KEY (created_by) REFERENCES users(id);
FOREIGN KEY (updated_by) REFERENCES users(id);
```

## Amendment 2026-11-27 (D8–D9, Approved — Owner 2026-11-27) — dạng câu mới, điểm từng phần, mức độ nhận thức

Đã triển khai 2026-11-27: migration
`2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D8, D9 (đợt 2).

### Dạng câu

`question_type` thêm ba giá trị. Người soạn thấy chín dạng; Đúng / Sai nhiều ý
và Đáp án số không phải giá trị mới mà là cách soạn mới của `true_false` và
`short_answer`:

| `question_type` | Tên trên giao diện | Thay đổi |
|---|---|---|
| `single_choice` | Trắc nghiệm một đáp án | Giữ |
| `multiple_choice` | Trắc nghiệm nhiều đáp án | Thêm điểm từng phần |
| `true_false` | Đúng / Sai | 1–6 ý, mỗi ý Đúng hoặc Sai (D8.1) |
| `short_answer` | Đáp án ngắn | Kiểu chữ hoặc kiểu số (D8.2) |
| `fill_blank` | Điền chỗ trống | Mới (D8.3) |
| `matching` | Nối cặp | Mới (D8.4) |
| `ordering` | Sắp xếp | Mới (D8.4) |
| `essay`, `speaking` | Tự luận, Nói | Giữ |

Cách lưu đáp án của từng dạng: xem
[core_assessment_question_options](core_assessment_question_options.md)
Amendment D8–D9.

### Cột mới

| Field | Type | Meaning |
|---|---|---|
| scoring_method | VARCHAR(30) NOT NULL DEFAULT 'all_or_nothing' | Cách tính điểm (D9): `all_or_nothing` Đúng hết mới có điểm, `per_part` Chia đều theo số ý đúng, `thpt_true_false` Thang THPT. |
| cognitive_level | VARCHAR(20) NULL | Mức độ nhận thức (D8.6): `recognition` nhận biết, `comprehension` thông hiểu, `application` vận dụng, `advanced_application` vận dụng cao. |
| numeric_tolerance | DECIMAL(12,4) NULL | Sai số cho phép của Đáp án số; NULL = phải bằng đúng. |

```sql
-- thay CHECK question_type cũ
CHECK (question_type IN ('single_choice','multiple_choice','true_false','short_answer',
                         'fill_blank','matching','ordering','essay','speaking'));
CHECK (scoring_method IN ('all_or_nothing','per_part','thpt_true_false'));
CHECK (scoring_method = 'all_or_nothing'
       OR question_type IN ('multiple_choice','true_false','fill_blank','matching','ordering'));
CHECK (scoring_method <> 'thpt_true_false' OR question_type = 'true_false');
CHECK (cognitive_level IS NULL OR cognitive_level IN
       ('recognition','comprehension','application','advanced_application'));
CHECK (numeric_tolerance IS NULL OR (numeric_tolerance >= 0 AND question_type = 'short_answer'));

INDEX idx_asm_q_cognitive (customer_id, cognitive_level);
```

### Quy tắc

* **Câu đã có giữ `all_or_nothing`** (giá trị mặc định khi thêm cột); không câu
  nào tự đổi cách tính điểm.
* **Câu mới soạn bằng form:** dạng nhiều ý mặc định `per_part`. Mặc định theo bộ
  khung (THPT dùng thang THPT cho Đúng / Sai 4 ý) có ở đợt 3; trước đó mọi câu
  mới dùng mặc định của bộ khung Tổng quát là chia đều (D9).
* `thpt_true_false` chỉ hợp lệ khi câu có đúng 4 ý; kiểm khi chuyển `published`
  và khi xuất bản đề. Câu nháp được lưu với số ý khác.
* `single_choice`, `short_answer`, `essay`, `speaking` luôn `all_or_nothing`;
  đổi sang các dạng này thì service đặt lại.
* `numeric_tolerance` chỉ có nghĩa khi đáp án của câu là số; đổi sang kiểu chữ
  hoặc dạng khác thì service đặt lại NULL.
* `cognitive_level` là trường phân loại cố định như kỹ năng và độ khó (D1.4):
  có bộ lọc ở danh sách câu hỏi, cột "Mức độ nhận thức" trong Nhập / Xuất Excel.
  Bộ khung quyết định trường nào hiện (D6) ở đợt 3; đợt 2 hiện cả ba trường.
* Nhập Excel: cột "Cách tính điểm" (Đúng hết / Chia đều / Lũy tiến; tên cũ Thang THPT vẫn đọc được) tuỳ chọn;
  file thiếu cột hoặc ô trống thì `all_or_nothing`, để file cũ nhập ra đúng như
  trước.

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — giới hạn khi làm bài, bộ khung

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D6, D10.3, D10.4 (đợt 3).

### Cột mới

| Field | Type | Meaning |
|---|---|---|
| answer_length_unit | VARCHAR(20) NULL | Đơn vị giới hạn độ dài câu tự luận: `words` số từ, `characters` số ký tự. NULL = không giới hạn. |
| answer_min_length | INT UNSIGNED NULL | Tối thiểu; NULL = không đặt. |
| answer_max_length | INT UNSIGNED NULL | Tối đa; NULL = không đặt. |
| recording_max_seconds | SMALLINT UNSIGNED NULL | Thời gian ghi âm tối đa của câu nói; NULL = không giới hạn. |

```sql
CHECK (answer_length_unit IS NULL OR answer_length_unit IN ('words','characters'));
CHECK ((answer_length_unit IS NULL) = (answer_min_length IS NULL AND answer_max_length IS NULL));
CHECK (answer_length_unit IS NULL OR question_type = 'essay');
CHECK (answer_min_length IS NULL OR answer_max_length IS NULL OR answer_min_length <= answer_max_length);
CHECK (answer_max_length IS NULL OR answer_max_length >= 1);
CHECK (recording_max_seconds IS NULL OR (recording_max_seconds BETWEEN 10 AND 1800 AND question_type = 'speaking'));
```

### Tự luận (D10.3)

* Người soạn chọn Số từ hoặc Số ký tự, rồi đặt tối thiểu, tối đa hoặc cả hai.
* **Số từ** là số chuỗi tách nhau bởi khoảng trắng (tiếng Việt đếm theo tiếng,
  như cách người Việt quen đếm "số chữ"). **Số ký tự** đếm cả khoảng trắng, bỏ
  khoảng trắng đầu cuối. Trình duyệt và server dùng cùng một cách đếm.
* Trang làm bài hiện bộ đếm và cảnh báo khi thiếu hoặc vượt; **không chặn lưu hay
  nộp**. Người chấm thấy số từ / ký tự và giới hạn cạnh bài làm.
* Đổi dạng câu khỏi `essay` thì service đặt lại NULL cả ba cột.

### Nói (D10.4)

* Trang làm bài hiện thời gian còn lại khi ghi âm; hết giờ tự dừng và lưu bản ghi.
  Học viên vẫn ghi lại được trước khi nộp; mỗi lần ghi có cùng giới hạn.
* Trình duyệt dừng ghi khi hết giờ. Server hiện không đọc thời lượng tệp lúc nhận
  (không có bước phân tích audio đồng bộ), nên đây không phải giới hạn tuyệt
  đối, giống số lần nghe; giới hạn dung lượng tệp hiện có vẫn áp dụng.
* Đổi dạng câu khỏi `speaking` thì service đặt lại NULL.

### Theo bộ khung (D6)

Không đổi cột. Bộ khung đang soạn (xem
[core_assessment_categories](core_assessment_categories.md) Amendment D3–D11)
quyết định ở form:

* Dạng câu đưa ra trước trong ô Dạng câu, kèm lối "Hiện tất cả dạng".
* Trường phân loại hiện trong form, bộ lọc và Excel: Ngoại ngữ kỹ năng + độ khó;
  Tiểu học, Tổng quát độ khó; THCS, THPT mức độ nhận thức. Trường bị ẩn giữ
  nguyên giá trị đã có; nhập Excel vẫn đọc mọi cột.
* Cách tính điểm mặc định của câu mới: THPT dùng `thpt_true_false` cho Đúng / Sai
  (form đặt 4 ý sẵn); các bộ khung khác như đợt 2.
* Danh mục chọn được trong form là danh mục thuộc bộ khung đang soạn, cộng lựa
  chọn không danh mục.

## Amendment 2026-11-27 (D10.6, Approved — Owner 2026-11-27) — giữ nguyên thứ tự lựa chọn

Đã làm 2026-11-27: migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`,
kiểm trên MariaDB 11.4; test `AssessmentShuffleAndLeavesTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.2, D10.6.3 (đợt 3A).

| Field | Type | Meaning |
|---|---|---|
| keep_option_order | TINYINT(1) NOT NULL DEFAULT 0 | Không trộn lựa chọn của câu này, kể cả khi đề bật "Trộn thứ tự lựa chọn". |

```sql
CHECK (keep_option_order IN (0,1));
CHECK (keep_option_order = 0 OR question_type IN ('single_choice','multiple_choice'));
```

* Dùng cho câu có lựa chọn kiểu "Tất cả các đáp án trên" hoặc giải thích nhắc
  tên lựa chọn ("đáp án A"). Ô hiện trong form câu trắc nghiệm, mặc định tắt.
* Đổi sang dạng câu khác thì service ghi 0.
* Chụp vào `question_snapshot.keep_option_order` khi xuất bản
  ([core_assessment_quiz_versions](core_assessment_quiz_versions.md) Amendment
  D10.6). Nhập / Xuất Excel đợt này không có cột này: câu nhập vào nhận 0.

### Bổ sung 2026-12-22 (Approved — Owner 2026-12-22) — gồm cả Điền chỗ trống

Từ 2026-12-03 danh sách của ô chọn trong Điền chỗ trống cũng bị trộn và form có ô
"Không đảo thứ tự lựa chọn trong các ô", nhưng ràng buộc cũ chặn khi lưu (lỗi
500). Thay `chk_asm_q_keep_order_type`:

```sql
CHECK (keep_option_order = 0 OR question_type IN ('single_choice','multiple_choice','fill_blank'));
```

* Rollback: `down()` từ chối khi còn câu `fill_blank` có `keep_option_order = 1`.

## Amendment 2026-11-28 (D10.9, Approved — Owner 2026-11-28) — thời gian chuẩn bị trước khi nói

Đã làm 2026-11-28: migration `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`,
kiểm trên MariaDB 11.4; test `AssessmentSpeakingOnceAndPrepareTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.3, D10.9 (đợt 3B).

| Field | Type | Meaning |
|---|---|---|
| prepare_seconds | SMALLINT UNSIGNED NULL | Số giây chuẩn bị trước khi ghi âm; NULL = không có. |

```sql
CHECK (prepare_seconds IS NULL OR (prepare_seconds BETWEEN 5 AND 600 AND question_type = 'speaking'));
```

* Ô "Thời gian chuẩn bị (giây)" hiện trong form câu Nói, cạnh "Thời gian ghi âm
  tối đa". Để trống là không có.
* Đổi dạng câu khỏi `speaking` thì service đặt lại NULL.
* Chụp vào `question_snapshot.prepare_seconds` khi xuất bản. Nhập / Xuất Excel
  đợt này không có cột này: câu nhập mới nhận NULL, câu đã có giữ giá trị.

## Amendment 2026-12-10 (ADR-0040 D6, Approved — Owner 2026-12-10) — Dùng chung

Theo [ADR-0040](../../adr/ADR-0040-Assessment-Shared-Bank.md): câu lẻ dùng chung
cho mọi giáo viên của trung tâm.

| Field | Type | Meaning |
|---|---|---|
| is_shared | BOOLEAN NOT NULL DEFAULT false | Câu lẻ dùng chung với giáo viên của trung tâm. Câu con theo ngữ liệu, luôn false. |
| shared_by | BIGINT UNSIGNED NULL | Người bật Dùng chung; NULL khi không dùng chung. |
| shared_at | TIMESTAMP NULL | Lúc bật Dùng chung; NULL khi không dùng chung. |

```sql
CONSTRAINT chk_asm_question_shared_lone CHECK (is_shared = false OR passage_id IS NULL);
CONSTRAINT chk_asm_question_shared_stamp CHECK ((is_shared = true) = (shared_at IS NOT NULL) AND (shared_at IS NULL) = (shared_by IS NULL));
INDEX idx_asm_questions_shared (customer_id, is_shared, status);
FOREIGN KEY (shared_by) REFERENCES users(id);
```

* Giáo viên được **dùng** câu của mình, câu lẻ `is_shared = true` và câu con của
  ngữ liệu dùng được; chỉ **sửa** câu của mình (ADR-0040 D3).
* Tắt Dùng chung đặt cả ba cột về false / NULL; câu đã nằm trong đề giữ nguyên.
* Dữ liệu có sẵn: false.

## Amendment 2026-12-16 (ADR-0042 D8.1; Approved — Owner 2026-12-16, sau rà kiến trúc) — câu tương đương

Đã triển khai 2026-12-16. Theo [ADR-0042](../../adr/ADR-0042-Assessment-Question-Variants.md): câu lẻ có thể có câu tương đương cùng dạng;
mỗi lượt Luyện tập, Bài tập chọn một câu trong nhóm cho vị trí của câu gốc.

| Field | Type | Meaning |
|---|---|---|
| variant_of_id | BIGINT UNSIGNED NULL | Câu gốc của câu tương đương này. NULL ở câu gốc và câu thường. |

```sql
CONSTRAINT chk_asm_question_variant_lone CHECK (variant_of_id IS NULL OR passage_id IS NULL);
CONSTRAINT chk_asm_question_variant_unshared CHECK (variant_of_id IS NULL OR is_shared = false);
INDEX idx_asm_questions_variant (customer_id, variant_of_id);
CONSTRAINT fk_asm_questions_variant FOREIGN KEY (variant_of_id, customer_id)
    REFERENCES core_assessment_questions(id, customer_id);
```

* Đặt sau `passage_sort_order`. Dữ liệu có sẵn NULL.
* Không có CHECK `variant_of_id <> id`: MariaDB 11.4 không cho CHECK dùng cột
  `AUTO_INCREMENT` (lỗi 1901, đã thử 2026-12-16). Quy tắc một tầng ở ứng dụng chặn
  cả câu tự trỏ.
* Khoá ngoại kép giữ câu gốc cùng tenant. Không `ON DELETE`: xoá câu gốc là xoá
  **cả nhóm** trong một transaction, có câu đã dùng thì chặn (ADR-0042 D9.1); câu tương đương
  xoá trước câu gốc, bằng câu lệnh riêng: một `DELETE … WHERE id IN (gốc, tương
  đương)` bị khoá ngoại chặn (lỗi 1451, đã thử trên MariaDB 11.4).
* Kiểm ở ứng dụng (CHECK không so được hai dòng): câu gốc là câu lẻ, có
  `variant_of_id` NULL (một tầng); câu tương đương cùng `question_type` với câu
  gốc; một nhóm tối đa 20 câu (câu gốc + 19); câu gốc có câu tương đương thì không
  đổi `question_type`.
* Câu tương đương không có chia sẻ riêng (`is_shared` luôn false, không có dòng
  [core_assessment_shares](core_assessment_shares.md)): ai dùng được câu gốc thì
  dùng được cả nhóm; chỉ người sửa được câu gốc mới tạo, gắn, tách, sửa, xoá câu
  tương đương (ADR-0042 D3.4, D4), như câu con theo ngữ liệu.
* Gắn câu có sẵn làm câu tương đương: câu đó phải là câu lẻ, không có câu tương
  đương, không nằm trong bản nháp của đề nào (`core_assessment_quiz_questions`);
  dòng chia sẻ của nó bị xoá, `is_shared` về false. Tách khỏi nhóm đặt
  `variant_of_id` về NULL, mức Chỉ mình tôi.
* Danh sách câu hỏi và các bộ chọn (Thêm câu hỏi, Ghép tự động, kho Bốc câu mỗi
  lượt) lọc `variant_of_id IS NULL` (ADR-0042 D4.3); chỉ mục
  `idx_asm_questions_variant` phục vụ đếm và liệt kê nhóm của câu gốc.

## Sample Data

`id=100, customer_id=1, category_id=3, passage_id=50, passage_sort_order=1, created_by=20, question_type=single_choice, skill_type=reading, difficulty_level=medium, default_points=2.50, status=published`
`id=101, customer_id=1, category_id=3, passage_id=NULL, created_by=20, question_type=essay, skill_type=writing, difficulty_level=hard, default_points=10.00, rubric_id=4000, status=published`

## Design Notes

So với ADR-0003: bỏ `question_bank_id` (Question Bank hoãn); thêm danh mục,
ngữ liệu, `updated_by`; `listening` chuyển hẳn sang `skill_type`; độ khó cố định
3 mức để lọc và đề động sau này không phải so chuỗi. Không cần Question Version:
`core_assessment_quiz_version_questions` giữ snapshot.
