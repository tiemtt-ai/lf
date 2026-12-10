# ADR-0031 — Learner Learning Results

Version: 1.3

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-10

Proposal Date: 2026-11-11

Approval Date: 2026-11-11

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0031-Learner-Learning-Results.md

Related ADRs:

* [ADR-0030 — Learner Course Delivery And Progress](ADR-0030-Learner-Course-Delivery-And-Progress.md): D5 để "Kết quả học tập" lại; ADR này làm phần đó
* [ADR-0025 — Assessment Simple Administration](ADR-0025-Assessment-Simple-Administration.md): D12 quyết định học viên thấy gì của bài làm
* [ADR-0002 — LiveClass Foundation](ADR-0002-LiveClass-Foundation.md): Attendance thuộc LiveClass

---

# Context

"Khóa học của tôi" có ô và mục menu "Kết quả học tập" nhưng đang khóa ("Sắp ra mắt",
[LF-Navigation § Tenant Website After Login](../business/LF-Navigation.md)). Owner muốn giao
diện học viên giống B2B thường của mk_v2; trang `learning-results-b2b` của mk_v2 có ba nhóm
(Khóa học, Lớp học, Bài thi), mỗi nhóm một thẻ tổng hợp, biểu đồ và bảng chi tiết.

LF đã có đủ dữ liệu, chỉ cần đọc:

* Course Progress và Lesson Progress (ADR-0030), Enrollment và hạn học.
* Session và Attendance của lớp; tỷ lệ chuyên cần đã tính ở "Lớp học của tôi"
  (có mặt hoặc đi muộn / buổi đã diễn ra).
* Ghi danh đề và lần làm bài của module Kiểm tra, với luật hiển thị D12.

Owner bảo "soạn luôn và làm luôn" (2026-11-11).

---

# Decision

## D1. Vị trí

`/my-courses?tab=results&view=courses|classes|exams`: thêm một tab của "Khóa học của tôi",
không mở route mới (Navigation Guardrails cố định nhóm route học viên). Ô "Kết quả học tập"
ở thanh danh mục và mục cùng tên trong menu Tài khoản mở trang này.

## D2. Nội dung từng nhóm

* **Khóa học** (Enrollment tự học, mọi nhóm Đang học / Đã hoàn thành / Hết hạn): thẻ tổng hợp
  gồm số khóa hoàn thành / tổng, bài đã học / tổng bài, thời gian học, lần học gần nhất. Bảng: khóa,
  trạng thái, bài đã học / tổng, tiến độ %, thời gian học, lần học gần nhất, liên kết tới khóa.
* **Lớp học** (Cohort seat đang hiện ở "Lớp học của tôi"): thẻ tổng hợp gồm tỷ lệ chuyên cần chung,
  số buổi có mặt, vắng, buổi đã diễn ra / tổng buổi. Bảng: lớp, khóa, trạng thái, buổi đã diễn
  ra / tổng, có mặt, vắng, chuyên cần %, liên kết tới chi tiết lớp (đã có danh sách từng buổi).
  Vắng = buổi đã diễn ra mà không có mặt / đi muộn.
* **Bài thi** (ghi danh đề, như "Bài thi của tôi"): thẻ tổng hợp gồm số đề đã nộp / tổng đề, số
  lần nộp, điểm trung bình của lần nộp gần nhất mà học viên được xem. Bảng: đề, trạng thái ghi
  danh, số lần nộp, lần gần nhất, cao nhất, ngày nộp gần nhất, liên kết tới kết quả. Lịch sử
  từng lượt vẫn ở "Đề thi của tôi".

Điểm hiện dạng `điểm / tối đa` và phần trăm, không quy về thang 10 như mk_v2.

## D3. Không lộ điểm chưa công bố

Mọi điểm, đạt / chưa đạt và trung bình chỉ dùng lần làm bài mà luật D12 (ADR-0025) cho học viên
xem điểm (`AssessmentLearnerService::visibility`). Lần làm chưa được xem hiện "Chưa công bố" và
không vào trung bình hay "cao nhất".

## D4. Phạm vi

* Chỉ dữ liệu của chính học viên trong tenant hiện tại, đúng phạm vi "Khóa học của tôi"
  (Enrollment `cancelled`, Cohort `draft`, seat đã rời lớp không hiện).
* Chỉ đọc; không bảng, cột hay migration mới.
* Chưa làm: biểu đồ, xuất Excel, lọc theo kỳ, "Hoạt động gần đây", chứng chỉ, điểm bài kiểm
  tra trong khóa (chờ Quiz Activity, ADR-0032).

---

# Consequences

* Học viên xem được kết quả mà không cần hỏi giáo viên; số liệu trùng với các trang đã có vì đọc
  cùng nguồn (`LearnerMyLearningService`, `AssessmentLearnerService`).
* `/learning-history` vẫn là trang riêng, chưa có nội dung (ngoài phạm vi).

# Approval

Owner duyệt 2026-11-11 ("soạn luôn và làm luôn").

# Implementation record — 2026-11-11

* `LearnerResultsService` (đọc), `LearnerMyLearningController::index` nhận `tab=results`,
  view `tenant/my-learning/results.blade.php`.
* Test: `LearnerMyLearningTest::test_learning_results_summarise_the_learners_courses_and_classes`,
  `AssessmentLearnerTest::test_learning_results_never_show_a_score_the_student_may_not_see_yet`.
* 2026-11-11: nhóm Bài thi thêm Quiz trong khóa, mỗi dòng một Enrollment + Activity
  ([ADR-0032](ADR-0032-Course-Quiz-Activity.md) D4); phần "chờ Quiz Activity" ở D4 đã xong.

# Amendment 1.1 — 2026-11-18 (Owner): "buổi đã diễn ra" là buổi `completed`

Trước đó `LearnerMyLearningService` tính cả buổi `live` và buổi còn `scheduled` nhưng đã qua
giờ kết thúc là "đã diễn ra". Hệ quả: lớp có buổi bị lỡ chưa ai huỷ vẫn hiện tiến độ 100%, và
buổi đang dạy kéo tỷ lệ chuyên cần xuống trước khi có kết quả. Từ 2026-11-18:

* Buổi đã diễn ra = Session `completed`. Buổi `live`, buổi `scheduled` (kể cả đã qua giờ) vẫn
  nằm trong tổng số buổi nhưng chưa tính là đã học.
* Có mặt / đi muộn chỉ đếm ở buổi `completed`, nên tỷ lệ chuyên cần luôn so trên cùng tập buổi.
* Áp dụng cho "Lớp học của tôi", chi tiết lớp và nhóm Lớp học của Kết quả học tập (cùng một
  nguồn). Không đổi dữ liệu, không đổi Course Progress của ADR-0030.
* Test: `LearnerMyLearningTest::test_classes_show_attendance_against_sessions_held_and_the_next_session`.

---

# Amendment 1.2 — 2026-12-02 (Owner, theo ADR-0036 Amendment 1.14): điểm chính thức

Thẻ tổng hợp **Bài thi** tính điểm trung bình từ **điểm chính thức** của mỗi đề (lượt cao nhất
đã chấm xong mà học viên được xem, ADR-0036 D9.7), thay cho lần nộp gần nhất. Cột "Cao nhất" của
bảng đổi tên thành "Điểm chính thức" và chỉ lấy lượt đã chấm xong; cột "Lần gần nhất" giữ nguyên.
Luật D3 (không lộ điểm chưa công bố) giữ nguyên.

# Amendment 1.3 — 2026-12-10 (Owner, theo ADR-0036 Amendment 1.22): xếp loại

Đề có thang xếp loại thì cột "Lần gần nhất" và "Điểm chính thức" của bảng Bài thi ghi thêm nhãn
sau điểm ("6 / 10 (60%) · Trung bình"). Chỉ hiện, không đổi cách tính; luật D3 giữ nguyên: nhãn
chỉ hiện khi điểm đã được hiện.

## Owner

Architecture Team

## Primary Consumers

* Developer
* Reviewer
* AI Agent
