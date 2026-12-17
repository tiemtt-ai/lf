# ADR-0044 — Ảnh đại diện người dùng

Version: 1.1

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-16

Proposal Date: 2026-12-16

Approval Date: 2026-12-16

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0044-User-Avatar.md

Related Documents:

* [LF-Core-User](../core/LF-Core-User.md): mục Future Profile (có `avatar`), User Security Rules
* [LF-Media](../platform/LF-Media.md): Simple business assets (upload-only, có Teacher Avatar, Student Avatar), Sharing gates 4.1 (nội dung của học viên)
* [media_file_usages](../database/media/media_file_usages.md): `owner_type = avatar`, `usage_type = avatar_image` đã có trong danh sách cho phép
* [ADR-0036 Amendment 1.24](ADR-0036-Assessment-Universal-Platform.md): Ảnh bìa của đề, tiền lệ một ảnh mỗi chủ bằng một dòng usage, không đổi schema
* [ADR-0021](ADR-0021-Media-Sharing-Within-Tenant.md): nội dung của học viên không chia sẻ
* [LF-Regression-Audit](../quality/LF-Regression-Audit.md): Authentication Audit, Navigation

---

# Context

Owner yêu cầu ngày 2026-12-16: trang **Thông tin cá nhân** của học viên
(`/profile`) cho tải **ảnh đại diện**, và bấm vào ảnh thì **xem ảnh lớn**.

Hiện trạng:

1. `LF-Core-User` (Approved) để `avatar` trong mục **Future Profile**; chưa có
   cột, bảng hay màn hình nào cho ảnh đại diện.
2. Media đã có sẵn `owner_type = avatar` và `usage_type = avatar_image` trong
   danh sách cho phép, nhưng chưa nơi nào dùng. `LF-Media` xếp Teacher Avatar,
   Student Avatar vào nhóm tài sản đơn giản **chỉ tải lên** (không chọn từ Thư
   viện).
3. Mọi chỗ hiện người dùng (thanh đầu trang, thẻ giáo viên của khoá học, danh
   sách) đang hiện **chữ cái đầu của tên**.
4. Ba vai có trang hồ sơ riêng: học viên `/profile`, giáo viên
   `/teacher/profile`, quản trị `/admin/my-account`.
5. Phần lớn học viên là học sinh lớp 1–12, nhiều em chưa đủ tuổi thành niên:
   ảnh của các em là dữ liệu cá nhân cần giữ kín.

Tiền lệ gần nhất là **Ảnh bìa của đề** (ADR-0036 Amendment 1.24): một ảnh mỗi
chủ, lưu bằng một dòng `media_file_usages`, không thêm bảng, không thêm cột.

---

# Decision

## D1 — Ảnh thuộc người dùng, không thuộc vai

1. Mỗi người dùng có **tối đa một ảnh đại diện**, không bắt buộc.
2. Ảnh gắn với **tài khoản** (`users.id`), không gắn với vai: người vừa là giáo
   viên vừa là quản trị chỉ có một ảnh.
3. Trang hồ sơ của **cả ba vai** cho đổi và gỡ ảnh (đợt đầu): học viên
   `/profile`, giáo viên `/teacher/profile`, quản trị `/admin/my-account`.
   Mỗi người chỉ đổi được ảnh của chính mình.

## D2 — Lưu bằng Media, không đổi schema

1. Tệp ảnh là một dòng `media_files` của tenant của người dùng (`customer_id`),
   `created_by` là chính người dùng.
2. Người dùng giữ ảnh bằng một dòng `media_file_usages`:
   `owner_type = avatar`, `owner_id = users.id`, `usage_type = avatar_image`.
   Tối đa **một usage `active`** mỗi người dùng.
3. **Không thêm bảng, không thêm cột, không migration.** `config/media.php`
   thêm `avatar` vào `owner_types`.
4. Media Domain vẫn sở hữu tệp, tải lên, xử lý và link ký có hạn. Domain User
   kiểm người sửa là chính chủ và cùng tenant.

## D3 — Chỉ tải lên, không chọn từ Thư viện

1. Ô ảnh đại diện chỉ có **Tải ảnh lên**, không có "Chọn từ Thư viện"
   (`LF-Media` Simple business assets).
2. Nhận **JPG, PNG, WEBP, HEIC**, tối đa **5 MB** (thấp hơn giới hạn chung của
   Media). Tệp khác bị từ chối với lời báo rõ.
3. Ảnh mới được tải và Media nhận xong thì mới gỡ ảnh cũ. Ảnh mới bị từ chối thì
   người dùng giữ ảnh cũ (như Ảnh bìa của đề, D3.1.2).
4. Hệ thống **không cắt ảnh** khi lưu: ảnh gốc được giữ nguyên. Chỗ hiện ảnh
   tròn dùng `object-fit: cover` để lấp khung vuông.

## D4 — Riêng tư

1. Ảnh đại diện là **dữ liệu cá nhân**: không chia sẻ, không công khai, không có
   link cố định. Ảnh chỉ hiện qua link ký có hạn như mọi Media.
2. Tệp ảnh đại diện **không hiện trong Thư viện Media** của bất kỳ ai, kể cả của
   chính chủ và của quản trị, và không có trong các bộ chọn Media. Nó chỉ được
   quản lý ở trang hồ sơ.
3. Ở đợt đầu, ảnh chỉ hiện cho **chính chủ** (D5). Hiện ảnh của người này cho
   người khác (giáo viên xem học viên, học viên xem giáo viên) là đợt sau và cần
   Owner chốt riêng ai được thấy ảnh của ai.

## D5 — Nơi hiện ảnh (đợt đầu)

1. **Trang hồ sơ** của ba vai: ảnh tròn cỡ lớn, kèm nút **Đổi ảnh** và **Gỡ ảnh**.
2. **Nút tài khoản trên thanh đầu trang**: website học viên, khu giáo viên, khu
   quản trị.
3. Chưa có ảnh, ảnh chưa xử lý xong hoặc ảnh lỗi thì giữ **chữ cái đầu của tên**
   như hiện nay.
4. Các chỗ khác (danh sách học viên, thẻ giáo viên của khoá học, trang chấm bài)
   giữ chữ cái đầu cho tới đợt sau (D4.3).

## D6 — Bấm xem ảnh lớn

1. Ở trang hồ sơ, bấm vào ảnh đại diện mở **ảnh gốc** trong một hộp xem lớn ở
   giữa màn hình.
2. Đóng bằng nút **×**, phím **Esc** hoặc bấm ra ngoài ảnh. Bàn phím mở được
   (ảnh là một nút có nhãn "Xem ảnh lớn").
3. Ảnh ở nút tài khoản trên thanh đầu trang không mở hộp xem: bấm vào vẫn mở
   menu tài khoản như hiện nay.

## D7 — Gỡ ảnh và tài khoản

1. **Gỡ ảnh**: usage chuyển `detached`, và tệp ảnh bị **xoá khỏi Media** vì nó
   là ảnh riêng, không dùng ở đâu khác. Đây là ngoại lệ có chủ ý của quy tắc
   "Media không tự xoá" (rà khoá học lần 2, 2026-11-10), vì lý do riêng tư.
2. Đổi ảnh: ảnh cũ được xoá theo cùng cách sau khi ảnh mới đã thay chỗ.
3. Tài khoản bị khoá giữ ảnh; tài khoản bị xoá thì ảnh bị xoá theo.
4. Quản trị **không** đổi hay gỡ ảnh của người khác ở đợt đầu.

## D8 — Sửa tài liệu sau khi duyệt

1. `LF-Core-User`: chuyển `avatar` từ Future Profile sang hồ sơ đã có, dẫn về
   ADR này.
2. `LF-Media`: ghi `avatar` là owner đã dùng, ẩn khỏi Thư viện (D4.2), ngoại lệ
   xoá tệp (D7.1).
3. Database docs `media_file_usages`: quy tắc một usage `active` mỗi người dùng.
4. Không có tài liệu Governance nào phải sửa.

Đã sửa 2026-12-16 sau khi duyệt: `LF-Core-User` 1.5, `LF-Media` 1.24, `media_file_usages` 1.5.

---

# Consequences

## Tích cực

* Học viên, giáo viên, quản trị có ảnh riêng thay cho chữ cái, dễ nhận ra tài
  khoản của mình.
* Không đổi schema; dùng lại cách lưu, xử lý, link ký có hạn của Media và tiền lệ
  Ảnh bìa của đề.
* Ảnh của học sinh không lộ ra ngoài chính chủ ở đợt đầu.

## Đánh đổi

* Ảnh chưa hiện cho giáo viên và bạn học (D4.3), nên lợi ích "nhận ra nhau" chờ
  đợt sau.
* Ảnh HEIC hiện được hay không phụ thuộc vào bước xử lý ảnh của Media; ảnh chưa
  xử lý xong thì tạm hiện chữ cái đầu.
* Xoá tệp khi gỡ ảnh (D7.1) là ngoại lệ của quy tắc Media chung, cần test riêng.

## Không đổi

* Đăng nhập, phân quyền, chuyển hướng theo vai.
* Các trường hồ sơ khác, đổi mật khẩu.
* Thư viện Media, chia sẻ ba mức (ADR-0041) với mọi loại tệp khác.

---

# Implementation Notes

Đã làm ngày 2026-12-16:

* `App\Services\UserAvatarService` (khuôn `AssessmentQuizCoverService`): `current`,
  `url`, `set`, `remove`. Đổi và gỡ khoá dòng `users` của chính chủ trong
  transaction, nên hai tab không tạo hai usage `active`. Tệp mới được tải lên
  trước rồi mới thay chỗ, nên tệp bị từ chối thì ảnh cũ vẫn còn. Tệp cũ xoá bằng
  `MediaService::deleteMediaIfUnused(id, chủ ảnh)`: chỉ xoá khi không còn usage
  nào và đúng tệp chính chủ tải lên.
* Trước khi lưu, ảnh được xoay đúng chiều và **bỏ hết metadata** (ảnh điện thoại
  có toạ độ nơi chụp); HEIC được chuyển sang JPEG để mọi trình duyệt hiện được
  (Imagick). Media lưu ảnh với `file_type = image`, `module = user`,
  `entity_type = avatars`. Ảnh mới qua bước quét như mọi Media; trong lúc chờ,
  trang hồ sơ báo "Ảnh đang được xử lý" và vẫn hiện chữ cái.
* Link ký của ảnh hết hạn theo khung 3 giờ cố định chứ không theo từng trang,
  nên các trang trong cùng khung dùng chung một link: trình duyệt giữ ảnh, nút
  tài khoản không nháy khi chuyển trang.
* Route `POST`/`DELETE` `…/avatar` trong nhóm route hồ sơ của từng vai:
  `/profile/avatar`, `/teacher/profile/avatar`, `/admin/my-account/avatar`.
  Không route nào nhận id người dùng (D7.4).
* Partial `partials/account/avatar.blade.php` (phần ảnh và phần nút, hai hộp
  `<dialog>`: xem ảnh lớn, xác nhận Gỡ ảnh) và `resources/js/user-avatar.js`.
  Trang hồ sơ học viên có khối Ảnh đại diện đầu thẻ thông tin; trang tài khoản
  giáo viên, quản trị dùng ảnh ở phần tổng quan.
* Nút tài khoản trên thanh đầu trang hiện ảnh khi có. Khi chưa có thì giữ đúng
  như hiện nay: ở ba khu là **biểu tượng người**, không phải chữ cái (phần Bối
  cảnh mục 3 ghi chưa đúng chỗ này).
* Ẩn khỏi Thư viện (D4.2): danh sách, số đếm theo tab, bộ lọc "nơi dùng", bộ
  chọn Media; không chia sẻ được (`MediaShareService::apply` trả 404), không gắn
  được vào chỗ khác (`lockForAttach`, `AssessmentPromptMediaService::usable`).
* D7.3: LF chưa có chức năng xoá tài khoản. Khi có, chức năng đó phải gọi
  `UserAvatarService::remove` hoặc xoá usage `avatar` cùng tệp.
* Test `tests/Feature/UserAvatarTest.php` (7 test). Đã thử trên trình duyệt cả
  ba vai, có điện thoại và HEIC.

---

# Approval

Owner duyệt ngày 2026-12-16 ("Duyệt cả 4 điểm"), theo đúng đề xuất:

1. **D1.3** — cả ba vai đổi được ảnh ngay đợt đầu.
2. **D5** — đợt đầu chỉ hiện ảnh ở trang hồ sơ và nút tài khoản trên thanh đầu
   trang.
3. **D7.1** — gỡ hoặc đổi ảnh thì xoá hẳn tệp ảnh cũ, vì riêng tư.
4. **D3.2** — giới hạn 5 MB và bốn loại ảnh JPG, PNG, WEBP, HEIC.
