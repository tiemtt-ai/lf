# ADR-0032 — Course Quiz Activity

Version: 1.3

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-08

Proposal Date: 2026-11-11

Approval Date: 2026-11-11

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0032-Course-Quiz-Activity.md

Related ADRs:

* [ADR-0025 — Assessment Simple Administration](ADR-0025-Assessment-Simple-Administration.md): phiên bản đề bất biến, lần làm bài, luật hiển thị D12
* [ADR-0027 — Assessment Grader Assignment And Essay Files](ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md): ai chấm bài
* [ADR-0012 — Course Template Published Version Snapshot](ADR-0012-Course-Template-Published-Version-Snapshot.md): Version Activity bất biến
* [ADR-0030 — Learner Course Delivery And Progress](ADR-0030-Learner-Course-Delivery-And-Progress.md): trang bài học, `CourseProgressRecorder`
* [ADR-0031 — Learner Learning Results](ADR-0031-Learner-Learning-Results.md): D4 để điểm bài kiểm tra trong khóa lại cho ADR này
* [ADR-0036 — Assessment Universal Platform](ADR-0036-Assessment-Universal-Platform.md): Bài thi tổ hợp (D5), đợt 3D-2 (Amendment 1.3)

---

# Context

Activity loại `quiz` đã có ở Template: giáo viên chọn đề qua popup (Quiz Picker
Amendment 2026-11-10), cột `assessment_quiz_id` lưu đề. Nhưng:

* Publish chặn mọi Template có Quiz (`activity_quiz_unavailable`), vì chưa có
  cách gắn đề bất biến vào Version Activity. `assessment_quiz_id_snapshot` chỉ là
  cột dự phòng, không khóa ngoại.
* `core_assessment_attempts` đã có `enrollment_id`, `product_id`,
  `template_version_id`, `version_activity_id` (nullable, chưa khóa ngoại) và
  CHECK "đúng một nguồn quyền", nhưng `AssessmentAttemptService::start` chỉ nhận
  ghi danh đề và luôn dùng phiên bản hiện hành của đề.
* `CourseProgressRecorder` bỏ qua Activity `quiz`; trang bài học hiện "chưa hỗ trợ".

Owner chốt 2026-11-11: số lượt làm theo `max_attempts` của phiên bản đề được chốt
khi xuất bản khóa; "đạt" dùng ngưỡng hoàn thành của Activity, không dùng
`pass_score_percentage` của đề.

---

# Decision

## D1. Chốt phiên bản đề khi xuất bản khóa

* Publish Template đọc đề của Activity: cùng tenant, `status = published`, có
  `current_version_id`. Đề `draft` hoặc `archived` chặn publish
  (`activity_quiz_unavailable` đổi nghĩa thành "đề không dùng được").
* Version Activity lưu `assessment_quiz_id_snapshot` và cột mới
  `assessment_quiz_version_id_snapshot` = `current_version_id` lúc publish. Phiên
  bản phải thuộc đúng đề (ứng dụng kiểm).
* Đề xuất bản lại sau đó không đổi khóa đã publish; khóa dùng phiên bản mới khi
  Template publish Version mới. Đề bị lưu trữ sau khi khóa publish không làm hỏng
  khóa: phiên bản đã chốt vẫn bất biến và vẫn làm được (lưu trữ chỉ đóng ghi danh).
* Quiz Activity không được là bài học thử (`is_preview = 0`): làm bài cần Enrollment.
* `completion_rule = pass` không đi cùng đề có `show_result_mode = hidden`
  (publish chặn), vì "Hoàn thành" sẽ lộ kết quả đạt mà học viên không được xem.

## D2. Nguồn quyền là Enrollment

* Lần làm bài trong khóa có `enrollment_id`, `product_id`,
  `template_version_id`, `version_activity_id`; `quiz_registration_id` NULL.
  `quiz_id` / `quiz_version_id` lấy từ Version Activity, không từ phiên bản hiện
  hành của đề.
* **Bắt đầu** cần: Enrollment của chính học viên, `VersionActivityAccessService`
  và `VersionLessonAccessService` cho phép (đúng các luật mở khóa, hạn học, cửa
  sổ theo buổi đang dùng cho Activity khác). Trong một transaction: khóa dòng
  Enrollment (`lockForUpdate`); có lần `in_progress` của cùng Enrollment +
  Activity thì trả lại lần đó; nếu không, đếm lần đã làm, kiểm
  `< max_attempts` của phiên bản đã chốt, tạo lần mới `attempt_no = đã làm + 1`.
* **Trả lời / nộp** lần đang làm chỉ cần đúng chủ và còn hạn (`deadline_at`,
  `assessment:close-overdue` vẫn áp dụng), để hết hạn học giữa chừng không làm mất
  bài. Enrollment `cancelled` thì không trả lời / nộp được nữa.
* Đề trong khóa không hiện ở "Bài thi của tôi" và không dùng ghi danh;
  `exhaustUsedUp` (ADR-0025 D8a) không áp dụng.

## D3. Hoàn thành Activity

`CourseProgressRecorder` là nơi ghi duy nhất (ADR-0030). Ánh xạ sang
`core_course_activity_progress.completion_rule`:

| Version Activity | Activity Progress | Hoàn thành khi |
| --- | --- | --- |
| `submit` | `submitted` | một lần làm đã chấm xong (`graded`); Quiz tự chấm được chấm ngay khi nộp. Trước 2026-11-18: nộp là hoàn thành ([ADR-0022 Amendment 1.3, Đợt 3](ADR-0022-Course-Type-On-Template.md#đợt-3--tính-vào-điểm-danh-và-học-bù)) |
| `pass` | `passed` | một lần `graded` có `score_percentage >= completion_threshold` của Activity |
| `manual` | `manual` | học viên bấm "Đánh dấu hoàn thành" (như Activity khác) |

* Gọi recorder khi nộp và khi chấm xong (cả chấm lại). `attempt_count`,
  `score`, `max_score`, `passed` của Activity Progress lấy từ lần `graded` có
  `score_percentage` cao nhất; `passed` so với ngưỡng của Activity.
* Đã hoàn thành thì không thu hồi khi chấm lại ra điểm thấp hơn (giống các Activity
  khác: tiến độ chỉ tăng). `pass_score_percentage` của đề vẫn chỉ quyết định cột
  `passed` của chính lần làm bài.
* `recalculate` tính cả Activity `quiz`; khóa có Quiz chỉ hoàn thành khi Quiz
  bắt buộc hoàn thành.

## D4. Học viên thấy gì

* Trang bài học: thẻ Quiz có tên đề, số câu, thời lượng, lượt đã dùng / tối đa,
  nút "Làm bài" / "Làm tiếp" / "Hết lượt", và các lần đã nộp. Điểm, đáp án, nhận
  xét theo luật D12 của **phiên bản đã chốt** (`AssessmentLearnerService::visibility`).
* Trang làm bài và trang kết quả dùng lại giao diện module Kiểm tra; nút quay lại
  về bài học. Quyền đọc lần làm bài: `user_id` là học viên đang đăng nhập.
  *Khóa Theo lớp: nút quay lại về buổi trên trang lớp, xem Amendment 1.2.*
* "Kết quả học tập" (ADR-0031): nhóm Bài thi thêm các Quiz trong khóa, mỗi dòng một
  Enrollment + Activity, ghi tên khóa; vẫn chỉ dùng điểm được xem (ADR-0031 D3).

## D5. Chấm bài

Như ADR-0027: người tạo đề, người có phạm vi chấm của đề, người được phân công,
`customer_admin`. Không mở thêm cho giáo viên của lớp. Danh sách chấm hiện nguồn
"Khóa học: tên khóa" cho lần làm trong khóa.

## D6. Cơ sở dữ liệu

Chi tiết trong Database Docs (Amendment 2026-11-11, Approved):

* `core_course_template_version_activities`: thêm `assessment_quiz_version_id_snapshot`;
  `UNIQUE (id, customer_id)`; FK tenant tới đề và phiên bản đề; CHECK Quiz có đủ
  cả hai, Activity khác không có.
* `core_course_template_activities`: FK tenant `assessment_quiz_id` → đề.
* `core_assessment_attempts`: FK tenant tới Enrollment và Version Activity, FK tới
  Product và Template Version; CHECK ngữ cảnh khóa học đủ khi có `enrollment_id`
  và rỗng khi có `quiz_registration_id`; UNIQUE số lượt và một lần `in_progress`
  cho mỗi Enrollment + Activity.
* `core_course_activity_progress`: không đổi schema (đã có `submitted`, `passed`,
  `score`, `max_score`, `attempt_count`).

Dữ liệu dev hiện không có Version Activity `quiz` và không có lần làm bài gắn
khóa học, nên migration không cần chuyển dữ liệu.

## D7. Chưa làm

Điểm Quiz vào chứng chỉ, Quiz theo buổi học của lớp có giáo viên mở / đóng, làm
lại cả khóa, đổi đề của khóa đã publish (cần Version mới).

---

# Alternatives rejected

* **Dùng phiên bản hiện hành của đề lúc học viên bắt đầu:** khóa đã publish sẽ đổi
  nội dung theo đề, trái ADR-0012.
* **Tạo ghi danh đề ẩn cho mỗi Enrollment:** hai nguồn sự thật cho quyền và lượt,
  phải đồng bộ hạn học / hủy Enrollment.
* **Ngưỡng `pass_score_percentage` của đề:** Owner chọn ngưỡng của Activity.

# Consequences

* Template có Quiz publish được; khóa đã publish giữ đúng đề đã duyệt.
* Lượt làm của khóa và của ghi danh đề tách nhau: cùng một đề có thể vừa ở "Bài thi
  của tôi" vừa ở trong khóa, mỗi nơi tính lượt riêng.
* Đề đã được khóa dùng không xóa được (đã có luật chỉ xóa đề chưa từng xuất bản;
  FK giữ thêm).

# Questions for the Owner

Owner duyệt ADR và Database Docs Amendment 2026-11-11 ("anh duyệt"), gồm ba quy định thêm ở D1 và D5. Đã chốt trước đó: lượt theo `max_attempts` của phiên bản đã chốt; "đạt" theo
ngưỡng Activity.

# Implementation outline (sau khi duyệt)

1. Migration theo D6 (kiểm trên MariaDB 11.4 tạm), cập nhật schema contract.
2. Publish: kiểm đề, chốt phiên bản, chặn `is_preview` / `pass` + `hidden`.
3. `AssessmentAttemptService::startForActivity`; quyền đọc theo `user_id`.
4. `CourseProgressRecorder::quizChanged` gọi khi nộp / chấm xong.
5. Trang bài học, trang làm bài, danh sách chấm, "Kết quả học tập".
6. Test feature + `tests/Integration/*MariaDb*` cho CHECK / UNIQUE / khóa đồng thời.

# Implementation record — 2026-11-11

* Migration `2026_11_11_000100_bind_course_quiz_activities` (D6); kiểm up / down trên MariaDB 11.4 tạm;
  `LF-SCHEMA-CONTRACT.json` thêm cột, chỉ mục, khóa ngoại, CHECK mới.
* Publish: `CourseTemplatePublishGraphValidator` (`activity_quiz_unavailable`, `activity_quiz_rules`),
  `CourseTemplatePublishingService` chốt `current_version_id` dưới shared lock.
* `AssessmentAttemptService::startForActivity`; `courseProgress` gọi
  `CourseProgressRecorder::quizChanged` sau commit (bắt đầu, nộp, chấm, chấm lại).
* `LearnerCourseQuizService` (quyền, thẻ Quiz), route `student.courses.activities.attempts.store`,
  thẻ Quiz ở trang bài học, trang kết quả quay về bài học, nguồn "Khóa học" ở danh sách chấm,
  nhóm Bài thi của "Kết quả học tập".
* Trang làm bài và trang kết quả của Quiz trong khóa có link quay về bài học và không làm sáng
  menu "Bài đánh giá". `CourseProgressRecorder::recalculate` ghi `assessment_completed` /
  `assessment_total` của `core_course_progress` = số Quiz Activity bắt buộc đã hoàn thành / tổng.
* Test: `tests/Feature/CourseQuizActivityTest.php`,
  `CourseTemplatePublishingTest::test_a_quiz_activity_publishes_with_the_quiz_version_current_at_publish`,
  `tests/Integration/CourseQuizActivityMariaDbTest.php`.

# Amendment 1.1 — Nhãn Đạt / Chưa đạt (Approved 2026-11-19, đã triển khai 2026-11-19)

Owner duyệt ngày 2026-11-19. Căn cứ: "Nghiệp vụ luồng học tập lớp MK" mục 3.1 (trạng thái
Quiz: Chờ giáo viên chấm, Đạt kèm điểm, Chưa đạt kèm điểm và mức cần đạt, nút Làm lại). Không
đổi schema. Owner cho code ngày 2026-11-19; xem Implementation record 1.1 cuối amendment.

## Hiện trạng (kiểm trong code ngày 2026-11-19)

* Thẻ Quiz ở trang bài học hiện mỗi lần đã nộp với điểm và phần trăm, hoặc "Chờ chấm"; không
  có Đạt / Chưa đạt, không có mức cần đạt.
* Trang kết quả của một lần làm (`tenant/assessments/result.blade.php`) hiện Đạt / Chưa đạt
  theo cột `passed` của lần làm, tức theo `pass_score_percentage` của đề. Tiến độ khóa học
  xét theo `completion_threshold` của Activity (D3, Owner chốt 2026-11-11). Hai ngưỡng khác
  nhau thì học viên có thể thấy "Đạt" ở trang kết quả trong khi Quiz của bài học chưa hoàn
  thành.

## Quyết định

* **Một ngưỡng trong khóa học.** Với lần làm có `version_activity_id` (làm trong khóa học),
  mọi nhãn Đạt / Chưa đạt mà học viên thấy đều so `score_percentage` với
  `completion_threshold` của Activity, cả ở thẻ Quiz lẫn trang kết quả. Cột `passed` của lần
  làm không đổi (vẫn theo ngưỡng của đề, D3) và không hiện cho lần làm trong khóa học. Bài thi
  độc lập ngoài khóa học giữ như hiện nay.
* **Activity `pass`.** Mỗi lần đã chấm (`graded`) hiện "Đạt · điểm (phần trăm)" hoặc "Chưa đạt
  · điểm (phần trăm) · cần đạt X%". Đầu thẻ hiện kết quả của lần có `score_percentage` cao
  nhất, vì đó là lần được tính (D3). Chưa đạt mà còn lượt thì nút "Làm lại" như hiện nay; hết
  lượt thì "Đã hết lượt làm bài".
* **Activity `submit`.** Không hiện Đạt / Chưa đạt, vì khóa học không đặt ngưỡng; giữ điểm
  như hiện nay.
* **Chờ chấm.** Lần làm chưa `graded` hiện "Chờ giáo viên chấm", không có nhãn đạt.
* **Không lộ kết quả.** Nhãn chỉ hiện khi học viên được xem điểm của lần làm đó theo D12
  (`AssessmentLearnerService::visibility()['score']`). Không được xem điểm thì không có nhãn,
  kể cả khi đã chấm.
* "Kết quả học tập" (ADR-0031) không đổi trong amendment này.

## Implementation record 1.1 — 2026-11-19

* `App\Support\CourseQuizVerdict::of()`: nhãn chỉ có khi Activity `pass`, lần làm `graded`,
  học viên được xem điểm (D12) và có `score_percentage`; Đạt khi phần trăm ≥
  `completion_threshold` (mặc định 100, như `CourseProgressRecorder::quizChanged`).
* `LearnerCourseQuizService::cards()` gắn `verdict` cho mỗi lần đã nộp và chọn `best` là lần
  có nhãn với phần trăm cao nhất. Thẻ Quiz ở trang bài học hiện dòng kết quả đầu thẻ
  (`data-learn-quiz-verdict`) và nhãn từng lần (`data-learn-quiz-attempt-verdict`), kèm "cần
  đạt X%" khi chưa đạt; lần chưa chấm hiện "Chờ giáo viên chấm".
* Trang kết quả (`tenant/assessments/result.blade.php`): lần làm trong khóa học lấy nhãn từ
  `AssessmentLearnerController::courseContext()` (ngưỡng Activity); bài thi độc lập giữ cột
  `passed` của lần làm.
* Test: `CourseQuizActivityTest::test_a_course_attempt_shows_passed_or_not_by_the_activity_threshold`.

# Amendment 1.2 — Quiz của lớp quay lại trang lớp (Approved 2026-11-19, đã triển khai 2026-11-19)

Owner duyệt ngày 2026-11-19 cùng [ADR-0022 Amendment 1.5](ADR-0022-Course-Type-On-Template.md#amendment-15--học-viên-lớp-chỉ-học-ở-trang-lớp-approved-2026-11-19-đã-triển-khai-2026-11-19)
(học viên lớp chỉ học ở trang lớp, không có trang ẩn). Không đổi schema.

## Quyết định

* Lần làm của Enrollment Theo lớp đang có chỗ trong một lớp mở được: trang làm bài và trang
  kết quả có "Quay lại lớp học" về `/my-courses/classes/{cohort}#live-lesson-{session}`, buổi
  bảng nội dung có Quiz đó: Quiz "Trước buổi học" ở buổi đầu của bài, "Sau buổi học" ở buổi
  cuối, còn lại ở buổi chưa hủy gần nhất đã bắt đầu (chưa có thì buổi đầu).
* **Làm lại trên trang kết quả** theo đúng luật của thẻ Quiz trên trang lớp (MK Live 3.1): còn
  lượt và lần được tính "Chưa đạt"; lớp đã kết thúc thì không có. Trước đây trang kết quả hiện
  "Làm lại" khi còn lượt, kể cả lúc trang lớp không cho (Quiz `submit` đã nộp, hoặc lớp đã kết
  thúc): đó là một lối làm bài chỉ có ở trang kết quả. Khóa Tự học giữ luật cũ (còn lượt).
* Các lần làm khác (khóa Tự học, hoặc Enrollment không còn lớp mở được) giữ "Quay lại bài học".
* Học viên lớp bắt đầu, làm tiếp và xem kết quả Quiz từ thẻ Quiz trên bảng nội dung của buổi;
  trang bài học không còn là lối vào của họ (ADR-0022 Amendment 1.5). Lượt làm, Đạt / Chưa
  đạt và luật xem điểm (D12, Amendment 1.1) không đổi.

## Implementation record 1.2 — 2026-11-19

* `AssessmentLearnerController::courseContext()` trả `back` từ
  `LearnerMyLearningService::classReturnUrl()` (theo phần Trước / Trong / Sau của Quiz) khi có,
  kèm `back_label`; `take.blade.php` và `result.blade.php` dùng nhãn đó. Với lớp, `retry` dùng
  `LearnerCourseQuizService::classOffersAttempt()`, cùng hàm thẻ Quiz của trang lớp dùng, và
  `CourseClassReview::only()`.
* Test: `CourseQuizActivityTest::test_a_class_that_has_ended_starts_no_new_attempt_and_adds_no_progress`,
  `LearnerMyLearningTest::test_a_lesson_over_several_sessions_shows_before_on_the_first_and_after_on_the_last`.

---

# Amendment 1.3 — Bài thi tổ hợp trong khóa học (Approved 2026-11-28, đã triển khai 2026-11-28)

Đợt 3D-2 của [ADR-0036](ADR-0036-Assessment-Universal-Platform.md). Owner chốt
ngày 2026-11-28: gắn Bài thi tổ hợp vào khóa học theo luật như Đề thi đơn; Owner
duyệt toàn văn và ba điểm chốt cùng ngày ("Duyệt, làm tiếp"). Không đổi cơ sở dữ
liệu.

## Quyết định

1. **Chọn đề.** Popup chọn đề của Activity Quiz có cả Bài thi tổ hợp đã xuất bản
   (nhãn "Bài thi tổ hợp", số chặng, tổng thời gian thay cho số câu). Phạm vi
   chọn như đề đơn: quản trị mọi đề, giáo viên đề mình tạo.
2. **Xuất bản khóa (D1)** chốt phiên bản hiện hành của bài thi tổ hợp. Phiên bản
   này đã chốt chặng, giờ nghỉ và phiên bản của từng đề thành phần, nên khóa đã
   publish không đổi khi bài thi hay đề thành phần xuất bản lại. Các luật chặn
   publish của D1 áp dụng như đề đơn.
3. **Lượt làm (D2).** "Làm bài" tạo lượt làm tổ hợp mang ngữ cảnh khóa học
   (`enrollment_id`, `version_activity_id`…) và các chặng của nó; chặng 1 bắt đầu
   ngay. Số lượt theo `max_attempts` của phiên bản tổ hợp đã chốt. Lượt làm con
   của từng đề thành phần **không** mang ngữ cảnh khóa học (chỉ `attempt_stage_id`),
   nên không tính vào lượt của Activity.
4. **Làm bài** bằng đúng màn chặng hiện có (đồng hồ liên tục, giờ nghỉ, chặng tự
   chọn). Nút quay lại của màn chặng và trang kết quả về bài học, hoặc về buổi trên
   trang lớp với khóa Theo lớp (Amendment 1.2); trang làm đề thành phần quay về
   màn chặng như hiện nay.
5. **Hoàn thành Activity (D3)** đọc lượt làm tổ hợp: `submit` khi lượt làm tổ hợp
   `graded`; `pass` khi `score_percentage` của nó đạt ngưỡng Activity. Tiến độ cập
   nhật khi lượt làm tổ hợp kết thúc (nộp chặng cuối, hết giờ, tính dồn khi vắng)
   và khi chấm xong / chấm lại một lượt làm con.
6. **Hủy Enrollment (D2)** đóng lượt làm tổ hợp đang làm cùng chặng đang chạy và
   các lượt làm con còn mở, lý do `enrollment_cancelled`; chặng chưa bắt đầu không
   bắt đầu nữa.
7. **Thẻ Quiz** (trang bài học, trang lớp): tên bài thi, số chặng, tổng thời gian
   (gồm giờ nghỉ), lượt đã dùng / tối đa, "Làm bài" / "Làm tiếp" / "Hết lượt", các
   lần đã nộp và Đạt / Chưa đạt như đề đơn. "Kết quả học tập" (ADR-0031) có một
   dòng cho lượt làm tổ hợp, không có dòng cho lượt làm con.
8. **Chấm bài (D5)** không đổi: lượt làm con chấm như hiện nay; danh sách Chờ chấm
   hiện thêm tên khóa của bài thi tổ hợp chứa lượt làm con.

## Điểm Owner chốt khi duyệt

Owner duyệt cả ba điểm ngày 2026-11-28:

1. Bài thi tổ hợp trong khóa chỉ là Activity Quiz thường, không có cài đặt riêng
   của khóa (giờ nghỉ, điểm quy đổi vẫn đặt ở bài thi).
2. Lượt làm con không tính lượt của Activity và không hiện riêng ở thẻ Quiz.
3. Hủy Enrollment giữa chừng: các chặng còn lại không làm, tổng điểm chỉ tính các
   chặng đã có (chặng chưa làm 0 điểm), như khi vắng mặt.

## Implementation record 1.3 — 2026-11-28

* Không đổi schema. Popup chọn đề (`CourseTemplateActivityController::quizPicker()`)
  không lọc `quiz_kind`; đề tổ hợp hiện nhãn "Bài thi tổ hợp", số chặng và thời gian
  của phiên bản (gồm giờ nghỉ). Xuất bản khóa chốt `current_version_id` như đề đơn.
* `LearnerCourseQuizService::start()` gọi `AssessmentCompositeAttemptService::startForActivity()`:
  lượt làm của Enrollment cùng các chặng; lượt làm con chỉ có `attempt_stage_id`.
  Kết thúc lượt làm tổ hợp (nộp chặng cuối, hết giờ, chấm xong lượt làm con) gọi
  `AssessmentAttemptService::courseProgress()`.
* Hủy Enrollment: `AssessmentAttemptService::closeQuietly()` chuyển lượt làm tổ hợp sang
  `AssessmentCompositeAttemptService::closeCancelled()`; mọi chặng chưa xong đóng với
  `enrollment_cancelled`, chặng chưa bắt đầu được 0 điểm.
* Trang bài thi tổ hợp, trang kết quả, trang làm đề thành phần và trang kết quả của nó dùng
  `courseContext()` (nút quay lại, "Làm lại", Đạt / Chưa đạt theo ngưỡng Activity) và không
  làm sáng menu "Bài đánh giá". Thẻ Quiz ở trang bài học hiện số chặng thay số câu.
* Chờ chấm hiện "Khóa học: …" cho lượt làm con của bài thi tổ hợp trong khóa
  (`AssessmentResultController::listQuery()`).
* Test: `AssessmentCompositeExamTest::test_a_course_quiz_activity_takes_a_composite_exam_and_a_cancelled_enrollment_closes_it`;
  đã thử trên trình duyệt (bài học → làm bài → giờ nghỉ → kết quả → thẻ Quiz).

**Ghi chú 2026-12-08 (ADR-0036 Amendment 1.20, D5.13.5).** Bài thi tổ hợp có chặng bị
liệt (`core_assessment_attempt_stages.is_eliminated = 1`) là Chưa đạt trong khóa học dù
`score_percentage` đạt ngưỡng Activity: luật `pass` ở trên thành "một lần `graded` đạt
ngưỡng và không bị liệt" (`CourseProgressRecorder`, `CourseQuizVerdict`). Không đổi schema
của khóa học.

---

## Owner

Architecture Team

## Primary Consumers

* Developer
* Reviewer
* AI Agent
