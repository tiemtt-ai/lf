# Table: core_assessment_attempt_media_plays

Version: 1.0

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-27

Document Path: database/assessment/core_assessment_attempt_media_plays.md

## Purpose

Số lần học viên đã nghe từng audio trong một lượt làm, để giới hạn "Số lần nghe"
của đề ([ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D10.1,
đợt 3). Trình duyệt đếm, server ghi nhớ: tải lại trang hay mở tab khác không
nghe thêm được.

## Relationships

`Attempt 1 → N Media Plays`; `Media File 1 → N Media Plays`.

## Business Rules

* Dòng, lượt làm và tệp media cùng tenant.
* Chỉ tính audio của đề: `prompt_audio` của câu hỏi và của ngữ liệu có trong
  phiên bản mà lượt làm khoá (service đối chiếu snapshot). Video, ảnh và tệp đính
  kèm không tính.
* Một audio dùng ở nhiều câu (hoặc vừa ở ngữ liệu vừa ở câu) là một dòng: giới
  hạn tính theo tệp, không theo chỗ hiện.
* **Một lượt nghe** là một lần bấm phát từ đầu. Tạm dừng rồi phát tiếp không tính
  thêm. Khi đề có giới hạn, trình phát không cho tua.
* Trước khi phát, trình duyệt hỏi server. Server khoá dòng (`SELECT … FOR UPDATE`,
  tạo dòng nếu chưa có), từ chối khi `play_count` đã bằng
  `quiz_versions.listen_limit`, nếu không thì tăng `play_count` và trả lời cho
  phát. Hai tab cùng lúc vẫn chỉ được đúng số lượt.
* Chỉ ghi khi lượt làm `in_progress` và phiên bản có `listen_limit`. Đề không
  giới hạn thì không ghi dòng nào.
* Đây không phải biện pháp chặn tuyệt đối: người biết đường dẫn tệp vẫn tải được
  khi link còn hạn (D10.1). Link media của lượt làm vẫn theo ADR-0025
  Amendment 1.3.
* Dòng là bằng chứng của lượt làm: không sửa tay, không xoá khi lượt làm đã nộp.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| attempt_id | BIGINT UNSIGNED NOT NULL | Lượt làm. |
| media_file_id | BIGINT UNSIGNED NOT NULL | Tệp audio. |
| play_count | SMALLINT UNSIGNED NOT NULL | Số lượt đã nghe. |
| last_played_at | TIMESTAMP NOT NULL | Lần phát gần nhất. |
| created_at | TIMESTAMP NULL | Lần phát đầu tiên. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Constraints

```sql
CHECK (play_count >= 1);
```

`play_count <= listen_limit` không viết được bằng CHECK (giới hạn nằm ở bảng
phiên bản); service kiểm trong transaction ở trên.

## Indexes

```sql
UNIQUE uk_asm_amp_play (customer_id, attempt_id, media_file_id);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (attempt_id, customer_id) REFERENCES core_assessment_attempts(id, customer_id);
FOREIGN KEY (media_file_id) REFERENCES media_files(id);
```

## Sample Data

`id=1, customer_id=1, attempt_id=3100, media_file_id=812, play_count=2, last_played_at=2026-12-01 09:14:05`

## Design Notes

Một bảng nhỏ thay vì JSON trong `attempts.metadata`: cần khoá từng audio khi tăng
số đếm, và metadata không thay được dữ liệu cần ràng buộc. Không đặt giới hạn ở
audio vì cùng một bài nghe có thể nằm trong Đề thi (2 lần) và Bài tập (không giới
hạn) (D10.1).
