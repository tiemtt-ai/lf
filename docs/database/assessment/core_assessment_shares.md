# Table: core_assessment_shares

Version: 1.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-11

Document Path: database/assessment/core_assessment_shares.md

## Purpose

Mức **Người được chọn** của câu hỏi lẻ, ngữ liệu, đề (đề đơn và Bài thi tổ hợp, ADR-0041 Amendment 1.2) và tiêu chí chấm
([ADR-0041](../../adr/ADR-0041-Resource-Sharing-Levels.md) D8, Amendment 1.1): mỗi
dòng là một giáo viên được dùng một tài nguyên của người khác.

## Relationships

`Question 1 → N Shares`; `Passage 1 → N Shares`; `Quiz 1 → N Shares`; `Rubric 1 → N Shares`; `User 1 → N Shares` (người nhận).

## Business Rules

* Đúng một trong `question_id`, `passage_id`, `quiz_id`, `rubric_id` có giá trị.
* Mức của một tài nguyên: `is_shared = true` là Cả trung tâm; không
  `is_shared` mà có dòng ở bảng này là Người được chọn; còn lại Chỉ mình tôi.
  Đặt Cả trung tâm hoặc Chỉ mình tôi thì xoá các dòng (một nguồn sự thật, D8.3).
* Người nhận là giáo viên đang hoạt động của cùng tenant, không phải người tạo;
  câu hỏi là câu lẻ (`passage_id IS NULL`), câu con theo ngữ liệu; đề là đề đơn
  (`quiz_kind = 'single'`). Kiểm ở ứng dụng (`AssessmentSharing`).
* Thu hồi xoá dòng, không giữ lịch sử (D8.4). Đề đã có câu vẫn giữ (D5).
* Xoá tài nguyên xoá dòng theo (cascade).

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| question_id | BIGINT UNSIGNED NULL | Câu hỏi lẻ được chia sẻ. |
| passage_id | BIGINT UNSIGNED NULL | Ngữ liệu được chia sẻ (cùng các câu con). |
| quiz_id | BIGINT UNSIGNED NULL | Đề đơn được chia sẻ (Amendment 1.1). |
| rubric_id | BIGINT UNSIGNED NULL | Tiêu chí chấm được chia sẻ (Amendment 1.1). |
| user_id | BIGINT UNSIGNED NOT NULL | Giáo viên được chọn. |
| shared_by | BIGINT UNSIGNED NOT NULL | Người chia sẻ (người tạo hoặc quản trị). |
| created_at | TIMESTAMP NULL | Lúc chia sẻ. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK chk_asm_sh_target ((question_id IS NOT NULL) + (passage_id IS NOT NULL) + (quiz_id IS NOT NULL) + (rubric_id IS NOT NULL) = 1);
```

## Indexes

```sql
UNIQUE uk_asm_sh_question (customer_id, question_id, user_id);
UNIQUE uk_asm_sh_passage (customer_id, passage_id, user_id);
UNIQUE uk_asm_sh_quiz (customer_id, quiz_id, user_id);
UNIQUE uk_asm_sh_rubric (customer_id, rubric_id, user_id);
INDEX idx_asm_sh_user (customer_id, user_id);
```

## Foreign Keys

```sql
FOREIGN KEY fk_asm_sh_customer (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY fk_asm_sh_question (question_id, customer_id) REFERENCES core_assessment_questions(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY fk_asm_sh_passage (passage_id, customer_id) REFERENCES core_assessment_passages(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY fk_asm_sh_quiz (quiz_id, customer_id) REFERENCES core_assessment_quizzes(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY fk_asm_sh_rubric (rubric_id, customer_id) REFERENCES core_assessment_rubrics(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY fk_asm_sh_user (user_id) REFERENCES users(id);
FOREIGN KEY fk_asm_sh_shared_by (shared_by) REFERENCES users(id);
```

## Sample Data

`id=1, customer_id=1, question_id=75, passage_id=NULL, user_id=12, shared_by=3`
`id=2, customer_id=1, question_id=NULL, passage_id=9, user_id=12, shared_by=3`
`id=3, customer_id=1, quiz_id=46, user_id=12, shared_by=3`

## Design Notes

* Hai cột đích có khoá ngoại thật thay vì một cặp đa hình (`target_type`,
  `target_id`), để giữ cô lập tenant bằng khoá kép. Đợt 2 (đề, tiêu chí chấm) thêm
  cột đích theo cùng cách (Amendment 1.1, migration
  `2026_12_11_000200_add_quiz_rubric_sharing`: `quiz_id`, `rubric_id`; CHECK đổi
  từ "đúng một trong hai" sang "đúng một trong bốn").
* NULL không va chạm trong khoá duy nhất, nên mỗi khoá `uk_asm_sh_*` chỉ chặn
  trùng ở dòng của loại tài nguyên đó.
* `idx_asm_sh_user` cho phạm vi dùng của giáo viên ("được chia sẻ với tôi").
