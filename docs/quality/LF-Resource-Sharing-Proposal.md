# LF Resource Sharing Proposal

Version: 1.0

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-11

Document Path: quality/LF-Resource-Sharing-Proposal.md

---

> **Owner duyệt cả 6 điểm theo khuyến nghị (phương án A) ngày 2026-12-11.** Quyết định ghi ở
> [ADR-0041](../adr/ADR-0041-Resource-Sharing-Levels.md); Đợt 1 (câu hỏi, ngữ liệu, Media) đã có code.

# Mục đích

Đề xuất để Owner duyệt: **một cách chia sẻ chung cho mọi tài nguyên giảng dạy**
(câu hỏi, ngữ liệu, tiêu chí chấm, đề, Media). Mỗi người chọn một trong ba mức:
riêng tư, chia sẻ cho một số người, hoặc cho cả trung tâm.

Yêu cầu của Owner (2026-12-11): quản trị và giáo viên đều đặt được tài nguyên
của mình ở dạng riêng tư, đưa lên dùng chung cả trung tâm, hoặc chia sẻ riêng cho
một số tài khoản (quản trị, giáo viên cụ thể, hoặc một nhóm tài khoản). Quy trình
phải tiện, đơn giản, dễ hiểu với nhiều người dùng mà vẫn đúng logic.

Thay đổi này đụng quyền truy cập và ranh giới dữ liệu giữa người dùng trong
tenant, nên theo
[LF-Architecture-Guardrails](../governance/LF-Architecture-Guardrails.md) phải
được duyệt và ghi ADR trước khi có database docs, migration và code.

---

# Hiện trạng (đã kiểm trên code 2026-12-11)

Giáo viên **đã** bật / tắt Dùng chung được cho câu hỏi lẻ và ngữ liệu của chính
họ ([ADR-0040](../adr/ADR-0040-Assessment-Shared-Bank.md) D2.2; test
`AssessmentSharedBankTest`: trang Câu hỏi của giáo viên có nút Dùng chung). Phần
còn thiếu so với yêu cầu nằm ở bảng dưới.

| Tài nguyên | Riêng tư | Cho người cụ thể | Cả trung tâm | Ai đổi được | Nguồn |
|---|---|---|---|---|---|
| Media | Có | Có (từng giáo viên) | Có (mọi giáo viên) | Người tải lên, quản trị | ADR-0021, `MediaShareService` |
| Câu hỏi lẻ, ngữ liệu | Có (mặc định) | **Không** | Có (công tắc Dùng chung) | Người tạo, quản trị | ADR-0040, `AssessmentSharing` |
| Tiêu chí chấm của giáo viên | Luôn riêng tư | **Không** | **Không** | — | `AssessmentRubricService::usable` |
| Tiêu chí chấm của quản trị | **Không** | **Không** | Luôn, tự động | — | như trên |
| Đề của giáo viên | Luôn riêng tư | **Không** | **Không** | — | `AssessmentQuizService::assignable` |
| Đề đã xuất bản của quản trị | **Không** | **Không** | Luôn, tự động (giao, Xem thử, Nhân bản) | — | như trên, ADR-0036 D4.13 |
| Mọi tài nguyên, nhìn từ quản trị | Quản trị luôn thấy và sửa mọi thứ của trung tâm | | | | ADR-0021 D2, ADR-0040 D3.1 |

Các điểm vướng:

1. **Ba cách làm khác nhau cho cùng một việc.** Media có popup ba mức. Câu hỏi,
   ngữ liệu chỉ có công tắc bật / tắt. Tiêu chí chấm và đề không có điều khiển
   mà chia sẻ ngầm theo vai trò người tạo. Người dùng phải nhớ quy tắc riêng của
   từng chỗ.
2. **Không chia sẻ cho từng người** với câu hỏi, ngữ liệu, tiêu chí chấm, đề. Tổ
   bộ môn hoặc nhóm giáo viên cùng khối không dùng chung riêng được với nhau.
3. **Giáo viên không chia sẻ được đề và tiêu chí chấm** của mình.
4. **Quản trị không để riêng được** tiêu chí chấm và đề đã xuất bản. Mọi đề quản
   trị xuất bản đều hiện cho mọi giáo viên ở Xem thử, kể cả đề thi thật. Đây là
   rủi ro lộ đề, ngược với lý do ADR-0040 để câu hỏi mặc định riêng tư.
5. **Thu hồi chia sẻ chạy khác nhau.** Media chặn thu hồi khi người nhận đang
   dùng (ADR-0021 D7, lỗi 409). Câu hỏi cho tắt, chỗ đã dùng giữ nguyên
   (ADR-0040 D4.2).
6. **Quản trị không bao giờ "riêng tư" với quản trị khác.** Đây là quyết định có
   chủ đích (ADR-0021 D2: trung tâm có nhiều quản trị vẫn phải quản lý, dọn dẹp,
   xử lý khi giáo viên nghỉ). Nhưng nó chưa được nói ra trên màn hình.

---

# Đề xuất

## 1. Một điều khiển "Chia sẻ", ba mức, giống nhau ở mọi nơi

| Mức | Tên trên màn hình | Ai dùng được |
|---|---|---|
| Riêng tư | **Chỉ mình tôi** | Người tạo. Quản trị trung tâm vẫn thấy để quản lý (ghi ngay dưới lựa chọn). |
| Người được chọn | **Người được chọn** | Người tạo và những tài khoản được chọn (chọn một hay nhiều người). |
| Cả trung tâm | **Cả trung tâm** | Mọi giáo viên của trung tâm, kể cả người vào sau. |

* Mặc định khi tạo mới: **Chỉ mình tôi** (như hiện nay).
* Không dùng chữ "Public": dễ hiểu nhầm là công khai ra Internet (đã chốt ở
  ADR-0021 D3).
* Chia sẻ luôn trong cùng trung tâm (`customer_id`), không chia sẻ chéo trung tâm.

## 2. Người nhận chỉ "dùng", không "sửa"

Một mức quyền duy nhất cho người nhận, như ADR-0040 D3 và ADR-0021 D4:

* **Được:** xem (chỉ đọc), đưa vào đề hoặc nội dung của mình, Ghép tự động, Bốc
  câu, **Nhân bản** thành bản của mình để sửa. Với đề: giao cho lớp mình, Xem
  thử, Nhân bản.
* **Không được:** sửa, xoá, đổi trạng thái, chia sẻ tiếp.
* Chỉ người tạo và quản trị đổi được chia sẻ.

Không thêm quyền "cùng sửa": đây là chỗ làm người dùng rối nhất và kéo theo xung
đột chỉnh sửa. Ai cần sửa thì Nhân bản.

## 3. Cùng một hộp thoại, cả cho một dòng lẫn hàng loạt

* Mở từ nút **Chia sẻ** trên form, ở từng dòng và ở thanh công cụ danh sách (các
  dòng đã chọn, hoặc mọi dòng theo bộ lọc, như hộp Dùng chung hiện có).
* Ba thẻ chọn mức. Chọn **Người được chọn** thì hiện ô tìm người theo tên hoặc
  email, người đã chọn hiện thành thẻ nhỏ có nút bỏ.
* Áp hàng loạt là **đặt lại** chia sẻ cho các dòng đó. Hộp xác nhận nói số dòng,
  và số dòng đang có chia sẻ khác sẽ bị thay.
* Media giữ ô ghi chú cho người nhận (ADR-0021 D11). Có mở ghi chú cho mọi tài
  nguyên hay không là điểm phụ, không cần ở đợt đầu.

## 4. Danh sách nói rõ ai đang thấy

* Một biểu tượng có chú thích ở mỗi dòng: khoá (Chỉ mình tôi), người (N người),
  toà nhà (Cả trung tâm).
* Ô lọc **Nguồn**: Của tôi / Được chia sẻ với tôi / Tất cả. "Được chia sẻ với
  tôi" gồm cả mức Cả trung tâm và mức chia sẻ riêng cho mình.
* Tài nguyên của người khác vẫn ghi tên người tạo và có nhãn chỉ đọc (như hiện
  nay).

## 5. Thu hồi: luôn được, chỗ đã dùng giữ nguyên

Áp quy tắc của ADR-0040 D4.2 cho mọi tài nguyên, kể cả Media: thu hồi luôn được.
Đề hoặc nội dung đã dùng tài nguyên vẫn giữ và vẫn chạy (học viên vẫn mở được
Media theo quyền nội dung, ADR-0021 D5). Người bị thu hồi chỉ không thêm mới
được. Hộp xác nhận nói số chỗ của người khác đang dùng, không nêu tên.

Đây là thay đổi so với ADR-0021 D7 (chặn thu hồi). Lý do: người dùng khó hiểu vì
sao không gỡ được chia sẻ của chính mình. Chặn cũng không bảo vệ thêm gì, vì nội
dung đã dùng vẫn phát được theo D5.

## 6. Đề và tiêu chí chấm dùng cùng điều khiển

* Giáo viên chia sẻ được đề và tiêu chí chấm của mình theo ba mức.
* Quản trị để riêng được đề và tiêu chí chấm (ví dụ đề thi thật).
* Dữ liệu có sẵn giữ đúng hành vi hôm nay: đề đã xuất bản và tiêu chí chấm của
  quản trị nhận mức **Cả trung tâm**; của giáo viên nhận **Chỉ mình tôi**. Không
  giáo viên nào mất thứ đang dùng.
* Nhân bản đề vẫn theo ADR-0040 D5.2: câu người nhận không được dùng thì bị bỏ,
  hộp Nhân bản báo trước. Chia sẻ đề không tự mở câu hỏi riêng tư bên trong.

## 7. Dữ liệu (hướng, chi tiết ở database docs sau khi duyệt)

* Giữ cờ `is_shared` của câu hỏi, ngữ liệu với nghĩa "Cả trung tâm", đúng như
  ADR-0040 D6.4 đã để ngỏ ("chia sẻ cho từng người sau này thì thêm bảng").
* Thêm bảng chia sẻ theo người cho từng loại tài nguyên, theo mẫu
  `media_file_shares` (khoá kép với `customer_id`, có `revoked_at`, ghi ai chia
  sẻ, lúc nào). Không dùng một bảng đa hình chung, vì không có khoá ngoại thật để
  giữ cô lập tenant.
* Đề, tiêu chí chấm: thêm cờ "Cả trung tâm" và bảng chia sẻ theo người như trên.
* Mọi truy vấn của giáo viên tiếp tục chọn đúng một trong hai phạm vi: **dùng**
  (`usable`) và **sửa** (`scoped`). Mức rà hồi quy: HIGH.

---

# Điểm cần Owner chốt

Khuyến nghị của tôi in đậm.

1. **Quản trị thấy mọi thứ.** Mức "Chỉ mình tôi" vẫn để quản trị trung tâm thấy?
   * **A. Có (khuyến nghị).** Giữ ADR-0021 D2. Trung tâm vẫn quản lý được, giáo
     viên nghỉ không mất dữ liệu. Màn hình ghi rõ "quản trị trung tâm vẫn thấy".
   * B. Không: riêng tư cả với quản trị khác. Cần thêm Chủ trung tâm làm người
     cứu dữ liệu, chuyển quyền sở hữu khi có người nghỉ, và đổi toàn bộ truy vấn
     phía quản trị. Phức tạp hơn nhiều.
2. **Người được chọn gồm những ai?**
   * **A. Chỉ giáo viên (khuyến nghị nếu điểm 1 chọn A).** Quản trị đã thấy hết,
     chọn thêm quản trị không có tác dụng.
   * B. Cả quản trị (chỉ có nghĩa nếu điểm 1 chọn B).
3. **Chia sẻ cho nhóm.**
   * **A. Đợt đầu chọn nhiều người một lần. Nhóm có tên (tổ bộ môn) làm đợt sau
     nếu cần (khuyến nghị).**
   * B. Dùng luôn "Nhóm quyền giáo viên" (ADR-0033) làm nhóm chia sẻ. Không
     khuyến nghị: chuyển nhóm vì lý do quyền sẽ vô tình mở hoặc đóng tài liệu.
4. **Thu hồi.**
   * **A. Luôn được, chỗ đã dùng giữ nguyên, áp cả cho Media (khuyến nghị; sửa
     ADR-0021 D7).**
   * B. Giữ chặn thu hồi riêng cho Media.
5. **Đề và tiêu chí chấm của quản trị.**
   * **A. Chuyển sang cùng điều khiển. Dữ liệu cũ nhận mức Cả trung tâm, quản trị
     tự đặt riêng tư cho đề thi thật (khuyến nghị).**
   * B. Như A nhưng đề loại "Kiểm tra" có sẵn chuyển về Chỉ mình tôi. An toàn hơn
     với đề thật, nhưng giáo viên đang giao những đề đó sẽ mất.
   * C. Giữ chia sẻ tự động như hiện nay.
6. **Quyền của người nhận.**
   * **A. Chỉ dùng và Nhân bản (khuyến nghị).**
   * B. Thêm mức "Cùng sửa".

---

# Thứ tự làm sau khi duyệt

1. ADR mới (hoặc Amendment ADR-0040 và ADR-0021) ghi các quyết định trên, sau đó
   database docs, Review, migration.
2. **Đợt 1:** hộp thoại Chia sẻ dùng chung; câu hỏi lẻ và ngữ liệu có mức Người
   được chọn; popup Media chuyển sang cùng hộp thoại; quy tắc thu hồi thống nhất.
3. **Đợt 2:** đề và tiêu chí chấm theo cùng điều khiển, chuyển dữ liệu cũ như
   điểm 5.
4. **Đợt 3 (nếu Owner cần):** nhóm chia sẻ có tên.

Ngoài phạm vi: cùng sửa, chia sẻ chéo trung tâm, chuyển quyền sở hữu khi giáo
viên nghỉ, Bài thi tổ hợp (chưa rà trong đề xuất này), Khóa học mẫu (dùng phân
công giáo viên, không phải chia sẻ).

---

## Owner

Architecture Team

## Primary Consumers

* Owner
* Developer
* Reviewer
