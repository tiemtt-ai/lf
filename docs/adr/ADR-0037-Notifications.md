# ADR-0037 — Thông báo trong web và nhắc Lượt giao

Version: 1.1

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-28

Proposal Date: 2026-11-28

Approval Date: 2026-11-28 (toàn văn, tài liệu database và bảy điểm đề xuất)

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0037-Notifications.md

Related ADRs:

* [ADR-0036 — Assessment Universal Platform](ADR-0036-Assessment-Universal-Platform.md): D4 Lượt giao, D4.7 giao lặp lại, đợt 3C-2 trong lộ trình
* [ADR-0033 — Teacher Permissions And Tenant Owner](ADR-0033-Teacher-Permissions-And-Tenant-Owner.md): ai được xem và thao tác Lượt giao

---

# Context

Đợt 3C-2 của ADR-0036 là nhắc học viên về Lượt giao. LF chưa có nền tảng thông
báo nào, nên phần dùng chung được quyết định ở ADR này, phần Kiểm tra dùng nó.

Owner chốt ngày 2026-11-28:

* Kênh: **chuông trong web trước**, email làm sau.
* Nhắc khi: **bài được giao / mở**, **trước hạn 24 giờ**, **giáo viên bấm "Nhắc"**.
* Làm giao lặp lại (3C-1) trước, nhắc nhở sau. 3C-1 đã xong 2026-11-28.

Hiện trạng đã kiểm trong code ngày 2026-11-28:

* Không có bảng, service hay route thông báo nào. Không dùng `Illuminate\Notifications`;
  không có bảng `notifications` của Laravel.
* Header back office có biểu tượng chuông, nhưng chỉ là chỗ giữ
  (`admin-notification-placeholder`, không bấm được). Header site học viên
  (`layouts/tenant.blade.php`) không có chuông.
* Lượt giao (`core_assessment_quiz_assignments`) có `opens_at`, `due_at`, `status`;
  học viên của lượt giao giao cho lớp có thể chưa có ghi danh cho tới khi mở trang
  (D4.1, `syncStudent`).
* Tác vụ định kỳ chạy mỗi phút đã có cho Kiểm tra (`assessment:close-overdue`,
  `assessment:run-assignment-series`). Reverb có cho Bảng điện tử nhưng phải
  chạy riêng.
* Học viên dùng site của tenant (Guardrails, Student Experience); giáo viên và
  admin dùng back office.

# Decision

## D1 — Phạm vi

1. Một hộp thư thông báo dùng chung cho mọi người dùng của tenant
   (`notification_inbox`): mỗi dòng là một thông báo gửi tới một người.
2. Đợt này chỉ có **kênh web** (chuông) và chỉ có **người nhận là học viên**.
   Dữ liệu và service viết chung để module khác và giáo viên dùng sau, không cần
   bảng mới.
3. Chỉ dùng cho thông tin; thông báo không cấp quyền gì. Bấm vào thông báo mở
   trang mà người nhận vốn đã vào được; trang đó tự kiểm quyền như thường.

## D2 — Hộp thư

1. Mỗi thông báo thuộc một tenant và một người nhận cùng tenant. Mọi truy vấn lọc
   theo `customer_id` của tenant hiện tại và người đang đăng nhập; không ai đọc
   được hộp thư của người khác, admin cũng không (đợt này).
2. Thông báo lưu **loại** (`type`), **đối tượng** (`subject_type`, `subject_id`) và
   **tham số** (`data`, JSON). Không lưu câu chữ, không lưu link:
   * câu chữ dựng lúc hiện bằng khoá ngôn ngữ của loại đó, theo ngôn ngữ người
     xem đang chọn (vi / en);
   * link dựng lúc bấm từ loại và đối tượng, nên đổi route không làm hỏng
     thông báo cũ.
3. Tham số giữ giá trị lúc gửi (tên đề, hạn, tên người nhắc) để thông báo vẫn đọc
   được khi đề đổi tên hay lượt giao bị huỷ.
4. **Không gửi trùng.** Loại nào chỉ gửi một lần cho mỗi người thì đặt
   `dedupe_key`; khoá duy nhất `(customer_id, user_id, dedupe_key)` chặn dòng thứ
   hai, kể cả khi tác vụ chạy lại.
5. Đã đọc: `read_at`. Bấm một thông báo thì đánh dấu đã đọc rồi mở link; có nút
   "Đánh dấu đã đọc tất cả".
6. Danh mục loại thông báo nằm trong code (một registry), giống `QuestionTypes`:
   mỗi loại khai báo khoá ngôn ngữ, cách dựng link, biểu tượng. Loại không còn
   trong registry thì hiện câu chung "Thông báo" và không có link.

## D3 — Chuông trên site học viên

1. Header site học viên có nút chuông cạnh tài khoản, hiện số chưa đọc
   (quá 99 thì "99+"); không có thì không có số.
2. Bấm chuông mở hộp thả xuống: 30 thông báo mới nhất, mới trước; chưa đọc có
   chấm và nền nhạt; mỗi dòng có câu thông báo và thời gian ("5 phút trước",
   quá 7 ngày thì ngày giờ). Không có thông báo thì "Chưa có thông báo".
   Đợt này không có trang "Tất cả thông báo" (không thêm route trang mới cho học
   viên); thông báo cũ hơn 30 dòng vẫn được giữ tới khi dọn (D6).
3. Số chưa đọc có sẵn khi trang tải (không nháy). Trang hỏi lại server mỗi
   60 giây khi tab đang hiện; không dùng Reverb ở đợt này.
4. Điện thoại: chuông vẫn ở header, hộp thả xuống chiếm toàn chiều ngang.
5. Back office giữ chuông chỗ giữ như hiện nay; bật khi có loại thông báo cho
   giáo viên / admin (D7).

## D4 — Nhắc Lượt giao (đợt 3C-2 của ADR-0036)

Ba loại thông báo, chỉ cho Lượt giao `active`. Ghi danh tự đăng ký (không có
lượt giao) không có nhắc.

**Người nhận** là học viên làm được bài lúc gửi, tài khoản `active`:

* lượt giao cho lớp: thành viên `active` của lớp lúc gửi (người vào lớp sau cũng
  nhận, dù chưa mở trang để có ghi danh; người đã rời lớp không nhận);
* lượt giao chọn tay: học viên có ghi danh `active` của lượt giao.

Gửi không tạo ghi danh; ghi danh vẫn tạo như D4.1.

1. **Bài đã mở** (`assessment.assignment_opened`). Gửi khi tới `opens_at`
   (giao ngay thì gửi ngay). Câu: Bài tập "“{đề}” đã mở. Hạn nộp {hạn}."; Đề thi
   "Đề thi “{đề}” đã mở, đóng lúc {giờ}."; không hạn thì bỏ vế sau. Một lần mỗi
   học viên mỗi lượt giao.
2. **Sắp hết hạn** (`assessment.assignment_due_soon`). Gửi khi còn 24 giờ tới
   `due_at`, cho học viên **chưa nộp** (chưa có lượt làm đã nộp của lượt giao
   này). Chỉ khi lượt giao có hạn và hạn cách giờ mở hơn 24 giờ (ngắn hơn thì
   thông báo "Bài đã mở" đã nêu hạn). Câu: "Còn 24 giờ: “{đề}” hết hạn lúc {hạn}."
   (Đề thi: "đóng lúc"). Một lần mỗi học viên mỗi lượt giao.
3. **Giáo viên nhắc** (`assessment.assignment_reminder`). Trang chi tiết Lượt giao
   có nút **Nhắc học viên chưa nộp**, cho người xem được lượt giao đó (D4.6).
   Hộp xác nhận nêu số người sẽ nhận; gửi cho học viên chưa nộp. Câu:
   "{người nhắc} nhắc bạn làm “{đề}”." kèm hạn nếu có. **Mỗi lượt giao nhắc tay
   tối đa một lần trong 12 giờ**; trang hiện "Đã nhắc lúc {giờ} — {người}". Không
   có ô lời nhắn ở đợt này. Lượt giao chưa tới giờ mở, đã qua hạn khoá hoặc giờ
   đóng, hoặc không còn ai chưa nộp thì nút tắt kèm lý do.
4. Bấm thông báo mở "Đề thi của tôi" tại thẻ của bài đó. Lượt giao đã huỷ thì
   trang hiện lý do như hiện nay (D4).
5. **Gửi bù.** Tác vụ định kỳ (mỗi phút) gửi "Bài đã mở" và "Sắp hết hạn" chưa
   gửi; lỡ giờ thì gửi bù nếu chưa qua hạn (lượt giao không hạn: trong 24 giờ sau
   giờ mở), quá thế thì bỏ — cùng luật với giao lặp lại (D4.7.4). Lượt giao đánh
   dấu đã xử lý (`open_notified_at`, `due_notified_at`) dù gửi hay bỏ, để không
   quét lại.
6. **Sửa giờ.** Sửa giờ mở sang tương lai thì "Bài đã mở" được gửi lại khi tới giờ
   mới; sửa hạn thì "Sắp hết hạn" tính lại theo hạn mới. Khoá chống trùng gắn với
   giờ, nên học viên nhận lại thông báo với giờ mới, không nhận hai lần cùng một
   giờ.
7. **Lượt giao có sẵn trước đợt này** không gửi gì: migration đánh dấu cả hai mốc
   là đã xử lý.
8. Lượt giao sinh từ giao lặp lại (D4.7) là lượt giao thường, nhắc như trên.

## D5 — Cách gửi

1. Gửi bằng chèn nhiều dòng một lần (theo nhóm 500), trong transaction của tác vụ
   hoặc của request "Nhắc"; khoá chống trùng bỏ dòng đã có. Không gửi từng
   người qua hàng đợi ở đợt này: một lớp vài trăm học viên là một vài câu lệnh.
2. Email (D7) sẽ đi qua hàng đợi (LF-OS Principle 12) vì gọi dịch vụ ngoài.
3. Tác vụ định kỳ chạy cho mọi tenant, mỗi lượt giao một transaction có khoá dòng
   lượt giao; lỗi một lượt giao ghi log và không chặn lượt khác.

## D6 — Giữ và dọn

Thông báo giữ 90 ngày rồi xoá hẳn bằng tác vụ định kỳ hằng ngày. Đây là dữ liệu
nhắc việc, không phải bằng chứng học tập; lượt giao, ghi danh, lượt làm vẫn giữ
đầy đủ ở Kiểm tra. Xoá người dùng thì xoá hộp thư của người đó.

## D7 — Làm sau (ngoài phạm vi đợt này)

* Email, và cài đặt nhận / tắt từng loại của người dùng (cần trước khi gửi email).
* Chuông back office và thông báo cho giáo viên / admin (ví dụ bài chờ chấm).
* Trang "Tất cả thông báo", lọc, xoá từng thông báo.
* Đẩy tức thì qua Reverb; thông báo trên ứng dụng di động.
* Lời nhắn tự do khi giáo viên bấm "Nhắc".
* Thông báo của module khác (lớp học, buổi học, khoá học).

# Dữ liệu

* Bảng mới [notification_inbox](../database/notification/notification_inbox.md)
  (miền mới `database/notification/`).
* Hai cột mới ở
  [core_assessment_quiz_assignments](../database/assessment/core_assessment_quiz_assignments.md)
  (Amendment ADR-0037 D4): `open_notified_at`, `due_notified_at`.

Chi tiết cột, ràng buộc, chỉ mục ở các tài liệu bảng.

# Alternatives rejected

* **Bảng `notifications` và kênh database của Laravel**: khoá UUID, quan hệ đa
  hình `notifiable` không có `customer_id`, lưu sẵn câu chữ trong `data`. Không
  hợp Tenant Guardrails (Rule 2) và không đổi ngôn ngữ được.
* **Lưu câu chữ và link vào dòng thông báo**: hỏng khi đổi route, không theo ngôn
  ngữ người xem.
* **Tính "Bài đã mở" / "Sắp hết hạn" lúc học viên mở trang, không lưu**: không
  có số chưa đọc, không biết đã đọc; mất chỗ cho email sau này.
* **Quét không cần cột đánh dấu, chỉ dựa vào khoá chống trùng**: mỗi phút phải
  thử chèn lại cho mọi lượt giao trong cửa sổ bù, tốn và khó giới hạn.
* **Hàng đợi cho từng người nhận**: thêm phụ thuộc worker cho việc chỉ là vài câu
  chèn; để dành cho email.

# Consequences

* LF có hộp thư dùng chung; module sau chỉ thêm loại vào registry.
* Học viên thấy chuông trên site của tenant; back office chưa đổi.
* Lượt giao có thêm hai mốc xử lý; tác vụ định kỳ thứ ba của Kiểm tra.
* Bảng thông báo tăng theo số học viên × lượt giao; giữ 90 ngày.

# Điểm Owner chốt khi duyệt

Owner duyệt cả bảy điểm ngày 2026-11-28 ("Duyệt, làm tiếp"):

1. Chuông chỉ ở site học viên; back office giữ chỗ giữ (D3.5).
2. Hộp thả xuống 30 thông báo, chưa có trang "Tất cả thông báo" (D3.2).
3. Hỏi lại server mỗi 60 giây, chưa dùng Reverb (D3.3).
4. "Sắp hết hạn" và "Nhắc" chỉ gửi người chưa nộp; "Bài đã mở" gửi mọi người
   (D4).
5. Nhắc tay tối đa một lần mỗi 12 giờ cho một lượt giao, không có lời nhắn (D4.3).
6. Lượt giao có sẵn không gửi gì (D4.7).
7. Giữ thông báo 90 ngày (D6).

# Ghi nhận triển khai

Đã làm ngày 2026-11-28 (đợt 3C-2 của ADR-0036):

* Migration `2026_11_28_000300_create_notification_inbox_and_assignment_notify`:
  bảng `notification_inbox`, hai cột mốc ở Lượt giao; lượt giao có sẵn được đánh
  dấu đã xử lý (D4.7). Đã thử migrate, rollback, migrate lại trên MariaDB 11.4
  tạm; `schema:drift` khớp.
* `NotificationService` (gửi hàng loạt, đếm chưa đọc, 30 dòng, mở, đọc hết, dọn
  90 ngày) và `NotificationTypes` (câu và đường dẫn theo loại, D2.6).
* `AssessmentAssignmentNotifier`: lệnh `assessment:notify-assignments` chạy mỗi
  phút; nút "Nhắc học viên" ở trang chi tiết Lượt giao (route
  `{admin|teacher}.assessments.assignments.remind`). Lệnh `notifications:prune` chạy 03:30 hằng
  ngày.
* Chuông ở header site học viên (`student-notifications.js`), route
  `student.notifications.*`; mở thông báo dẫn tới thẻ bài ở `/assessments/my`.
* Test `tests/Feature/Assessment/AssessmentAssignmentNotificationTest.php` chạy
  được trên SQLite và MariaDB; đã thử trên trình duyệt (admin giao bài cho lớp
  27, nhắc học viên, học viên mở thông báo từ chuông, cả trên màn hình điện
  thoại).

## Owner

Architecture Team

## Primary Consumers

* Developer
* Reviewer
* AI Agent
