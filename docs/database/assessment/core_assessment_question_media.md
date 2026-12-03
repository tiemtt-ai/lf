# Table: core_assessment_question_media

Version: 2.1

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-01

Document Path: database/assessment/core_assessment_question_media.md

> **Đã triển khai.** Các thay đổi sau bảng gốc đều đã có migration và code; chi
> tiết ở các mục Amendment bên dưới:
>
> * [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D7, 2026-11-27: câu hỏi
>   có tối đa 5 ảnh `prompt_image`; unique `uk_asm_qm_question_order`,
>   `uk_asm_qm_passage_order`, migration `2026_11_27_000200_add_assessment_formatted_content_and_images`.
> * ADR-0036 Amendment 1.6, 2026-11-28: ngữ liệu cũng có tối đa 5 ảnh
>   `prompt_image`. Không đổi cột.

## Purpose

Gắn Media File vào câu hỏi hoặc ngữ liệu, theo
[ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md) D4.

## Relationships

`Question 1 → N Question Media`; `Passage 1 → N Question Media`;
`Media File 1 → N Question Media`.

## Business Rules

* Mỗi dòng gắn vào **đúng một** trong `question_id` hoặc `passage_id`.
* Question/Passage và Media File phải cùng tenant. Người gắn phải được phép dùng
  Media đó theo [ADR-0021](../../adr/ADR-0021-Media-Sharing-Within-Tenant.md).
* Allowed `media_role`: `prompt_image`, `prompt_audio`, `prompt_video`,
  `attachment`, `explanation_media`. Ngữ liệu chỉ dùng `prompt_*`.
* Gắn và gỡ ghi `media_file_usages` với `owner_type = assessment_question` hoặc
  `assessment_passage`. Phiên bản đề có usage riêng
  (`assessment_quiz_version`), nên gỡ Media khỏi câu không làm hỏng đề đã xuất
  bản.
* `usage_type` khi ghi `media_file_usages`: `prompt_image` → `image`,
  `prompt_audio` → `audio`, `prompt_video` → `video`, `attachment` và
  `explanation_media` → `attachment`.
* Binary, storage, delivery và processing thuộc Media Domain.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| question_id | BIGINT UNSIGNED NULL | Câu hỏi. |
| passage_id | BIGINT UNSIGNED NULL | Ngữ liệu. |
| media_file_id | BIGINT UNSIGNED NOT NULL | Media File. |
| media_role | VARCHAR(50) NOT NULL | Vai trò. |
| sort_order | INT UNSIGNED NOT NULL DEFAULT 1 | Thứ tự hiển thị. |
| metadata | JSON NULL | Caption / cấu hình phát. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK ((question_id IS NULL) <> (passage_id IS NULL));
CHECK (media_role IN ('prompt_image','prompt_audio','prompt_video','attachment','explanation_media'));
CHECK (passage_id IS NULL OR media_role IN ('prompt_image','prompt_audio','prompt_video'));
```

## Indexes

```sql
INDEX (customer_id, question_id);
INDEX (customer_id, passage_id);
INDEX (customer_id, media_file_id);
UNIQUE (customer_id, question_id, media_file_id, media_role);
UNIQUE (customer_id, passage_id, media_file_id, media_role);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (question_id, customer_id) REFERENCES core_assessment_questions(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY (passage_id, customer_id) REFERENCES core_assessment_passages(id, customer_id) ON DELETE CASCADE;
FOREIGN KEY (media_file_id, customer_id) REFERENCES media_files(id, customer_id);
```

## Amendment 2026-11-27 (D7, Approved — Owner 2026-11-27) — tối đa 5 ảnh dưới đề bài

* Câu hỏi có tối đa 5 dòng `prompt_image`, `sort_order` 1–5, hiện dưới đề bài
  theo thứ tự (D7.5). Âm thanh vẫn một dòng `prompt_audio`. Ngữ liệu giữ một
  dòng mỗi vai trò (ảnh ngữ liệu: xem Amendment 2026-11-28). Ảnh không chèn giữa
  dòng chữ; từ Amendment 2026-11-28 ảnh đặt được trên dòng riêng (`[[image:n]]`).
* Giới hạn 5 kiểm ở service; schema giữ thứ tự không trùng:

```sql
UNIQUE uk_asm_qm_question_order (customer_id, question_id, media_role, sort_order);
UNIQUE uk_asm_qm_passage_order (customer_id, passage_id, media_role, sort_order);
```

Dữ liệu hiện có mỗi vai trò một dòng `sort_order = 1`, nên thêm hai unique này
không đụng dòng nào; migration vẫn kiểm trùng trước khi thêm.

## Amendment 2026-11-28 (3E, Approved — Owner 2026-11-28, Đã làm 2026-11-28) — ngữ liệu có 5 ảnh

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.6 (D7.11.4).

* Ngữ liệu có tối đa 5 dòng `prompt_image`, `sort_order` 1–5, như câu hỏi. Âm
  thanh và video của ngữ liệu vẫn một dòng mỗi vai trò.
* Không đổi schema: CHECK đã cho `prompt_image` ở ngữ liệu, unique
  `uk_asm_qm_passage_order` đã giữ thứ tự không trùng. Giới hạn 5 kiểm ở service.
* Ảnh được đặt vào nội dung bằng `[[image:n]]`
  ([core_assessment_question_contents](core_assessment_question_contents.md)
  Amendment 2026-11-28); ảnh chưa đặt hiện dưới nội dung như hiện nay.

## Sample Data

`id=1101, customer_id=1, question_id=NULL, passage_id=51, media_file_id=7001, media_role=prompt_audio, sort_order=1`
`id=1102, customer_id=1, question_id=100, passage_id=NULL, media_file_id=7002, media_role=prompt_image, sort_order=1`

## Design Notes

Hai unique index có cột NULL vẫn đúng: dòng của câu hỏi có `passage_id` NULL nên
không đụng index ngữ liệu và ngược lại.
