# LF Assessment Shared Bank Proposal

Version: 1.0

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-10

Document Path: quality/LF-Assessment-Shared-Bank-Proposal.md

---

# Mục đích

Đề xuất để Owner duyệt: **Ngân hàng chung của trung tâm**. Giáo viên dùng được
câu hỏi và ngữ liệu mà quản trị (hoặc giáo viên khác) cho dùng chung, để ghép
đề, Ghép tự động và Bốc câu mỗi lượt, mà không sửa được nội dung của người khác.

Đây là việc "Chia sẻ câu hỏi/đề giữa giáo viên: giai đoạn 2, theo mô hình
ADR-0021" của [ADR-0025](../adr/ADR-0025-Assessment-Simple-Administration.md)
và mục Ngoài phạm vi của
[ADR-0036](../adr/ADR-0036-Assessment-Universal-Platform.md). Owner chọn làm
tiếp việc này ngày 2026-12-10.

Owner duyệt cả sáu điểm ngày 2026-12-10 ("Duyệt cả 6"); quyết định ghi ở
[ADR-0040](../adr/ADR-0040-Assessment-Shared-Bank.md).

---

# Hiện trạng

| Nội dung | Quản trị | Giáo viên |
|---|---|---|
| Câu hỏi, ngữ liệu | Thấy, sửa mọi nội dung của trung tâm | Chỉ thấy câu và ngữ liệu **mình tạo** (`AssessmentQuestionService::scoped`, `AssessmentPassageService::scoped`) |
| Tiêu chí chấm | Mọi bộ | Bộ của mình; **dùng** (chỉ xem) bộ của quản trị |
| Đề | Mọi đề | Đề của mình; **đề chung** (đề của quản trị) chỉ giao và Xem thử |
| Danh mục | Quản lý | Dùng chung cả trung tâm |
| Media | Mọi tệp | Tệp của mình và tệp được chia sẻ ([ADR-0021](../adr/ADR-0021-Media-Sharing-Within-Tenant.md)) |

Hệ quả:

* Quản trị dựng ngân hàng hàng nghìn câu, nhưng giáo viên không ghép đề được từ
  đó; mỗi giáo viên phải tự soạn lại.
* Bốc câu mỗi lượt và Ghép tự động của giáo viên chỉ chạy trên câu của chính họ,
  thường quá ít câu.
* Hai giáo viên cùng dạy một khối không dùng lại được câu của nhau.

---

# Ai cần, dùng thế nào

* **Trung tâm ngoại ngữ, luyện thi:** tổ chuyên môn hoặc quản trị soạn ngân hàng
  theo trình độ; giáo viên lớp lấy câu ra ghép bài tập, đề ôn cho lớp mình.
* **Trường phổ thông (lớp 1–12):** tổ bộ môn góp câu chung theo khối, chương;
  từng giáo viên ra đề 15 phút, 1 tiết từ kho chung.
* **Đại học:** bộ môn có kho câu chung cho một học phần nhiều lớp, nhiều giảng
  viên.
* Ngược lại, có câu **không được** cho giáo viên thấy: câu của đề thi thật, đề
  thi thử có thu phí. Vì vậy không thể mặc định mọi câu của quản trị là chung.

---

# Hai cách làm (trả lời câu hỏi "gán quyền tại mỗi đề?")

| | A. Đánh dấu "Dùng chung" trên câu hỏi, ngữ liệu (đề xuất) | B. Gán giáo viên cho từng đề |
|---|---|---|
| Ý tưởng | Mỗi câu / ngữ liệu có công tắc Dùng chung. Câu dùng chung vào kho chung, mọi giáo viên của trung tâm dùng được. | Ở mỗi đề, quản trị chọn giáo viên được dùng / sửa đề đó (như Giao chấm theo đề). |
| Giải quyết | Giáo viên tự ghép đề, Ghép tự động, Bốc câu từ kho chung. | Giáo viên cùng soạn một đề có sẵn. |
| Không giải quyết | Cùng sửa một đề (vẫn là đề của một người). | Giáo viên vẫn không lấy được câu lẻ để ra đề của mình; Bốc câu vẫn chỉ trên câu của họ. |
| Thao tác | Bật hàng loạt theo bộ lọc (ví dụ cả danh mục "Lớp 6 › Chương 1"). | Phải gán từng đề cho từng người. |

Đề xuất làm **A**. Nhu cầu chính là "lấy câu từ kho chung để ra đề của mình", và
A làm được cả Ghép tự động, Bốc câu. Việc giáo viên dùng lại **cả đề** của quản
trị thì giải bằng **Nhân bản đề chung** (điểm 5) thay vì gán quyền từng đề. Cùng
soạn một đề (B) để ngoài phạm vi; khi cần sẽ làm riêng.

---

# Đề xuất

## 1. Một công tắc "Dùng chung"

* Câu hỏi lẻ và ngữ liệu có công tắc **Dùng chung với giáo viên**, mặc định tắt.
* Câu con của ngữ liệu theo ngữ liệu: ngữ liệu dùng chung thì cả nhóm câu dùng
  chung; không bật riêng từng câu con.
* Chỉ trong một trung tâm. Không có chia sẻ cho từng giáo viên cụ thể (bản đầu).
* Tiêu chí chấm giữ như hiện nay (bộ của quản trị đã dùng chung).

## 2. Ai bật, ai tắt

* **Quản trị:** bật / tắt cho mọi câu và ngữ liệu của trung tâm.
* **Người tạo (giáo viên):** bật / tắt cho câu, ngữ liệu của mình; đó là cách
  giáo viên góp câu vào kho chung.
* Bật / tắt được từng câu trên form, và **hàng loạt** ở danh sách Câu hỏi, Ngữ
  liệu: chọn nhiều hoặc chọn "mọi câu theo bộ lọc" → Dùng chung / Thôi dùng chung.
* Ghi lại ai bật và lúc nào.

## 3. Giáo viên làm được gì với câu dùng chung

| Được | Không được |
|---|---|
| Thấy ở Ngân hàng câu hỏi (lọc "Của tôi / Dùng chung"), xem nội dung, đáp án, media | Sửa, xoá, đổi trạng thái, đổi Dùng chung |
| Thêm vào đề của mình, Ghép tự động, Bốc câu mỗi lượt | Nhập lại / xuất Excel câu của người khác (xuất chỉ câu của mình) |
| **Nhân bản thành câu của mình** để sửa theo ý | |

* Nhãn **Dùng chung** và tên người tạo hiện trên danh sách và trong đề.
* Học viên không thấy gì khác: bài làm vẫn đọc bản chụp của phiên bản đề.

## 4. Khi người tạo sửa, tắt hay xoá câu đang được dùng

* **Sửa:** như hiện nay, bản nháp của mọi đề đang dùng câu đổi theo, kể cả đề
  của giáo viên khác. Trang đề của giáo viên ghi "Câu dùng chung: người tạo có
  thể sửa; đề đã xuất bản không đổi". Phiên bản đã xuất bản không đổi.
* **Tắt Dùng chung:** được. Câu đã nằm trong đề của giáo viên vẫn ở đó và vẫn
  xuất bản được (giáo viên đã thấy câu đó rồi); giáo viên chỉ không thêm mới
  được. Với Bốc câu mỗi lượt, lần xuất bản sau không còn bốc câu đó.
* **Xoá:** như hiện nay, câu đang nằm trong đề nào thì không xoá được; thông báo
  nói số đề đang dùng, không nêu tên đề của người khác.

## 5. Nhân bản đề chung

* Giáo viên được **Nhân bản** đề chung (đề của quản trị) thành đề nháp của
  mình, rồi sửa, thêm bớt câu.
* Câu dùng chung đi theo bản sao. Câu không dùng chung bị bỏ; hộp Nhân bản báo
  trước "N câu không dùng chung sẽ không được chép".
* Giáo viên vẫn không sửa, xuất bản đề chung gốc.

## 6. Dữ liệu đang có

* Khi bật tính năng, **không câu nào tự thành dùng chung** (giống ADR-0021 D9):
  câu đề thi thật không lộ ra. Quản trị lọc theo danh mục rồi bật hàng loạt.
* Đề, phiên bản, bài làm cũ không đổi.

## 7. Ghi chú trên màn hình

| Nơi | Ghi chú |
|---|---|
| Công tắc Dùng chung trên form | "Mọi giáo viên của trung tâm thấy và dùng được câu này để ra đề; chỉ bạn và quản trị sửa được. Câu của đề thi thật nên để riêng." |
| Danh sách Câu hỏi của giáo viên | Ô lọc Nguồn: Của tôi / Dùng chung / Tất cả |
| Câu dùng chung trong đề của giáo viên | Nhãn Dùng chung, tên người tạo |
| Bật hàng loạt | Hộp xác nhận nói số câu sẽ thành dùng chung |
| Tắt khi câu đang được dùng | "Câu đang có trong N đề của giáo viên khác; các đề đó giữ câu, chỉ không thêm mới được." |

## 8. Ngoài phạm vi

* Chia sẻ cho từng giáo viên hoặc từng nhóm (tổ bộ môn).
* Nhiều giáo viên cùng soạn một đề (cách B).
* Giáo viên dùng chung đề của mình cho giáo viên khác.
* Chuyển quyền sở hữu câu khi giáo viên nghỉ (quản trị vẫn sửa được mọi câu).
* Chia sẻ giữa các trung tâm, chợ đề.

---

# Dữ liệu và schema (sơ bộ, chốt ở ADR và database docs)

* `core_assessment_questions`, `core_assessment_passages`: thêm `is_shared`
  (boolean, mặc định 0), `shared_by`, `shared_at`. Câu con của ngữ liệu đọc cờ
  của ngữ liệu.
* Không cần bảng chia sẻ riêng như `media_file_shares` vì bản đầu chỉ có một
  phạm vi ("mọi giáo viên của trung tâm"). Nếu sau này chia sẻ cho từng người
  thì thêm bảng, cờ này vẫn giữ nghĩa "mọi giáo viên".
* Chỉ mục cho truy vấn kho chung: `(customer_id, is_shared, status)`.
* Media trong câu dùng chung: giáo viên xem được qua câu (theo quyền nội dung,
  như ADR-0021 D5), không cần chia sẻ tệp trong thư viện Media.

---

# ADR và thứ tự làm

1. Owner duyệt đề xuất này.
2. Viết **ADR-0040 — Ngân hàng chung của trung tâm**, ghi chú cập nhật ở
   ADR-0025 và ADR-0036.
3. Database docs cho hai cột của câu hỏi, ngữ liệu; kiểm `schema:drift`.
4. Migration, kiểm trên MariaDB 11.4 tạm.
5. Code: phạm vi đọc (`scoped` tách "được sửa" và "được dùng"), danh sách, form,
   bật hàng loạt, nhân bản câu, nhân bản đề chung, Ghép tự động, Bốc câu.
6. Test, tài liệu nghiệp vụ, thử trên trình duyệt bằng admin và teacher1.

---

# Rà hồi quy (LF-Regression-Audit)

Mức **HIGH**: đổi phạm vi quyền của giáo viên.

* Cô lập trung tâm: mọi truy vấn kho chung lọc `customer_id`; test chéo trung
  tâm.
* Tách hai quyền: **dùng** (thấy, thêm vào đề) và **sửa** (sửa, xoá, đổi cờ).
  Mọi chỗ hiện dùng `scoped()` cho thao tác ghi phải giữ "chỉ của mình".
* Kết quả, Thống kê, chấm bài của giáo viên vẫn theo đề, không mở rộng theo câu.
* Xuất Excel của giáo viên không lẫn câu của người khác.
* Học viên không có đường mới tới ngân hàng.

---

# Việc cần Owner duyệt

*Owner duyệt cả sáu điểm ngày 2026-12-10 ("Duyệt cả 6").*

1. Làm theo cách **A** (công tắc Dùng chung trên câu hỏi, ngữ liệu), không gán
   quyền từng đề.
2. Quản trị bật / tắt mọi câu; giáo viên bật / tắt câu của mình.
3. Quyền của giáo viên với câu dùng chung như bảng điểm 3, gồm Nhân bản câu.
4. Sửa, tắt, xoá câu đang được dùng như điểm 4.
5. Giáo viên Nhân bản được đề chung, câu không dùng chung bị bỏ (điểm 5).
6. Dữ liệu cũ mặc định không dùng chung (điểm 6).
