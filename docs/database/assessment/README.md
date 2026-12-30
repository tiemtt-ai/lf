# MIỀN NGHIỆP VỤ ASSESSMENT

Version: 2.3

Document Status: Approved

Implementation Status: Partial

Last Updated: 2026-12-29

Document Path: database/assessment/README.md

> Thiết kế theo [ADR-0003](../../adr/ADR-0003-Assessment-Foundation.md) và
> [ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) (Approved
> 2026-11-06). Owner duyệt tài liệu bảng giai đoạn 1 trong hội thoại ngày
> 2026-11-06 (không lập tài liệu Architecture Review riêng, như tiền lệ
> ADR-0021). Migration giai đoạn 1 đã có
> (`2026_11_06_000100`–`000300`), kiểm trên MariaDB 11.4; service, route và giao
> diện đã có (xem Implementation Status của
> [LF-Core-Assessment](../../core/LF-Core-Assessment.md)). Implementation Status
> giữ `Partial` vì còn bảng hoãn.
>
> **Rubric ([ADR-0026](../../adr/ADR-0026-Assessment-Rubric.md), Approved
> 2026-11-06):** bỏ hoãn `rubrics`, `rubric_items`; thêm cột `questions.rubric_id`,
> `quiz_version_questions.rubric_snapshot`, `gradings.rubric_result`. Owner duyệt
> ADR-0026 và các tài liệu bảng này ngày 2026-11-06. Migration
> `2026_11_06_000400` đã có, kiểm trên MariaDB 11.4; service, trang Tiêu chí
> chấm, chấm theo tiêu chí đã làm.
>
> **Danh mục cho bộ tiêu chí chấm (ADR-0026 Amendment 1.1, Approved
> 2026-12-06):** thêm cột `core_assessment_rubrics.category_id` (NULL được, khoá
> ngoại kép tới danh mục). Tài liệu bảng `core_assessment_rubrics` và
> `core_assessment_categories` Owner duyệt cùng ngày; đã triển khai 2026-12-06
> (migration `2026_12_06_000100`).

> **Phân công chấm và tệp bài tự luận ([ADR-0027](../../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md),
> Approved 2026-11-07):** Owner duyệt ADR-0027 và các tài liệu bảng ngày
> 2026-11-07. Migration `2026_11_07_000100` đã có, kiểm trên MariaDB 11.4; bảng mới
> [core_assessment_grader_scopes](core_assessment_grader_scopes.md); bỏ hoãn
> [core_assessment_grading_assignments](core_assessment_grading_assignments.md)
> (thu gọn); cột mới `questions.allow_file_answer`; đổi ràng buộc
> `answer_files` (thêm `essay_attachment`).

> **Nền tảng Kiểm tra dùng chung ([ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md),
> Approved 2026-11-27):** đợt 1 (D7, migration `2026_11_27_000200`), đợt 2
> (D8–D9, migration `2026_11_27_000300`) và đợt 3 (D3, D6, D10, D11, migration
> `2026_11_27_000400`, kiểm trên MariaDB 11.4) đã triển khai. Đợt 3: cột
> `categories.framework`; chế độ `practice`, `max_attempts` NULL, `listen_limit`
> ở `quizzes` và `quiz_versions`; chỉ tiêu `quota_*` ở `quiz_sections`;
> `transcript` ở `passages` và `question_contents`; giới hạn độ dài tự luận và
> thời gian ghi âm ở `questions`; `answers.checked_at`; hai bảng mới
> [core_assessment_attempt_media_plays](core_assessment_attempt_media_plays.md),
> `core_assessment_user_preferences` (xoá ngày 2026-12-02, ADR-0036 Amendment
> 1.10: bộ khung theo danh mục, không còn "Đang soạn cho"). Bộ khung
> và mẫu đề là dữ liệu hệ thống trong code, không có bảng.
>
> **Đợt 4 — Lượt giao (ADR-0036 D4, Approved — Owner 2026-11-27; đã có migration
> `2026_11_27_000500_create_assessment_quiz_assignments`):** bảng mới
> [core_assessment_quiz_assignments](core_assessment_quiz_assignments.md); ghi danh
> thêm nguồn `assigned` và cột `assignment_id`
> ([core_assessment_quiz_registrations](core_assessment_quiz_registrations.md)
> Amendment D4); lượt làm khoá phiên bản chốt của lượt giao
> ([core_assessment_attempts](core_assessment_attempts.md) Amendment D4).
>
> **Đợt 5 — Bài thi tổ hợp (ADR-0036 D5, Approved — Owner 2026-11-27; đã có migration
> `2026_11_27_000600_create_assessment_composite_exams`):** đề có
> `quiz_kind = composite` ([core_assessment_quizzes](core_assessment_quizzes.md)
> Amendment D5); bảng mới [core_assessment_quiz_stages](core_assessment_quiz_stages.md),
> [core_assessment_quiz_stage_items](core_assessment_quiz_stage_items.md),
> [core_assessment_quiz_version_stages](core_assessment_quiz_version_stages.md),
> [core_assessment_quiz_version_stage_items](core_assessment_quiz_version_stage_items.md),
> [core_assessment_attempt_stages](core_assessment_attempt_stages.md); lượt làm con
> có `attempt_stage_id` ([core_assessment_attempts](core_assessment_attempts.md)
> Amendment D5).
>
> **Đợt 3A — Trộn thứ tự và rời trang khi thi (ADR-0036 Amendment 1.2, Approved
> — Owner 2026-11-27; đã có migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`):** `shuffle_questions`,
> `shuffle_options` ở [core_assessment_quizzes](core_assessment_quizzes.md) và
> [core_assessment_quiz_versions](core_assessment_quiz_versions.md);
> `keep_option_order` ở [core_assessment_questions](core_assessment_questions.md);
> `paper_order` ở [core_assessment_attempts](core_assessment_attempts.md); bảng mới
> [core_assessment_attempt_leaves](core_assessment_attempt_leaves.md).
>
> **Đợt 3B — Thi Nói: ghi âm một lần, thời gian chuẩn bị (ADR-0036 Amendment
> 1.3, Approved — Owner 2026-11-28; đã có migration
> `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`):** `record_once` ở
> [core_assessment_quizzes](core_assessment_quizzes.md) và
> [core_assessment_quiz_versions](core_assessment_quiz_versions.md);
> `prepare_seconds` ở [core_assessment_questions](core_assessment_questions.md)
> (chụp vào `question_snapshot`); `prepare_started_at` ở
> [core_assessment_answers](core_assessment_answers.md).
>
> **Đợt 3C-1 — Giao lặp lại theo tuần (ADR-0036 Amendment 1.4, Owner duyệt
> 2026-11-28, đã làm 2026-11-28):** bảng mới
> [core_assessment_assignment_series](core_assessment_assignment_series.md);
> `series_id`, `series_date` ở
> [core_assessment_quiz_assignments](core_assessment_quiz_assignments.md).
>
> **Đợt 3C-2 — Nhắc Lượt giao ([ADR-0037](../../adr/ADR-0037-Notifications.md),
> Owner duyệt 2026-11-28, đã làm 2026-11-28):** `open_notified_at`, `due_notified_at` ở
> [core_assessment_quiz_assignments](core_assessment_quiz_assignments.md); hộp thư
> ở miền mới [notification](../notification/README.md).
>
> **Đợt 3D-1 — Giờ nghỉ giữa chặng (ADR-0036 Amendment 1.5, Owner duyệt 2026-11-28, đã làm 2026-11-28):**
> `break_minutes` ở [core_assessment_quiz_stages](core_assessment_quiz_stages.md) và
> [core_assessment_quiz_version_stages](core_assessment_quiz_version_stages.md);
> quy tắc chuyển chặng mới ở [core_assessment_attempt_stages](core_assessment_attempt_stages.md).

Miền Assessment quản lý module **Kiểm tra**: danh mục, câu hỏi, ngữ liệu, đề /
bài tập, phiên bản xuất bản, ghi danh, lần làm bài, câu trả lời và chấm điểm.
Miền này tạo bằng chứng đánh giá; không tự đổi trạng thái của miền khác.

---

## Tổng quan

- **Trách nhiệm:** soạn câu hỏi, ghép đề, xuất bản đề, cho học viên làm bài,
  chấm và lưu kết quả đáng tin cậy.
- **Sở hữu:** nguồn soạn thảo, phiên bản đề đã xuất bản, ghi danh vào đề, bài
  làm và kết quả chấm.
- **Không sở hữu:** file (Media), thanh toán, Course Progress / Completion,
  Certificate.
- **Miền liên quan:** Media, Người dùng và Tenant; sau này Course (gắn đề / gói
  vào khoá học) và Product (bán đề).

---

## Bảng giai đoạn 1

### 1. Nguồn soạn thảo

| Bảng | Mô tả |
|------|------|
| [core_assessment_categories](core_assessment_categories.md) | Cây danh mục ("nhóm câu hỏi") |
| [core_assessment_passages](core_assessment_passages.md) | Ngữ liệu: đoạn đọc / bài nghe có nhiều câu con |
| [core_assessment_questions](core_assessment_questions.md) | Câu hỏi |
| [core_assessment_question_contents](core_assessment_question_contents.md) | Đề bài, giải thích, đáp án mẫu |
| [core_assessment_question_options](core_assessment_question_options.md) | Lựa chọn và đáp án chấp nhận |
| [core_assessment_question_media](core_assessment_question_media.md) | Media của câu hỏi hoặc ngữ liệu |
| [core_assessment_shares](core_assessment_shares.md) | Giáo viên được chọn của câu hỏi lẻ hoặc ngữ liệu (mức Người được chọn, ADR-0041) |
| [core_assessment_captures](core_assessment_captures.md) | Một lần nhờ AI tạo câu hỏi từ ảnh, PDF, DOCX hoặc từ câu đã có (ADR-0046) |
| [core_assessment_capture_items](core_assessment_capture_items.md) | Câu hỏi, ngữ liệu AI đọc hoặc soạn được, chờ người soạn duyệt (ADR-0046) |
| [core_assessment_rubrics](core_assessment_rubrics.md) | Tiêu chí chấm dùng lại (ADR-0026) |
| [core_assessment_rubric_items](core_assessment_rubric_items.md) | Từng tiêu chí của rubric (ADR-0026) |

### 2. Đề và phiên bản

| Bảng | Mô tả |
|------|------|
| [core_assessment_quizzes](core_assessment_quizzes.md) | Bản nháp đề / bài tập, dùng lại được |
| [core_assessment_quiz_sections](core_assessment_quiz_sections.md) | Phần của bản nháp |
| [core_assessment_quiz_questions](core_assessment_quiz_questions.md) | Câu trong bản nháp |
| [core_assessment_quiz_versions](core_assessment_quiz_versions.md) | Phiên bản xuất bản bất biến |
| [core_assessment_quiz_version_questions](core_assessment_quiz_version_questions.md) | Câu đã đóng băng trong phiên bản |
| [core_assessment_quiz_stages](core_assessment_quiz_stages.md) | Chặng của bản nháp Bài thi tổ hợp (ADR-0036 D5, đợt 5) |
| [core_assessment_quiz_stage_items](core_assessment_quiz_stage_items.md) | Đề thành phần của chặng (bản nháp) |
| [core_assessment_quiz_version_stages](core_assessment_quiz_version_stages.md) | Chặng đã đóng băng trong phiên bản tổ hợp |
| [core_assessment_quiz_version_stage_items](core_assessment_quiz_version_stage_items.md) | Đề thành phần đã chốt phiên bản |

### 3. Ghi danh, làm bài, chấm

| Bảng | Mô tả |
|------|------|
| [core_assessment_quiz_registrations](core_assessment_quiz_registrations.md) | Ghi danh học viên vào đề, đếm lượt |
| [core_assessment_quiz_assignments](core_assessment_quiz_assignments.md) | Lượt giao đề cho lớp hoặc học viên, giờ mở, hạn nộp (ADR-0036 D4, đợt 4) |
| [core_assessment_attempts](core_assessment_attempts.md) | Lần làm bài |
| [core_assessment_attempt_stages](core_assessment_attempt_stages.md) | Chặng trong lượt làm Bài thi tổ hợp: giờ, điểm (ADR-0036 D5, đợt 5) |
| [core_assessment_interview_slots](core_assessment_interview_slots.md) | Ca hỏi thi của chặng Nói hẹn giờ (ADR-0038, đợt 3D-3) |
| [core_assessment_interview_bookings](core_assessment_interview_bookings.md) | Lịch thí sinh đặt vào ca hỏi thi (ADR-0038, đợt 3D-3) |
| [core_assessment_answers](core_assessment_answers.md) | Câu trả lời |
| [core_assessment_answer_files](core_assessment_answer_files.md) | File ghi âm Speaking |
| [core_assessment_attempt_media_plays](core_assessment_attempt_media_plays.md) | Số lần nghe từng audio trong lượt làm (ADR-0036 D10.1, đợt 3) |
| [core_assessment_attempt_leaves](core_assessment_attempt_leaves.md) | Các lần rời trang khi làm Đề thi (ADR-0036 D10.7, đợt 3A) |
| [core_assessment_gradings](core_assessment_gradings.md) | Lịch sử chấm tay theo câu |
| [core_assessment_version_question_corrections](core_assessment_version_question_corrections.md) | Bản sửa đáp án của một câu trong phiên bản, chấm lại (ADR-0036 Amendment 1.8, D9.6) |
| [core_assessment_grader_scopes](core_assessment_grader_scopes.md) | Giáo viên chấm theo danh mục / đề (ADR-0027) |
| [core_assessment_grading_assignments](core_assessment_grading_assignments.md) | Ai đang giữ bài để chấm (ADR-0027) |

## Bảng hoãn (không có migration ở giai đoạn 1)

| Bảng | Lý do |
|------|------|
| [core_assessment_question_banks](core_assessment_question_banks.md) | Câu hỏi thuộc người tạo, phân loại bằng danh mục |
| [core_assessment_topics](core_assessment_topics.md) | Danh mục đủ cho giai đoạn 1 |
| [core_assessment_question_topics](core_assessment_question_topics.md) | Như trên |

---

## Sơ đồ quan hệ

```mermaid
erDiagram
    CATEGORY ||--o{ QUESTION : groups
    CATEGORY ||--o{ PASSAGE : groups
    CATEGORY ||--o{ QUIZ : groups
    PASSAGE ||--o{ QUESTION : contains
    QUESTION ||--o{ QUESTION_CONTENT : has
    QUESTION ||--o{ QUESTION_OPTION : offers
    QUESTION ||--o{ QUESTION_MEDIA : uses
    PASSAGE ||--o{ QUESTION_MEDIA : uses
    RUBRIC ||--o{ RUBRIC_ITEM : lists
    RUBRIC ||--o{ QUESTION : scores

    QUIZ ||--o{ QUIZ_SECTION : drafts
    QUIZ_SECTION ||--o{ QUIZ_QUESTION : drafts
    QUESTION ||--o{ QUIZ_QUESTION : selected

    QUIZ ||--o{ QUIZ_VERSION : publishes
    QUIZ_VERSION ||--o{ QUIZ_VERSION_QUESTION : freezes

    QUIZ ||--o{ QUIZ_REGISTRATION : registers
    QUIZ_REGISTRATION ||--o{ ATTEMPT : grants
    QUIZ_VERSION ||--o{ ATTEMPT : locks
    ATTEMPT ||--o{ ANSWER : contains
    QUIZ_VERSION_QUESTION ||--o{ ANSWER : answers
    ANSWER ||--o{ ANSWER_FILE : attaches
    ANSWER ||--o{ GRADING : graded_by
```

---

## Luồng nghiệp vụ

```mermaid
flowchart LR
    A[Câu hỏi / Ngữ liệu] --> B[Bản nháp đề]
    B -->|Xuất bản| C[Phiên bản đề]
    D[Ghi danh: tự đăng ký / được cấp] --> E[Lần làm bài]
    C --> E
    E --> F[Câu trả lời]
    F -->|tự chấm| G[Kết quả]
    F -->|essay / speaking| H[Chấm tay, theo tiêu chí nếu có] --> G
```

---

## Nguyên tắc thiết kế

- Mọi bảng có `customer_id`; khoá ngoại nội bộ dùng khoá kép
  `(id, customer_id)` để chặn tham chiếu chéo tenant ở database.
- Khoá ngoại mặc định `RESTRICT`; `CASCADE` chỉ cho phần con của nguồn soạn
  thảo (nội dung, lựa chọn, media của câu / ngữ liệu; phần và câu của bản nháp
  đề).
- Nguồn soạn thảo sửa được; phiên bản đề bất biến; lần làm bài khoá phiên bản và
  chỉ đọc snapshot.
- Đáp án đúng và giải thích không gửi cho học viên trước khi lần làm bài kết
  thúc.
- Chấm, giờ làm bài và số lượt đều do server quyết.
- Câu hỏi, ngữ liệu, đề đã vào một phiên bản chỉ được lưu trữ, không xoá cứng.
- Mọi điểm là `DECIMAL`.
- File thuộc Media; Assessment chỉ lưu `media_file_id` và ghi `media_file_usages`.
- Giáo viên thấy và sửa nguồn soạn thảo của mình; admin thấy mọi thứ trong
  tenant.
