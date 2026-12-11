# ADR-0041 — Chia sẻ tài nguyên ba mức

Version: 1.3

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-11

Proposal Date: 2026-12-11

Approval Date: 2026-12-11 (sáu điểm của đề xuất
[LF-Resource-Sharing-Proposal](../quality/LF-Resource-Sharing-Proposal.md), "Duyệt cả 6")

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0041-Resource-Sharing-Levels.md

Related ADRs:

* [ADR-0021 — Media Sharing Within Tenant](ADR-0021-Media-Sharing-Within-Tenant.md): ba mức của Media; D7 được thay bởi D5 dưới đây
* [ADR-0040 — Ngân hàng chung của trung tâm](ADR-0040-Assessment-Shared-Bank.md): `is_shared`, phạm vi dùng / sửa; D1.3 và D6.4 được mở rộng
* [ADR-0036 — Assessment Universal Platform](ADR-0036-Assessment-Universal-Platform.md): đề chung (D4.13)
* [ADR-0026 — Assessment Rubric](ADR-0026-Assessment-Rubric.md): tiêu chí chấm
* [ADR-0033 — Teacher Permissions And Tenant Owner](ADR-0033-Teacher-Permissions-And-Tenant-Owner.md): nhóm quyền giáo viên (không dùng làm nhóm chia sẻ)

---

# Context

Mỗi loại tài nguyên chia sẻ theo một cách riêng. Media có ba mức (ADR-0021).
Câu hỏi và ngữ liệu chỉ có công tắc Dùng chung cho mọi giáo viên (ADR-0040).
Tiêu chí chấm và đề không có điều khiển nào: của quản trị thì mọi giáo viên tự
thấy, của giáo viên thì luôn riêng. Vì vậy tổ bộ môn không chia sẻ riêng được với
nhau, giáo viên không chia sẻ được đề, còn quản trị không để riêng được đề thi
thật.

Owner muốn một cách chia sẻ đơn giản, giống nhau ở mọi nơi. Owner duyệt sáu điểm
của đề xuất ngày 2026-12-11 theo đúng khuyến nghị.

---

# Decision

## D1 — Ba mức, cùng tên ở mọi nơi

| Mức | Tên trên màn hình | Giá trị | Ai dùng được |
|---|---|---|---|
| Riêng tư | Chỉ mình tôi | `private` | Người tạo |
| Người được chọn | Người được chọn | `teachers` | Người tạo và các giáo viên được chọn |
| Cả trung tâm | Cả trung tâm | `all_teachers` | Mọi giáo viên của trung tâm, kể cả người vào sau |

1. Mặc định khi tạo mới: Chỉ mình tôi.
2. Chia sẻ chỉ trong cùng `customer_id`. Không dùng chữ "Public".
3. Áp cho Media, câu hỏi lẻ, ngữ liệu (câu con theo ngữ liệu), tiêu chí chấm và
   đề (D7).

## D2 — Quản trị trung tâm luôn thấy mọi thứ (điểm 1)

Giữ ADR-0021 D2 và ADR-0040 D3.1: quản trị thấy, sửa mọi tài nguyên của trung
tâm, chia sẻ không áp cho quản trị. Màn hình ghi ngay dưới mức Chỉ mình tôi:
"Quản trị trung tâm vẫn thấy".

## D3 — Người được chọn là giáo viên (điểm 2, điểm 3)

1. Danh sách chọn gồm giáo viên đang hoạt động của trung tâm, trừ người tạo.
   Không có quản trị (đã thấy hết).
2. Chọn một hay nhiều người một lần. Nhóm có tên (tổ bộ môn) để đợt sau, khi
   Owner cần.
3. Không dùng nhóm quyền giáo viên (ADR-0033) làm nhóm chia sẻ: chuyển nhóm vì
   quyền không được làm mở hoặc đóng tài liệu.

## D4 — Người nhận chỉ dùng (điểm 6)

Giữ ADR-0040 D3 và ADR-0021 D4 cho mọi tài nguyên: người nhận xem chỉ đọc, đưa
vào đề hoặc nội dung của mình, Ghép tự động, Bốc câu, Nhân bản; với đề thì giao
và Xem thử. Không sửa, xoá, đổi trạng thái, chia sẻ tiếp. Chỉ người tạo và quản
trị đổi chia sẻ. Không có mức "Cùng sửa".

## D5 — Thu hồi luôn được (điểm 4)

1. Đổi xuống mức thấp hơn hoặc bỏ một người luôn được, kể cả với Media. Thay
   ADR-0021 D7 (chặn thu hồi, lỗi 409).
2. Chỗ đã dùng giữ nguyên và vẫn chạy: đề đã có câu, hoạt động đã gắn Media
   (học viên mở theo quyền nội dung, ADR-0021 D5). Người mất quyền chỉ không thêm
   mới được.
3. Hộp xác nhận của câu hỏi và ngữ liệu nói số đề của người khác đang có chúng
   (ADR-0040 D4.2), không nêu tên.

## D6 — Một hộp thoại

1. Ba thẻ chọn mức. Mức Người được chọn mở ô tìm theo tên hoặc email và danh
   sách đánh dấu; dưới danh sách ghi số người đã chọn.
2. ~~Cùng hộp thoại ở form, ở danh sách và ở thư viện Media.~~ **Thay bởi
   Amendment 1.3 (Owner 2026-12-11: "chỉ chia sẻ ở trang danh sách, không chia sẻ
   trong các form"; quá nhiều chỗ chia sẻ làm rối nghiệp vụ):** mức chỉ đặt ở **một
   chỗ**: nút **Chia sẻ** của trang danh sách (Câu hỏi, Ngữ liệu, Đề / Bài tập,
   Tiêu chí chấm: các dòng đã chọn hoặc mọi dòng theo bộ lọc; chọn đúng một dòng
   thì hộp mở ở mức đang đặt) và nút Chia sẻ của từng tệp ở thư viện Media. Form
   tạo, sửa không có mục Chia sẻ; lưu form không đổi mức (máy chủ bỏ qua
   `share_scope` gửi kèm). Tài nguyên mới luôn ở Chỉ mình tôi đến khi chia sẻ ở
   danh sách. Áp hàng loạt là đặt lại chia sẻ của các dòng đó; hộp nói số dòng.
3. Media giữ ghi chú cho người nhận (ADR-0021 D11).
4. Danh sách có nhãn mức chia sẻ (Cả trung tâm / N giáo viên). Ô lọc Nguồn của
   giáo viên: Của tôi / Được chia sẻ với tôi / Tất cả; của quản trị: Đang chia
   sẻ thay cho Được chia sẻ với tôi.

## D7 — Đề và tiêu chí chấm (điểm 5)

1. Đề và tiêu chí chấm dùng cùng ba mức. Giáo viên chia sẻ được của mình; quản
   trị để riêng được.
2. Khi chuyển, dữ liệu có sẵn giữ hành vi hôm nay: đề đã xuất bản và tiêu chí chấm
   của quản trị nhận Cả trung tâm; của giáo viên nhận Chỉ mình tôi. Màn hình
   nhắc quản trị rà đề thi thật để đặt Chỉ mình tôi.
3. Nhân bản đề vẫn theo ADR-0040 D5.2: câu người nhận không được dùng bị bỏ, báo
   trước. Chia sẻ đề không mở câu riêng tư bên trong.
4. Làm ở đợt 2, sau đợt 1 (D8). Dữ liệu của đợt 2 ghi ở Amendment khi làm.

## D8 — Dữ liệu đợt 1

1. `core_assessment_questions.is_shared`, `core_assessment_passages.is_shared`
   giữ nghĩa Cả trung tâm (ADR-0040 D6.4).
2. Bảng mới [`core_assessment_shares`](../database/assessment/core_assessment_shares.md):
   một dòng là một giáo viên được chọn của một câu hỏi lẻ hoặc một ngữ liệu
   (đúng một trong `question_id`, `passage_id`). Khoá kép với `customer_id`, xoá
   theo câu / ngữ liệu.
3. Một nguồn sự thật cho mức: `is_shared` = Cả trung tâm; không `is_shared` mà
   có dòng chia sẻ = Người được chọn; còn lại Chỉ mình tôi. Đặt Cả trung tâm
   hoặc Chỉ mình tôi thì xoá các dòng chia sẻ.
4. Thu hồi xoá dòng, không giữ lịch sử, như `is_shared` của ADR-0040 (người và lúc
   chia sẻ ghi trên dòng còn hiệu lực).
5. Câu con của ngữ liệu không có dòng chia sẻ riêng (kiểm ở ứng dụng).
6. Dữ liệu có sẵn không đổi; không backfill.

## D9 — Dữ liệu và phạm vi đợt 2 (Amendment 1.1, 2026-12-11)

Owner bảo "Làm Đợt 2" ngày 2026-12-11; D7.4 để dữ liệu đợt 2 ghi ở đây.

1. `core_assessment_quizzes`, `core_assessment_rubrics` thêm `is_shared`,
   `shared_by`, `shared_at` như câu hỏi (ADR-0040 D6.1): `is_shared` là Cả trung
   tâm.
2. `core_assessment_shares` thêm `quiz_id`, `rubric_id` (khoá kép với
   `customer_id`, xoá theo đề / tiêu chí). CHECK thành "đúng một trong bốn cột
   đích".
3. Phạm vi **dùng** của giáo viên:
   * Đề (`AssessmentQuizService::assignable()`): đề của mình, và đề **đã xuất
     bản** của người khác ở mức Cả trung tâm hoặc chọn mình. Đề nháp không đến
     tay người nhận. Dùng là giao, Xem thử, Nhân bản (D4).
   * Tiêu chí chấm (`AssessmentRubricService::usable()`): của mình, Cả trung tâm
     hoặc chọn mình, mọi trạng thái (form câu hỏi chỉ đưa tiêu chí đang hoạt
     động như cũ).
4. ~~Bài thi tổ hợp nằm ngoài ADR này: giữ quy tắc cũ.~~ **Thay bởi Amendment
   1.2 (Owner 2026-12-11, "làm luôn cho bài thi tổ hợp"):** Bài thi tổ hợp dùng
   cùng ba mức và cùng cột như đề đơn (nút Chia sẻ ở danh sách, lọc Nguồn,
   nhãn). Người nhận chỉ **giao** (từ Giao bài); Bài thi tổ hợp không có Xem thử,
   Nhân bản như trước. Bài thi tổ hợp đã xuất bản của quản trị nhận Cả trung tâm
   (migration `2026_12_11_000300_share_composite_quizzes`); còn lại Chỉ mình tôi.
5. Dữ liệu có sẵn (D7.2): đề đơn đã xuất bản của quản trị và mọi tiêu chí chấm
   của quản trị nhận `is_shared = true`, `shared_by = created_by`. Đề nháp và đề
   lưu trữ của quản trị nhận Chỉ mình tôi: muốn giáo viên dùng thì đặt mức khi
   xuất bản.
6. Nhân bản đề tạo đề Chỉ mình tôi. Thu hẹp chia sẻ không đụng lượt giao đã tạo,
   không gỡ tiêu chí khỏi câu đang dùng (D5.2).
7. Danh sách Đề của quản trị nhắc số đề thi (`assessment_type = 'exam'`, gồm Bài
   thi tổ hợp từ Amendment 1.2) đang ở mức Cả trung tâm, kèm liên kết lọc riêng đề
   đơn và Bài thi tổ hợp, để rà và đặt Chỉ mình tôi (D7.2).

---

# Consequences

* Người dùng học một cách chia sẻ cho mọi tài nguyên.
* Phạm vi dùng của giáo viên (`usable`) thêm điều kiện "có dòng chia sẻ cho
  tôi". Mọi truy vấn vẫn phải chọn đúng phạm vi dùng hoặc sửa. Mức rà hồi quy
  HIGH.
* Bỏ chặn thu hồi của Media: người mất quyền vẫn giữ chỗ đã dùng; khoá khi gắn
  mới (`lockForAttach`) vẫn giữ để không gắn được sau khi bị thu hồi.
* Ngoài phạm vi: nhóm có tên, cùng sửa, chia sẻ chéo trung tâm, chuyển quyền sở
  hữu, Khóa học mẫu (phân công giáo viên). Bài thi tổ hợp vào phạm vi từ
  Amendment 1.2.

---

# Implementation Notes

* Đợt 1 (2026-12-11): migration `2026_12_11_000100_create_assessment_shares`;
  `AssessmentSharing` (mức, người nhận, đặt hàng loạt); `usable()` của câu hỏi,
  ngữ liệu; hộp thoại dùng chung `components/share-audience`; Media bỏ
  `refuseWhenStillUsed`.
* Đợt 2 (2026-12-11, D9): migration `2026_12_11_000200_add_quiz_rubric_sharing`;
  `assignable()` của đề, `usable()` của tiêu chí chấm; hộp Chia sẻ ở danh sách Đề,
  Tiêu chí chấm.
* Amendment 1.2 (2026-12-11): migration `2026_12_11_000300_share_composite_quizzes`
  (không đổi cột); Bài thi tổ hợp vào `assignable()`, hộp Chia sẻ, nhắc đề thi.
* Amendment 1.3 (2026-12-11): bỏ mục Chia sẻ khỏi 4 form (câu hỏi, ngữ liệu, đề,
  tiêu chí chấm), bỏ `AssessmentSharing::rules()`, `fromForm()` và phần ghi mức
  trong `save()` của 4 service; chỉ `AssessmentSharing::apply()` (hộp Chia sẻ của
  danh sách) và Media đổi mức.
