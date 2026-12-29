# LF-Core-Course.md

Version: 3.31

Document Status: Approved

Implementation Status: Unknown

Last Updated: 2026-12-29

Document Path: core/LF-Core-Course.md

---


> Amendment 2026-11-05 (Approved, [ADR-0023](../adr/ADR-0023-Cohort-Content-Order.md)):
> mỗi lớp có thể có thứ tự Lesson và Activity riêng, lưu ở `core_course_cohort_lesson_orders`
> và `core_course_cohort_activity_orders`; không có dòng nào nghĩa là dùng thứ tự của Version.
> Màn hình trong ngữ cảnh lớp đọc qua `CourseCohortContentOrder`, không đọc trực tiếp `sort_order`
> của Version. Kéo bài thì cả box đi theo nội dung (tên, link, hình thức, phòng, địa chỉ, giáo viên), ngày giờ đứng yên theo vị trí;
> buổi đã qua bị khóa.

# LF-Core Course Architecture

Kiến trúc Course Domain chính thức:

```text
Category

↓

Course Template

↓

Course Template Version

↓

Course Product

↓

Enrollment

↓

Learning Progress
```

Course Template là working draft.

Course Template Version là published snapshot immutable.

Course Product bán một Template Version cụ thể.

Enrollment khóa Template Version tại thời điểm mua/ghi danh.

---

# Core Principles

## Rule 1 — Working Draft

`core_course_templates` và nhóm Template Section/Lesson/Activity là nội dung
working để giáo viên tiếp tục chỉnh sửa.

## Rule 2 — Immutable Publish

Publish Template tạo một Course Template Version cùng Version
Section/Lesson/Activity snapshots.

Published Version không được sửa learning content.

## Rule 3 — Product Version Binding

Course Product không trỏ tới working Template.

Product Item phải trỏ tới `version_id`.

## Rule 4 — Enrollment Freeze

Enrollment lưu `version_id` tại thời điểm mua/ghi danh.

Product đổi Version không làm thay đổi Enrollment hiện có.

## Rule 5 — Versioned Progress

Learning Progress tham chiếu:

```text
version_lesson_id

version_activity_id
```

Progress không tham chiếu working Template Lesson/Activity.

Student Version Lesson access is evaluated from the active Enrollment and the
immutable Version Lesson. `previous_lesson_completed` means the manually
selected prerequisite Version Lesson and requires completed Lesson Progress in
the exact same tenant, Enrollment, Product, Version and student context.
`date_based` compares the frozen UTC timestamp; unknown/inconsistent rules fail
closed.

## Rule 5 Amendment — Multiple Lesson Prerequisites

[ADR-0015 — Course Lesson Multiple Prerequisites](../adr/ADR-0015-Course-Lesson-Multiple-Prerequisites.md),
replaces the single-prerequisite rule with:

* `all_previous_lessons_completed`;
* `selected_lessons_completed` with match policy `all` or `any`.

Direct and Sectioned Lessons use separate content lanes. Direct Lessons consider
earlier direct Lessons only. Sectioned Lessons use depth-first Section-tree
order, then Lesson `sort_order`, then Lesson `id`. Selected prerequisites must
precede the dependent Lesson in the same lane.

Reordering a working Lesson group (the direct Lessons or one Section's Lessons),
editing one Lesson's `sort_order`, or reordering the Sections under one parent or
changing a Section's order or parent is refused when the new order would break a rule that holds today: a Lesson placed
before a selected prerequisite, or an `all_previous_lessons_completed` Lesson
placed first in its lane. Deleting the Lesson that would leave such a Lesson
first is refused too. Moving a Lesson to another Section is not part of
reordering.

Publish freezes the effective set as immutable Version Lesson prerequisite
rows. Runtime evaluates completed Lesson Progress only in the exact tenant,
student, Enrollment, Product and Version context. Missing or inconsistent
prerequisite graphs fail closed.

## Rule 6 — No Runtime Course

Không tạo:

```text
core_courses

core_course_sections

core_course_lessons

core_course_activities
```

Template Version snapshots không phải Course Runtime. Chúng là published,
immutable revisions của Course Definition.

---

# Working Course Definition

```text
Course Template
├── Template Lesson
│   └── Template Activity
└── Template Section
    ├── Template Section
    │   └── Template Lesson
    │       └── Template Activity
    └── Template Lesson
        └── Template Activity
```

Tables:

```text
core_course_templates

core_course_template_sections

core_course_template_lessons

core_course_template_activities
```

Working content có thể được giáo viên chỉnh sửa.

Teacher assignments are optional mutable operating configuration of the
working Template. A Template with no active assigned Teacher receives a
non-blocking readiness warning and may still publish; the assignment can be
completed later. A teacher who creates a Template becomes its `primary`
assignment; a teacher's access to a Template comes only from an active
assignment, and only `customer_admin` deletes a Template, together with its
assignments (Owner decision 2026-11-10, `core_course_template_teachers.md`).
Assignments are not Course content and are not copied into immutable Template Versions;
later assignment changes do not mutate an existing Version, Product Item,
Enrollment or Progress. Assignment integrity at the publish boundary must not
be described as enforced until the shared publish graph loads and validates
that relationship.

Mỗi Section bắt buộc khai báo `allows_lessons`. Chỉ Section có giá trị `true`
được hiển thị thao tác và chấp nhận Lesson; hierarchy không mặc định đồng nghĩa
với khả năng chứa Lesson.

## Course Authoring Tree UI

Course Template là object duy nhất hiển thị Status trong editing structure.
Section, Lesson và Activity vẫn giữ business fields cần thiết nhưng không hiển
thị Status trong authoring tree.

Presentation hierarchy:

```text
Course Template
└── Section (optional grouping container)
    └── Lesson (primary authoring unit)
        └── Activity rows
```

* Activity nằm trực tiếp dưới Lesson, không dùng nested Activity card.
* Mỗi Activity row hiển thị icon, title text, View, Edit và Delete theo thứ tự.
* Activity title là text thuần, không clickable. View là action riêng và không
  trỏ tới Edit.
* Activity có attached Media hợp lệ mở tenant-scoped signed URL trong tab mới;
  external-link Activity mở URL HTTP(S) hợp lệ trong tab mới.
* Các Activity khác mở readonly Activity detail trong cùng authoring context.
  Readonly detail không có form control hoặc mutation, nhưng cung cấp Back và
  Edit riêng cho user đã được authorize.
* Media/external Activity không có target trực tiếp hợp lệ dùng readonly detail
  cho action View.
* Lesson không có lifecycle/status riêng. Activity status không hiển thị trong tree.
* `lesson_type` của khóa Tự học luôn là `regular` và không đổi scheduling, grading,
  completion, unlock, Assessment, Activity hoặc Cohort.
* Trường của Lesson theo loại khóa học
  ([ADR-0022 Amendment 1.2](../adr/ADR-0022-Course-Type-On-Template.md#amendment-12--trường-của-lesson-theo-loại-khóa-học-approved-2026-11-18)):
  khóa Tự học có học thử và quy tắc mở khóa, không có loại bài học (luôn `regular`);
  khóa Theo lớp có loại bài học, không có học thử và quy tắc mở khóa (luôn `false` /
  `none`). Form chỉ hiện trường của loại; server tự đặt phần còn lại.
* Ở khóa Theo lớp, `lesson_type` là loại buổi học và quyết định Activity của bài: `regular`
  (Buổi học), `practice` (Thực hành, ngoại khóa), `self_study` (Tự học). Bốn giá trị cũ
  `review`, `midterm_exam`, `final_exam`, `other_exam` không còn chọn được, đọc như `regular`:
  [ADR-0022 Amendment 1.3](../adr/ADR-0022-Course-Type-On-Template.md#amendment-13--loại-buổi-học-và-hoạt-động-của-khóa-theo-lớp-approved-2026-11-18)
  (đã triển khai Đợt 1 ngày 2026-11-18). Buổi có người phụ trách (`regular`, `practice`) có
  đúng một Buổi học trực tiếp, mỗi Activity khác thuộc đúng một phần Trước / Trong / Sau;
  buổi tự học không có Buổi học trực tiếp, Activity lưu `available_anytime = 1`. Đổi bài sang
  Tự học bị từ chối khi bài còn Buổi học trực tiếp. Danh sách bài của Template hiện nhãn loại
  khi khác "Buổi học".
* Activity của khóa Theo lớp có ô "Tính vào điểm danh" (`counts_for_attendance`) ở phần Trong
  và Sau của buổi có người phụ trách: học viên phải hoàn thành Activity đó mới được tính điểm
  danh (Trong) hoặc học bù (Sau). Form gộp ô này với "Tính vào hoàn thành" (`is_required`)
  trong khối "Áp dụng cho". Buổi tự học cũng có ô này từ Đợt 4, Bước 3: xong mọi Activity được
  tick trước khi buổi tự học kết thúc thì được ghi Có mặt. Quiz tiêu chí `submit` hoàn thành
  khi lần làm đã chấm xong
  ([ADR-0022 Amendment 1.3, Đợt 3](../adr/ADR-0022-Course-Type-On-Template.md#đợt-3--tính-vào-điểm-danh-và-học-bù),
  triển khai 2026-11-18).
* Empty Activity state chỉ hiển thị `Chưa có hoạt động.`.
* Section `allows_lessons = false` không render Lesson heading, count, empty
  state hoặc action gắn Lesson; child Sections vẫn hiển thị bình thường.

Student không học trực tiếp working content.

---

# Published Course Snapshot

```text
Course Template Version
├── Version Lesson
│   └── Version Activity
└── Version Section
    ├── Version Section
    │   └── Version Lesson
    │       └── Version Activity
    └── Version Lesson
        └── Version Activity
```

Tables:

```text
core_course_template_versions

core_course_template_version_sections

core_course_template_version_lessons

core_course_template_version_activities
```

The approved field-level snapshot architecture is defined by:

* [ADR-0012 — Course Template Published Version Snapshot](../adr/ADR-0012-Course-Template-Published-Version-Snapshot.md).
* [Course Template Version database documentation](../database/course/core_course_template_versions.md).

Published snapshot phục vụ:

* Course Product
* Enrollment
* Learning Progress
* Completion
* Certificate
* Tracking
* AI Context
* Historical audit

---

# Category

Category phân loại working Course Template.

```text
Course Category

1

↓

N

Course Templates
```

Database:

```text
core_course_categories
```

## Tên gọi trên giao diện và menu quản trị (Owner 2026-12-29)

Template là nội dung gốc, xuất bản thành phiên bản để dùng cho khóa tự học hoặc lớp
học; thứ mở cho học viên là Product và Cohort. Tên trên giao diện theo đúng vai trò đó:

| Khái niệm (code, database, tài liệu kỹ thuật) | Tiếng Việt | English |
|---|---|---|
| Course Template | Chương trình học | Program |
| Template Version | Phiên bản chương trình | Program version |
| Course Product | Khóa học | Course |
| Cohort | Lớp học | Class |
| Enrollment | Ghi danh | Enrollment |
| Course Category | Danh mục | Category |
| `course_type` (Tự học / Theo lớp) | Hình thức học | Learning format |
| Product `title` | Tên khóa học | Course name |
| `slug` | Đường dẫn | Slug |
| `access_duration_days`, `review_duration_days` | Số ngày được học, Số ngày ôn tập | Learning days, Review days |
| `access_starts_at` → `access_ends_at` | Thời hạn học (Bắt đầu học, Hết hạn học) | Learning window |
| Cohort `start_date`, `end_date` | Ngày khai giảng, Ngày kết thúc (Thời gian học của lớp) | Class start date, Class end date (Class period) |
| Learning Framework, Framework Version | Bộ chuẩn, Phiên bản bộ chuẩn | Framework, Framework version |
| Node, Node Definition | Năng lực | Competency |
| Learning Mapping, Mapping Intent | Liên kết năng lực (thao tác: gắn năng lực) | Competency link |

Trạng thái dùng chung một cách gọi ở mọi menu: Bản nháp, Hoạt động, Ngừng hoạt động, Đã xuất
bản, Đã hoàn thành, Đã lưu trữ. Chữ trên giao diện không dùng Cohort, Enrollment, Version,
tenant, Node, Mapping, Framework (bản tiếng Anh vẫn dùng "framework"), và viết "khóa, xóa, hủy". Hình thức của buổi (Tại lớp / Trực tuyến) là "Hình thức
buổi học" để không lẫn với Hình thức học.

Chỉ chữ hiển thị đổi; tên bảng, model, route, quyền và khóa ngôn ngữ giữ nguyên.

Left menu của admin: nhóm **Nội dung đào tạo** (Chương trình học, Thư viện Media, Đầu ra
& năng lực, Danh mục), rồi các mục cấp một **Khóa học**, **Lớp học**, **Ghi danh**. Giáo
viên: nhóm Nội dung đào tạo gồm Chương trình học, Thư viện Media, Danh mục.

## Course Template Lifecycle And Product Eligibility

This section is the canonical source of truth for the relationship between a
working Course Template, immutable Template Versions and Course Product
binding.

Course Template data uses exactly four statuses:

```text
draft
active
inactive
archived
```

Create and normal edit expose only `draft`, `active` and `inactive`.
`archived` is entered only through the dedicated Admin archive action. Only an
`inactive` Template may be archived. Archived Templates are read-only. The
server enforces this on the locked Template row for every working-draft write:
Template fields, Sections, Lessons, Activities, teacher assignment and role, and
Learning Mapping Intents. Removing a teacher assignment stays allowed because it
only takes access away.

Only an `active` Template may publish a new Version. Publish validates the
locked working Template inside its transaction and does not change the working
Template status. Template lifecycle changes never update, invalidate or
silently migrate an existing Version, Product Item, Enrollment or Progress.

The Admin publish action asks for confirmation and sends the `working_revision`
shown on the page. If the locked Template has another revision, publish is
rejected without creating a Version, so edits made after the page was opened
are reviewed before they become immutable. A direct request without
`working_revision` keeps the readiness-only behaviour.
Publish also refuses, under the same lock, when the latest Version was made from
the current `working_revision` (nothing changed since it, so a repeated submit
creates no duplicate Version); the error reuses the Publish tab "no changes" text
and the Publish button is off. A Quiz published again since the latest Version froze
it counts as a change (ADR-0032 D1): the Publish tab names the Quiz and publish makes
a new Version with the newer Quiz version; older Versions keep theirs.
The Version page shows, read only, the rules the Version froze: how each Activity is
completed, whether it is required, what unlocks a Lesson or an Activity, and which
Quiz version it uses.
Saving the Template form without changing anything a Version copies does not raise
`working_revision`. The Version code is numbered across the tenant: when another
Template takes the number first, the publish runs again with the next one.

## Course Template Publish — Information Readiness

This section is the canonical policy for validating working Course Template
information at the publish boundary. Readiness presentation and the direct
publish action must use the same server-side validator. Publish opens a
transaction, locks and reloads the working Template, then runs that shared
validation before creating any Version snapshot.

Only a working Template with `status = active` may publish. Its Course Category
must exist, belong to the same `customer_id`, have a non-blank valid name and
have `status = active`. `title` and the free-text `publisher_name` are required,
must not be blank after trimming and must not exceed 255 characters.

`short_description`, `description`, SEO fields, `difficulty_level`,
`estimated_minutes_per_lesson` and `estimated_lesson_count` remain nullable.
When present:

* `short_description` and SEO fields follow their canonical documented length
  limits;
* `description` is plain text and every presentation must render it escaped;
  raw HTML execution is not permitted;
* `difficulty_level` must be `beginner`, `intermediate` or `advanced`;
* `estimated_minutes_per_lesson` and `estimated_lesson_count` must be integers
  greater than or equal to `1`.

`estimated_lesson_count` is descriptive metadata, not a structural limit. A
difference from the actual working Lesson count produces a warning only. It
does not block publish and must not recalculate or mutate the authored value.

Introduction image, video and document are independent optional items and may
coexist. An uploaded introduction item must reference a same-tenant Media File
with `status = ready`, the canonical file type, MIME type and extension, and
exactly one active Media Usage for the working `course_template`, exact
Template ID and matching intro slot. Embedded introduction video accepts only
a canonical HTTPS YouTube or Vimeo source normalized and verified through
`TrustedVideoUrlService`; upload and embed states remain mutually exclusive.

The introduction image may also be chosen from the Media library (Chọn từ thư
viện, 2026-12-04): the form sends the picked Media as `intro_image_library_id`,
which takes the slot as `intro_image_media_file_id` with the same checks as a
kept one (same tenant, `ready`, `image`; for a teacher only their own Media or
Media shared with them, [ADR-0021](../adr/ADR-0021-Media-Sharing-Within-Tenant.md)
D2/D7). It replaces the saved image, even one marked for removal, and a file
uploaded in the same submit wins over it. The image it replaces keeps its Media
File; only its usage is detached. Introduction video and document offer upload
only.

Information that passes readiness is frozen into the immutable Course Template
Version according to
[ADR-0012 — Course Template Published Version Snapshot](../adr/ADR-0012-Course-Template-Published-Version-Snapshot.md).
Any publish failure rolls back the new Version and all new Version Media
Usages. It must not leave a partial snapshot.

An inactive Template, inactive Category or invalid legacy authoring state may
remain visible and editable under existing authorization, but cannot create a
new Version until corrected. Blocking a new publish never modifies or
invalidates an existing Version, Product Item, Enrollment or Progress and must
not silently migrate historical consumers.

## Course Template Publish — Content Readiness

Every published Template must contain at least one Lesson, and every Lesson
must contain at least one Activity. Sections remain optional and empty Sections
are permitted. The shared readiness validator and direct publish action must
reject corrupt or cross-tenant Section, Lesson and Activity rows instead of
silently omitting them from the Version graph.

Embedded-video Activities accept only canonical HTTPS YouTube or Vimeo URLs
normalized by `TrustedVideoUrlService`. A Live Class Activity URL is optional
(amendment 2026-10-31): when present it must be HTTPS and is only a default
suggested to the Cohort Session; a missing URL blocks neither saving nor
publish. The actual join URL belongs to each Cohort Session. Live Class
Activities use the `join` or `manual`
completion rule; percentage and pass thresholds are integers from `1` through
`100`. Activity unlock rules are limited to `none`,
and `previous_activity_completed`, matching the immutable Version Activity
runtime contract. `VersionActivityAccessService` evaluates the frozen
prerequisite against completed Activity Progress in the exact tenant, student,
Enrollment, Product, Version and Version Lesson context. Activity prerequisites
need not precede the dependent Activity by `sort_order`, so reordering the
Activities of a working Lesson is never refused for unlock rules.

### Activity Learning Availability

Every working Activity declares when it is intended to be available relative
to the real Cohort Session that schedules its Lesson:

* `anytime`; or
* one or more of `before_session`, `during_session`, `after_session`.

`anytime` is mutually exclusive with the three Session-relative choices.
A Live Class Activity follows the Session schedule and cannot be `anytime`; it
takes one or more Session-relative choices, and defaults to `during_session`
when none is declared.

> Amendment 2026-11-09 (Owner approved) — "Buổi học trực tiếp":
>
> * Activity `live_class` hiển thị là **Buổi học trực tiếp** (en: *Live session*),
>   dòng phụ "Có giáo viên giảng, có điểm danh". Nghĩa của nó là buổi học có giáo
>   viên giảng và có điểm danh; không gắn với Zoom, Meet hay Teams. Mã kỹ thuật
>   giữ nguyên `live_class`.
> * Mỗi Lesson có **tối đa một** Activity `live_class`. Backend từ chối khi tạo
>   hoặc sửa Activity, và Publish readiness chặn Template có Lesson chứa hai
>   Activity loại này (mã `lesson_live_class_multiple`, nêu tên Lesson).
> * ~~Trong khóa học theo lớp, Lesson **không có** Activity `live_class` là buổi tự
>   học~~ — thay bởi ADR-0022 Amendment 1.3 (2026-11-18): buổi tự học là bài có
>   `lesson_type = self_study`; buổi có người phụ trách thiếu Buổi học trực tiếp bị chặn xuất
>   bản (`lesson_live_class_missing`).
> * Form không còn ô "Liên kết tham gia mặc định"; server bỏ qua giá trị
>   `live_class_url` gửi lên. Link đã lưu trên Template được giữ khi sửa Activity
>   vẫn là `live_class`, bị xóa khi Activity đổi sang loại khác. Link đã đóng
>   băng trong Version (`live_class_url_snapshot`) vẫn tự điền cho buổi học của
>   lớp như trước. Hình thức tại lớp / trực tuyến và link phòng họp được chọn khi
>   xếp lịch cho lớp. Bỏ hẳn `live_class_url` để sau, khi lớp học có link phòng
>   họp mặc định.

> Amendment 2026-11-17 (Owner approved, đã triển khai 2026-11-17) — thời điểm của "Buổi
> học trực tiếp":
>
> * Activity `live_class` luôn và chỉ là `during_session`. Quy tắc "một hoặc nhiều thời
>   điểm theo buổi học" không còn áp dụng cho loại này. Căn cứ: tài liệu nghiệp vụ
>   "Nghiệp vụ luồng học tập lớp MK" (2026-11-16) mục 2.4.
> * Form thay nhóm chọn thời điểm bằng một dòng cố định "Trong buổi học".
> * Backend từ chối `before_session`, `after_session` và `anytime` khi tạo hoặc sửa
>   Activity loại này (lỗi ở `learning_phases`); Publish readiness chặn Template còn
>   Activity `live_class` khai báo thời điểm khác (mã `activity_live_class_phase`, nêu tên
>   Activity và Lesson).
> * Version đã xuất bản giữ nguyên. Không thêm cột và không thêm ràng buộc database
>   (Owner quyết 2026-11-17), cùng cách với luật "mỗi Lesson một `live_class`".
> * Trước khi áp dụng ở một môi trường, đếm Activity `live_class` đang khai báo
>   `before_session` hoặc `after_session`. Trên database dev ngày 2026-11-17 không có dòng
>   nào (8 Activity đang soạn, 8 Version Activity).
> Ghi chú UI 2026-11-18 (Owner yêu cầu): trong form Activity của khóa học theo lớp, thẻ
> "Theo buổi học" đứng trước "Học bất kỳ lúc nào" và được chọn sẵn khi thêm Activity mới;
> thời điểm theo buổi để trống cho người soạn chọn. Thêm từ một tab thời điểm của Lesson
> thì chọn sẵn đúng tab đó (kể cả tab "Học bất kỳ lúc nào"). Activity đang có giữ lựa chọn đã lưu.
> Ghi chú này đã được thay bởi
> [ADR-0022 Amendment 1.3](../adr/ADR-0022-Course-Type-On-Template.md#amendment-13--loại-buổi-học-và-hoạt-động-của-khóa-theo-lớp-approved-2026-11-18)
> (triển khai 2026-11-18): form Activity của khóa Theo lớp có ô "Phần của buổi học" chọn đúng một
> trong Trước / Trong / Sau (chọn sẵn theo tab đang mở), không còn "Học bất kỳ lúc nào", học thử,
> quy tắc mở khóa, thời lượng ước tính và tiêu chí thủ công; buổi tự học không có ô phần.

Existing Activities default to `anytime`. Activity `sort_order` controls only
display order and does not define availability.

> Amendment 2026-11-01 (Approved, [ADR-0022](../adr/ADR-0022-Course-Type-On-Template.md)):
> các lựa chọn hợp lệ còn bị giới hạn theo loại khóa học của Template; xem
> [Course Type](#course-type--amendment-2026-11-01-approved).

This declaration belongs to the Course definition and is frozen into the
Version Activity at publish. It does not reference or require a Live Class
Activity in the Template. Only a curriculum Cohort Session bound to the
relevant Version Lesson is a runtime time anchor. An operational Session
outside published content is not a Lesson/Activity availability anchor and
cannot affect Course Progress or Completion.

Learning availability is independent from `is_required`, completion rules,
unlock rules and Progress. The Course Template feature records and snapshots
the declaration only; actual time-window calculation, Session rescheduling,
automatic activation and learner reminders belong to the future Cohort/Session
runtime contract.

A Quiz Activity stores a positive integer `assessment_quiz_id`. Since
[ADR-0032](../adr/ADR-0032-Course-Quiz-Activity.md) (Implemented) a Template
containing Quiz Activities publishes: publish freezes each Quiz's current
version into the Version Activity (D1). Publish is blocked for a Quiz Activity
only when its Quiz is not usable (not `published`, no current version, or a
Luyện tập Quiz), when the Activity is a preview lesson, or when its completion
rule is `pass` while the Quiz hides its result
(`CourseTemplatePublishGraphValidator`: `activity_quiz_unavailable`,
`activity_quiz_rules`).

Quiz Picker Amendment (Owner 2026-11-10): the id is chosen in a filter-and-pick
dialog, not typed. Only a published, non-archived Quiz of the tenant is accepted;
a teacher picks only Quizzes they created, an admin any Quiz of the tenant. An
already stored id that is no longer eligible is kept when re-saved unchanged
(publish then reports it as above). A published Bài thi tổ hợp is pickable like a
single Quiz ([ADR-0032 Amendment 1.3](../adr/ADR-0032-Course-Quiz-Activity.md),
2026-11-28); a Luyện tập Quiz never is (ADR-0036 D3).

Publish and every Section, Lesson or Activity mutation serialize through the
same working Template lock. Validation runs after that lock and before any
Version graph is created.

Uploaded Activity media must exist in `media_files`, belong to the same tenant,
have `status = ready`, match the Activity file type and have exactly one active
`course_activity` usage for the exact Activity and slot. Publish validates the
type, MIME and extension combination through the canonical MediaService policy;
it must not maintain a separate MIME vocabulary. Media readiness remains the
source of truth, so Activity publish validation does not perform a physical
storage HEAD/existence request.

The same Media Domain boundary applies to uploaded Template introduction media:
publish checks `status = ready`, tenant, owner/slot cardinality, file type, MIME
and extension, but performs no physical storage HEAD request while holding the
Template transaction lock.

A new Course Product may select a Template only when all conditions hold:

* the Template belongs to the current `customer_id`;
* the Template belongs to the selected Course Category;
* the Template status is `active`;
* the Template has at least one Version with status `published`.

After selecting a Template, the Product may select any specific `published`
Version belonging to that Template and tenant. `deprecated` and `archived`
Versions are not eligible for a new binding. `is_current` does not by itself
limit the eligible published Versions.

An existing Product keeps its persisted Template and Version binding when the
working Template later becomes `inactive` or `archived`. Edit must continue to
show that historical binding and may update unrelated Product fields without
revalidating the unchanged binding against new-Product eligibility. If the user
changes either Template or Version, the complete new-Product eligibility rules
apply to the requested target binding.

Product Item and Enrollment continue to reference the immutable Version.
Template lifecycle therefore must not unlink Product Items, replace Versions,
silent-migrate Enrollments, or reset Progress.

## Course Type — Amendment 2026-11-01 (Approved)

> Amendment 2026-11-09 (Approved, [ADR-0022 Amendment 1.1](../adr/ADR-0022-Course-Type-On-Template.md#amendment-11--hai-loại-khóa-học-approved-2026-11-09)):
> chỉ còn **hai loại**: Tự học (`self_paced`) và **Theo lớp** (mã `blended`, giữ
> đúng quy tắc Kết hợp bên dưới). `scheduled` không còn được chọn; Template
> `scheduled` đã chuyển sang `blended` (migration `2026_11_09_000100`). Version đã
> xuất bản giữ `scheduled` trong snapshot và được đọc, hiển thị, lọc, so sánh như
> Theo lớp. Các mục "Theo lịch" bên dưới chỉ còn giá trị lịch sử.

> Trạng thái: **Approved** 2026-11-01 theo
> [ADR-0022](../adr/ADR-0022-Course-Type-On-Template.md). Mục này thay thế mọi
> quy tắc dựa trên `core_course_products.offering_type` trong tài liệu này.

### Ba loại khóa học

| Mã | Tên hiển thị | Ý nghĩa |
| --- | --- | --- |
| `self_paced` | Tự học | Học bất kỳ lúc nào trong thời hạn học; không cần lớp. |
| `scheduled` | Theo lịch | Học theo lịch buổi học của lớp. Thay cho "Khóa học trực tuyến" cũ vì buổi học có thể online hoặc offline. |
| `blended` | Kết hợp | Có cả hoạt động học tự do và hoạt động theo buổi học; học theo lớp. |

Hình thức học (trên giao diện; trước 2026-12-29 là "Loại khóa học") thuộc **Course Template** (`course_type`) và được đóng băng vào
Version khi publish (`course_type_snapshot`). Mọi nơi dùng nội dung đã xuất
bản (Product, Cohort, Enrollment, runtime quyền học) đọc loại của **Version
được gắn**, không đọc giá trị đang sửa trên Template.

### Chọn và đổi loại

* Bắt buộc chọn khi tạo Template; UI không chọn sẵn giá trị.
* Đổi loại bị khóa khi có bất kỳ Product Item nào (mọi trạng thái Product) gắn
  một Version đã xuất bản của Template (`version_id` khác `NULL`). UI hiển thị
  loại ở dạng chỉ đọc kèm lý do khóa.
* Khi chưa khóa, server kiểm tra mọi working Activity theo giới hạn của loại
  mới. Nếu có Activity không hợp lệ, từ chối và liệt kê từng Activity (Bài học,
  tên Activity, thời điểm đang chọn). Không tự chuyển đổi thời điểm.
* Nếu đổi loại sẽ xóa thiết lập của Lesson mà loại mới không dùng, form hỏi lại
  trước khi lưu.
* Template `archived` chỉ đọc: tab Nội dung và Giáo viên không hiện nút thêm, sửa,
  xóa, kéo (Giáo viên chỉ còn Gỡ). Đổi loại tăng `working_revision`.
* Nhân bản Version về draft (ADR-0013): nếu loại của Version khác loại working
  Template, Template nhận loại của Version khi việc đổi loại đang được phép;
  nếu đang bị khóa thì từ chối nhân bản và nêu lý do.

### Giới hạn thời điểm học của Activity theo loại

| Loại | Lựa chọn hợp lệ | Hành vi |
| --- | --- | --- |
| Tự học | chỉ `anytime` | Ẩn trường thời điểm trên UI; server luôn gán `anytime`; request gửi thời điểm theo buổi bị từ chối. Không cho tạo Activity `live_class`. |
| Theo lịch | `before_session`, `during_session`, `after_session` (≥ 1) | `anytime` bị từ chối; không khai báo thì mặc định `during_session`. |
| Kết hợp | cả 4 lựa chọn | Theo quy tắc hiện hành ở [Activity Learning Availability](#activity-learning-availability). |

Backend kiểm tra khi tạo/sửa Activity, khi đổi loại Template, khi nhân bản
Version về draft và trong Publish readiness (Activity không khớp loại là lỗi
chặn xuất bản).

Riêng Activity `live_class`: ở mọi loại khóa học cho phép nó, lựa chọn hợp lệ duy nhất là
`during_session` (Amendment 2026-11-17 ở trên).

### Vai trò Template và Product

* Template giữ **tên nội bộ** và nội dung học.
* Product giữ **tên thương mại** (`title`, hiển thị cho học viên), giá, thời gian
  đăng ký và số ngày học / ôn tập.
* Product không có trường loại riêng. Loại của Product là loại của Version mà
  Product Item gắn, hiển thị chỉ đọc. Product chưa gắn Version (Draft) hiển thị
  loại đang có của Template đã chọn, ghi rõ "theo Template, chưa xuất bản".
* `access_duration_days` / `review_duration_days` chỉ hiện và chỉ áp dụng cho
  Tự học; Theo lịch / Kết hợp lưu `NULL` cả hai.
* Product đã có Enrollment hoặc Cohort chỉ được chuyển sang Version **cùng loại**.
  Product chưa có Enrollment và Cohort được gắn lại tự do; số ngày không còn áp
  dụng bị xóa trong cùng transaction.

### Danh mục, tạo và sửa Product

Danh mục phân loại theo nội dung khóa học (Owner xác nhận 2026-11-02) nên thuộc
Template; Product kế thừa và hiển thị chỉ đọc, giống loại khóa học. Trên giao diện
gọi là "Danh mục" (nhóm Nội dung đào tạo). Nếu sau này cần phân nhóm theo cách bán thì làm riêng ở
Product dưới tên khác (ví dụ Nhóm bán hàng), không dùng chung bảng này.

* **Tạo mới:** chọn Template trong popup, phiên bản mặc định là phiên bản đã
  xuất bản mới nhất. Danh mục và loại hiện theo. Admin chỉ nhập phần kinh doanh:
  tên thương mại, giá, thời gian đăng ký, số ngày học (nếu là Tự học).
* **Đổi sang Template khác:** chỉ khi Product còn nháp và chưa phát sinh dữ liệu
  sử dụng (ghi danh, lớp học và các dữ liệu học tập liên quan).
* **Nâng lên Version khác của cùng Template:** được phép kể cả khi đã có học viên.
  Danh mục của Product cập nhật theo `source_category_id` của Version đó.
  Product đã có sử dụng vẫn phải giữ cùng loại khóa học: Template bị khóa loại kể
  từ khi có Product gắn, nhưng các Version xuất bản trước đó có thể khác loại.
* **Học viên và lớp khi nâng Version:** Enrollment hiện có giữ nguyên Version đã
  đóng băng; ghi danh mới dùng Version mới. Cohort giữ Version đã đóng băng lúc
  tạo; Cohort còn nháp gắn Version cũ không kích hoạt được sau khi Product đã
  nâng Version (kiểm tra sẵn có của Cohort, chưa thay đổi).

* **Chuyển sang Version Tự học:** Product chưa có số ngày học thì form đổi phiên
  bản hỏi và lưu số ngày đó cùng lúc.
* **Trạng thái khi lưu:** form gửi trạng thái lúc mở (`loaded_status`). Admin không
  đổi trạng thái mà người khác vừa đổi thì giữ trạng thái đang lưu.
* **Slug:** hệ thống tự đặt cho Product và Danh mục (`App\Support\UniqueSlug`):
  trùng thì thêm số (`topik-2`), tên không có chữ Latin dùng `khoa-hoc` hoặc
  `danh-muc`. Đổi tên Product giữ nguyên slug để đường dẫn trang công khai không đổi. Hai danh mục cùng cha không được trùng tên.

* **Hiển thị:** form Product có hai lựa chọn: Công khai (có trong danh mục khóa học của
  học viên) và Ẩn. Giá trị `private` đã lưu được hiện và lọc như Ẩn vì tác dụng giống
  nhau; học viên đã ghi danh vẫn học bình thường.
* **Nút Thay phiên bản** chỉ hiện khi Product chưa lưu trữ và Template đang hoạt động;
  ngoài ra trang nêu lý do.

### Chọn Template trên form Product

Form Product mở popup chọn Template gồm:

* Tab lọc theo loại: Tất cả · Tự học · Theo lịch · Kết hợp; ô tìm theo tên hoặc
  mã.
* Mỗi dòng: tên, mã, nhãn loại (mỗi loại một màu), phiên bản đã xuất bản mới
  nhất, số Product đang dùng Template.
* Chỉ chọn được Template thỏa
  [Product Eligibility](#course-template-lifecycle-and-product-eligibility).
  Template không đủ điều kiện (ví dụ chưa có Version đã xuất bản) hiển thị mờ
  kèm lý do.
* Chọn xong, form hiện loại (chỉ đọc) và ẩn/hiện các trường cấu hình theo loại.

Danh sách Product hiển thị nhãn loại và có bộ lọc theo loại (đọc qua Product
Item → Version).

### Lớp học

Cohort chỉ được gắn Product có loại Theo lịch hoặc Kết hợp. Backend kiểm tra
khi tạo Cohort; danh sách chọn Product trên form Cohort chỉ liệt kê các Product
này.

### Quyền học theo loại

* **Tự học:** giữ nguyên chính sách thời hạn theo số ngày từ `enrolled_at`
  ([Registration And Time Projection Policy](#registration-and-time-projection-policy)).
* **Theo lịch:** Enrollment không có thời hạn theo ngày (các trường thời hạn
  `NULL`, như chính sách `live_online_course` hiện hành); quyền học theo lớp,
  buổi học và Live Class.
* **Kết hợp:** Enrollment không có thời hạn theo ngày. Activity theo buổi học
  mở theo lịch của lớp: Trước khi buổi liền trước kết thúc (buổi đầu: 00:00 ngày học),
  Trong lúc buổi bắt đầu, Sau lúc buổi kết thúc; chỉ tính giờ trên lịch
  ([ADR-0022 Amendment 1.3, Đợt 2](../adr/ADR-0022-Course-Type-On-Template.md#đợt-2--mở-theo-lịch),
  triển khai 2026-11-18). `live_class` chỉ cần học viên thuộc lớp. Khi lớp đã `completed`, học
  viên chỉ xem lại: nội dung vẫn mở, tiến độ không tăng, không bắt đầu Quiz mới
  ([ADR-0022 Amendment 1.4](../adr/ADR-0022-Course-Type-On-Template.md), triển khai 2026-11-18). Activity của buổi tự học mở
  lúc buổi tự học bắt đầu theo lịch (Đợt 4, Bước 3). Activity `anytime` mở từ `start_date` đến hết
  `end_date` của Cohort mà Enrollment là thành viên (ngày địa phương theo
  timezone tenant). Đây là ngoại lệ có chủ đích với quy tắc "không suy ra thời
  hạn từ ngày của Cohort": thời gian lớp giới hạn quyền mở Activity tại runtime
  nhưng không được ghi vào Enrollment.
* Theo lịch và Kết hợp: Enrollment chưa thuộc Cohort nào không có buổi học nên
  chưa mở được Activity theo buổi; với Kết hợp, Activity `anytime` cũng chưa mở
  vì không có thời gian lớp.

Mọi chỗ đang đọc `offering_type` của Product để tính quyền học phải chuyển sang
đọc `course_type_snapshot` của Version gắn trên Enrollment.

### Hình thức online / offline

Online / offline / hybrid là `delivery_mode` của **buổi học** (Session), không
phải loại khóa học. Lớp "hybrid" là lớp Theo lịch (hoặc Kết hợp) có cả buổi
online và buổi offline. Nguyên tắc này chỉ được ghi nhận; chưa thay đổi code.

### Câu hỏi mở / chưa làm

* Số ngày ôn tập sau khi lớp kết thúc cho Theo lịch / Kết hợp (chưa chốt).
* Thuộc tính online/offline của buổi học: phòng, địa điểm, điểm danh, sĩ số
  (chưa thiết kế).
* Tái sử dụng nội dung giữa các Template khác loại (hiện tại: nhân bản Template).
* Cửa sổ thời gian chính xác của Trước / Trong / Sau buổi học: hiện chưa có
  runtime tính theo buổi (xem Activity Learning Availability).
* Bundle (`product_type = bundle`, chưa có UI) chứa Version khác loại.

---

# Template Version Lifecycle

```text
Edit Working Template

↓

Create draft_snapshot

↓

Snapshot Sections / Lessons / Activities

↓

Validate Snapshot

↓

Publish Version

↓

Immutable
```

Lifecycle:

```text
draft_snapshot

↓

published

↓

deprecated

↓

archived
```

* `published`: có thể dùng cho Product sale mới.
* `deprecated`: không bán mới; existing Enrollment vẫn học.
* `archived`: chỉ lưu trữ/audit; không dùng cho Product mới.

Nếu cần sửa nội dung:

```text
Edit Working Template

↓

Publish New Version
```

Không sửa Version đã publish.

---

# Duplicate Published Version To Draft

A Course Template has one editable draft and many immutable published
Versions. A `customer_admin` may select an immutable Version and replace the
working content of that Version's own Template.

```text
Selected immutable Version

↓ duplicate

Existing Template working draft
```

Duplicate:

* keeps the existing Template identity;
* replaces working Sections, Lessons and Activities transactionally;
* restores direct, nested Section and Sectioned Lesson structure, ordering and
  prerequisites;
* sets the working Template status to `draft`;
* increments the existing `working_revision`;
* restores the Learning Mapping Intents of the selected Version and the
  Framework Version they belong to (ADR-0013, Learning Mapping Decision);
* does not create or modify a published Version;
* does not create a Template, Product or second draft;
* does not change Product, Enrollment, Progress or Completion.

An `archived` Template is read-only, so duplicate is rejected for it and the
History tab and Version Detail do not offer the action. The confirmation names
the Version and warns when the working draft has unpublished changes, which the
duplicate discards.

The action belongs to Course Edit → History and Version Detail. Canonical
behavior is defined by
[ADR-0013 — Course Template Version Duplicate to Draft](../adr/ADR-0013-Course-Template-Version-Duplicate-to-Draft.md).

---

# Course Product

Course Product là Commerce layer.

Product chịu trách nhiệm:

* pricing
* sale campaign
* visibility
* registration window
* access duration
* certificate option
* refund policy
* marketing metadata

Canonical Template/Version selection and historical-binding policy is defined
in [Course Template Lifecycle And Product Eligibility](#course-template-lifecycle-and-product-eligibility).

Product Item liên kết:

```text
Course Product

↓

Course Product Item

↓

Course Template Version
```

Product không expose working Template content.

Product không sao chép Version content.

> Amendment 2026-11-01 (Approved, ADR-0022): Product bỏ `offering_type`; loại
> khóa học đọc từ Version được gắn. Xem
> [Course Type](#course-type--amendment-2026-11-01-approved).

## Product Registration And Promotion Windows

Thời gian đăng ký và thời gian khuyến mại đều là cấu hình không bắt buộc.
Mỗi khoảng thời gian phải tuân theo quy tắc cặp đầy đủ: hoặc cả thời điểm bắt
đầu và kết thúc cùng để trống, hoặc cả hai cùng có giá trị. Khi có giá trị,
thời điểm bắt đầu phải nhỏ hơn thời điểm kết thúc.

Nếu Product không giới hạn thời gian đăng ký, thời gian khuyến mại được phép
thiết lập độc lập. Nếu Product có thời gian đăng ký, toàn bộ thời gian khuyến
mại phải nằm trong khoảng đăng ký:

```text
registration_starts_at <= sale_starts_at

sale_ends_at <= registration_ends_at
```

Quy tắc này áp dụng thống nhất khi tạo và chỉnh sửa Product. Việc thay đổi
thời gian đăng ký phải bị từ chối nếu làm cho khoảng khuyến mại hiện tại nằm
ngoài khoảng đăng ký mới. Hệ thống không được tự động xóa hoặc điều chỉnh các
mốc thời gian người dùng đã nhập để hợp thức hóa yêu cầu.

---

# Product Version Update Policy

Product có thể được cấu hình cho Version mới chỉ bằng policy có kiểm soát.

Các lựa chọn:

```text
New sales use new Template Version

Existing Enrollments keep locked Version
```

hoặc:

```text
Create a new Course Product
```

Không được silent-update content của Enrollment hiện có.

> Amendment 2026-11-01 (Approved, ADR-0022): khi Product đã có Enrollment hoặc
> Cohort, Version mới phải cùng loại khóa học với Version đang gắn.

Product versioning so với tạo Product mới cần owner xác nhận theo từng business model.

---

# Enrollment

## Enrollment Creation And Immutable Binding

Every Enrollment is one learning cycle. Every current and future creation
source must use the same backend creation policy:

```text
Entry point

↓

Enrollment Creation Action

↓

Enrollment Eligibility Policy

↓

Product Course Version Resolver

↓

Locked Product and Version binding

↓

Enrollment insert
```

The request may provide Student, Product, enrollment time, source and approved
optional configuration, but never `version_id`. Inside the creation transaction,
the backend reloads and validates the tenant-owned active Student and Product,
registration window, exactly one active Product Item, matching Product Item
Template and Version Template, and the tenant-owned `published` immutable
Version. Preview data is never commit authority.

`product_id` and `version_id` become immutable when the Enrollment row is
inserted. They cannot be changed while the Enrollment is `pending`, `active`,
`suspended`, `completed`, `expired` or `cancelled`. Product Version changes do
not migrate historical Enrollments. Changing Product or Version requires the
current cycle to end through its approved lifecycle and a new eligible
Enrollment to be created.

Duplicate and re-enrollment policy:

| Existing cycle status | New cycle for the same tenant, Student and Product |
| --- | --- |
| `pending` | Rejected |
| `active` | Rejected |
| `suspended` | Rejected |
| `completed` | Allowed as a new Enrollment |
| `expired` | Allowed as a new Enrollment |
| `cancelled` | Allowed as a new Enrollment |

No permanent unique constraint may be added on Student and Product because it
would block valid re-enrollment. Creation correctness instead uses deterministic
authority-row locks and duplicate revalidation. Lock order is submission or
idempotency authority when applicable, Student IDs ascending, Product IDs
ascending, Product Items by Product and Item ID, Versions by ID, then Enrollment
history by ID. Bulk owns one transaction for its complete atomic submission;
the shared creation core must not open or commit a pair-level transaction when
called by Bulk.

Application request/update whitelists reject attempts to change the binding.
The production MySQL database additionally rejects an actual update that changes
`product_id` or `version_id`; this persistence guard does not replace complete
binding validation on insert. Runtime learning always uses
`enrollment.version_id` and never falls back to the Product's current Version.

## Admin Bulk Enrollment

Customer Admin uses one unified Bulk Enrollment flow supporting one or many
Students and one or many Products. The Cartesian product `N Students × M
Products` creates independent Enrollment candidates and is limited to 100
pairs per atomic submission. There are no direction modes and no group
Enrollment.

Every pair is tenant-revalidated and resolves exactly one active Product Item
to its published immutable Version inside the submission transaction. Existing
`pending`, `active` or `suspended` cycles block the complete submission. A
terminal historical cycle requires explicit pair-level re-enrollment
confirmation and remains unchanged when the new cycle is created. Any invalid
pair rolls back the complete submission.

Admin assignment follows the same Product registration-window and automatic
Enrollment time-projection policy as every other creation source. No source
may bypass that policy unless a separate bypass is explicitly approved.

A refused submission creates nothing and keeps the admin's choices: the page
opens with the same Students, Products, date and note, re-checks every Product
and names the reason. A pair refused by the final check blocks the submission
until the selection changes.

Step 2 review and confirmation may define an internal note for the submission,
at most 5000 characters (the same limit applies when an Enrollment is edited).
Enrollment, access and review timestamps remain server-owned canonical values
calculated from Product duration configuration and the official enrollment
time; clients cannot override them.

Enrollment cấp quyền học Course Product và khóa learning Version.

Enrollment không chỉ là quan hệ Student ↔ Course.

Enrollment đại diện cho:

```text
Student

+

Product

+

Published Course Version

+

Cohort optional

+

Learning Lifecycle
```

```text
Student

↓

Enrollment

↓

Course Product

↓

Course Template Version
```

Required context:

```text
customer_id

student_id

product_id

version_id
```

`version_id`

Foreign Key →

```text
core_course_template_versions.id
```

`version_id` luôn tham chiếu immutable published Course Version.

`version_id` không bao giờ tham chiếu editable Course Template.

Business rules:

* Enrollment phải thuộc `customer_id`.
* Enrollment phải thuộc một student user.
* Enrollment nên lưu `product_id` khi quyền truy cập được cấp thông qua Course
  Product.
* Enrollment phải lưu `version_id` của published Course Version được
  giao cho student.
* Enrollment không được trỏ trực tiếp tới editable Course Template làm learning
  source.
* Khi Product đổi sang active Version mới hơn, existing Enrollments giữ nguyên
  `version_id` ban đầu.
* New Enrollments nhận active Product Item Version tại thời điểm access được
  cấp.
* Cohort là optional. Không phải Enrollment nào cũng cần Cohort.
* Enrollment không nên hard delete khi đã có learning progress, assessment
  attempts, certificate hoặc tracking data downstream.
* Enrollment là access authority cho learning, progress, certificate
  eligibility và AI learning context.

Enrollment sources:

```text
admin

teacher

self_registration

purchase

promotion

import

api
```

Enrollment lifecycle statuses:

```text
pending

active

suspended

completed

expired

cancelled
```

Enrollment hết hạn không làm mất Version hoặc Progress history.

Admin Enrollment lifecycle is limited to `pending -> active|cancelled`,
`active -> suspended|cancelled`, and `suspended -> active|cancelled`.
`completed`, `expired`, and `cancelled` are terminal. Completion and expiry are
system/runtime-owned transitions. Enrollment transitions never mutate Cohort
Membership; a current Membership continues to consume Cohort capacity for every
Enrollment status until an explicit Membership Remove or Transfer action.
Runtime access requires an active Enrollment, and Cohort Add/Transfer accepts
only active Enrollments.

Expiry automation: the scheduled `course:expire-enrollments` command (every five
minutes) moves an `active` or `suspended` Enrollment to `expired` once its
learning window has ended, i.e. `review_ends_at` when set, otherwise
`access_ends_at`, compared half-open (`end <= now`). It sets `expired_at` to the
run time. An Enrollment with no window (every `live_online_course` Enrollment)
never expires. Cohort Membership is not touched.

Because a cancelled or expired cycle keeps its Membership, Cohort Add/Transfer
also rejects an Enrollment whose student already holds a current seat in the
same Cohort through another Enrollment; the admin removes the old seat first
(roster Sync may do both in one save). A learner's seat lookup prefers the seat
of an active Enrollment, then the newest.

## Enrollment Relationship

```text
Student

↓

Enrollment

↓

Product

↓

Published Course Version

↓

Progress

↓

Assessment

↓

Certificate

↓

Tracking

↓

AI
```

Enrollment là runtime authority của learning.

All learning runtime modules should resolve student access through Enrollment.

Progress, Assessment, Certificate, Tracking và AI Context đều gắn với enrolled
published Version.

## Enrollment Runtime Authority

Enrollment determines:

* whether a student can access learning;
* which Product granted access;
* which published Version is assigned;
* optional Cohort membership;
* learning lifecycle status.

Enrollment là single source of truth cho learning access.

## Enrollment Creation Policy

Enrollment may be created from:

* Customer Admin;
* Teacher, if permitted by tenant policy;
* Product Purchase;
* Self Registration;
* Promotion / Campaign;
* Bulk Import;
* External API.

### Product Registration Authority Amendment — 2026-08-04

`core_course_products.registration_starts_at` and
`core_course_products.registration_ends_at` are the only registration-window
authority for every Enrollment creation source. This includes Product context,
Cohort context, admin single and bulk creation, self-registration, purchase,
import, API and future sources.

A Cohort never owns or overrides a registration window. Cohort
`start_date`/`end_date` describe only the class operating period and must not be
used to infer, replace or validate Product registration eligibility. Businesses
that need different recruitment windows create distinct Products; those
Products may reuse the same Course Template/Version and operate different
Cohorts.

Starting from Cohort context only preselects the Cohort's Product for the shared
Enrollment creation flow. It does not introduce a Cohort-specific eligibility
policy or bypass. Assigning an already-created active Enrollment to a Cohort is
membership management, not a new Enrollment decision.

Regardless of the creation source, every Enrollment follows the same Version
resolution process.

### Registration And Time Projection Policy

Every creation source must use one shared backend policy for Product
registration eligibility and Enrollment time projection. This applies to
Customer Admin, authorized Teacher, Product Purchase, Self Registration,
Promotion/Campaign, Bulk Import, External API and any later source. No source
may automatically bypass the Product registration window without a separately
approved bypass policy.

`enrolled_at` is the official instant used for eligibility. A Product with both
`registration_starts_at` and `registration_ends_at` equal to `NULL` has no
registration-time limit. Otherwise both boundaries must exist, start must be
before end, and creation is permitted only when:

```text
registration_starts_at <= enrolled_at <= registration_ends_at
```

An incomplete or invalid Product registration window fails closed as a Product
configuration error. Comparisons use normalized datetime values under the LF
UTC and tenant/user timezone convention, never formatted date strings.

Product discovery and selection for Enrollment creation must follow the same
policy in single-create, edit and bulk workflows. Eligibility is always
evaluated against the `enrolled_at` currently selected by the operator, never
against the server's current time merely because the screen is being viewed.

Creation selectors present eligible Products in the primary list and place
ineligible Products in a collapsed secondary group. Ineligible Products are
disabled and expose a precise reason: registration has not opened, registration
has ended, the registration window is incomplete or invalid, or another
eligibility rule failed. Products without a configured registration window are
eligible with respect to time. The positive status label is **Eligible for
enrollment**, not a generic Product-validity claim.

Select-all affects eligible Products only, and selection counts report the
number selected out of the eligible result set. Search and pagination may bound
the ineligible group so expired Products do not make the primary workflow
unwieldy. An edit workflow with one immutable Product applies the same policy
to that Product and must display its exact failure reason rather than offering
a different eligibility interpretation.

Changing `enrolled_at` triggers a complete re-evaluation of Product eligibility,
group counts, select-all state and all access/review previews. A previously
selected Product that becomes ineligible remains visibly selected in a marked
correction area; the client must not silently remove it. Continue/save remains
blocked until the operator changes `enrolled_at` or removes that Product. The
backend remains authoritative and repeats the same validation during preflight
and commit/save to cover stale clients and concurrent Product changes.

> Amendment 2026-11-01 (Approved, ADR-0022): "Product's
> `offering_type`" trong mục này đọc là loại khóa học của Version được gắn;
> `self_paced_course` tương ứng `self_paced`; `live_online_course` tương ứng
> `scheduled` và `blended`.

Duration projection branches by the Product's authoritative `offering_type`.
For `self_paced_course`, `access_duration_days` must be a positive integer.
Creation freezes both duration inputs and the resulting access window on
Enrollment:

```text
Enrollment.access_duration_days = Product.access_duration_days

Enrollment.review_duration_days = Product.review_duration_days
```

These Enrollment fields are immutable historical snapshots. Product duration
changes must never update them. A new self-paced Enrollment must have a
positive `access_duration_days`; `review_duration_days` may be `NULL`, `0`, or
a positive integer according to the Product contract.

The access window is calculated as:

```text
access_starts_at = enrolled_at

access_ends_at = access_starts_at + access_duration_days
```

The main access interval is half-open:

```text
access_starts_at <= now < access_ends_at
```

If `review_duration_days > 0`, the review window immediately follows without
overlap or gap:

```text
review_starts_at = access_ends_at

review_ends_at = review_starts_at + review_duration_days
```

The review interval is also half-open:

```text
review_starts_at <= now < review_ends_at
```

If review duration is `NULL` or `0` according to the Product contract,
`review_starts_at` and `review_ends_at` remain `NULL`. Lesson, Activity, Live
Class or expected-session counts must never be used as duration inputs.
Clients may preview these values but cannot submit authoritative duration or
computed timestamps; the backend resolves Product duration and calculates the
final Enrollment values.

For `live_online_course`, Product and Enrollment store both duration fields as
`NULL`; `access_starts_at`, `access_ends_at`, `review_starts_at`, and
`review_ends_at` are also `NULL`. Enrollment creation does not reject that
state and expiry automation must not interpret it as expired. The system must
not infer live duration from Lessons, Live Class Activities, Sessions,
Schedules, or Cohort dates. Runtime access still requires an active Enrollment
and all applicable Cohort, Session, and LiveClass authorization checks.

All Enrollment creation sources use this same offering-aware backend policy.
This includes admin single and bulk workflows and any self-registration,
purchase, import, or API source.

The stored Enrollment duration snapshots and timestamps are historical frozen
results. Later changes to Product duration, Product Version or Product
registration window do not change existing Enrollments and must not trigger a
silent batch update.

Editing status, Cohort, notes or other unrelated data preserves all Enrollment
time fields and duration snapshots.

An approved workflow may change `enrolled_at` only when the Enrollment has
valid duration snapshots. The shared backend policy must revalidate the new
instant against the Product registration window and all other current
eligibility rules, then recompute the complete timestamp chain from the
Enrollment snapshots, never from current Product duration values. Changing
`enrolled_at` does not permit changing Product, Version, duration snapshots or
extending access independently.

Legacy Enrollments whose duration snapshots are `NULL` keep their stored
timestamps and cannot change `enrolled_at`. The interface must explain that the
historical duration cannot be reconstructed safely. Duration snapshots must
not be backfilled from current Product values. Derivation from historical
timestamps is permitted only under a separately reviewed data-repair policy
that proves those timestamps were generated automatically and were never
manually edited or extended.

### Version Resolution

Official flow:

```text
Student

↓

Enrollment Request

↓

Resolve Product

↓

Resolve Current Active Product Item

↓

Resolve Published Course Version

↓

Store version_id

↓

Create Enrollment
```

Enrollment never chooses a Published Version directly.

The assigned Version is always resolved from the Product at the moment the
Enrollment is created.

### Version Freeze Rule

```text
Product A

↓

Current Active Version

↓

Version 7

Student A purchases today

↓

Enrollment.version_id = 7

Later

Product A switches to

Version 8

Student A

↓

continues Version 7

Student B

↓

receives Version 8
```

Changing a Product never changes historical Enrollments.

This guarantees:

* learning consistency;
* progress consistency;
* assessment consistency;
* certificate consistency;
* tracking consistency;
* AI context consistency.

### Special Enrollment Rules

1. One Enrollment never changes its assigned `version_id` after creation.
2. Changing Product configuration never updates historical Enrollments.
3. Enrollment may optionally belong to one Cohort.
4. Progress, Assessment, Certificate, Tracking and AI always use the
   Enrollment's `version_id`.
5. Enrollment should never reference editable Course Templates.
6. Enrollment should never be recreated simply because a Product receives a
   newer Version.

Product and Version relationship:

```text
Course Template

↓

Published Course Version

↓

Course Product

↓

Enrollment

↓

Progress / Assessment / Certificate / Tracking / AI
```

Example:

```text
Product A currently sells Version 7.

Student A enrolled today:
- enrollment.version_id = 7

Later Product A is updated to Version 8.

Student A remains on Version 7.
Student B enrolled later receives Version 8.
```

This protects historical learning consistency.

Implementation guidance:

* Do not implement Enrollment as simple `student_id + course_id` only.
* Do not use editable `template_id` as the source of student learning.
* Use `product_id` and `version_id` to preserve snapshot-based learning.
* Validate tenant isolation using `customer_id`.
* Avoid hard delete if downstream learning records exist.

---

# Learning Progress

```text
Enrollment

↓

Product Progress

↓

Version Lesson Progress

↓

Version Activity Progress
```

Progress tables:

```text
core_course_progress

core_course_lesson_progress

core_course_activity_progress
```

Canonical references:

```text
version_id

version_section_id

version_lesson_id

version_activity_id
```

Working `template_lesson_id` và `template_activity_id` không được dùng làm
learning progress source.

## Learner Runtime Amendment — ADR-0030 (Approved 2026-11-10)

[ADR-0030](../adr/ADR-0030-Learner-Course-Delivery-And-Progress.md) cho phép học viên mở
bài học và cho Course ghi ba bảng progress. Track không tham gia.

* Trang bài học `/my-courses/{enrollment}/lessons/{versionLesson}`. Khóa theo lớp hiển thị
  Lesson và Activity theo thứ tự của lớp (ADR-0023); khóa tự học theo thứ tự Version.
* Ghi progress qua `POST /my-courses/{enrollment}/activities/{versionActivity}/progress`
  (`opened`, `position`, `completed`). Chỉ ghi khi Enrollment `active`, trong hạn học hoặc
  ôn tập, và `VersionActivityAccessService` cho phép. Mọi context lấy từ Enrollment và
  Version Activity.
* Một transaction, khóa dòng Course Progress của Enrollment trước.
* Ánh xạ `completion_rule` của Version Activity sang progress: `view` → `viewed`,
  `watch_percent` → `watch_percentage` (video) / `listen_percentage` (audio),
  `manual` → `manual`, `join` → `attended`. Quiz ngoài phạm vi.
* "Xem đủ X%": vị trí cao nhất, mỗi lần chỉ tăng tối đa (thời gian thực × 1,5 + 30 giây)
  kể từ lần ghi trước. Thời lượng lưu là thời lượng đo được làm tròn lên giây, nên vị trí
  cách cuối dưới 1 giây tính là 100%. Activity đã hoàn thành không quay lại, trừ `attended` (đi theo
  điểm danh, sửa thành vắng thì quay lại chưa hoàn thành).
* `attended`: LiveClass ghi `present` / `late` cho Enrollment ở buổi gắn Activity, buổi không
  `cancelled` / `no_show`; LiveClass gọi Course tính lại sau khi ghi điểm danh.
* Lesson hoàn thành khi mọi Activity bắt buộc hoàn thành (không có bắt buộc: mọi Activity;
  không có Activity: khi mở bài). Course Progress tính theo Activity bắt buộc (không có thì
  theo Lesson) và `completed` khi mọi Lesson hoàn thành. Enrollment không tự đổi trạng thái.
* Thời gian ôn tập ghi progress như thời gian học. Progress giữ nguyên khi hết hạn.

---

# Notes And Bookmarks

Notes và Bookmarks của enrolled learning phải lưu:

```text
product_id

enrollment_id

version_id

version_lesson_id

version_activity_id
```

Video position, document page và anchor thuộc frozen Version Activity.

---

# Reviews

Review vẫn thuộc:

```text
Enrollment

↓

Course Product
```

`version_id` được lưu để analytics/quality reporting theo Version.

Review không thuộc working Course Template.

Review identity dùng `user_id`, không dùng `student_id`. Student là role; thiết
kế này cho phép mở rộng Teacher, QA hoặc Internal Review trong phase sau.

---

# Completion And Certificate

Completion thuộc Product/Enrollment/Template Version context.

Certificate rules:

```text
Certificate Template

↓

Certificate Template Product Mapping

↓

Course Product + Template Version
```

Issued Certificate snapshot:

* product identity
* template version identity
* version number
* Course Template title
* completion rule
* score/result
* Certificate Template/rendering data

Thay đổi Template, Version mapping hoặc Product không làm thay đổi certificate đã cấp.

Foundation certificate rules:

* Một Product có tối đa một active Certificate Template Product Mapping.
* Phase sau có thể mở rộng nhiều mapping nếu có use case được phê duyệt.
* `minimum_score_percentage` luôn là phần trăm chuẩn hóa, không phải absolute score.
* Product-based Certificate luôn tham chiếu `enrollment_id`.
* Certificate verification luôn chạy trong tenant context.
* Verification log, kể cả failed lookup, phải có `customer_id NOT NULL`.

Certificate Domain architecture and historical evidence rules are canonical at:

* [LF-Core-Certificate](LF-Core-Certificate.md).
* [ADR-0011 — Certificate Foundation](../adr/ADR-0011-Certificate-Foundation.md).

---

# Media And Assessment

Working Template Activity có thể tham chiếu Media, Assessment hoặc Live Class.

Khi publish Version Activity:

* Snapshot content reference cần thiết; hoặc
* Trỏ tới immutable/versioned asset của domain tương ứng.

Mutable external content không được làm thay đổi silent learning experience của
Enrollment đã khóa Version.

2026-11-19 (Owner duyệt, đã triển khai 2026-11-19):

* Loại Activity "Link nền tảng ngoài" (`external_link`,
  [ADR-0035](../adr/ADR-0035-External-Link-Activity.md)): học viên bấm mở link HTTPS là hoàn
  thành; hệ thống không lấy kết quả từ nền tảng ngoài; link chốt khi xuất bản vào
  `external_link_url_snapshot`. Không lên Bảng điện tử, không nằm trong thư viện Media.
* Quiz trong khóa học hiện Đạt / Chưa đạt theo ngưỡng hoàn thành của Activity, ở cả thẻ Quiz
  lẫn trang kết quả ([ADR-0032](../adr/ADR-0032-Course-Quiz-Activity.md) Amendment 1.1).
* Học viên khóa theo lớp chỉ bắt đầu được lượt Quiz mới khi thẻ Quiz trên trang lớp cho làm:
  còn lượt và chưa nộp lần nào hoặc lần được tính "Chưa đạt"; server kiểm cùng luật đó
  (`LearnerCourseQuizService::start`), không chỉ ẩn nút. Lượt đang làm dở vẫn làm tiếp được
  (2026-11-27).

---

# Tracking And AI

Tracking/AI context tối thiểu:

```text
customer_id

user_id

product_id

enrollment_id

version_id

version_lesson_id

version_activity_id
```

AI có thể dùng source Template IDs cho lineage/reporting, nhưng learning context
phải dùng Version IDs.

---

# Intentional Denormalization

Published snapshots, counters, aggregates, last-position fields và metadata được
chấp nhận khi có:

```text
Purpose

Source of Truth

Publish / Update / Recalculation Rule

Allowed Consumers
```

Version snapshot là historical source of truth của enrolled learning.

Marketing/display cache không được dùng cho Completion, Certificate, Billing hoặc AI.

---

# Design Rules

1. Mọi business data phải thuộc `customer_id`.
2. Working Template và published Template Version phải tách trách nhiệm.
3. Published Version immutable.
4. Product Item tham chiếu Template Version.
5. Enrollment khóa Template Version.
6. Progress tham chiếu Version Lesson/Activity.
7. Product update không silent-migrate existing Enrollment.
8. Certificate mapping có Product + Template Version context.
9. Source Template IDs chỉ dùng lineage/reporting.
10. Không tạo lại Runtime Course tables.
11. Deprecated/archived Version không làm thay đổi existing Enrollment.

---

# Foundation P1 Decisions

* Một Enrollment là một learning cycle; học lại tạo Enrollment mới.
* Không unique vĩnh viễn Student/User–Product; Progress, Completion và
  Product-based Certificate luôn phân biệt cycle bằng `enrollment_id`.
* Section là tùy chọn; Lesson thuộc trực tiếp Template hoặc Section cùng
  Template và `customer_id`. Publish giữ nguyên cả cấu trúc flat và sectioned,
  không tạo hidden/default Section.
* Một Enrollment chỉ có một active Cohort; chuyển lớp cập nhật membership hiện
  tại, không lưu membership history và không dùng `is_current`.
  [ADR-0034](../adr/ADR-0034-Cohort-Membership-Period-And-History.md) (Owner duyệt 2026-11-18,
  đã triển khai) thêm lịch sử thành viên ở bảng riêng: ngày vào lớp, rời lớp,
  thêm lại; bảng thành viên vẫn một dòng cho mỗi Enrollment.
* Mọi Cohort mới khóa một Product và published Version được server resolve từ
  đúng một active Product Item hợp lệ. Request không được chọn Version. Product
  đổi Version không cập nhật Cohort hoặc Enrollment đã có.
* Cohort lifecycle là `draft -> active -> completed -> archived`, cùng nhánh
  `draft -> archived`. Cohort `draft` và `active` được quản lý membership như
  setup operation theo authorization và validation hiện hành; chỉ Cohort
  `active` được thực hiện runtime operations.
* 2026-11-19 (Owner duyệt và triển khai;
  [ADR-0022](../adr/ADR-0022-Course-Type-On-Template.md) Amendment 1.4): `active -> completed`
  tự xảy ra sau 23:59 ngày `end_date` (lệnh `course:complete-ended-cohorts`); kết thúc sớm
  bằng tay chỉ quản trị làm. Các bước chuyển trạng thái không đổi. Bổ sung 2026-11-22: lớp
  `draft` có `end_date` trước hôm nay không kích hoạt được (sẽ tự kết thúc ngay), phải sửa
  ngày kết thúc trước.
* Chỉ Enrollment `active` được thêm hoặc chuyển vào Cohort `draft` hoặc
  `active`. Bổ sung 2026-11-19 (Owner duyệt, đã triển khai): Enrollment đã qua
  `access_ends_at` (`access_ends_at <= now`) cũng bị từ chối, kể cả khi còn trong
  thời gian ôn tập và lệnh `course:expire-enrollments` chưa kịp chuyển nó sang
  `expired`. Enrollment không có `access_ends_at` không bị chặn. Trang thêm học
  viên không liệt kê nó; popup quản lý học viên của lớp hiện nó với nhãn "Hết hạn
  học" và không cho chọn. Activation Cohort không đổi. Kiểm ở `CourseCohortStudentController::assignmentIssue`.
  Membership trong Cohort `draft` không kích hoạt Cohort, không đổi Enrollment
  status và không tự cấp learning access.
* Activation `draft -> active` là action riêng và phải revalidate toàn bộ
  membership, tenant/Product/Version binding, capacity cùng các readiness
  requirements áp dụng. Nếu có lỗi, Cohort giữ nguyên `draft` và server trả về
  đầy đủ các điều kiện chưa đạt.
* Cohort legacy thiếu Product/Version không được activate, nhận membership hoặc
  làm runtime context cho tới khi binding được resolve chắc chắn.
* Notes và Bookmarks chỉ được tạo hoặc cập nhật khi Enrollment `active`; không
  hỗ trợ preview, guest hoặc anonymous records.
* Review dùng `user_id`, không dùng `student_id`.
* Foundation có một active Certificate mapping trên mỗi Product.
* Certificate threshold dùng `minimum_score_percentage`.
* Certificate verification luôn tenant-scoped và có owner.

---

# AI-Assisted Learning Authoring

Theo [ADR-0017](../adr/ADR-0017-AI-Assisted-Learning-Authoring.md), Working
Activity có thể yêu cầu AI phân tích Media Usage đã authorize và đề xuất
Learning Node/Mapping.

Trigger là **Media đã gắn vào Working Activity**, không phải file nằm trong
Media Library. Người biên soạn phải chọn Framework trước khi Proposal Node/
Mapping có thể được review để promotion; chưa chọn thì AI chỉ được
extract/summary/topic.

Course sở hữu ngữ cảnh sư phạm — tiêu đề Activity, hướng dẫn, loại Activity,
audience/level của Course và vị trí trong cây authoring. Media đơn lẻ không đủ
để quyết định learning semantics.

Proposal có thể tham chiếu Working Activity để phục vụ review, nhưng tham chiếu
đó không bao giờ được ghi vào `core_learning_node_mappings`. Khi reviewer chấp
nhận, Course service chỉ ghi phần thuộc working Course authoring; Mapping intent
chờ publish, rồi adapter resolve chính xác `version_lesson_id` hoặc
`version_activity_id` trước khi Learning materialize Mapping.

Hệ quả cần lường trước: vì cấm rebind âm thầm, **mỗi Course Version mới cần một
lượt promotion riêng**, và Mapping của version cũ vẫn còn hiệu lực cho version
cũ. Đó là chủ ý — Evidence lịch sử phải tiếp tục resolve đúng thứ đã được dạy —
nhưng là công việc thường xuyên, không phải migration một lần.

Course publish không được phụ thuộc vào việc model có sẵn sàng hay không. Một
surface Node/Mapping thủ công là fallback bắt buộc nhưng chưa có external UI;
khi được triển khai, nó phải dùng cùng Learning owner service và cùng chuỗi
Framework → Framework Version → Stable Node Definition → Versioned Node, không
tạo luồng dữ liệu riêng.

---

# Final Statement

Course Template hỗ trợ authoring.

Course Template Version bảo vệ published content.

Course Product thương mại hóa một Version.

Enrollment khóa Version.

Learning Progress ghi nhận hành trình học trên Version immutable đó.

---

End of LF-Core-Course
