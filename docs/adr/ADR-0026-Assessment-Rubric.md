# ADR-0026 — Assessment Rubric

Version: 1.1

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-11

Proposal Date: 2026-11-06

Approval Date: 2026-11-06

Approved By: LearnForge Architecture Owner

Document Path: adr/ADR-0026-Assessment-Rubric.md

Related ADRs:

* [ADR-0003 — Assessment Foundation](ADR-0003-Assessment-Foundation.md) — ADR này sửa thời điểm chụp rubric
* [ADR-0025 — Assessment Simple Administration](ADR-0025-Assessment-Simple-Administration.md) — ADR này mở lại phần rubric đang hoãn

Related Specification:

* [LF-Assessment-Rubric-Proposal](../quality/LF-Assessment-Rubric-Proposal.md) — đề xuất, Owner chọn "như đề xuất" ngày 2026-11-06
* [LF-Core-Assessment](../core/LF-Core-Assessment.md)
* [database/assessment](../database/assessment/README.md)

---

# Context

Module Kiểm tra (ADR-0025) chấm câu tự luận và câu nói bằng một ô điểm và nhận
xét. Owner muốn chấm theo **tiêu chí** (ví dụ Nội dung, Bố cục, Ngôn ngữ), như
các kỳ thi viết và nói thường dùng. ADR-0025 hoãn `rubrics` và `rubric_items`.
Thiết kế đích của ADR-0003 chưa có người tạo, chưa nói rubric gắn vào đâu, và
chụp rubric "khi bắt đầu chấm", trong khi ADR-0025 đã chụp toàn bộ câu hỏi vào
phiên bản đề lúc xuất bản.

Owner duyệt đề xuất ngày 2026-11-06, chọn đúng bốn đề xuất ở mục "Cần Owner
chốt".

---

# Decision

## D1 — Rubric là mẫu dùng lại của tenant, có người tạo

* `core_assessment_rubrics` (tên, mô tả, kỹ năng, tổng điểm, trạng thái, người
  tạo) và `core_assessment_rubric_items` (tên tiêu chí, mô tả cách cho điểm,
  điểm tối đa, thứ tự).
* Trạng thái `active` / `archived`. Không có `draft`: tiêu chí được kiểm khi
  lưu (ít nhất một tiêu chí, mỗi tiêu chí điểm tối đa > 0).
* `total_points` là tổng điểm tối đa các tiêu chí, service tính khi lưu.
* Rubric đang gắn vào câu hỏi không xoá được, chỉ lưu trữ. Rubric lưu trữ không
  gắn mới được; câu đã gắn vẫn giữ.

## D2 — Quyền

> **Thay bởi ADR-0041 D9 (2026-12-11)** ở phần "dùng được": giáo viên dùng tiêu chí
> của mình và tiêu chí được chia sẻ cho cả trung tâm hoặc cho mình; tiêu chí mới mặc
> định Chỉ mình tôi. Tiêu chí của quản trị lúc chuyển nhận Cả trung tâm.

* Admin (`customer_admin`) thấy, sửa, lưu trữ mọi rubric của tenant.
* Giáo viên sửa rubric của mình; **dùng được** rubric của mình và rubric do
  admin tạo (bộ tiêu chí chuẩn của trung tâm). Không thấy rubric của giáo viên
  khác.
* "Do admin tạo" xét theo vai trò hiện tại của người tạo
  (`users.role = customer_admin`), không lưu thêm cờ.
* Học viên không thấy trang Tiêu chí chấm.

## D3 — Gắn vào câu tự luận và câu nói

`core_assessment_questions.rubric_id` (NULL được), chỉ cho `essay` và
`speaking`, rubric cùng tenant. Đổi hay bỏ rubric của câu không ảnh hưởng phiên
bản đề đã xuất bản.

## D4 — Chụp rubric khi xuất bản đề

Sửa quy tắc "Rubric Snapshot" của ADR-0003: rubric và tiêu chí được chụp **khi
xuất bản phiên bản đề**, vào `core_assessment_quiz_version_questions.rubric_snapshot`,
cùng transaction với snapshot nội dung câu. Mọi học viên cùng phiên bản bị chấm
theo đúng một bộ tiêu chí. Nguyên tắc gốc giữ nguyên: sửa rubric sau đó không
làm đổi bài đã chấm hay đề đã xuất bản; chấm và xem lại chỉ đọc snapshot.

## D5 — Chấm theo tiêu chí và quy đổi điểm

* Câu có `rubric_snapshot`: giáo viên nhập điểm từng tiêu chí,
  `0 ≤ điểm ≤ max_points` của tiêu chí; phải đủ mọi tiêu chí. Nhận xét chung
  giữ nguyên.
* Điểm câu = (tổng điểm tiêu chí ÷ `total_points` của snapshot) ×
  `answers.max_score`, làm tròn 2 chữ số. Một rubric dùng được cho câu có điểm
  bất kỳ trong đề.
* Điểm từng tiêu chí lưu ở `core_assessment_gradings.rubric_result`; `score`
  vẫn là điểm câu sau quy đổi, nên tổng bài, danh sách kết quả và thống kê
  không đổi cách tính. Chấm lại là dòng mới như ADR-0025 D11.
* Câu không có rubric chấm như hiện nay.

## D6 — Học viên thấy điểm từng tiêu chí

Khi phiên bản cho học viên xem điểm câu (theo `show_result_mode`), học viên
thấy thêm tên tiêu chí, điểm đạt / điểm tối đa và nhận xét. `hidden` thì không
thấy gì như hiện nay.

## D7 — Giao diện

Menu Kiểm tra có thêm mục **Tiêu chí chấm** (admin và giáo viên): danh sách,
thêm / sửa trong popup với danh sách tiêu chí, lưu trữ. Form câu hỏi có ô chọn
rubric khi dạng câu là tự luận hoặc nói. Trang chấm hiện ô điểm từng tiêu chí và
tổng sau quy đổi.

---

# Thay đổi so với ADR-0003 và ADR-0025

| Trước | ADR-0026 |
| --- | --- |
| ADR-0025: `rubrics`, `rubric_items` hoãn | Có, giai đoạn này |
| ADR-0003: rubric có `draft`, `metadata` | Chỉ `active` / `archived`; bỏ `metadata`; thêm `created_by` |
| ADR-0003: chụp rubric khi bắt đầu chấm, lưu trên grading | Chụp khi xuất bản đề, lưu trên `quiz_version_questions` |
| ADR-0003: grading có `rubric_id`, `rubric_snapshot`, `rubric_result` | Chỉ thêm `rubric_result`; snapshot đã có ở phiên bản đề |

Phần còn lại của ADR-0003 và ADR-0025 giữ nguyên. Phân công chấm, AI chấm theo
rubric vẫn hoãn.

---

# Consequences

* Bảng mới: `core_assessment_rubrics`, `core_assessment_rubric_items`. Cột mới:
  `core_assessment_questions.rubric_id`,
  `core_assessment_quiz_version_questions.rubric_snapshot`,
  `core_assessment_gradings.rubric_result`. Dữ liệu cũ có NULL ở cột mới, không
  cần chuyển đổi.
* Cập nhật: database docs 5 bảng và README miền, `LF-Core-Assessment.md`,
  LF-INDEX, Manifest, ADR README; `LF-SCHEMA-CONTRACT.json`
  sau migration.
* Route và menu mới ở khu admin và giáo viên: rà soát HIGH theo
  [LF-Regression-Audit](../quality/LF-Regression-Audit.md).
* Điểm quy đổi có thể lệch 0,01 so với phép chia chính xác do làm tròn; điểm
  câu luôn trong `[0, max_score]`.

---

# Alternatives Rejected

* **Chụp khi bắt đầu chấm (ADR-0003)**: hai học viên cùng phiên bản có thể bị
  chấm theo hai bộ tiêu chí khác nhau nếu rubric bị sửa giữa chừng; thêm một
  cột snapshot trên mỗi lần chấm.
* **Bắt điểm câu bằng tổng rubric**: một rubric chỉ dùng được cho câu đúng một
  mức điểm; sửa điểm câu trong đề sẽ phải sửa rubric.
* **Rubric của giáo viên dùng chung cho mọi giáo viên**: trái ADR-0025 (chia sẻ
  giữa giáo viên là giai đoạn 2).
* **Mức mô tả theo từng mức điểm trong tiêu chí**: chưa cần; mô tả tiêu chí đủ
  để hướng dẫn chấm. Làm sau nếu cần.

---

# Owner Decisions (2026-11-06)

* Giáo viên dùng rubric của mình và rubric do admin tạo.
* Học viên thấy điểm từng tiêu chí.
* Quy đổi điểm theo điểm của câu trong đề.
* Tên menu: "Tiêu chí chấm".

---

# Owner Approval

```text
Role: LearnForge Architecture Owner
Date: 2026-11-06
Decision: Approved
```

Owner chọn các quyết định trên trong hội thoại ngày 2026-11-06, rồi duyệt văn
bản ADR này cùng database docs và
[LF-Assessment-Rubric-Architecture-Review](../quality/LF-Assessment-Rubric-Architecture-Review.md)
("Duyệt, làm luôn") cùng ngày.

---

# Amendment 1.1 — Danh mục cho bộ tiêu chí chấm (Approved 2026-12-06, đã triển khai 2026-12-06)

Owner duyệt ngày 2026-12-06 ("Duyệt như đề xuất"), chọn đúng ba đề xuất ở mục
"Questions for the Owner". D1–D7 đã triển khai từ 2026-11-06; amendment này
chưa có migration và code: còn chờ database docs được duyệt và rà kiến trúc
([LF-Assessment-Rubric-Category-Architecture-Review](../quality/LF-Assessment-Rubric-Category-Architecture-Review.md)).

## Context

Khách hàng của LF gồm trường lớp 1–12, sinh viên và trung tâm, dạy cả môn văn
hoá chứ không chỉ ngoại ngữ. Bộ tiêu chí chấm dùng cho câu Tự luận và Nói ở mọi
môn: nghị luận Ngữ văn, lời giải Toán, câu tự luận Lịch sử, đọc diễn cảm ở tiểu
học.

Owner hỏi ngày 2026-12-06 khi rà Tiêu chí chấm: nhãn Kỹ năng (Đọc, Nghe, Viết,
Nói, Khác) chỉ hợp với ngoại ngữ và Ngữ văn. Các môn khác để trống hoặc chọn
"Khác", nên trường nhiều môn không tìm được bộ tiêu chí theo môn. Owner chọn
hướng: bộ tiêu chí gắn được **Danh mục hoặc Kỹ năng**, hai nhãn độc lập.

## Hiện trạng (kiểm trong code ngày 2026-12-06)

* `core_assessment_rubrics` có `skill_type` (NULL được) và không có danh mục.
* Danh sách Tiêu chí chấm lọc theo từ khoá, trạng thái, kỹ năng.
* Ô chọn tiêu chí ở form câu hỏi (`AssessmentRubricService::options`) liệt kê
  mọi bộ `active` người dùng được dùng, xếp theo tên; không lọc theo kỹ năng
  hay danh mục.
* Câu hỏi, ngữ liệu, đề đã có `category_id`. Danh mục chỉ để sắp xếp và lọc
  ([core_assessment_categories](../database/assessment/core_assessment_categories.md));
  chỉ quản trị quản lý, giáo viên chọn danh mục `active`. Lọc theo danh mục ở
  Câu hỏi, Ngữ liệu, Đề / Bài tập lấy đúng danh mục được chọn, không gồm danh
  mục con.

## Quyết định

### D8.1 — Cột danh mục của bộ tiêu chí

* Thêm `core_assessment_rubrics.category_id` BIGINT UNSIGNED NULL; khoá ngoại
  kép `(category_id, customer_id)` → `core_assessment_categories(id,
  customer_id)` như câu hỏi, ngữ liệu, đề; `INDEX (customer_id, category_id)`.
* NULL nghĩa là bộ tiêu chí dùng chung, không thuộc môn nào. Dữ liệu cũ giữ
  NULL, không cần chuyển đổi.

### D8.2 — Hai nhãn độc lập, chỉ để sắp xếp và lọc

* Danh mục và Kỹ năng đều không bắt buộc. Một bộ tiêu chí có thể có cả hai, một
  trong hai, hoặc không có nhãn nào. Ví dụ: "Viết đoạn văn TOPIK" (Tiếng Hàn ›
  TOPIK I, Viết); "Trình bày lời giải Hình học" (Toán › Lớp 6, không kỹ năng);
  "Thuyết trình chung" (không danh mục, Nói).
* Danh mục **không** giới hạn bộ tiêu chí gắn được vào câu nào. D3 giữ nguyên:
  câu Tự luận và Nói chọn được mọi bộ `active` người dùng được dùng (D2).

### D8.3 — Form tiêu chí chấm

* Thêm ô **Danh mục** (không bắt buộc), cùng ô chọn hiện đường dẫn như form câu
  hỏi ("Toán › Lớp 6").
* Chỉ chọn mới danh mục `active`. Danh mục đang gắn vẫn được giữ khi đã lưu
  trữ, như câu hỏi.
* Ai sửa được bộ tiêu chí thì đặt được danh mục (D2 không đổi).

### D8.4 — Danh sách Tiêu chí chấm

* Thêm bộ lọc **Danh mục** cạnh bộ lọc Kỹ năng. Kết hợp được cả hai.
* Lọc lấy đúng danh mục được chọn, không gồm danh mục con, cùng cách với Câu
  hỏi, Ngữ liệu, Đề / Bài tập.
* Đường dẫn danh mục hiện thành dòng phụ dưới tên bộ tiêu chí, không thêm cột.
  Trang xem bộ tiêu chí (chỉ đọc) cũng ghi danh mục.

### D8.5 — Form câu hỏi ưu tiên bộ cùng danh mục

Ô chọn tiêu chí đưa lên đầu các bộ có cùng danh mục với câu, tiếp theo là các
bộ dùng chung (không danh mục), còn lại xếp sau; trong mỗi nhóm vẫn xếp theo
tên. Mọi bộ vẫn chọn được. Câu chưa có danh mục thì giữ thứ tự theo tên.

### D8.6 — Trang Danh mục

* Danh mục đang được bộ tiêu chí dùng không xoá cứng được (khoá ngoại
  `RESTRICT`), chỉ lưu trữ, như câu hỏi, ngữ liệu, đề.
* Cột "Đang dùng", popup Sửa danh mục và thông báo chặn xoá thêm số bộ tiêu chí
  ("2 bộ tiêu chí").

### D8.7 — Không đổi

* Snapshot khi xuất bản (D4): danh mục không được chụp vào `rubric_snapshot`.
* Chấm và quy đổi điểm (D5), những gì học viên thấy (D6).
* Phân công chấm của ADR-0027 vẫn theo danh mục của câu và đề, không theo danh
  mục của bộ tiêu chí.
* Quyền (D2).

## Consequences

* Schema: một cột NULL, một khoá ngoại kép, một index trên
  `core_assessment_rubrics`. Không đổi bảng khác.
* Tài liệu cần cập nhật sau khi duyệt:
  * database docs `core_assessment_rubrics` (lên 2.1);
  * quan hệ trong `core_assessment_categories` và README miền;
  * `LF-Core-Assessment.md`, hướng dẫn nghiệp vụ, ADR README, LF-INDEX;
  * `LF-SCHEMA-CONTRACT.json` sau migration.
* Khoá ngoại kép phải kiểm trên MariaDB 11.4 tạm (SQLite bỏ qua CHECK và một
  phần ràng buộc), chạy `php artisan schema:drift`.
* Không thêm route. Đổi form, bộ lọc và màn Danh mục: rà soát mức MEDIUM theo
  [LF-Regression-Audit](../quality/LF-Regression-Audit.md) (tenant isolation
  của khoá ngoại kép, quyền giáo viên chỉ chọn danh mục `active`).

## Alternatives Rejected

* **Thay Kỹ năng bằng Danh mục.** Mất nhãn kỹ năng ngoại ngữ đang dùng (Viết,
  Nói) và bộ lọc Kỹ năng đã có ở danh sách Tiêu chí chấm.
* **Danh mục bắt buộc.** Bộ tiêu chí dùng chung cho nhiều môn (thuyết trình,
  trình bày) không có chỗ.
* **Một bộ tiêu chí thuộc nhiều danh mục (bảng nối).** Phức tạp hơn nhu cầu;
  câu hỏi, ngữ liệu, đề cũng chỉ có một danh mục; bộ dùng chung để trống danh
  mục.
* **Chỉ cho chọn bộ cùng danh mục với câu.** Trái nguyên tắc "Danh mục chỉ để
  sắp xếp và lọc"; chặn bộ dùng chung và bộ của danh mục cha.
* **Lọc danh mục gồm cả danh mục con.** Khác cách lọc của Câu hỏi, Ngữ liệu,
  Đề / Bài tập; nếu cần thì đổi cho cả bốn trang trong một quyết định riêng.

## Questions for the Owner

1. Lọc theo danh mục cha có gồm danh mục con không? Đề xuất: **không**, giống
   các trang khác (D8.4).
2. Ưu tiên bộ cùng danh mục ở form câu hỏi (D8.5) làm cùng đợt hay để sau? Đề
   xuất: **cùng đợt**, vì phần này nhỏ.
3. Danh mục ở danh sách hiện dưới tên hay thành cột riêng? Đề xuất: **dòng phụ
   dưới tên** (D8.4).

## Owner Decisions 1.1 (2026-12-06)

* Lọc danh mục cha không gồm danh mục con.
* Ưu tiên bộ cùng danh mục ở form câu hỏi làm cùng đợt.
* Danh mục hiện thành dòng phụ dưới tên bộ tiêu chí.

## Các bước sau khi duyệt

Theo quy trình ADR → Database docs → Review → Migration → Implementation →
Testing trong `AGENTS.md`: cập nhật database docs và để Owner duyệt, rà kiến
trúc, rồi mới tạo migration và code.

## Owner Approval 1.1

```text
Role: LearnForge Architecture Owner
Date: 2026-12-06
Decision: Approved
```

## Implementation record 1.1 — 2026-12-06

* Database docs `core_assessment_rubrics` 2.1, `core_assessment_categories` 2.4
  và [bản rà kiến trúc](../quality/LF-Assessment-Rubric-Category-Architecture-Review.md)
  (PASS) được Owner duyệt cùng ngày.
* Migration `2026_12_06_000100_add_category_to_assessment_rubrics`: cột
  `category_id`, index `idx_asm_rb_category`, khoá ngoại kép
  `fk_asm_rb_category` (RESTRICT). Kiểm lên / rollback / lên trên MariaDB 11.4
  tạm; khoá ngoại chặn gắn danh mục của tenant khác; `schema:drift` sạch.
* `AssessmentRubricService`: `save()` kiểm danh mục (`active`, cùng tenant, giữ
  danh mục đang gắn); `options()` xếp theo nhóm khi biết danh mục của câu (D8.5).
* `AssessmentRubricController`: bộ lọc Danh mục (đúng danh mục, không gồm con),
  đường dẫn dưới tên bộ, ô Danh mục trong form, đường dẫn trong popup Xem.
* Form câu hỏi: ô Tiêu chí chấm sắp lại khi đổi Danh mục, giữ lựa chọn.
* `AssessmentCategoryService::USAGE_TABLES` gồm `rubrics`: trang Danh mục đếm và
  chặn xoá (D8.6).
* Test: `AssessmentRubricTest::test_a_rubric_sits_in_a_category_to_sort_and_filter_only`;
  `AssessmentRubricTest`, `AssessmentCategoryManagementTest` chạy cả SQLite và
  MariaDB 11.4.

---

## Owner

Architecture Team

## Primary Consumers

* Developer
* Reviewer
* AI Agent
