# ADR-0045 — Logo của trung tâm

Version: 1.0

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-24

Proposal Date: 2026-12-24

Approval Date: 2026-12-24

Approved By: LearnForge Business/Architecture Owner

Document Path: adr/ADR-0045-Tenant-Logo.md

Related Documents:

* [LF-Navigation](../business/LF-Navigation.md): Tenant Branding
* [LF-Media](../platform/LF-Media.md): Certificate And Other Domains, Signed Delivery Principle
* [media_file_usages](../database/media/media_file_usages.md): `owner_type = customer`
* [ADR-0043](ADR-0043-Two-Login-Doors.md): hai cửa đăng nhập
* [ADR-0044](ADR-0044-User-Avatar.md): tiền lệ một ảnh mỗi chủ, chỉ tải lên, không đổi schema

---

# Context

`LF-Navigation` § Tenant Branding yêu cầu có Logo riêng cho mỗi trung tâm. Trước
ngày 2026-12-24 website học viên và khu quản trị của **mọi** trung tâm hiện logo
Master Korean; chân trang website ghi cứng tên, địa chỉ, người đại diện và mã số
thuế mẫu của một trung tâm cùng logo VISANG.

---

# Decision

## D1 — Một logo mỗi trung tâm, lưu bằng Media

1. Mỗi trung tâm có tối đa một logo, không bắt buộc.
2. Tệp là một dòng `media_files` của tenant. Trung tâm giữ logo bằng một dòng
   `media_file_usages`: `owner_type = customer`, `owner_id = saas_customers.id`,
   `usage_type = image`, `customer_id = owner_id`; tối đa một usage `active`.
3. `customer` là `owner_type` mới. Không thêm bảng, không thêm cột, không migration.

## D2 — Ai đổi, tệp nào

1. Chỉ `customer_admin` của chính trung tâm đổi và gỡ logo, ở trang **Tổ chức**.
2. Chỉ tải lên. Nhận **PNG, JPG, WEBP**, tối đa **2 MB**. Không nhận SVG vì tệp
   SVG có thể chứa mã chạy trên trình duyệt.
3. Tệp mới bị từ chối thì logo cũ giữ nguyên. Đổi hoặc gỡ logo thì tệp logo cũ bị
   xoá.
4. Tệp logo không hiện trong Thư viện Media, các bộ chọn, và không chia sẻ được.
5. Mỗi lần đổi, gỡ ghi `saas_audit_logs` (`customer.logo_updated`,
   `customer.logo_removed`).

## D3 — Nơi hiện

1. Website học viên: đầu trang và chân trang.
2. Hai cửa đăng nhập, các trang quên mật khẩu, đặt lại mật khẩu, xác minh email.
3. Menu khu quản trị và khu giáo viên. Menu thu gọn hiện **chữ cái đầu** của tên
   trung tâm.
4. Logo hiện cho cả khách chưa đăng nhập, qua link ký có hạn như mọi Media;
   không có link công khai cố định.

## D4 — Chưa có logo

Chưa tải logo, hoặc logo đang được quét, thì chỗ logo hiện **tên trung tâm**.
Không hiện logo Master Korean thay thế.

## D5 — Chân trang website

1. Chân trang dùng logo, tên, email và số điện thoại ở trang Tổ chức. Mục nào
   trống thì không hiện.
2. Bỏ địa chỉ, người đại diện, mã số thuế ghi cứng: LF chưa có chỗ nhập.
3. Dòng bản quyền ghi tên trung tâm.

---

# Consequences

* Trung tâm đang hiện logo Master Korean, kể cả HKCA, hiện tên bằng chữ cho đến
  khi tải logo lên.
* Đổi logo xong có thể hiện tên trung tâm trong ít phút, khi tệp mới đang được
  quét.
* Chân trang khu quản trị và trang đăng nhập quản trị, biểu tượng trên tab trình
  duyệt, và thư gửi đi không thuộc phạm vi ADR này.

---

# Implementation Notes

* `App\Services\TenantLogoService` (`current`, `image`, `set`, `remove`), khoá dòng
  `saas_customers` khi đổi. Route `POST`/`DELETE` `/admin/organization/logo`; không
  route nào nhận id trung tâm.
* Trước khi lưu, `App\Support\CleanImage` đọc đúng loại ảnh theo nội dung tệp, bỏ
  metadata, thu nhỏ về tối đa 1000 × 400. Ảnh đại diện (ADR-0044) dùng chung lớp này.
* `App\Support\ManagedMedia` giữ tệp logo và ảnh đại diện ngoài Thư viện, bộ chọn
  và chia sẻ.
* Component `<x-tenant-logo>` là chỗ duy nhất quyết định hiện logo hay tên.
* Test: `tests/Feature/TenantLogoTest.php`.

---

# Approval

Owner duyệt ngày 2026-12-24, theo đúng đề xuất ở cả bốn điểm: chưa có logo thì
hiện tên (D4); hiện ở mọi nơi nêu tại D3; chân trang dùng thông tin trung tâm (D5);
lưu bằng Media với `owner_type = customer`, PNG/JPG/WEBP tối đa 2 MB (D1, D2).
