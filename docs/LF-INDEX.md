# LF-INDEX.md

Version: 2.43

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-29

Document Path: LF-INDEX.md

---

# LearnForge Documentation Index

This document is the official catalog and routing guide for LearnForge
documentation.

Start at [docs/README.md](README.md) to learn how the documentation areas are
used. Then use this index to locate the documents relevant to the current task.

If the current task starts from a specific product feature (Cohort, Schedule,
Bulk Enrollment, Product, Certificate, ...) rather than a task type, go
directly to [Feature-Based Documentation Routing](#feature-based-documentation-routing)
near the end of this index.

All AI agents (Codex, ChatGPT, Claude, Gemini, Cursor, Windsurf, etc.) should
consult this catalog before making architecture, database, backend, frontend,
infrastructure, or business decisions.

[`LF-DOCUMENTATION-MANIFEST.json`](LF-DOCUMENTATION-MANIFEST.json) supports
machine-readable inventory and Vietnamese/English candidate discovery. It does
not replace this routing guide; agents must still read selected sources and
check the conflict register when inconsistency appears. Its canonical schema
and maintenance rules are defined in
[Documentation Manifest Standard](governance/LF-Documentation-Manifest.md).

Database drift phải route qua
[LearnForge Schema Drift Standard](database/LF-Schema-Drift.md) và
[`LF-SCHEMA-CONTRACT.json`](database/LF-SCHEMA-CONTRACT.json). Documentation,
migration intent, fresh reconstruction và selected read-only database luôn là
các nguồn evidence riêng biệt.

---

# Mandatory AI Agent Rules

Policy/Document Status cho biết mức độ phê duyệt và hiệu lực của tài liệu.
Implementation Status cho biết mức độ triển khai đã được xác minh trong source
code/database. Hai trạng thái độc lập và không được suy ra lẫn nhau. Schema và
quy tắc canonical nằm tại
[LF Naming Convention](governance/LF-Naming-Convention.md#canonical-documentation-metadata).

All AI agents must follow these rules before modifying LearnForge.

## Rule 1 — Follow Documentation Routing

Always start with:

docs/LF-INDEX.md

Do not read every document in the repository.

Follow the Documentation Routing Guide and load only the documents required for the current task.

---

## Rule 2 — Never Guess

If required documentation is:

- missing
- conflicting
- ambiguous
- incomplete

STOP.

Report the conflict.

Do not invent:

- architecture
- database schema
- business rules
- API behavior
- UI behavior

---

## Rule 3 — Reuse Existing Architecture

Before implementing code, inspect the existing:

- migrations
- routes
- controllers
- services
- requests
- middleware
- views
- tests

Reuse the existing implementation whenever possible.

Do not create duplicate architecture.

---

## Rule 4 — Respect Stable Foundations

Do not modify approved architecture unless explicitly requested.

Do not silently replace:

- authentication
- tenant model
- routing
- role model
- published snapshot architecture
- runtime authority

without documentation approval.

---

## Rule 5 — Route Existing-Feature Changes

Khi sửa đổi hoặc nâng cấp nghiệp vụ hiện có, đọc:

1. [LF Development Standards](LF-Development-Standards.md) để kích hoạt
   `Existing-Feature Change Safety Protocol`.
2. [LF Regression Audit](quality/LF-Regression-Audit.md) để chọn Audit Level
   `LOW`, `MEDIUM` hoặc `HIGH` và thực hiện checklist theo mức cao nhất áp dụng.
3. [Architecture Review Checklist](governance/LF-Architecture-Review-Checklist.md)
   khi impact analysis chạm source of truth, domain/lifecycle, tenant/auth,
   public contract, historical data, schema/migration hoặc backward
   compatibility.

Quy tắc định tuyến này áp dụng ngay cả khi người dùng không yêu cầu review,
audit hoặc regression test.

---

# Documentation Structure

## Directory Guides

| Area | Guide |
| --- | --- |
| Documentation entry point | [README.md](README.md) |
| Governance | [governance/README.md](governance/README.md) |
| Architecture Decision Records | [adr/README.md](adr/README.md) |
| Core Domains | [core/README.md](core/README.md) |
| Database Documentation | [database/README.md](database/README.md) |
| Prompt and Implementation Rules | [prompts/README.md](prompts/README.md) |
| Platform Domains | [platform/README.md](platform/README.md) |
| SaaS Domains | [saas/README.md](saas/README.md) |
| Quality and Regression | [quality/README.md](quality/README.md) |
| Technology | [tech/README.md](tech/README.md) |
| Business | [business/README.md](business/README.md) |

---

## Foundation Documents

Foundation context documents catalog:

| Document | Purpose |
| --- | --- |
| [LF-OS.md](LF-OS.md) | Product philosophy and design principles |
| [LF-Core-Overview.md](LF-Core-Overview.md) | LF-Core architecture overview |
| [LF-SaaS-Overview.md](LF-SaaS-Overview.md) | LF-SaaS architecture overview |

---

## Engineering Standards

Location:

```text
docs/
```

| Document | Purpose |
| --- | --- |
| [LF-Data-Modeling.md](LF-Data-Modeling.md) | Database design methodology |
| [LF-Development-Standards.md](LF-Development-Standards.md) | Implementation and development standards |
| [database/LF-Schema-Drift.md](database/LF-Schema-Drift.md) | Canonical non-destructive schema-drift gate và contract maintenance |

---

# AI Implementation Rules

Before implementing any feature:

1. Read docs/LF-INDEX.md.

2. Follow the Documentation Routing Guide.

3. Read only the required documents.

4. Inspect the existing implementation.

5. Verify there are no documentation conflicts.

6. Begin implementation.

If documentation conflicts exist:

STOP.

Report the conflict.

Verify and register confirmed documentation conflicts in
[LF Documentation Conflict Register](quality/LF-Documentation-Conflicts.md).

Do not guess.

---

## Core Modules

Location:

```text
docs/core/
```

| Document | Purpose |
| --- | --- |
| [core/LF-Core-Auth.md](core/LF-Core-Auth.md) | Authentication architecture |
| [core/LF-Core-User.md](core/LF-Core-User.md) | User management |
| [core/LF-Core-Course.md](core/LF-Core-Course.md) | Course management |
| [core/LF-Core-Assessment.md](core/LF-Core-Assessment.md) | Assessment engine |
| [core/LF-Core-LiveClass.md](core/LF-Core-LiveClass.md) | Live class engine |
| [core/LF-Core-Certificate.md](core/LF-Core-Certificate.md) | Foundation Approved and Frozen — Version 1.0; Certificate evidence and verification |
| [core/LF-Core-Learning.md](core/LF-Core-Learning.md) | Frozen Version 1.1; Learning semantics, Evidence and Mastery; database design Phase 3 complete |

---

## Platform Modules

Location:

```text
docs/platform/
```

| Document | Purpose |
| --- | --- |
| [platform/LF-Media.md](platform/LF-Media.md) | Media processing |
| [platform/LF-Media-Processing-Contract.md](platform/LF-Media-Processing-Contract.md) | Hợp đồng substrate xử lý Media: trigger, orchestration, fingerprint, locator, đo lường |
| [platform/LF-Media-Read-Contract.md](platform/LF-Media-Read-Contract.md) | Hợp đồng đọc output dẫn xuất cho AI consumer: owner context, locale, readiness, citation, mã lỗi |
| [platform/LF-Track.md](platform/LF-Track.md) | Learning analytics |
| [platform/LF-AI.md](platform/LF-AI.md) | AI intelligence |
| [platform/LF-AI-Authoring-Proposal-Contract.md](platform/LF-AI-Authoring-Proposal-Contract.md) | Bước 7 v0.8 Frozen / Partial: schema, service và HTTP v1 đã triển khai, kiểm local với provider giả; backend + HTTP Owner nghiệm thu 2026-09-17 (miễn trừ review độc lập); UI chưa có; schema có trên `learnforge_db` dev local (xác minh 2026-09-27); audit/retry/source scope và phân quyền endpoint 2026-09-16 |
| [platform/LF-AI-Knowledge-Sync-Contract.md](platform/LF-AI-Knowledge-Sync-Contract.md) | v1.2 Approved / Implemented 2026-09-26: đồng bộ Media → Knowledge (tạo → stale/archived → xoá), corpus Version đã publish, đường đọc hệ thống của Media, lệnh `ai:knowledge-sync` (có `--dry-run`) và event sau commit; đóng F1/O-6; review độc lập PASS WITH DOCUMENTED RISKS; Owner chốt đóng Source/Chunk 2026-09-26 |
| [platform/LF-AI-Authoring-Review-UI-Design.md](platform/LF-AI-Authoring-Review-UI-Design.md) | v0.8 Approved / Partial 2026-10-01: thiết kế UI Phần 3 duyệt đề xuất AI, gắn vào Hoạt động của Khoá học mẫu; P3-A, P3-B (trừ B5) và P3-C đã làm và kiểm cục bộ; P3-A có review độc lập (Owner đóng), P3-B/P3-C Owner quyết không gửi review; trạng thái cuối ở §13.17 |
| [platform/LF-AI-Authoring-P3B-Amendment.md](platform/LF-AI-Authoring-P3B-Amendment.md) | Hai amendment đã được Owner duyệt cho P3-B — từ vựng `allowed_actions` và hiển thị Node/ứng viên — cùng kế hoạch lát cắt B1–B6 và các quyết định D12–D17 (đã duyệt) |
| [platform/LF-AI-Authoring-P3C-Amendment.md](platform/LF-AI-Authoring-P3C-Amendment.md) | Amendment A4/A5 đã được Owner duyệt và kế hoạch lát cắt C1–C3 cho P3-C — đề xuất kế thừa khi nguồn đổi, bản nháp kế thừa của bộ chuẩn, rebase Template — kèm các quyết định D18–D27 (đã duyệt) |
| [platform/LF-AI-Authoring-Single-Entry-Amendment.md](platform/LF-AI-Authoring-Single-Entry-Amendment.md) | v1.0 Approved / Implemented 2026-10-05 (Owner duyệt D28–D31): đề xuất AI chỉ ở tab "Đầu ra & năng lực" (bộ chọn Hoạt động, tải lại trang khi đổi), tab mở cho giáo viên có quyền AI, bỏ khỏi dòng và trang Hoạt động; thay thế D1/D11 của thiết kế Phần 3 |

---

## SaaS Modules

Location:

```text
docs/saas/
```

| Document | Purpose |
| --- | --- |
| [saas/LF-SaaS-Tenant.md](saas/LF-SaaS-Tenant.md) | Foundation Approved and Frozen — Version 1.0; Multi-tenant architecture |
| [saas/LF-SaaS-Commercial.md](saas/LF-SaaS-Commercial.md) | Foundation Frozen — Version 1.1 candidate; Plan, Subscription, Entitlement and Commercial reservation architecture |
| [saas/LF-SaaS-Usage.md](saas/LF-SaaS-Usage.md) | Foundation Approved and Frozen — Version 1.0; Usage measurement, counters and summaries |
| [saas/LF-SaaS-Billing.md](saas/LF-SaaS-Billing.md) | Foundation Approved and Frozen — Version 1.0; Invoice, Payment and Credit Note |

---

## Technology Documents

Location:

```text
docs/tech/
```

| Document | Purpose |
| --- | --- |
| [tech/LF-Tech-Stack.md](tech/LF-Tech-Stack.md) | Technology stack |
| [tech/LF-Tech-Architecture.md](tech/LF-Tech-Architecture.md) | System architecture |
| [tech/LF-Tech-CSS.md](tech/LF-Tech-CSS.md) | CSS architecture |
| [tech/LF-Admin-UI-Kit-Shared-CSS.md](tech/LF-Admin-UI-Kit-Shared-CSS.md) | Owner đã duyệt Shared CSS và popup UI KIT cho Admin/Giáo viên; chỉ opt-in chức năng được chỉ định; danh sách và form danh mục khóa học đã áp dụng |
| [tech/LF-Admin-Form-Design-Standard.md](tech/LF-Admin-Form-Design-Standard.md) | Canonical presentation standard cho LF Admin Create/Edit forms và List/Index pages; kích hoạt bởi “Áp dụng thiết kế tiêu chuẩn”, “Áp dụng chuẩn danh sách” và các trigger tương đương |
| [tech/LF-Tech-AWS.md](tech/LF-Tech-AWS.md) | AWS infrastructure |
| [tech/LF-Tech-Runtime-Requirements.md](tech/LF-Tech-Runtime-Requirements.md) | Yêu cầu cài đặt runtime, extension, binary, biến môi trường, CI và gate triển khai production; vận hành queue/scheduler Media → AI Knowledge và điều kiện activation provider; § 13 checklist production của bảng điện tử (Reverb, worker media-preview, LibreOffice, ffmpeg, S3) |

---

## Business Documents

Location:

```text
docs/business/
```

| Document | Purpose |
| --- | --- |
| [business/LF-Business-Model.md](business/LF-Business-Model.md) | Business model |
| [business/LF-Navigation.md](business/LF-Navigation.md) | Navigation and UX |

---

## Business Guides

Location:

```text
docs/guide/
```

Tài liệu nghiệp vụ theo module và hướng dẫn sử dụng, viết cho người vận hành,
đào tạo, hỗ trợ và kiểm thử; chỉ mô tả phần đã có trên code. ADR và Domain docs
vẫn là nguồn chính. Thư mục này thay `docs/userguide` (2026-12-01); tệp Word
`LF-Huong-dan-luong-hoc-tap-2026-12-03.docx` (hướng dẫn luồng học tập, bản 1.2) cũng nằm
ở đây. Tài liệu nghiệp vụ Kiểm tra có bản Word
`LF-Nghiep-vu-Kiem-tra-2026-12-01.docx`, dựng từ bản Markdown (nguồn dựng ở
`storage/app/asm-guide-build/`, không đưa vào git). Hướng dẫn 9 dạng câu hỏi cho
người mới là `LF-Huong-dan-9-dang-cau-hoi-2026-12-05.pdf` (form nhập và hình bên
học viên của từng dạng); bản người dùng tải nằm ở
`public/guides/LF-Huong-dan-9-dang-cau-hoi.pdf`.

| Document | Purpose |
| --- | --- |
| [guide/LF-Assessment-Business-Guide.md](guide/LF-Assessment-Business-Guide.md) | Nghiệp vụ module Kiểm tra theo code đến 2026-12-01: vai trò, soạn câu hỏi và đề, Bài thi tổ hợp, tự đăng ký và Lượt giao, làm bài, chấm, sửa đáp án, kết quả, thông báo, giới hạn, phần chưa có |

---

## Governance Documents

Location:

```text
docs/governance/
```

| Document | Purpose |
| --- | --- |
| [governance/LF-Architecture-Principles.md](governance/LF-Architecture-Principles.md) | Canonical architecture principles |
| [governance/LF-Architecture-Patterns.md](governance/LF-Architecture-Patterns.md) | Approved architecture patterns |
| [governance/LF-Architecture-Guardrails.md](governance/LF-Architecture-Guardrails.md) | Mandatory architecture constraints |
| [governance/LF-Domain-Map.md](governance/LF-Domain-Map.md) | Domain Architecture and ownership map |
| [governance/LF-Data-Flow.md](governance/LF-Data-Flow.md) | Cross-domain business data flows |
| [governance/LF-Glossary.md](governance/LF-Glossary.md) | Canonical terminology |
| [governance/LF-Naming-Convention.md](governance/LF-Naming-Convention.md) | Project-wide naming conventions |
| [governance/LF-Architecture-Roadmap.md](governance/LF-Architecture-Roadmap.md) | Architecture roadmap |
| [governance/LF-Architecture-Review-Checklist.md](governance/LF-Architecture-Review-Checklist.md) | Domain foundation review gate |
| [governance/LF-Documentation-Manifest.md](governance/LF-Documentation-Manifest.md) | Canonical manifest schema, bilingual discovery and maintenance contract |

---

## Architecture Decision Records

Location:

```text
docs/adr/
```

| Document | Purpose |
| --- | --- |
| [adr/README.md](adr/README.md) | ADR usage, naming, and change policy |
| [ADR-0001](adr/ADR-0001-Course-Foundation.md) | Course Foundation decision |
| [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) | LiveClass Foundation decision |
| [ADR-0003](adr/ADR-0003-Assessment-Foundation.md) | Assessment Foundation decision |
| [ADR-0004](adr/ADR-0004-Media-Foundation.md) | Media Foundation decision |
| [ADR-0005](adr/ADR-0005-Track-Foundation.md) | Track Foundation decision |
| [ADR-0006](adr/ADR-0006-AI-Foundation.md) | AI Foundation decision |
| [ADR-0007](adr/ADR-0007-SaaS-Tenant-Foundation.md) | SaaS Tenant Foundation decision |
| [ADR-0008](adr/ADR-0008-SaaS-Commercial-Foundation.md) | SaaS Commercial Foundation decision |
| [ADR-0009](adr/ADR-0009-SaaS-Usage-Foundation.md) | SaaS Usage Foundation decision |
| [ADR-0010](adr/ADR-0010-SaaS-Billing-Foundation.md) | SaaS Billing Foundation decision |
| [ADR-0011](adr/ADR-0011-Certificate-Foundation.md) | Certificate Foundation decision |
| [ADR-0012](adr/ADR-0012-Course-Template-Published-Version-Snapshot.md) | Course Template Published Version Snapshot decision |
| [ADR-0013](adr/ADR-0013-Course-Template-Version-Duplicate-to-Draft.md) | Course Template Version Duplicate to Draft decision |
| [ADR-0014](adr/ADR-0014-Product-Offering-And-Draft-Binding.md) | Approved Product offering and Draft binding decision |
| [ADR-0015](adr/ADR-0015-Course-Lesson-Multiple-Prerequisites.md) | Approved Course Lesson multiple-prerequisite decision |
| [ADR-0016](adr/ADR-0016-Learning-Foundation.md) | Frozen Learning Foundation Version 1.1; deployed on development, production separately gated |
| [ADR-0017](adr/ADR-0017-AI-Assisted-Learning-Authoring.md) | AI proposes Learning Node/Mapping from Course Media; human review and owner services write, AI never publishes. Approved — implementation separately gated |
| [ADR-0018](adr/ADR-0018-Media-PII-And-External-Processing-Boundary.md) | Approved: PII presence không phải OCR failure; redacted derivative và external-processing eligibility là boundary riêng |
| [ADR-0019](adr/ADR-0019-Media-Structured-Extraction-Boundary.md) | Approved: mở locator sang region/table/sheet, structured extraction là content type mới; Media quan sát cấu trúc, AI diễn giải |
| [ADR-0020](adr/ADR-0020-AI-Vision-Interpretation-Boundary.md) | Approved: diễn giải là output AI không phải row media_*; mỗi call một ai_model_runs; quota chặn trước; retention thừa kế ADR-0018 |
| [ADR-0021](adr/ADR-0021-Media-Sharing-Within-Tenant.md) | Approved: chia sẻ Media trong tenant, admin thấy hết, giáo viên theo chia sẻ (người cụ thể hoặc nhóm vai trò), chặn thu hồi khi đang dùng (D7 thay bằng ADR-0041 D5 ngày 2026-12-11: thu hồi luôn được), media cũ riêng tư |
| [ADR-0022](adr/ADR-0022-Course-Type-On-Template.md) | Approved: loại khóa học thuộc Course Template và Version; Product bỏ `offering_type`; Cohort chỉ dùng khóa học theo lớp. Amendment 1.1 (2026-11-09): chỉ còn Tự học / Theo lớp (`scheduled` cũ đọc như Theo lớp) |
| [ADR-0023](adr/ADR-0023-Cohort-Content-Order.md) | Approved: thứ tự Lesson và Activity riêng của lớp, ngày theo vị trí, khóa lịch đã qua, hủy buổi thì dời các bài sau |
| [ADR-0024](adr/ADR-0024-Cohort-Owned-Content.md) | Archived: Owner rút 2026-11-05; lớp không có bản nội dung riêng |
| [ADR-0025](adr/ADR-0025-Assessment-Simple-Administration.md) | Approved: module Kiểm tra riêng (đề nháp + phiên bản, ngữ liệu, ghi danh từng đề thay Enrollment, chấm tay); sửa một phần ADR-0003; Amendment 1.3: xuất bản lại kiểm lại lượt, tác vụ đóng bài hết giờ, link media sống đến hạn |
| [ADR-0026](adr/ADR-0026-Assessment-Rubric.md) | Approved: tiêu chí chấm (rubric) cho câu tự luận / nói, chụp khi xuất bản đề, quy đổi điểm; đã triển khai (migration `2026_11_06_000400`). Amendment 1.1 (Approved và triển khai 2026-12-06, migration `2026_12_06_000100`): bộ tiêu chí gắn được Danh mục |
| [ADR-0027](adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) | Approved: phân công chấm (Amendment 1.2: giao chấm theo đề ở danh sách Đề / Bài tập, nhận chấm, tự nhận khi lưu điểm) và nộp tệp cho câu tự luận; migration `2026_11_07_000100` |
| [ADR-0028](adr/ADR-0028-Course-Window-Datetime-And-Unlock-UTC.md) | Approved: cột mốc thời gian của khóa học đổi sang `DATETIME`; `unlock_at` của Lesson lưu theo UTC; không sửa snapshot của Version đã xuất bản |
| [ADR-0029](adr/ADR-0029-Learning-Mapping-Invalidation.md) | Approved: đánh dấu một liên kết năng lực đã xuất bản là sai — ai làm, ở đâu, ảnh hưởng gì |
| [ADR-0030](adr/ADR-0030-Learner-Course-Delivery-And-Progress.md) | Approved: trang bài học của học viên, phát Media, ghi tiến độ qua `CourseProgressRecorder`, điểm danh → hoàn thành hoạt động tham gia lớp; Quan tâm (Favorite, D4) làm 2026-11-11 |
| [ADR-0031](adr/ADR-0031-Learner-Learning-Results.md) | Approved: "Kết quả học tập" của học viên (`/my-courses?tab=results`), chỉ đọc; điểm theo luật hiển thị D12 của ADR-0025 |
| [ADR-0032](adr/ADR-0032-Course-Quiz-Activity.md) | Approved: Quiz Activity trong khóa học; chốt phiên bản đề, lần làm theo Enrollment, tiến độ `submitted` / `passed`; Amendment 1.1 (đã triển khai 2026-11-19): nhãn Đạt / Chưa đạt theo ngưỡng Activity; Amendment 1.3 (đã triển khai 2026-11-28): Bài thi tổ hợp trong khóa học (đợt 3D-2 của ADR-0036) |
| [ADR-0033](adr/ADR-0033-Teacher-Permissions-And-Tenant-Owner.md) | Approved, đã triển khai đủ ba đợt 2026-11-17: phân quyền giáo viên theo nhóm quyền, bảy quyền cố định; D7 giáo viên chính tự vận hành lớp; Chủ trung tâm giữa các quản trị. Bảng: [saas_teacher_permission_groups.md](database/saas/saas_teacher_permission_groups.md), [saas_teacher_permission_grants.md](database/saas/saas_teacher_permission_grants.md) |
| [ADR-0034](adr/ADR-0034-Cohort-Membership-Period-And-History.md) | Approved, đã triển khai 2026-11-18: ngày vào lớp chỉ quản trị sửa, thêm lại giữ ngày ban đầu, buổi ngoài thời gian thuộc lớp không điểm danh và không tính chuyên cần, lịch sử thành viên lớp (`core_course_cohort_student_changes`) |
| [ADR-0035](adr/ADR-0035-External-Link-Activity.md) | Approved, đã triển khai 2026-11-19: loại hoạt động "Link nền tảng ngoài" (`external_link`), mở link là hoàn thành, link chốt khi xuất bản; hai cột `external_link_url` / `external_link_url_snapshot` |
| [ADR-0036](adr/ADR-0036-Assessment-Universal-Platform.md) | Approved (Owner 2026-11-27), xong đợt 0–5; Amendment 1.2 (trộn thứ tự, rời trang khi thi, đợt 3A) xong 2026-11-27; Amendment 1.3 (chỉ ghi âm một lần, thời gian chuẩn bị, đợt 3B) xong 2026-11-28; Amendment 1.4 (giao lặp lại theo tuần, đợt 3C-1) xong 2026-11-28; Amendment 1.5 (giờ nghỉ giữa chặng, thống kê Bài thi tổ hợp, đợt 3D-1) xong 2026-11-28: nền tảng Kiểm tra dùng chung — ba chế độ Bài tập / Đề thi / Luyện tập, Lượt giao (lớp, giờ mở, hạn nộp), Bài thi tổ hợp nhiều chặng, nội dung có định dạng và công thức, chín dạng câu, điểm từng phần; lộ trình đợt 0–5; sửa một phần ADR-0025; Amendment 1.7 (2026-11-30, đã làm): Đề thi được giao giữ đáp án tới khi lượt giao đóng, giao Đề thi bắt buộc Giờ đóng, tự đăng ký một lần, Đề thi không vừa Mở đăng ký vừa được giao. Amendment 1.8 (2026-11-30, đã làm): sửa đáp án của phiên bản và chấm lại mọi bài (`core_assessment_version_question_corrections`). Amendment 1.10 (2026-12-02, đã làm, thay Amendment 1.9): bộ khung theo danh mục, form tự đổi; bỏ "Đang soạn cho", "Trung tâm dạy gì?", bộ khung mặc định; tab Bộ khung chỉ để xem; Amendment 1.11 (2026-12-02, đã làm): gọn module — menu Giao bài, bài thi tổ hợp từ hộp mẫu đề, Lịch hỏi thi hiện khi dùng, Xem thử bản nháp, Tạo câu mới ngay trong đề; Amendment 1.12 (2026-12-02, đã làm): giáo viên của lớp thấy và chấm bài của lượt giao cho lớp mình, giao được đề chung của admin, chỉ người giao và admin sửa / huỷ lượt giao; Amendment 1.13 (2026-12-02, đã làm): huỷ lượt giao / ghi danh dừng bài đang làm (`registration_cancelled`); Amendment 1.14 (2026-12-02, đã làm): điểm chính thức là lượt cao nhất đã chấm, Thống kê mỗi học viên một lượt; Amendment 1.15 (2026-12-02, đã làm): Cộng giờ và Cho làm lại (hạn riêng) cho từng học viên trên trang lượt giao; Amendment 1.16 (2026-12-02, đã làm): bỏ Bộ khung và Mẫu đề — form luôn đủ lựa chọn như Tổng quát, Tạo đề mở thẳng form, nút Tạo bài thi tổ hợp trở lại (bộ khung của 1.10 và hộp mẫu đề của 1.11 không còn); Amendment 1.17 (2026-12-04, đã làm): người giao đề chung thấy và huỷ ghi danh của lượt giao mình, mở đăng ký xét chế độ của phiên bản đã giao, điểm chặng hiện khi đáp án còn bị giữ, chấm câu gõ coi chữ số toàn chiều rộng và hai cách đặt dấu oa / oe / uy là một; Amendment 1.18 (2026-12-04, đã làm): hạn riêng của Cho làm lại không sớm hơn hạn chung; Amendment 1.19 (2026-12-04, đã làm): Thêm học viên bỏ qua người đã hết lượt |
| [ADR-0037](adr/ADR-0037-Notifications.md) | Approved (Owner 2026-11-28), Implemented 2026-11-28: thông báo trong web — hộp thư `notification_inbox` dùng chung, chuông ở site học viên, nhắc Lượt giao lúc bài mở, trước hạn 24 giờ và khi giáo viên bấm "Nhắc" (đợt 3C-2 của ADR-0036); email làm sau |
| [ADR-0038](adr/ADR-0038-Assessment-Speaking-Interview-Stage.md) | Approved (Owner 2026-11-28, đã triển khai 2026-11-28): chặng Nói theo lịch hẹn của Bài thi tổ hợp — giám khảo hỏi trực tiếp, ca hỏi thi (`core_assessment_interview_slots`), lịch đặt (`core_assessment_interview_bookings`), ngoài đồng hồ liên tục, vắng hẹn và hẹn lại (đợt 3D-3 của ADR-0036) |
| [ADR-0040](adr/ADR-0040-Assessment-Shared-Bank.md) | Approved (Owner 2026-12-10), Implemented 2026-12-10: Ngân hàng chung của trung tâm — `is_shared` trên câu hỏi, ngữ liệu; phạm vi dùng tách phạm vi sửa của giáo viên; nhân bản câu và đề chung |
| [ADR-0041](adr/ADR-0041-Resource-Sharing-Levels.md) | Approved (Owner 2026-12-11), Implemented: Chia sẻ tài nguyên ba mức — Chỉ mình tôi / Người được chọn / Cả trung tâm; bảng `core_assessment_shares` (migration `2026_12_11_000100`); thu hồi luôn được, thay ADR-0021 D7. Đợt 1 (câu hỏi, ngữ liệu, Media) và Đợt 2 (Amendment 1.1: đề đơn, tiêu chí chấm; Amendment 1.2: Bài thi tổ hợp) đã code; Amendment 1.3: chỉ đặt mức ở nút Chia sẻ của danh sách, form không có |
| [ADR-0039](adr/ADR-0039-Assessment-Draw-Rules.md) | Approved (Owner 2026-12-10): Bốc câu mỗi lượt cho Luyện tập và Bài tập — bảng luật `draw_rules` của đề và phiên bản, kho câu (`draw_line`), bộ câu của lượt làm trong `paper_order`, ưu tiên câu chưa gặp |
| [ADR-0042](adr/ADR-0042-Assessment-Question-Variants.md) | Approved (Owner 2026-12-16), Implemented 2026-12-16 (xoá nhóm có câu đã dùng bị chặn, Owner chốt): Câu tương đương — `variant_of_id` trên câu hỏi và ngữ liệu, `variant_slot` trên câu chụp của phiên bản; mỗi lượt Luyện tập, Bài tập chọn một câu mỗi vị trí, ưu tiên câu chưa gặp; Đề thi, Bài thi tổ hợp dùng câu gốc |
| [ADR-0043](adr/ADR-0043-Two-Login-Doors.md) | Approved (Owner 2026-12-16), Implemented 2026-12-16: hai cửa đăng nhập `/login` (học viên, giao diện website) và `/admin/login` (quản trị, giáo viên); một cơ chế xác thực, cửa nào cũng nhận mọi vai; bỏ `?experience=student` (link cũ chuyển 301 về `/login`); Guardrails Authentication Rule 1, Rule 2 đã sửa |
| [ADR-0044](adr/ADR-0044-User-Avatar.md) | Approved (Owner 2026-12-16), Implemented 2026-12-16: ảnh đại diện người dùng; một ảnh mỗi tài khoản, lưu bằng Media (`owner_type = avatar`, `usage_type = avatar_image`), không đổi schema; chỉ tải lên, riêng tư, ẩn khỏi Thư viện; đợt đầu hiện ở trang hồ sơ ba vai và nút tài khoản; bấm xem ảnh lớn |
| [ADR-0045](adr/ADR-0045-Tenant-Logo.md) | Approved (Owner 2026-12-24), Implemented 2026-12-24: logo của trung tâm; lưu bằng Media (`owner_type = customer`, `usage_type = image`), không đổi schema; quản trị tải lên ở trang Tổ chức; hiện ở website học viên, trang đăng nhập, khu quản trị và giáo viên; chưa có logo thì hiện tên trung tâm |
| [ADR-0046](adr/ADR-0046-Assessment-Question-Capture.md) | Approved (Owner 2026-12-29): Tạo đề từ ảnh chụp trên LF, PDF, DOCX: AI đọc thành câu chờ duyệt, người soạn nhận rồi mới vào ngân hàng và đề nháp; OpenAI là nhà cung cấp đầu tiên, đổi được sang Claude; Amendment 1.1 (2026-12-30): soạn câu mới từ trang sách, AI tạo câu tương tự |

---

## Quality Documents

Location:

```text
docs/quality/
```

| Document | Purpose |
| --- | --- |
| [quality/README.md](quality/README.md) | Quality area usage and boundaries |
| [quality/LF-Course-Framework-Selection-UX-Audit.md](quality/LF-Course-Framework-Selection-UX-Audit.md) | Rà soát UX chọn framework; giữ kết luận và giới hạn nghiệm thu lịch sử. |
| [quality/LF-Course-Framework-Reset-Change-Review.md](quality/LF-Course-Framework-Reset-Change-Review.md) | Review reset liên kết competency bản nháp; giữ giới hạn release signoff đã ghi. |
| [quality/LF-Media-Object-Filter-Review.md](quality/LF-Media-Object-Filter-Review.md) | Review bộ lọc nhiều đối tượng Media theo owner type. |
| [quality/LF-Learning-Framework-UI-Search-Regression-Audit.md](quality/LF-Learning-Framework-UI-Search-Regression-Audit.md) | Regression UI và tìm kiếm Learning Framework; giữ rủi ro đã ghi. |
| [quality/LF-Course-Framework-Detach-Regression-Audit.md](quality/LF-Course-Framework-Detach-Regression-Audit.md) | Audit tách framework bản nháp; giữ kết luận HIGH signoff lịch sử. |
| [quality/LF-Admin-Teacher-Layout-Adoption-Audit.md](quality/LF-Admin-Teacher-Layout-Adoption-Audit.md) | Admin/Teacher shell adoption, browser evidence và giới hạn nghiệm thu |
| [quality/LF-Regression-Audit.md](quality/LF-Regression-Audit.md) | Mandatory `LOW`/`MEDIUM`/`HIGH` audit for every Existing-Feature Change |
| [quality/LF-UI-Async-State-Engineering-Practice.md](quality/LF-UI-Async-State-Engineering-Practice.md) | Nguyên tắc làm giao diện có nhiều luồng bất đồng bộ (bất biến trước, test đối kháng, đột biến, đi thử từ menu, danh sách kiểm trước khi gửi review); rút từ 6 lượt review P3-A |
| [quality/LF-Media-Sharing-Proposal.md](quality/LF-Media-Sharing-Proposal.md) | Đề xuất chia sẻ Media trong tenant (phạm vi, quyền, thu hồi, bảng dữ liệu); chưa phải ADR |
| [quality/LF-List-Excel-Export-Proposal.md](quality/LF-List-Excel-Export-Proposal.md) | Đề xuất xuất Excel cho các danh sách Admin/Teacher theo ưu tiên P1–P3; P1 đã làm 2026-11-07 |
| [quality/LF-List-Excel-Export-P1-Regression-Audit.md](quality/LF-List-Excel-Export-P1-Regression-Audit.md) | Audit HIGH xuất Excel P1: query dùng chung với danh sách, lọc tenant, tối đa 5000 dòng, chưa ghi log người xuất; kèm chỉnh UI Kết quả và Thống kê |
| [quality/LF-LiveClass-Whiteboard-Proposal.md](quality/LF-LiveClass-Whiteboard-Proposal.md) | Đề xuất Bảng điện tử theo nghiệp vụ bảng AllVia: quyết định của Owner, bảng chức năng chuẩn nghiệm thu, điểm vướng và lộ trình (giai đoạn 3 AI hoãn); Owner duyệt 2026-11-07, thiết kế đã chuyển vào ADR-0002 |
| [quality/LF-LiveClass-Whiteboard-Architecture-Review.md](quality/LF-LiveClass-Whiteboard-Architecture-Review.md) | Architecture Review amendment Bảng điện tử (ADR-0002, LF-Core-LiveClass, LF-Media): Pass with changes, đã sửa; một người trình chiếu, tắt client event Reverb, lọc tài liệu theo `available_during_session`; Frozen 2026-11-07 |
| [quality/LF-LiveClass-Whiteboard-Media-Evaluation.md](quality/LF-LiveClass-Whiteboard-Media-Evaluation.md) | Đánh giá Media trên bảng điện tử so với AllVia: âm thanh và video đồng bộ, chế độ Ở lớp / Từ xa cho offline–online–hybrid, YouTube, Office sang PDF bằng LibreOffice, giao tệp từ S3; đợt 1–3 và video faststart xong 2026-11-08, đợt 4 (S3) hoãn đến sau production; kết quả thử Chrome và iPhone |
| [quality/LF-Assessment-Simple-Admin-Proposal.md](quality/LF-Assessment-Simple-Admin-Proposal.md) | Phân tích question_bank so với thiết kế Assessment của LF; đề xuất quản trị đơn giản, nguồn của ADR-0025 |
| [quality/LF-Assessment-Grader-Assignment-Architecture-Review.md](quality/LF-Assessment-Grader-Assignment-Architecture-Review.md) | Rà ADR-0027 và database docs phân công chấm, tệp bài tự luận trước migration; PASS, Owner duyệt 2026-11-07 |
| [quality/LF-Assessment-Rubric-Architecture-Review.md](quality/LF-Assessment-Rubric-Architecture-Review.md) | Rà ADR-0026 và database docs rubric trước migration; PASS, Owner duyệt 2026-11-06 |
| [quality/LF-Assessment-Rubric-Category-Architecture-Review.md](quality/LF-Assessment-Rubric-Category-Architecture-Review.md) | Rà ADR-0026 Amendment 1.1 (danh mục cho bộ tiêu chí chấm) và database docs trước migration; PASS, Owner duyệt 2026-12-06 |
| [quality/LF-Assessment-Dynamic-Quiz-Proposal.md](quality/LF-Assessment-Dynamic-Quiz-Proposal.md) | Đề động "ghép khi soạn": tham khảo question_bank, bảng kỹ năng × độ khó; nguồn của ADR-0025 Amendment 1.2; Owner duyệt |
| [quality/LF-Assessment-Quiz-Grader-Bulk-Proposal.md](quality/LF-Assessment-Quiz-Grader-Bulk-Proposal.md) | Giao chấm theo đề ở danh sách Đề / Bài tập, bỏ giao theo danh mục và từng bài; nguồn của ADR-0027 Amendment 1.2; Owner duyệt |
| [quality/LF-Assessment-Exam-Integrity-Proposal.md](quality/LF-Assessment-Exam-Integrity-Proposal.md) | Đề xuất ba quy tắc cho kỳ thi thật (đáp án Đề thi hiện sau giờ đóng, tự đăng ký một lần, sửa đáp án và chấm lại); Owner duyệt 2026-11-30, nguồn của ADR-0036 Amendment 1.7 và 1.8 (đã làm) |
| [quality/LF-Assessment-Grade-Scale-Proposal.md](quality/LF-Assessment-Grade-Scale-Proposal.md) | Đề xuất Xếp loại cho đề và Bài thi tổ hợp (Giỏi/Khá, bậc VSTEP, đầu vào); Owner duyệt 2026-12-10, nguồn của ADR-0036 Amendment 1.22 (đã làm) |
| [quality/LF-Assessment-Draw-Rules-Proposal.md](quality/LF-Assessment-Draw-Rules-Proposal.md) | Đề xuất Bốc câu mỗi lượt cho Luyện tập và Bài tập (mỗi lượt một bộ câu theo luật); Owner duyệt 2026-12-10, nguồn của ADR-0039 |
| [quality/LF-Assessment-Question-Variants-Proposal.md](quality/LF-Assessment-Question-Variants-Proposal.md) | Đề xuất Câu tương đương (giữ khung đề, mỗi lượt đổi câu cùng dạng ở từng vị trí) và AI tạo câu tương tự; Owner duyệt cả 6 điểm 2026-12-16; nhà cung cấp AI chưa chọn |
| [quality/LF-Assessment-Question-Variants-Architecture-Review.md](quality/LF-Assessment-Question-Variants-Architecture-Review.md) | Rà ADR-0042 (Câu tương đương) và database docs trước migration; thử DDL trên MariaDB 11.4; PASS sau khi sửa 4 điểm, 11 điểm bắt buộc khi triển khai; Owner duyệt 2026-12-16 |
| [quality/LF-Assessment-Question-Capture-Proposal.md](quality/LF-Assessment-Question-Capture-Proposal.md) | Đề xuất tạo đề từ ảnh chụp trên LF, PDF, DOCX: AI đọc thành câu chờ duyệt, người soạn nhận rồi mới vào ngân hàng và đề nháp; OpenAI là nhà cung cấp đầu tiên, đổi được sang Claude; nguồn của ADR-0046 |
| [quality/LF-Assessment-Question-Capture-Architecture-Review.md](quality/LF-Assessment-Question-Capture-Architecture-Review.md) | Tự rà kiến trúc ADR-0046 trước khi tạo migration (2026-12-29, Amendment 1.1 2026-12-30), không phải review độc lập |
| [quality/LF-Assessment-Shared-Bank-Proposal.md](quality/LF-Assessment-Shared-Bank-Proposal.md) | Đề xuất Ngân hàng chung của trung tâm: giáo viên dùng câu hỏi, ngữ liệu được đánh dấu Dùng chung; Owner duyệt 2026-12-10, nguồn của ADR-0040 |
| [quality/LF-Resource-Sharing-Proposal.md](quality/LF-Resource-Sharing-Proposal.md) | Đề xuất chia sẻ tài nguyên ba mức (Chỉ mình tôi / Người được chọn / Cả trung tâm) cho câu hỏi, ngữ liệu, tiêu chí chấm, đề, Media; Owner duyệt cả 6 điểm 2026-12-11, nguồn của ADR-0041 |
| [quality/LF-Assessment-Full-Excel-Import-Proposal.md](quality/LF-Assessment-Full-Excel-Import-Proposal.md) | Đề xuất Nhập Excel đủ dạng câu: Nối cặp, Sắp xếp, ngữ liệu, ảnh và âm thanh qua .zip; Owner duyệt 2026-12-10, nguồn của ADR-0036 Amendment 1.23 |
| [quality/LF-Assessment-Rubric-Proposal.md](quality/LF-Assessment-Rubric-Proposal.md) | Đề xuất Rubric (tiêu chí chấm) cho câu tự luận / nói: bảng, chụp khi xuất bản, quy đổi điểm; Owner duyệt, nguồn của ADR-0026 |
| [quality/LF-Assessment-Learner-Regression-Audit.md](quality/LF-Assessment-Learner-Regression-Audit.md) | Regression audit HIGH phía học viên module Kiểm tra (làm bài, ghi âm, kết quả, Media); PASS WITH DOCUMENTED RISKS |
| [quality/LF-LiveClass-Learning-Flow-Browser-QA.md](quality/LF-LiveClass-Learning-Flow-Browser-QA.md) | Bằng chứng thử trình duyệt hai vai luồng lớp học và khóa tự học; luồng đã có thì không thử lại, trừ khi sửa phần code đã ghi |
| [quality/LF-Documentation-Conflicts.md](quality/LF-Documentation-Conflicts.md) | Canonical classification, STOP rule and traceable register for verified documentation conflicts |
| [quality/LF-Course-Template-Version-Snapshot-Architecture-Review.md](quality/LF-Course-Template-Version-Snapshot-Architecture-Review.md) | Approved Course Template Version snapshot architecture review |
| [quality/LF-Course-Template-Version-Duplicate-to-Draft-Architecture-Review.md](quality/LF-Course-Template-Version-Duplicate-to-Draft-Architecture-Review.md) | Approved Course Template Version duplicate-to-draft architecture review |
| [quality/LF-Course-Template-Ordering-Architecture-Review.md](quality/LF-Course-Template-Ordering-Architecture-Review.md) | Approved and frozen Course Template tenant/category ordering review |
| [quality/LF-Course-Template-Activity-Estimated-Duration-Architecture-Review.md](quality/LF-Course-Template-Activity-Estimated-Duration-Architecture-Review.md) | Approved Course Template Activity estimated duration architecture review |
| [quality/LF-Course-Template-Lesson-Role-Architecture-Review.md](quality/LF-Course-Template-Lesson-Role-Architecture-Review.md) | Approved Course Template Lesson role architecture review |
| [quality/LF-Course-Template-Learning-Mapping-Intent-Architecture-Review.md](quality/LF-Course-Template-Learning-Mapping-Intent-Architecture-Review.md) | Course Template Learning Mapping Intent contract review; PASS with Owner approval pending |
| [quality/LF-Media-Processing-Substrate-Architecture-Review.md](quality/LF-Media-Processing-Substrate-Architecture-Review.md) | Media Processing substrate review; PII/external-processing amendment v1.15 Approved with documented implementation risks |
| [quality/AI-Packet-Reassessment-2026-09-26.md](quality/AI-Packet-Reassessment-2026-09-26.md) | Báo cáo rà soát packet AI ngày 2026-09-26; kết luận lịch sử |
| [quality/LF-A0-Docling-Benchmark-Protocol.md](quality/LF-A0-Docling-Benchmark-Protocol.md) | Protocol benchmark OCR đã Archived |
| [quality/LF-A0-Docling-Closure-Evidence.md](quality/LF-A0-Docling-Closure-Evidence.md) | Only surviving copy of the A0 run behind the closure decision; exploratory evidence, not a verdict |
| [quality/LF-Implicit-Timestamp-OnUpdate-Audit.md](quality/LF-Implicit-Timestamp-OnUpdate-Audit.md) | Backlog 15 cột `TIMESTAMP NOT NULL` không default trong database docs; bẫy implicit `ON UPDATE` phụ thuộc `explicit_defaults_for_timestamp` nên schema phân kỳ giữa CI và deployment |
| [quality/LF-AI-Knowledge-Source-Role-Alignment-Review.md](quality/LF-AI-Knowledge-Source-Role-Alignment-Review.md) | Architecture Review độc lập K3 (2026-09-28): lượt 1 APPROVE WITH CHANGES (K3-R1..R6); lượt 2 gate Architecture Review PASS, Owner duyệt ADR-0006 v1.0.6 và Database Docs; lượt 3 REJECT (K3-R8 parser), lượt 4 **APPROVE**; migration đã apply dev 2026-09-29, DOC-CONFLICT-0040 RESOLVED |
| [quality/LF-AI-Knowledge-Source-Role-Alignment-Reviewer-Brief.md](quality/LF-AI-Knowledge-Source-Role-Alignment-Reviewer-Brief.md) | Brief K3: Architecture Review trước migration (lượt 1–2) và migration review (lượt 3): căn vocabulary `source_role` của `ai_knowledge_chunks` theo 15 role Media (DOC-CONFLICT-0040), kèm phạm vi phụ `part_index` frame và `database_write_failed` |
| [quality/LF-AI-Authoring-Review-UI-Design-Review.md](quality/LF-AI-Authoring-Review-UI-Design-Review.md) | Review độc lập thiết kế UI Phần 3 (2026-09-29): lượt 1 **APPROVE WITH CHANGES** (4 HIGH, 4 MEDIUM); lượt 2 đóng 6 finding; **lượt 3 APPROVE v0.4, không còn finding mở**; Owner xác nhận bổ sung 2026-09-29 nên P3-A được phép bắt đầu |
| [quality/LF-AI-Authoring-Review-UI-Design-Reviewer-Brief.md](quality/LF-AI-Authoring-Review-UI-Design-Reviewer-Brief.md) | Brief review độc lập thiết kế UI Phần 3 (duyệt đề xuất AI trên Hoạt động của Khoá học mẫu): 12 câu hỏi, các khẳng định về code cần tự kiểm, D1–D8 |
| [quality/LF-AI-Authoring-Review-UI-P3A-Review.md](quality/LF-AI-Authoring-Review-UI-P3A-Review.md) | Báo cáo review độc lập implementation P3-A: REJECT, 5 HIGH + 6 MEDIUM (thu hồi quyền, phản hồi muộn, retry bản nháp, lệnh dữ liệu mẫu) |
| [quality/LF-AI-Authoring-Review-UI-P3A-Review-Round2.md](quality/LF-AI-Authoring-Review-UI-P3A-Review-Round2.md) | Báo cáo review độc lập implementation P3-A lượt 2: REJECT, 2 HIGH + 2 MEDIUM mới (ghi chú bulk sau thu hồi, đua lưu A→B, thông báo, đột biến) |
| [quality/LF-AI-Authoring-Review-UI-P3A-Review-Round3.md](quality/LF-AI-Authoring-Review-UI-P3A-Review-Round3.md) | Báo cáo review độc lập implementation P3-A lượt 3: REJECT, 1 HIGH mới (bulk đọc lại xoá bản nháp), N4 còn một phần |
| [quality/LF-AI-Authoring-Review-UI-P3A-Review-Round4.md](quality/LF-AI-Authoring-Review-UI-P3A-Review-Round4.md) | Báo cáo review độc lập implementation P3-A lượt 4: REJECT, 1 HIGH mới (Thử lại danh sách xoá bản nháp), N4 một phần |
| [quality/LF-AI-Authoring-Review-UI-P3A-Review-Round5.md](quality/LF-AI-Authoring-Review-UI-P3A-Review-Round5.md) | Báo cáo review độc lập implementation P3-A lượt 5: REJECT, 1 HIGH mới (ghi chú chưa gửi ngoài bảo vệ draft), S2 và N4 MEDIUM |
| [quality/LF-AI-Authoring-Review-UI-P3A-Review-Round6.md](quality/LF-AI-Authoring-Review-UI-P3A-Review-Round6.md) | Báo cáo review độc lập implementation P3-A lượt 6: APPROVE WITH CHANGES, 0 HIGH; F1 MEDIUM (lựa chọn tạo yêu cầu khi rời trang), F2 LOW (neo D11) |
| [quality/LF-AI-Authoring-Review-UI-P3A-Reviewer-Brief.md](quality/LF-AI-Authoring-Review-UI-P3A-Reviewer-Brief.md) | Brief review độc lập implementation P3-A (mục Đề xuất AI trên Hoạt động): 12 câu hỏi, khẳng định cần tự kiểm, snapshot, ràng buộc an toàn |
| [quality/LF-AI-Part-2-Closure-Review.md](quality/LF-AI-Part-2-Closure-Review.md) | Final independent closure review Phần 2: lượt 1 **CHANGES REQUIRED** (C1–C4); lượt 2 C1/C3/C4 CLOSED, C2 PARTIALLY CLOSED; lượt 3 **BLOCKED** vì reviewer mất tư cách độc lập; §12 (reviewer K3) C2 còn lỗ ở root `ai.safety`; **§13 round 4: C2 CLOSED, toàn Phần 2 PASS WITH DOCUMENTED RISKS (2026-09-29) — Phần 2 đóng** |
| [quality/LF-AI-Part-2-Closure-Reviewer-Brief.md](quality/LF-AI-Part-2-Closure-Reviewer-Brief.md) | Brief final independent closure review Phần 2 (bước 0–7): 10 điều kiện đóng của lộ trình, trọng tâm Bước 4–7 (trước đây qua Owner waiver), xoá Media xuyên suốt, mutation; có thể tách hai lane |
| [quality/LF-AI-Provider-Execution-Gate-Implementation-Review.md](quality/LF-AI-Provider-Execution-Gate-Implementation-Review.md) | Bước 4 Governance/Model Run: gate năm bước, fail-closed khi thiếu authority; ba mục Owner Decision về usage reservation, SaaS authority chưa migrate và `prompt_hash` của attempt bị chặn |
| [quality/LF-AI-Authoring-Proposal-Implementation-Review.md](quality/LF-AI-Authoring-Proposal-Implementation-Review.md) | Bước 7: hồ sơ triển khai schema/backend/HTTP, quyết định đã duyệt, đóng finding và giới hạn kiểm chứng; Owner nghiệm thu backend + HTTP 2026-09-17, miễn trừ review độc lập (không phải PASS); UI riêng |
| [quality/LF-AI-Knowledge-Backbone-Implementation-Record.md](quality/LF-AI-Knowledge-Backbone-Implementation-Record.md) | Xương sống Knowledge 2026-09-26: 7 test Media lỗi thời được sửa theo amendment VAD, đồng bộ Media → Knowledge (đóng F1 của báo cáo đánh giá lại), reading_order, đồng bộ tài liệu, remediation ba lượt review độc lập (PASS WITH DOCUMENTED RISKS); **Owner chốt đóng Source/Chunk 2026-09-26** với rủi ro đã ghi; schema có trên `learnforge_db` dev local (xác minh 2026-09-27, drift sạch) |
| [quality/LF-AI-Knowledge-Backbone-Independent-Review.md](quality/LF-AI-Knowledge-Backbone-Independent-Review.md) | Review độc lập xương sống Knowledge 2026-09-26, ba lượt: **PASS WITH DOCUMENTED RISKS** ở lượt 3 — F1–F6 CLOSED; F7 LOW (coverage dataset) đã xử lý sau lượt 3; rủi ro vận hành còn ghi: quét xoá chưa giới hạn bộ nhớ, mất cache kéo dài vòng quét, backoff, after-commit của event |
| [quality/LF-AI-Knowledge-Backbone-Reviewer-Brief.md](quality/LF-AI-Knowledge-Backbone-Reviewer-Brief.md) | Brief review độc lập xương sống Knowledge: reviewer không phải implementer, chỉ đọc, MariaDB 11.4 tạm, câu hỏi A–G và điều kiện đóng Source/Chunk |
| [quality/LF-AI-Migrations-Pre-Apply-Review.md](quality/LF-AI-Migrations-Pre-Apply-Review.md) | Review độc lập bốn migration AI trước apply, hai lượt: từng file APPLY-READY WITH DOCUMENTED RISKS; lượt 2 đóng H2/R1/L1 sau gia cố M4; toàn bộ apply **BLOCKED** — còn B1 (Foundation batch 27 cũ), H1 (engine 10.4.21 dưới floor), rehearsal trên dump; DEFINER của trigger phải tồn tại và giữ quyền sau deploy |
| [quality/LF-AI-Migrations-Pre-Apply-Reviewer-Brief.md](quality/LF-AI-Migrations-Pre-Apply-Reviewer-Brief.md) | Brief review độc lập bốn migration AI trước apply `learnforge_db` (Owner phương án a, 2026-09-26): re-review Foundation sau code review FAIL, ba migration dưới miễn trừ, engine 10.4.21 dưới floor, rehearsal trên dump; v1.3 ghi trạng thái thật 2026-09-27: cả bốn migration đã có trên `learnforge_db` dev local, drift sạch, không pending |
| [quality/LF-AI-Embedding-Qdrant-Implementation-Review.md](quality/LF-AI-Embedding-Qdrant-Implementation-Review.md) | Bước 5 backend Implemented: generation giữ lịch sử, audit truy hồi và delete barrier; MariaDB 11.4 + Qdrant 1.11.5 local đã kiểm chứng; deployment và provider activation riêng |
| [quality/LF-AI-Embedding-Qdrant-Architecture-Review.md](quality/LF-AI-Embedding-Qdrant-Architecture-Review.md) | Review độc lập snapshot `b5da390`: findings và bằng chứng tại snapshot; không phải verdict cho các bản vá P1/P2 sau đó |
| [quality/LF-AI-Embedding-Qdrant-Reviewer-Brief.md](quality/LF-AI-Embedding-Qdrant-Reviewer-Brief.md) | Brief giao reviewer độc lập kiểm Bước 5 Embedding/Qdrant: điều kiện `Architecture Review passed` cho migration `generation` chưa đạt và chưa được miễn trừ, 13 câu hỏi bắt buộc, lệnh kiểm trên MariaDB 11.4 và Qdrant thật dùng một lần |
| [quality/LF-AI-Vision-Interpretation-Implementation-Review.md](quality/LF-AI-Vision-Interpretation-Implementation-Review.md) | Bước 6 Vision Interpretation, packet schema: migration `ai_vision_interpretations` dưới Owner waiver, kiểm trên MariaDB 11.4.12 và 10.4.21, hai lỗi bắt tại Gate Migration (slot không đơn ánh, CHECK bbox UNKNOWN); service backend, nối xoá Media qua `MediaFileDeleted` + đối soát; Owner chốt nghiệm thu backend 2026-09-14 (không phải review PASS) |
| [quality/LF-SaaS-Commercial-Usage-Packet-Reviewer-Brief.md](quality/LF-SaaS-Commercial-Usage-Packet-Reviewer-Brief.md) | Brief giao reviewer độc lập kiểm packet bốn bảng SaaS Commercial/Usage để mở chặn migration: phạm vi, ràng buộc độc lập, 11 câu hỏi bắt buộc, lệnh kiểm chứng trên MariaDB 11.4 và những gì không được tính là PASS |
| [quality/LF-AI-Foundation-Media-Consumer-Database-Architecture-Review.md](quality/LF-AI-Foundation-Media-Consumer-Database-Architecture-Review.md) | AI Foundation Media-consumer Round 2 remediation packet; independent re-review pending, migration not yet authorized; includes [Vision Interpretation table contract](database/ai/ai_vision_interpretations.md) |
| [quality/LF-Audio-Processing-Final-Code-Review.md](quality/LF-Audio-Processing-Final-Code-Review.md) | Audio Phase 1 implementation closed; local Faster Whisper E2E PASS; production not approved |
| [quality/LF-Video-Transcript-Caption-Final-Code-Review.md](quality/LF-Video-Transcript-Caption-Final-Code-Review.md) | Video transcript/caption Phase 1 implementation closed; local FFmpeg/Faster Whisper/VTT E2E PASS; production not approved |
| [quality/LF-Document-Processing-Final-Code-Review.md](quality/LF-Document-Processing-Final-Code-Review.md) | Document local code review, real OCR/Docling E2E; CHANGES_REQUIRED, không phải production approval |
| [quality/LF-Media-Read-Contract-Architecture-Review.md](quality/LF-Media-Read-Contract-Architecture-Review.md) | Media Read A–H self-assessment packet; independent review pending |
| [quality/LF-Media-Structured-Extraction-Architecture-Review.md](quality/LF-Media-Structured-Extraction-Architecture-Review.md) | Round 3 của region/table/cell + job identity/read selector; Gate M PASS và schema đã apply, Runtime Gate R vẫn NO |
| [quality/LF-Course-Lesson-Multiple-Prerequisites-Architecture-Review.md](quality/LF-Course-Lesson-Multiple-Prerequisites-Architecture-Review.md) | Approved Course Lesson multiple-prerequisite architecture review |
| [quality/LF-Cohort-Content-Order-Architecture-Review.md](quality/LF-Cohort-Content-Order-Architecture-Review.md) | Rà soát ADR-0023 và hai bảng thứ tự của lớp; Pass with changes, đã Freeze |
| [quality/LF-Cohort-Owned-Content-Architecture-Review.md](quality/LF-Cohort-Owned-Content-Architecture-Review.md) | Rà soát ADR-0024, đã rút; không cần sửa Guardrails. |
| [quality/LF-Version-Activity-Media-Snapshot-Architecture-Review.md](quality/LF-Version-Activity-Media-Snapshot-Architecture-Review.md) | Approved Version Activity media snapshot architecture review |
| [quality/LF-Course-Product-Architecture-Review.md](quality/LF-Course-Product-Architecture-Review.md) | Approved Course Product CRUD architecture review |
| [quality/LF-Course-Product-Integrated-Architecture-Review.md](quality/LF-Course-Product-Integrated-Architecture-Review.md) | Approved and frozen integrated Product v2 phase-one review |
| [quality/LF-Course-Product-Items-Architecture-Review.md](quality/LF-Course-Product-Items-Architecture-Review.md) | Superseded by the integrated Product v2 phase-one review; retained for historical context |
| [quality/LF-Course-Product-Relations-Architecture-Review.md](quality/LF-Course-Product-Relations-Architecture-Review.md) | Approved Course Product Relations architecture review |
| [quality/LF-Course-Cohort-Architecture-Review.md](quality/LF-Course-Cohort-Architecture-Review.md) | Approved Cohort binding, lifecycle, membership and legacy migration review |
| [quality/LF-LiveClass-Cohort-Session-Architecture-Review.md](quality/LF-LiveClass-Cohort-Session-Architecture-Review.md) | Approved Cohort-centered Session, optional delivery resource and evidence boundary review |
| [quality/LF-LiveClass-Cohort-Schedule-Architecture-Review.md](quality/LF-LiveClass-Cohort-Schedule-Architecture-Review.md) | Approved and frozen recurring Cohort Schedule CRUD/Preview architecture review |
| [quality/LF-LiveClass-Schedule-Session-Origin-Architecture-Review.md](quality/LF-LiveClass-Schedule-Session-Origin-Architecture-Review.md) | Approved explicit atomic Schedule occurrence confirmation and immutable Session Origin review |
| [quality/LF-Enrollment-Lifecycle-Architecture-Review.md](quality/LF-Enrollment-Lifecycle-Architecture-Review.md) | Approved and frozen single and bulk Enrollment lifecycle transition review |
| [quality/LF-Bulk-Enrollment-Architecture-Review.md](quality/LF-Bulk-Enrollment-Architecture-Review.md) | Approved and frozen Admin Bulk Enrollment creation, re-enrollment and atomic-submission idempotency review |
| [quality/LF-Learning-Foundation-Database-Architecture-Review.md](quality/LF-Learning-Foundation-Database-Architecture-Review.md) | PASS Phase 3 Learning Database/Architecture Review; Foundation Freeze recorded and migration remains separately gated |
| [quality/LF-Learning-Foundation-Phase-4C-Trigger-Specification.md](quality/LF-Learning-Foundation-Phase-4C-Trigger-Specification.md) | Review draft for 24 Learning trigger bodies; implementation remains blocked pending exact SQL and approval |
| [quality/LF-Learning-Foundation-Phase-4C-Trigger-Static-Review.md](quality/LF-Learning-Foundation-Phase-4C-Trigger-Static-Review.md) | Engine rehearsal BLOCKED: candidate `JSON_TABLE` conflicts with the allowed MariaDB 10.5 floor; database cleanup PASS |
| [quality/LF-Learning-Foundation-Phase-4E-Teacher-Judgment-Design.md](quality/LF-Learning-Foundation-Phase-4E-Teacher-Judgment-Design.md) | Phase 4E Owner-approved direction; database review must cover four released Course parent-key prerequisites before any migration authorization |
| [quality/LF-Teacher-Judgment-Course-Scope-Amendment.md](quality/LF-Teacher-Judgment-Course-Scope-Amendment.md) | Owner-approved 2026-10-11 amendment: Teacher Judgment limited to the Framework Version mapped by the cohort's Course Version; mapped competencies listed first; automatic calculation paused |
| [quality/LF-Learning-Foundation-Phase-4E-Course-Parent-Key-Prerequisite-Review.md](quality/LF-Learning-Foundation-Phase-4E-Course-Parent-Key-Prerequisite-Review.md) | Migration source, contract update and isolated MariaDB rehearsal PASS; real database deployment and Teacher Judgment source remain gated |
| [quality/LF-Learning-Foundation-Phase-4E-Runtime-Independent-Code-Review.md](quality/LF-Learning-Foundation-Phase-4E-Runtime-Independent-Code-Review.md) | Gate 1 independent runtime/migration code review — **PASS** after four passes; Framework authoring Gate 2 closed 2026-08-23 by recorded MariaDB HTTP/service evidence and Owner attestation |
| [quality/LF-Learning-Gate-2-Independent-Review.md](quality/LF-Learning-Gate-2-Independent-Review.md) | Independent 0b re-validation — Learning Framework authoring Gate 2 **PASS**; one MEDIUM superseded-wording risk remains for Step 1 docs synchronization |
| [quality/LF-Schema-Drift-Trigger-Identity-Regression-Audit.md](quality/LF-Schema-Drift-Trigger-Identity-Regression-Audit.md) | PASS HIGH regression audit for opt-in trigger identity enforcement in schema drift |

---

# Governance Reading Order

1. [Architecture Principles](governance/LF-Architecture-Principles.md)
2. [Architecture Patterns](governance/LF-Architecture-Patterns.md)
3. [Architecture Guardrails](governance/LF-Architecture-Guardrails.md)
4. [Domain Map](governance/LF-Domain-Map.md)
5. [Data Flow](governance/LF-Data-Flow.md)
6. [Glossary](governance/LF-Glossary.md)
7. [Naming Convention](governance/LF-Naming-Convention.md)
8. [Architecture Roadmap](governance/LF-Architecture-Roadmap.md)
9. [Architecture Review Checklist](governance/LF-Architecture-Review-Checklist.md)
10. [Architecture Decision Records](adr/README.md)

The [Regression Audit](quality/LF-Regression-Audit.md) is a Quality document
required for every `Existing-Feature Change`; Final Audit Level is the highest
applicable `LOW`, `MEDIUM` or `HIGH`. Architecture review is additionally
required only when the change affects an architecture boundary.

---

# Documentation Source Priority

Documentation has different responsibilities.

Governance Documents define mandatory architectural constraints.

Approved ADRs define official architecture decisions.

Domain Documentation defines architecture, ownership, lifecycle and business rules.

Database Documentation defines physical schema, fields, indexes and constraints.

Development Standards define implementation conventions.

Existing Stable Implementation should be reused unless documentation explicitly requires a change.

---

Priority applies only when documents describe different aspects of the system.

If two documents define the same concern differently (for example Domain Documentation and Database Documentation), AI Agents must:

STOP.

Report the conflict.

Do not choose one automatically.

Do not continue implementation until the documentation has been clarified.

---

Documentation Priority

1. Governance Documents
2. Approved ADRs
3. Domain Documentation
4. Database Documentation
5. Development Standards
6. Existing Stable Implementation

---

# Mandatory Documentation Routing Guide

Load only the documents required for the current task.

---

## Before Writing Code

Before implementation, AI Agents must complete the following steps.

1. Read the required documents.

2. Inspect the current implementation.

3. Reuse existing architecture.

4. Verify that no documentation conflicts exist.

5. Only then begin implementation.

If any conflict is found:

STOP.

Report the conflict.

Do not implement code until the conflict has been resolved.

---

## Governance / Safety Check

Read:

* governance/LF-Architecture-Principles.md
* governance/LF-Architecture-Patterns.md
* governance/LF-Architecture-Guardrails.md
* governance/LF-Domain-Map.md
* governance/LF-Data-Flow.md
* governance/LF-Glossary.md
* governance/LF-Naming-Convention.md
* governance/LF-Architecture-Roadmap.md
* governance/LF-Architecture-Review-Checklist.md
* relevant ADR in `adr/`
* quality/LF-Regression-Audit.md

Use when:

* major refactor
* auth changes
* tenant changes
* role/permission changes
* route/middleware changes
* navigation/UI changes
* i18n changes
* before large commits

---

## Database Design / Schema Changes

Read:

* LF-OS.md
* LF-Data-Modeling.md
* LF-Development-Standards.md
* prompts/LF-Implementation-Rules.md
* relevant domain document

Use when:

* creating new tables
* changing table structure
* adding fields
* designing relationships
* creating or modifying migrations

---

## Code Implementation

Read:

* LF-Development-Standards.md
* LF-OS.md
* prompts/LF-Implementation-Rules.md
* relevant domain document
* relevant tech document if needed

Use when:

* writing Laravel code
* writing Blade or AlpineJS code
* changing routes
* changing controllers
* changing middleware
* writing tests
* modifying existing implementation

---

## Existing-Feature Change

Read:

* LF-Development-Standards.md
* quality/LF-Regression-Audit.md
* relevant domain/ADR/database documentation
* governance/LF-Architecture-Review-Checklist.md when an architecture boundary
  is affected

Use automatically when:

* modifying, fixing, extending or upgrading an existing form, flow, module or
  business behavior
* changing existing validation, query/filter, lifecycle, role/access,
  route/middleware, data structure or integration

---

## Authentication

Read:

* LF-OS.md
* core/LF-Core-Auth.md
* core/LF-Core-User.md
* tech/LF-Tech-Architecture.md

---

## User Management

Read:

* core/LF-Core-User.md
* core/LF-Core-Auth.md
* saas/LF-SaaS-Tenant.md

---

## Course Management

Read:

* LF-Core-Overview.md
* core/LF-Core-Course.md
* core/LF-Core-User.md

---

## Assessment Engine

Read:

* LF-Core-Overview.md
* core/LF-Core-Assessment.md
* adr/ADR-0003-Assessment-Foundation.md
* adr/ADR-0025-Assessment-Simple-Administration.md (Approved; thay một phần ADR-0003)
* adr/ADR-0036-Assessment-Universal-Platform.md (Approved 2026-11-27; hướng mở rộng module và lộ trình đợt 0–5, sửa một phần ADR-0025; đợt 0–5 xong 2026-11-27: gom luật dạng câu, nội dung có định dạng và công thức, nhiều ảnh, dạng câu mới và điểm từng phần, bộ khung, ba chế độ, mẫu đề, nhân bản đề, giới hạn khi làm bài, Lượt giao, Bài thi tổ hợp)
* adr/ADR-0037-Notifications.md (Approved, Implemented 2026-11-28; thông báo trong web và nhắc Lượt giao, đợt 3C-2)
* adr/ADR-0038-Assessment-Speaking-Interview-Stage.md (Approved, Implemented 2026-11-28; chặng Nói theo lịch hẹn của Bài thi tổ hợp, đợt 3D-3)
* adr/ADR-0039-Assessment-Draw-Rules.md (Approved 2026-12-10; Bốc câu mỗi lượt)
* adr/ADR-0040-Assessment-Shared-Bank.md (Approved 2026-12-10; Ngân hàng chung của trung tâm)
* quality/LF-Assessment-Learner-Regression-Audit.md (audit phía học viên)
* quality/LF-Assessment-Exam-Integrity-Proposal.md (Approved 2026-11-30; nguồn của ADR-0036 Amendment 1.7, 1.8)
* quality/LF-Assessment-Grade-Scale-Proposal.md (Approved 2026-12-10; nguồn của ADR-0036 Amendment 1.22)
* quality/LF-Assessment-Draw-Rules-Proposal.md (Approved 2026-12-10; nguồn của ADR-0039)
* quality/LF-Assessment-Question-Variants-Proposal.md (Approved 2026-12-16; Câu tương đương và AI tạo câu tương tự)
* adr/ADR-0042-Assessment-Question-Variants.md (Approved 2026-12-16, Implemented; Câu tương đương)
* quality/LF-Assessment-Question-Variants-Architecture-Review.md (Approved 2026-12-16; rà ADR-0042 trước migration)
* quality/LF-Assessment-Question-Capture-Proposal.md (nguồn của ADR-0046; tạo đề từ ảnh, PDF, DOCX)
* adr/ADR-0046-Assessment-Question-Capture.md (Approved 2026-12-29)
* quality/LF-Assessment-Question-Capture-Architecture-Review.md (tự rà trước migration)
* quality/LF-Assessment-Shared-Bank-Proposal.md (Approved 2026-12-10; nguồn của ADR-0040)
* adr/ADR-0041-Resource-Sharing-Levels.md (Approved 2026-12-11; chia sẻ tài nguyên ba mức)
* quality/LF-Resource-Sharing-Proposal.md (Approved 2026-12-11; nguồn của ADR-0041)
* quality/LF-Assessment-Full-Excel-Import-Proposal.md (Approved 2026-12-10; nguồn của ADR-0036 Amendment 1.23)
* database/assessment/README.md
* core/LF-Core-Course.md
* platform/LF-Track.md
* platform/LF-AI.md

---

## Live Class

Read:

* core/LF-Core-LiveClass.md
* platform/LF-Media.md
* platform/LF-Track.md

---

## Media Processing

Read:

* adr/ADR-0018-Media-PII-And-External-Processing-Boundary.md
* adr/ADR-0019-Media-Structured-Extraction-Boundary.md
* adr/ADR-0020-AI-Vision-Interpretation-Boundary.md
* platform/LF-Media.md
* platform/LF-Media-Processing-Contract.md
* platform/LF-Media-Read-Contract.md
* database/media/media_video_frame_texts.md
* tech/LF-Tech-AWS.md

---

## Learning Analytics

Read:

* platform/LF-Track.md
* platform/LF-AI.md

---

## AI Features

Read:

* platform/LF-AI.md
* platform/LF-Track.md
* platform/LF-Media.md

---

## Multi-Tenant SaaS

Read:

* LF-SaaS-Overview.md
* saas/LF-SaaS-Tenant.md
* saas/LF-SaaS-Commercial.md
* saas/LF-SaaS-Usage.md
* saas/LF-SaaS-Billing.md
* tech/LF-Tech-Architecture.md

---

## Infrastructure

Read:

* tech/LF-Tech-Stack.md
* tech/LF-Tech-Architecture.md
* tech/LF-Tech-AWS.md
* tech/LF-Tech-Runtime-Requirements.md — cài đặt và vận hành khi triển khai

---

## Frontend

Nếu Owner nói “áp dụng UI KIT”, đọc thêm `tech/LF-Admin-UI-Kit-Shared-CSS.md`; chỉ áp dụng cho form được chỉ định.

Nếu Owner yêu cầu thiết kế tĩnh mới, hoặc nói “áp dụng thiết kế `<ten>-design`
cho `<chức năng>`”, đọc mục “Static Design” trong `tech/LF-Tech-CSS.md`.

Read:

* tech/LF-Tech-CSS.md
* business/LF-Navigation.md

Create/Edit form design, List/Index design hoặc user nói “Áp dụng thiết kế
tiêu chuẩn”/“Áp dụng chuẩn danh sách”:

1. Đọc `tech/LF-Admin-Form-Design-Standard.md`.
2. Inspect target module và current reference implementation.
3. Đọc `tech/LF-Tech-CSS.md` trước khi thay đổi CSS.

---

# Feature-Based Documentation Routing

Bảng ở phần này định tuyến theo **chức năng thực tế** (feature) của LearnForge,
khác với "Documentation Structure" (định tuyến theo thư mục) và "Mandatory
Documentation Routing Guide" (định tuyến theo loại tác vụ chung) ở trên. Dùng
phần này khi biết trước mình đang làm việc với một chức năng cụ thể (ví dụ
Cohort, Schedule, Bulk Enrollment) và cần xác định ngay bộ tài liệu bắt buộc.

Kiểm kê chức năng dựa trên bằng chứng thực tế trong `docs/` (dùng trường
`Document Path` để xác minh vị trí file) và trong source code (routes,
controllers, services, migrations) tại thời điểm cập nhật bảng này. Chức năng
không có bằng chứng tài liệu hoặc implementation không được đưa vào bảng.

## Cách dùng bảng

1. Bắt đầu từ hàng tương ứng với chức năng cần xử lý.
2. Đọc [Architecture Guardrails](governance/LF-Architecture-Guardrails.md)
   trước — Guardrails áp dụng cho **mọi** chức năng bên dưới và có độ ưu tiên
   cao hơn mọi tài liệu tính năng, nên không lặp lại ở từng hàng.
3. Đọc ADR bắt buộc (nếu có) để xác định architecture decision.
4. Đọc Domain policy để xác định nghiệp vụ, ownership, lifecycle và invariant.
5. Đọc Database documents để xác định schema và constraint.
6. Đọc Quality/Architecture Review để biết rủi ro và blocker đã ghi nhận.
7. Đối chiếu với source code, migration và test hiện tại — cột "Trạng thái
   implementation" trong bảng chỉ là quan sát tại thời điểm viết, không thay
   thế việc tự kiểm tra.
8. Nếu tài liệu mâu thuẫn hoặc không bao phủ yêu cầu, dừng phần bị ảnh hưởng
   và không tự giả định (xem [Rule 2 — Never Guess](#mandatory-ai-agent-rules)
   ở đầu tài liệu này).

`Policy Status` (Approved/Frozen/Draft) mô tả trạng thái **tài liệu chính
sách**, không phải trạng thái implementation. Một domain "Foundation Approved
and Frozen" có thể chưa có migration hoặc controller nào — cột "Trạng thái
implementation" ghi rõ quan sát này riêng, dựa trên sự tồn tại của migration/
controller/service tại thời điểm audit; đây không phải nguồn xác nhận chính
thức, agent vẫn phải tự kiểm tra source code hiện tại trước khi đổi hành vi.

---

## 1. Course Authoring & Publishing

| Chức năng | Domain/Ownership | ADR bắt buộc | Domain policy | Database/schema | Quality/Review | Tài liệu điều kiện | Trình tự đọc |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Category | Course | [ADR-0001](adr/ADR-0001-Course-Foundation.md) (Course Foundation nói chung; không có ADR riêng cho Category) | [LF-Core-Course.md#category](core/LF-Core-Course.md#category) | [core_course_categories.md](database/course/core_course_categories.md) | Chưa có review chuyên biệt | governance/LF-Naming-Convention.md khi thêm field/API mới | Guardrails → ADR-0001 → LF-Core-Course.md#category → core_course_categories.md |
| Course Template Authoring (Template, Section, Lesson, Activity) | Course | [ADR-0001](adr/ADR-0001-Course-Foundation.md) | [LF-Core-Course.md#working-course-definition](core/LF-Core-Course.md#working-course-definition), [#course-authoring-tree-ui](core/LF-Core-Course.md#course-authoring-tree-ui) | [core_course_templates.md](database/course/core_course_templates.md), [core_course_template_sections.md](database/course/core_course_template_sections.md), [core_course_template_lessons.md](database/course/core_course_template_lessons.md), [core_course_template_activities.md](database/course/core_course_template_activities.md) | Chưa có review chuyên biệt cho CRUD cơ bản (xem hàng "Course Template Field Enhancements" cho các review theo field) | prompts/LF-Implementation-Rules.md | Guardrails → ADR-0001 → LF-Core-Course.md#working-course-definition → database docs |
| Template Teacher Assignment | Course | Không có ADR chuyên biệt được xác định | LF-Core-Course.md (không có mục riêng — suy ra từ `## Course Authoring Tree UI`); **Chưa xác định** vị trí chính sách chuyên biệt | [core_course_template_teachers.md](database/course/core_course_template_teachers.md) | Chưa có review chuyên biệt | — | Guardrails → core_course_template_teachers.md → đối chiếu `CourseTemplateTeacherController` |
| Course Template Field Enhancements (Ordering, Activity Estimated Duration, Lesson Role) | Course | Không có ADR chuyên biệt được xác định | [LF-Core-Course.md#course-authoring-tree-ui](core/LF-Core-Course.md#course-authoring-tree-ui) | core_course_template_sections.md, core_course_template_activities.md, core_course_template_lessons.md | [Ordering Review](quality/LF-Course-Template-Ordering-Architecture-Review.md) (Approved and frozen), [Activity Estimated Duration Review](quality/LF-Course-Template-Activity-Estimated-Duration-Architecture-Review.md) (Approved), [Lesson Role Review](quality/LF-Course-Template-Lesson-Role-Architecture-Review.md) (Approved) | — | Guardrails → review tương ứng → database doc tương ứng |
| Course Lesson Multiple Prerequisites | Course | [ADR-0015](adr/ADR-0015-Course-Lesson-Multiple-Prerequisites.md) (Approved) | [LF-Core-Course.md](core/LF-Core-Course.md) — mục "Rule 5 Amendment — Multiple Lesson Prerequisites" (heading chứa dấu `—` nên không dùng anchor, đọc trực tiếp trong file) | [core_course_template_lesson_prerequisites.md](database/course/core_course_template_lesson_prerequisites.md), [core_course_template_version_lesson_prerequisites.md](database/course/core_course_template_version_lesson_prerequisites.md) | [Prerequisites Review](quality/LF-Course-Lesson-Multiple-Prerequisites-Architecture-Review.md) (Approved — Post-Implementation Verified) | governance/LF-Architecture-Review-Checklist.md | Guardrails → ADR-0015 → LF-Core-Course.md (Rule 5 Amendment) → database docs → Prerequisites Review |
| Course Publishing & Template Version Snapshot (bao gồm Information/Content Readiness gate) | Course | [ADR-0012](adr/ADR-0012-Course-Template-Published-Version-Snapshot.md) (Approved) | [LF-Core-Course.md#published-course-snapshot](core/LF-Core-Course.md#published-course-snapshot) (mục "Published Course Snapshot"; các gate "Course Template Publish — Information/Content Readiness" nằm ngay sau, đọc trực tiếp trong file do heading chứa dấu `—` không đảm bảo anchor) | [core_course_template_versions.md](database/course/core_course_template_versions.md), core_course_template_version_sections.md, core_course_template_version_lessons.md, core_course_template_version_activities.md | [Version Snapshot Review](quality/LF-Course-Template-Version-Snapshot-Architecture-Review.md) (Approved Review) | governance/LF-Architecture-Review-Checklist.md (thay đổi published snapshot boundary) | Guardrails → ADR-0012 → LF-Core-Course.md (Published Snapshot) → database docs → Version Snapshot Review |
| Duplicate Published Version to Draft | Course | [ADR-0013](adr/ADR-0013-Course-Template-Version-Duplicate-to-Draft.md) (Approved) | [LF-Core-Course.md#duplicate-published-version-to-draft](core/LF-Core-Course.md#duplicate-published-version-to-draft) | core_course_templates.md (draft target), core_course_template_versions.md (source) | [Duplicate-to-Draft Review](quality/LF-Course-Template-Version-Duplicate-to-Draft-Architecture-Review.md) (Approved Review) | — | Guardrails → ADR-0013 → LF-Core-Course.md (Duplicate Published Version To Draft) → Duplicate-to-Draft Review |
| Course Media Usage (Version Activity Media Binding) | Course × Media | [ADR-0004](adr/ADR-0004-Media-Foundation.md) (Media Foundation), [ADR-0012](adr/ADR-0012-Course-Template-Published-Version-Snapshot.md) (Media Usage Contract) | [LF-Core-Course.md#media-and-assessment](core/LF-Core-Course.md#media-and-assessment), [platform/LF-Media.md](platform/LF-Media.md) | [media_file_usages.md](database/media/media_file_usages.md) | [Version Activity Media Snapshot Review](quality/LF-Version-Activity-Media-Snapshot-Architecture-Review.md) (Approved Review) | — | Guardrails → ADR-0004 → ADR-0012 (Media Usage Contract) → media_file_usages.md → Media Snapshot Review |
| Assessment/Quiz Binding (phía Course) | Course × Assessment | [ADR-0003](adr/ADR-0003-Assessment-Foundation.md) (Approved) | [LF-Core-Course.md#media-and-assessment](core/LF-Core-Course.md#media-and-assessment), [core/LF-Core-Assessment.md](core/LF-Core-Assessment.md) | [database/assessment/README.md](database/assessment/README.md) — đã triển khai theo [ADR-0032](adr/ADR-0032-Course-Quiz-Activity.md) (Implemented): xuất bản khoá chốt phiên bản đề, lượt làm theo Enrollment | Chưa có review chuyên biệt | — | Guardrails → ADR-0003 → ADR-0032 → LF-Core-Assessment.md#course-integration → database/assessment/README.md |
| Assessment Module (Kiểm tra: câu hỏi, ngữ liệu, đề, phiên bản, ghi danh, làm bài, chấm) | Assessment | [ADR-0025](adr/ADR-0025-Assessment-Simple-Administration.md) (Approved), [ADR-0026](adr/ADR-0026-Assessment-Rubric.md) (Approved, rubric), [ADR-0027](adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md) (Approved, phân công chấm, tệp bài tự luận), [ADR-0003](adr/ADR-0003-Assessment-Foundation.md) | [core/LF-Core-Assessment.md](core/LF-Core-Assessment.md) | [database/assessment/README.md](database/assessment/README.md) — đã có migration (`2026_11_06_*` đến `2026_11_28_*`), service, route và giao diện | [quality/LF-Assessment-Simple-Admin-Proposal.md](quality/LF-Assessment-Simple-Admin-Proposal.md), [quality/LF-Assessment-Rubric-Proposal.md](quality/LF-Assessment-Rubric-Proposal.md) (Review), [quality/LF-Assessment-Dynamic-Quiz-Proposal.md](quality/LF-Assessment-Dynamic-Quiz-Proposal.md) (đề động), [quality/LF-Assessment-Quiz-Grader-Bulk-Proposal.md](quality/LF-Assessment-Quiz-Grader-Bulk-Proposal.md) (giao chấm theo đề) | — | Guardrails → ADR-0003 → ADR-0025 → ADR-0026 (rubric) → ADR-0027 (phân công chấm, tệp) → ADR-0036 (nền tảng dùng chung) → ADR-0038 (chặng Nói hẹn giờ) → LF-Core-Assessment.md → database/assessment/README.md |
| Course Learning Path (chuỗi Product được sắp xếp) | Course | Không có ADR chuyên biệt được xác định | **Chưa xác định** — `LF-Core-Course.md` không có mục riêng nói về Learning Path; đây là khoảng trống định tuyến, không tự suy diễn | [core_course_learning_paths.md](database/course/core_course_learning_paths.md), [core_course_learning_path_items.md](database/course/core_course_learning_path_items.md) | Chưa có review chuyên biệt | Không nhầm với `track_learning_paths` (Track Domain, xem mục Track ở phần 4) — đây là hai khái niệm khác nhau dù cùng tên | Guardrails → core_course_learning_paths.md (đọc trực tiếp vì domain policy chưa bao phủ) |

---

## 2. Product & Enrollment

| Chức năng | Domain/Ownership | ADR bắt buộc | Domain policy | Database/schema | Quality/Review | Tài liệu điều kiện | Trình tự đọc |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Course Product (CRUD & Lifecycle) | Course × Product | [ADR-0014](adr/ADR-0014-Product-Offering-And-Draft-Binding.md) (Product Offering and Draft Content Binding, Approved) | [LF-Core-Course.md#course-product](core/LF-Core-Course.md#course-product) | [core_course_products.md](database/course/core_course_products.md), [core_course_products_v2.md](database/course/core_course_products_v2.md) (Foundation Approved and Frozen) | [Course Product Review](quality/LF-Course-Product-Architecture-Review.md) (Approved Review), [Integrated Product v2 Review](quality/LF-Course-Product-Integrated-Architecture-Review.md) (Approved and frozen) | governance/LF-Architecture-Review-Checklist.md (đổi Product/Version binding) | Guardrails → ADR-0014 → LF-Core-Course.md#course-product → database docs → 2 review trên |
| Product Item | Course × Product | [ADR-0014](adr/ADR-0014-Product-Offering-And-Draft-Binding.md) | [LF-Core-Course.md#course-product](core/LF-Core-Course.md#course-product) | [core_course_product_items.md](database/course/core_course_product_items.md), [core_course_product_items_v2.md](database/course/core_course_product_items_v2.md) | ⚠️ [LF-Course-Product-Items-Architecture-Review.md](quality/LF-Course-Product-Items-Architecture-Review.md) **đã SUPERSEDED**, chỉ giữ cho lịch sử — dùng [Integrated Product v2 Review](quality/LF-Course-Product-Integrated-Architecture-Review.md) làm canonical | — | Guardrails → ADR-0014 → core_course_product_items_v2.md → Integrated Product v2 Review (canonical, không dùng bản superseded) |
| Product Registration & Promotion Window | Course × Product | [ADR-0014](adr/ADR-0014-Product-Offering-And-Draft-Binding.md) | [LF-Core-Course.md#product-registration-and-promotion-windows](core/LF-Core-Course.md#product-registration-and-promotion-windows) | core_course_products.md, core_course_products_v2.md | Bao phủ một phần trong [Course Product Review](quality/LF-Course-Product-Architecture-Review.md); chưa có review riêng cho windows | — | Guardrails → LF-Core-Course.md#product-registration-and-promotion-windows → core_course_products.md |
| Related Product | Course × Product | Không có ADR chuyên biệt được xác định | LF-Core-Course.md#course-product (không có mục con riêng cho Relations) | [core_course_product_relations.md](database/course/core_course_product_relations.md) | [Product Relations Review](quality/LF-Course-Product-Relations-Architecture-Review.md) (Approved) | — | Guardrails → core_course_product_relations.md → Product Relations Review |
| Enrollment (Single, Lifecycle, Version Lock, Access/Review Period) | Course × Product | [ADR-0001](adr/ADR-0001-Course-Foundation.md) (Rule 4 — Enrollment Freeze) | [LF-Core-Course.md#enrollment](core/LF-Core-Course.md#enrollment), [#enrollment-creation-and-immutable-binding](core/LF-Core-Course.md#enrollment-creation-and-immutable-binding), [#enrollment-runtime-authority](core/LF-Core-Course.md#enrollment-runtime-authority) | [core_course_enrollments.md](database/course/core_course_enrollments.md) | [Enrollment Lifecycle Review](quality/LF-Enrollment-Lifecycle-Architecture-Review.md) (Approved and Frozen — Policy 2) | governance/LF-Architecture-Review-Checklist.md (đổi version lock/freeze) | Guardrails → ADR-0001 (Rule 4) → LF-Core-Course.md#enrollment → core_course_enrollments.md → Enrollment Lifecycle Review |
| Bulk Enrollment | Course × Product | Không có ADR chuyên biệt được xác định (kế thừa ADR-0001 Rule 4) | [LF-Core-Course.md#admin-bulk-enrollment](core/LF-Core-Course.md#admin-bulk-enrollment) | [core_course_enrollment_submissions.md](database/course/core_course_enrollment_submissions.md) (Approved and Frozen), core_course_enrollments.md | [Bulk Enrollment Review](quality/LF-Bulk-Enrollment-Architecture-Review.md) (Approved and Frozen), [Enrollment Lifecycle Review](quality/LF-Enrollment-Lifecycle-Architecture-Review.md) (bao phủ cả bulk transitions) | quality/LF-Regression-Audit.md (atomic submission, idempotency) | Guardrails → LF-Core-Course.md#admin-bulk-enrollment → core_course_enrollment_submissions.md → Bulk Enrollment Review → Enrollment Lifecycle Review |
| Student Progress (Course/Lesson/Activity Progress) | Course × Track | [ADR-0001](adr/ADR-0001-Course-Foundation.md) (Rule 5 — Versioned Progress) | [LF-Core-Course.md#learning-progress](core/LF-Core-Course.md#learning-progress) | [core_course_progress.md](database/course/core_course_progress.md), [core_course_lesson_progress.md](database/course/core_course_lesson_progress.md), [core_course_activity_progress.md](database/course/core_course_activity_progress.md) | Chưa có review chuyên biệt | [platform/LF-Track.md](platform/LF-Track.md) — ⚠️ Track hiện **chưa triển khai** (không có migration `track_*`), chỉ là spec đã duyệt | Guardrails → ADR-0001 (Rule 5) → LF-Core-Course.md#learning-progress → database docs |
| Completion & Certificate | Course × Certificate | [ADR-0011](adr/ADR-0011-Certificate-Foundation.md) (Certificate Foundation, Frozen) | [LF-Core-Course.md#completion-and-certificate](core/LF-Core-Course.md#completion-and-certificate), [core/LF-Core-Certificate.md](core/LF-Core-Certificate.md) | [core_certificate_templates.md](database/course/core_certificate_templates.md), [core_certificate_template_products.md](database/course/core_certificate_template_products.md), [core_certificate_issued_certificates.md](database/course/core_certificate_issued_certificates.md), [core_certificate_verification_logs.md](database/course/core_certificate_verification_logs.md), [core_certificate_download_logs.md](database/course/core_certificate_download_logs.md) | Chưa có review chuyên biệt | Bảng migrated (schema tồn tại) nhưng chưa xác nhận controller/UI phát hành certificate — kiểm tra source code trước khi coi là hoàn thiện | Guardrails → ADR-0011 → LF-Core-Certificate.md → 5 database docs trên |
| Learner Engagement (Notes, Bookmarks, Reviews, Favorites) | Course | Không có ADR chuyên biệt được xác định | [LF-Core-Course.md#notes-and-bookmarks](core/LF-Core-Course.md#notes-and-bookmarks), [#reviews](core/LF-Core-Course.md#reviews) | [core_course_notes.md](database/course/core_course_notes.md), [core_course_bookmarks.md](database/course/core_course_bookmarks.md), [core_course_reviews.md](database/course/core_course_reviews.md), [core_course_favorites.md](database/course/core_course_favorites.md) | Chưa có review chuyên biệt | — | Guardrails → LF-Core-Course.md#notes-and-bookmarks / #reviews → database docs tương ứng |

---

## 3. Cohort & LiveClass

| Chức năng | Domain/Ownership | ADR bắt buộc | Domain policy | Database/schema | Quality/Review | Tài liệu điều kiện | Trình tự đọc |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Cohort (bao gồm Cohort Teacher, Cohort Student) | Course × LiveClass | [ADR-0001](adr/ADR-0001-Course-Foundation.md) (Cohort Draft Setup Operations amendment) | [LF-Core-LiveClass.md#cohort-centered-session-policy](core/LF-Core-LiveClass.md#cohort-centered-session-policy) | [core_course_cohorts.md](database/course/core_course_cohorts.md), [core_course_cohort_students.md](database/course/core_course_cohort_students.md), [core_course_cohort_teachers.md](database/course/core_course_cohort_teachers.md) | [Course Cohort Review](quality/LF-Course-Cohort-Architecture-Review.md) (Approved Review — binding, lifecycle, membership, legacy migration) | governance/LF-Architecture-Review-Checklist.md | Guardrails → ADR-0001 (Amendments) → LF-Core-LiveClass.md#cohort-centered-session-policy → database docs → Course Cohort Review |
| LiveClass Schedule (Schedule, Slot, Exclusion, Preview) | LiveClass | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) (Cohort Schedule Foundation Amendment) | [LF-Core-LiveClass.md#liveclass-schedules](core/LF-Core-LiveClass.md#liveclass-schedules), [#schedule-preview](core/LF-Core-LiveClass.md#schedule-preview), [#schedule-lifecycle](core/LF-Core-LiveClass.md#schedule-lifecycle) | [core_liveclass_schedules.md](database/liveclass/core_liveclass_schedules.md), [core_liveclass_schedule_slots.md](database/liveclass/core_liveclass_schedule_slots.md), [core_liveclass_schedule_exclusions.md](database/liveclass/core_liveclass_schedule_exclusions.md) | [Cohort Schedule Review](quality/LF-LiveClass-Cohort-Schedule-Architecture-Review.md) (Approved and frozen; phần deferred explicit-confirmation boundary đã bị supersede bởi Origin Review bên dưới) | — | Guardrails → ADR-0002 (Cohort Schedule Foundation Amendment) → LF-Core-LiveClass.md#liveclass-schedules → database docs → Cohort Schedule Review |
| LiveClass Session (bao gồm Session Rescheduling / Schedule-to-Session Origin) | LiveClass | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) (Schedule-To-Session Origin Amendment) | [LF-Core-LiveClass.md#liveclass-sessions](core/LF-Core-LiveClass.md#liveclass-sessions), [#schedule-occurrence-to-session-origin](core/LF-Core-LiveClass.md#schedule-occurrence-to-session-origin) | [core_liveclass_sessions.md](database/liveclass/core_liveclass_sessions.md), [core_liveclass_session_teachers.md](database/liveclass/core_liveclass_session_teachers.md), [core_liveclass_session_schedule_changes.md](database/liveclass/core_liveclass_session_schedule_changes.md), [core_liveclass_session_schedule_origins.md](database/liveclass/core_liveclass_session_schedule_origins.md) | [Schedule Session Origin Review](quality/LF-LiveClass-Schedule-Session-Origin-Architecture-Review.md) (Approved and frozen — canonical cho occurrence confirmation/lineage), [Cohort Session Review](quality/LF-LiveClass-Cohort-Session-Architecture-Review.md) (Approved) | governance/LF-Architecture-Review-Checklist.md | Guardrails → ADR-0002 (Schedule-To-Session Origin Amendment) → LF-Core-LiveClass.md#liveclass-sessions → database docs → 2 review trên |
| Attendance | LiveClass | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) | [LF-Core-LiveClass.md#attendance](core/LF-Core-LiveClass.md#attendance) | [core_liveclass_attendances.md](database/liveclass/core_liveclass_attendances.md), [core_liveclass_attendance_policies.md](database/liveclass/core_liveclass_attendance_policies.md), [core_liveclass_attendance_changes.md](database/liveclass/core_liveclass_attendance_changes.md) | Bao phủ một phần trong [Cohort Session Review](quality/LF-LiveClass-Cohort-Session-Architecture-Review.md); chưa có review riêng cho Attendance | — | Guardrails → ADR-0002 → LF-Core-LiveClass.md#attendance → core_liveclass_attendances.md |
| Recording | LiveClass × Media | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) (Media Integration), [ADR-0004](adr/ADR-0004-Media-Foundation.md) | [LF-Core-LiveClass.md#recording](core/LF-Core-LiveClass.md#recording), [#relationship-with-media-domain](core/LF-Core-LiveClass.md#relationship-with-media-domain) | [core_liveclass_recordings.md](database/liveclass/core_liveclass_recordings.md) | Chưa có review chuyên biệt | platform/LF-Media.md | Guardrails → ADR-0002 → LF-Core-LiveClass.md#recording → core_liveclass_recordings.md |
| Replay | LiveClass | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) | [LF-Core-LiveClass.md#replay](core/LF-Core-LiveClass.md#replay) | [core_liveclass_replays.md](database/liveclass/core_liveclass_replays.md) | Chưa có review chuyên biệt | — | Guardrails → ADR-0002 → LF-Core-LiveClass.md#replay → core_liveclass_replays.md |
| Live Chat | LiveClass | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) | [LF-Core-LiveClass.md#live-chat](core/LF-Core-LiveClass.md#live-chat) | [core_liveclass_chat_logs.md](database/liveclass/core_liveclass_chat_logs.md) — ⚠️ **Chưa triển khai**: không tìm thấy migration cho `core_liveclass_chat_logs` tại thời điểm audit | Chưa có review chuyên biệt | — | Guardrails → ADR-0002 → LF-Core-LiveClass.md#live-chat → core_liveclass_chat_logs.md (lưu ý chưa triển khai) |
| Teacher Judgment (nguồn Learning Evidence) | LiveClass × Learning | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md), [ADR-0016](adr/ADR-0016-Learning-Foundation.md) | [LF-Core-Learning.md](core/LF-Core-Learning.md) | [core_liveclass_teacher_judgments.md](database/liveclass/core_liveclass_teacher_judgments.md) — migration/contract implemented and **deployed on development; not production** | [Phase 4E Teacher Judgment Design](quality/LF-Learning-Foundation-Phase-4E-Teacher-Judgment-Design.md), [Phase 4E Course Parent-Key Prerequisite Review](quality/LF-Learning-Foundation-Phase-4E-Course-Parent-Key-Prerequisite-Review.md), [Phase 4E Runtime Independent Code Review](quality/LF-Learning-Foundation-Phase-4E-Runtime-Independent-Code-Review.md) (Gate 1 **PASS**; external surface still gated) | governance/LF-Architecture-Review-Checklist.md | Guardrails → ADR-0016 → LF-Core-Learning.md → Phase 4E Design → source migration → disposable rehearsal → development deployment; runtime separately authorized |
| Online/Offline/Hybrid Delivery | LiveClass | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) | [LF-Core-LiveClass.md#hybrid-learning](core/LF-Core-LiveClass.md#hybrid-learning) | core_liveclass_rooms.md, core_liveclass_sessions.md | Chưa có review chuyên biệt | — | Guardrails → ADR-0002 → LF-Core-LiveClass.md#hybrid-learning → core_liveclass_rooms.md |
| LiveClass Media Integration (Room/Session ↔ Media) | LiveClass × Media | [ADR-0002](adr/ADR-0002-LiveClass-Foundation.md) (Media Integration), [ADR-0004](adr/ADR-0004-Media-Foundation.md) | [LF-Core-LiveClass.md#relationship-with-media-domain](core/LF-Core-LiveClass.md#relationship-with-media-domain), [platform/LF-Media.md](platform/LF-Media.md) | [core_liveclass_rooms.md](database/liveclass/core_liveclass_rooms.md), [media_file_usages.md](database/media/media_file_usages.md) | Chưa có review chuyên biệt | — | Guardrails → ADR-0002 → ADR-0004 → LF-Core-LiveClass.md#relationship-with-media-domain |

---

## 4. Learning Foundation

| Chức năng | Domain/Ownership | ADR bắt buộc | Domain policy | Database/schema | Quality/Review | Tài liệu điều kiện | Trình tự đọc |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Learning Framework, Evidence & Mastery | Core/Learning | [ADR-0016](adr/ADR-0016-Learning-Foundation.md) (Frozen Version 1.1) | [core/LF-Core-Learning.md](core/LF-Core-Learning.md) (Frozen), [core/LF-Core-User.md](core/LF-Core-User.md) (Phase 4A prerequisite implemented) | [database/learning/README.md](database/learning/README.md) and ten `core_learning_*` table docs — **deployed on development; production not authorized** | [Learning Database Review](quality/LF-Learning-Foundation-Database-Architecture-Review.md) — Phase 3, 4A, combined 4B/4C and 4D **PASS** on development; AI and Track remain excluded | [governance/LF-Architecture-Review-Checklist.md](governance/LF-Architecture-Review-Checklist.md), [database/LF-Schema-Drift.md](database/LF-Schema-Drift.md) | Guardrails → ADR-0016 → LF-Core-Learning → database/learning/README → deployment evidence → Phase 4E design; production remains separately gated |

## 5. Platform & SaaS

| Chức năng | Domain/Ownership | ADR bắt buộc | Domain policy | Database/schema | Quality/Review | Tài liệu điều kiện | Trình tự đọc |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Tenant/Tenancy | SaaS × Tenant | [ADR-0007](adr/ADR-0007-SaaS-Tenant-Foundation.md) (Frozen) | [saas/LF-SaaS-Tenant.md](saas/LF-SaaS-Tenant.md), [core/LF-Core-Auth.md#tenant-resolution](core/LF-Core-Auth.md#tenant-resolution), [#tenant-context](core/LF-Core-Auth.md#tenant-context) | [database/saas/README.md](database/saas/README.md), [saas_customers.md](database/saas/saas_customers.md) (migrated) — ⚠️ `saas_customer_domains`, `saas_customer_invitations`, `saas_customer_members`, `saas_customer_settings` **chưa có migration** tại thời điểm audit dù đã có database doc | Chưa có review chuyên biệt | tech/LF-Tech-Architecture.md | Guardrails → ADR-0007 → saas/LF-SaaS-Tenant.md → core/LF-Core-Auth.md#tenant-resolution → database/saas docs |
| Authentication | Core | Không có ADR chuyên biệt được xác định (Auth không có ADR riêng trong `docs/adr/`) | [core/LF-Core-Auth.md](core/LF-Core-Auth.md) | Không có database doc riêng cho bảng auth (users thuộc User domain) | Chưa có review chuyên biệt | LF-OS.md, tech/LF-Tech-Architecture.md | Guardrails → LF-OS.md → core/LF-Core-Auth.md |
| Authorization/Roles | Core | Không có ADR chuyên biệt được xác định | [core/LF-Core-Auth.md#role-architecture](core/LF-Core-Auth.md#role-architecture), [core/LF-Core-User.md#user-roles](core/LF-Core-User.md#user-roles) | Không có database doc riêng | Chưa có review chuyên biệt | — | Guardrails → core/LF-Core-Auth.md#role-architecture → core/LF-Core-User.md#user-roles |
| SaaS Commercial (Plan, Subscription, Entitlement, Reservation) | SaaS × Commercial | [ADR-0008](adr/ADR-0008-SaaS-Commercial-Foundation.md) v1.1 Frozen | [saas/LF-SaaS-Commercial.md](saas/LF-SaaS-Commercial.md) | [database/saas-commercial/README.md](database/saas-commercial/README.md), [saas_usage_reservations](database/saas-commercial/saas_usage_reservations.md) — quota packet Frozen; migration 2026-09-12, verified on isolated MariaDB 11.4 | Owner waived mandatory independent review for Step 4; real store and two-connection tests implemented | — | Guardrails → ADR-0008 → Commercial/Usage docs → Owner-approved packet → migration/tests |
| SaaS Usage (Counter, Event, Summary) | SaaS × Usage | [ADR-0009](adr/ADR-0009-SaaS-Usage-Foundation.md) (Frozen) | [saas/LF-SaaS-Usage.md](saas/LF-SaaS-Usage.md) | [database/saas-usage/README.md](database/saas-usage/README.md), [saas_usage_events](database/saas-usage/saas_usage_events.md), [saas_usage_counters](database/saas-usage/saas_usage_counters.md) — Event/Counter schema implemented; other Usage tables remain deferred | Step 4 packet verified on isolated MariaDB 11.4; production apply is separate | — | Guardrails → ADR-0009 → Usage docs → Owner-approved packet → migration/tests |
| SaaS Billing (Invoice, Payment, Credit Note) | SaaS × Billing | [ADR-0010](adr/ADR-0010-SaaS-Billing-Foundation.md) (Frozen) | [saas/LF-SaaS-Billing.md](saas/LF-SaaS-Billing.md) | [database/saas-billing/README.md](database/saas-billing/README.md) — ⚠️ **Chưa triển khai**: không có migration cho `saas_invoices`/`saas_payments`/`saas_credit_notes` tại thời điểm audit | Chưa có review chuyên biệt | — | Guardrails → ADR-0010 → saas/LF-SaaS-Billing.md → database/saas-billing/README.md (lưu ý chưa triển khai) |
| Media Storage & Delivery | Platform/Media | [ADR-0004](adr/ADR-0004-Media-Foundation.md) (S3 Storage Decision), [ADR-0018](adr/ADR-0018-Media-PII-And-External-Processing-Boundary.md) (PII và external-processing boundary), [ADR-0019](adr/ADR-0019-Media-Structured-Extraction-Boundary.md) (structured extraction; v1.8 mở language evidence đa trị và ngưỡng formula) | [platform/LF-Media.md](platform/LF-Media.md), [platform/LF-Media-Processing-Contract.md](platform/LF-Media-Processing-Contract.md), [platform/LF-Media-Read-Contract.md](platform/LF-Media-Read-Contract.md) | [media_files.md](database/media/media_files.md), [media_variants.md](database/media/media_variants.md), [media_processing_jobs.md](database/media/media_processing_jobs.md), [media_processing_job_locales.md](database/media/media_processing_job_locales.md), [media_extracted_texts.md](database/media/media_extracted_texts.md), [media_extracted_regions.md](database/media/media_extracted_regions.md), [media_region_languages.md](database/media/media_region_languages.md), [media_extracted_tables.md](database/media/media_extracted_tables.md), [media_table_cells.md](database/media/media_table_cells.md), [media_extracted_formulas.md](database/media/media_extracted_formulas.md), [media_transcripts.md](database/media/media_transcripts.md), [media_captions.md](database/media/media_captions.md), [media_access_logs.md](database/media/media_access_logs.md) | [Media Processing Substrate Review](quality/LF-Media-Processing-Substrate-Architecture-Review.md) (Approved với implementation risk đã ghi), [Media Structured Extraction Review](quality/LF-Media-Structured-Extraction-Architecture-Review.md) (Gate M PASS, Runtime Gate R chưa), [Media Read Contract Review](quality/LF-Media-Read-Contract-Architecture-Review.md) (independent review đang chờ), [Document Processing Final Code Review](quality/LF-Document-Processing-Final-Code-Review.md) (Document local, không suy rộng sang Audio/Video hay production) | tech/LF-Tech-AWS.md | Guardrails → ADR-0004 → ADR-0018/ADR-0019 → Media contracts → database docs → review chuyên biệt → tech/LF-Tech-AWS.md |
| Media Library (Category, File CRUD) | Platform/Media | [ADR-0004](adr/ADR-0004-Media-Foundation.md) (Generic Usage Mapping) | [platform/LF-Media.md](platform/LF-Media.md) | [media_categories.md](database/media/media_categories.md), [media_files.md](database/media/media_files.md), [media_file_usages.md](database/media/media_file_usages.md) | Chưa có review chuyên biệt | tech/LF-Admin-Form-Design-Standard.md (UI Media theo LF-Development-Standards.md § Media Upload/Display/Preview/Delete UI Standard) | Guardrails → ADR-0004 → platform/LF-Media.md → database docs |
| Media Sharing (Library visibility by role) | Platform/Media | [ADR-0021](adr/ADR-0021-Media-Sharing-Within-Tenant.md) (Approved), [ADR-0041](adr/ADR-0041-Resource-Sharing-Levels.md) (ba mức, thu hồi) | [quality/LF-Media-Sharing-Proposal.md](quality/LF-Media-Sharing-Proposal.md) | [media_file_shares.md](database/media/media_file_shares.md) | Chưa có review chuyên biệt | — | Guardrails → ADR-0004 → ADR-0021 → ADR-0041 → media_file_shares.md |
| Track / Learning Analytics | Platform/Track | [ADR-0005](adr/ADR-0005-Track-Foundation.md) (Frozen) | [platform/LF-Track.md](platform/LF-Track.md) | [database/track/README.md](database/track/README.md) — ⚠️ **Chưa triển khai**: không có migration cho `track_*` tại thời điểm audit | Chưa có review chuyên biệt | — | Guardrails → ADR-0005 → platform/LF-Track.md → database/track/README.md (lưu ý chưa triển khai) |
| Notification (thông báo trong web) | Platform/Notification | [ADR-0037](adr/ADR-0037-Notifications.md) (Approved, Implemented) | — | [database/notification/README.md](database/notification/README.md), [notification_inbox.md](database/notification/notification_inbox.md) — migration `2026_11_28_000300_create_notification_inbox_and_assignment_notify` | Chưa có review chuyên biệt | — | Guardrails → ADR-0037 → database/notification docs → ADR-0036 D4 (Lượt giao) |
| AI Intelligence | Platform/AI | [ADR-0006](adr/ADR-0006-AI-Foundation.md) (Frozen) | [platform/LF-AI.md](platform/LF-AI.md) | [database/ai/README.md](database/ai/README.md) — migration và service backend cho Knowledge/Embedding/Model Run, Vision Interpretation và Authoring Bước 7 (schema có trên `learnforge_db` dev local (xác minh 2026-09-27, drift sạch); chưa kích hoạt provider) | [Foundation review](quality/LF-AI-Foundation-Media-Consumer-Database-Architecture-Review.md), [Embedding/Qdrant](quality/LF-AI-Embedding-Qdrant-Implementation-Review.md), [Vision](quality/LF-AI-Vision-Interpretation-Implementation-Review.md), [Authoring](quality/LF-AI-Authoring-Proposal-Implementation-Review.md), [Knowledge backbone](quality/LF-AI-Knowledge-Backbone-Implementation-Record.md) | — | Guardrails → ADR-0006 → platform/LF-AI.md → [Knowledge Sync Contract](platform/LF-AI-Knowledge-Sync-Contract.md) → database/ai/README.md |
| Audit Log | SaaS × Tenant | [ADR-0007](adr/ADR-0007-SaaS-Tenant-Foundation.md) (Audit Architecture) | saas/LF-SaaS-Tenant.md (mục Audit Architecture trong ADR-0007, chưa có mục domain-policy riêng) | [saas_audit_logs.md](database/saas/saas_audit_logs.md) (migrated) | Chưa có review chuyên biệt | — | Guardrails → ADR-0007 (Audit Architecture) → saas_audit_logs.md |

---

## 6. Cross-cutting Concerns

| Chức năng | Domain/Ownership | ADR bắt buộc | Domain policy | Database/schema | Quality/Review | Tài liệu điều kiện | Trình tự đọc |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Tenant Isolation & Data Ownership (`customer_id`) | Cross-cutting | Áp dụng cho mọi ADR có Foundation Table (xem `Foundation Tables` trong từng ADR liên quan) | [LF-Development-Standards.md](LF-Development-Standards.md) (§ Tenant Scope), [core/LF-Core-Auth.md#tenant-isolation-rules](core/LF-Core-Auth.md#tenant-isolation-rules) | Áp dụng cho mọi bảng business data (`customer_id` bắt buộc) | Chưa có review chuyên biệt | governance/LF-Architecture-Guardrails.md (Tenant Guardrails) | Guardrails (Tenant Guardrails) → LF-Development-Standards.md → core/LF-Core-Auth.md#tenant-isolation-rules |
| Naming & Documentation Metadata | Cross-cutting | Không áp dụng | [governance/LF-Naming-Convention.md](governance/LF-Naming-Convention.md) | — | — | app/Console/Commands/DocsLint.php (kiểm tra tự động) | Guardrails → governance/LF-Naming-Convention.md |
| Documentation Manifest & Bilingual Discovery | Cross-cutting | Không áp dụng | [governance/LF-Documentation-Manifest.md](governance/LF-Documentation-Manifest.md) | — | — | [LF-DOCUMENTATION-MANIFEST.json](LF-DOCUMENTATION-MANIFEST.json), app/Console/Commands/DocsLint.php | LF-INDEX routing → manifest candidate discovery → read source → conflict register when needed |
| Admin Form/List Design Standard (Frontend) | Cross-cutting | Không áp dụng | [tech/LF-Admin-Form-Design-Standard.md](tech/LF-Admin-Form-Design-Standard.md) | — | — | tech/LF-Tech-CSS.md (trước khi sửa CSS) | Guardrails → tech/LF-Admin-Form-Design-Standard.md → tech/LF-Tech-CSS.md |
| Existing-Feature Change Safety Protocol | Cross-cutting | Không áp dụng | [LF-Development-Standards.md](LF-Development-Standards.md#existing-feature-change-safety-protocol) | — | [quality/LF-Regression-Audit.md](quality/LF-Regression-Audit.md) | governance/LF-Architecture-Review-Checklist.md (khi impact chạm architecture boundary) | Guardrails → LF-Development-Standards.md → quality/LF-Regression-Audit.md → Architecture Review Checklist (nếu cần) |
| Documentation Conflict Registration | Cross-cutting | Không áp dụng; dùng ADR process nếu resolution thay đổi architecture | [quality/LF-Documentation-Conflicts.md](quality/LF-Documentation-Conflicts.md) | — | [quality/LF-Documentation-Conflicts.md](quality/LF-Documentation-Conflicts.md) | governance/LF-Architecture-Guardrails.md | Guardrails → verify both sources → LF-Documentation-Conflicts.md → STOP affected concern → authority/ADR/review khi áp dụng |
| Documentation Governance & ADR Process | Cross-cutting | [adr/README.md](adr/README.md) (không phải ADR, là quy trình) | [governance/README.md](governance/README.md), [governance/LF-Architecture-Review-Checklist.md](governance/LF-Architecture-Review-Checklist.md) | — | — | — | Guardrails → governance/README.md → adr/README.md |

---

## Ghi chú phạm vi và khoảng trống định tuyến

* **Chức năng liên miền đáng chú ý** (yêu cầu đọc nhiều hơn một domain
  policy): Course Media Usage, Assessment/Quiz Binding, Student Progress,
  Completion & Certificate, LiveClass Media Integration, Recording — mỗi
  chức năng này cần đọc domain policy của cả hai phía tham chiếu (xem cột
  Domain/Ownership dạng `A × B`).
* **Khoảng trống định tuyến đã ghi nhận** (chưa đủ căn cứ, không tự suy
  đoán):
  * Template Teacher Assignment — chưa xác định mục domain-policy chuyên
    biệt trong `LF-Core-Course.md`.
  * Course Learning Path — `LF-Core-Course.md` chưa có mục riêng; không
    nhầm với `track_learning_paths` (khái niệm khác, thuộc Track Domain).
  * Attendance, Recording, Replay, Live Chat, Audit Log, Template Teacher
    Assignment, Related Product, Learner Engagement, Course Category —
    chưa có Quality/Architecture Review chuyên biệt tại thời điểm audit.
* **Chức năng có ADR nền tảng nhưng chưa có migration/implementation nào**
  tại thời điểm audit (Policy Status "Approved"/"Frozen" — không suy ra
  implementation đã hoàn thành): Track
  (ADR-0005), AI (ADR-0006), SaaS Commercial (ADR-0008), SaaS Usage
  (ADR-0009), SaaS Billing (ADR-0010), LiveClass Live Chat
  (`core_liveclass_chat_logs`). Certificate (ADR-0011) có migration/schema
  nhưng chưa xác nhận controller/UI phát hành certificate trong source code.
* Danh sách trên phản ánh source code và tài liệu tại thời điểm cập nhật
  bảng này; agent vẫn phải tự kiểm tra migration/route/controller hiện tại
  trước khi coi một chức năng là "đã triển khai" hay "chưa triển khai".

---

End of Document
