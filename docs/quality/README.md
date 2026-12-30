# LearnForge Quality

Version: 1.19

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-11

Document Path: quality/README.md

---

# Purpose

Thư mục `quality/` là khu vực Quality, QA và Regression của LearnForge.

Quality không phải Governance và không định nghĩa Architecture. Quality kiểm
tra implementation còn tuân thủ Architecture, Guardrails và acceptance
criteria hay không.

---

# Current Document

* [LF-Course-Framework-Selection-UX-Audit.md](LF-Course-Framework-Selection-UX-Audit.md) — Rà soát UX chọn framework; giữ kết luận và giới hạn nghiệm thu lịch sử.
* [LF-Course-Framework-Reset-Change-Review.md](LF-Course-Framework-Reset-Change-Review.md) — Review reset liên kết competency bản nháp; giữ giới hạn release signoff đã ghi.
* [LF-Media-Object-Filter-Review.md](LF-Media-Object-Filter-Review.md) — Review bộ lọc nhiều đối tượng Media theo owner type.
* [LF-Learning-Framework-UI-Search-Regression-Audit.md](LF-Learning-Framework-UI-Search-Regression-Audit.md) — Regression UI và tìm kiếm Learning Framework; giữ rủi ro đã ghi.
* [LF-Course-Framework-Detach-Regression-Audit.md](LF-Course-Framework-Detach-Regression-Audit.md) — Audit tách framework bản nháp; giữ kết luận HIGH signoff lịch sử.

* [LF-Admin-Teacher-Layout-Adoption-Audit.md](LF-Admin-Teacher-Layout-Adoption-Audit.md) — triển khai shell Admin/Teacher theo admin-layout-developer, browser evidence và baseline regression (2026-10-17).

* [AI-Packet-Reassessment-2026-09-26.md](AI-Packet-Reassessment-2026-09-26.md) — báo cáo rà soát packet AI ngày 2026-09-26; giữ nguyên kết luận lịch sử.
* [LF-A0-Docling-Benchmark-Protocol.md](LF-A0-Docling-Benchmark-Protocol.md) — protocol benchmark OCR đã Archived; giữ lại để tra cứu.

* [LF-Regression-Audit.md](LF-Regression-Audit.md) — checklist bắt buộc cho mọi
  `Existing-Feature Change`; canonical Audit Level là `LOW`, `MEDIUM`, `HIGH`
  và độ sâu kiểm chứng theo mức cao nhất áp dụng.
* [LF-UI-Async-State-Engineering-Practice.md](LF-UI-Async-State-Engineering-Practice.md) — nguyên tắc và danh sách kiểm cho giao diện có nhiều luồng bất đồng bộ dùng chung trạng thái (2026-09-30).
* [LF-Media-Sharing-Proposal.md](LF-Media-Sharing-Proposal.md) — đề xuất chia sẻ Media trong tenant, chờ Owner quyết trước khi viết ADR (2026-10-21).
* [LF-List-Excel-Export-Proposal.md](LF-List-Excel-Export-Proposal.md) — rà soát và đề xuất xuất Excel cho các danh sách Admin/Teacher, chia P1–P3; P1 đã làm (2026-11-07).
* [LF-List-Excel-Export-P1-Regression-Audit.md](LF-List-Excel-Export-P1-Regression-Audit.md) — audit HIGH cho xuất Excel P1 (Người dùng, Ghi danh, Học viên của lớp, Điểm danh, Kết quả kiểm tra) và các chỉnh UI Kết quả, Thống kê đi kèm (2026-11-07).
* [LF-LiveClass-Whiteboard-Proposal.md](LF-LiveClass-Whiteboard-Proposal.md) — đề xuất Bảng điện tử theo nghiệp vụ bảng AllVia: quyết định của Owner, bảng chức năng chuẩn nghiệm thu, lộ trình; Owner duyệt 2026-11-07, thiết kế đã chuyển vào ADR-0002, LF-Core-LiveClass, LF-Media.
* [LF-LiveClass-Whiteboard-Architecture-Review.md](LF-LiveClass-Whiteboard-Architecture-Review.md) — rà soát kiến trúc amendment Bảng điện tử: Pass with changes, đã sửa cùng ngày; Owner xác nhận, Frozen (2026-11-07).
* [LF-LiveClass-Whiteboard-Media-Evaluation.md](LF-LiveClass-Whiteboard-Media-Evaluation.md) — đánh giá Media trên bảng điện tử so với AllVia và kết quả thử: đợt 1–3 (âm thanh, chế độ nghe, YouTube/Vimeo, Office sang PDF) và video faststart xong 2026-11-08; đợt 4 (S3) hoãn đến sau production.
* [LF-LiveClass-Learning-Flow-Browser-QA.md](LF-LiveClass-Learning-Flow-Browser-QA.md) — bằng chứng thử trình duyệt hai vai luồng lớp học và khóa tự học: kết quả, lỗi đã sửa, test giữ, quyết định Owner, khi nào thử lại và phần chưa thử (2026-11-19).
* [LF-Assessment-Grader-Assignment-Architecture-Review.md](LF-Assessment-Grader-Assignment-Architecture-Review.md) — rà ADR-0027 và database docs phân công chấm, tệp bài tự luận trước migration; PASS, Owner duyệt 2026-11-07.
* [LF-Assessment-Rubric-Architecture-Review.md](LF-Assessment-Rubric-Architecture-Review.md) — rà ADR-0026 và database docs rubric trước migration; PASS, Owner duyệt 2026-11-06.
* [LF-Assessment-Rubric-Category-Architecture-Review.md](LF-Assessment-Rubric-Category-Architecture-Review.md) — rà ADR-0026 Amendment 1.1 (danh mục cho bộ tiêu chí chấm) trước migration; PASS, Owner duyệt 2026-12-06.
* [LF-Assessment-Dynamic-Quiz-Proposal.md](LF-Assessment-Dynamic-Quiz-Proposal.md) — đề động "ghép khi soạn": tham khảo question_bank, nguồn của ADR-0025 Amendment 1.2 (D6a); Owner duyệt 2026-11-07.
* [LF-Assessment-Quiz-Grader-Bulk-Proposal.md](LF-Assessment-Quiz-Grader-Bulk-Proposal.md) — giao chấm theo đề ở danh sách Đề / Bài tập, bỏ giao theo danh mục và từng bài; nguồn của ADR-0027 Amendment 1.2; Owner duyệt 2026-11-07 (có chép gán danh mục).
* [LF-Assessment-Exam-Integrity-Proposal.md](LF-Assessment-Exam-Integrity-Proposal.md) — đề xuất ba quy tắc cho kỳ thi thật: đáp án Đề thi hiện sau giờ đóng, tự đăng ký một lần, sửa đáp án và chấm lại sau khi thi; Owner duyệt 2026-11-30, nguồn của ADR-0036 Amendment 1.7 và 1.8.
* [LF-Assessment-Grade-Scale-Proposal.md](LF-Assessment-Grade-Scale-Proposal.md) — đề xuất Xếp loại (thang "Từ điểm → nhãn" gắn vào đề và Bài thi tổ hợp, chụp vào phiên bản); Owner duyệt 2026-12-10, nguồn của ADR-0036 Amendment 1.22 (đã làm).
* [LF-Assessment-Draw-Rules-Proposal.md](LF-Assessment-Draw-Rules-Proposal.md) — đề xuất Bốc câu mỗi lượt (luật "lấy bao nhiêu câu, từ đâu", kho câu chụp vào phiên bản, mỗi lượt một bộ câu); Owner duyệt 2026-12-10, nguồn của ADR-0039.
* [LF-Assessment-Question-Variants-Proposal.md](LF-Assessment-Question-Variants-Proposal.md) — đề xuất Câu tương đương (nhóm câu cùng dạng ở ngân hàng, ngữ liệu tương đương; mỗi lượt Luyện tập, Bài tập đổi câu ở từng vị trí, giữ khung đề) và AI tạo câu tương tự (người soạn duyệt trước khi lưu); Owner duyệt cả 6 điểm 2026-12-16, nhà cung cấp AI chưa chọn.
* [LF-Assessment-Question-Variants-Architecture-Review.md](LF-Assessment-Question-Variants-Architecture-Review.md) — rà ADR-0042 (Câu tương đương) và database docs trước migration; thử DDL trên MariaDB 11.4 tạm; PASS sau khi sửa 4 điểm, 11 điểm bắt buộc khi triển khai; Owner duyệt 2026-12-16.
* [LF-Assessment-Question-Capture-Proposal.md](LF-Assessment-Question-Capture-Proposal.md) — đề xuất tạo đề từ ảnh chụp trên LF, PDF, DOCX: AI đọc thành câu chờ duyệt, người soạn nhận rồi mới vào ngân hàng và đề nháp; OpenAI là nhà cung cấp đầu tiên, đổi được sang Claude; nguồn của ADR-0046 (2026-12-29).
* [LF-Assessment-Question-Capture-Architecture-Review.md](LF-Assessment-Question-Capture-Architecture-Review.md) — tự rà kiến trúc ADR-0046 trước migration (2026-12-29; Amendment 1.1 2026-12-30).
* [LF-Assessment-Shared-Bank-Proposal.md](LF-Assessment-Shared-Bank-Proposal.md) — đề xuất Ngân hàng chung của trung tâm (công tắc Dùng chung trên câu hỏi, ngữ liệu; giáo viên dùng để ra đề, không sửa; nhân bản đề chung); Owner duyệt 2026-12-10, nguồn của ADR-0040.
* [LF-Resource-Sharing-Proposal.md](LF-Resource-Sharing-Proposal.md) — đề xuất chia sẻ tài nguyên ba mức (Chỉ mình tôi / Người được chọn / Cả trung tâm) dùng chung cho câu hỏi, ngữ liệu, tiêu chí chấm, đề, Media; Draft 2026-12-11, chờ Owner chốt.
* [LF-Assessment-Full-Excel-Import-Proposal.md](LF-Assessment-Full-Excel-Import-Proposal.md) — đề xuất Nhập Excel đủ dạng câu (Nối cặp, Sắp xếp, ngữ liệu cùng trang tính, ảnh và âm thanh qua .zip, xuất kèm tệp); Owner duyệt 2026-12-10, nguồn của ADR-0036 Amendment 1.23.
* [LF-Assessment-Rubric-Proposal.md](LF-Assessment-Rubric-Proposal.md) — đề xuất Rubric (tiêu chí chấm) cho câu tự luận / nói; Owner duyệt, nguồn của ADR-0026.
* [LF-Assessment-Simple-Admin-Proposal.md](LF-Assessment-Simple-Admin-Proposal.md) — phân tích question_bank và đề xuất quản trị Assessment đơn giản, nguồn của ADR-0025; Owner đã duyệt (2026-11-06).
* [LF-Assessment-Learner-Regression-Audit.md](LF-Assessment-Learner-Regression-Audit.md) — regression audit HIGH phía học viên module Kiểm tra, ghi âm và Media Library; PASS WITH DOCUMENTED RISKS (2026-11-06).
* [LF-Documentation-Conflicts.md](LF-Documentation-Conflicts.md) — canonical
  register cho inconsistency đã xác minh; kiểm tra register và dừng affected
  concern khi hai official sources không thể đồng thời được thỏa mãn.
* [LF-Course-Template-Version-Snapshot-Architecture-Review.md](LF-Course-Template-Version-Snapshot-Architecture-Review.md)
  — approved architecture conformance review for the Course Template published
  snapshot documentation.
* [LF-Course-Template-Version-Duplicate-to-Draft-Architecture-Review.md](LF-Course-Template-Version-Duplicate-to-Draft-Architecture-Review.md)
  — approved architecture review for replacing the one editable Course
  Template draft from an immutable published Version.
* [LF-Course-Template-Ordering-Architecture-Review.md](LF-Course-Template-Ordering-Architecture-Review.md)
  — approved and frozen Course Template tenant/category ordering review.
* [LF-Course-Template-Activity-Estimated-Duration-Architecture-Review.md](LF-Course-Template-Activity-Estimated-Duration-Architecture-Review.md)
  — approved Course Template Activity estimated duration architecture review.
* [LF-Course-Template-Lesson-Role-Architecture-Review.md](LF-Course-Template-Lesson-Role-Architecture-Review.md)
  — approved Course Template Lesson role architecture review.
* [LF-Course-Template-Learning-Mapping-Intent-Architecture-Review.md](LF-Course-Template-Learning-Mapping-Intent-Architecture-Review.md)
  — Course Template Learning Mapping Intent contract review; PASS with Owner
  approval pending, no migration authorized.
* [LF-Media-Processing-Substrate-Architecture-Review.md](LF-Media-Processing-Substrate-Architecture-Review.md)
  — approved Media Processing substrate contract review; PASS with documented
  risks and scoped implementation authorization.
* [LF-A0-Docling-Closure-Evidence.md](LF-A0-Docling-Closure-Evidence.md)
* [LF-AI-Foundation-Media-Consumer-Database-Architecture-Review.md](LF-AI-Foundation-Media-Consumer-Database-Architecture-Review.md)
* [LF-AI-Knowledge-Source-Role-Alignment-Review.md](LF-AI-Knowledge-Source-Role-Alignment-Review.md) — Architecture Review độc lập K3, 2026-09-28: lượt 4 **APPROVE**; migration đã apply dev 2026-09-29, DOC-CONFLICT-0040 RESOLVED.
* [LF-AI-Knowledge-Source-Role-Alignment-Reviewer-Brief.md](LF-AI-Knowledge-Source-Role-Alignment-Reviewer-Brief.md) — brief Architecture Review K3 (2026-09-28): vocabulary `source_role` Knowledge hẹp hơn role Media; review trước khi tạo forward migration.
* [LF-AI-Authoring-Review-UI-Design-Review.md](LF-AI-Authoring-Review-UI-Design-Review.md) — review độc lập thiết kế UI Phần 3, 2026-09-29: lượt 1–2 APPROVE WITH CHANGES, lượt 3 **APPROVE v0.4**; P3-A được phép bắt đầu sau khi Owner xác nhận (2026-09-29).
* [LF-AI-Authoring-Review-UI-Design-Reviewer-Brief.md](LF-AI-Authoring-Review-UI-Design-Reviewer-Brief.md) — brief review độc lập thiết kế UI Phần 3 (2026-09-29).
* [LF-AI-Authoring-Review-UI-P3A-Review.md](LF-AI-Authoring-Review-UI-P3A-Review.md) — review độc lập implementation P3-A: REJECT, 5 HIGH + 6 MEDIUM (2026-09-29).
* [LF-AI-Authoring-Review-UI-P3A-Review-Round2.md](LF-AI-Authoring-Review-UI-P3A-Review-Round2.md) — review độc lập implementation P3-A lượt 2: REJECT, 2 HIGH + 2 MEDIUM mới (2026-09-29).
* [LF-AI-Authoring-Review-UI-P3A-Review-Round3.md](LF-AI-Authoring-Review-UI-P3A-Review-Round3.md) — review độc lập implementation P3-A lượt 3: REJECT, 1 HIGH mới, N4 một phần (2026-09-30).
* [LF-AI-Authoring-Review-UI-P3A-Review-Round4.md](LF-AI-Authoring-Review-UI-P3A-Review-Round4.md) — review độc lập implementation P3-A lượt 4: REJECT, 1 HIGH mới, N4 một phần (2026-09-30).
* [LF-AI-Authoring-Review-UI-P3A-Review-Round5.md](LF-AI-Authoring-Review-UI-P3A-Review-Round5.md) — review độc lập implementation P3-A lượt 5: REJECT, 1 HIGH mới (S1), 2 MEDIUM (2026-09-30).
* [LF-AI-Authoring-Review-UI-P3A-Review-Round6.md](LF-AI-Authoring-Review-UI-P3A-Review-Round6.md) — review độc lập implementation P3-A lượt 6: APPROVE WITH CHANGES (2026-09-30).
* [LF-AI-Authoring-Review-UI-P3A-Reviewer-Brief.md](LF-AI-Authoring-Review-UI-P3A-Reviewer-Brief.md) — brief review độc lập implementation P3-A (2026-09-29).
* [LF-AI-Part-2-Closure-Review.md](LF-AI-Part-2-Closure-Review.md) — final independent closure review Phần 2, 2026-09-27: lượt 1 **CHANGES REQUIRED** (C1–C4), lượt 2 C2 còn mở, lượt 3 **BLOCKED** (reviewer mất tư cách độc lập); round 4 (§13, 2026-09-29): **PASS WITH DOCUMENTED RISKS — Phần 2 đóng**.
* [LF-AI-Part-2-Closure-Reviewer-Brief.md](LF-AI-Part-2-Closure-Reviewer-Brief.md) — brief final independent closure review Phần 2 (AI Knowledge, bước 0–7): 10 điều kiện đóng, trọng tâm Bước 4–7 chưa từng review độc lập, xoá Media xuyên suốt, mutation.
* [LF-AI-Provider-Execution-Gate-Implementation-Review.md](LF-AI-Provider-Execution-Gate-Implementation-Review.md)
* [LF-AI-Embedding-Qdrant-Implementation-Review.md](LF-AI-Embedding-Qdrant-Implementation-Review.md)
* [LF-AI-Embedding-Qdrant-Architecture-Review.md](LF-AI-Embedding-Qdrant-Architecture-Review.md) — review snapshot `b5da390`; không suy rộng verdict sang bản vá sau snapshot.
* [LF-AI-Embedding-Qdrant-Reviewer-Brief.md](LF-AI-Embedding-Qdrant-Reviewer-Brief.md)
* [LF-AI-Vision-Interpretation-Implementation-Review.md](LF-AI-Vision-Interpretation-Implementation-Review.md)
* [LF-AI-Authoring-Proposal-Implementation-Review.md](LF-AI-Authoring-Proposal-Implementation-Review.md) — Bước 7: lịch sử quyết định, schema/backend/HTTP, bằng chứng và giới hạn; Owner nghiệm thu backend + HTTP 2026-09-17 theo miễn trừ review độc lập, không phải independent PASS.
* [LF-AI-Knowledge-Backbone-Implementation-Record.md](LF-AI-Knowledge-Backbone-Implementation-Record.md) — xương sống Knowledge 2026-09-26: revision identity, đồng bộ Media → Knowledge, reading_order, đồng bộ tài liệu, remediation ba lượt review; review độc lập PASS WITH DOCUMENTED RISKS; **Owner chốt đóng Source/Chunk 2026-09-26**.
* [LF-AI-Knowledge-Backbone-Independent-Review.md](LF-AI-Knowledge-Backbone-Independent-Review.md) — review độc lập xương sống 2026-09-26, ba lượt: lượt 1 CHANGES REQUIRED (F1–F5), lượt 2 CHANGES REQUIRED (F6), **lượt 3 PASS WITH DOCUMENTED RISKS** (F1–F6 CLOSED; F7 LOW coverage đã xử lý sau lượt 3, chưa re-review).
* [LF-AI-Knowledge-Backbone-Reviewer-Brief.md](LF-AI-Knowledge-Backbone-Reviewer-Brief.md) — brief review độc lập xương sống Knowledge (bước 3 lộ trình): phạm vi, ràng buộc độc lập/an toàn, câu hỏi A–G, lệnh kiểm chứng, định dạng báo cáo.
* [LF-AI-Migrations-Pre-Apply-Review.md](LF-AI-Migrations-Pre-Apply-Review.md) — review độc lập bốn migration AI, hai lượt (2026-09-26/27): từng migration APPLY-READY WITH DOCUMENTED RISKS trên 10.4.21 và 11.4.12; lượt 2 đóng H2, R1, L1 sau khi gia cố M4; **toàn bộ lần apply vẫn BLOCKED** — còn B1 (trạng thái thật Foundation batch 27), H1 (engine dưới floor) và rehearsal trên dump; runbook phải giữ tài khoản DEFINER của trigger.
* [LF-AI-Migrations-Pre-Apply-Reviewer-Brief.md](LF-AI-Migrations-Pre-Apply-Reviewer-Brief.md) — brief review độc lập cả bốn migration AI trước khi apply lên `learnforge_db` (Owner chọn phương án a, 2026-09-26); v1.1 đính chính: Foundation cũ có thể đã apply ở batch 27 (B1), rollback `generation` chỉ từ chối khi `generation > 1`; engine đích 10.4.21 dưới floor 10.5; rehearsal trên dump do Owner giao.
* [LF-SaaS-Commercial-Usage-Packet-Reviewer-Brief.md](LF-SaaS-Commercial-Usage-Packet-Reviewer-Brief.md)
* [LF-Implicit-Timestamp-OnUpdate-Audit.md](LF-Implicit-Timestamp-OnUpdate-Audit.md)
* [LF-Audio-Processing-Final-Code-Review.md](LF-Audio-Processing-Final-Code-Review.md) — review Audio local, real offline Faster Whisper E2E và `PASS_LOCAL_AUDIO_PROCESSING`.
* [LF-Video-Transcript-Caption-Final-Code-Review.md](LF-Video-Transcript-Caption-Final-Code-Review.md) — review Video Transcript + Caption local, real FFmpeg/Faster Whisper/VTT E2E.
* [LF-Document-Processing-Final-Code-Review.md](LF-Document-Processing-Final-Code-Review.md) — review Document local, real OCR/Docling E2E và các findings còn mở.
* [LF-Media-Read-Contract-Architecture-Review.md](LF-Media-Read-Contract-Architecture-Review.md)
* [LF-Media-Structured-Extraction-Architecture-Review.md](LF-Media-Structured-Extraction-Architecture-Review.md)
  — owner-context, revision, citation, signed-delivery and append-only audit
  self-assessment packet; independent architecture review pending.
* [LF-Cohort-Content-Order-Architecture-Review.md](LF-Cohort-Content-Order-Architecture-Review.md) — rà soát ADR-0023 và hai bảng thứ tự của lớp; Pass with changes, chưa Freeze.
* [LF-Cohort-Owned-Content-Architecture-Review.md](LF-Cohort-Owned-Content-Architecture-Review.md) — rà soát ADR-0024, đã rút.
* [LF-Version-Activity-Media-Snapshot-Architecture-Review.md](LF-Version-Activity-Media-Snapshot-Architecture-Review.md)
  — approved Version Activity media snapshot architecture review.
* [LF-Course-Product-Architecture-Review.md](LF-Course-Product-Architecture-Review.md)
  — approved architecture review for Course Product CRUD documentation and
  Product-specific implementation readiness.
* [LF-Course-Product-Integrated-Architecture-Review.md](LF-Course-Product-Integrated-Architecture-Review.md)
  — approved and frozen integrated Product v2 phase-one review; supersedes
  LF-Course-Product-Items-Architecture-Review.md.
* [LF-Course-Product-Items-Architecture-Review.md](LF-Course-Product-Items-Architecture-Review.md)
  — superseded by LF-Course-Product-Integrated-Architecture-Review.md;
  retained for historical context only.
* [LF-Course-Product-Relations-Architecture-Review.md](LF-Course-Product-Relations-Architecture-Review.md)
  — approved architecture review for Course Product Relation attach, list and
  remove behavior inside Product management.
* [LF-Course-Cohort-Architecture-Review.md](LF-Course-Cohort-Architecture-Review.md)
  — approved Cohort binding, lifecycle, membership and legacy migration review.
* [LF-LiveClass-Cohort-Schedule-Architecture-Review.md](LF-LiveClass-Cohort-Schedule-Architecture-Review.md)
  — approved and frozen LiveClass recurring Cohort Schedule CRUD/Preview
  review; its deferred explicit-confirmation boundary is superseded by the
  Origin review below.
* [LF-LiveClass-Schedule-Session-Origin-Architecture-Review.md](LF-LiveClass-Schedule-Session-Origin-Architecture-Review.md)
  — approved and frozen immutable Schedule-occurrence to Session lineage,
  atomic confirmation and legacy-classification review.
* [LF-LiveClass-Cohort-Session-Architecture-Review.md](LF-LiveClass-Cohort-Session-Architecture-Review.md)
  — architecture review for Cohort-bound LiveClass Sessions.
* [LF-Course-Lesson-Multiple-Prerequisites-Architecture-Review.md](LF-Course-Lesson-Multiple-Prerequisites-Architecture-Review.md)
  — architecture review for multiple Lesson prerequisites.
* [LF-Bulk-Enrollment-Architecture-Review.md](LF-Bulk-Enrollment-Architecture-Review.md)
  — approved and frozen architecture review for Admin bulk Enrollment
  creation, re-enrollment and atomic-submission idempotency.
* [LF-Enrollment-Lifecycle-Architecture-Review.md](LF-Enrollment-Lifecycle-Architecture-Review.md)
  — approved and frozen review for single and atomic bulk Enrollment lifecycle
  transitions.
* [LF-Learning-Foundation-Database-Architecture-Review.md](LF-Learning-Foundation-Database-Architecture-Review.md)
  — approved Phase 3 Database/Architecture Review for the ten Learning
  Foundation physical contracts; Foundation is frozen and migration remains a
  separate authorization.
* [LF-Learning-Foundation-Phase-4C-Trigger-Specification.md](LF-Learning-Foundation-Phase-4C-Trigger-Specification.md)
  — review draft defining the 24-trigger semantics, error catalog, JSON paths
  and negative-test obligations before combined Phase 4B/4C authorization.
* [LF-Learning-Foundation-Phase-4C-Trigger-Static-Review.md](LF-Learning-Foundation-Phase-4C-Trigger-Static-Review.md)
  — static remediation passed, but disposable rehearsal is BLOCKED by the
  candidate `JSON_TABLE` dependency conflicting with the MariaDB 10.5 floor.
* [LF-Learning-Foundation-Phase-4E-Teacher-Judgment-Design.md](LF-Learning-Foundation-Phase-4E-Teacher-Judgment-Design.md)
  — Phase 4E design/readiness review for immutable Teacher Judgment source,
  default-deny authorization and end-to-end Learning projection preparation.
* [LF-Teacher-Judgment-Course-Scope-Amendment.md](LF-Teacher-Judgment-Course-Scope-Amendment.md)
  — Owner-approved 2026-10-11: teachers judge only competencies of the Framework
  Version their cohort's Course Version mapped; mapped ones first (option A).
* [LF-Learning-Foundation-Phase-4E-Course-Parent-Key-Prerequisite-Review.md](LF-Learning-Foundation-Phase-4E-Course-Parent-Key-Prerequisite-Review.md)
  — HIGH documentation review for four released Course composite parent keys
  required by tenant-safe Teacher Judgment source foreign keys.
* [LF-Learning-Foundation-Phase-4E-Runtime-Independent-Code-Review.md](LF-Learning-Foundation-Phase-4E-Runtime-Independent-Code-Review.md)
  — Gate 1 independent runtime/migration code review; PASS after four passes.
  The external Framework authoring surface passed Gate 2 on 2026-08-23 through
  recorded MariaDB HTTP/service evidence and Owner attestation.
* [LF-Learning-Gate-2-Independent-Review.md](LF-Learning-Gate-2-Independent-Review.md)
  — independent 0b re-validation of the Learning Framework authoring boundary;
  Gate 2 PASS with one documented wording risk.
* [LF-Schema-Drift-Trigger-Identity-Regression-Audit.md](LF-Schema-Drift-Trigger-Identity-Regression-Audit.md)
  — HIGH Existing-Feature Change audit for opt-in trigger identity enforcement
  in the shared schema-drift quality gate.

---

# Future Documents

* Release Checklist.
* Security Checklist.
* Performance Checklist.

Tài liệu Future chỉ được thêm khi scope, owner và usage đã rõ.

---

# Directory Rules

Thư mục này chứa checklist và quy trình xác minh implementation quality.

Thư mục này không:

* Định nghĩa Domain boundary.
* Thay đổi Source Of Truth.
* Tạo Architecture Principle hoặc Pattern.
* Thay thế ADR hoặc Architecture Review.
* Chứa table schema documentation.

Nếu quality review phát hiện xung đột kiến trúc, report vấn đề và quay lại
Governance hoặc ADR; không tự định nghĩa kiến trúc mới trong quality report.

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
* Unapproved review notes.
* Raw generated reports.

inside this directory.

Approved Quality, QA and Regression artifacts are allowed. Use a working
directory for temporary artifacts before review.
