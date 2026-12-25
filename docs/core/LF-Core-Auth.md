# LF-Core-Auth.md

Version: 1.4

Document Status: Approved

Implementation Status: Unknown

Last Updated: 2026-12-24

Document Path: core/LF-Core-Auth.md

---

# LF-Core Authentication Architecture

LF-Core Authentication là hệ thống xác thực, phân quyền và cô lập tenant của LearnForge.

Mục tiêu:

* Xác thực người dùng
* Xác định tenant hiện tại
* Bảo vệ dữ liệu giữa các tenant
* Điều hướng người dùng đúng khu vực làm việc
* Làm nền tảng cho toàn bộ hệ thống LMS SaaS

---

# Design Objectives

Hệ thống Authentication của LearnForge được thiết kế theo các nguyên tắc:

* Multi-Tenant First
* Security First
* Simplicity First
* Enterprise Ready

Mọi cơ chế xác thực đều phải đảm bảo:

* Tenant Isolation
* Role Isolation
* Secure Authentication
* Secure Password Recovery
* Secure Email Verification

---

# Authentication Flow Overview

```text
User Request

↓

Resolve Tenant

↓

Authenticate User

↓

Validate Tenant Ownership

↓

Validate Role

↓

Redirect To Role Experience
```

---

# Core Components

Authentication Foundation bao gồm:

```text
Tenant Resolution

↓

Tenant Context

↓

User Authentication

↓

Role Authorization

↓

Role Experience Access Control
```

---

# Tenant Resolution

## Purpose

Xác định tenant hiện tại dựa trên domain hoặc subdomain.

---

## Example

```text
kaha.learnforge.vn
```

↓

```text
ResolveTenant
```

↓

```text
saas_customer_domains
```

↓

```text
saas_customers
```

↓

```text
TenantContext
```

↓

```text
customer_id = 1
```

---

# Supported Resolution Methods

## Subdomain

```text
kaha.learnforge.vn
```

```text
visang.learnforge.vn
```

```text
abcschool.learnforge.vn
```

---

## Custom Domain

```text
academy.com
```

```text
learn.company.vn
```

---

# Tenant Context

## Purpose

TenantContext là nguồn tenant hiện hành của toàn bộ request.

---

## Responsibilities

Cung cấp:

```php
TenantContext::customer()

TenantContext::customerId()

TenantContext::slug()

TenantContext::themeKey()

TenantContext::layoutKey()
```

---

# Core Principle

Mọi dữ liệu nghiệp vụ phải được truy vấn theo:

```php
TenantContext::customerId()
```

---

# Example

Đúng:

```php
DB::table('users')
    ->where('customer_id', TenantContext::customerId())
    ->get();
```

Sai:

```php
DB::table('users')->get();
```

---

# User Architecture

LearnForge sử dụng:

```text
users
```

làm bảng xác thực trung tâm.

---

# Core Fields

```text
id

customer_id

role

status

name

email

password

email_verified_at
```

---

# User Ownership

Mọi user đều thuộc:

```text
customer_id
```

---

# Example

```text
Tenant A

customer_id = 1

Users:
- Admin
- Teachers
- Students
```

---

```text
Tenant B

customer_id = 2
```

không thể truy cập dữ liệu của Tenant A.

---

# Authentication Method

LearnForge sử dụng:

Laravel Authentication

làm nền tảng xác thực.

---

# Login Endpoint

Hai cửa trên tên miền trung tâm
([ADR-0043](../adr/ADR-0043-Two-Login-Doors.md)):

| Cửa | Dành cho | Giao diện |
|---|---|---|
| `/login` | Học viên | Website của trung tâm |
| `/admin/login` | Quản trị và giáo viên | Màn hình quản trị |

Quên và đặt lại mật khẩu cũng có hai giao diện: `/forgot-password`,
`/reset-password/{token}` và `/admin/forgot-password`,
`/admin/reset-password/{token}`. Link trong email chọn theo vai của tài khoản.

---

# Design Rule

Hai cửa chỉ khác giao diện. Xác định trung tâm, xác thực, giới hạn số lần thử
(một khoá cho cả hai cửa, xem Sign-in Limits) và phiên đăng nhập dùng chung.

Cửa nào cũng nhận mọi vai và chuyển theo vai; không chặn "sai cửa". Sai email
hoặc mật khẩu báo cùng một câu, không lộ vai.

Không có cửa thứ ba theo vai (`/admin-login`, `/teacher-login`,
`/student-login`, `/teacher/login`).

`/login?experience=student` cũ chuyển hẳn (301) về `/login`.

---

# Sign-in Limits — 2026-12-24 (Owner, Implemented)

Đếm số lần sai mật khẩu; chạm một mức thì phải đợi hết khoảng thời gian đó (`LoginRequest`):

| Đếm theo | Mức | Chặn |
|---|---|---|
| Tài khoản (trung tâm + email) và IP | 5 lần trong 1 phút | Một người dò mật khẩu |
| Tài khoản, từ mọi IP | 20 lần trong 15 phút | Nhiều máy cùng dò một tài khoản |
| IP, mọi tài khoản | 100 lần trong 15 phút | Một máy dò nhiều tài khoản; đặt rộng vì cả trường có thể chung một IP |

* Đăng nhập đúng xoá hai mức đầu.
* Tài khoản bị khóa: chỉ người nhập đúng mật khẩu mới thấy lời báo bị khóa; sai mật khẩu vẫn là
  câu báo chung.
* Quên mật khẩu: 5 lần/phút theo tài khoản và IP, 10 lần/giờ theo tài khoản, 30 lần/phút theo IP.
* Chạy sau proxy mà chưa đặt `TRUSTED_PROXIES` thì mọi người chung một IP và chung mức thứ ba
  ([LF-Tech-Runtime-Requirements](../tech/LF-Tech-Runtime-Requirements.md) § 13.1).

`saas_audit_logs` ghi: `auth.login`, `auth.login_limited` (một dòng cho lần chạm mức, `after.scope`
là `account_ip`, `account` hoặc `ip`), `auth.password_reset`, `auth.email_verified`.

---

# Why Two Doors

Học viên là số đông và cần link ngắn nhất trên website của trung tâm. Quản trị
và giáo viên cần màn hình riêng, không lẫn menu bán khóa học. Một cơ chế chung
giữ:

* complexity thấp
* maintenance cost thấp
* không ai bị kẹt vì vào nhầm cửa

---

# Login Flow

```text
User Login

↓

Authenticate

↓

Check Status

↓

Check Tenant

↓

Check Role

↓

Redirect
```

---

# Role Architecture

Current Roles:

```text
customer_admin

teacher

student
```

---

# Future Role

```text
super_admin
```

---

# Customer Admin

Portal:

```text
/admin
```

Responsibilities:

* User Management
* Course Management
* Assessment Management
* Reports
* Billing
* Settings

---

# Teacher

Portal:

```text
/teacher
```

Responsibilities:

* Teaching
* Lessons
* Exams
* Grading
* Student Monitoring

---

# Student

Experience:

```text
Tenant Website
```

Student không có portal riêng.

Student học trên Tenant Website sau login.

Responsibilities:

* Learning
* Quiz
* Assignment
* AI Tutor

---

# Redirect Strategy

Sau khi login, ở cửa nào cũng vậy:

| Vai | Đến |
|---|---|
| `customer_admin` | `/admin` |
| `teacher` | `/teacher` |
| `student` | `/my-courses`, hoặc trang điểm danh QR nếu học viên mở link điểm danh trước khi đăng nhập |

Đăng xuất: học viên về `/login`, quản trị và giáo viên về `/admin/login`.

Liên kết xác minh email mở khi chưa đăng nhập: về cửa của vai tài khoản đó, đăng nhập xong quay lại
đúng liên kết. Ngoài liên kết này và trang điểm danh QR, đăng nhập không quay lại trang nào khác.

Khách chưa đăng nhập mở trang `admin.*` hoặc `teacher.*` về `/admin/login`;
các trang khác về `/login`.

---

# Student Authentication Experience

Student đăng nhập ở `/login` trên Tenant Website và học trên Tenant Website.

Không tạo portal riêng cho Student.

---

# Middleware Architecture

LearnForge sử dụng nhiều lớp middleware.

---

# ResolveTenant

Purpose:

Xác định tenant hiện tại.

---

# Auth

Purpose:

Xác thực người dùng.

---

# Verified

Purpose:

Bắt buộc email đã xác thực.

---

# TenantUser

Purpose:

Đảm bảo user thuộc tenant hiện tại.

---

# Role

Purpose:

Giới hạn quyền truy cập theo role.

---

# Middleware Stack

```text
tenant

↓

auth

↓

verified

↓

tenant.user

↓

role
```

---

# Route Protection Example

Admin:

```php
Route::middleware([
    'tenant',
    'auth',
    'verified',
    'tenant.user',
    'role:customer_admin'
]);
```

---

Teacher:

```php
role:teacher
```

---

Student:

```php
role:student
```

---

# Tenant Isolation Rules

Đây là nguyên tắc quan trọng nhất.

---

# Rule 1

Mọi dữ liệu đều thuộc về:

```text
customer_id
```

---

# Rule 2

Không truy vấn dữ liệu ngoài tenant hiện hành.

---

# Rule 3

Không sử dụng dữ liệu từ tenant khác.

---

# Rule 4

Mọi module mới đều phải hỗ trợ tenant isolation.

Bao gồm:

* Course
* Assessment
* Media
* Track
* AI

---

# Password Reset Architecture

LearnForge sử dụng:

Tenant Scoped Password Reset

---

# Security Goal

Ngăn chặn:

* Cross Tenant Recovery
* Tenant Discovery
* User Enumeration

---

# Validation Rules

Password reset yêu cầu:

* email tồn tại
* customer_id đúng
* user active

---

# Generic Response

Luôn trả về:

```text
If your email exists in our system,
we will send a password reset link.
```

Tìm tài khoản và gửi thư chạy sau khi đã trả lời, nên thời gian trả lời và máy chủ thư hỏng cũng
không cho biết email có tài khoản hay không.

---

# Password Change — 2026-12-24 (Owner, Implemented)

* Đổi hoặc đặt lại mật khẩu, do chính chủ hay do quản trị, làm mọi phiên khác của tài khoản
  đó hết hiệu lực ở request kế tiếp (`AuthenticateSession`, bật trong `bootstrap/app.php`),
  kể cả phiên "ghi nhớ đăng nhập".
* Tài khoản bị khóa giữa phiên: request kế tiếp đăng xuất người đó và đưa về cửa đăng nhập
  của vai kèm lời báo; request JSON nhận 403 với cùng lời báo (`RequireTenantUser`).

---

# Email Verification

LearnForge sử dụng:

Laravel MustVerifyEmail

---

# Verification Requirements

User phải:

```text
email_verified_at != null
```

để truy cập khu vực được bảo vệ.

---

# Verification Security

Luồng xác thực email phải:

* tenant scoped
* authenticated
* tenant validated

Liên kết hết hạn, bị sửa hoặc gửi tới email cũ: về trang gửi lại thư kèm lời báo. Đang đăng nhập bằng
tài khoản khác: trang riêng nói rõ và cho đăng xuất (403).

---

# Account Mail — 2026-12-24 (Owner, Implemented)

Thư xác minh và thư đặt lại mật khẩu (`App\Support\AccountMail`, view `mail.account`):

* Ngôn ngữ của trang đã yêu cầu gửi (vi, en); nêu tên trung tâm ở tiêu đề, người gửi và nội dung.
* Tên trung tâm do người đăng ký tự đặt nên chỉ vào thư dưới dạng chữ thường: không tạo được liên
  kết hay định dạng.
* Máy chủ thư hỏng không làm hỏng việc đã lưu: trang kế tiếp báo chưa gửi được và cho gửi lại.

---

# Tenant Registration — 2026-12-24 (Owner, Implemented)

* Trung tâm được tạo ngay khi đăng ký, rồi trang `/register-customer/done` cho địa chỉ truy cập và
  bước tiếp theo.
* Tên dành riêng (`www`, `admin`, `api`, `mail`, `login`, `support`…, mọi tên chứa `learnforge`)
  không đăng ký được: `App\Support\TenantAddress`.
* Email và mật khẩu theo quy tắc chung `AccountRules`. Một email chỉ dùng ở một trung tâm.
* Quá 7 ngày chưa xác minh: `tenant:release-unverified` (03:45 hằng ngày) nhả địa chỉ và email. Không
  xoá gì: trung tâm và tài khoản chuyển `inactive`, mang tên khác, có ghi `saas_audit_logs`
  (`customer.registration_released`). Chỉ áp cho trung tâm chưa từng dùng: chủ là tài khoản duy nhất,
  chưa từng xác minh hay sửa, và nhật ký chỉ có đăng ký, đăng nhập.
* Tên miền riêng: chưa có màn hình cho trung tâm tự khai báo (Owner để sau).

---

# Paused Tenant — 2026-12-24 (Owner, Implemented)

Trung tâm `suspended` hoặc `inactive`: mọi trang trả 503 với lời báo tạm ngưng, không xác định tenant
nên không đăng nhập hay đọc được gì. Trung tâm `archived` và địa chỉ không có thật: 404.

---

# Security Headers — 2026-12-24 (Owner, Implemented)

Mọi trả lời từ PHP có `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`,
`Referrer-Policy: strict-origin-when-cross-origin`, và `Strict-Transport-Security` khi chạy https
(`SecurityHeaders`). Header mà trả lời đã có thì giữ nguyên, nên Media giữ quy tắc riêng.

---

# Active Customer Admin Protection

## Business Rule

Mỗi tenant luôn phải có:

ít nhất một customer_admin đang hoạt động.

---

# Protected Actions

Không cho phép:

* xoá admin cuối cùng
* disable admin cuối cùng
* hạ quyền admin cuối cùng

---

# Goal

Ngăn tenant mất quyền quản trị.

---

# Security Foundation

Các lớp bảo vệ hiện tại:

```text
Tenant Isolation

Tenant Scoped Password Reset

Tenant Scoped Email Verification

Active Customer Admin Protection
```

---

# Development Rules

Khi phát triển module mới:

luôn kiểm tra:

```text
customer_id
```

trước tiên.

---

# Examples

Course Module

```text
customer_id
```

---

Assessment Module

```text
customer_id
```

---

Media Module

```text
customer_id
```

---

Track Module

```text
customer_id
```

---

AI Module

```text
customer_id
```

---

# Teacher Permissions — 2026-11-17 (Approved, Implemented)

[ADR-0033](../adr/ADR-0033-Teacher-Permissions-And-Tenant-Owner.md). Thứ tự kiểm tra của
một request trong khu giáo viên:

```text
ResolveTenant → Authentication → role:teacher → quyền của nhóm (nếu việc đó thuộc bảy quyền) → phân công
```

* Quyền được kiểm tra ở máy chủ tại một điểm chung (`TeacherPermissions::may()`, middleware
  `teacher.may:<khoá>`); ẩn nút không thay cho kiểm tra này.
* Thiếu quyền trả 403 cho request ghi; mục menu và nút tương ứng không hiện.
* Màn Lớp học mở cho giáo viên (ADR-0033 D7): ngoài khoá `class.manage` hay `class.delete`,
  bước phân công là "giáo viên chính đang hoạt động của lớp" (trừ tạo lớp). Ghi danh, phân
  công giáo viên của lớp, bộ quy tắc điểm danh và lưu trữ vẫn chỉ `role:customer_admin`.
* Quản trị không đi qua bước quyền của nhóm. Riêng thao tác tạo hoặc thay đổi tài khoản quản
  trị (kể cả nâng một người dùng lên quản trị) chỉ Chủ trung tâm làm được.

---

# Future Enhancements

Planned:

```text
RBAC

Permission Matrix

Audit Logs

Session Monitoring

SSO

OAuth

SAML
```

---

# Core Authentication Principles

1. One Login System (hai cửa, một cơ chế — ADR-0043)

2. Tenant First

3. Security First

4. Least Privilege

5. Every User Belongs To A Customer

6. Every Request Must Respect Tenant Boundaries

---

# Final Statement

Authentication trong LearnForge không chỉ là đăng nhập.

Nó là nền tảng đảm bảo:

* Tenant Isolation
* Security
* Role Separation
* Data Ownership

cho toàn bộ hệ sinh thái LearnForge.

Mọi module trong LF-Core và LF-SaaS đều phải kế thừa các nguyên tắc được định nghĩa trong tài liệu này.

---

End of LF-Core-Auth
