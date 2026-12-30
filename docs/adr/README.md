# LearnForge Architecture Decision Records

Version: 1.2

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-16

Document Path: adr/README.md

---

# Purpose

Architecture Decision Record (ADR) ghi lại quyết định kiến trúc đã được review
và approved, gồm context, decision, consequences và result.

ADR không phải:

* Review report.
* Status file.
* Verification report.
* Danh sách task implementation.

---

# Naming

Mỗi ADR dùng số tuần tự bốn chữ số:

```text
ADR-000x-<Decision-Name>.md
```

Ví dụ:

```text
ADR-0004-Media-Foundation.md
```

Số ADR không được tái sử dụng hoặc đổi để lấp khoảng trống.

---

# Current ADRs

| ADR | Decision | Status |
| --- | --- | --- |
| [ADR-0001](ADR-0001-Course-Foundation.md) | Course Foundation | Approved |
| [ADR-0002](ADR-0002-LiveClass-Foundation.md) | LiveClass Foundation | Approved |
| [ADR-0003](ADR-0003-Assessment-Foundation.md) | Assessment Foundation | Approved |
| [ADR-0004](ADR-0004-Media-Foundation.md) | Media Foundation | Approved |
| [ADR-0005](ADR-0005-Track-Foundation.md) | Track Foundation | Frozen |
| [ADR-0006](ADR-0006-AI-Foundation.md) | AI Foundation | Frozen |
| [ADR-0007](ADR-0007-SaaS-Tenant-Foundation.md) | SaaS Tenant Foundation | Frozen |
| [ADR-0008](ADR-0008-SaaS-Commercial-Foundation.md) | SaaS Commercial Foundation | Frozen |
| [ADR-0009](ADR-0009-SaaS-Usage-Foundation.md) | SaaS Usage Foundation | Frozen |
| [ADR-0010](ADR-0010-SaaS-Billing-Foundation.md) | SaaS Billing Foundation | Frozen |
| [ADR-0011](ADR-0011-Certificate-Foundation.md) | Certificate Foundation | Frozen |
| [ADR-0012](ADR-0012-Course-Template-Published-Version-Snapshot.md) | Course Template Published Version Snapshot | Approved |
| [ADR-0013](ADR-0013-Course-Template-Version-Duplicate-to-Draft.md) | Course Template Version Duplicate to Draft | Approved |
| [ADR-0014](ADR-0014-Product-Offering-And-Draft-Binding.md) | Product Offering and Draft Content Binding | Approved |
| [ADR-0015](ADR-0015-Course-Lesson-Multiple-Prerequisites.md) | Course Lesson Multiple Prerequisites | Approved |
| [ADR-0016](ADR-0016-Learning-Foundation.md) | Learning Foundation Version 1.1 amendment | Frozen |
| [ADR-0017](ADR-0017-AI-Assisted-Learning-Authoring.md) | AI-Assisted Learning Authoring: Proposal, human review, exact-version Mapping | Approved |
| [ADR-0018](ADR-0018-Media-PII-And-External-Processing-Boundary.md) | Media PII classification, redacted derivative và external-processing boundary | Approved |
| [ADR-0019](ADR-0019-Media-Structured-Extraction-Boundary.md) | Locator vocabulary cho region/table/sheet, chỗ chứa structured extraction, ranh giới Media quan sát vs AI diễn giải | Approved |
| [ADR-0020](ADR-0020-AI-Vision-Interpretation-Boundary.md) | Diễn giải biểu đồ/sơ đồ/ảnh: neo trích dẫn, model run bắt buộc, quota chặn trước, retention theo ADR-0018 | Approved |
| [ADR-0021](ADR-0021-Media-Sharing-Within-Tenant.md) | Chia sẻ Media trong tenant: admin thấy hết, giáo viên theo chia sẻ, chặn thu hồi khi đang dùng (D7 thay bằng ADR-0041 D5) | Approved |
| [ADR-0022](ADR-0022-Course-Type-On-Template.md) | Loại khóa học chuyển từ Product sang Course Template; thay phần offering của ADR-0014. Amendment 1.1 (2026-11-09): chỉ còn Tự học / Theo lớp | Approved |
| [ADR-0023](ADR-0023-Cohort-Content-Order.md) | Thứ tự Lesson và Activity riêng của từng lớp, ngày thuộc về vị trí, khóa lịch đã qua, hủy buổi thì dời các bài sau, học viên thấy thứ tự của lớp | Approved |
| [ADR-0024](ADR-0024-Cohort-Owned-Content.md) | Mỗi lớp có bản nội dung riêng, tab Buổi học giống hoàn toàn tab Nội dung của Template | Archived: Owner rút 2026-11-05 |
| [ADR-0025](ADR-0025-Assessment-Simple-Administration.md) | Module Kiểm tra riêng: đề nháp + phiên bản bất biến, ngữ liệu, ghi danh từng đề thay Enrollment, chấm tay; không AI/HSA; sửa một phần ADR-0003 | Approved |
| [ADR-0026](ADR-0026-Assessment-Rubric.md) | Tiêu chí chấm (rubric) cho câu tự luận / nói: chụp khi xuất bản đề, chấm từng tiêu chí, quy đổi điểm; mở lại phần hoãn của ADR-0025 | Approved; Amendment 1.1 (2026-12-06, đã triển khai, migration `2026_12_06_000100`): bộ tiêu chí gắn được Danh mục (`core_assessment_rubrics.category_id`), lọc theo Danh mục và Kỹ năng |
| [ADR-0027](ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) | Phân công chấm (theo danh mục, theo đề, giao từng bài, nhận chấm) và nộp tệp cho câu tự luận; mở lại phần hoãn của ADR-0025 | Approved |
| [ADR-0028](ADR-0028-Course-Window-Datetime-And-Unlock-UTC.md) | Cột mốc thời gian của khóa học đổi TIMESTAMP → DATETIME (lỗi 2038); giờ mở khoá bài học đã lưu chuyển sang UTC; không sửa Version đã xuất bản | Approved |
| [ADR-0029](ADR-0029-Learning-Mapping-Invalidation.md) | Admin đánh dấu liên kết năng lực đã xuất bản là sai (lý do bắt buộc, không xoá, không hoàn tác); teacher judgment bỏ liên kết đó từ lần sau | Approved |
| [ADR-0030](ADR-0030-Learner-Course-Delivery-And-Progress.md) | Học viên mở bài học (video, âm thanh, video nhúng, tài liệu) và ghi tiến độ Activity / Lesson / Course; Quan tâm (D4) làm 2026-11-11; Quiz Activity ngoài phạm vi | Approved |
| [ADR-0031](ADR-0031-Learner-Learning-Results.md) | "Kết quả học tập" của học viên: tab trong Khóa học của tôi, tổng hợp và bảng cho khóa, lớp, bài thi; không lộ điểm chưa công bố | Approved |
| [ADR-0032](ADR-0032-Course-Quiz-Activity.md) | Quiz Activity trong khóa học: chốt phiên bản đề khi publish, lần làm theo Enrollment, hoàn thành theo nộp / ngưỡng Activity; Amendment 1.1 nhãn Đạt / Chưa đạt theo ngưỡng Activity (đã triển khai 2026-11-19) | Approved |
| [ADR-0033](ADR-0033-Teacher-Permissions-And-Tenant-Owner.md) | Phân quyền giáo viên theo nhóm quyền (bảy quyền cố định) và Chủ trung tâm giữa các quản trị | Approved |
| [ADR-0034](ADR-0034-Cohort-Membership-Period-And-History.md) | Ngày vào lớp, rời lớp và thêm lại; buổi ngoài thời gian thuộc lớp; lịch sử thành viên lớp | Approved |
| [ADR-0035](ADR-0035-External-Link-Activity.md) | Loại hoạt động "Link nền tảng ngoài": học viên bấm mở link là hoàn thành; link chốt khi xuất bản (`external_link_url`, `external_link_url_snapshot`); đã triển khai 2026-11-19 | Approved |
| [ADR-0036](ADR-0036-Assessment-Universal-Platform.md) | Nền tảng Kiểm tra dùng chung cho mọi đối tượng: ba chế độ của Đề, Lượt giao, Bài thi tổ hợp, Bộ khung, nội dung có công thức, chín dạng câu, điểm từng phần, mẫu đề; sửa một phần ADR-0025 | Approved; Amendment 1.7 (2026-11-30, đã làm): Đề thi được giao giữ đáp án tới khi lượt giao đóng, giao Đề thi bắt buộc Giờ đóng, tự đăng ký một lần, Đề thi không vừa Mở đăng ký vừa được giao. Amendment 1.8 (2026-11-30, đã làm): sửa đáp án của phiên bản và chấm lại mọi bài (`core_assessment_version_question_corrections`) |
| [ADR-0037](ADR-0037-Notifications.md) | Thông báo trong web (chuông ở site học viên, hộp thư `notification_inbox`) và nhắc Lượt giao: bài đã mở, trước hạn 24 giờ, giáo viên bấm "Nhắc" (đợt 3C-2 của ADR-0036) | Approved |
| [ADR-0038](ADR-0038-Assessment-Speaking-Interview-Stage.md) | Chặng Nói theo lịch hẹn của Bài thi tổ hợp: giám khảo hỏi trực tiếp, mở ca cho thí sinh tự đặt, ngoài đồng hồ, vắng hẹn và hẹn lại (đợt 3D-3 của ADR-0036) | Approved |
| [ADR-0039](ADR-0039-Assessment-Draw-Rules.md) | Bốc câu mỗi lượt cho Luyện tập và Bài tập: bảng luật "lấy bao nhiêu câu, từ đâu", kho câu chụp khi xuất bản, mỗi lượt một bộ câu, ưu tiên câu chưa gặp | Approved |
| [ADR-0040](ADR-0040-Assessment-Shared-Bank.md) | Ngân hàng chung của trung tâm: công tắc Dùng chung trên câu hỏi, ngữ liệu; giáo viên dùng để ra đề, không sửa; nhân bản câu và đề chung | Approved; mở rộng bởi ADR-0041 |
| [ADR-0041](ADR-0041-Resource-Sharing-Levels.md) | Chia sẻ tài nguyên ba mức: Chỉ mình tôi / Người được chọn / Cả trung tâm; chỉ chọn giáo viên; thu hồi luôn được, nơi đang dùng giữ nguyên (thay ADR-0021 D7); Đợt 1 câu hỏi, ngữ liệu, Media; Đợt 2 (Amendment 1.1, 1.2) đề, Bài thi tổ hợp, tiêu chí chấm; 1.3 chỉ chia sẻ ở danh sách | Approved |
| [ADR-0042](ADR-0042-Assessment-Question-Variants.md) | Câu tương đương: nhóm câu cùng dạng (và ngữ liệu tương đương) ở ngân hàng; mỗi lượt Luyện tập, Bài tập đổi câu ở từng vị trí, giữ khung đề; Đề thi dùng câu gốc | Approved |
| [ADR-0043](ADR-0043-Two-Login-Doors.md) | Hai cửa đăng nhập trên tên miền trung tâm: `/login` cho học viên, `/admin/login` cho quản trị và giáo viên; một cơ chế xác thực, cửa nào cũng nhận mọi vai và chuyển theo vai; sửa Guardrails Authentication Rule 1, Rule 2 | Approved; đã triển khai 2026-12-16 |
| [ADR-0044](ADR-0044-User-Avatar.md) | Ảnh đại diện người dùng: một ảnh mỗi tài khoản, lưu bằng Media không đổi schema, chỉ tải lên, riêng tư; trang hồ sơ ba vai có Đổi ảnh / Gỡ ảnh, bấm xem ảnh lớn; nút tài khoản trên thanh đầu trang hiện ảnh | Approved 2026-12-16; Implemented 2026-12-16 |
| [ADR-0045](ADR-0045-Tenant-Logo.md) | Logo của trung tâm: một logo mỗi trung tâm, lưu bằng Media không đổi schema (`owner_type = customer`); hiện ở website, trang đăng nhập, khu quản trị; chưa có thì hiện tên; chân trang website dùng thông tin trung tâm | Approved 2026-12-24; Implemented 2026-12-24 |
| [ADR-0046](ADR-0046-Assessment-Question-Capture.md) | Tạo đề từ ảnh chụp trên LF, PDF, DOCX: AI đọc thành câu chờ duyệt, người soạn nhận rồi mới vào ngân hàng và đề nháp; OpenAI là nhà cung cấp đầu tiên, đổi được sang Claude; Amendment 1.1: soạn câu mới từ trang sách, AI tạo câu tương tự | Approved 2026-12-29 |

---

# Change Policy

Thay đổi kiến trúc lớn phải:

* Tạo ADR mới khi quyết định mới thay thế hoặc mở rộng architecture hiện hữu.
* Tạo amendment có liên kết rõ tới ADR gốc khi chỉ bổ sung phạm vi được owner
  cho phép.
* Không sửa lịch sử của quyết định đã approved theo cách làm mất context cũ.
* Cập nhật Governance, Domain docs và LF-INDEX sau khi quyết định được approved.

ADR chỉ có hiệu lực khi status và approval rõ ràng.

Metadata ADR tuân theo
[Canonical Documentation Metadata](../governance/LF-Naming-Convention.md#canonical-documentation-metadata).
ADR được giữ trường `Status:` như alias máy kiểm tra được của `Document Status:`.
Trạng thái đó không cho biết implementation đã tồn tại; mọi ADR vẫn phải có
`Implementation Status:` độc lập và dựa trên bằng chứng.

---

## Owner

Architecture Team

## Primary Consumers

* Developer
* Reviewer
* AI Agent

## Documentation Status

Official

Version 1.0

## Documentation Lifecycle

```text
Draft

↓

Review

↓

Approved

↓

Frozen

↓

Archived
```

## Directory Policy

This directory is part of the official LearnForge documentation.

Do not place:

* Temporary analysis.
* AI conversation output.
* Review notes.
* Generated reports.

inside this directory.

Use:

```text
docs/quality
```

or a working directory.
