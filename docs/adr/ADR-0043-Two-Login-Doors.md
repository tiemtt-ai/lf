# ADR-0043 — Hai cửa đăng nhập

Version: 1.0

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-16

Proposal Date: 2026-12-16

Approval Date: 2026-12-16

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0043-Two-Login-Doors.md

Related Documents:

* [LF-Architecture-Guardrails — Authentication Guardrails](../governance/LF-Architecture-Guardrails.md#authentication-guardrails): Rule 1 và Rule 2 được sửa theo D8
* [LF-Core-Auth](../core/LF-Core-Auth.md): Login Endpoint, Design Rule, Why Single Login, Redirect Strategy
* [LF-Regression-Audit](../quality/LF-Regression-Audit.md): mục Authentication Audit / Login
* [ADR-0033 — Teacher Permissions And Tenant Owner](ADR-0033-Teacher-Permissions-And-Tenant-Owner.md): vai `customer_admin`, `teacher` không đổi

---

# Context

Guardrails quy định "chỉ có một màn hình đăng nhập `/login`" và cấm
`/admin-login`, `/teacher-login`, `/student-login`. Code hiện tại giữ một route
`/login` nhưng chia hai giao diện bằng tham số:

| Link hiện tại | Giao diện | Nhận vai |
|---|---|---|
| `/login` | Màn hình quản trị ("ADMIN – Quản trị hệ thống") | `customer_admin`, `teacher` |
| `/login?experience=student` | Website của trung tâm | `student` |

Đăng nhập đúng mật khẩu ở sai giao diện thì bị đăng xuất và nhận thông báo "sang
trang kia" (`LoginExperience::acceptsRole`, `login_role_notice`).

Vấn đề Owner nêu ngày 2026-12-16:

1. Học viên là số đông: học sinh tiểu học, THCS, THPT, sinh viên, người học ở
   trung tâm. Link họ dùng lại dài và có tham số `?experience=student`, khó đọc,
   khó đọc qua điện thoại cho phụ huynh.
2. Link gọn `/login` lại thuộc về quản trị và giáo viên, là số ít.
3. Người bấm nhầm giao diện bị chặn và phải đổi trang, dù tài khoản hợp lệ.

Owner cho phép sửa quy định nếu cần, miễn link và màn hình hợp lý.

## Phương án đã cân nhắc

| Phương án | Ưu | Nhược |
|---|---|---|
| A. Một trang `/login` cho cả ba vai | Đúng Guardrails nguyên văn | Quản trị và giáo viên mất màn hình riêng, phải đăng nhập trong giao diện bán khóa học |
| B. Đảo mặc định: `/login` cho học viên, `/login?experience=staff` cho quản trị | Không sửa Guardrails | Link quản trị vẫn có tham số |
| **C. Hai cửa `/login` và `/admin/login`, cùng một cơ chế** | Link gọn cho cả hai nhóm, mỗi nhóm có màn hình hợp với mình | Phải sửa Guardrails Rule 1, Rule 2 |

Chọn C.

---

# Decision

## D1 — Hai cửa trên tên miền trung tâm

| Cửa | Dành cho | Giao diện |
|---|---|---|
| `/login` | Học viên | Website của trung tâm (header, menu, logo, chân trang), như giao diện `?experience=student` hiện nay |
| `/admin/login` | Quản trị (`customer_admin`) và giáo viên (`teacher`) | Màn hình quản trị hiện nay, thêm dòng phụ "Dành cho quản trị viên và giáo viên" |

1. Áp cho tên miền con và tên miền riêng của trung tâm. Tên miền gốc của
   LearnForge không đổi.
2. Không có cửa thứ ba. Không tạo `/teacher/login`: giáo viên dùng chung cửa
   quản trị.
3. Trang chính sau đăng nhập không đổi: `/admin` cho quản trị, `/teacher` cho
   giáo viên.

## D2 — Một cơ chế đăng nhập

Hai cửa chỉ khác giao diện. Phần còn lại dùng chung:

1. Cùng xác định trung tâm trước, rồi xác thực (Guardrails Authentication Rule 3
   giữ nguyên): tài khoản trung tâm A không đăng nhập được ở trung tâm B, dù vào
   cửa nào.
2. Cùng kiểm trạng thái tài khoản, vai được phép (`customer_admin`, `teacher`,
   `student`), xác minh email.
3. Cùng giới hạn số lần thử theo email + IP. Hai cửa dùng **một**
   khoá giới hạn, nên đổi cửa không được thêm lượt thử.
4. Cùng phiên đăng nhập, cùng đăng xuất.

## D3 — Cửa nào cũng nhận mọi vai, chuyển theo vai

1. Đăng nhập đúng ở cửa nào cũng vào được, rồi chuyển theo vai:
   * `customer_admin` → `/admin`
   * `teacher` → `/teacher`
   * `student` → `/my-courses`, hoặc trang điểm danh QR nếu học viên mở link
     điểm danh trước khi đăng nhập (giữ quy tắc hiện tại).
2. Bỏ việc chặn "sai cửa" và thông báo "sang trang kia". Giáo viên bấm
   "Đăng nhập" trên website vẫn vào trang giáo viên. Học viên lỡ mở
   `/admin/login` vẫn vào "Khóa học của tôi".
3. Sai email hoặc mật khẩu báo cùng một câu ở cả hai cửa, không lộ vai của tài
   khoản. Việc bỏ D3.2 còn bớt một chỗ lộ vai: hiện nay nhập đúng mật khẩu ở sai
   giao diện cho biết tài khoản là học viên hay quản trị.

## D4 — Giao diện và lời dẫn

1. `/login` dùng lời dẫn chung cho người học, không gắn một độ tuổi hay cấp học
   (khách hàng gồm học sinh lớp 1–12, sinh viên, trung tâm).
2. Nút "Đăng nhập" trên header website, thẻ khóa học, trang đề trỏ `/login`.
3. Website không có link tới `/admin/login` (header, menu, chân trang). Quản trị
   và giáo viên lưu link hoặc được trung tâm gửi link.
4. `/admin/login` giữ chọn ngôn ngữ như hiện nay.

## D5 — Mỗi người về đúng cửa của mình

| Tình huống | Học viên | Quản trị, giáo viên |
|---|---|---|
| Đăng xuất | `/login` | `/admin/login` |
| Chưa đăng nhập mà mở trang cần đăng nhập | Trang học viên (`student.*`) và các trang không thuộc nhóm bên phải → `/login` | Trang `admin.*`, `teacher.*` → `/admin/login` |
| Quên mật khẩu | `/forgot-password` (giao diện website) | `/admin/forgot-password` (giao diện quản trị) |
| Link đặt lại mật khẩu trong email | `/reset-password/{token}` | `/admin/reset-password/{token}` |
| Sau khi đặt lại mật khẩu | `/login` | `/admin/login` |

1. Giao diện trang đặt lại mật khẩu chọn theo vai của tài khoản nhận email, như
   hiện nay.
2. Các trang quên và đặt lại mật khẩu dùng chung một cơ chế, một giới hạn gửi
   email (`throttle:password-reset`), chỉ khác giao diện.
3. Các route mới của cửa quản trị nằm ngoài nhóm route `admin.*` cần đăng nhập
   và vai: chỉ có middleware `guest`.

## D6 — Link cũ không hỏng

1. `/login?experience=student` chuyển hẳn (301) về `/login`.
2. Link đặt lại mật khẩu đã gửi trước đây (có `?experience=student`) vẫn mở
   được; tham số bị bỏ qua.
3. Quản trị, giáo viên còn lưu `/login` vẫn đăng nhập được nhờ D3 và vào đúng
   trang của mình.

## D7 — Phần code bị bỏ

1. Bỏ tham số `experience` và lớp `App\Support\LoginExperience`.
2. Bỏ thông báo sai cửa (`login_role_notice`) và các chuỗi dịch chỉ dùng cho nó.
3. Mỗi cửa còn đúng một bộ view (đăng nhập, quên mật khẩu, đặt lại mật khẩu).
   Tên tệp view và tên route không chứa `admin-login`, `teacher-login`,
   `student-login`, để kiểm tra grep của Regression Audit vẫn dùng được.

## D8 — Sửa Governance và tài liệu sau khi duyệt

Sau khi Owner duyệt ADR này:

1. Guardrails, Authentication Guardrails:
   * Rule 1 đổi thành: "Trên tên miền trung tâm có đúng hai cửa đăng nhập:
     `/login` (học viên) và `/admin/login` (quản trị, giáo viên). Hai cửa dùng
     một cơ chế xác thực và chuyển theo vai (ADR-0043)."
   * Rule 2 giữ lệnh cấm `/admin-login`, `/teacher-login`, `/student-login`, thêm
     cấm cửa thứ ba theo vai, kể cả `/teacher/login`.
2. LF-Core-Auth: Login Endpoint, Design Rule, Why Single Login, Redirect Strategy
   (học viên về `/my-courses`, không phải `/`), Student Authentication
   Experience.
3. LF-Regression-Audit, mục Login: thêm `[ ] /admin/login tồn tại`,
   `[ ] Cửa nào cũng nhận mọi vai`.
4. Cập nhật danh mục ADR trong `adr/README.md` và `LF-INDEX.md`.

---

# Consequences

## Tích cực

* Học viên có link ngắn nhất: `<trung tâm>/login`.
* Quản trị và giáo viên có link gọn, màn hình riêng, không lẫn menu bán khóa học.
* Không ai bị chặn vì vào nhầm cửa.
* Ít code hơn: bỏ tham số, lớp `LoginExperience`, thông báo sai cửa.

## Đánh đổi

* Có hai URL đăng nhập thay vì một. Trung tâm phải nhớ link quản trị.
* Sửa Guardrails Authentication Rule 1, Rule 2.

## Không đổi

* Tenant isolation, `customer_id` ownership, vai chính thức.
* Không có bảng hay migration mới.
* Tên miền gốc, đăng ký trung tâm, xác minh email.

---

# Implementation Notes

Đã làm 2026-12-16, sau khi ADR được duyệt và Guardrails đã sửa theo D8.

1. Route: thêm `/admin/login`, `/admin/forgot-password`,
   `/admin/reset-password/{token}` (middleware `guest`), dùng chung controller
   với cửa học viên. Route `/login` giữ tên `login`.
2. Controller: bỏ kiểm vai theo cửa; chọn view theo cửa; đăng xuất và
   `redirectGuestsTo` theo D5.
3. Link: thay mọi `route('login', ['experience' => 'student'])` bằng
   `route('login')` (header website, thẻ khóa học, trang khóa học, trang đề,
   layout auth, điểm danh QR, hồ sơ).
4. Email đặt lại mật khẩu: link theo vai (D5).
5. Test: `LoginExperienceSeparationTest` viết lại thành `LoginDoorsTest` (mỗi cửa
   nhận ba vai, chuyển đúng trang, giữ tenant isolation, giới hạn thử dùng chung,
   sai mật khẩu không lộ vai, link cũ 301, khách chưa đăng nhập về đúng cửa); sửa
   `AuthFlowTest`, `RoleProfileTest`, `TenantWebsiteUiTest`,
   `LiveClassAttendanceCheckInTest`, `LocaleSwitcherTest`.
6. Kiểm trên trình duyệt ở `hkca.localhost:8010` với ba vai, cả hai cửa, quên
   mật khẩu, đăng xuất.
7. Cập nhật tài liệu hướng dẫn sử dụng có nhắc link đăng nhập.

---

# Approval

| Mục | Trạng thái |
|---|---|
| Owner duyệt D1–D8 | Đã duyệt 2026-12-16 |
| Sửa Guardrails theo D8 | Đã sửa 2026-12-16 |
| Implementation | Đã làm 2026-12-16 (test `LoginDoorsTest`, thử ba vai trên `hkca.localhost:8010`) |
