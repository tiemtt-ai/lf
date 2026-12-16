# ADR-0042 — Câu tương đương

Version: 1.2

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-16

Proposal Date: 2026-12-16

Approval Date: 2026-12-16 (sáu điểm của đề xuất
[LF-Assessment-Question-Variants-Proposal](../quality/LF-Assessment-Question-Variants-Proposal.md),
Phần A; và sáu điểm bổ sung khi viết ADR, Owner "Duyệt cả 6 điểm")

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0042-Assessment-Question-Variants.md

Related ADRs:

* [ADR-0025 — Assessment Simple Administration](ADR-0025-Assessment-Simple-Administration.md): phiên bản bất biến (D5), xuất bản (D6), xoá và lưu trữ câu đã dùng (D9)
* [ADR-0036 — Assessment Universal Platform](ADR-0036-Assessment-Universal-Platform.md): ba chế độ (D3), Bài thi tổ hợp (D5), Trộn thứ tự (D10.6), Sửa đáp án (Amendment 1.8)
* [ADR-0039 — Bốc câu mỗi lượt](ADR-0039-Assessment-Draw-Rules.md): kho câu chụp vào phiên bản, bộ câu của lượt trong `paper_order`, ưu tiên câu chưa gặp
* [ADR-0040 — Ngân hàng chung](ADR-0040-Assessment-Shared-Bank.md), [ADR-0041 — Chia sẻ ba mức](ADR-0041-Resource-Sharing-Levels.md): phạm vi dùng câu, câu con theo ngữ liệu (D8.5)
* [ADR-0006 — AI Foundation](ADR-0006-AI-Foundation.md): Phần B của đề xuất (AI tạo câu tương tự) **không** thuộc ADR này

---

# Context

Một đề câu cố định cho mọi lượt cùng một bộ câu. Học sinh ôn nhiều lần thì nhớ
đáp án thay vì nắm dạng bài. Đề thi thật có cấu trúc giống đề ôn nhưng nội dung
khác.

Bốc câu mỗi lượt (ADR-0039) bốc ngẫu nhiên theo luật Danh mục, Độ khó, Kỹ năng,
nên không giữ được thứ tự dạng câu. Nó cũng không bốc Tự luận, Nói, câu ngữ liệu,
và giới hạn 20 dòng luật. Các đề Owner nhập ngày 2026-12-16 (đề 49–59) mỗi đề
một danh mục, nhiều Tự luận, đề Tiếng Anh có bài đọc, đến 40 câu, nên không dùng
được ADR-0039.

Owner duyệt hướng ngày 2026-12-16: giữ khung đề (số câu, thứ tự dạng câu, điểm
từng câu), mỗi lượt đổi câu ở từng vị trí sang một câu cùng dạng.

Hiện trạng đã kiểm trong code ngày 2026-12-16:

* Đề thêm ngữ liệu thì mang các câu con đã Sẵn sàng theo thứ tự ngữ liệu; câu con
  bỏ được từng câu (`AssessmentQuizDraftService::addQuestions`).
* `core_assessment_quiz_version_questions` duy nhất theo `(quiz_version_id,
  sort_order)` và `(quiz_version_id, question_id)`; `draw_line` 1–20 chỉ dùng cho
  phiên bản bốc câu.
* Lượt làm của phiên bản bốc câu chỉ gồm câu có trong `paper_order.questions`
  (`AssessmentAttemptService::onPaper`, `AssessmentPaperOrder::apply`); câu đã gặp
  lấy theo câu gốc qua mọi phiên bản (`AssessmentDrawService::seenQuestionIds`).
* Câu con của ngữ liệu không có chia sẻ riêng, theo ngữ liệu (ADR-0041 D8.5).

# Decision

## D1 — Nhóm tương đương ở ngân hàng

1. Một **câu lẻ** (không thuộc ngữ liệu) có thể có **câu tương đương**. Câu gốc và
   các câu tương đương của nó là một **nhóm tương đương**.
2. Câu tương đương **cùng dạng câu** với câu gốc. Độ khó, kỹ năng, danh mục, điểm
   mặc định, cách tính điểm, tiêu chí chấm mặc định chép từ câu gốc khi tạo; sửa
   riêng được, trừ dạng câu.
3. **Một tầng**: câu tương đương không có câu tương đương; câu gốc không là câu
   tương đương của câu khác.
4. Một nhóm tối đa **20 câu** (câu gốc và 19 câu tương đương).
5. Câu gốc có câu tương đương thì không đổi được dạng câu. Câu tương đương không
   đổi được dạng câu.
6. Câu tương đương là câu bình thường: nội dung, đáp án, giải thích, ảnh, âm thanh,
   trạng thái Nháp / Sẵn sàng / Lưu trữ như câu khác.

## D2 — Ngữ liệu tương đương

1. Ngữ liệu có thể có **ngữ liệu tương đương**, cùng quy tắc một tầng và tối đa
   20 như D1.
2. Đơn vị đổi là **cả ngữ liệu cùng các câu con**.
3. Ngữ liệu tương đương **khớp** ngữ liệu gốc khi các câu con Sẵn sàng của hai bên
   có **cùng số câu và cùng dạng câu theo thứ tự ngữ liệu**. Ngữ liệu không khớp
   vẫn lưu được; màn hình ghi "Chưa khớp với ngữ liệu gốc: …" và nó không vào kho
   khi xuất bản (D5.2).
4. Câu con của ngữ liệu không có câu tương đương riêng (D1.1).

## D3 — Tạo, gắn, tách

1. **Tạo câu tương đương**: nhân bản câu gốc thành câu tương đương (trạng thái
   Nháp) rồi mở form để sửa. Ngữ liệu: **Tạo ngữ liệu tương đương** nhân bản ngữ
   liệu cùng các câu con.
2. **Gắn câu có sẵn**: chọn câu cùng dạng, "Đặt làm câu tương đương của…". Câu
   được gắn phải là câu lẻ, không có câu tương đương, không là câu tương đương
   của câu khác, và không nằm trong bản nháp của đề nào. Chia sẻ riêng của nó bị
   bỏ, theo câu gốc (D4); hộp xác nhận nói trước.
3. **Tách khỏi nhóm**: câu tương đương thành câu lẻ thường, mức chia sẻ Chỉ mình
   tôi.
4. Chỉ người **sửa được câu gốc** (người tạo câu gốc, quản trị) mới tạo, gắn, tách,
   sửa, xoá câu tương đương.

## D4 — Chia sẻ và phạm vi theo câu gốc

1. Câu tương đương **không có mức chia sẻ riêng**; ai dùng được câu gốc thì dùng
   được cả nhóm, như câu con theo ngữ liệu (ADR-0041 D8.5). Chia sẻ đặt ở câu gốc.
2. Người nhận câu gốc được chia sẻ chỉ dùng, không sửa nhóm (ADR-0041 D4). Họ
   Nhân bản câu gốc được thành câu của mình; Nhân bản chỉ chép câu gốc, không
   chép nhóm.
3. Câu tương đương **không hiện** ở danh sách Câu hỏi và các bộ chọn (Thêm câu
   hỏi, Ghép tự động, kho Bốc câu mỗi lượt). Chúng hiện trong khối "Câu tương
   đương (N)" của câu gốc. Danh sách có nhãn "N câu tương đương" trên câu gốc.

## D5 — Xuất bản

1. Đề **Câu cố định** không có công tắc mới. Phiên bản Luyện tập, Bài tập: vị trí
   có câu gốc mang nhóm tương đương thì xuất bản chụp thêm câu tương đương; vị trí
   khác như hôm nay. Phiên bản **Đề thi** không chụp câu tương đương (rà kiến trúc
   2026-12-16).
2. Câu tương đương vào kho khi: **Sẵn sàng**, tệp đã sẵn sàng, đáp án hợp lệ (cùng
   kiểm tra như câu của đề thường). Ngữ liệu tương đương: Sẵn sàng và khớp (D2.3);
   chỉ câu con ở đúng các vị trí mà đề dùng của ngữ liệu gốc được chụp.
3. Câu không đủ điều kiện bị bỏ qua, **không chặn xuất bản**; tab Xuất bản ghi số
   câu bỏ và lý do theo vị trí.
4. Mỗi câu tương đương chụp mang **vị trí** (D8.3) và điểm, phần (section) của vị
   trí. Câu gốc vẫn chụp như hôm nay.
5. Kho một phiên bản tối đa **2.000 câu**; vượt thì mỗi vị trí giữ câu gốc và một
   phần câu tương đương chọn ngẫu nhiên theo tỉ lệ (như ADR-0039 D3.3); tab Xuất
   bản ghi đã bớt.
6. `question_count` và `total_points` của phiên bản tính theo vị trí, như đề
   thường.
7. Câu tương đương thêm hay sửa sau khi xuất bản chỉ vào đề khi xuất bản lại; tab
   Xuất bản báo khi nhóm trong ngân hàng khác kho của phiên bản.
8. Đề **Bốc câu mỗi lượt** không dùng câu tương đương.

## D6 — Bắt đầu lượt làm

1. Chế độ **Luyện tập** và **Bài tập** (gồm Quiz trong khoá học, Lượt giao): khi
   tạo lượt làm, ở mỗi vị trí có câu tương đương chọn **một** câu trong nhóm
   (câu gốc hoặc câu tương đương); vị trí ngữ liệu chọn một ngữ liệu và lấy các
   câu con tương ứng. Bộ câu ghi vào `paper_order`.
2. **Ưu tiên câu chưa gặp**: câu đã có trong lượt trước của cùng học viên trên
   cùng đề (mọi phiên bản, theo câu gốc của bản chụp) chọn sau; gặp hết thì chọn
   câu **gặp lâu nhất**. Luôn bật.
3. **Đề thi** và chặng **Bài thi tổ hợp**: luôn dùng câu gốc ở mọi vị trí. Chế độ là
   của **phiên bản** (ADR-0036 D5.1, chụp khi xuất bản): phiên bản Đề thi không có
   câu tương đương (D5.1); lượt con của chặng đọc câu gốc. Đổi chế độ có hiệu lực
   khi xuất bản lại, như mọi cài đặt khác (sửa theo rà kiến trúc 2026-12-16).
4. Trộn câu, trộn lựa chọn (ADR-0036 D10.6) áp dụng sau khi chọn câu. Không trộn
   thì thứ tự theo vị trí.
5. Làm tiếp, tải lại, máy khác: cùng bộ câu. Lượt làm chỉ lưu, Kiểm tra, nộp câu
   trong bộ của nó (như ADR-0039 D4.4).
6. Xem thử của người soạn chọn một bộ mẫu mỗi lần mở, có nút "Đổi bộ câu".

## D7 — Điểm, kết quả, thống kê

1. Mọi lượt cùng số câu và cùng `max_score`; điểm chính thức, Điểm đạt, Xếp loại,
   Kết quả học tập, Excel kết quả không đổi cách tính.
2. Trang làm bài, kết quả, bài làm, trang chấm hiện đúng câu của lượt. Trang chấm
   và trang bài làm ghi "Câu tương đương của vị trí N" khi câu không phải câu gốc.
3. Câu Tự luận, Nói chấm theo tiêu chí chấm của chính câu đó.
4. Sửa đáp án sau khi thi (ADR-0036 Amendment 1.8) áp dụng theo từng câu chụp.
5. Thống kê có bảng **Theo vị trí**: gộp các câu của một vị trí (số lượt gặp, tỉ lệ
   đúng hoặc điểm trung bình); mở một vị trí thấy từng câu, mỗi câu tính trên số
   lượt gặp nó. Bảng theo câu chỉ liệt kê câu đã xuất hiện.

## D8 — Dữ liệu

1. `core_assessment_questions.variant_of_id` BIGINT UNSIGNED NULL: câu gốc của câu
   tương đương; NULL ở câu gốc và câu thường. Khoá ngoại kép `(variant_of_id,
   customer_id)` tới `core_assessment_questions(id, customer_id)`; `INDEX
   (customer_id, variant_of_id)`. Không có CHECK "không tự trỏ": MariaDB 11.4 không
   cho CHECK dùng cột `AUTO_INCREMENT` (lỗi 1901, rà kiến trúc 2026-12-16); quy tắc
   một tầng ở ứng dụng (D8.6) chặn luôn trường hợp này.
2. `core_assessment_passages.variant_of_id` BIGINT UNSIGNED NULL: cùng cách như D8.1.
3. `core_assessment_quiz_version_questions.variant_slot` INT UNSIGNED NULL: vị trí
   của câu trong phiên bản có câu tương đương, bằng `sort_order` của câu gốc ở
   vị trí đó. Câu gốc của vị trí có nhóm: `variant_slot = sort_order`; câu tương
   đương: `variant_slot` = `sort_order` của câu gốc tương ứng (câu con ngữ liệu
   theo thứ tự trong ngữ liệu); vị trí không có nhóm: NULL. `CHECK (variant_slot
   IS NULL OR draw_line IS NULL)`. Câu tương đương lấy `sort_order` sau mọi câu
   gốc nên hai khoá duy nhất có sẵn giữ nguyên.
4. Lượt làm: câu có `variant_slot` khác NULL chỉ thuộc lượt khi có trong
   `paper_order.questions` (mở rộng `onPaper` và `AssessmentPaperOrder::apply`).
   Lượt không có `paper_order` (dữ liệu bất thường) đọc an toàn: câu NULL và câu
   `variant_slot = sort_order`.
5. Không bảng mới; không đổi `core_assessment_attempts`.
6. Một tầng, cùng dạng câu, tối đa 20, cùng tenant, câu lẻ, ngữ liệu khớp: kiểm ở
   ứng dụng (như ADR-0041 D8.5); khoá ngoại kép giữ cùng tenant.
7. Dữ liệu có sẵn: mọi cột NULL; đề cũ, phiên bản cũ, lượt làm cũ chạy y như cũ.

## D9 — Xoá và lưu trữ

1. Xoá câu gốc là xoá **cả nhóm**; hộp xác nhận nói số câu tương đương. Nếu một
   câu trong nhóm đã nằm trong phiên bản hoặc bản nháp đề nào, xoá bị **chặn** kèm
   lý do, như xoá câu thường; người soạn chuyển Lưu trữ nếu cần. Khoá ngoại
   `variant_of_id` luôn hợp lệ vì câu tương đương xoá trước câu gốc. *Owner chốt
   2026-12-16, thay cách "cả nhóm tự Lưu trữ" đã duyệt trước đó.*
2. Xoá một câu tương đương: như câu thường (xoá cứng hoặc lưu trữ theo D9 của
   ADR-0025).
3. Câu gốc Lưu trữ thì nhóm không thêm vào đề mới được; câu tương đương Lưu trữ
   không vào kho khi xuất bản.
4. Ngữ liệu: cùng quy tắc.

## D10 — Ghi chú trên màn hình

Theo bảng "Ghi chú trên màn hình" của đề xuất: khối Câu tương đương trên form câu
và ngữ liệu, tab Câu hỏi của đề ("12/16 vị trí có câu tương đương…"; Đề thi "luôn
dùng câu gốc"), ngữ liệu chưa khớp, tab Xuất bản, trang bài làm, Thống kê, thẻ đề
của học viên ("Mỗi lần làm, câu hỏi đổi nhưng cùng dạng và cùng cấu trúc đề"),
"Dùng cho việc gì?" và guide nghiệp vụ phân biệt với Bốc câu mỗi lượt.

# Điểm bổ sung khi viết ADR

Đề xuất chưa nói các điểm sau; ADR chọn như dưới, theo tiền lệ có sẵn. Owner duyệt
cả sáu điểm ngày 2026-12-16.

1. **Chia sẻ, quyền sửa theo câu gốc** (D3.4, D4.1): như câu con theo ngữ liệu.
   Câu tương đương không có hộp chia sẻ riêng.
2. **Ẩn câu tương đương** khỏi danh sách Câu hỏi và các bộ chọn (D4.3), để không
   bị thêm vào đề như câu riêng hay bốc trùng ý với câu gốc.
3. **Xoá câu gốc là xoá cả nhóm**, có câu đã dùng thì chặn xoá (D9.1, Owner chốt
   2026-12-16).
4. **Đề thi dùng câu gốc** (D6.3). *Sửa theo rà kiến trúc 2026-12-16:* chế độ là
   của phiên bản (ADR-0036 D5.1), nên phiên bản Đề thi không chụp câu tương đương;
   đổi chế độ có hiệu lực khi xuất bản lại, như hôm nay.
5. **Vượt 2.000 câu thì bớt câu tương đương** theo tỉ lệ, không chặn xuất bản
   (D5.5).
6. **Excel** nhập, xuất câu hỏi chưa mang câu tương đương ở bản này (Ngoài phạm vi).

# Out Of Scope

* AI tạo câu tương tự (Phần B của đề xuất): cần nhà cung cấp AI, quyết định theo
  ADR-0018, `saas_customer_settings`; ADR hoặc Amendment riêng.
* Câu có tham số (số ngẫu nhiên, đáp án theo công thức).
* Câu tương đương ở Đề thi và chặng Bài thi tổ hợp.
* Câu tương đương trong kho Bốc câu mỗi lượt.
* Nhập, xuất Excel kèm quan hệ tương đương.
* Nhân bản cả nhóm khi Nhân bản câu.

# Consequences

* Học viên luyện một đề nhiều lần, mỗi lần câu khác cùng dạng, cùng thang điểm.
* Phiên bản lớn hơn (tới 2.000 câu chụp); lượt làm đọc kho một lần khi bắt đầu.
* Người soạn phải tạo câu tương đương; Phần B (AI) giảm công này khi có.
* `onPaper`, `AssessmentPaperOrder::apply`, xuất bản, thống kê có thêm nhánh cho
  `variant_slot`; đề không có câu tương đương không đổi hành vi.

# Architecture Workflow

Owner duyệt ADR → database docs ba bảng (`core_assessment_questions`,
`core_assessment_passages`, `core_assessment_quiz_version_questions`) → rà kiến
trúc → migration (kiểm MariaDB 11.4) → code → test → LF-Core-Assessment, guide
nghiệp vụ → thử trình duyệt (admin, giáo viên, học viên). Audit Level HIGH theo
[LF-Regression-Audit](../quality/LF-Regression-Audit.md).

# Implementation Notes

Triển khai Phần A ngày 2026-12-16, theo
[rà kiến trúc](../quality/LF-Assessment-Question-Variants-Architecture-Review.md)
(PASS sau khi sửa; 11 điểm bắt buộc). Database docs:
[core_assessment_questions](../database/assessment/core_assessment_questions.md),
[core_assessment_passages](../database/assessment/core_assessment_passages.md),
[core_assessment_quiz_version_questions](../database/assessment/core_assessment_quiz_version_questions.md),
[core_assessment_attempts](../database/assessment/core_assessment_attempts.md) (không đổi cột).

* Migration `2026_12_16_000100_add_assessment_question_variants`; `LF-SCHEMA-CONTRACT.json`
  cập nhật. Năm CHECK, hai khoá ngoại kép và thứ tự xoá đã thử bằng câu lệnh trên
  MariaDB 11.4.
* Ngân hàng: `AssessmentQuestionService` (`createVariant`, `attachVariants`,
  `detachVariant`, khoá dạng câu, xoá cả nhóm), `AssessmentPassageVariantService`
  (ngữ liệu, khớp D2.3). Danh sách Câu hỏi mở nhóm bằng `?variant_of=`; trang ngữ
  liệu có khối Ngữ liệu tương đương.
* Xuất bản: `AssessmentQuizPublishService::variantItems` (D5.1–D5.6); `variantReport` cho
  tab Xuất bản danh sách "Nếu xuất bản bây giờ": mỗi vị trí số câu vào đề, số câu bỏ
  theo lý do (chưa Sẵn sàng, đáp án, tệp, chưa khớp, vượt 2.000) (D5.3, D5.5).
* Lượt làm: `AssessmentPaperOrder::pickVariants`, `roots`, `isVariant`;
  `AssessmentAttemptService::drawPaperOrder`, `onPaper`; chốt chặn ghi âm, chuẩn bị,
  tệp; lượt nghe theo bộ câu; Phỏng vấn, Nhân bản đề, chặng tổ hợp đọc câu gốc;
  `AssessmentDrawService::seenQuestionIds` trả thời điểm gặp gần nhất.
* Thống kê: bảng Theo vị trí, mỗi vị trí mở "Xem N câu" ra từng câu với số lần trả
  lời, tỉ lệ (D7.5); bảng theo câu chỉ liệt kê câu đã gặp ở vị trí có nhóm.
* Ngữ liệu chưa khớp ghi lý do: gốc chưa có câu con Sẵn sàng, khác số câu, hoặc câu
  con thứ N khác dạng (`AssessmentPassageVariantService::mismatch`, D2.3).
* Test: `tests/Feature/Assessment/AssessmentQuestionVariantsTest.php`.

Owner chốt 2026-12-16 giữ **chặn xoá** cho D9.1 (D9.1 đã sửa theo); Phần A làm đủ.
Phần B (AI tạo câu tương tự) không thuộc ADR này.

---

End of ADR-0042
