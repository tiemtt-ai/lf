# ADR-0040 — Ngân hàng chung của trung tâm

Version: 1.0

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-11

Proposal Date: 2026-12-10

Approval Date: 2026-12-10 (sáu điểm của đề xuất
[LF-Assessment-Shared-Bank-Proposal](../quality/LF-Assessment-Shared-Bank-Proposal.md), "Duyệt cả 6")

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0040-Assessment-Shared-Bank.md

Related ADRs:

* [ADR-0025 — Assessment Simple Administration](ADR-0025-Assessment-Simple-Administration.md): "Chia sẻ câu hỏi/đề giữa giáo viên: giai đoạn 2, theo mô hình ADR-0021"
* [ADR-0036 — Assessment Universal Platform](ADR-0036-Assessment-Universal-Platform.md): đề chung (D4.13), Nhân bản đề (D11); mục Ngoài phạm vi "Chia sẻ câu hỏi và đề giữa giáo viên"
* [ADR-0021 — Media Sharing Within Tenant](ADR-0021-Media-Sharing-Within-Tenant.md): mô hình chia sẻ trong trung tâm (quản trị thấy hết, D5 quyền nội dung)
* [ADR-0033 — Teacher Permissions And Tenant Owner](ADR-0033-Teacher-Permissions-And-Tenant-Owner.md): quyền `assessment.authoring`
* [ADR-0039 — Bốc câu mỗi lượt](ADR-0039-Assessment-Draw-Rules.md): kho câu của Bốc câu

---

# Context

Giáo viên chỉ thấy câu hỏi và ngữ liệu do mình tạo. Quản trị dựng ngân hàng cho
cả trung tâm nhưng giáo viên không ghép đề được từ đó; Ghép tự động và Bốc câu
mỗi lượt của giáo viên chỉ chạy trên câu của họ. Tiêu chí chấm và đề của quản trị
đã dùng chung một phần (bộ tiêu chí của quản trị; đề chung để giao và Xem thử).

Có câu không được cho giáo viên thấy (đề thi thật, đề thi thử thu phí), nên không
thể mặc định mọi câu của quản trị là chung.

Owner duyệt đề xuất ngày 2026-12-10, chọn cách "công tắc Dùng chung trên câu hỏi,
ngữ liệu" thay vì gán giáo viên cho từng đề.

# Decision

## D1 — Công tắc Dùng chung

1. Câu hỏi lẻ và ngữ liệu có công tắc **Dùng chung với giáo viên**, mặc định tắt.
2. Câu con của ngữ liệu theo ngữ liệu; không có cờ riêng.
3. Phạm vi duy nhất là "mọi giáo viên của trung tâm" (cùng `customer_id`). Không
   chia sẻ cho từng người, từng nhóm; không chia sẻ chéo trung tâm.
   *Mở rộng bởi ADR-0041 (2026-12-11):* công tắc thành ba mức Chỉ mình tôi /
   Người được chọn / Cả trung tâm; Cả trung tâm vẫn là `is_shared`.
4. Tiêu chí chấm giữ quy tắc hiện có.

## D2 — Ai bật, ai tắt

1. Quản trị bật / tắt mọi câu, ngữ liệu của trung tâm.
2. Người tạo bật / tắt câu, ngữ liệu của mình.
3. Bật / tắt trên form và hàng loạt ở danh sách Câu hỏi, Ngữ liệu (các dòng đã
   chọn, hoặc mọi dòng theo bộ lọc của người đó). Hộp xác nhận nói số dòng.
   *(Thay bởi ADR-0041 D6.2, Amendment 1.3: chỉ đặt ở nút Chia sẻ của danh sách,
   form không có mục Chia sẻ.)*
4. Ghi người bật và lúc bật.

## D3 — Hai quyền: dùng và sửa

1. **Được dùng** = được sửa ∪ câu, ngữ liệu dùng chung của trung tâm. Quản trị
   dùng và sửa mọi thứ như hiện nay.
2. Giáo viên với nội dung dùng chung của người khác **được**: thấy trong Ngân
   hàng (lọc Nguồn: Của tôi / Dùng chung / Tất cả), xem nội dung, đáp án, media ở
   chế độ chỉ đọc; thêm vào đề; Ghép tự động; Bốc câu mỗi lượt; **Nhân bản câu**
   lẻ thành câu của mình.
3. **Không được**: sửa, xoá, đổi trạng thái, đổi Dùng chung; xuất Excel (xuất chỉ
   câu của mình); thêm câu con vào ngữ liệu của người khác.
4. Media trong câu dùng chung hiện theo quyền nội dung (ADR-0021 D5), không cần
   chia sẻ tệp trong thư viện Media.
5. Kết quả, Thống kê, chấm bài của giáo viên không mở rộng: vẫn theo đề.

## D4 — Sửa, tắt, xoá nội dung đang được dùng

1. Sửa: bản nháp mọi đề đang dùng câu đổi theo, kể cả đề của giáo viên khác; đề
   đã xuất bản không đổi. Trang đề ghi câu là Dùng chung, người tạo có thể sửa.
2. Tắt Dùng chung: được. Câu đã nằm trong đề của giáo viên vẫn ở đó và vẫn xuất
   bản được; giáo viên không thêm mới được. Đề Bốc câu mỗi lượt không còn bốc câu
   đó từ lần xuất bản sau. Thông báo nói số đề của người khác đang có câu.
3. Xoá: giữ quy tắc hiện có (câu đang nằm trong đề thì không xoá); thông báo chỉ
   nói số lượng, không nêu tên đề của người khác.

## D5 — Nhân bản

1. Nhân bản câu: tạo câu mới của người bấm, cùng nội dung, đáp án, media, danh
   mục, thuộc tính; giữ trạng thái của câu gốc (Lưu trữ thành Nháp); không Dùng
   chung. Chỉ câu lẻ (ngữ liệu chưa).
2. Nhân bản đề chung: giáo viên nhân bản được đề chung (đề đã xuất bản của quản
   trị) thành đề nháp của mình. Câu giáo viên được dùng đi theo; câu khác bị bỏ, hộp
   Nhân bản báo trước số câu bị bỏ. Đề chung hiện ở danh sách Đề / Bài tập của giáo
   viên khi lọc Nguồn "Đề chung", chỉ có Xem thử và Nhân bản.

## D6 — Dữ liệu

1. `core_assessment_questions`, `core_assessment_passages`: thêm `is_shared`
   BOOLEAN NOT NULL DEFAULT false, `shared_by` BIGINT UNSIGNED NULL (FK users),
   `shared_at` TIMESTAMP NULL; `shared_by`, `shared_at` có giá trị khi và chỉ khi
   đang Dùng chung.
2. Câu con của ngữ liệu luôn `is_shared = false` (CHECK).
3. Chỉ mục `(customer_id, is_shared, status)`.
4. Không bảng chia sẻ riêng (một phạm vi duy nhất). Chia sẻ cho từng người sau
   này thì thêm bảng; cờ này giữ nghĩa "mọi giáo viên".
   *Đã thêm bởi ADR-0041 (2026-12-11):* bảng `core_assessment_shares` giữ người
   được chọn; `is_shared` giữ nghĩa Cả trung tâm.
5. Dữ liệu có sẵn: `false`. Đề, phiên bản, bài làm cũ không đổi.

## D7 — Ghi chú trên màn hình

*(ADR-0041 Amendment 1.3: lời giải thích nằm ở hộp Chia sẻ của danh sách, form
không còn công tắc.)* Công tắc trên form giải thích ai thấy, ai sửa và nhắc để riêng câu đề thi thật;
danh sách có ô lọc Nguồn, nhãn Dùng chung và tên người tạo; câu dùng chung trong
đề của giáo viên có nhãn; hộp bật hàng loạt nói số dòng; tắt khi đang được dùng
nói số đề của người khác.

# Consequences

* Trung tâm dựng một ngân hàng cho nhiều giáo viên; Ghép tự động, Bốc câu của
  giáo viên có đủ câu.
* Mọi truy vấn của giáo viên phải chọn đúng một trong hai phạm vi (dùng / sửa).
  Mức rà hồi quy HIGH.
* Ngoài phạm vi: chia sẻ cho từng người hoặc tổ bộ môn; nhiều giáo viên cùng soạn
  một đề; giáo viên dùng chung đề của mình; nhân bản ngữ liệu; chuyển quyền sở hữu
  khi giáo viên nghỉ; chia sẻ giữa trung tâm.

# Implementation Notes

* Migration `2026_12_10_000300_add_assessment_shared_bank`.
* `AssessmentQuestionService::usable()`, `AssessmentPassageService::usable()` cho
  phạm vi dùng; `scoped()` giữ nghĩa phạm vi sửa.
* Đã làm 2026-12-10: `AssessmentSharing` (bật/tắt, đếm đề của người khác),
  `AssessmentQuestionService::copy()`, `AssessmentQuizService::duplicateSkipped()`;
  route `questions.share.*`, `passages.share.*`, `questions.copy`; test
  `AssessmentSharedBankTest` (SQLite và MariaDB 11.4). Cùng ngày: popup Thêm câu
  hỏi có nhãn Dùng chung và lọc Của ai (Tất cả / Của tôi / Dùng chung).
