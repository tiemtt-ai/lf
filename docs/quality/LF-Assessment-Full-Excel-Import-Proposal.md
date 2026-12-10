# LF Assessment Full Excel Import Proposal

Version: 1.0

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-10

Document Path: quality/LF-Assessment-Full-Excel-Import-Proposal.md

---

# Mục đích

Đề xuất để Owner duyệt: **Nhập Excel đủ dạng câu**. Trung tâm chuyển cả ngân
hàng có sẵn vào LF bằng tệp, gồm Nối cặp, Sắp xếp, ngữ liệu (bài đọc kèm nhiều
câu), ảnh và âm thanh, thay vì soạn từng câu bằng form.

Đây là mục 2 trong ba việc tiếp theo của module Kiểm tra (Owner chọn làm tiếp
ngày 2026-12-10, sau Ngân hàng chung). Việc này sửa hai quyết định của
[ADR-0036](../adr/ADR-0036-Assessment-Universal-Platform.md): D8.7 ("Nối cặp và
Sắp xếp chỉ soạn bằng form") và D7.7 ("Excel chỉ mang chữ thường": phần ngữ
liệu và tệp). **Không đổi database.**

Owner duyệt cả bốn điểm ngày 2026-12-10 ("Duyệt 4 điểm nhập Excel"); quyết định
ghi ở ADR-0036 Amendment 1.23 (D7.12).

---

# Hiện trạng

* Nhập Excel (`AssessmentQuestionImportService`) nhận .xlsx hoặc CSV, tối đa 500
  dòng, mỗi dòng một câu, cả tệp lưu trong một giao dịch: một dòng lỗi thì không
  lưu gì.
* Nhập được 7 dạng: hai dạng trắc nghiệm, Đúng / Sai (cả nhiều ý), Đáp án ngắn
  (cả đáp án số), Điền chỗ trống, Tự luận, Nói.
* **Chưa nhập được:**
  * Nối cặp, Sắp xếp: nhập bị từ chối, xuất bị bỏ (có báo số câu bỏ).
  * Ngữ liệu: không có cách gắn câu vào một bài đọc. Xuất Excel ghi câu con của
    ngữ liệu như câu lẻ, nên **nhập lại thì câu mất ngữ liệu**.
  * Ảnh (tối đa 5 ảnh mỗi câu, ngữ liệu), âm thanh, video của ngữ liệu, ảnh của
    lựa chọn.
  * Công thức và định dạng: tệp chỉ mang chữ thường.

---

# Đề xuất

## 1. Nối cặp và Sắp xếp ghi ở cột Đáp án

Giống Điền chỗ trống đang ghi nhiều dòng trong một ô:

| Dạng | Cột Đáp án | Ví dụ |
|---|---|---|
| Sắp xếp | Mỗi dòng một mục, **theo thứ tự đúng**; 2–10 mục | `저는`<br>`학생`<br>`입니다` |
| Nối cặp | Mỗi dòng một cặp `vế trái = vế phải`; 2–10 cặp. Dòng chỉ có `= vế phải` là vế phải thừa, tối đa 5 | `사과 = quả táo`<br>`물 = nước`<br>`= bánh mì` |

Câu được trộn khi xuất bản như câu soạn bằng form. Xuất Excel ghi lại đúng dạng
này, nên tệp xuất nhập lại được.

## 2. Ngữ liệu nằm cùng trang tính

Thêm cột **"Ngữ liệu"**:

* Dòng có Dạng = **Ngữ liệu** là một bài đọc: cột Ngữ liệu là tiêu đề, cột Câu
  hỏi là nội dung. Kỹ năng, Độ khó dùng các cột sẵn có.
* Dòng câu hỏi ghi **cùng tiêu đề** ở cột Ngữ liệu là câu con của bài đó, theo
  thứ tự dòng trong tệp.
* Tiêu đề chỉ tìm trong chính tệp (không gắn vào ngữ liệu đã có trên LF, để
  tránh nhầm hai bài cùng tên). Hai dòng Ngữ liệu trùng tiêu đề thì báo lỗi.
* Xuất Excel ghi dòng Ngữ liệu ngay trước các câu con, nên nhập lại giữ nguyên
  bài đọc.

## 3. Ảnh và âm thanh: tải lên tệp .zip

* Nút Nhập Excel nhận thêm **.zip** gồm tệp Excel và các tệp ảnh, âm thanh, video
  để cùng thư mục.
* Thêm cột **"Ảnh"** (tối đa 5 tên tệp, cách nhau bằng `;`) và **"Âm thanh"** (1
  tên tệp). Dòng Ngữ liệu có thêm cột **"Video"**.
* Tệp đi qua Thư viện Media như tải lên bằng form: cùng giới hạn cỡ và kiểu tệp,
  cùng bước quét, thuộc người nhập. Tên tệp không có trong .zip, hoặc trong .zip
  có tệp không ai dùng, đều báo lỗi trước khi lưu.
* Ảnh của từng lựa chọn vẫn chỉ gắn bằng form (ít dùng; mỗi lựa chọn cần một cột
  riêng sẽ làm tệp rối).

## 4. Xuất Excel có lựa chọn "Kèm ảnh, âm thanh (.zip)"

Mặc định vẫn xuất .xlsx như nay, cột Ảnh / Âm thanh / Video ghi tên tệp. Chọn
"Kèm ảnh, âm thanh" thì tải về .zip có cả tệp, nhập lại được ngay.

## 5. Giữ nguyên

* Nội dung vẫn là chữ thường (D7.7): công thức, chữ đậm, bảng vẫn soạn bằng form.
* Một dòng lỗi thì không lưu gì; lỗi báo theo số dòng như nay.
* Tối đa 500 dòng mỗi lần nhập (tính cả dòng Ngữ liệu), 5.000 câu mỗi lần xuất;
  .zip theo giới hạn tệp hiện có (500 MB).
* Câu và ngữ liệu nhập vào mặc định **không** Dùng chung (ADR-0040).

---

# Điểm cần Owner duyệt

1. Nối cặp, Sắp xếp ghi ở cột Đáp án theo bảng ở mục 1.
2. Ngữ liệu nằm cùng trang tính, câu con nhận bài đọc theo tiêu đề trong tệp;
   không gắn vào ngữ liệu đã có.
3. Ảnh, âm thanh, video nhập bằng .zip; ảnh lựa chọn vẫn chỉ gắn bằng form.
4. Xuất Excel có lựa chọn kèm tệp (.zip).

Duyệt xong: viết Amendment cho ADR-0036 (không migration), sửa nhập / xuất, tệp
mẫu, hướng dẫn nghiệp vụ mục 6.5, test, rồi thử trên trình duyệt.
