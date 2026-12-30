# LF Assessment Question Capture Architecture Review

Version: 1.1

Document Status: Review

Implementation Status: Not Applicable

Last Updated: 2026-12-30

Document Path: quality/LF-Assessment-Question-Capture-Architecture-Review.md

---

# Phạm vi

Rà [ADR-0046](../adr/ADR-0046-Assessment-Question-Capture.md) và ba bảng trước khi tạo
migration. Đây là bản **tự rà của người thực hiện**, không phải review độc lập; Owner đã
yêu cầu một review độc lập ở phiên khác sau khi code xong.

# Kết quả

| Câu hỏi | Kết luận |
| --- | --- |
| Tenant | Hai bảng mới có `customer_id` và khoá ngoại ghép tới bảng cha. `category_id`, `quiz_id`, `question_id`, `passage_id` dùng khoá đơn vì `ON DELETE SET NULL` không chạy được với cột `customer_id NOT NULL`; ứng dụng kiểm cùng tenant khi ghi và khi đọc |
| Chủ sở hữu dữ liệu | Assessment giữ câu chờ duyệt; Media giữ tệp; Commercial giữ hạn mức; AI giữ `ai_model_runs` |
| AI chỉ đề xuất | Câu vào ngân hàng chỉ qua hành động Nhận của người soạn, bằng service của form |
| Dữ liệu ra ngoài | Một nhà cung cấp, một mục đích, một mức lưu nâng riêng; mỗi trung tâm bật riêng, mặc định tắt |
| Tính tiền hai lần | `capture_uuid` chặn nạp đôi; `attempt_no` nằm trong mã lần gọi; mỗi bước đổi trạng thái có điều kiện |
| Xoá | Tệp nạp không dùng chung với Thư viện, nên dọn 7 ngày không đụng tệp của người dùng |
| Schema đã Frozen | Không sửa bảng câu hỏi, đề, Media hay Commercial. `saas_customer_settings` tạo đúng tài liệu có sẵn |

# Rủi ro còn lại

1. Ảnh có thể chứa tên học sinh; LF chỉ nhắc, không tự phát hiện được.
2. Quyền dùng do người vận hành cấp chưa gắn với gói dịch vụ nào.
3. Chưa có màn hình cho trung tâm tự bật, tắt.

Kết luận: đủ điều kiện tạo migration.

---

# Rà Amendment 1.1 (2026-12-30): Soạn câu mới, Câu tương tự

Tự rà của người thực hiện, trước khi tạo migration `2026_12_30_000100_extend_assessment_captures`.

| Câu hỏi | Kết luận |
| --- | --- |
| Tenant | Không thêm bảng. `source_question_id` là khoá đơn vì `ON DELETE SET NULL` như các cột cùng loại; câu gốc được lọc theo `customer_id` và quyền sửa lúc gửi, và khoá lại lúc nhận |
| Chủ sở hữu dữ liệu | Câu tương đương vẫn do ADR-0042 quản: nhận đi qua một hàm của service câu hỏi, giữ giới hạn 20 câu và quy tắc cùng dạng |
| AI chỉ đề xuất | Như đợt 1: chỉ nút Nhận mới tạo câu; đề đã xuất bản không đổi |
| Dữ liệu ra ngoài | Mục đích và loại dữ liệu mới, tách khỏi đọc trang; trung tâm phải đồng ý lại. Không có dữ liệu học viên |
| Hạn mức | Dùng chung quyền dùng theo trang, nên không có đường gọi AI nào ngoài hạn mức |
| Schema đã Frozen | Không sửa bảng câu hỏi. Đổi hai bảng của ADR-0046: thêm `options`, `source_question_id`, cho `page_no` NULL, mở `chk_asm_cap_task` |
| Lùi migration | Xoá lần nạp `compose`, `variant` trước khi trả lại ràng buộc cũ |

Rủi ro còn lại: câu soạn mới có thể đúng dạng nhưng không sát trọng tâm bài; căn cứ và lượt kiểm chỉ
giúp người soạn duyệt nhanh hơn, không thay việc duyệt.

Kết luận: đủ điều kiện tạo migration.
