# LF Assessment Question Variants Architecture Review

Version: 0.1

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-16

Document Path: quality/LF-Assessment-Question-Variants-Architecture-Review.md

---

# Phạm vi

Rà [ADR-0042 — Câu tương đương](../adr/ADR-0042-Assessment-Question-Variants.md)
(Owner duyệt 2026-12-16) và database docs của nó trước khi tạo migration:

* [core_assessment_questions](../database/assessment/core_assessment_questions.md)
  2.4: cột `variant_of_id`, khoá ngoại kép tự trỏ, CHECK, index;
* [core_assessment_passages](../database/assessment/core_assessment_passages.md)
  1.3: cột `variant_of_id`;
* [core_assessment_quiz_version_questions](../database/assessment/core_assessment_quiz_version_questions.md)
  1.4: cột `variant_slot`, CHECK, index;
* [core_assessment_attempts](../database/assessment/core_assessment_attempts.md)
  2.7: cách đọc `paper_order`, không đổi cột.

Đối chiếu với [Guardrails](../governance/LF-Architecture-Guardrails.md), ADR-0025,
ADR-0036, ADR-0039, ADR-0041 và code hiện có. Thử DDL trên một instance MariaDB
11.4.12 tạm (Homebrew, `--skip-networking`, đã tắt và xoá sau khi thử).

Người rà: AI Agent, ngày 2026-12-16. Owner duyệt bản rà và hai sửa đổi lời ADR
(Đã sửa 2, 3) cùng ngày ("Duyệt").

# Kết luận

**PASS sau khi sửa.** Không vi phạm Guardrails. Rà tìm ra **4 điểm cần sửa** trong ADR
và database docs (2 điểm sai); cả 4 đã sửa cùng ngày (mục "Đã sửa"). Điểm 2 và 3 đổi lời của
ADR; Owner xác nhận cùng bản rà này ngày 2026-12-16. Phần triển khai có **11 việc bắt buộc**
(mục "Điểm bắt buộc khi triển khai"); việc 1 và 2 là rủi ro HIGH nếu bỏ sót.

# Kiểm tra

| Mục | Kết quả |
|---|---|
| Cô lập tenant | Khoá ngoại kép `(variant_of_id, customer_id)` → `(id, customer_id)` của chính bảng, dựa trên `UNIQUE (id, customer_id)` có sẵn. Đã thử: gắn câu tương đương sang câu gốc của tenant khác bị từ chối (lỗi 1452). `variant_slot` không tham chiếu bảng khác. |
| `customer_id` | Không bảng mới; cả ba cột nằm trong bảng đã có `customer_id`. Mọi truy vấn nhóm tương đương đi kèm `customer_id`. |
| Tương thích ngược | Cột NULL, dữ liệu có sẵn NULL. Đề, phiên bản, lượt làm cũ không có `variant_slot` nên mọi nhánh mới không chạy. Không đổi cột của lượt làm, câu trả lời, chấm điểm. |
| Snapshot | Câu tương đương chụp vào phiên bản như câu thường (nội dung, đáp án, media, tiêu chí chấm). Lượt làm, chấm, xem lại, Sửa đáp án không đọc ngân hàng. Snapshot Principle giữ nguyên. |
| Vai trò, quyền | Sửa nhóm = sửa câu gốc (người tạo câu gốc, quản trị). Người nhận chia sẻ chỉ dùng (ADR-0041 D4). Học viên không có quyền mới. Không route học viên mới, không đổi menu (Navigation Guardrails). |
| Chia sẻ | Câu tương đương theo câu gốc như câu con theo ngữ liệu (ADR-0041 D8.5). CHECK `variant_of_id IS NULL OR is_shared = false` chặn ở DB (đã thử, lỗi 4025); dòng `core_assessment_shares` của câu tương đương kiểm ở ứng dụng. |
| Chế độ | Chế độ chụp vào phiên bản (`core_assessment_quiz_versions.assessment_type`, ADR-0036 D5.1). ADR bản đầu ghi "xét chế độ của đề lúc tạo lượt làm": sai, đã sửa (Đã sửa 2). |
| Bốc câu mỗi lượt | CHECK `variant_slot IS NULL OR draw_line IS NULL` tách hai cách ở DB (đã thử). Kho bốc câu lọc `variant_of_id IS NULL`. |
| Xoá | Khoá ngoại không `ON DELETE`. Đã thử: một `DELETE … IN (gốc, tương đương)` bị chặn (lỗi 1451); xoá câu tương đương trước rồi câu gốc trong một transaction thì được. Database docs đã ghi thứ tự này. |
| MariaDB 11.4 | Đã thử `ALTER TABLE … ADD COLUMN … AFTER`, CHECK, index, khoá ngoại tự trỏ. CHECK lưu trong `information_schema.CHECK_CONSTRAINTS` dạng `` `variant_slot` is null or `variant_slot` between 1 and `sort_order` `` (dùng chuỗi này cho `LF-SCHEMA-CONTRACT.json`). SQLite bỏ qua CHECK: test ràng buộc phải chạy MariaDB tạm. |
| Kích thước | Kho tối đa 2.000 dòng một phiên bản (bằng ADR-0039). Index `(customer_id, quiz_version_id, variant_slot)` phục vụ chọn câu và Thống kê theo vị trí. |
| i18n | Chuỗi mới ở `resources/lang/vi/lf.php` và `en/lf.php`. |

# Đã sửa (2026-12-16)

1. **CHECK tự trỏ không dùng được.** `CHECK (variant_of_id IS NULL OR variant_of_id
   <> id)` bị MariaDB 11.4 từ chối khi tạo: *"Function or expression
   'AUTO_INCREMENT' cannot be used in the CHECK clause of `id`"* (lỗi 1901). Đã
   bỏ khỏi ADR D8.1 và database docs của câu hỏi, ngữ liệu. Quy tắc một tầng ở
   ứng dụng (câu gốc phải có `variant_of_id` NULL) chặn luôn câu tự trỏ.
2. **Chế độ là của phiên bản** (đổi lời ADR D6.3, điểm bổ sung 4). ADR viết "xét
   chế độ của đề lúc tạo lượt làm, đổi chế độ không phải xuất bản lại". Code và
   ADR-0036 D5.1 chụp chế độ vào phiên bản (`AssessmentAttemptService` đọc
   `version->assessment_type`), nên đổi chế độ luôn cần xuất bản lại. Hành vi với
   người dùng như hôm nay. *Owner xác nhận 2026-12-16.*
3. **Phiên bản Đề thi không chụp câu tương đương** (thêm vào ADR D5.1). Vì chế độ
   theo phiên bản, chụp câu tương đương cho phiên bản Đề thi chỉ làm phiên bản to
   ra mà không dùng. Đề thi dùng câu gốc tự nhiên, không cần nhánh riêng khi tạo
   lượt làm. *Owner xác nhận 2026-12-16.*
4. **Thứ tự xoá nhóm** ghi rõ trong database docs: câu tương đương xoá trước, bằng
   câu lệnh riêng.

# Điểm bắt buộc khi triển khai

1. **HIGH — Chặn ghi vào câu không thuộc lượt.** ADR-0039 chỉ có câu chấm tự động
   nên `onPaper` chỉ được gọi ở lưu câu và Kiểm tra
   (`AssessmentAttemptService` dòng 186, 223). Câu tương đương có Tự luận và Nói,
   nên **ghi âm** (`record`), **chuẩn bị nói** (`prepare` / `startPreparing`), **tệp
   bài viết** (`files`, `attach`, `detach`) của `AssessmentLearnerController` phải
   kiểm `onPaper`; nếu không, học viên gửi được bài cho câu không có trong lượt.
   `onPaper` và `AssessmentPaperOrder::apply` mở rộng từ `draw_line` sang
   `variant_slot`. Lượt có `paper_order` NULL đọc câu gốc
   (`variant_slot` NULL hoặc `= sort_order`).
2. **HIGH — Chỗ đọc thẳng câu của phiên bản phải chỉ lấy câu gốc** (không đi qua
   `paper_order`):
   * `AssessmentInterviewService` dòng 508 và `AssessmentInterviewController` dòng
     145 (chặng Nói hẹn giờ của Bài thi tổ hợp);
   * `AssessmentQuizService::copySource` dòng 289 (Nhân bản đề từ phiên bản: chỉ
     chép câu gốc vào bản nháp);
   * `AssessmentLearnerController` dòng 223 (Xem thử đề chung đã xuất bản: bốc một
     bộ mẫu theo D6.6);
   * `question_count`, `total_points` khi xuất bản đếm theo vị trí.
   Nên có một hàm dùng chung (ví dụ `AssessmentPaperOrder::roots`) thay vì lọc rải
   rác.
3. **Tạo lượt làm.** `drawPaperOrder` hôm nay trả NULL khi không trộn; phiên bản có
   câu tương đương phải luôn ghi `paper_order` (trừ lượt con của chặng). Chọn câu
   theo `variant_slot`, ngữ liệu chọn cả cụm cùng `passage_id`, rồi mới trộn theo
   `AssessmentPaperOrder::draw`.
4. **Câu đã gặp.** `AssessmentDrawService::seenQuestionIds` trả tập câu; "gặp lâu
   nhất" (D6.2) cần thêm thời điểm gặp gần nhất của từng câu (lấy `started_at` của
   lượt). Lượt `paper_order` NULL trên phiên bản có câu tương đương chỉ tính câu
   gốc.
5. **Ẩn câu tương đương** (D4.3): thêm `variant_of_id IS NULL` vào danh sách câu
   hỏi, Xuất Excel, bộ chọn Thêm câu hỏi và Ghép tự động
   (`AssessmentQuizDraftService`), kho Bốc câu mỗi lượt (`AssessmentDrawService`),
   bộ đếm theo danh mục. Thao tác chia sẻ hàng loạt từ chối id là câu tương đương.
6. **Phạm vi dùng của nhóm** (D4.1): khi xuất bản, lấy nhóm theo `variant_of_id`
   của câu gốc, **không** qua `usable()` theo người tạo, vì câu tương đương do quản
   trị tạo cho câu gốc của giáo viên có `created_by` là quản trị. Quyền sửa câu
   tương đương = quyền sửa câu gốc.
7. **Gắn, tách** (D3.2, D3.3): trong một transaction, khoá câu gốc
   (`lockForUpdate`) để giữ giới hạn 20 khi hai người cùng gắn; xoá dòng
   `core_assessment_shares` và đặt `is_shared = false` cho câu được gắn; kiểm câu
   không nằm trong `core_assessment_quiz_questions`.
8. **Không đổi dạng câu** của câu gốc có nhóm và của câu tương đương (D1.5): kiểm ở
   cập nhật câu hỏi và ở Nhập Excel cập nhật câu có sẵn (nếu có).
9. **Thống kê** (D7.5): `AssessmentStatisticsService::questions` bỏ câu tương đương
   chưa ai gặp (như dòng kho bốc câu, dòng 257); thêm bảng Theo vị trí lấy vị trí của
   phiên bản mới nhất. Sửa đáp án liệt kê câu theo vị trí để không thành "câu 41,
   42…".
10. **Âm thanh giới hạn lượt nghe.** `audioIds` lấy âm thanh của mọi câu và ngữ liệu
    của phiên bản; nên lấy theo câu của lượt (`paperQuestions`) để bộ đếm lượt nghe
    không liệt kê bài nghe của ngữ liệu tương đương không thuộc lượt (MEDIUM).
11. **Kiểm chứng**: migration và test ràng buộc chạy trên MariaDB 11.4 tạm; cập nhật
    `LF-SCHEMA-CONTRACT.json` (chuỗi CHECK lấy từ `information_schema`);
    `php artisan schema:drift --docs-only` và `--connection=mysql`; test nhiều lượt
    (nhóm 1 câu, đủ 20, ngữ liệu khớp và không khớp, Tự luận và Nói tương đương, Đề
    thi, chặng Bài thi tổ hợp, Nhân bản đề, tenant khác, giáo viên khác, câu chia
    sẻ); thử trình duyệt bằng admin, giáo viên, học viên (chặn submit khi thử).
    Sau đó: database docs về `Implemented`, ADR-0042 `Implemented`,
    `LF-Core-Assessment.md`, guide nghiệp vụ, LF-INDEX.

# Rà hồi quy

Audit Level **HIGH** theo [LF-Regression-Audit](LF-Regression-Audit.md): đụng ngân
hàng câu, xuất bản, tạo lượt làm, các điểm ghi bài của học viên, chấm, thống kê.
Đề không có câu tương đương phải giữ nguyên hành vi: chạy lại toàn bộ test Kiểm
tra hiện có.

# Còn mở

Không còn câu hỏi kiến trúc nào. Owner đã xác nhận Đã sửa 2 và 3 ngày 2026-12-16.
