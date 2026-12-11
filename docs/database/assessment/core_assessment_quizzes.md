# Table: core_assessment_quizzes

Version: 2.4

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-11

Document Path: database/assessment/core_assessment_quizzes.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D3, D10.1, D11, 2026-11-27:
>   chế độ `practice`, `max_attempts` NULL, `listen_limit`, mẫu đề, nhân bản đề,
>   migration `2026_11_27_000400_add_assessment_modes_frameworks_and_templates`.
> * ADR-0036 D5, 2026-11-27: Bài thi tổ hợp (`quiz_kind`), migration
>   `2026_11_27_000600_create_assessment_composite_exams`.
> * ADR-0036 Amendment 1.2, D10.6, 2026-11-27: `shuffle_questions`, `shuffle_options`,
>   migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`.
> * ADR-0036 Amendment 1.3, D10.8, 2026-11-28: `record_once`, migration
>   `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`.

> **Liên quan — [ADR-0027](../../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) D2 (Approved 2026-11-07):** "Giao chấm đề" nằm ở
> [core_assessment_grader_scopes](core_assessment_grader_scopes.md). Bảng này
> không đổi schema.

## Purpose

Bản nháp đề / bài tập: tài sản độc lập của tenant, sửa được, dùng lại được, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D6. Học viên
không bao giờ làm bài trực tiếp trên bản nháp; họ làm trên một phiên bản đã xuất
bản (`core_assessment_quiz_versions`).

## Relationships

`Category 1 → N Quizzes`; `Quiz 1 → N Sections / Quiz Questions` (bản nháp);
`Quiz 1 → N Quiz Versions`; `Quiz 1 → N Registrations`.

## Business Rules

* Quiz, Category và người tạo phải cùng tenant.
* Đề và bài tập là cùng một thực thể. Allowed `assessment_type`: `exercise`,
  `exam`, `practice` (ba chế độ, xem Amendment D3–D11 bên dưới).
  `duration_minutes` NULL = không giới hạn thời gian.
* Allowed `show_result_mode`: `immediately`, `after_grading`, `score_only`,
  `hidden`.
* Allowed `status`: `draft` (chưa có phiên bản), `published` (có ít nhất một
  phiên bản), `archived` (không ghi danh mới; ghi danh và bài đã có giữ nguyên).
* Sửa bản nháp (cài đặt, phần, câu) không đổi phiên bản đã có; phải *Xuất bản*
  để tạo phiên bản mới. `content_updated_at` cập nhật mỗi lần sửa bản nháp để
  giao diện báo "có thay đổi chưa xuất bản" khi lớn hơn `published_at` của
  phiên bản hiện hành.
* `registration_open = true` chỉ khi đề có `current_version_id` và không
  `archived`. Đề mở đăng ký hiện ở mục *Assessments* của website tenant chỉ với
  thông tin giới thiệu (tên, mô tả, loại, thời gian, số câu, số lượt), không có
  câu hỏi hay đáp án.
* Giáo viên chỉ xem và sửa đề do mình tạo; `customer_admin` xem và sửa mọi đề
  của tenant. Sửa không đổi `created_by`.
* Đề đã có phiên bản chỉ được lưu trữ, không xoá cứng.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| category_id | BIGINT UNSIGNED NULL | Danh mục. |
| created_by | BIGINT UNSIGNED NOT NULL | Người tạo. |
| updated_by | BIGINT UNSIGNED NULL | Người sửa gần nhất. |
| title | VARCHAR(255) NOT NULL | Tên đề. |
| description | TEXT NULL | Giới thiệu đề. |
| assessment_type | VARCHAR(20) NOT NULL DEFAULT 'exercise' | Bài tập / đề thi. |
| duration_minutes | INT UNSIGNED NULL | Giới hạn thời gian. |
| max_attempts | INT UNSIGNED NOT NULL DEFAULT 1 | Số lượt cho mỗi ghi danh. |
| pass_score_percentage | DECIMAL(5,2) NULL | Ngưỡng đạt; NULL = không xét đạt. |
| show_result_mode | VARCHAR(20) NOT NULL DEFAULT 'after_grading' | Cách hiện kết quả. |
| registration_open | BOOLEAN NOT NULL DEFAULT false | Cho học viên tự đăng ký. |
| current_version_id | BIGINT UNSIGNED NULL | Phiên bản hiện hành. |
| content_updated_at | TIMESTAMP NULL | Lần sửa bản nháp gần nhất. |
| status | VARCHAR(20) NOT NULL DEFAULT 'draft' | Lifecycle. |
| metadata | JSON NULL | Cấu hình mở rộng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (assessment_type IN ('exercise','exam'));
CHECK (duration_minutes IS NULL OR duration_minutes >= 1);
CHECK (max_attempts >= 1);
CHECK (pass_score_percentage IS NULL OR (pass_score_percentage >= 0 AND pass_score_percentage <= 100));
CHECK (show_result_mode IN ('immediately','after_grading','score_only','hidden'));
CHECK (status IN ('draft','published','archived'));
CHECK ((status = 'draft') = (current_version_id IS NULL));
CHECK (registration_open = 0 OR (current_version_id IS NOT NULL AND status <> 'archived'));
```

## Indexes

```sql
INDEX (customer_id, category_id);
INDEX (customer_id, created_by);
INDEX (customer_id, status);
INDEX (customer_id, registration_open, status);
UNIQUE (id, customer_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (category_id, customer_id) REFERENCES core_assessment_categories(id, customer_id);
FOREIGN KEY (current_version_id, customer_id) REFERENCES core_assessment_quiz_versions(id, customer_id);
FOREIGN KEY (created_by) REFERENCES users(id);
FOREIGN KEY (updated_by) REFERENCES users(id);
```

`current_version_id` và `core_assessment_quiz_versions.quiz_id` tham chiếu vòng;
migration tạo khoá `current_version_id` sau khi tạo bảng versions.

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — ba chế độ, số lần nghe, mẫu đề, nhân bản

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D3, D10.1,
D11 (đợt 3).

### Cột đổi và cột mới

| Field | Type | Meaning |
|---|---|---|
| assessment_type | VARCHAR(20) NOT NULL DEFAULT 'exercise' | Chế độ: `exercise` Bài tập, `exam` Đề thi, `practice` Luyện tập. |
| max_attempts | INT UNSIGNED NULL DEFAULT 1 | Số lượt mỗi ghi danh; NULL = không giới hạn. |
| listen_limit | TINYINT UNSIGNED NULL | Số lần nghe mỗi audio trong một lượt làm (D10.1); NULL = không giới hạn. |

```sql
-- thay CHECK assessment_type và max_attempts cũ
CHECK (assessment_type IN ('exercise','exam','practice'));
CHECK (max_attempts IS NULL OR max_attempts >= 1);
CHECK (listen_limit IS NULL OR listen_limit BETWEEN 1 AND 10);
```

### Ba chế độ (D3)

Chọn chế độ trong form thì các ô điền sẵn theo bảng dưới; người soạn vẫn sửa
được, trừ hai mục khoá.

| | Bài tập | Đề thi | Luyện tập |
|---|---|---|---|
| `duration_minutes` | NULL | bắt buộc (gợi ý 60) | NULL |
| `max_attempts` | 3 | 1 | NULL |
| `show_result_mode` | `immediately` | `after_grading` | `immediately` |
| `listen_limit` | NULL | 2 | NULL |
| Kiểm tra từng câu (D10.5) | Không | Không | Có |
| Tính vào Kết quả học tập | Có | Có | Không |

* **Khoá 1 — Đề thi luôn có giờ.** Service từ chối lưu và xuất bản đề `exam` khi
  `duration_minutes` NULL. Không thêm CHECK ở database: dữ liệu hiện có còn đề
  thi không giờ (dev: 1 bản nháp, 3 phiên bản); phiên bản đã xuất bản giữ nguyên,
  bản nháp phải đặt giờ trước lần xuất bản sau.
* **Khoá 2 — Luyện tập không tính vào Kết quả học tập.** Trang Kết quả học tập
  (ADR-0031) bỏ qua lượt làm của phiên bản `practice`; không có cột cờ riêng.
* **Luyện tập** chỉ đến tay học viên qua *Mở đăng ký* hoặc được cấp; không chọn
  được trong hoạt động Quiz của khoá học (ADR-0032), vì hoạt động đó tính vào
  tiến độ. Đổi đề đang là hoạt động Quiz sang Luyện tập thì service từ chối.
* **`max_attempts` NULL** dùng được ở cả ba chế độ (mặc định chỉ Luyện tập). Ghi
  danh không bao giờ chuyển `exhausted` khi phiên bản không giới hạn (xem
  [core_assessment_quiz_registrations](core_assessment_quiz_registrations.md)).
* Đổi chế độ của đề đã xuất bản là thay đổi bản nháp: tới học viên khi xuất bản
  lại; lượt làm đã có giữ chế độ của phiên bản nó khoá.
* Trang công khai *Bài thi* và danh sách Đề / Bài tập có thêm nhãn và bộ lọc
  Luyện tập.

### Số lần nghe (D10.1)

`listen_limit` áp cho mọi audio của đề (`prompt_audio` của câu và ngữ liệu), chụp
vào phiên bản. Server đếm ở
[core_assessment_attempt_media_plays](core_assessment_attempt_media_plays.md).
Ô hiện trong form đề theo công cụ của bộ khung (Ngoại ngữ, Tổng quát; xem
[core_assessment_categories](core_assessment_categories.md) Amendment D3–D11);
ở bộ khung khác ô tắt (không gửi, lưu NULL) trừ khi đề đã có giới hạn. Trang đề
chỉ hiện dòng Số lần nghe khi đề có audio. Đề không có audio thì giá trị không
có tác dụng: server chỉ đếm `prompt_audio`.

### Tạo đề từ mẫu (D11)

* Mẫu đề là dữ liệu hệ thống trong code (registry `QuizTemplates`), không phải
  bảng (D1 quy tắc 5). Mỗi mẫu có: bộ khung, chế độ, `duration_minutes`,
  `listen_limit`, danh sách phần với tên, kỹ năng và chỉ tiêu.
* "Tạo đề" mở danh sách mẫu của bộ khung đang soạn, đứng đầu là Đề trống
  (Tổng quát thấy mọi mẫu). Chọn mẫu thì form đề mở với cài đặt và tên của mẫu;
  lưu form thì service tạo bản nháp trong một transaction: dòng đề với cài đặt
  của form, các phần với chỉ tiêu (cột `quota_*` của
  [core_assessment_quiz_sections](core_assessment_quiz_sections.md)). Không tạo
  câu hỏi.
* Đề không lưu nó đến từ mẫu nào: dựng xong thì đề tự do (D11.3); chỉ tiêu ở từng
  phần sửa hoặc xoá được.
* Mẫu đợt này: Đề trống; Kiểm tra 15 phút, Kiểm tra giữa kỳ / cuối kỳ (THCS,
  THPT); Tốt nghiệp THPT theo từng môn; Phiếu bài tập (Tiểu học); TOPIK I (Ngoại
  ngữ). Đánh giá năng lực kiểu HSA cần Bài thi tổ hợp, làm ở đợt 5. Số câu và
  thời lượng của mẫu kỳ thi lấy theo cấu trúc chính thức đã công bố; nội dung
  từng mẫu ghi ở `LF-Core-Assessment.md` khi triển khai.

### Nhân bản đề (D11.4)

* "Nhân bản" trên danh sách đề và trang đề, hai lựa chọn: **Kèm câu hỏi** (chép
  cài đặt, phần, chỉ tiêu và các dòng `quiz_questions` trỏ về cùng câu trong ngân
  hàng) hoặc **Chỉ khung** (chép cài đặt, phần và chỉ tiêu). Không chép câu hỏi,
  ngữ liệu, phiên bản, ghi danh, người chấm.
* Bản sao là đề mới `draft` của người nhân bản (`created_by`), tên "Bản sao của
  …", `registration_open = false`, cùng danh mục.
* Ai được nhân bản: người xem được đề nguồn (admin mọi đề, giáo viên đề mình
  tạo). Kèm câu hỏi thì mọi câu, ngữ liệu phải còn dùng được (không `archived`);
  câu không còn dùng được bị bỏ và báo số câu bị bỏ.
* Không cần cột mới: bản sao không giữ liên kết với đề nguồn.

## Amendment 2026-11-27 (D5, Approved — Owner 2026-11-27) — Bài thi tổ hợp

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D5 (đợt 5). Bài thi tổ hợp là một dòng của bảng này để dùng chung
ghi danh, mở đăng ký, Lượt giao, số lượt và cách hiện kết quả (D5.7). Cấu trúc
của nó là các chặng ([core_assessment_quiz_stages](core_assessment_quiz_stages.md),
[core_assessment_quiz_stage_items](core_assessment_quiz_stage_items.md)), không
có phần và câu.

| Field | Type | Meaning |
|---|---|---|
| quiz_kind | VARCHAR(20) NOT NULL DEFAULT 'single' | `single`: đề đơn; `composite`: Bài thi tổ hợp. |

```sql
CHECK chk_asm_quiz_kind (quiz_kind IN ('single','composite'));
-- D5.7: chỉ ở chế độ Đề thi; giờ đặt ở chặng; số lần nghe theo đề thành phần
CHECK chk_asm_quiz_composite (quiz_kind = 'single' OR (assessment_type = 'exam' AND duration_minutes IS NULL AND listen_limit IS NULL));
INDEX idx_asm_quiz_kind (customer_id, quiz_kind, status);
```

* Mọi đề đã có là `single`. `quiz_kind` chọn khi tạo, không đổi sau đó.
* Đề `composite` không có phần (không tạo phần mặc định), không dùng mẫu đề,
  Ghép tự động hay nhân bản trong đợt này; `max_attempts`,
  `pass_score_percentage`, `show_result_mode`, `registration_open`, danh mục
  dùng như đề đơn. Xuất bản cần ít nhất một chặng, mỗi chặng đủ đề theo luật của
  chặng, mọi đề thành phần đang `published`.
* Đề thành phần chỉ là đề `single`, không ở chế độ Luyện tập.
* Lưu trữ một đề đơn đang nằm trong bản nháp tổ hợp: được phép; tổ hợp không
  xuất bản được cho tới khi gỡ đề đó. Phiên bản tổ hợp đã xuất bản không bị ảnh
  hưởng.
* Đề `composite` chưa gắn được vào khoá học (hoạt động Quiz, ADR-0032).

### Điểm Owner xác nhận khi duyệt (2026-11-27, "Duyệt, làm tiếp")

1. Bài thi tổ hợp nằm cùng danh sách Đề / Bài tập (cột hoặc bộ lọc loại, nút
   "Tạo bài thi tổ hợp"); dùng chung ghi danh, mở đăng ký, Lượt giao; chưa gắn
   vào khoá học.
2. Đề thành phần: đề đơn đã xuất bản ở chế độ Bài tập hoặc Đề thi (không Luyện
   tập, không lồng tổ hợp); một đề chỉ xuất hiện một lần trong tổ hợp; chặng cố
   định đúng một đề; chặng tự chọn có 2–10 đề, chọn 1 ≤ K < N; tối đa 10 chặng.
3. Chặng tự chọn bắt buộc có điểm quy đổi, để tổng điểm như nhau dù thí sinh
   chọn đề nào; chặng cố định không đặt thì tính điểm gốc.
4. Kết quả hiện theo cách hiện kết quả của tổ hợp. Kết quả & Chấm bài có một
   dòng cho lượt làm tổ hợp (điểm từng chặng, tổng); bài của từng đề thành phần
   chấm như bài thường, vẫn vào tab Chờ chấm kèm tên tổ hợp và chặng. Lượt làm
   trong tổ hợp không tính vào Thống kê của đề thành phần (giờ khác).
5. Vắng mặt: chặng cố định tự bắt đầu, bài trống 0 điểm; chặng tự chọn chưa chọn
   khi hết giờ thì 0 điểm; quay lại giữa chặng vẫn làm phần giờ còn lại.

## Amendment 2026-11-27 (D10.6, Approved — Owner 2026-11-27) — trộn thứ tự câu và lựa chọn

Đã làm 2026-11-27: migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`,
kiểm trên MariaDB 11.4; test `AssessmentShuffleAndLeavesTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.2, D10.6 (đợt 3A).

| Field | Type | Meaning |
|---|---|---|
| shuffle_questions | TINYINT(1) NOT NULL DEFAULT 0 | Trộn thứ tự câu trong từng phần, riêng cho mỗi lượt làm. |
| shuffle_options | TINYINT(1) NOT NULL DEFAULT 0 | Trộn thứ tự lựa chọn của câu trắc nghiệm, riêng cho mỗi lượt làm. |

```sql
CHECK (shuffle_questions IN (0,1));
CHECK (shuffle_options IN (0,1));
```

* Chọn chế độ thì form điền sẵn: Đề thi bật cả hai; Bài tập, Luyện tập tắt cả
  hai. Người soạn đổi được ở mọi chế độ.
* Đề `composite` luôn 0 và form không hiện hai ô: mỗi đề thành phần dùng cài đặt
  của phiên bản đã chốt. Service ghi 0 khi lưu đề tổ hợp.
* Đề đã có nhận 0 (migration không bật cho đề cũ, kể cả Đề thi). Đổi cài đặt là
  thay đổi bản nháp, tới học viên khi xuất bản lại.
* Nhân bản đề chép hai cột. Mẫu đề (D11) chỉ mang chế độ; hai ô điền theo chế độ.
* ADR-0003 có `shuffle_sections`, `shuffle_questions`; ADR-0025 bỏ ở giai đoạn 1
  (Design Notes). Amendment này thêm lại `shuffle_questions` với nghĩa "trong
  từng phần"; không trộn thứ tự các phần.

## Amendment 2026-11-28 (D10.8, Approved — Owner 2026-11-28) — chỉ ghi âm một lần

Đã làm 2026-11-28: migration `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`,
kiểm trên MariaDB 11.4; test `AssessmentSpeakingOnceAndPrepareTest`.

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.3, D10.8 (đợt 3B).

| Field | Type | Meaning |
|---|---|---|
| record_once | TINYINT(1) NOT NULL DEFAULT 0 | Mỗi câu Nói của lượt làm chỉ lưu một bản ghi: không ghi lại, không chọn tệp. |

```sql
CHECK (record_once IN (0,1));
```

* Chọn chế độ thì form điền sẵn: Đề thi bật; Bài tập, Luyện tập tắt. Người soạn
  đổi được ở mọi chế độ. Như "Số lần nghe", ô chỉ hiện khi bộ khung có công cụ
  ghi âm (Ngoại ngữ, Tổng quát) hoặc đề đã bật; ô ẩn thì lưu 0.
* Đề `composite` luôn 0 và form không hiện ô: mỗi đề thành phần dùng cài đặt của
  phiên bản đã chốt. Service ghi 0 khi lưu đề tổ hợp.
* Đề đã có nhận 0 (migration không bật cho đề cũ, kể cả Đề thi). Đổi cài đặt là
  thay đổi bản nháp, tới học viên khi xuất bản lại.
* Nhân bản đề chép cột. Mẫu đề (D11) chỉ mang chế độ; ô điền theo chế độ.
* Đề không có câu Nói vẫn lưu được giá trị; không có tác dụng.

## Amendment 2026-12-08 (ADR-0036 Amendment 1.20, D5.12, Approved — Owner 2026-12-08) — cách tính tổng của Bài thi tổ hợp

Đã làm 2026-12-08: migration `2026_12_08_000100_add_assessment_composite_scoring`, kiểm trên MariaDB 11.4.

| Field | Type | Meaning |
|---|---|---|
| total_method | VARCHAR(20) NULL | Bài thi tổ hợp: `sum` cộng điểm chặng, `average` trung bình; NULL ở đề đơn. |
| total_rounding | DECIMAL(3,2) NULL | Làm tròn tổng đến bội `0.25`, `0.50`, `1.00`, điểm giữa làm tròn lên; NULL = không làm tròn. |

```sql
CHECK chk_asm_quiz_total_method (total_method IS NULL OR total_method IN ('sum','average'));
CHECK chk_asm_quiz_total_rounding (total_rounding IS NULL OR total_rounding IN (0.25, 0.50, 1.00));
```

* Đặt sau cột `quiz_kind`. Đề `composite` có sẵn nhận `sum`; đề `single` giữ NULL. Tạo bài thi tổ hợp
  mới nhận `sum`, kiểm ở ứng dụng (`total_method` NOT NULL khi `quiz_kind = composite`).
* `total_rounding` chỉ có ở đề `composite`.

## Amendment 2026-12-10 (ADR-0036 Amendment 1.22, D9.8, Approved — Owner 2026-12-10) — thang xếp loại

| Field | Type | Meaning |
|---|---|---|
| grade_scale | JSON NULL | Thang xếp loại của bản đang soạn: các dòng "Từ điểm → Xếp loại"; NULL = không xếp loại. |

* JSON là mảng dòng tăng dần theo `from`: `[{"from":0,"label":"Kém"},{"from":3.5,"label":"Yếu"},{"from":5,"label":"Trung bình"},{"from":6.5,"label":"Khá"},{"from":8,"label":"Giỏi"}]`.
* Kiểm ở ứng dụng (cột JSON tự có `json_valid`): 2–20 dòng; dòng đầu `from = 0`; `from` tăng dần,
  ≥ 0, tối đa hai chữ số thập phân; `label` 1–50 ký tự sau khi bỏ khoảng trắng hai đầu, không trùng
  nhau (không phân biệt hoa thường) trong một thang.
* Đặt sau `total_rounding`. Áp cho mọi chế độ và cho `quiz_kind = composite`. Dữ liệu có sẵn NULL.
* Đổi thang là thay đổi chưa xuất bản (so với `grade_scale` của phiên bản hiện hành). Nhân bản đề
  chép cột. "Chép thang từ đề khác" chỉ đọc đề cùng `customer_id` mà người soạn mở được.

## Amendment 2026-12-10 (ADR-0039 D7, Approved — Owner 2026-12-10) — bảng luật Bốc câu mỗi lượt

| Field | Type | Meaning |
|---|---|---|
| draw_rules | JSON NULL | Bảng luật của bản nháp (ADR-0039). NULL = Câu cố định; mảng = Bốc câu mỗi lượt (`[]` = chưa có dòng). |

* JSON là mảng dòng theo thứ tự: `[{"category_id":12,"difficulty":"hard","skill":null,"count":4,"points":"1.00"}]`.
  `category_id` NULL = mọi danh mục (có danh mục thì tính cả danh mục con); `difficulty` trong
  `easy, medium, hard` hoặc NULL; `skill` trong `reading, listening, writing, speaking, other` hoặc NULL.
* Kiểm ở ứng dụng (cột JSON tự có `json_valid`): 0–20 dòng; `count` 1–200, tổng `count` ≤ 200;
  `points` > 0, ≤ 1000, tối đa hai chữ số thập phân; `category_id` là danh mục cùng `customer_id`.
* Chỉ `quiz_kind = single`, không `assessment_type = exam` (kiểm ở ứng dụng). Có `draw_rules` thì
  bản nháp không có câu (`core_assessment_quiz_questions`); đổi cách chỉ khi câu hoặc luật trống.
* Đặt sau `grade_scale`. Dữ liệu có sẵn NULL. Đổi luật là thay đổi chưa xuất bản. Nhân bản đề chép cột.

## Amendment 2026-12-11 (ADR-0041 Amendment 1.1, Approved — Owner 2026-12-11) — Chia sẻ ba mức

Theo [ADR-0041](../../adr/ADR-0041-Resource-Sharing-Levels.md) D7: đề đơn có ba mức
Chỉ mình tôi / Người được chọn / Cả trung tâm. Cột dưới đây là Cả trung tâm; Người
được chọn là các dòng [`core_assessment_shares`](core_assessment_shares.md) có
`quiz_id`. Migration `2026_12_11_000200_add_quiz_rubric_sharing`.

| Field | Type | Meaning |
|---|---|---|
| is_shared | BOOLEAN NOT NULL DEFAULT false | Cả trung tâm: mọi giáo viên của trung tâm dùng được. |
| shared_by | BIGINT UNSIGNED NULL | Người đặt Cả trung tâm; NULL khi không ở mức đó. |
| shared_at | TIMESTAMP NULL | Lúc đặt Cả trung tâm; NULL khi không ở mức đó. |

```sql
CONSTRAINT chk_asm_quiz_shared_stamp CHECK ((is_shared = true) = (shared_at IS NOT NULL) AND (shared_at IS NULL) = (shared_by IS NULL));
INDEX idx_asm_quizzes_shared (customer_id, is_shared, status);
FOREIGN KEY fk_asm_qz_shared_by (shared_by) REFERENCES users(id);
```

* Giáo viên **dùng** (giao, Xem thử, Nhân bản) đề của mình và đề **đã xuất bản**
  của người khác ở mức Cả trung tâm hoặc chọn mình; chỉ **sửa** đề của mình.
* Bài thi tổ hợp (`quiz_kind = 'composite'`) dùng cùng cột từ ADR-0041 Amendment
  1.2 (2026-12-11): người nhận chỉ giao. Migration
  `2026_12_11_000300_share_composite_quizzes` (không đổi cột) đặt Bài thi tổ hợp
  đã xuất bản của quản trị `is_shared = true`.
* Nhân bản đề tạo đề Chỉ mình tôi. Thu hẹp chia sẻ không đụng lượt giao đã tạo.
* Dữ liệu có sẵn: đề đơn và Bài thi tổ hợp đã xuất bản của quản trị nhận
  `is_shared = true` (`shared_by = created_by`); còn lại false.

## Sample Data

`id=2000, customer_id=1, category_id=1, created_by=20, title=TOPIK I - Đề 01, assessment_type=exam, duration_minutes=60, max_attempts=2, pass_score_percentage=70.00, show_result_mode=after_grading, registration_open=true, current_version_id=2500, status=published, listen_limit=2`
`id=2001, customer_id=1, category_id=1, created_by=20, title=Luyện nghe TOPIK - Bài 3, assessment_type=practice, duration_minutes=NULL, max_attempts=NULL, show_result_mode=immediately, registration_open=true, status=published, listen_limit=NULL`

## Design Notes

So với ADR-0003: bỏ `product_id`, `template_version_id`, `version_activity_id`
(gắn khoá học làm sau), `total_points` (tính từ câu; giá trị chốt nằm ở phiên
bản), `shuffle_sections`, `shuffle_questions` (không trộn ở giai đoạn 1). Bảng
không còn là snapshot bất biến; vai trò đó chuyển sang
`core_assessment_quiz_versions`.
