# ADR-0039 — Bốc câu mỗi lượt

Version: 1.0

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-10

Proposal Date: 2026-12-10

Approval Date: 2026-12-10 (năm điểm của đề xuất
[LF-Assessment-Draw-Rules-Proposal](../quality/LF-Assessment-Draw-Rules-Proposal.md))

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0039-Assessment-Draw-Rules.md

Related ADRs:

* [ADR-0025 — Assessment Simple Administration](ADR-0025-Assessment-Simple-Administration.md): phiên bản bất biến (D5), xuất bản (D6), Ghép tự động (D6a); mục "Đề mà mỗi lượt làm một bộ câu khác … phải có ADR riêng"
* [ADR-0036 — Assessment Universal Platform](ADR-0036-Assessment-Universal-Platform.md): ba chế độ (D3), Bài thi tổ hợp (D5), Trộn thứ tự (D10.6), Luyện tập "Kiểm tra" (D10.5), điểm chính thức (D9.7), Xếp loại (D9.8); mục Ngoài phạm vi "Bộ luyện tập theo luật"
* [ADR-0032 — Course Quiz Activity](ADR-0032-Course-Quiz-Activity.md): Quiz trong khóa học (Bài tập)
* [ADR-0033 — Teacher Permissions And Tenant Owner](ADR-0033-Teacher-Permissions-And-Tenant-Owner.md): phạm vi câu hỏi của giáo viên

---

# Context

Một đề hôm nay có danh sách câu cố định; mọi lượt làm cùng bộ câu. Ghép tự động
chỉ bốc một lần lúc soạn. Luyện tập nhiều lần thì gặp lại đúng các câu cũ; giao
bài tập cho cả lớp thì các em làm cùng đề.

Đối tượng dùng (Owner 2026-11-26): lớp 1–12, sinh viên, trung tâm; môn văn hoá
và ngoại ngữ. Trường học đặt luật theo chương và độ khó; trung tâm ngoại ngữ theo
kỹ năng và trình độ.

Owner duyệt đề xuất ngày 2026-12-10, dặn đơn giản, dễ hiểu, có ghi chú trên màn
hình cho admin và giáo viên.

Hiện trạng đã kiểm trong code ngày 2026-12-10:

* Xuất bản chụp câu vào `core_assessment_quiz_version_questions`; lượt làm trả lời
  theo `quiz_version_question_id`; điểm lượt làm là tổng `score` các câu trả lời,
  `max_score` lấy `total_points` của phiên bản.
* `core_assessment_attempts.paper_order` giữ thứ tự câu và lựa chọn của lượt làm
  (D10.6); nộp bài, trang kết quả, trang bài làm đọc câu theo thứ tự đó.
* Thống kê tính từng câu trên các câu trả lời của lượt làm chính thức.

# Decision

## D1 — Hai cách của một đề

1. Đề đơn có một trong hai cách: **Câu cố định** (như hiện nay) hoặc **Bốc câu
   mỗi lượt**. Cách thứ hai có bảng luật thay cho danh sách câu.
2. Đổi sang Bốc câu mỗi lượt chỉ khi bản nháp không có câu nào; đổi về Câu cố
   định chỉ khi bảng luật trống. Không âm thầm xoá việc người soạn đã làm.
3. Dùng cho **Luyện tập** và **Bài tập**. **Đề thi** không dùng (cần mọi người
   cùng một đề): không bật được ở đề thi, không đổi được đề bốc câu sang Đề thi.
4. Đề bốc câu không làm đề của chặng Bài thi tổ hợp: không có trong danh sách
   chọn đề của chặng; bài thi đang chứa đề đó thì không xuất bản được.
5. Nhân bản đề chép bảng luật (cả "Kèm câu hỏi" và "Chỉ khung").

## D2 — Bảng luật

1. Bảng luật là 1–20 dòng. Mỗi dòng: **Danh mục** (tính cả danh mục con; trống =
   mọi danh mục), **Độ khó**, **Kỹ năng** (trống = tất cả), **Số câu** (≥ 1),
   **Điểm mỗi câu** (> 0, tối đa 1.000, hai chữ số thập phân).
2. Mỗi lượt tối đa 200 câu (bằng Ghép tự động).
3. Câu bốc được: câu **lẻ** (không thuộc ngữ liệu), **Sẵn sàng**, trong **phạm vi
   người đang soạn** (như Thêm câu hỏi), **chấm tự động** (8 dạng: không Tự luận,
   không Nói).
4. Một câu thuộc **dòng đầu tiên** khớp với nó; một lượt không có câu lặp.
5. Màn soạn ghi số câu bốc được của từng dòng và tổng "Mỗi lượt N câu, M điểm".

## D3 — Xuất bản chốt luật và kho câu

1. Xuất bản chụp bảng luật vào phiên bản và chụp **kho câu**: mọi câu bốc được của
   từng dòng lúc đó, như câu của đề thường (nội dung, đáp án, ảnh, âm thanh, giữ
   tệp media). Mỗi câu của kho mang số dòng và điểm của dòng.
2. Câu có tệp chưa sẵn sàng hoặc đáp án chưa hợp lệ không vào kho.
3. Kho tối đa **2.000 câu**; vượt thì mỗi dòng giữ ngẫu nhiên một phần theo tỉ lệ,
   không ít hơn số câu của dòng.
4. Chặn xuất bản khi một dòng có ít câu hơn số câu cần, báo rõ dòng nào, cần bao
   nhiêu, có bao nhiêu, cách sửa.
5. `total_points` của phiên bản = Σ số câu × điểm mỗi câu; `question_count` = số
   câu mỗi lượt. Điểm đạt và Xếp loại kiểm trên tổng này như hiện nay.
6. Câu thêm vào hay sửa trong ngân hàng sau khi xuất bản chỉ vào đề khi xuất bản
   lại; tab Xuất bản báo khi ngân hàng có số câu bốc được khác kho của phiên bản.

## D4 — Bốc câu khi bắt đầu lượt làm

1. Tạo lượt làm (đăng ký, Lượt giao, Quiz trong khóa học) thì bốc theo từng dòng
   từ kho của phiên bản và ghi bộ câu vào `paper_order` của lượt làm. Làm tiếp,
   tải lại trang, máy khác: cùng bộ câu.
2. **Ưu tiên câu chưa gặp**: câu đã có trong các lượt làm trước của cùng học viên
   trên cùng đề (mọi phiên bản, theo câu gốc) được bốc sau cùng. Luôn bật.
3. Thứ tự: theo dòng, ngẫu nhiên trong dòng; bật Trộn câu thì trộn cả bộ. Trộn lựa
   chọn như D10.6.
4. Lượt làm chỉ lưu, Kiểm tra, nộp câu trong bộ của nó; câu khác của kho bị từ
   chối.
5. Xem thử của người soạn bốc một bộ mẫu mỗi lần mở.

## D5 — Điểm, kết quả, thống kê

1. Mọi lượt có cùng `max_score`; điểm chính thức, Điểm đạt, Xếp loại, Kết quả học
   tập, Excel không đổi cách tính.
2. Trang làm bài, kết quả, bài làm hiện đúng bộ câu của lượt đó.
3. Thống kê theo câu chỉ liệt kê câu đã xuất hiện, mỗi câu tính trên số lượt gặp
   nó. Thêm bảng **Theo dòng luật** của phiên bản bốc câu mới nhất: mỗi dòng có
   số lần gặp và tỉ lệ đúng.

## D6 — Ghi chú trên màn hình

Theo mục 6 của đề xuất: chọn cách, trên bảng luật (8 dạng, lý do không có Tự
luận, Nói, ngữ liệu), số câu từng dòng, tổng mỗi lượt và ưu tiên câu chưa gặp,
Đề thi không dùng, Bài thi tổ hợp không chọn, tab Xuất bản, lỗi xuất bản, trang
bài làm và Xem thử, Thống kê, thẻ đề của học viên, "Dùng cho việc gì?".

## D7 — Dữ liệu

1. `core_assessment_quizzes.draw_rules` JSON NULL: bảng luật của bản nháp; NULL =
   Câu cố định; `[]` = Bốc câu mỗi lượt chưa có dòng.
2. `core_assessment_quiz_versions.draw_rules` JSON NULL: chụp khi xuất bản.
3. `core_assessment_quiz_version_questions.draw_line` SMALLINT UNSIGNED NULL: dòng
   luật của câu trong kho; NULL ở đề thường.
4. Không bảng mới. Bộ câu của lượt làm nằm trong `paper_order` có sẵn: ở phiên bản
   bốc câu, câu không có trong `paper_order.questions` không thuộc lượt làm.
5. Dữ liệu có sẵn: NULL; đề cũ chạy y như cũ.

# Consequences

* Có thể luyện tập nhiều lần không lặp, giao bài tập mỗi em một đề, cùng thang
  điểm.
* Phiên bản bốc câu lớn hơn (tới 2.000 câu chụp); mỗi lượt chỉ đọc kho một lần
  khi bắt đầu.
* Câu Tự luận, Nói, ngữ liệu; Đề thi; chặng Bài thi tổ hợp; học viên tự chọn số
  câu; luyện câu sai: ngoài phạm vi, cần quyết định sau.

# Implementation Notes

* Migration `2026_12_10_000200_add_assessment_draw_rules`.
* Bốc và chọn câu: `AssessmentDrawRules` (luật, chọn bộ câu), `AssessmentDrawService`
  (số câu từng dòng, kho câu, lưu luật); xuất bản trong
  `AssessmentQuizPublishService::draftSnapshot`; bốc lúc tạo lượt làm trong
  `AssessmentAttemptService::drawPaperOrder`; `AssessmentPaperOrder::apply` bỏ câu
  không có trong bộ.
