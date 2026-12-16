# LF-Architecture-Guardrails.md

Version: 1.3

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-16

Document Path: governance/LF-Architecture-Guardrails.md

---

# Purpose

Tài liệu này định nghĩa các constraint bắt buộc để thực thi kiến trúc
LearnForge.

Canonical principles nằm tại:

[LF-Architecture-Principles.md](LF-Architecture-Principles.md)

Mọi thay đổi hệ thống phải tuân thủ các nguyên tắc trong tài liệu này.

Nếu một thay đổi vi phạm Guardrails:

```text
STOP

Report

Review

Approve

Then Implement
```

Không được tự ý thay đổi.

---

# Existing-Feature Change Guardrail

Không được âm thầm thay đổi source of truth, domain ownership, tenant/auth
boundary, public contract, lifecycle, historical data hoặc backward
compatibility của nghiệp vụ hiện có.

Nếu một `Existing-Feature Change` tác động đến bất kỳ boundary nào trên:

```text
STOP

Review

Approve

Then Implement
```

Quy trình kích hoạt và kiểm chứng được định nghĩa tại
[LF Development Standards](../LF-Development-Standards.md) và
[LF Regression Audit](../quality/LF-Regression-Audit.md).

---

# Core Enforcement Rule

Không được phá vỡ các kiến trúc đã được xác nhận ổn định.

Mọi tính năng mới phải:

```text
Compatible

Backward Compatible

Tenant Aware

Role Aware
```

---

# LearnForge Core Architecture

```text
One Codebase

↓

One Platform

↓

Multi Tenant

↓

Multiple Experiences
```

---

# Tenant Guardrails

## Rule 1

Mọi dữ liệu nghiệp vụ phải thuộc một tenant.

---

## Rule 2

Mọi dữ liệu nghiệp vụ phải có:

```text
customer_id
```

hoặc được suy ra từ:

```php
TenantContext::customerId()
```

---

## Rule 3

Không được hardcode:

```php
customer_id
```

---

## Rule 4

Tenant phải được resolve trước authentication.

Flow:

```text
Request

↓

ResolveTenant

↓

TenantContext

↓

Authentication

↓

Authorization

↓

Application
```

---

## Rule 5

User Tenant A không được truy cập dữ liệu Tenant B.

---

# Authentication Guardrails

## Rule 1

Trên tên miền trung tâm có đúng hai cửa đăng nhập
([ADR-0043](../adr/ADR-0043-Two-Login-Doors.md)):

```text
/login         học viên, giao diện website của trung tâm

/admin/login   quản trị và giáo viên, giao diện quản trị
```

Hai cửa dùng một cơ chế xác thực, một giới hạn số lần thử. Cửa nào cũng nhận
mọi vai và chuyển theo vai.

---

## Rule 2

Không được tạo:

```text
/admin-login

/teacher-login

/student-login

/teacher/login
```

Không thêm cửa đăng nhập thứ ba theo vai.

---

## Rule 3

Authentication phải phụ thuộc Tenant.

Flow:

```text
Resolve Tenant

↓

Authenticate User

↓

Validate Tenant Ownership

↓

Role Experience
```

---

# Role Guardrails

## Official Roles

```text
customer_admin

teacher

student
```

---

## Future Role

```text
super_admin
```

---

## Rule 1

Không được xoá:

```text
role:student
```

---

## Rule 2

Không được đổi tên role hiện tại.

---

## Rule 3

Role phải được kiểm tra bằng middleware.

Ví dụ:

```php
role:customer_admin

role:teacher

role:student
```

---

# User Experience Guardrails

## Official Experiences

```text
Visitor Experience

Student Experience

Teacher Back Office

Admin Back Office
```

---

# Visitor Experience

Entry:

```text
/
```

---

Hiển thị:

```text
Homepage

Courses

Assessments

Services

Teachers

About

Contact
```

---

# Student Experience

Student sử dụng:

```text
Tenant Website
```

sau khi login.

---

Student không sử dụng portal riêng.

---

Student Login Redirect

```text
/
```

---

Student Menu

```text
Home

Courses

Assessments

Services

My Courses

Learning History

AI Tutor

Profile
```

---

# Forbidden Patterns

Không được tạo:

```text
Student Portal

Student Dashboard

/student
```

làm entry chính.

---

# Teacher Experience

Entry:

```text
/teacher
```

---

Teacher sử dụng:

```text
Teacher Back Office
```

---

# Admin Experience

Entry:

```text
/admin
```

---

Admin sử dụng:

```text
Admin Back Office
```

---

# Course Guardrails

## Rule 1

Course Definition là:

```text
Course Template (Working Draft)

↓

Course Template Version (Published Immutable Snapshot)
```

Course Commerce là:

```text
Course Product
```

---

## Rule 2

Course Product phải hỗ trợ:

```text
Public Viewing

Registration

Purchase

Enrollment

Learning
```

---

## Rule 3

Course Product chỉ tham chiếu published Course Template Version.

Course Product không expose working Template draft.

---

## Rule 4

Enrollment luôn thuộc Course Product và khóa `template_version_id`.

Product đổi Version không được silent-update Enrollment hiện có.

---

## Rule 5

Learning Progress tham chiếu trực tiếp Version Lesson và Version Activity:

```text
version_lesson_id

version_activity_id
```

Không dùng working `template_lesson_id` hoặc `template_activity_id` làm progress source.

---

## Rule 6

Favorite không đồng nghĩa Enrollment.

---

## Rule 7

Published Template Version là immutable.

Muốn thay đổi published content phải tạo Version mới.

Version lifecycle:

```text
draft_snapshot

published

deprecated

archived
```

Deprecated Version không bán mới nhưng existing Enrollment vẫn tiếp tục học.

Archived Version chỉ lưu trữ/audit và không được Product mới sử dụng.

---

## Rule 8

Không tạo lại:

```text
core_courses

core_course_sections

core_course_lessons

core_course_activities
```

Template Version snapshots không phải Runtime Course.

---

# Architecture Principles Reference

Canonical architecture principles:

[LF-Architecture-Principles.md](LF-Architecture-Principles.md)

Guardrails này áp dụng và enforce:

* Domain Responsibility Principle
* Source Of Truth Principle
* Immutable Principle
* Snapshot Principle
* Versioning Principle
* Evidence Principle
* Platform Domain Principle
* Operational Data Principle
* Evaluation Domain Principle
* Generic Reference Principle
* Tenant Isolation Principle
* Read Model Principle
* Append Only Principle
* AI Consumer Principle
* Backward Compatibility Principle
* ADR Principle
* Simplicity Principle

Định nghĩa principle không được lặp lại trong Guardrails. Các section còn lại
là constraint cụ thể bắt buộc để thực thi principles.

---

# Certificate Verification Guardrails

* Verification luôn chạy trong tenant context.
* Không hỗ trợ Global Verification.
* `core_certificate_verification_logs.customer_id` luôn `NOT NULL`.
* Failed certificate lookup vẫn phải có tenant owner.

---

# Course Foundation P1 Guardrails

* Một Enrollment là một learning cycle; re-enrollment tạo Enrollment mới.
* Không dùng permanent unique User/Student–Product để chặn re-enrollment.
* Progress, Completion và Product-based Certificate luôn tham chiếu
  `enrollment_id`.
* Section là tùy chọn trong working Template và published Version.
* Lesson không có Section thuộc trực tiếp Template; Lesson có Section phải cùng
  Template và `customer_id` với Section.
* Publish phải hỗ trợ cả cấu trúc flat và sectioned, không tạo hidden/default
  Section hoặc tự động tạo `Section 1`.
* Một Enrollment chỉ có một Cohort membership record; chuyển lớp dùng `UPDATE`,
  không tạo history và không dùng `is_current`.
* Notes/Bookmarks chỉ được tạo hoặc cập nhật với Enrollment `active`.
* Review identity dùng `user_id`, không dùng `student_id`.
* Foundation giới hạn một active Certificate mapping trên mỗi Product.
* Certificate threshold dùng `minimum_score_percentage`, không dùng absolute score.

---

# Internationalization Guardrails

## Supported Languages

Current:

```text
vi

en
```

---

## Default Locale

```text
vi
```

---

## Fallback Locale

```text
en
```

---

## Translation Convention

Mọi key phải theo format:

```text
LF_module_feature_role_name
```

Ví dụ:

```text
LF_navigation_menu_public_home

LF_auth_login_title

LF_course_card_register
```

---

## Rule

Không hardcode UI text nếu thuộc multilingual layer.

---

# Navigation Guardrails

## Public Routes

```text
/

/courses

/assessments

/services

/teachers

/about

/contact
```

---

## Student Routes

```text
/my-courses

/learning-history

/ai-tutor

/profile
```

---

## Admin Routes

```text
/admin
```

---

## Teacher Routes

```text
/teacher
```

---

# Middleware Guardrails

Protected Student Routes:

```text
tenant

auth

verified

tenant.user

role:student
```

---

Protected Teacher Routes:

```text
tenant

auth

verified

tenant.user

role:teacher
```

---

Protected Admin Routes:

```text
tenant

auth

verified

tenant.user

role:customer_admin
```

---

# Testing Guardrails

Mọi thay đổi lớn phải chạy:

```bash
php artisan test

./vendor/bin/pint

npm run build

git diff --check
```

---

# Final Statement

Nếu một tính năng mới làm thay đổi:

```text
Tenant Architecture

Authentication

Authorization

Navigation

Student Experience

Role Model

Internationalization
```

thì phải được review trước khi merge.

Guardrails này có độ ưu tiên cao hơn mọi tài liệu tính năng.

---

End of LF-Architecture-Guardrails
