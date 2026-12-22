# ADR-0038 — Chặng Nói theo lịch hẹn của Bài thi tổ hợp

Version: 1.0

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-22

Proposal Date: 2026-11-28

Approval Date: 2026-11-28 (toàn văn, tài liệu database và sáu điểm đề xuất)

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0038-Assessment-Speaking-Interview-Stage.md

Related ADRs:

* [ADR-0036 — Assessment Universal Platform](ADR-0036-Assessment-Universal-Platform.md): D5 Bài thi tổ hợp, đồng hồ liên tục D5.3, giờ nghỉ D5.9, đợt 3D-3 trong lộ trình
* [ADR-0032 — Course Quiz Activity](ADR-0032-Course-Quiz-Activity.md): Amendment 1.3, Bài thi tổ hợp trong khóa học
* [ADR-0037 — Notifications](ADR-0037-Notifications.md): chuông trong web, dùng để nhắc lịch
* [ADR-0026 — Assessment Rubric](ADR-0026-Assessment-Rubric.md), [ADR-0027 — Grader Assignment](ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md): chấm tay theo câu, tiêu chí chấm, người chấm
* [ADR-0033 — Teacher Permissions And Tenant Owner](ADR-0033-Teacher-Permissions-And-Tenant-Owner.md): giáo viên chỉ thao tác trên đề mình tạo

---

# Context

Đợt 3D-3 của ADR-0036. Bài thi tổ hợp hiện chạy liền một mạch: mọi chặng có đồng
hồ, hết giờ chặng này thì chặng sau tự bắt đầu (D5.3). Thi Nói kiểu IELTS
Speaking không vừa khuôn đó: thí sinh gặp giám khảo vào một giờ hẹn riêng, thường
khác ngày với phần làm bài.

Owner chốt ngày 2026-11-28:

1. **Giám khảo hỏi trực tiếp**: giáo viên hỏi thí sinh đúng giờ hẹn, tại trung
   tâm hoặc qua link phòng họp; giám khảo chấm trên hệ thống theo đề Nói đã gắn.
   Thí sinh không ghi âm.
2. **Mở ca, thí sinh tự chọn**: quản trị / giáo viên mở các ca (giờ, giám khảo,
   số chỗ, địa điểm hoặc link); thí sinh chọn ca, đổi được trước hạn.
3. **Tách riêng, ngoài đồng hồ**: các chặng thường vẫn làm liền một mạch; chặng
   Nói hẹn giờ là phần riêng. Bài thi chỉ có tổng điểm khi chặng Nói đã chấm. Mỗi
   bài thi có tối đa một chặng Nói hẹn giờ.
4. **Vắng hẹn**: giám khảo ghi Vắng thì chặng 0 điểm và bài thi kết thúc; quản trị
   mở hẹn lại được cho từng thí sinh.

Hiện trạng đã kiểm trong code ngày 2026-11-28:

* Chặng (`core_assessment_quiz_stages`, `core_assessment_quiz_version_stages`)
  có giờ, giờ nghỉ, chặng cố định / tự chọn (`choose_count`), điểm quy đổi. Không
  có cột loại chặng.
* Chặng của lượt làm (`core_assessment_attempt_stages`): `pending` →
  `in_progress` → `submitted`; CHECK buộc `started_at` và `deadline_at` cùng có
  hoặc cùng không, nên không ghi được "hạn" cho chặng chưa bắt đầu.
  `assessment:close-overdue` đóng chặng `in_progress` quá `deadline_at`.
* Lượt làm tổ hợp `submitted` + `grading_status = pending` khi chặng cuối kết
  thúc; `graded` khi mọi lượt làm con đã chấm (D5.5). Trong khóa học, tiến độ
  Activity cập nhật khi lượt làm tổ hợp kết thúc hoặc chấm xong (ADR-0032
  Amendment 1.3).
* Câu Nói chấm tay theo câu, có tiêu chí chấm nếu câu có rubric (ADR-0026);
  người chấm theo ADR-0027.
* Chuông thông báo chỉ có ở site học viên (ADR-0037 D1.2).

# Decision

## D1 — Chặng Nói hẹn giờ

1. Một chặng của Bài thi tổ hợp đặt được kiểu **Nói hẹn giờ** (thay cho chặng làm
   liền). Mỗi bài thi có tối đa một chặng như vậy và ít nhất một chặng làm liền.
2. Chặng Nói hẹn giờ có **đúng một đề**: đề đã xuất bản, không ở chế độ Luyện
   tập, **chỉ có câu Nói**. Các câu là kịch bản hỏi của giám khảo. Không có chặng
   tự chọn, không có giờ nghỉ. Điểm quy đổi đặt được như chặng thường.
3. Chặng có hai thông số: **Thời lượng mỗi buổi** (phút, 1–120, mặc định 15),
   dùng làm độ dài mặc định khi mở ca; và **Hạn thi Nói** (1–60 ngày, mặc định
   14), tính từ lúc bắt đầu bài thi.
4. Chặng Nói hẹn giờ **luôn đứng cuối** danh sách chặng và **ngoài đồng hồ**:
   chuỗi chặng làm liền chạy như hiện nay và bỏ qua nó. Thời gian của bài thi chỉ
   cộng các chặng làm liền và giờ nghỉ giữa chúng; trang bài thi ghi riêng "Thi
   Nói theo lịch hẹn".
5. Xuất bản chốt chặng Nói và phiên bản đề Nói như mọi chặng (D5.6).

## D2 — Ca hỏi thi

1. Ca thuộc một Bài thi tổ hợp (không thuộc phiên bản), dùng chung cho mọi lượt
   giao, mở đăng ký và khóa học của bài thi đó.
2. Mỗi ca có: giờ bắt đầu, thời lượng, **giám khảo** (một giáo viên hoặc quản trị
   đang hoạt động của trung tâm), **số chỗ** (1–50, mặc định 1; nhiều chỗ là hỏi
   theo nhóm hoặc giám khảo hỏi lần lượt trong ca), **nơi thi**: *Tại trung tâm*
   (ghi địa điểm) hoặc *Trực tuyến* (link phòng họp https), và ghi chú.
3. **Ai mở ca:** quản trị cho mọi bài thi; giáo viên cho bài thi mình tạo (như
   D5.8). Giám khảo của ca có thể là giáo viên khác.
4. Mở được **nhiều ca một lần**: chọn ngày, từ giờ đến giờ, độ dài mỗi ca, giám
   khảo; hệ thống chia thành các ca liền nhau. Chỉ mở ca bắt đầu sau lúc hiện tại.
5. Ca đã có người đặt chỉ sửa được giám khảo, nơi thi, link, ghi chú; muốn đổi
   giờ thì huỷ ca và mở ca khác. **Huỷ ca** thì các lịch đặt của ca bị huỷ và học
   viên được báo (D6); họ chọn ca khác.
6. Một giám khảo không có hai ca trùng giờ (kiểm khi mở / sửa ca).

## D3 — Thí sinh đặt lịch

1. Đặt lịch **từ lúc bắt đầu bài thi** (khi có lượt làm tổ hợp), trên trang bài
   thi và trang kết quả. Đặt lịch trước khi bắt đầu bài thi: làm sau.
2. Hạn thi Nói của lượt làm = `started_at` của lượt làm + số ngày hạn (D1.3).
   Thí sinh chỉ thấy ca còn chỗ, chưa huỷ, bắt đầu sau lúc hiện tại cộng **2 giờ**
   và trước hạn thi Nói.
3. Mỗi chặng có tối đa **một lịch đang đặt**. Đặt, đổi ca, huỷ lịch đều được đến
   **trước giờ ca 2 giờ**; sau đó lịch khoá, chỉ quản trị đổi được.
4. Giữ chỗ an toàn khi nhiều người đặt cùng lúc: khoá dòng ca, đếm lịch đang đặt
   rồi mới ghi.
5. Trang bài thi / kết quả hiện lịch đã đặt: giờ, giám khảo, nơi thi hoặc link
   (link chỉ hiện từ 15 phút trước giờ ca).
6. Quản trị (và giáo viên tạo bài thi) xem, đặt hộ, đổi, huỷ lịch của từng thí
   sinh, kể cả sau mốc 2 giờ.

## D4 — Buổi hỏi và chấm

1. Back office có trang **Lịch hỏi thi**: giám khảo thấy ca của mình (hôm nay,
   sắp tới, đã qua chưa ghi kết quả) với danh sách thí sinh; quản trị thấy mọi
   ca, lọc theo bài thi, giám khảo, ngày.
2. Từ giờ bắt đầu ca, giám khảo mở từng thí sinh:
   * **Bắt đầu hỏi**: tạo lượt làm con của đề Nói (chặng chuyển `in_progress`).
     Màn hỏi hiện từng câu (đề bài, ảnh, âm thanh của câu) và ô điểm theo câu
     hoặc theo tiêu chí chấm của câu, kèm nhận xét.
   * **Hoàn tất**: lượt làm con nộp và chấm xong với điểm giám khảo nhập; chặng
     `submitted`, lý do `examiner`; điểm chặng tính như D5.5.
   * **Vắng** (chỉ khi chưa bắt đầu hỏi): chặng `submitted`, lý do `absent`, 0
     điểm, không có lượt làm con.
3. Ai ghi kết quả: giám khảo của ca và quản trị. Chấm lại sau đó dùng màn Kết quả
   & Chấm bài hiện có (lượt làm con chấm như đề thường); giám khảo của lịch được
   xem và chấm lại lượt làm con đó dù không phải người tạo đề.
   Làm rõ (Owner 2026-12-22): chấm lại cần quyền `assessment.grading` (ADR-0033 D3);
   giám khảo không có quyền này chỉ xem lại bài mình đã hỏi. Nhập điểm trong buổi
   hỏi (Hoàn tất) không đổi.
4. Lượt làm con của chặng Nói không có bản ghi âm, không có thời gian chuẩn bị,
   không tính rời trang; không bị `assessment:close-overdue` đóng.
5. Lịch đặt chuyển `done` (Hoàn tất) hoặc `absent` (Vắng).

## D5 — Lượt làm, hạn và hẹn lại

1. Chuỗi chặng làm liền kết thúc (nộp, hết giờ) mà chặng Nói chưa xong: lượt làm
   tổ hợp `submitted`, `grading_status = pending` như bài có câu chấm tay; trang
   kết quả ghi "Chờ thi Nói" và lịch đã đặt hoặc nút chọn ca. Bài thi `graded` khi
   chặng Nói xong và mọi lượt làm con đã chấm.
2. **Quá hạn thi Nói** mà chặng chưa có lịch đang đặt: `assessment:close-overdue`
   đóng chặng, lý do `timeout`, 0 điểm. Chặng có lịch đang đặt thì chờ giám khảo
   ghi kết quả, không tự đóng; trang Lịch hỏi thi nêu các ca đã qua chưa ghi.
3. **Hẹn lại** (quản trị, chặng đã đóng `absent` hoặc `timeout`, ghi danh còn
   hiệu lực): chặng về `pending`, xoá điểm chặng, hạn thi Nói mới = lúc hẹn lại +
   số ngày hạn; lượt làm tổ hợp về `submitted` / `pending`. Lịch cũ giữ làm lịch
   sử. Trong khóa học, tiến độ tính lại theo luật chấm lại của ADR-0032.
4. Huỷ ghi danh / huỷ Enrollment: chặng Nói chưa xong đóng `enrollment_cancelled`
   (như các chặng khác), lịch đang đặt bị huỷ.
5. Trong khóa học (ADR-0032 Amendment 1.3) mọi luật trên giữ nguyên: Activity
   hoàn thành khi lượt làm tổ hợp `graded`.

## D6 — Thông báo (ADR-0037)

Học viên nhận ở chuông:

1. **Sắp đến giờ thi Nói**: 24 giờ trước giờ ca (đặt trong vòng 24 giờ thì không
   gửi). Có giờ, nơi thi.
2. **Lịch thi Nói bị huỷ**: khi ca bị huỷ hoặc quản trị huỷ lịch của mình.
3. **Lịch thi Nói thay đổi**: khi ca đổi giám khảo, nơi thi hoặc link, hoặc quản
   trị đổi ca cho mình. Trung tâm đặt hộ ca đầu tiên thì báo "đã đặt lịch", không
   phải "đã thay đổi" (2026-12-22).

Giám khảo chưa có chuông (ADR-0037 D1.2): xem ở trang Lịch hỏi thi.

## D7 — Kết quả và thống kê

Chặng Nói hiện như chặng thường ở trang kết quả, Kết quả & Chấm bài và Thống kê
của bài thi (D5.10): điểm chặng, số bài bỏ chặng (vắng, quá hạn). Trang kết quả
của học viên ghi ca đã thi và giám khảo.

## D8 — Làm sau

* Đặt lịch trước khi bắt đầu bài thi (chặng Nói trước phần làm bài).
* Gọi video ngay trong hệ thống, ghi âm / ghi hình buổi hỏi.
* Chuông và email cho giám khảo; đồng bộ lịch (Google Calendar, iCal).
* Tự xếp giám khảo, nhiều giám khảo cùng chấm một thí sinh.
* Chặng Nói hẹn giờ trong đề đơn (ngoài Bài thi tổ hợp).

# Dữ liệu

* `core_assessment_quiz_stages`, `core_assessment_quiz_version_stages`: thêm
  `stage_mode` (`timed` | `interview`, mặc định `timed`) và
  `interview_due_days`; `duration_minutes` của chặng Nói là thời lượng mỗi buổi.
* `core_assessment_attempt_stages`: thêm `interview_due_at`; `submit_reason`
  thêm `examiner`, `absent`.
* Bảng mới `core_assessment_interview_slots` (ca) và
  `core_assessment_interview_bookings` (lịch đặt).

Chi tiết ở tài liệu database của từng bảng.

# Alternatives rejected

* **Dùng `deadline_at` làm hạn thi Nói.** CHECK `chk_asm_ats_deadline` buộc
  `deadline_at` đi cùng `started_at`, và `close-overdue` hiểu `deadline_at` là giờ
  chặng chạy. Thêm cột riêng rõ nghĩa hơn sửa CHECK.
* **Dùng Buổi học (core_course_sessions) làm ca.** Buổi học thuộc lớp; ca hỏi thi
  thuộc bài thi, dùng cả ngoài khóa học.
* **Cho chặng Nói đứng ở giữa chuỗi.** Đồng hồ liên tục phải bỏ qua nó, đánh số
  chặng gây nhầm; đứng cuối là đủ cho mọi trường hợp đã nêu.
* **Thí sinh tự ghi âm trong khung giờ.** Owner chọn giám khảo hỏi trực tiếp.

# Consequences

* Bài thi có chặng Nói có thể ở `submitted` / `pending` nhiều ngày; danh sách Chờ
  chấm không liệt kê bài thi tổ hợp nên việc còn lại hiện ở Lịch hỏi thi.
* Tiến độ khóa học của Activity có bài thi như vậy chỉ hoàn thành sau buổi hỏi.
* Ca là dữ liệu mới cần dọn: ca đã qua giữ lại làm lịch sử, không tự xoá.

# Điểm Owner chốt khi duyệt

Owner duyệt cả sáu điểm ngày 2026-11-28 ("Duyệt, làm tiếp"):

1. Hạn thi Nói mặc định 14 ngày tính từ lúc bắt đầu bài thi (D1.3, D3.2).
2. Đặt, đổi, huỷ lịch đóng trước giờ ca 2 giờ (D3.3).
3. Đề của chặng Nói chỉ có câu Nói (D1.2).
4. Chỉ đặt lịch sau khi bắt đầu bài thi; đặt trước để sau (D3.1, D8).
5. Link phòng họp chỉ hiện từ 15 phút trước giờ ca (D3.5).
6. Quá hạn mà có lịch đang đặt thì chờ giám khảo, không tự 0 điểm (D5.2).

# Ghi nhận triển khai

Đã làm ngày 2026-11-28 (đợt 3D-3 của ADR-0036):

* Migration `2026_11_28_000500_create_assessment_interview_stage`: `stage_mode`,
  `interview_due_days` ở hai bảng chặng, `interview_due_at` ở
  `core_assessment_attempt_stages`, hai bảng ca và lịch đặt. Đã thử migrate,
  rollback, migrate lại trên MariaDB 11.4 tạm; `schema:drift` khớp.
* Soạn (`AssessmentCompositeService`) và xuất bản (`AssessmentQuizPublishService`)
  theo D1; chạy bài (`AssessmentCompositeAttemptService`): đồng hồ liên tục bỏ qua
  chặng Nói, `startInterview`, `closeInterview`, `reopenInterview`, quét quá hạn
  trong `assessment:close-overdue`, huỷ Enrollment đóng chặng và huỷ lịch.
* `AssessmentInterviewService`: ca (mở một / nhiều ca, sửa, huỷ, xoá), đặt / đổi /
  huỷ lịch (khoá dòng chặng rồi dòng ca), Lịch hỏi thi, Hoàn tất (lượt làm con nộp
  và chấm bằng điểm giám khảo qua `AssessmentGradingService::grade`), Vắng, Hẹn
  lại, nhắc 24 giờ. Giám khảo đọc và chấm lại lượt làm con qua phạm vi của
  `AssessmentGradingService::scoped`.
* Giao diện: tab **Ca hỏi thi** ở trang bài thi, menu **Lịch hỏi thi** và màn
  hỏi thi (`{admin|teacher}.assessments.interviews.*`), khối chặng Nói ở trang kết
  quả bài thi (đặt hộ, huỷ, Hẹn lại), khối đặt lịch ở trang bài thi và trang kết
  quả của học viên (`student.assessments.attempts.interview.*`).
* Thông báo `assessment.interview_reminder`, `assessment.interview_cancelled`,
  `assessment.interview_changed` (đối tượng `assessment_attempt`); lệnh
  `assessment:notify-interviews` chạy mỗi phút.
* Test `tests/Feature/Assessment/AssessmentInterviewStageTest.php` chạy được trên
  SQLite và MariaDB.

---

## Owner

Architecture Team

## Primary Consumers

* Developer
* Reviewer
* AI Agent
