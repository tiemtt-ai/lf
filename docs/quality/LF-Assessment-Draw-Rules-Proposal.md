# LF Assessment Draw Rules Proposal

Version: 1.0

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-10

Document Path: quality/LF-Assessment-Draw-Rules-Proposal.md

---

# Mục đích

Đề xuất để Owner duyệt: **Bốc câu mỗi lượt**. Mỗi lượt làm nhận một bộ câu mới,
bốc ngẫu nhiên từ ngân hàng theo luật người soạn đặt. Đây là "Bộ luyện tập theo
luật" trong mục Ngoài phạm vi của
[ADR-0036](../adr/ADR-0036-Assessment-Universal-Platform.md), và là việc mà
[ADR-0025](../adr/ADR-0025-Assessment-Simple-Administration.md) (mục "Đề mà mỗi
lượt làm một bộ câu khác") ghi là cần ADR riêng. Owner chọn làm tiếp việc này
ngày 2026-12-10, dặn: đơn giản, dễ hiểu, vẫn đủ nghiệp vụ, chú ý nhiều đối tượng
người dùng.

Owner duyệt cả năm điểm ngày 2026-12-10; quyết định ghi ở
[ADR-0039](../adr/ADR-0039-Assessment-Draw-Rules.md).

---

# Hiện trạng

* Đề có **danh sách câu cố định**. Xuất bản chụp danh sách vào phiên bản; mọi
  học viên, mọi lượt làm cùng bộ câu. Trộn thứ tự (D10.6) chỉ đổi thứ tự, không
  đổi câu.
* **Ghép tự động** (ADR-0025 D6a) bốc ngẫu nhiên theo bảng kỹ năng × độ khó,
  nhưng chỉ **một lần lúc soạn**, rồi lưu thành danh sách cố định.
* Hệ quả: luyện tập nhiều lần thì lặp lại đúng các câu cũ; giao bài tập cho cả
  lớp thì các em làm cùng đề, dễ chép bài nhau.

---

# Ai cần, dùng thế nào

| Đối tượng | Nhu cầu | Ví dụ luật |
| --- | --- | --- |
| Trường phổ thông (lớp 1–12) | Bài tập về nhà mỗi em một đề, khó chép; ôn chương | 6 câu Chương 1 – Dễ, 4 câu Chương 1 – Khó |
| Sinh viên, đại học | Luyện trước kỳ thi từ ngân hàng theo chương | 10 câu Chương 2, 10 câu Chương 3 |
| Trung tâm ngoại ngữ | Luyện từ vựng, ngữ pháp, nghe theo kỹ năng và trình độ | 10 câu TOPIK I – Nghe, 10 câu TOPIK I – Đọc |
| Trung tâm luyện thi | Đề luyện ngắn mỗi ngày, không lặp | 20 câu Toán 12 – Vận dụng |

Điểm chung: người soạn nói "lấy **bao nhiêu câu**, từ **đâu**, **khó** cỡ nào".
Đề xuất dùng đúng cách nói đó.

---

# Đề xuất

## 1. Một đề: câu cố định hoặc bốc câu mỗi lượt

1. Tab **Câu hỏi** của đề có hai cách, chọn một:
   * **Câu cố định** (như hôm nay): Thêm câu hỏi, Ghép tự động, các phần.
   * **Bốc câu mỗi lượt** (mới): một bảng luật, không có danh sách câu.
2. Đổi cách chỉ làm được khi bản nháp chưa có câu nào, hoặc chưa có luật nào,
   để không âm thầm xoá việc người soạn đã làm.
3. Dùng cho **Luyện tập** và **Bài tập**. **Đề thi** không dùng: kỳ thi cần mọi
   người làm cùng một đề cho công bằng. Đề bốc câu không chọn được làm đề của
   chặng trong Bài thi tổ hợp. (Điểm cần Owner chọn, xem cuối.)

## 2. Bảng luật: mỗi dòng là "lấy bao nhiêu câu, từ đâu"

| # | Danh mục | Độ khó | Kỹ năng | Số câu | Điểm/câu |
| --- | --- | --- | --- | --- | --- |
| 1 | Toán 10 › Chương 1 | Dễ | Tất cả | 6 | 1 |
| 2 | Toán 10 › Chương 1 | Khó | Tất cả | 4 | 1 |

1. Mỗi dòng chọn **Danh mục** (gồm cả danh mục con), **Độ khó** và **Kỹ năng**
   (đều có "Tất cả"), rồi ghi **Số câu** và **Điểm mỗi câu** (mặc định 1).
2. Trường phổ thông, đại học thường chỉ dùng Danh mục (chương) và Độ khó; trung
   tâm ngoại ngữ dùng thêm Kỹ năng. Không bắt ai điền cột mình không cần.
3. Dưới bảng ghi luôn: **"Mỗi lượt 10 câu, 10 điểm"**, và mỗi dòng ghi **"ngân
   hàng có 23 câu"** để người soạn biết đủ hay thiếu ngay khi gõ.
4. Luật: 1–20 dòng; mỗi lượt tối đa 200 câu (bằng Ghép tự động); điểm mỗi câu
   lớn hơn 0, tối đa hai chữ số thập phân.
5. Chỉ bốc **câu lẻ, đã Sẵn sàng, trong phạm vi người soạn** (đúng tập câu của
   Thêm câu hỏi và Ghép tự động) và **câu tự chấm**: 8 trong 10 dạng (Trắc nghiệm
   một / nhiều đáp án, Đúng / Sai, Điền đáp án ngắn, Đáp án số, Điền chỗ trống,
   Nối cặp, Sắp xếp). Không vào luật:
   * **Tự luận, Nói**: mỗi học viên một đề bài khác nhau làm việc chấm tay nặng và
     khó so bài; Luyện tập mất kết quả ngay.
   * **Câu của ngữ liệu**: mỗi ngữ liệu có số câu con khác nhau, bốc cả cụm làm
     các lượt lệch số câu và tổng điểm; cần loại dòng riêng ("lấy N bài ngữ liệu,
     mỗi bài X điểm"), để bản sau.
6. Hai dòng có thể trùng nhau một phần (ví dụ dòng 1 "Chương 1 – Tất cả", dòng 2
   "Chương 1 – Khó"). Một câu chỉ thuộc **dòng đầu tiên** khớp với nó, nên một
   lượt không bao giờ có câu lặp lại.

## 3. Xuất bản: chốt luật và kho câu

1. Xuất bản chụp vào phiên bản: **bảng luật** và **kho câu**, tức mọi câu khớp
   luật lúc đó (tối đa 2.000 câu một đề). Câu nào cũng được chụp như câu của đề
   thường hôm nay, kể cả ảnh và âm thanh.
2. Chặn xuất bản khi một dòng không đủ câu, báo rõ: "Dòng 2 (Chương 1 – Khó) cần
   4 câu, ngân hàng có 3." Câu có tệp chưa xử lý xong thì không vào kho.
3. Câu thêm vào ngân hàng **sau khi xuất bản** chưa vào đề; xuất bản lại để lấy.
   Tab Xuất bản ghi: "Ngân hàng hiện có 31 câu khớp luật, phiên bản đang dùng có
   23 câu", để người soạn biết khi nào nên xuất bản lại.
4. Lý do chụp kho câu vào phiên bản (thay vì bốc thẳng từ ngân hàng lúc học viên
   bắt đầu): bài đã làm không đổi khi ai đó sửa hay xoá câu trong ngân hàng; chấm,
   Sửa đáp án, thống kê, xem lại bài, giữ tệp media đều chạy như đề thường.

## 4. Học viên làm bài

1. Bấm **Bắt đầu** → hệ thống bốc theo từng dòng, từ kho câu của phiên bản.
   **Làm lại** → một bộ mới.
2. **Ưu tiên câu học viên chưa gặp** ở các lượt trước của cùng đề; kho hết câu
   mới thì bốc lại câu đã gặp. Không có tuỳ chọn bật tắt: luyện nhiều lần là ít
   lặp nhất.
3. Bộ câu ghi vào lượt làm, nên tải lại trang hay làm tiếp trên máy khác vẫn là
   bộ đó. Trộn thứ tự lựa chọn (D10.6) vẫn áp dụng.
4. Mọi thứ khác như hôm nay: đồng hồ, **Kiểm tra** từng câu của Luyện tập, nộp
   bài, cách hiện kết quả, Làm lại, Lượt giao, Quiz trong khoá học (Bài tập).

## 5. Điểm và kết quả

1. **Tổng điểm mỗi lượt bằng nhau** (Σ số câu × điểm mỗi câu của các dòng). Vì
   vậy Điểm đạt, Xếp loại, điểm chính thức, Kết quả học tập, Excel giữ nguyên
   nghĩa và so sánh được giữa các học viên.
2. Trang kết quả (học viên) và trang bài làm (quản trị, giáo viên) hiện **đúng bộ
   câu của lượt đó**, có đáp án và giải thích như đề thường.
3. **Xem thử** của người soạn: mỗi lần mở bốc một bộ mẫu.
4. **Thống kê**: phần tổng như cũ. Thêm bảng **Theo dòng luật** ("Chương 1 – Khó:
   gặp 120 lần, đúng 45%"): người dạy nhìn ra phần học viên yếu. Bảng **Theo từng
   câu** chỉ liệt kê câu đã xuất hiện, mỗi câu tính trên số lượt gặp phải nó.

## 6. Ghi chú trên màn hình (Owner 2026-12-10)

Admin và giáo viên phải hiểu được ngay trên màn hình, không cần đọc tài liệu. Mỗi
chỗ một câu ngắn, theo kiểu mô tả và tooltip (i) của UI Kit đang dùng:

| Nơi | Ghi chú |
| --- | --- |
| Chọn cách ở tab Câu hỏi | **Câu cố định**: mọi học viên làm cùng bộ câu. **Bốc câu mỗi lượt**: mỗi lượt làm một bộ câu mới từ ngân hàng, theo luật bên dưới; hợp với luyện tập nhiều lần và bài tập về nhà khó chép bài. |
| Trên bảng luật | Chỉ bốc câu lẻ đã Sẵn sàng, chấm tự động (8 dạng). Không bốc Tự luận, Nói và câu thuộc ngữ liệu, vì cần chấm tay hoặc làm lệch số câu giữa các lượt. Tooltip (i) liệt kê 8 dạng. |
| Cột "ngân hàng có N câu" của mỗi dòng | Tooltip: số câu khớp dòng này mà bốc được (đã trừ Tự luận, Nói, câu ngữ liệu và câu thuộc dòng trên). |
| Dưới bảng | "Mỗi lượt 10 câu, 10 điểm. Học viên được ưu tiên câu chưa gặp; hết câu mới thì gặp lại câu cũ." |
| Chế độ Đề thi | Cách "Bốc câu mỗi lượt" mờ đi, tooltip: "Đề thi cần mọi người làm cùng một đề; dùng Luyện tập hoặc Bài tập." Đề bốc câu không hiện trong danh sách chọn đề của chặng Bài thi tổ hợp, có ghi lý do. |
| Tab Xuất bản | "Xuất bản chốt luật và kho câu hiện có. Câu thêm vào ngân hàng sau đó chỉ vào đề khi xuất bản lại." Kèm dòng "Ngân hàng hiện có 31 câu khớp luật, phiên bản đang dùng có 23 câu" khi có câu mới. |
| Lỗi khi xuất bản | Nói rõ dòng thiếu và cách sửa: "Dòng 2 (Chương 1 – Khó) cần 4 câu, ngân hàng có 3. Thêm câu vào ngân hàng hoặc giảm số câu của dòng." |
| Trang bài làm, Xem thử | "Bộ câu của lượt này, bốc theo luật của phiên bản N." |
| Thống kê | "Mỗi câu tính trên số lượt gặp phải nó; xem bảng Theo dòng luật để thấy phần học viên còn yếu." |
| Học viên: thẻ đề | "Mỗi lần làm là một bộ câu mới." |
| "Dùng cho việc gì?" và guide nghiệp vụ | Thêm một dòng cho Bốc câu mỗi lượt: dùng khi nào, không dùng khi nào. |

## 7. Ngoài phạm vi

* Câu Tự luận, Nói, câu của ngữ liệu trong luật (nếu Owner chọn khuyến nghị ở
  điểm 3).
* Học viên tự chọn số câu hay chủ đề.
* Một đề vừa có câu cố định vừa có luật; nhiều phần trong đề bốc câu.
* Bốc câu cho Đề thi và chặng của Bài thi tổ hợp.
* Luyện theo câu sai (tự bốc lại câu học viên làm sai).
* Câu thêm vào ngân hàng tự vào đề mà không xuất bản lại.

---

# Dữ liệu và schema

Có đổi schema, cần database docs và kiểm migration trên MariaDB 11.4 sau khi
Owner duyệt. Không bảng mới.

| Bảng | Thêm cột | Ghi chú |
| --- | --- | --- |
| `core_assessment_quizzes` | `draw_rules` JSON NULL | Bảng luật của bản nháp; NULL là câu cố định (như hôm nay) |
| `core_assessment_quiz_versions` | `draw_rules` JSON NULL | Chụp khi xuất bản, bất biến |
| `core_assessment_quiz_version_questions` | `draw_line` SMALLINT NULL | Câu của kho thuộc dòng nào; NULL ở đề thường |

* JSON dạng `[{"category_id": 12, "with_children": true, "difficulty": "hard",
  "skill": null, "count": 4, "points": "1.00"}, …]`.
* Kho câu là các dòng `quiz_version_questions` của phiên bản, mỗi câu mang điểm
  của dòng nó thuộc. Phiên bản ghi `total_points` = tổng điểm một lượt.
* Bộ câu của lượt làm nằm trong `core_assessment_attempts.paper_order` có sẵn
  (danh sách câu theo thứ tự học viên thấy). Ở phiên bản bốc câu, câu không có
  trong danh sách là câu không bốc (đề thường vẫn đọc như cũ). Đáp án chỉ tạo
  cho câu đã bốc.
* Dữ liệu có sẵn: mọi cột NULL, đề cũ chạy y như cũ. Không đổi quyền.
* Mọi truy vấn theo `customer_id`; kho câu chỉ lấy câu cùng tenant, trong phạm vi
  người soạn.

---

# ADR và thứ tự làm

| Việc | Sửa quyết định nào | Schema |
| --- | --- | --- |
| Bốc câu mỗi lượt | ADR mới **ADR-0039** (theo yêu cầu "ADR riêng" của ADR-0025); ghi chú ở ADR-0025 và mục Ngoài phạm vi của ADR-0036 | Có |

Thứ tự: Owner duyệt đề xuất → ADR-0039 + database docs ba bảng → rà kiến trúc →
migration (kiểm MariaDB 11.4) → code → test → cập nhật LF-Core-Assessment, guide
nghiệp vụ → thử trên trình duyệt (admin, giáo viên, học viên).

---

# Rà hồi quy (LF-Regression-Audit)

Audit Level: **HIGH**: đụng xuất bản, bắt đầu lượt làm, thứ tự câu, chấm và
thống kê.

| Rủi ro | Cách giữ an toàn | Kiểm thử |
| --- | --- | --- |
| Đề thường đổi hành vi | Mọi nhánh mới chỉ chạy khi phiên bản có `draw_rules` | Bộ test Kiểm tra hiện có giữ nguyên |
| Lượt làm thiếu câu, lặp câu, lệch tổng điểm | Kiểm đủ câu khi xuất bản; một câu một dòng; tổng điểm tính từ luật | Test bốc nhiều lượt, kho vừa đủ, dòng trùng nhau |
| Tải lại trang ra bộ câu khác | Bộ câu ghi vào lượt làm lúc bắt đầu | Test làm tiếp, nộp từ tab cũ |
| Sửa câu ngân hàng làm đổi bài cũ | Kho câu chụp vào phiên bản | Test sửa và xoá câu sau xuất bản |
| Lộ câu chéo tenant hoặc ngoài phạm vi | Kho câu lọc `customer_id` và phạm vi người soạn | Test tenant khác, giáo viên khác |
| Thống kê, Excel đếm sai | Chỉ tính câu đã bốc | Test thống kê theo dòng và theo câu |

Lệnh tối thiểu sau khi làm: `php artisan test`, `php artisan docs:lint`,
`php artisan schema:drift --docs-only`, kiểm migration trên MariaDB 11.4; thử
trên trình duyệt bằng admin, giáo viên, học viên (chặn submit khi thử).

---

# Việc cần Owner duyệt

1. **Cách đặt luật**: bảng dòng "Danh mục · Độ khó · Kỹ năng · Số câu · Điểm/câu"
   như phần 2. Khuyến nghị: duyệt. Đủ cho cả trường học (theo chương) lẫn trung
   tâm (theo kỹ năng), dễ đọc hơn bảng kỹ năng × độ khó của Ghép tự động.
2. **Chế độ**: Luyện tập và Bài tập; không Đề thi, không chặng của Bài thi tổ hợp.
   Khuyến nghị: duyệt.
3. **Dạng câu**: chỉ câu tự chấm, câu lẻ (không Tự luận, Nói, ngữ liệu). Khuyến
   nghị: duyệt cho bản đầu, vì kết quả có ngay và không dồn việc chấm tay; ngữ
   liệu và câu chấm tay làm sau nếu cần.
   *Owner chốt 2026-12-10: giữ như đề xuất.*
4. **Ưu tiên câu chưa gặp**, luôn bật, không có tuỳ chọn. Khuyến nghị: duyệt.
5. **Kho câu chốt khi xuất bản**; câu mới vào ngân hàng cần xuất bản lại, tab
   Xuất bản báo số câu mới. Khuyến nghị: duyệt.

*Owner duyệt điểm 1, 2, 4, 5 ngày 2026-12-10 ("Duyệt cả 4").*

---

End of LF-Assessment-Draw-Rules-Proposal
