# LF Assessment Rubric Category Architecture Review

Version: 0.1

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-06

Document Path: quality/LF-Assessment-Rubric-Category-Architecture-Review.md

---

# Phạm vi

Rà [ADR-0026 Amendment 1.1](../adr/ADR-0026-Assessment-Rubric.md) (bộ tiêu chí
chấm gắn được Danh mục; Owner duyệt ADR ngày 2026-12-06) và database docs của
nó trước khi tạo migration:

* [core_assessment_rubrics](../database/assessment/core_assessment_rubrics.md)
  2.1: cột `category_id`, khoá ngoại kép, index;
* [core_assessment_categories](../database/assessment/core_assessment_categories.md)
  2.4: quan hệ và luật chặn xoá.

Người rà: AI Agent, ngày 2026-12-06. Owner duyệt database docs và bản rà này cùng
ngày ("viết xong code luôn").

# Kết luận

**PASS.** Không vi phạm Guardrails: thay đổi giữ cô lập tenant bằng khoá ngoại
kép, không đổi snapshot, chấm điểm hay quyền. Không có rủi ro mức HIGH ở tầng
dữ liệu. Phần giao diện (form, bộ lọc, trang Danh mục) rà mức MEDIUM theo
[LF-Regression-Audit](LF-Regression-Audit.md) khi triển khai.

# Kiểm tra

| Mục | Kết quả |
|---|---|
| Cô lập tenant | Khoá ngoại `(category_id, customer_id)` → `core_assessment_categories(id, customer_id)`, cùng mẫu `fk_asm_q_category`, `fk_asm_psg_category`, `fk_asm_qz_category`. Rubric không gắn được danh mục của tenant khác ở database; service vẫn kiểm danh mục cùng tenant và `active` khi chọn mới. |
| Dữ liệu cũ | Cột NULL được, mặc định NULL ("bộ dùng chung"); không chuyển dữ liệu. Rubric, câu hỏi, phiên bản đề, bài đã chấm không đổi. |
| Snapshot | `rubric_snapshot` không chứa danh mục; xuất bản, chấm, xem lại không đọc cột mới. Snapshot Principle giữ nguyên. |
| Chấm điểm và phân công | Không đọc `category_id` của rubric. Phân công chấm theo danh mục (ADR-0027, `core_assessment_grader_scopes`) vẫn theo danh mục của câu / đề. |
| Quyền | D2 không đổi: ai sửa được rubric thì đặt được danh mục. Giáo viên chỉ chọn danh mục `active` (đúng luật của bảng danh mục); danh mục đang gắn đã lưu trữ vẫn giữ khi lưu form không đổi. |
| Xoá danh mục | Khoá ngoại `RESTRICT`. Service phải đếm rubric trong luật chặn xoá, nếu không xoá danh mục đang dùng sẽ ra lỗi khoá ngoại thay vì thông báo. |
| Xoá rubric | Rubric không có câu hỏi tham chiếu vẫn xoá được như trước; khoá ngoại tới danh mục không chặn chiều này. |
| MariaDB 11.4 | Không thêm CHECK. Khoá ngoại kép dùng được vì `core_assessment_categories` có `UNIQUE (id, customer_id)`. Thêm cột bằng `after('description')`; bảng nhỏ, `ALTER` không đáng kể. |
| Lọc | Index `(customer_id, category_id)` phục vụ bộ lọc Danh mục; lọc đúng danh mục được chọn, không gồm danh mục con (Owner chốt 2026-12-06). |

# Điểm cần lưu ý khi triển khai

1. Thêm `core_assessment_rubrics` vào `AssessmentCategoryService::USAGE_TABLES`
   (khoá `rubrics`), kèm lang `LF_assessment_category_usage_rubrics` và
   `LF_assessment_category_delete_blocked_rubrics`, để trang Danh mục đếm và chặn
   xoá đúng (D8.6).
2. Form rubric dùng `AssessmentCategoryService::options($customerId,
   $rubric?->category_id)`: hiện đường dẫn, giữ danh mục đang gắn kể cả khi đã
   lưu trữ; validate danh mục chọn mới là `active`, cùng tenant.
3. Ô chọn tiêu chí ở form câu hỏi (D8.5): `AssessmentRubricService::options`
   xếp theo nhóm: cùng danh mục với câu, dùng chung, còn lại; trong nhóm theo
   tên. Đổi danh mục trên form câu hỏi thì thứ tự đổi theo mà không mất lựa
   chọn đang có.
4. Migration và test khoá ngoại phải chạy trên MariaDB 11.4 tạm (SQLite bỏ qua
   một phần ràng buộc), rồi `php artisan schema:drift --docs-only` và
   `--connection=mysql`; cập nhật `LF-SCHEMA-CONTRACT.json`.
5. Sau migration: tài liệu bảng về `Approved` / `Implemented`,
   `LF-Core-Assessment.md`, hướng dẫn nghiệp vụ, ADR README và LF-INDEX.

# Còn mở

Không có câu hỏi kiến trúc nào còn mở.
