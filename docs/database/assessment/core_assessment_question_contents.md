# Table: core_assessment_question_contents

Version: 2.0

Document Status: Approved

Implementation Status: Partial

Last Updated: 2026-11-06

Document Path: database/assessment/core_assessment_question_contents.md

> **Thay đổi đề xuất — [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D7 (Approved — Owner 2026-11-27):** thêm cột `content_format`;
> nội dung có định dạng và công thức lưu dạng văn bản có đánh dấu, không lưu HTML.
> Xem mục Amendment 2026-11-27 (D7) bên dưới.

> **Thay đổi đề xuất — [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D8.3 (Approved — Owner 2026-11-27):** đề bài của câu
> Điền chỗ trống chứa ô `[[1]]`, `[[2]]`…; không đổi cột.
> Xem mục Amendment 2026-11-27 (D8–D9) bên dưới.

> **Thay đổi đề xuất — [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D10.2 (đợt 3, Approved — Owner 2026-11-27):** thêm cột `transcript`
> (lời thoại của audio trong câu). Xem mục Amendment 2026-11-27 (D3–D11) bên
> dưới.

> **Thay đổi đề xuất — [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.6 (đợt 3E, Approved — Owner 2026-11-28; đã làm 2026-11-28):** cú pháp `markup`
> thêm bảng và ảnh xen giữa chữ; không đổi cột. Xem mục Amendment 2026-11-28 (3E) bên dưới.

## Purpose

Nội dung soạn thảo của câu hỏi: đề bài, giải thích và đáp án mẫu.

## Relationships

`Question 1 → N Contents` (giai đoạn 1: đúng một).

## Business Rules

* Content và Question phải cùng tenant.
* Giai đoạn 1 ([ADR-0025](../../adr/ADR-0025-Assessment-Simple-Administration.md)
  D5): mỗi câu có đúng một content, `locale` = locale mặc định của tenant; giao
  diện không hiện chọn ngôn ngữ. Cột `locale` giữ để mở rộng.
* `prompt` và `explanation` là HTML từ editor, được làm sạch ở server trước khi
  lưu.
* `reference_answer` là đáp án mẫu cho người chấm `essay` / `speaking`; không
  dùng để tự chấm. Đáp án chấp nhận của `short_answer` nằm ở
  `core_assessment_question_options`.
* Đây là dữ liệu soạn thảo; được snapshot vào phiên bản đề khi xuất bản.

## Fields

| Field | Type | Meaning |
|---|---|---|
| id | BIGINT UNSIGNED PK AUTO_INCREMENT | Khóa chính. |
| customer_id | BIGINT UNSIGNED NOT NULL | Tenant sở hữu. |
| question_id | BIGINT UNSIGNED NOT NULL | Câu hỏi. |
| locale | VARCHAR(10) NOT NULL | Locale nội dung. |
| title | VARCHAR(255) NULL | Tiêu đề ngắn hiển thị trong danh sách. |
| prompt | LONGTEXT NOT NULL | Đề bài. |
| explanation | LONGTEXT NULL | Giải thích đáp án. |
| reference_answer | LONGTEXT NULL | Đáp án mẫu cho người chấm. |
| metadata | JSON NULL | Thuộc tính mở rộng. |
| created_at | TIMESTAMP NULL | Thời điểm tạo. |
| updated_at | TIMESTAMP NULL | Thời điểm cập nhật. |

## Indexes

```sql
INDEX (customer_id, question_id);
UNIQUE (customer_id, question_id, locale);
```

## Foreign Keys

```sql
FOREIGN KEY (customer_id) REFERENCES saas_customers(id);
FOREIGN KEY (question_id, customer_id) REFERENCES core_assessment_questions(id, customer_id) ON DELETE CASCADE;
```

## Amendment 2026-11-27 (D7, Approved — Owner 2026-11-27) — văn bản có đánh dấu

Hiện trạng: `prompt`, `explanation`, `reference_answer` là văn bản thuần (Owner
2026-11-06); dòng "HTML từ editor, làm sạch ở server" ở Business Rules chưa bao
giờ được làm. Amendment này thay dòng đó.

Thêm cột:

| Field | Type | Meaning |
|---|---|---|
| content_format | VARCHAR(20) NOT NULL DEFAULT 'plain' | `plain`: văn bản thuần như hiện nay; `markup`: văn bản có đánh dấu (dưới đây). |

```sql
CONSTRAINT chk_asm_qc_format CHECK (content_format IN ('plain','markup'));
```

* Một cờ cho cả câu: `prompt`, `explanation`, `reference_answer` và các lựa chọn
  của câu (`core_assessment_question_options.option_text`) cùng đọc theo
  `content_format` của content. Đáp án chấp nhận của `short_answer` luôn là chữ
  thường vì được so với bài gõ của học viên.
* Dòng cũ nhận `plain`, hiển thị y như trước. Lưu từ trình soạn mới ghi
  `markup`; khi mở một câu `plain`, trình soạn thêm ký tự thoát cho các dấu đặc
  biệt để câu hiển thị không đổi sau khi lưu.
* Nhập Excel ghi `plain` (D7.7, Excel giữ nguyên). Xuất Excel ghi nguyên văn
  bản đã lưu, nên câu `markup` hiện các dấu đánh dấu trong ô.
* Tìm kiếm và snapshot vẫn làm trên chữ. Không lưu HTML nên không cần bộ làm
  sạch HTML; server chuyển đánh dấu thành HTML lúc hiển thị, mọi ký tự khác
  được escape.

Cú pháp `markup` (đợt đầu, D7.3; thanh công cụ chèn sẵn, người soạn không phải
nhớ):

| Viết | Hiển thị |
|---|---|
| `**chữ**` | đậm |
| `*chữ*` | nghiêng |
| `__chữ__` | gạch chân |
| `^{2}` | chỉ số trên |
| `_{2}` | chỉ số dưới |
| `\( \frac{a}{b} + \sqrt{x} \)` | công thức toán (cú pháp LaTeX) |
| `\( \ce{H2SO4 -> 2H+ + SO4^2-} \)` | công thức hoá học |
| xuống dòng | xuống dòng |
| `\*`, `\_`, `\^`, `\\` | ký tự đó, không đánh dấu |

Chỉ số cần dấu ngoặc nhọn, nên `H_2O` hay `x^2` gõ tay không tự đổi. Công thức
vẽ bằng KaTeX kèm phần mở rộng mhchem (thư viện npm mới, giấy phép MIT), chạy ở
trình duyệt, không gọi dịch vụ ngoài.

Migration (chung với các bảng khác của D7):
`2026_11_27_000200_add_assessment_formatted_content_and_images` thêm
`content_format ... DEFAULT 'plain'` và CHECK ở trên (chỉ MariaDB / MySQL);
`down` bỏ cột. Bộ chuyển: `App\Services\Assessment\AssessmentMarkup`.

## Amendment 2026-11-27 (D8–D9, Approved — Owner 2026-11-27) — ô trống trong đề bài

Đã triển khai 2026-11-27: migration
`2026_11_27_000300_add_assessment_question_types_and_partial_scoring`.

Không đổi cột. Với `question_type = fill_blank`, `[[n]]` trong `prompt`
(n = 1…20) là ô trống số n; đáp án của ô ở
[question_options](core_assessment_question_options.md) với `group_no = n`.

* Thanh công cụ có nút "Chèn ô trống": chèn số kế tiếp tại con trỏ và thêm dòng
  đáp án cho ô đó trong form.
* Ô trống đứng ngoài công thức `\( … \)`; trong công thức, `[[n]]` là chữ.
* Khi làm bài, ô hiện thành ô gõ hoặc ô chọn ngay trong dòng chữ. Danh sách câu
  hỏi, thống kê và các chỗ hiện đề bài dạng chữ thay ô bằng `(n) ____`.
* Ở dạng câu khác, `[[n]]` chỉ là chữ.
* Viết `\[[1]]` thì hiện nguyên chữ `[[1]]`, không thành ô (`\[` thêm vào các
  ký tự giữ nguyên bằng dấu `\` của cú pháp D7).

## Amendment 2026-11-27 (D3–D11, Approved — Owner 2026-11-27) — lời thoại

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) D10.2 (đợt 3).

| Field | Type | Meaning |
|---|---|---|
| transcript | LONGTEXT NULL | Lời thoại của audio trong câu; cùng `content_format` với `prompt`. NULL = không có. |

* Câu có audio đề bài (`prompt_audio`) có ô "Lời thoại" dưới đề bài; câu không có
  audio thì ô không hiện và giá trị không chụp.
* Xuất bản chụp vào `quiz_version_questions.question_snapshot.transcript`. Hiện
  cho học viên như giải thích: chỉ sau khi lượt làm kết thúc và được xem đáp án
  (D10.2).
* Nhập / Xuất Excel chưa có cột Lời thoại (Excel không gắn audio).

## Amendment 2026-11-28 (3E, Approved — Owner 2026-11-28, Đã làm 2026-11-28) — bảng và ảnh trong văn bản có đánh dấu

Theo [ADR-0036](../../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.6 (D7.10, D7.11). Không đổi cột; chỉ thêm cú pháp cho
nội dung `markup` của `prompt`, `explanation`, `reference_answer` và
`core_assessment_passages.content`. Lựa chọn và lời thoại không nhận hai cú pháp
này (viết vào thì hiện như chữ).

Bảng — các dòng liền nhau, mỗi dòng bắt đầu và kết thúc bằng `|`:

```text
| Chất | Công thức | Khối lượng mol |
|---|---|---|
| Nước | \( \ce{H2O} \) | 18 |
| Muối ăn | \( \ce{NaCl} \) | [[1]] |
```

* Dòng thứ hai toàn `---` (giữa các `|`) thì dòng đầu là tiêu đề; không có thì
  bảng không có tiêu đề.
* Ô nhận cú pháp trong dòng (đậm, nghiêng, gạch chân, chỉ số, công thức, ô trống
  `[[n]]`); `\|` là dấu gạch đứng trong ô. Không gộp ô, không xuống dòng trong ô.
* Tối đa 10 cột, 30 hàng (không tính dòng `---`); hàng ít ô hơn được thêm ô
  trống. Khối sai cú pháp hoặc vượt giới hạn hiện nguyên như chữ.
* `AssessmentMarkup::plain` (danh sách, trích đoạn) cho mỗi hàng một dòng, ô cách
  nhau bằng ` | `.

Ảnh — một dòng riêng chỉ có:

| Viết | Hiển thị |
|---|---|
| `[[image:2]]` | ảnh thứ 2 (`prompt_image`, `sort_order = 2`), cỡ vừa |
| `[[image:2\|small]]` | cỡ nhỏ |
| `[[image:2\|wide]]` | cỡ rộng (toàn chiều ngang khung, không quá cỡ gốc) |

* Không dùng được trong dòng chữ hay trong ô bảng; ở đó `[[image:n]]` là chữ.
* Không xung đột ô trống `[[n]]` (chỉ có số).
* Lưu bị chặn khi số ảnh không có dòng `prompt_image` tương ứng (D7.11.5).
* Ảnh đã đặt không hiện lại ở dãy ảnh dưới đề bài (D7.11.3). Khi hiện một phiên
  bản, số ảnh đọc theo danh sách ảnh trong snapshot của phiên bản: từ 2026-11-28
  mỗi mục `media` của `question_snapshot` và `passages_snapshot` có thêm
  `sort_order`; phiên bản xuất bản trước đó không có thì lấy theo vị trí trong
  danh sách ảnh.
* Excel xuất nguyên văn; nhập Excel ghi `plain` nên không có bảng, ảnh.

## Sample Data

`id=1001, customer_id=1, question_id=100, locale=vi, title=Ý chính đoạn văn, prompt=<p>Ý chính của đoạn văn là gì?</p>, explanation=<p>...</p>`

## Design Notes

So với ADR-0003: `correct_answer_text` đổi thành `reference_answer` vì cột này
chỉ hỗ trợ người chấm; đáp án tự chấm nằm ở options để snapshot cùng một đường.
