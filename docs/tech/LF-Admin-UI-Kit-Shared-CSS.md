# LF Admin UI Kit Shared CSS

Version: 1.16

Document Status: Approved

Implementation Status: Partial

Last Updated: 2026-12-29

Document Path: tech/LF-Admin-UI-Kit-Shared-CSS.md

## Owner approval — 2026-10-19

Owner đã xác nhận thiết kế preview đúng yêu cầu và phê duyệt Shared CSS cùng
popup UI KIT 1/2/3 cột làm chuẩn dùng chung cho **Admin/Giáo viên**. Các item
trong popup dùng cùng Shared CSS với form; UI Kit Developer gốc tiếp tục là
visual reference, không chỉnh sửa bản gốc. Shared CSS là nguồn implementation
presentation duy nhất cho consumer opt-in.

Khi Owner yêu cầu **“áp dụng UI KIT”** hoặc **“áp dụng popup UI KIT [1/2/3 cột]
cho [chức năng]”**, dùng contract trong tài liệu này cho đúng chức năng được
chỉ định. Phê duyệt chuẩn thiết kế không đồng nghĩa phê duyệt rollout: **chưa
áp dụng vào các form hiện tại**, không tự migrate và không đổi nghiệp vụ,
validation, tenant/auth hay luồng lưu dữ liệu. Các điều chỉnh thiết kế tiếp theo
thực hiện theo yêu cầu Owner.

Phê duyệt visual của Owner không thay thế bằng chứng kiểm thử kỹ thuật.
Implementation Status vẫn là Partial: các kiểm tra native browser PC/tablet/mobile,
cuộn, đóng popup và trả focus chưa kiểm chứng được vẫn giữ trạng thái pending/
blocked trong phần verification bên dưới; không chuyển thành PASS từ xác nhận
thiết kế này.

## Contract and adoption

Owner chọn UI Kit Developer làm visual reference và quy định trigger
**“áp dụng UI KIT”** ngày 2026-10-19. Dùng Shared CSS này cho form
Admin/Teacher được chỉ định; không tự migrate các form khác. Public/student
không tự động thuộc scope. Business owner vẫn quyết định dữ liệu, validation,
permissions, lifecycle và payload.

Presentation source: `resources/css/admin/admin-ui-kit.css`.
Visual reference: [UI Kit gốc](../ui-demo/ui-kit-developer/README.md).
Entry được Vite build riêng, chỉ nạp tại consumer được chỉ định; không nạp toàn bộ backend layout.
Không có một thư viện UI Kit implementation khác trước task này: tìm kiếm
CSS/Blade hiện hành không có namespace ui-/ux-/mk- của kit. Các primitive
lf-/admin- hiện hành vẫn có consumer nên chưa xóa hoặc đổi visual của chúng.
Không thêm Blade Component hay framework mới.

## Usage

Load the asset only for the explicitly adopted consumer:

```blade
@vite('resources/css/admin/admin-ui-kit.css')
<div class="lf-admin-ui">
    <div class="ui-field">
        <label class="ui-field__label" for="organization-name">Tên tổ chức</label>
        <input id="organization-name" name="name" type="text"
               aria-describedby="organization-name-help">
        <span class="ui-caption" id="organization-name-help">Nhập tên đầy đủ.</span>
    </div>
    <button class="ui-button ui-button--primary" type="submit">Lưu</button>
</div>
```

The root is a class, not a required global ID: separate forms may have separate
roots. IDs/labels/names remain caller-owned and must be unique per instance.
Use `aria-invalid="true"`, native `disabled` and `readonly` for control states.
Root canvas spacing follows the reference; apply it to the form region rather
than the whole back-office shell. Do not nest opt-in roots. Avoid mixing
legacy lf-/admin- control classes onto the same item; those styles may have
competing specificity. Preserve existing shell via admin-layout.css.

Portable hooks replace demo-only ID dependency:

| Responsibility | Portable markup hook | Compatibility hook in demo |
| --- | --- | --- |
| Tag input | data-ui-tags on input | catalog-tags ID |
| Tag add button | data-ui-tag-add | catalog-tag-add ID |
| Additional modal fields | data-ui-modal-extra | modal-extra ID |

UI/UX/mk class names are retained from the source to avoid needless markup
translation. Input base rules intentionally style native inputs/selects/
textarea only inside .lf-admin-ui. Combobox/calendar/modal/upload/editor need
their full reference markup and an application adapter in the form adoption
task. CSS alone does not implement keyboard navigation, validation, upload
progress/cancellation or Livewire state. Do not copy the preview's fixed demo
IDs or mock business data to production.

## Item inventory

| Group | Main canonical classes / native markup |
| --- | --- |
| Label/helper/required | ui-field, ui-field__label, ui-field__required, ui-caption |
| Text/email/password/number/textarea/native select | native controls inside root; ui-input-group, ui-input-group__addon |
| Search/tag | ui-search, ui-tag-input__tags, ui-tag; portable tag hooks above |
| Searchable single/multiple select | ux-combo, ux-combo__control, ux-combo__list, ux-option, ux-chip, ux-clear |
| Checkbox/radio/switch | ui-check, ui-radio-group__options, ui-switch; native checked/indeterminate/role=switch |
| Date/range/calendar | ui-date-range, ux-date, ux-date__button, ux-calendar, ux-range-error |
| File/media upload | ui-upload, ui-media-upload__preview/file/filename/remove/error |
| Editor | ui-editor, ui-editor__toolbar/tool/content/footer |
| Buttons/icons | ui-button, ui-button--primary/outline, ui-icon |
| Tabs | ui-tabs, ui-tabs__tab; mk-tabs, mk-tab |
| Table/pagination | ui-table-wrap, ui-table, ui-pagination; mk-table-scroll, mk-pages, ux-row-switch, ux-row-edit |
| Popup | ui-modal, ui-modal__header/body/footer/grid, data-columns |

Only groups present in the source are included. No invented badge/loading
visuals. All reference media rules are preserved: 760/520/460px responsive,
pointer:coarse and reduced motion. The original late combobox rules constrain
its height to 36px even in coarse-pointer context: this source limitation is
not silently redesigned here. Physical touch and screen reader validation
remain part of each later component integration/adoption acceptance.

## Tokens and single source

The stylesheet owns --ui-primary, --ui-border, --ui-text, --ui-muted and
--ui-background, plus exact palette literals as --ui-color-<hex>. Palette
values are extracted without approximating/merging similar colors. All visual
color usages reference variables; token declarations hold original literals.
--ui-font-family, --ui-control-height (36px) and --ui-control-radius (5px)
expose shared base controls. Typography, spacing, borders, radii and shadows
otherwise retain the reference values/cascade. 39 declarations superseded by
later identical selectors were removed without moving surviving declarations.
Demo global rules are scoped; icon utility uses :where to avoid overriding
component icon hiding. !important rules from reference remain where removing
them could change compound-control appearance; not a license for module hacks.

Edit this one stylesheet for shared visual changes. Do not regenerate over
reviewed changes or edit docs/ui-demo as an implementation source. When visual
reference changes, audit the delta and rerun comparison before updating CSS.

## Preview and verification

`resources/ui/admin-ui-kit-preview.html` uses the actual shared stylesheet.
Its canvas-only CSS defines body margin/background, no item styles. It uses
reference demo JS/Lucide directly for demonstration only; no duplicated JS
runtime or production route. Preview is dev-only static HTML, never deploy
it as an authenticated business screen. The HTML retains reference markup to
make like-for-like visual comparison possible.

2026-10-19 browser comparison in the same IAB, Arial, device scale unchanged:
727 descendant elements compared for geometry and 21 computed presentation
properties at 1440x900, 768x1024 and 375x812: **zero differences** at each size.
Screenshots visually inspected. Invalid/readonly/disabled and focus state for
sample text input also match. This is evidence for sampled presentation, not
an exhaustive pixel-image regression or proof of production JS/accessibility.
Hover, real touch, screen readers, network upload states, VI/EN application
consumers and every open popover state are not yet fully verified. Popup and
table styles are carried from reference, not rollout of new application flows.

Audit classification: Existing-Feature Change; Initial/Final Audit Level
MEDIUM for isolated stylesheet/build entry. No business/tenant/auth change,
no existing layout/style entry modified. Regression gates recorded after
implementation below. The server was restricted to a disposable directory of
reference/preview assets, never the repository; removed after QA.

### Regression result — 2026-10-19

Final Verdict: **PASS WITH DOCUMENTED RISKS** for CSS preparation, not production
form rollout. Node suite: **158 PASS**, including three opt-in isolation/token/
asset-entry checks. Documentation suites: **20 PASS / 22 assertions**.

`npm run build` PASS, 66 modules, 7.58s; `php artisan docs:lint` and
`git diff --check` PASS. Backend/auth/student/app built asset hashes unchanged;
only a separate UI Kit CSS asset added. No PHP/Blade component/business code,
existing production layout or original UI Kit changed. Full PHP suite and
Pint not repeated because no PHP implementation changed. Browser style samples
are local QA evidence; the unverified items above remain explicit.

## Class inventory

```text
cursor-interaction
lf-admin-ui
lf-admin-ui--catalog
mk-count
mk-footnote
mk-na
mk-page
mk-pages
mk-search
mk-section
mk-section-head
mk-tab
mk-table-foot
mk-table-scroll
mk-tablebar
mk-tabs
mk-total-col
ui-action-row
ui-button
ui-button--outline
ui-button--primary
ui-caption
ui-check
ui-combobox
ui-combobox__option
ui-combobox__panel
ui-combobox__search
ui-combobox__trigger
ui-date-range
ui-editor
ui-editor__content
ui-editor__footer
ui-editor__tool
ui-editor__toolbar
ui-field
ui-field__code
ui-field__hint
ui-field__label
ui-field__required
ui-grid
ui-icon
ui-input-group
ui-input-group__addon
ui-media-upload__error
ui-media-upload__file
ui-media-upload__filename
ui-media-upload__preview
ui-media-upload__remove
ui-modal
ui-modal-demo-controls
ui-modal-stage
ui-modal__body
ui-modal__close
ui-modal__footer
ui-modal__form
ui-modal__grid
ui-modal__header
ui-pagination
ui-radio-group__options
ui-search
ui-section
ui-state-cycle
ui-switch
ui-table
ui-table-wrap
ui-tabs
ui-tabs__tab
ui-tag
ui-tag-input__tags
ui-upload
ux-action-cell
ux-calendar
ux-calendar__day
ux-calendar__footer
ux-calendar__grid
ux-calendar__header
ux-calendar__weekday
ux-check-cell
ux-chip
ux-clear
ux-combo
ux-combo__control
ux-combo__icon
ux-combo__list
ux-date
ux-date__button
ux-option
ux-range-error
ux-row-edit
ux-row-selected
ux-row-switch
```


## Shared popup contract — Owner instruction 2026-10-19

**“Áp dụng popup UI KIT 2 cột cho form thêm giáo viên”** means: adopt this
shared markup/presentation for that named function only, with all inner items
using the same Shared CSS. Without an explicit column count, select 1/2/3 from
the actual field groups and report that decision. Never infer rollout to other
forms, new business behavior or permission to modify the original UI Kit.

Copy one dialog from `resources/ui/admin-ui-kit-popup.html`, rename its IDs,
labels and field names per instance, and replace sample fields with real
function-owned fields. Keep `ui-modal`, `ui-modal__form/header/body/grid/footer`
and the common item classes. `data-columns` sets maximum columns and widths
480/800/1120px. Body content width <=760px reduces 3 to 2 columns; <=460px
reduces every variant to 1 column. Header/footer remain outside the scrolling
body. Do not add module-specific popup CSS or fixed field widths.

Load `resources/js/admin-ui-kit-dialog.js` only in adopted consumers. A root
`.lf-admin-ui[data-ui-dialog-scope]` owns its dialogs and openers. Buttons use
`data-ui-dialog-open="unique-dialog-id"`, matching `aria-controls`,
`aria-haspopup="dialog"`, `aria-expanded="false"`. Native `<dialog
class="ui-modal" data-ui-dialog data-columns="2" aria-labelledby="unique-title">`
is labelled by its own heading. Close/Cancel buttons are `type="button"` with
`data-ui-dialog-close`. Escape and focus containment use native showModal;
close restores focus to the connected opener in that scope. Adapter lookup
is scope-local and idempotent; `destroy()` removes listeners on unmount.
No save/network logic is owned by this adapter. Real forms retain their real
method/action, CSRF and existing validation. Sample `method="dialog"` is only
an offline demonstration: do not copy it as a business save handler.

New or remounted scopes can call exported `initUiKitDialogs(scope)`; call the
returned instance's destroy method before removing that scope. Root IDs must
remain unique even if scopes repeat. No backdrop-click discard is added;
Close, Cancel and native Escape are the explicit dismissal paths.

### Responsive correction versus original reference

The source's <=460px one-column selector had lower specificity than its
3-to-2-column selector, causing 3-column popup fields to remain squeezed into
two columns on mobile. Shared CSS now matches the data-columns attribute in
both rules, so the later one-column rule wins. This is the deliberate mobile
layout correction requested by Owner, not a change to reference files.
Desktop dimensions/colors/typography/spacing remain the original values.
The earlier zero-difference report describes the pre-correction baseline;
mobile popup geometry is now intentionally different to fix that defect.


### Popup follow-up verification — 2026-10-19

Initial/Final Audit Level MEDIUM (isolated opt-in CSS/JS, no application
consumers). Implementation completed for shared markup, scoped dialog adapter
and responsive specificity fix. Native browser visual acceptance is **BLOCKED**
for this follow-up: the browser origin approval gate timed out without an
approval decision on localhost8765. Initial sample page loaded and its three
openers were observed; subsequent open/close/mobile measurements were not
returned. This is not evidence of unsafe content and was not bypassed with
another browser automation mechanism. Previous default-control comparison is
not claimed as acceptance of this newly corrected popup.

Node suite now **163 PASS**, including five adapter tests for idempotency,
scope isolation, remounted dialogs, cleanup and stale close events. These use
a small event/element fixture, not a native browser dialog, and do not prove
browser focus containment or responsive column layout. Build PASS, 67 modules,
3.52s. docs:lint and diff whitespace check PASS. Existing backend/auth/student
bundle hashes remain unchanged. No production form, business code, original
UI Kit, route or Blade Component changed. Shared popup CSS remains the same
single stylesheet; adapter contains no visual styles or submission handler.
Real native 1/2/3-column desktop/mobile, Escape/focus return, long-body scroll,
combobox/calendar clipping and coarse-pointer input acceptance remain pending
browser access. No newly saved temporary test logs/screenshots were created.

## Course category list adoption — 2026-10-19

Owner chỉ định danh sách `/admin/course-categories` áp dụng UI KIT. View dùng
chung `course-categories/index.blade.php` phục vụ Admin/Teacher; hai vai trò
nhận cùng presentation, giữ nguyên controller và phạm vi truy cập của từng vai trò.
Form create/edit và các module khác chưa chuyển. Shared CSS được nạp qua section
Vite của riêng view này, không thêm vào backend layout hoặc sửa UI Kit gốc.

Classification: Existing-Feature Change. Initial/Final Audit Level: MEDIUM.
Rationale: Blade presentation, shared opt-in stylesheet, pagination markup;
không thay đổi route, query, dữ liệu, tenant/auth, validation hay mutation.
Audit Level Escalation: None. Documents reviewed: README, LF-INDEX routing,
Architecture Guardrails, Regression Audit, Tech CSS, Admin Form Design Standard
và tài liệu này. Source of truth: UI Kit Developer và Shared CSS được Owner duyệt.

Shared `ui-list-*` classes bổ sung layout toolbar/filter, text cells và empty
state; không thêm CSS theo module, Blade Component hoặc JavaScript. Bộ lọc giữ
GET keyword/status; pagination dùng URL paginator giữ query string. Bảng cuộn
ngang trên mobile, filter 2 cột ở tablet và 1 cột ở mobile. Manage vẫn dẫn tới
route edit hiện có, bỏ menu trung gian khi chỉ có một action. Trạng thái/nổi bật
giữ nội dung thật, dùng caption thay badge chưa có mẫu duyệt.

Files changed: shared stylesheet, category index view, CategoryManagementTest
và tài liệu này. No new files. Tests cập nhật selector presentation, giữ kiểm
tra tenant isolation, teacher ownership, pagination, empty/filter state và CRUD.
Native visual QA PC/tablet/mobile: BLOCKED — automatic browser approval review
failed vì model at capacity, thao tác không được thực hiện. Không suy diễn
visual parity hoặc touch/screen-reader acceptance từ test render.
Final verdict: implementation verified by targeted checks; visual acceptance
BLOCKED pending browser access. Không tạo file kiểm thử tạm.

Commands/results: CourseCategoryManagementTest 20 PASS (188 assertions at the
final verification run); UI Kit CSS/dialog tests 8 PASS; full Pint and targeted Pint PASS;
Vite build PASS (67 modules, 4.78s); docs:lint PASS (94 existing allowlisted
metadata items, no new issues); route list retains 12 category endpoints;
git diff --check PASS. Full PHP suite not repeated for presentation-only scope.
Requirement traceability: category tests cover visibility/filter/empty/pagination
and business invariants; shared CSS tests cover opt-in isolation/tokens/entries.
Browser geometry, keyboard/touch, text overflow and VI/EN visual fidelity remain
unverified. No verified HIGH findings; browser acceptance remains open.

### Category list visual follow-up — 2026-10-19

Browser returned one screenshot of the authenticated category list in the
current narrow pane. Observed: filter fields stacked in one column, labels and
search button visible, two category rows rendered, horizontal scrollbar inside
the table region, footer wrapped. No screenshot file was saved. This is a
single-pane observation, not a measured mobile device/viewport comparison.

Subsequent browser capability/documentation and accessibility reads timed out
at automatic permission review. PC/tablet viewport changes, reference comparison,
filter interaction, keyboard scrolling and touch remain BLOCKED/unverified.
No additional CSS/Blade or business changes were made from this incomplete
visual inspection; no new visual defect was established by the available image.

### Category list correction to the actual UI Kit list — 2026-10-19

Owner rejected the earlier mixed ui-table/custom ui-list layout. This correction
supersedes that presentation: use the original mk-section, mk-section-head,
mk-tablebar, mk-table-scroll, table and mk-table-foot/mk-pages structure. Filters
use the original ui-field/mk-search, ui-search and ux-combo markup; actions use
ui-button and ux-row-edit. Removed the ui-list-* CSS introduced by the previous
attempt. No new Blade Component, module stylesheet or UI Kit source edit.

The Alpine status-combobox adapter binds the existing named native select,
retaining no-JS fallback and the same GET keyword/status payload. Supports text
search, clear, ArrowUp/Down, Enter, Escape, outside click and focus leaving the
field. CSS remains the sole presentation source. Link-only adapters normalize
button typography to the demo's native button; mk-text-cell adapts alignment
for real text columns; mk-empty keeps copy within the visible scroll container.
No demo handlers, fake rows, bulk selection, reporting tabs or totals were added.
Category status stays read-only text as before; edit still navigates to the
existing edit route. Page size remains the controller's fixed 10: the matching
size display is disabled rather than pretending to offer 5/20-row behavior.
New VI/EN keys label this display and the combobox's empty search result.

Classification: Existing-Feature Change; Initial/Final Audit Level MEDIUM;
Escalation None. Same documents, source of truth and business invariants as the
adoption audit above. Dependencies/consumers: shared Admin/Teacher category index
view, scoped shared CSS and existing Alpine runtime; no other forms migrated.
Files changed in this correction: category index Blade, shared CSS, category
feature tests, VI/EN lf.php dictionaries and this document. No new repo files.

Browser evidence: authenticated Admin at 1440x900, 768x1024, 375x812; reference
and live page explicitly measured at the same viewport and device scale 1,
same browser and Arial. Seven corresponding controls/cells (search input and
button, primary create link/button, ordinary table header, edit action,
combobox control and input) compared for height, font family/size/weight/line
height, padding, border width/radius, background and text color: zero differences
at all three sizes. Screenshots inspected at all sizes, no document-wide
horizontal overflow. This is sampled computed-style evidence, not exhaustive
pixel parity for differing datasets/layout shells or every interaction state.

Observed combobox no-results text and keyword search “Sơ” returning one real row,
keyboard selection active, GET submit and retained status in pagination
URLs, Escape close/focus retained on the combobox, inactive empty state and clear
filters. Tablet/mobile dropdown bounds stayed inside viewport; mobile table
ArrowRight moved scrollLeft to 40. Empty-state copy initially extended beyond
the mobile visible area: fixed and measured left 47/right 328 at viewport 375.
Existing local data has only two rows: real multi-page navigation is covered by
feature tests, not claimed as browser-tested. Teacher/EN browser rendering,
physical touch, screen readers and exhaustive hover/focus pixel comparisons
remain unverified. No mutations performed in browser.

Verification: CourseCategoryManagementTest 20 PASS / 194 assertions, including
new actual pagination-query preservation assertions. Shared CSS/dialog Node
checks 8 PASS. Targeted Pint PASS; Vite build PASS (67 modules, 4.30s), existing
backend/auth/student/app bundle hashes unchanged. Full PHP suite not repeated
for scoped presentation changes. docs:lint and diff checks are run at final
closure. Final Verdict: PASS WITH DOCUMENTED RISKS for the scoped correction;
no claim of full application/device visual parity. The earlier browser BLOCKED
record remains historical and is superseded only for checks described here.
Temporary original reference copies used by the existing preview server are
removed after inspection; no new test logs/JSON/screenshots retained in repo.

## Category create/edit adoption — 2026-10-19

Owner explicitly requested the category create/edit forms after the list. The
shared category form now uses ui-section/ui-grid/ui-field, the original input,
textarea, ui-check/ui-switch, ui-upload and ui-button contracts. No other
business forms migrated. ui-field--full spans the existing two-column grid;
ui-form-label-row and ui-form-media provide layout only, ui-field__error exposes
existing server validation errors. All visual rules remain in Shared CSS.

Load the separate resources/js/admin-ui-kit-controls.js asset in these adopted
views. Opt in real single native selects with data-ui-kit-select; supply
localized data-ui-empty-label/data-ui-clear-label. The adapter retains the
original named select and its real option values/disabled/required state,
updates it with input/change events, and changes only accessible presentation.
Native fallback remains if JavaScript does not run. Exported initUiKitSelect
is idempotent and returns destroy() for cleanup; multiple selects are outside
this adapter's scope. Search, clear when a blank option is allowed, ArrowUp/Down,
Enter, Escape, outside click and blur are supported. IDs must be unique. This
is an application adapter, not the demo JS or a new UI framework.

Existing authoring-media-upload, authoring-media-row, upload-hint and
media-preview-modal components receive an explicit ui-kit flag only from the
category form. Their default remains the existing presentation, verified with
related course-media tests. Signed URLs, thumbnail state presenter, media usages,
replace/remove field names, formats/real effective upload limit and file input
names are retained. Preview uses the shared native ui-modal with existing
Alpine show/close state; no media endpoint, permissions or save behavior changes.
No new Blade Component. Controller, tenant/auth, ownership, request validation,
SEO preservation, automatic slug rules and database operations are untouched.

Regression audit: Existing-Feature Change; Initial/Final MEDIUM; Escalation None.
Reason: scoped forms plus explicit opt-in presentation branches in shared media
components. Documents reviewed: README, LF-INDEX routing, Guardrails, Regression
Audit, Tech CSS, Form Design Standard and this contract. Source of truth remains
the approved original UI Kit and Shared CSS. Dependencies/consumers reviewed:
Admin/Teacher category forms, other course media consumers of the default
components, existing Alpine and Vite. New file: admin-ui-kit-controls.js. Changed:
category create/edit/partial, four existing media Blade components, shared CSS,
Vite input, VI/EN clear-selection label, category/attached-media tests and the
routing/usage docs. No production layout or original UI Kit file changed.

Native browser checks on authenticated Admin: create and edit at 1440x900,
768x1024 and 375x812, device scale 1; no document horizontal overflow. Grid is
two columns on PC/tablet and one on mobile. Text inputs measure 36px and upload
areas 85px. Existing edit values and image remain visible. Create name typing
retained the original automatic slug behavior; parent keyboard selection sets
the real parent_id. Mobile real-image preview opened inside viewport, Escape
closed it and focus returned to the Xem opener. Browser did not save records or
upload/remove production media. Default controls compared against the original
UI Kit at the same three viewports/browser/scale: seven text/label/textarea/
upload/combobox/button samples matched ten computed properties per size.
The eighth switch sample exposed a Tailwind 1px border absent in the original;
Shared CSS now explicitly sets border:0, verified in browser. Unused native-input
font/color properties still differ under the host reset; no text is rendered
by the switch input. Exhaustive pixel parity is not claimed.

Tests updated retain payload, SEO, sequence, tenant/teacher boundaries, media
attachment/removal and default shared-component coverage. Added old-input and
server-error association assertions. PHP related suites: 79 PASS / 844 assertions;
Node suite: 163 PASS. Pint targeted PASS, Node syntax check PASS; Vite build PASS
(68 modules), backend/auth/student/app hashes unchanged. docs:lint and diff
checks run at closure. Full PHP suite not repeated for scoped presentation.
No baseline failure remains in the targeted suites; obsolete visual assertions
were updated, an initial Blade syntax mistake and switch border were corrected.

Unverified: physical touch/coarse-pointer devices, VoiceOver/NVDA, Teacher/EN
visual rendering, native file chooser/network uploads on real devices and every
interaction's pixel comparison. Upload behavior is covered by PHP integration
checks. Final verdict: PASS WITH DOCUMENTED RISKS for the named form adoption.
No automatic rollout. Temporary reference copies removed; no new test screenshots,
logs or JSON retained. Browser viewport overrides reset after inspection.

Closure checks for category forms: final category/attached-media rerun 23 PASS /
240 assertions; documentation suites 20 PASS / 22 assertions; docs:lint and diff
checks PASS. Keyboard-active combobox option uses the existing option focus
presentation through data-ui-active; confirmed active descendant/highlight in
browser with no console warnings/errors. No files changed under app, routes,
database, config, production layouts or docs/ui-demo. Reference staging copies
were removed and the viewport override was reset.

### Owner-requested list layout refinement — 2026-10-19

Owner requested a more balanced category list layout after reviewing its image.
The embedded lf-admin-ui--list variant removes the duplicate canvas inset and
initial section margin, uses the existing backend h1 for section/table labelling,
and removes the repeated inner title. Filters and create action share one
mk-tablebar--filters row on desktop, wrap on tablet and stack on mobile.
The footer remains the single result range/count and pagination area. Shared
column contracts keep sequence (64px), status (150px), action (96px) compact;
parent is 26%, name uses remaining space, sequence is centered. These are the
Owner-requested layout adjustments; control typography/colors/states and original
UI Kit remain unchanged. No module CSS, layout, query or business behavior edit.

Existing-Feature Change, initial/final MEDIUM, no escalation; same governance,
source of truth and invariants as the adoption audit. Files: category index,
Shared CSS, existing presentation assertion and this usage record. New files:
none. Browser inspected at 1440x900, 768x1024 and 375x812: one page heading, no
document horizontal overflow; table keeps its own horizontal scroll when needed.
Targeted category suite 21 PASS / 204 assertions, CSS isolation/token tests
3 PASS, targeted Pint PASS, Vite build PASS (68 modules, 4.22s); docs:lint and
diff checks run at closure. Physical touch/screen readers and exhaustive pixel
state comparison remain unverified. Final verdict PASS WITH DOCUMENTED RISKS.
No new test artifact files; viewport override reset after review.

### Owner typography amendment — 2026-10-19

Owner requested a consistent 14px primary text size across content, labels,
inputs, buttons and data tables. Both canonical table variants (ui-table and
mk-section table) now use 14px instead of the reference's 13px. ui-button
explicitly uses the existing Arial 14px/20px control contract. Category status
is table data, so its caption class was removed and it inherits the table size.
Secondary helper/slug/caption text keeps its existing smaller size; heading
hierarchy, weights, colors and spacing are retained. Existing coarse-pointer
input sizing remains the responsive reference exception. This is an explicit
Owner-approved deviation from the original table typography, implemented only
in Shared CSS; the original UI Kit remains untouched. No business change.

Existing-Feature Change; initial/final MEDIUM, no escalation. Scope: Shared CSS,
category status markup and CSS usage/policy docs. Verification at closure uses
category tests, shared CSS checks, build, targeted Pint, docs lint/diff and browser
computed font sizes where available; not a new claim of source pixel parity.

Typography closure: browser measured table/header/data/status/label/button at
14px on 1440/768/375px viewports, with no document horizontal overflow. Category
suite 21 PASS / 204 assertions, CSS checks 3 PASS, targeted Pint, build (68 modules,
4.08s), docs:lint and diff check PASS. No new test artifacts or UI Kit source edits.
Final verdict PASS WITH DOCUMENTED RISKS; physical touch and exhaustive visual
state comparisons remain outside this sampled check.

### Owner pagination typography amendment — 2026-10-19

Owner extended the 14px standard to pagination: mk-page/ui-pagination buttons,
mk-pages select and mk-footnote result summaries use 14px. This supersedes the
reference's 12px footer summary/page-size text only; other helper/caption text
stays unchanged. Shared CSS is the only presentation change; original UI Kit,
paginator URLs, fixed page size and business behavior remain untouched.
Existing-Feature Change, initial/final MEDIUM, no escalation. Verification:
shared CSS checks, category tests, build, docs lint/diff and sampled browser
computed sizes. No new files or temporary test artifacts.

Pagination closure: computed page/summary/page-size text is 14px at 1440, 768
and 375px, with no document overflow; viewport reset. Category tests 21 PASS /
204 assertions, CSS tests 3 PASS, build, docs lint and diff check PASS. Full
suite not repeated for this typography-only change. Final verdict PASS WITH
DOCUMENTED RISKS; physical device and exhaustive pixel checks remain unverified.

### Owner pagination grouping amendment — 2026-10-19

Owner requested the result summary and pagination as one right-aligned area.
Canonical mk-table-foot now justifies its summary and mk-pages to the right;
wrapped page controls also align right on mobile. Shared summary translation:
“Hiển thị :from–:to / :total dòng” / “Showing :from–:to / :total rows”. Actual
paginator bounds are used, including 0–0 / 0. Font remains 14px. No query,
page-size, business or original UI Kit changes. Existing-Feature Change, initial/
final MEDIUM; no escalation. Scope: Shared CSS, category footer, VI/EN text and
this record. No new files; targeted tests/build/lint and browser checks at closure.

Grouping closure: browser confirms summary and controls right-aligned at 1440,
768 and 375px, 14px text and no document overflow; viewport reset. Category suite
21 PASS / 204 assertions, CSS checks 3 PASS, build, targeted Pint, docs lint and
diff check PASS. No temporary artifacts. Final verdict PASS WITH DOCUMENTED
RISKS; physical touch and exhaustive visual states remain unverified.

## Category list status switch and product count — 2026-10-19

Owner approved two list refinements on `/admin|teacher/course-categories`
("áp dụng UI KIT"): status uses the UI Kit `ux-row-switch` instead of plain
text, and a new "Số sản phẩm / Products" column. No new status visual was
invented; a short-lived pill variant was removed in favour of the UI Kit switch.

Each switch is a `role="switch"` submit button inside a POST form (CSRF) to the
existing `<prefix>.course-categories.toggle-status` route; aria-checked mirrors
status, aria-label uses new key `LF_course_category_action_toggle_status`.
Controller toggle logic, tenant scope and the success flash are unchanged; works
without JavaScript and redirects back with the current filters/page. Existing
behaviour noted, not changed: toggle/edit check tenant only, not teacher
ownership; teachers only see switches on categories they created.

Shared CSS adds only `mk-col-count`/`mk-count-cell` (right-aligned, tabular
numbers). The controller counts `core_course_products` per category with a
correlated subquery filtered by `products.customer_id` = current tenant, so
another tenant's rows never count.

Classification: Existing-Feature Change; Audit Level MEDIUM; no route, schema,
auth or business-rule change. Files: CourseCategoryController (count only),
category index Blade, shared CSS, VI/EN lf.php, CourseCategoryManagementTest.

## Category list live filter — 2026-10-19

Owner request: choosing a status filters at once; typing in the search box
filters as you type (Enter or the search button still work).

`initUiKitLiveFilter` in `resources/js/admin-ui-kit-controls.js` (opt-in via
`form[data-ui-live-filter]`) intercepts the GET form submit, fetches the same
URL and swaps only `[data-ui-live-region]` nodes (`table`, `foot`,
`clear-filters`) parsed with DOMParser; no HTML string sink. The form itself is
never replaced, so the search box keeps focus and caret. Typing waits 350 ms
after the last keystroke, never runs during IME composition (Vietnamese
Telex/VNI) and skips a query identical to the last one. The status combobox
calls `requestSubmit()` only when its value changes. URL updates with
`history.replaceState`; pagination resets to page 1. Only the latest request
may touch the page (sequence counter + AbortController). HTTP error, redirect
(e.g. expired session), missing region or network error loads the same URL
normally. Without JavaScript the form submits as before. Server, route, query
and tenant scope unchanged. CSS adds `ui-live-slot` (display: contents) and a
dimmed table while `aria-busy`; footer summary is `role="status"`.

Verification: tests/js/admin-ui-kit-live-filter.test.mjs 11 PASS (stale
response, late body, late failure, debounce, IME, fallbacks); mutation check
of 6 guards all killed. CourseCategoryManagementTest 22 PASS. Browser (static
rendered pages, 1440x800): typing "So" swapped to 1 row with focus and value kept,
clear-filters appeared; choosing "Không hoạt động" fetched `status=inactive`
without page reload. Not verified on the live authenticated session, real
Vietnamese IME, mobile or screen readers.

### Category list balance fixes — 2026-10-19

Owner screenshot showed a horizontal scrollbar under the empty state and two
"Xóa bộ lọc" buttons. Measured at 1440px: table 1143px vs scroll container
1142px, because the empty-state block (`100cqw - 36px`) ignored the 1px cell
border; it is now `100cqw - 37px` (scrollWidth equals clientWidth). The empty
state no longer repeats the clear-filters button when filters are active; the
toolbar one remains and the create button still shows for an empty tenant. The
magnifier shown in a focused combobox is the original UI Kit design, unchanged.
Verification: CourseCategoryManagementTest 22 PASS (new count assertion fails when
the duplicate is restored); browser check on a rendered empty-filter page.

## Media slot for category images — 2026-10-19

Owner asked for media upload like the image tile: data shows inside the tile, hover
View/Remove, replace by removing then choosing again. New shared component
`x-ui-media-slot` (+ `initUiKitMediaSlot`, UI Kit CSS `ui-media-tile*`, `ui-sr-only`),
applied to the category Thumbnail and Banner; the UI Kit branches of
`authoring-media-row`/`authoring-media-upload` (used only by categories) were removed,
the legacy branches are unchanged. Server contract unchanged: same file input names,
`remove_*_media` flags (hidden `0`/`1` instead of a checkbox), same validation and sync.
Behaviour rules and the not-yet-implemented multi-file case are in
[LF-Media.md §2.1](../platform/LF-Media.md).

Classification: Existing-Feature Change; Audit Level MEDIUM; no route, schema, tenant or
auth change. Files: ui-media-slot component, category form partial, authoring-media-row,
authoring-media-upload, admin-ui-kit-controls.js, admin-ui-kit.css, VI/EN lf.php (5 keys),
tests (Node media-slot suite, CourseProductCategoryAttachedMediaUiTest).

Verification: Node suite 14 media-slot tests (object URLs revoked, flag/pending state,
cancelled picker, reset, restored file, idempotent destroy; 10 guard mutations all
killed); UI Kit CSS tests PASS; PHP category tests PASS. Browser on rendered edit/create
pages: saved image fills the tile, hover shows eye/trash, Remove empties the tile and sets
the flag, a chosen file appears in the tile and opens the preview, FormData carries the
file and flags, mobile shows actions always without horizontal overflow. Not verified:
real file chooser, an actual save round-trip in the browser, screen readers, other kinds
(video/audio/document) which are not wired to any form yet.

## Category create/edit as one popup (3 columns at first, now 2) — 2026-10-19

Owner decision: category create and edit open in a popup UI KIT (3 columns) from the list;
there is **one** form, no separate create/edit pages and no no-JavaScript fallback. This
supersedes "Category create/edit adoption" above (page forms).

Server: `create`/`edit` return only the form fragment (`course-categories/dialog.blade.php`
including `partials/form.blade.php`) and answer 404 unless the request is XHR
(`X-Requested-With`). `store`/`update` answer JSON when `expectsJson()` (201 / 200
`{message}`; validation 422 `{errors}`); a non-JSON request keeps the previous redirect to the
list. Validation, tenant scope, ownership and media sync are unchanged. Field ids are
prefixed `category-form-*` because the list's status filter already uses `id="status"`.

Client: `resources/js/admin-ui-kit-dialog-form.js` (new, shared, opt-in via
`.lf-admin-ui[data-ui-dialog-form-scope]` and one empty `<dialog data-ui-dialog-form>`) loads
the fragment on `[data-ui-dialog-form-open][data-url]`, initialises selects and media slots,
submits with fetch (files included), marks per-field errors, closes on success, shows the
server message and fires `ui-dialog-form-saved`, which makes the live filter refetch the
list. Unsaved changes (compared to a snapshot taken after controls settle) are protected by
a nested confirm dialog for Cancel, ×, and Escape; Escape inside the confirm only closes the
confirm. While saving, the submit and cancel buttons are disabled and Escape is ignored. A
newer open or a close makes late responses no-ops. Long content scrolls inside
`ui-modal__body`; header and footer stay put. The static adapter
`admin-ui-kit-dialog.js` is not used here (it cannot load content). New shared CSS:
`ui-field-stack`.

Classification: Existing-Feature Change; Audit Level MEDIUM; no route, schema, tenant or auth
change. Files: CourseCategoryController, course-categories index/dialog/partials/form (create
and edit pages deleted), dialog-form JS, live filter listener, UI Kit CSS, vite config,
VI/EN lf.php (7 keys), tests.

Verification: Node suite 203 PASS (new: 14 dialog-form tests, mutation check of 11 guards, 1
survivor-equivalent pair documented as redundant guards); PHP category + media UI tests PASS
(fragment structure, ajax-only 404, JSON 422/201/200, index dialog contract). Browser, on
rendered pages with a stubbed fetch (no live server session): 3-column popup, parent
combobox list not clipped, slug auto-fill, 422 messages inline with focus, Escape asks and
Escape in the confirm keeps editing, discard closes, success disables buttons then closes
with flash, list refreshed, focus back on the opener, edit shows the saved image, 520px
viewport scrolls the body, 375px viewport is one column. Not verified: real server
round-trip (CSRF, file upload through the popup) in a browser, screen readers, second Escape
in Chrome without interaction (browser close-watcher may close without `cancel`), focus after
list refresh when the edited row's button is replaced.

### Category popup switched to 2 columns — 2026-10-19

Owner asked to go back from 3 to 2 columns, with Description no longer full width.
`data-columns="2"` (800px); order: Parent | Name, Slug | Status, Description | Featured,
Thumbnail | Banner. The temporary `ui-field-stack` CSS was removed. Behaviour, server contract
and the verification notes above are unchanged. Checked in a browser on the rendered
create popup at 1440px (two 366px columns); category PHP tests PASS.

### Category popup: hover hint and rebalanced layout — 2026-10-19

Owner asked for the "Định dạng… · Tối đa…" line to appear only when hovering the upload tile,
and for the popup layout to be rebalanced. The hint is now the slot content of
`x-ui-media-slot` (`.ui-media-slot__hint`, referenced by the file input's `aria-describedby`).
Where hover exists and the screen is wider than 520px it is a tooltip above the empty tile
(opacity, so it stays in the accessibility tree; shown on tile hover or keyboard focus, not
for a filled tile); on touch and narrow screens it stays a visible caption. The dialog form
keeps any existing `aria-describedby` when it marks and clears field errors.

Layout (2 columns): Parent | Name, Slug | Status, then left `ui-field-stack` (Description +
Featured switch) and right `ui-field-row` (Thumbnail and Banner tiles side by side). New shared
CSS: `ui-field-stack`, `ui-field-row`. Verification: PHP category and media UI tests PASS
(hint inside the slot and described-by assertion), Node UI Kit suites PASS; browser on rendered
pages: balanced rows, tooltip above each tile inside the dialog body without scrollbars.
Not checked on a touch device or with a screen reader.

### Category list edit icon — 2026-10-19

The row edit button uses the UI Kit reference icon exactly (lucide v0.468.0 `square-pen`, same
two paths as `docs/ui-demo/ui-kit-developer`, round caps/joins, `ui-icon` 16px, stroke 1.7
from Shared CSS) instead of the earlier hand-drawn pencil. Checked in a browser: 30x30 button,
primary colour; list test asserts the path.

### Category list result messages as a toast — 2026-10-19

Owner chose a toast over the green bar (which pushed the list down and never went away), with
the condition that it must not cover the account menu. The toast region is fixed at the
bottom-right (16px gutter on narrow screens), so the header is never covered. New shared
pieces: `ui-toast-region`, `ui-toast` (+`--danger`), `ui-toast__text/close`, token `--ui-success`,
and `showUiToast` / `hideUiToast` / `initUiKitToasts` in `admin-ui-kit-controls.js`: success
toast auto-hides after 4 s (`data-ui-toast-timeout`), a new message restarts the timer, a load
failure toast (timeout 0) stays until closed with ×; a server flash message
(`session('success')`, e.g. after toggling status) is shown as the same toast on load. This is a
new visual, not in the original UI Kit; it follows the Owner's approval in chat.
Verification: Node 4 toast tests; PHP test for the region and the flash; browser on a rendered
page: toast at the bottom-right corner (380x50 at 1036,826 in a 1440x900 viewport), visible at
2 s and hidden at 4 s. Not verified: touch, screen readers, several toasts at once.

### Toast restyled and moved to the top right — 2026-10-19

Owner: the success message should have a light green background with standard green text, and
sit at the top right of the form, below the top menu (not covering the account menu). The toast
region is now `top: 78px; right: 24px` (the `.admin-header` is 66px high; 16px gutter on narrow
screens). Success: background `#dcfce7`, border `#bbf7d0`, text `#166534` (tokens `--ui-success`,
`--ui-success-soft`, `--ui-success-border`); danger toast uses `--ui-danger-soft` with the
existing invalid/danger colours. Supersedes the bottom-right position above. Checked in a
browser: toast box 1036..1416 x 78..128 in a 1440px viewport, header bottom at 66, computed
colours as above.

### Required fields reported inline — 2026-10-19

The browser's own bubble ("Please fill out this field.", in the browser language) is replaced by an inline
message under the field. The dialog form has `novalidate`; on submit `admin-ui-kit-dialog-form.js` checks every
`[required]` control, reports all empty ones at once with the same red border and `ui-field__error` text as server
errors ("Vui lòng nhập :field." / "Vui lòng chọn :field.", EN equivalents from `lf.php`, `:field` is the label
without `*`, lower-cased), focuses the first one and sends nothing. A field's message disappears as soon as it has a
non-blank value (typing, or choosing in a select). Messages are linked with `aria-invalid`/`aria-describedby`
(an existing hint description is kept). The server still validates and answers 422 with the same display.
Verification: Node dialog-form tests 18 PASS (6 mutations killed); PHP asserts `novalidate`, `required` and the
message attributes; browser on a rendered popup: empty name -> "Vui lòng nhập tên danh mục.", no request, focus in
the field, message cleared on typing. Not verified: screen reader announcement, selects whose empty option is
selectable (only text inputs and the status select are required today).

### Category delete — 2026-10-19

Owner: a category with no attached product may be deleted. Because `core_course_templates.category_id`,
`core_course_products.category_id` and `core_course_categories.parent_id` are RESTRICT foreign keys (and the
database rule already forbids deleting a category used by a template), deletion is allowed only when all three are
empty; otherwise the server answers 409 with the reason and count. `DELETE /course-categories/{id}`
(`course-categories.destroy`, admin and teacher): tenant scoped, teacher only for categories they created, row
locked and re-checked inside a transaction, image usages detached first, then the row is deleted; a late FK
violation is reported as "in use". JSON for XHR (200 / 409), redirect with flash otherwise.

List UI: a trash button (lucide `trash-2`, `ux-row-delete`) beside edit; disabled with a tooltip giving the reason when
the counts (`product_count`, `template_count`, `child_count`, computed per row in the index query) are not zero.
Clicking asks through the shared `window.LFConfirm` (danger tone, Cancel focused), then
`admin-ui-kit-row-actions.js` sends the request; success shows the toast and refetches the list, a refusal (409, or a
422 with its first error, e.g. "Nhắc lại được sau …") shows the reason in the error toast. Verification: PHP delete tests (empty delete + usage detach, blocked by product/template/
child with counts, tenant isolation, teacher ownership, guest 401, non-JSON redirect, index button states); Node 5 row
action tests (6 mutations killed). Not verified: the race-condition path (FK violation after the check) and a real
browser delete against a live server.

### Featured category marker — 2026-10-19

Owner chose a star instead of the grey caption text "Danh mục nổi bật" beside the name. The name cell is now
`mk-name-line` (name in `mk-name-text`, ellipsised when too long) followed, only for featured categories, by
`mk-featured`: a 14px filled lucide `star` in `--ui-featured` (#e0a100), `title`/`data-tooltip` with the existing
label, and a `ui-sr-only` copy of that label for screen readers (the icon is `aria-hidden`). Non-featured rows show
nothing. New visual, not in the original UI Kit, adopted on the Owner's choice. Checked in a browser: star 14px,
colour rgb(224,161,0), long names keep the star on the same line; PHP test asserts the markup and that the plain
caption is gone. Not verified: touch (tooltip needs hover) and the amber colour's contrast on the striped row.

## Course template list adoption — 2026-10-19

Owner asked to apply the Product Category approach to `/admin|teacher/course-templates`, list page first
(create/edit popup and delete come later). `course-templates/index.blade.php` now uses the UI Kit list: filters
(keyword + status combobox built from a native `select[data-ui-kit-select]`) apply as you type/choose through
`data-ui-live-filter`; result messages (`session('success')`) are a toast; table, footer and pagination use the UI Kit
markup. Status stays read-only text (four lifecycle values, so no switch); "Quản lý" is an edit-icon link to the
existing edit page. Controller, query, teacher scope and routes are unchanged.

Shared pieces extracted from the category list: `x-ui-list-toasts` and `x-ui-list-foot` (category list now uses
them too), live filter reacts to `change` on selects, CSS `mk-col-secondary`. Tests: template list and layout
tests updated to the new markup (the template list is no longer part of the legacy `admin-table` contract lists);
Node live-filter test for select changes. Browser (rendered page, stubbed fetch): combobox lists the 4 statuses,
choosing "Bản nháp" fetched `?status=draft`, typing fetched `?keyword=TOPIK&status=draft` with the search box
keeping focus, toast top-right. Not verified: teacher view in a browser, real server round-trip.

### Course template delete and lifecycle status pills — 2026-10-19

Delete (Owner: confirm first, only when nothing is attached): `destroy` already existed (no UI); it now answers JSON
for XHR (200 / 409) and keeps the redirect otherwise. A template can be deleted only when it has no sections,
lessons, activities, published versions, assigned teachers, products using it (`core_course_product_items`) and no
learning mappings (RESTRICT foreign keys plus the old rule). The row is locked and re-checked in a transaction, intro
image/video/document usages are detached first, and a late FK violation is reported as "in use". Access is unchanged
(`findTemplate`: admin, or the teacher who created / is assigned; others get 404). The list computes the first
blocking reason per row with one grouped query per table for the page's ids and disables the trash button with that
reason as the tooltip; clicking an enabled one asks through `window.LFConfirm`, then `admin-ui-kit-row-actions.js`
sends the request (same module as the category list).

Status column: templates have four lifecycle values, so (unlike the category on/off switch) they are shown as
read-only pills: `ui-status--draft` blue, `--active` green, `--inactive` amber, `--archived` grey (tokens
`--ui-warning`, `--ui-warning-soft` added). Changed on the Owner's suggestion; colours can be tuned in the CSS.
Verification: PHP tests (JSON delete, 409 for sections/teachers/products with counts, tenant and teacher scope,
non-JSON redirect with error, list button states, pill classes); browser on a rendered list: pill colours as above,
blocked row disabled with "Không thể xoá: Template còn 1 phần học.", confirm dialog (Cancel focused), DELETE request
and toast. Not verified: lessons/activities/versions/mapping blockers have no dedicated test (same code path as the
tested ones), the media detach and race paths, a real server delete.

Status pill refinement (Owner, 2026-10-19): no leading dot and regular weight (400) text; the colours per status are
unchanged.

### Duplicate status filter on the template list — 2026-10-19

Owner saw the status filter twice. Cause (reproduced in a browser): the same JS module was evaluated twice, because
Vite's dev server serves an HMR-updated module as `admin-ui-kit-controls.js?t=...` for importers while the page's own
tag loads the plain URL, so each copy built a combobox from the same `select[data-ui-kit-select]`. The old guard was a
module-level `WeakMap`, which each copy has separately. The guard now lives on the element
(`claimOnce`/`releaseClaim`, `data-ui-kit-ready-*`) for the select adapter, live filter, media slot, toasts, dialog
form and row actions, so a second copy skips an element that is already set up. Production builds ship one copy and
were not affected. Verification: Node tests for the guard; browser: the resource list showed both copies, only one
combobox is rendered.

### Course template create / edit-information popup — 2026-10-19

Owner asked for the category approach on the template list: Create and Edit open in a popup (2 columns).
Scope and what stays:
- **Create**: popup only. `GET course-templates/create` now returns the form fragment (`course-templates/dialog.blade.php`
  + `partials/dialog-fields.blade.php`) for XHR and 404 otherwise; the create page view was deleted. `store` answers JSON
  `{message, redirect}` (201) where `redirect` is the workspace page, so after creating the dialog continues there exactly
  like before (the created guidance is flashed for that page); validation answers 422.
- **Edit information**: new route `course-templates.form` (`GET /course-templates/{id}/form`, XHR only, same access rules as
  `edit`) renders the same fragment; `update` answers JSON `{message}` and the list refetches. The list row now has three
  actions: Edit information (popup), Manage (link to the workspace page, 6 tabs) and Delete.
- **Not changed**: the workspace page `course-templates/{id}/edit` (Structure, Teachers, Learning framework, Publish, History)
  and its Information tab still use the legacy `partials/form.blade.php`; teachers and learning frameworks are separate tabs,
  not part of this form. So the field list exists in two partials until the Information tab is moved to the popup (follow-up).

Popup content: title; category | publisher; status | difficulty; minutes per lesson | lesson count; short description |
description; then three media fields in a row: image tile, video (source select upload/embed; upload tile or URL input) and
document tile. Required fields come from `requiredFields()`; empty ones are reported inline. An archived template opens
read-only (fieldset disabled, save disabled). Field ids are prefixed `template-form-*`.
Shared pieces extended: `x-ui-dialog-discard` (nested "discard changes?" dialog), media slot carries `mime` and passes
`mimeType` in the preview event (non-image/video/embed kinds open in a new tab), the dialog form follows a `redirect` in the
JSON answer, and the required-message lookup finds the label of a select turned into a combobox.
Verification: PHP template tests (fragments, JSON create/update, ajax-only, scope, list triggers; 469 template-related tests
pass); Node 222 tests; browser on rendered pages with a stubbed fetch: popup layout, video source toggle (upload tile / URL),
inline required messages in Vietnamese, 422 mapping, redirect after create, edit popup with saved values and image preview.
Not verified: a real upload of video/document through the popup (large files, no progress indicator), the embed-video saved
state in a browser, teacher view, a real server round-trip.

### Template workspace: Information tab uses the same popup — 2026-10-19

Owner asked to leave one form only. The Information tab of `course-templates/{id}/edit` is now a summary (12 read-only
fields, status pill, archive action for an inactive template) with an "Edit information" button (read-only archived
templates: "View information") that opens the same dialog. The legacy `partials/form.blade.php` was deleted, so the field
list exists once (`partials/dialog-fields.blade.php`).

Details: the button loads `course-templates/{id}/form?context=workspace`; the fragment's form posts to
`update?context=workspace`, and in that case the JSON answer carries `redirect` to `?tab=information` plus a flashed success
message, so the page reloads with the new summary. Readiness links keep their URLs (`?tab=information#<field>`): the page
opens the dialog when the URL has a hash and the marked button is visible (`data-ui-dialog-form-hash-open`), and the dialog
puts the cursor in `#<field>` (tries the id prefix `data-field-id-prefix="template-form-"`, then the combobox of a select, then
the bare id), so links such as `#difficulty_level`, `#status`, `#intro_video_source` still land on the right field. The
workspace page loads the UI Kit CSS/JS (rules are scoped to `.lf-admin-ui`, wrapped around the Information panel only).
Verification: PHP tests (template summary, workspace save + redirect, readiness fragments all have a focusable field in the
dialog; 12 older tests rewritten from the edit page to the fragment; template-related suite passes), Node dialog-form tests
24 (7 mutations killed for focus/auto-open), browser on a rendered page: summary card, `#difficulty_level` opens the dialog
with the combobox focused, save posts to the workspace context and follows the redirect. Not verified: the guidance flash
after create on the real workspace, teacher view, a real server round-trip.

### Template popup layout adjusted — 2026-10-19

Owner: short and detailed description each take the full width (2 columns); the three uploads (image, video, document) share
one row; the embedded video is the last row. Layout now: title; category | publisher; status | difficulty; minutes | lesson
count; short description (full); description (full); uploads row (image | video tile | document); last row: video source
select | embed URL (shown only when the source is "embed"). The video tile appears in the uploads row only when the source is
"upload". Ids and names are unchanged, so readiness links (`#intro_video_source`, `#intro_image_file`, ...) still focus the
right field. New key `LF_course_template_embed_url_label`. Checked in a browser: embed state (select + URL in the last row,
image and document tiles in one row) and upload state (three tiles in one row).

### Template popup: media first, embedded video hidden, size policy; discard confirmation — 2026-10-19

Owner decisions on the template popup: (1) the embedded-video option is hidden for now: only image, video upload and
document remain; a template that already has an embed keeps it untouched (hidden `intro_video_source=embed` and URL are
sent) until a video file is chosen, which switches the source to `upload`; discarding the chosen file restores the saved
source (the media slot now fires a `change` event on discard so the form can follow); readiness links to
`#intro_video_source` focus the video tile through `data-ui-focus-alias`. (2) The three uploads form one row **above** the
descriptions. (3) Upload size policy, app-wide: a video up to **1 GB**, any other media up to **500 MB**
(`UploadLimit::MAX_VIDEO_KILOBYTES` / `MAX_OTHER_KILOBYTES`; `media.max_upload_kilobytes` and
`media.video_max_upload_kilobytes` can only lower them; PHP's `upload_max_filesize` / `post_max_size` still apply). Used by
template, product, activity video and media-library validation and by the upload hints. The local `.env` has
`MEDIA_MAX_UPLOAD_KILOBYTES=1048576`, which the policy cap now overrides to 500 MB for non-video media.

Discard confirmation: the nested custom dialog was removed. Closing a dialog form with unsaved changes (Cancel, ×, Escape)
now asks through the shared `window.LFConfirm` (danger tone, warning icon, Cancel focused; standard §26): title "Bỏ thay đổi
chưa lưu?", text "Bạn có thay đổi chưa lưu. Nếu đóng bây giờ, các thay đổi này sẽ bị mất.", action "Bỏ thay đổi". Applies to the
category and template popups. Verification: Node 228 tests (confirm flow, 5 mutations killed), PHP limits tests, browser
check of the layout, the hints (500 MB / 1 GB / 500 MB) and the confirmation. Not verified: a real 1 GB upload.

Change confirmation (2026-12-22): a field whose change clears other data carries `data-ui-confirm-change` (the message),
`data-ui-confirm-initial` (the saved value), `data-ui-confirm-title` and `data-ui-confirm-label`. On save, a value other than
the initial one asks through `window.LFConfirm` first; Cancel keeps the form open and sends nothing. Used by Hình thức học (`course_type`).

### Template popup: embedded video as a tile — 2026-10-20

Owner asked for the embedded video to look like the media tiles. The popup row is now: image | video (upload) | **embed video** |
document. `x-ui-embed-slot` + `initUiKitEmbedSlot` (`admin-ui-kit-controls.js`) reuse the media-tile look: empty = "+ Nhúng";
a click opens a small link editor under the tile (Enter or "Xác nhận" confirms, Esc / "Hủy" / an outside click cancel without
closing the dialog); a valid link fills the tile itself (YouTube thumbnail, the video icon for Vimeo) with View (embed preview) and
Remove on hover. `parseEmbedLink` mirrors `TrustedVideoUrlService` (HTTPS; YouTube incl. youtu.be/shorts/embed; Vimeo) so the
tile answers at once with "Chỉ hỗ trợ liên kết HTTPS của YouTube hoặc Vimeo."; the server stays the authority (422 on
`intro_video_embed_url` is shown on the tile through `data-ui-error-for`). The committed (normalised) link is the hidden
`intro_video_embed_url`.

Inside a `data-ui-error-for` holder, `data-ui-error-focus` marks the boxes an error is about: the dialog puts the cursor in the
first empty one (else the first) instead of the holder's first control, and `data-ui-error-slot` places the message (e.g. under
the caption of the answers of the Kiểm tra question form, 2026-12-03). A holder without them behaves as before.

The inline "required" message names the field by its label text without the ⓘ help (`.lf-info-tip`: its "i" button and bubble
text) and the `*` mark, so a label with an info tip reads "Vui lòng nhập thời gian làm bài (phút)." (2026-12-03).

The info tip bubble (`<x-info-tip>`) sits below its button, or above when there is no room below. With room on
neither side (a low window), it takes the roomier side, caps its height to the popup and scrolls inside, so it is
never cut off. `.lf-info-tip--wide` (440px) is for a tip that explains every choice of a field, such as Hiện kết quả
of the quiz form, so it stays short (rà Kiểm tra 2026-12-09). Each line of the tip's text is a paragraph
(`.lf-info-tip__para`, 6px apart), from `text` on the server and from `expr` in the browser alike. A line opening with
`• ` is an item with a hanging bullet; a tab in it ends the item's name, shown bold ("• Cố định\tChặng có…"). Tips that
list every choice build their text this way: Hiện kết quả, Cách chọn đề, Cách tính điểm (rà Kiểm tra 2026-12-09).

Business rule kept: one intro video, an uploaded file **or** an embedded link. The hidden `intro_video_source` follows the last
action (`embed` when a link is set, `upload` when a file is chosen or a saved upload remains, else empty); entering a link empties
the video tile (a saved file is marked for removal, a chosen one discarded via `ui-media-clear`) and choosing a file empties the
embed tile (`ui-embed-clear`). A saved embed shows the server-decided thumbnail/preview (nothing to preview when readiness blocks
it). Verification: PHP (empty/saved/Vimeo tiles, source switching embed -> invalid -> upload -> none on the server), Node 241 tests
(embed tile 12 + link parser, 7 mutations killed), browser on rendered pages (editor, invalid link, Enter does not submit, Esc keeps
the dialog, thumbnail, both exclusion directions, saved embed preview) and on the real local app after logging in with the test
account (create popup with 4 tiles and the 500 MB / 1 GB hints, edit popup of a real template with a saved embed). Not verified:
saving a real template (no data was written), a real 1 GB upload.


## Shared page heading with primary action — 2026-10-20

Format for every UI Kit list page: title on the left, the single primary action (create) on the right, 16px between heading and
content, `h1` kept. The page fills `@section('page_actions')`; `layouts/backend.blade.php` then renders
`.page-heading.page-heading--with-actions` with `.page-heading__actions` (also `lf-admin-ui lf-admin-ui--list`, so UI Kit buttons
work there). Pages without the section keep the old heading.

Popup from the heading: the button carries `data-ui-dialog-form-open data-ui-dialog-form-for="<scope id>"`; the scope root has that
`id` plus `data-ui-dialog-form-scope`. `admin-ui-kit-dialog-form.js` opens triggers outside the scope only when the attribute equals
`scope.id` and the trigger is not inside the scope. The create button is not repeated in the filter form; the empty-state create
button stays in the table. Applied to course categories and course templates (tests: `BackendLayoutNavigationTest`,
`admin-ui-kit-dialog-form.test.mjs`). New list pages follow this format.

Button label: short verb + noun on the heading and the empty state (`LF_course_category_common_create_short` = "Tạo danh mục", `LF_course_template_common_create_short` = "Tạo template"). The long key stays as the popup title.

Secondary actions (export, import): the standard fixes only where they go; a page opts in when it really needs them. They sit in `.page-heading__actions` before the create button, which stays last on the right and is the only primary-coloured one. Secondary buttons use `ui-button--outline` with a short label such as "Xuất Excel", and move into a "…" menu once there are three or more actions. Export is not part of the default: before the first export page, decide filter scope (current filter or all), row limit, permission (teachers only their own data), columns, audit logging and tenant isolation (`customer_id`).

## Instant tooltip on row action icons — 2026-10-20

`.ux-row-edit` and `.ux-row-delete` with `data-tooltip` show a dark hint (same look as the upload-tile hint) at once on hover or keyboard focus, anchored to the icon's right edge so the scrolling table never clips it; only where hover exists. The native `title` is not used on these icons (it appears after a delay and would double the hint); the accessible name stays in `aria-label`. A disabled delete shows its blocker text the same way. Verification: related PHP tests, CSS token test, real app (hover on the edit icon).

## Media preview dialog — 2026-10-20

`x-media-preview-modal ui-kit` renders `dialog[data-preview]`: 760px wide, media centred in the body, video and embedded video at 16:9 (full width, at most 70% of the viewport height), images by their own size with the same height cap. Before this the embedded player kept the browser default 300x150 box in a wide empty dialog. Verified on the real app (embed preview of a saved template: dialog 697px, player fills the width); the YouTube content itself did not load inside the in-app browser pane, so playback was not verified.

## Template information tab redesign — 2026-10-20

`/admin/course-templates/{id}/edit?tab=information` follows the Owner demo `lf-template-information.html`: underline tabs (`.course-template-tabs`, wrapping, in `admin-pages.css`, shared by every template tab), one panel with head (title + "Sửa thông tin"), then three untitled groups in the same order as the edit form (`.ui-summary-group` with `data-summary-group` = `general`, `media`, `content`: general information with the status last, introduction resources, introduction content last) separated by a hairline. The group headings were removed at the Owner's request (2026-10-28); the field labels already name each value. Name, short and long description span the full width; the three resources use the edit form's 112px `.ui-media-tile` (Owner request 2026-10-28), read-only: the image or the YouTube thumbnail (`object-fit: contain`), otherwise the file-type icon; View appears on hover and opens the preview, the file name is the tooltip and alt text; an empty resource is a dashed tile with `—` (`.ui-media-tile__empty--readonly`), no Upload or Add, since editing happens in the "Sửa thông tin" popup. `data-summary-field` ids and the edit popup (`data-ui-dialog-form-hash-open`) are unchanged. Also fixed: the summary items carried two `class` attributes, so the "wide" class never applied.

Resources can be viewed on the information tab: a tile with a file is a button (name plus View icon, hover and focus states) that opens the shared preview dialog (`dialog[data-preview]`): image and uploaded video inside the dialog, embedded video through the server-decided embed URL; a document opens in a new tab. A tile with nothing (or an embed the server will not preview) stays a plain tile. Verified on the real app for the image and the embedded video; not verified: an uploaded video and a document (the sample template has neither).

## Template content tab redesign — 2026-10-20

`/admin/course-templates/{id}/edit?tab=structure` (and the teacher variant) follows the Owner demo `lf-template-content.html`: one white surface (`course-template-section-card` plus `lf-admin-ui lf-admin-ui--list ui-structure`) with title and help, a segmented switch (direct lessons / by section), a toolbar band with "N bài học · M hoạt động" and the primary "+ Thêm bài học", numbered lesson cards, an activity bar ("Hoạt động (N)" folds the list, "+ Thêm hoạt động" on the right) and activity rows with type icon, the processing status as a pill and icon-only View/Edit/Delete.

Rules: markup keeps the legacy class names, ids and texts (tests and the read-only version pages share them); the new look is CSS scoped to `.lf-admin-ui.ui-structure`, so version pages are untouched. Icon actions are `.ui-row-action` with `aria-label`, a visually hidden text (`ui-sr-only`) and the instant `data-tooltip`; delete still opens the existing confirm modal and posts the same form. The "by section" panel gets the same surface, toolbar and lesson cards, while the section headers themselves are still the legacy look. Verified on the real app (desktop, 400px wide, fold toggle, delete confirm opens, by-section panel); not verified: lessons inside real sections, an audio activity's transcription form, the teacher area.

Revision (demo `lf-template-content (1).html`, same day): lessons are no longer boxed cards; each lesson is a group separated from the next by a horizontal line (`--ui-border`), 22px vertical padding, and the activity bar and rows are indented 42px so they align with the lesson title (no indent under 640px). The activity bar is a rounded band without a top border; activity rows have a hairline between them and none above the first. Icons: row actions use Lucide `eye`, `pencil` and `trash-2` (added `pencil` and `trash-2` to `backend-icon`, and `file-text` now has the three text lines); activity type icons are `file-video` (video), `square-play` (embedded), `audio`, `file-text` (document and default), `clipboard-check` (quiz), `video` camera (live class); the version page uses the same mapping. Verified on the real app (template 3: live class, documents, quiz) at desktop width; mobile was verified for the previous card layout, not re-checked for this one.

Redesign (Owner design `docs/ui-demo/noi-dung-template.html`, both modes: direct lessons and sections, 2026-10-29; replaces the two revisions above): the tab is a two-column grid. Main column: a toolbar (title "Danh sách bài học" / "Cấu trúc phần học" with counts, a client-side search, a fold-all button and the primary add button), then boxed lesson cards (number, title, one-line description that unclamps when open, meta "N hoạt động · learning phases", Edit/Delete, a chevron) whose activity panel folds; or the section tree (outline numbers 1 / 1.1 / 1.1.1, counts "N phần con · N bài học", a guide line per branch, nested lesson cards, an empty card for a section that takes no lessons and has no children). A dashed row at the end adds a lesson / a top-level section, and "+ Thêm hoạt động" is a dashed row under each activity list. Side column: the structure switch (radio cards; the header, tabs and help are placed there by grid, the markup shared with the version page is unchanged), a table of contents in the section mode (click reveals and scrolls to the section), and an overview (sections, lessons, activities, count by activity type).

Behaviour: lesson folds and section folds remember their state per tenant/template in `localStorage` (`courseTemplateLessonCollapse`, first lesson of each list open by default; a save redirect to an anchor inside a fold opens it). Search and fold-all are `courseTemplateContentTools()` per panel; the root is `courseTemplateStructure()`. Activity rows: coloured type tile, type and estimated minutes, the processing status as a pill (its explanation is visible only for failed/absent/disabled states, otherwise screen-reader text), actions always visible (see the balance pass below). Business logic, routes, payloads and permissions are unchanged. Differences from the design: the section "+ Thêm" menu stays the existing "+ Thêm phần học con" button ("Thêm bài học" stays in the section body), and activities keep the phase tabs (styled as the design's group labels) because one activity can belong to several phases. The empty `span.admin-chevron` of the section toggle (it drew nothing) is now the `chevron-down` icon. Verified on the real app at desktop width (direct lessons, section tree, search, fold-all, table of contents); not verified: mobile/tablet widths, EN, the teacher area.

Content order (2026-11-04): a list with two or more rows has a drag handle per row (`@alpinejs/sort`, within one group only): the direct lessons, one Section's lessons, the activities of one lesson, or the sections under one parent (a section carries its branch). The handle also moves the row with the up/down arrow keys, which is the way across pages of the direct list and which passes over activities hidden by a phase tab; it is hidden while searching. The whole group is saved after each move (`resources/js/course-template-order.js`, `PATCH .../reorder`); a refused or failed save puts the rows back and shows the reason. A row released more than 12px outside its own list, on any side, goes back to where the drag began and says it can only move within its group; nothing is saved. A drag called off over the list (Esc, or a touch the system took back) goes back the same way without a message; Esc in the 12px gap around the list is not told apart from a release there and saves. The hint on the handle is hidden from the press to the drop. Moved sections renumber the outline and the table of contents in place. The lesson, activity and section dialogs have no order field: a new row goes last, an edit keeps the position, and a section given a new parent goes last there.

Handles hidden by default (Owner, 2026-12-29): the handles, and the locks that replace them in a class, show only after the user turns them on. The toolbar of a panel with something to move (`App\Support\CourseContentOrdering`) has a "Sắp xếp" button; it opens a popup that says what reordering does and how (`course-template-sections/partials/order-guide.blade.php`, one text for the Template and one for a class), and "Bật sắp xếp" shows the handles. The button then reads "Xong" and hides them. Nothing is remembered between visits; only the reload that follows a saved move in a class keeps them on (`courseTemplateOrderMode()`). With this button the title takes its own line at 1025–1400px and 641–900px.

Balance pass (Owner request, same day): one chevron for sections and lessons, a `ui-row-action` (30×30, Lucide `chevron-down` 16px) placed last in the row, pointing down when folded and up when open (`aria-expanded` on sections, `.is-expanded` on lessons); section headers and lesson cards share a 12px right inset and a 2px gap before the chevron, so delete and chevron sit in the same columns at every depth. Every add action shows the `plus` icon (16px) instead of a typed "+" (the five labels `LF_course_template_{section_common_add_action,section_common_add_child_action,lesson_common_add_action,lesson_common_attach_action,activity_common_add_action}` lost their "+ " in vi and en). "Thêm phần học con" and the section's "Thêm bài học" are muted text actions that turn primary on hover. The section's lesson action was "Gắn bài học" (`LF_course_template_lesson_common_attach_action`); it opens the same create form as the direct-lesson "Thêm bài học" (there is no picker for an existing lesson, unlike the design's "Chọn bài học có sẵn hoặc tạo mới"), so it now reads "Thêm bài học" / "Add Lesson". Activity actions are always visible, and the activity list no longer clips its overflow (it cut the action tooltips); the row hover fill is a `::before` layer rounded to the list inner radius (9px) on its outer corners only, so the first and last visible rows keep the list corners. Rows are filtered by phase (`x-show` writes `display: none`), so "first/last" means visible: a row draws the hairline and squares its top only when a visible row comes before it (`:not([style*="display: none"]) ~`), and squares its bottom only when one follows (`:has(~ …)`); the old `:first-child` rule left a double line on top when the first row was hidden (template 3, "Trước buổi học"). Verified on template 3 (3 rows in one phase; 3 rows split 1 + 2 across two phases). Outline numbers in the tree use radius 6px; the top level is a 28×28 square. The table of contents takes the last (stretching) grid row and is sticky (`top: 84px`, scrolls inside when taller than the viewport), so the overview now sits above it; under 1024px it is static. Under 640px the number, title and chevron share the first line and the actions wrap right-aligned below (overrides the legacy column layout of `.course-template-lesson-summary`, `.course-template-lesson-toolbar` and `.course-template-activity-toolbar` from `admin-pages.css`). Verified on the real app at 1440px and 400px (section tree, fold, sticky table of contents); not verified: EN, the teacher area.

## Lesson create/edit/delete as a UI Kit popup — 2026-10-20

First step of moving the Content tab screens (lessons, then sections, then activities) to popups. The lesson form (direct lessons and lessons inside a section, admin and teacher) is now the `course-template-lessons/dialog.blade.php` fragment, fetched by `[data-ui-dialog-form-open]` buttons in the structure tab: the toolbar "+ Thêm bài học", "+ Gắn bài học" in a section, the empty state and the pencil icon of each lesson. The old create/edit pages and `partials/form.blade.php` are gone; the GET create/edit routes answer only XHR (404 otherwise).

Contract: store/update answer JSON (`201`/`200`, `422` with `errors` shown on the fields, `redirect` to `?tab=structure#…`) and flash `success`; the dialog follows `redirect` through the shared `followRedirect()` (it reloads when the target is the open page, because only a #hash change would not), and the reloaded tab shows the flash as a toast (the legacy green alert is hidden on the information and structure tabs). Delete is `[data-ui-row-delete]` with the shared confirm dialog; `row-actions` now also follows a `redirect` in the answer. A lesson that still has activities, or that another lesson unlocks after, has its delete button disabled with the reason (and the server answers `409` with the same reason). Conditional unlock fields (selected lessons, match rule, date) are Alpine inside the fragment; the select adapter's `change` drives them; the prerequisite checkbox list reports its error through `data-ui-error-for="prerequisite_lesson_ids"`.

Verification: lesson feature tests (28, incl. JSON create/update/delete for admin and teacher, 409 reasons, disabled buttons, fragment-only routes), Node tests (row-actions redirect), real app (create popup opens with location, required message, discard confirmation, unlock-rule fields appear, edit popup is prefilled). Not verified: saving or deleting a real lesson (no data written), the teacher area in the browser.

## Section create/edit/delete as a UI Kit popup — 2026-10-20

Second step of the Content tab (after lessons). The section form (title, description, parent section, allows lessons, display order) is the `course-template-sections/dialog.blade.php` fragment, opened from the "+ Thêm phần học" buttons (toolbar and empty state), the "+ Thêm phần học con" button of a section (the URL carries `?parent_section_id=`, validated against the template's sections and pre-selected) and the pencil icon of each section header. It reuses the one `dialog[data-ui-dialog-form]` of the structure tab (a scope holds a single dialog; two nested scopes would both react to a click), so the dialog title id is the neutral `structure-dialog-title` and the messages are shared with lessons. The old create/edit pages and `partials/form.blade.php` are gone; GET create/edit answer only XHR.

Same contract as lessons: JSON `201`/`200`/`422`, `redirect` to `?tab=structure#course-template-sections` with the flashed toast, delete through `[data-ui-row-delete]` and the shared confirm. A section with sub-sections or lessons has its delete button disabled with the reason (and the server answers `409` with it). The display order of a new section is read-only and follows the chosen parent (Alpine inside the fragment, driven by the select adapter's `change`).

Verification: section feature tests (19: JSON for admin and teacher, 422 on the title, 409 reasons, disabled buttons, fragment-only routes, parent prefill), real app (create popup, required message). Not verified in the browser: editing or deleting an existing section and the child-section flow (the sample template has no sections), saving real data.

## Upload progress in dialog forms, and the 1.5 GB video limit — 2026-10-20

`admin-ui-kit-dialog-form.js` sends the save by XHR instead of fetch whenever a file input holds a file, so the upload reports progress: `<x-ui-upload-progress />` (placed between `.ui-modal__body` and `.ui-modal__footer`) shows a bar (`role="progressbar"`), the percentage (at 100% the text becomes "Đang xử lý…" while the server works), and a "Hủy tải lên" button that aborts the request, hides the bar, keeps the form and what was typed, and says so in the footer feedback (not an error). While uploading, Save, Cancel, the × button and Escape are disabled (as for any save in flight) and the browser warns before leaving the page; the warning is removed before the server's redirect is followed. Without a file the save still uses fetch. Applied to the Template popup. Tests: 4 Node tests (XHR used, progress, locked close, cancel, 422, network error, no file → fetch).

Video limit: the policy for a video upload is now 1.5 GB (`UploadLimit::MAX_VIDEO_KILOBYTES = 1572864`, `MEDIA_VIDEO_MAX_UPLOAD_KILOBYTES`); every other media stays at 500 MB. It applies to every video field that uses `effectiveVideoKilobytes()` (template intro video, product intro video, activity video) and to videos in the media library. PHP's `upload_max_filesize` / `post_max_size` still lower the effective value (the hints show the effective one), so they must be raised to at least 1536M / 1600M. Speech-to-text keeps its own source limit (`MEDIA_STT_MAX_VIDEO_SOURCE_BYTES`, 1 GiB): a larger video uploads but cannot be transcribed.


## Activity create/edit as a UI Kit popup — 2026-10-20

Third step of the Content tab (lessons, sections, activities). The activity form (direct and in-section lessons, admin and teacher) is the `course-template-activities/dialog.blade.php` fragment opened from "+ Thêm hoạt động" and the pencil icon of each activity; it reuses the structure tab's single dialog (title id `structure-dialog-title`). The old create/edit pages, `partials/form.blade.php` and `partials/current-media.blade.php` are gone; GET create/edit answer only XHR. The show page and the legacy delete modal are unchanged (next step).

Layout: three titled groups inside the 2-column grid (`.ui-modal__section-title`): information (name, description, type, estimated minutes, then the block of the chosen type), learning phases, completion and access. Type blocks are Alpine `x-show`: video (media slot + transcription option), linked video, audio (slot + transcription), document (slot + PDF structure extraction), quiz id, live-class URL, plus the content-language checkboxes when a document or a transcription needs them. The long processing/limit explanations moved into a `<details>` ("Chi tiết điều kiện xử lý"); the upload hints now show the effective limits (video 1.5 GB, other media 500 MB) instead of the old fixed "1 GB".

Media: the three legacy upload tiles became `ui-media-slot`s (`activity_video_file`, `activity_audio_file`, `activity_document_file`); only the slot of the saved type shows the saved file and renders `remove_activity_media`; View opens the shared preview dialog (video/audio in a nested dialog, documents in a new tab). The browser still reads the duration of a chosen video/audio file; a wrong file type is discarded from the tile with an inline message. The save goes by XHR with the upload progress bar when a file is chosen.

Completion rules depend on the type: the six options are rendered once and `syncCompletionOptions()` enables the allowed ones (audio relabels "Nghe nội dung"/"Phần trăm đã nghe") and refreshes the select adapter, which re-reads its options each time it opens. Contract: JSON `201`/`200`/`422`, `redirect` to the lesson's activity panel, flashed `success` plus at most one `info`/`warning` about queued transcription/extraction (shown above the tabs after the reload).

Verification: activity feature tests (26, incl. JSON for admin and teacher, 422, the queued-transcription notice, fragment-only routes) and media integration tests (45) rewritten for the fragment; real app: create popup (groups, type switching, completion rules per type, wrong-type video discarded with message, valid file accepted), edit popup of a saved document (PDF tile, saved file/remove flag, locales, closing unchanged does not ask). Not verified in the browser: saving a real activity or uploading a large file, the audio transcription flow, the teacher area.

## Activity view and delete in the Content tab — 2026-10-20

Step 3 of the Content tab. The read-only "Xem" of an activity (the cases that used to open the `show` page: details only, no media file or external link) is now a popup: `course-template-activities/view-dialog.blade.php`, the same single dialog of the structure tab, with Close and Edit (Edit opens the edit form in place of the details). The `show` route answers only XHR; `show.blade.php` is gone. Media and external-link activities keep their preview dialog / new tab.

Delete is `[data-ui-row-delete]` with the shared confirm dialog and a toast after the reload (JSON `200` with `redirect`, flashed `success`); the legacy delete modal is removed. An activity that another activity unlocks after has its delete button disabled with the reason ("Không thể xoá: hoạt động khác đang mở khoá sau hoạt động này."), and the server answers `409` with it. Deleting still detaches the activity's media usages and recalculates the lesson duration.

Dialog fix: opening a form while another is shown (View -> Edit) closed the dialog first, and the `close` event of that old form tore the new one down, so nothing reappeared. The replaced close is now ignored (`replacedCloses`; Node test, mutation killed). A close event that arrives once the dialog is open again is ignored too (2026-12-03): Chrome may deliver the `close` of an Escape ~0.8 s late, and opening another form within that time emptied the new one, leaving a blank open dialog over the page (Node test, mutation killed; reproduced and fixed on the Kiểm tra quiz page).

Verification: activity feature tests (27: fragment-only show, view/delete markup, JSON delete for admin and teacher, 409 and disabled button), Node 32 dialog-form tests, real app (view popup of a quiz, View -> Edit switch, delete confirm with the right message and Cancel; nothing was deleted). Not verified: a real delete through the browser (no data was removed), the teacher area.

## Back link above the page title — 2026-10-20

A backend page can offer a small "back to the list" link above its `h1`: fill `@section('page_back')` with `<x-page-back-link :href="$backUrl" :label="..." />`; the layout renders it in `.page-back` (13px muted text with a chevron, primary colour on hover, keyboard focus ring). It is navigation, not an action, so it is separate from `page_actions` and keeps the `h1`.

"Back to the same list" keeps the filters: `App\Support\ListReturnUrl::remember($request, $key)` in the list's `index` stores the full URL (filters and page) of the last list the user saw in the session, and `ListReturnUrl::get($request, $key, $fallbackRoute)` returns it on the detail page; with no list visited yet, or a stored URL that is not on the current host, it falls back to the plain list. Applied to the Template workspace (`/admin|teacher/course-templates/{id}/edit`, key `course-templates.<route prefix>`). To use it on another page: call `remember` in that list's `index`, pass `get(...)` as `backUrl`, and add the `page_back` section. Tests: `CourseTemplateManagementTest` (admin and teacher, filtered list, fallback, foreign host).

Lesson popup field order (2026-10-20): the display order (`sort_order`) is the last field, after the unlock rule and its conditional fields (match rule, date, prerequisite lessons), because it is an auto-suggested value that is rarely changed. Sections and activities already put it last.

## Media library list (`/admin/media`) on the UI Kit — 2026-10-20

The list follows the Owner demo `lf-media-list.html` with the category-list behaviour: instant filters (`data-ui-live-filter`; typing waits for a pause, selects and the object multi-select filter at once; the search icon still submits), regions refreshed without a reload (`tabs`, `clear-filters`, `summary`, `table`, `foot`), tabs as links with count pills (`.mk-tab[aria-current=page]`, `.mk-tab-count`), and the standard blue table header. Columns: STT, Media (44px tile with the real thumbnail; click opens the shared preview dialog for image/video/audio, documents open in a new tab; then name and file name), type and size, uploader and date, usage ("N nơi sử dụng" opens a dialog listing the owner type and the object name of every place), status pill (in use / unused) and actions (delete icon plus a checkbox, only for unused files; used files show "—").

New shared pieces: `initUiKitMultiSelect` (`admin-ui-kit-multiselect.js`; trigger with a summary, panel with search and checkboxes, rebuilt from `data-ms-options` when the controlling select changes, disabled until it has a value; the live filter reacts to its checkboxes but not to its panel search), and in `admin-ui-kit-row-actions.js` the bulk delete (`[data-ui-bulk-select-all]`, `[data-ui-bulk-item]`, `[data-ui-bulk-bar]`, `[data-ui-bulk-delete]` with ":count" in the confirm message) and `[data-ui-confirm-post]` (a confirmed plain POST, used by "Dọn file mồ côi"). All confirmations go through the shared LF confirm dialog; the native `confirm()` and the legacy delete modal are gone.

Server: `destroy`, `bulkDestroy` and `purgeOrphanStorage` answer JSON for XHR (`redirect` to the list URL with the filters, flashed success shown as a toast after the reload; a refusal is a `409` with its message) and still redirect for a plain form. The buttons receive URLs that already carry the filters being viewed. Tests: 37 library tests (JSON flows with filters, multi-select rendering, markup), 5 Node multi-select tests, bulk/POST row-action tests, live-filter test.

Verified on the real app: list and columns, tabs, instant filtering by owner type and by object (URL and rows follow), usage dialog, video and audio preview, purge confirmation. Not verified in the browser: bulk selection and deletes (the dev data has no unused media; covered by Node and feature tests), the mobile card layout.

Media library: the "Dọn file mồ côi" button moved from the filter form to the page heading (`@section('page_actions')`, outline style: a secondary, rarely used action) so the four filters stay on one row on desktop. A heading button is outside the list's scope, so it names the scope with `data-ui-row-actions-for="media-list"` and `admin-ui-kit-row-actions.js` handles it through a document listener (same idea as `data-ui-dialog-form-for`); the confirmation, request and toast are unchanged. Its explanation stays available as the `title` and a visually hidden description.


Row action order (2026-10-21): in the actions cell of a UI Kit list, the management icon ("Quản lý", the link into the record's workspace) comes first, then the edit/view icon, then delete. Only the template list has a management icon today (checklist icon, then edit information, then delete); lists without one keep edit then delete. The actions column itself stays where it is (last).

## Media library: selection column and the storage clean-up dialog — 2026-10-21

The list has no actions column any more. A checkbox column comes first (select-all in its header); only unused Media can be ticked, a used one shows a locked checkbox with the tooltip "Đang được sử dụng ở N nơi, không thể xóa." (`.ui-bulk-lock[data-tooltip]`, tooltip aligned to the start). Deleting is always "tick, then Xóa đã chọn" (one file or many) through the shared confirm dialog. The status column says it plainly: green "Đang sử dụng" with the number of places, or grey "Chưa sử dụng" with "Có thể xóa"; the usage column and its popup are unchanged.

Two different things, two controls: **unused Media** (still rows in the library, visible in the list) are deleted by selection; **orphan storage files** (left in storage, no Media refers to them, invisible in the list) are handled only by the heading button "Dọn kho lưu trữ", which opens `#media-cleanup-dialog` (`admin-ui-kit-cleanup.js`): step 1 scans (nothing is deleted; a waiting message), step 2 shows "Tìm thấy N file mồ côi trong M Media" with the run button (or "Không còn file mồ côi" and no button), step 3 purges in batches of 20 Media with a real progress bar while the dialog cannot be closed, then shows the totals (and how many Media could not be cleaned). An expired scan or a failure shows the error with "Quét lại".

Server: `GET /admin/media/cleanup/scan` stores the findings in the cache for 15 minutes under a token bound to the tenant and the admin and answers the counts; `POST /admin/media/cleanup/run` (token, offset, limit up to 25) purges one batch (the sweeper re-checks references per item, so something that became referenced is kept) and forgets the token after the last batch; an unknown or expired token is `410`. The older `purge-orphan-storage` route stays for plain form posts. Tests: feature test of scan and batch purge for one tenant only, 5 Node tests of the dialog, the markup tests of the list.

Verified on the real app: columns, locked checkboxes, status texts, and the dialog's scan to the "nothing to clean" state (the dev storage has no orphan files). Not verified in the browser: the run with a progress bar and the bulk delete (covered by the Node and feature tests).


Clean-up status label (2026-10-21): the heading button "Dọn kho lưu trữ" never changes (same look, text, icon, tooltip, always enabled). What is known about the storage is a small label `[data-cleanup-status]` beside it: `clean` ("✓ Kho đã sạch", success tint), `dirty` ("Còn file mồ côi ở N Media", warning tint) or `unknown` (hidden). The page renders only what is already known: `GET /admin/media/cleanup/status` answers `{items, files}` from a ten-minute cache (a scan on a miss), `cleanupScan` refreshes it, and it is forgotten when a Media is deleted (single or bulk), when the legacy purge runs and when a clean-up finishes. When the page rendered `unknown`, `admin-ui-kit-cleanup.js` asks the status URL after load and updates only the label; a scan and a finished run update it too (failures left count as dirty). Tests: feature test of the cache, the label and the invalidation; Node tests of the label updates and of the untouched button.

Media usage dialog (2026-10-21): the status column shows only the in-use / unused pill (the usage column already counts the places). The dialog lists each place as a bordered row with a type chip and the name (`.ui-usage-list`); when the owner has a page the whole row is a link (`owner_url` from `MediaFileController::ownerUrls`: template and activity open the template editor, the activity on its `structure` tab; cohort its detail page; product its edit page; category the list), otherwise a plain row.

Media list columns (2026-10-21): after the upload column come Status (pill plus a small line: "N nơi sử dụng" or "Có thể xoá") and a last Actions column with the manage icon (`ux-row-edit`), which opens the dialog with two tabs: usage places (linked rows) and sharing (placeholder until the sharing domain is approved; no behaviour yet). The separate usage column is gone.

Media manage dialog (2026-10-21, from the Owner design lf-media-sharing.html): one dialog (`.ui-share`) with header (icon, "Quản lý Media", file name and type), a tab pill (usage places, sharing), the usage list (rows with a divider and an open link) and the sharing panel (scope radios: private / selected teachers / public; teacher picker with search, avatar and a selected count; footer with Reset and Save). Sharing is a preview only: the teachers are the active teachers of the current tenant, Save shows "chưa lưu vào LF" and stores nothing, and Public is unresolved; both wait for the approved access contract in `quality/LF-Media-Sharing-Proposal.md`.

Media actions split (2026-10-21, from lf-media-two-actions.html): the last column now has two icons instead of one manage icon: "Nơi sử dụng" (link-2) opens a 480px dialog listing the places with an open link each, and "Quyền chia sẻ" (user-cog) opens a 480px dialog with a "Chia sẻ với" select (private / selected teachers and admins / public), the people picker and Cancel / Save. Sharing is still preview-only (nothing is stored). The two-tab manage dialog above is replaced.

Row action icon audit (2026-10-21): measured on the real app, every UI Kit row action (`.ux-row-edit`, `.ux-row-delete`, `.ui-row-action`) is a 30x30 button, 4px radius, 16px `ui-icon` with stroke 1.7, primary colour (danger: `--ui-invalid`), hover `--ui-color-eef0fb` (danger: `--ui-danger-soft`) and the instant `data-tooltip`. Fixed deviations: the content-tab `.ui-row-action` was 32x32 with a different danger red, and the usage dialog link was a bespoke 36px grey button; it is now a `ux-row-edit` with a tooltip. Pages still on the legacy look (products, cohorts, media categories) were not touched.

Usage dialog consistency (2026-10-21): the header count and the rows now always match, and every row has an open link. Cause of the report: two usages with the same type and name (a live activity and a published-version snapshot of an activity deleted later) shared one Alpine `x-for` key, so one row was hidden, and the snapshot had no link because its source activity was gone. Fixes: rows are keyed by index; a snapshot whose source activity (or template) no longer exists stays a version item (labels "Hoạt động trong phiên bản đã xuất bản" / "Phiên bản template đã xuất bản", name from the snapshot title) and links to its version page `admin.course-templates.versions.show`. Checked on the real app: all 15 listed media, count equals rows, no row without a link.

Media filter wording (2026-10-21): the filters now speak of "where it is used", the same words as the row action: "Nơi sử dụng" (was "Loại đối tượng"), "Nội dung cụ thể" (was "Đối tượng", placeholder "Chọn nơi sử dụng trước"), the keyword placeholder is "Tên Media hoặc tên tệp" (it was cut off) and the selection hint reads "Chỉ chọn được file chưa sử dụng để xóa". English strings follow. Layout unchanged.

The "only unused files can be selected" hint beside the count was removed (it informed nothing: used files already show a disabled checkbox with a tooltip that gives the reason).

Media list summary bar (2026-10-21, Owner decision to keep the list layout as the other lists): the "N Media" total and the line above it are gone; the bar (`.mk-table-top`) now exists only while a selection is active, carrying "đã chọn N / Xóa" (hidden together with its line otherwise). Page-level actions stay in the page heading.

List toolbar and bulk delete (2026-10-21, Owner decision): every UI Kit list (media library, course categories, course templates; admin and teacher) has a leading checkbox column (select-all in the header) and NO per-row delete icon. Between the filters and the table sits `<x-ui-list-toolbar>` (`.mk-table-top`, live region `toolbar`): on the left "Đã chọn N …" (empty when nothing is checked), on the right the danger button "Xoá … đã chọn", always present and disabled until a row is checked (`admin-ui-kit-row-actions.js` keeps count, select-all and the button in step; `:count` fills the confirmation). A row that cannot be deleted shows a locked checkbox with the reason as an instant tooltip. Server: `DELETE /course-categories` and `DELETE /course-templates` (`ids[]`, 1-100) lock the rows, refuse everything with 409 naming the first one still in use, otherwise delete all and answer the count; another tenant or an inaccessible Template is a 404; Media keeps `media/bulk`. The single-row `destroy` routes still exist but nothing in the UI calls them. Page-level buttons (create, clean-up) stay in the page heading. Regression level HIGH (shared component, destructive action, three modules): full PHP suite, Node suite, build, route inspection and real-app checks.

Button design update (2026-10-21, from `ui-kit-buttons-updated.zip`, copied into `docs/ui-demo/ui-kit-developer`): (1) new variant `ui-button--danger-outline` (red `--ui-button-danger` outline on white, hover `--ui-button-danger-soft`) replaces the earlier `ui-button--danger`; it is the bulk Delete button and the clean-up run button. (2) Every `ui-button:disabled` is now flat grey (`--ui-button-disabled-bg/-text/-border`, opacity 1; the admin shell dims disabled buttons with `#admin-app button:disabled`, so the kit forces `opacity: 1 !important`). (3) Buttons never overflow their box (`max-width: 100
Button design update (2026-10-21, from `ui-kit-buttons-updated.zip`, copied into `docs/ui-demo/ui-kit-developer`): (1) new variant `ui-button--danger-outline` (red `--ui-button-danger` outline on white, hover `--ui-button-danger-soft`) replaces the earlier `ui-button--danger`; it is the bulk Delete button and the clean-up run button. (2) Every `ui-button:disabled` is now flat grey (`--ui-button-disabled-bg/-text/-border`, opacity 1; the admin shell dims disabled buttons with `#admin-app button:disabled`, so the kit forces `opacity: 1 !important`). (3) Buttons never overflow their box (`max-width: 100%`, `overflow-wrap: anywhere`) and darken slightly while pressed. (4) Create / add buttons ("Tạo danh mục", "Tạo template", "Thêm bài học", "Thêm phần" and their empty-state copies) are `ui-button--outline`, as in the new "Thêm mới" sample; `ui-button--primary` stays for submit/save and for the "edit" buttons that are not a create. The row-action icon standard is unchanged. Not touched: the delete icons inside the template content tab (lessons and activities).

List buttons in one place (2026-10-21, Owner decision): on the list pages (media library, course categories, course templates) the page heading carries no buttons any more. Everything sits in `<x-ui-list-toolbar>` right under the filters, right-aligned, in this order: other list buttons (media: clean-up status label and "Dọn kho lưu trữ", outline), the bulk "Xoá … đã chọn" (`ui-button--danger-outline`, always there, disabled until a row is checked), and last the create button (`create` slot, outline "+ Tạo …"). Priority when the bar gets crowded: create first, delete second, other buttons last (a "Khác" overflow menu is the planned way out; not built yet). Pages that are not lists (edit, detail) keep their buttons in the heading. Also fixed: the clean-up status request ran only when the button said `unknown`, but the button no longer carries a state, so the label never loaded once the cache expired; it now follows the label.

List buttons share the filter row (2026-10-21, Owner decision, supersedes the toolbar band above): the button group is no longer a separate band with a line. The filters and the group sit in one wrapping row (`.mk-tablebar` wrapper; the filter `<form class="mk-filter-form">` is `display: contents`, the group `.mk-table-top__actions` is one flex item with `margin-left: auto`). If everything fits, the buttons are on the filter row, bottom-aligned with the inputs; if not, the WHOLE group moves to its own row, right-aligned, never split between the two rows. There is no divider line. The "N selected" text is gone: the delete button is just "Xóa" (trash icon, `ui-button--danger-outline`) and shows the number of checked rows in brackets, "Xóa (3)", only while rows are checked. Checked on the real app at 1024px (group under the filters) and 1700px (one row).

Popup buttons (2026-10-21, Owner decision): the footer of every UI Kit form popup (category, template, lesson, section, activity, media sharing) has exactly two buttons: "Hủy" (`ui-button`) and "Xác nhận" (`ui-button--primary` with the check icon). The confirm dialog of the delete actions on the UI Kit pages (bulk delete in the lists, lesson, activity and section delete) also reads "Xác nhận" (`LF_common_button_confirm`). Read-only popups keep their own single "Đóng" (and "Sửa" in the activity view), the clean-up dialog keeps its step buttons, and the unsaved-changes dialog and the confirmations on the pages not yet on the UI Kit (cohorts, enrollments, learning frameworks) were not changed.

Wrapped list buttons and the clean-up button (2026-10-21, Owner decision): (1) The "Kho đã sạch" status label is gone. Instead the "Dọn kho lưu trữ" button follows the storage like the Delete button follows the selection: when nothing is left to clean it is disabled (flat grey, tooltip "Không có file mồ côi nào cần dọn."), otherwise it is a normal outline button; the status request, cache and invalidation are unchanged. (2) The button group sits at the right end of the filter row while it shares that row; when it no longer fits it moves down whole and lines up on the LEFT with the filters (`initUiKitToolbarWrap` sets `data-wrapped` on `.mk-tablebar`; CSS drops `margin-left: auto`), so rows above and below share one edge. Checked on the real app at 1024px (left-aligned under the filters, clean-up button disabled) and 1700px (one row, right end).

List button order (2026-10-21, Owner decision, supersedes the order above): the group is ordered by importance, most important first, on the filter row and also when it wraps: Create, Delete, then export / import, then any other list button (media: Delete, then "Dọn kho lưu trữ"). Alignment is unchanged (right end of the filter row while it fits, left under the filters once wrapped). The `create` slot of `<x-ui-list-toolbar>` is rendered first, the default slot last; tests assert the order.

Media sharing is real (2026-10-21, ADR-0021, Owner approved; the separate Architecture Review was waived by the Owner): the "Quyền chia sẻ" popup of `/admin/media` now saves. Its select is "Riêng tư" / "Giáo viên được chọn" / "Tất cả giáo viên" (a role group; teachers added later see it too) and the people list holds the active teachers of the tenant. "Xác nhận" calls `PUT /admin/media/{id}/shares` (`scope`, `user_ids[]`; owner or admin): success shows a toast through the new `ui-toast-show` document event (`initUiKitToastEvents`, usable from any Alpine dialog) and reloads the list; a teacher who still uses the Media cannot be removed (409 naming who and how many places), an invalid scope or recipient is 422, another tenant's Media is 404. Each row of the list shows its state under the upload date ("Riêng tư" / "Chia sẻ N giáo viên" / "Chia sẻ tất cả giáo viên"). Data: table `media_file_shares` (migration `2026_10_21_000100`, schema contract entry added), service `App\Services\MediaShareService` (scope changes, revoke guard, `visibleToTeacher()` for the teacher library to come). Not built yet: the teacher-side library or picker, ownership transfer, a "Nguồn" filter. Backup of the dev database before the migration: `/Users/amin/LF-db-backups/learnforge_db-before-media-shares-202610211436.sql`.

Teacher side of the media library (2026-10-21, ADR-0021): teachers get "Thư viện Media" (`/teacher/media`, sidebar item) through the same controller and view as the admin library, in teacher mode. A teacher sees only their own Media and what was shared with them (`MediaShareService::visibleToTeacher`), with a "Nguồn" filter (all / mine / shared with me) instead of the tenant-wide "where used" filters; the clean-up button and dialog are admin-only (their routes do not exist for teachers). Each row says where it comes from ("Của tôi" or "Chia sẻ bởi {name}"); the status column says how many places the teacher uses it in, and for their own Media only how many places other people use it ("có N nơi của người khác"), never what those people built. The usage popup lists the teacher's own places only. Sharing and bulk delete are for the teacher's own Media (the checkbox of someone else's Media is locked with "Chỉ chủ sở hữu mới xóa được"); `PUT /teacher/media/{id}/shares` and `DELETE /teacher/media/bulk` refuse the rest with 403.

Picker in the activity form: under the upload tile of a video, audio or document activity, "Chọn từ thư viện" (`x-media-library-picker`) opens a searchable list from `GET {admin|teacher}/media/picker?type=…&keyword=…` (ready Media of that type; an admin from the tenant, a teacher from own + shared; 30 newest). The choice travels as `existing_media_id`; picking a file in the upload tile clears it. Server (`CourseTemplateActivityController::attachLibraryMedia`): the Media must be ready, of the activity's type, and visible to a teacher, otherwise 422 or 403; nothing is processed again (no transcription or structure extraction). When an activity lets go of a Media (replace, remove, delete), the Media is deleted with it only if the person doing it uploaded it: someone else's Media stays in the library. Note: the "content languages" checkboxes of a document stay visible even when a library Media is chosen; they are ignored for it.

Categories are read-only for teachers (2026-10-21, Owner decision): the product category list is shared taxonomy of the whole tenant, so only admins create, edit, switch or delete categories. The teacher routes now hold only `GET /teacher/course-categories` (the write routes are registered by `course.php` only when `$registerCategoryManagement` is not false, and the teacher group sets it to false); `authorizeCategoryAccess` is admin-only as a second lock. A teacher sees every category of the tenant (before: only the ones they had created, which left them nothing to pick in a Template) as a plain list: no checkbox column, no toolbar, no create or edit, and the status as a pill instead of a switch. Teacher left menu order now follows the admin order for the shared items: Bảng điều khiển, Danh mục sản phẩm, Template khóa học, Lớp của tôi, Thư viện Media.

Template permissions of teachers (2026-10-21, Owner decision): a teacher sees the Templates they created or are actively assigned to, creates Templates, and edits their information and structure (sections, lessons, activities) as before; publishing, archiving and versions stay admin-only. New: (1) deleting a Template is for its creator and for admins: single and bulk delete answer 403 to anyone else, and the list locks the row with "Chỉ người tạo Template hoặc admin mới xoá được" (while an assignment still hangs on the Template, the "còn N giáo viên được phân công" reason shows first, as before); (2) assigning teachers is admin-only: the teacher-assignment write routes (create, store, edit, update, remove) are registered only when `$registerTemplateTeacherManagement` is not false, which the teacher group sets, and the "Giáo viên" tab of the Template page shows a teacher the list without "Phân công giáo viên" or any action menu.

Teacher media table wording (2026-10-21): in teacher mode the "Thông tin tải lên" column is "Nguồn": the owner's name (or "Của tôi"), under it "Được chia sẻ" for a Media shared with the teacher (or the sharing state of their own Media) and the upload date, so a long name no longer wraps next to a "Chia sẻ bởi" prefix. The status column always gives a glimpse of use by others as a count only: "Bạn dùng ở N nơi · người khác dùng M nơi", "người khác dùng M nơi" for a shared Media the teacher does not use yet, "Chưa ai dùng" when nobody does. What other people built with a Media (names, links) is never shown to a teacher.

Owner's note on a shared Media (2026-10-21, ADR-0021 D11, Owner approved): the "Quyền chia sẻ" popup has an optional "Ghi chú cho người nhận" (up to 300 characters, with a counter) whenever the scope is not private. It is sent as `note` with `PUT .../shares` and stored in `media_files.share_note` (migration `2026_10_21_000200`, schema contract and `media_files.md` updated; backup `/Users/amin/LF-db-backups/media_files-before-share-note-202610211604.sql`). One note per Media, trimmed, blank means none, removed when the Media goes back to private, and changing only the note is not a revocation (no "still in use" check). It shows under the file name in the library table (admin and teacher, escaped, with a speech-bubble icon) and as an italic line in the activity form's library picker, so a teacher gets the owner's own words about purpose and use, while the automatic usage hint stays a count only.

Sharing on the action buttons and a sharing filter (2026-10-21, Owner decision, supersedes where the sharing state and the note were shown): every media row has two label lines again. The sharing state ("Riêng tư" / "Chia sẻ N giáo viên" / "Chia sẻ tất cả giáo viên") and the owner's note are no longer printed in the row: they are the hover text of the row's action buttons and those buttons carry a small primary-coloured dot (`[data-shared]`) when the Media is shared. The share button says "Quyền chia sẻ — {state} · Ghi chú của chủ sở hữu: {note}"; the usage button says the same for a Media shared with the viewer, which is what a teacher who only has that one button reads. The usage popup shows the note at the top. In the "Nguồn" column a teacher reads "Được chia sẻ · {date}" on the second line. New filters: admins get "Quyền chia sẻ" (`share`: nobody / chosen teachers / all teachers); teachers' "Nguồn" select now also has "Của tôi · riêng tư" and "Của tôi · đang chia sẻ" next to "Của tôi" and "Được chia sẻ với tôi".

Sharing sign, simplified (2026-10-21, Owner decision, supersedes the hover texts above): the usage and share buttons are plain again: the usual short hover label, no state or note in it, no dot on the usage button. The only sign that a Media is shared, in any way, is the primary-coloured dot (`[data-shared]`) on its "Quyền chia sẻ" button; a teacher sees a Media shared with them by "Được chia sẻ" in the "Nguồn" column. The owner's note and the sharing state are read in the popups: the share popup (owner and admin) and the top of the usage popup (everyone who sees the Media).

Usage popup, teacher view (2026-10-21): for a teacher the subtitle says what they use ("{name} · Bạn dùng ở N nơi" or "· Bạn chưa dùng"), the owner's note is a highlighted card (`.ui-note-card`: title with the speech-bubble icon, then the note on its own lines) instead of a run-in sentence, the empty state reads "Bạn chưa dùng Media này trong nội dung nào." (the admin keeps "Chưa gắn đối tượng"), and under the list a count line "Người khác dùng ở N nơi." closes it; admins get the same card for the note. A guard test renders both libraries and checks the `x-data` of `#media-list` is whole: a raw double quote in a JS comment inside that attribute ended it early and left Alpine with an undefined state (every button dead) in the first version of this change.

Who shared it, told by an icon (2026-10-21, Owner decision, supersedes the "Được chia sẻ · {date}" caption): in a teacher's "Nguồn" column a Media shared with them shows the owner's name followed by a small share icon (`.ui-source-icon`, `share-2`) and nothing else but the date below: two lines. The icon's instant tooltip (also its `aria-label`, and reachable by keyboard focus) says "Được chia sẻ bởi {name} ({email})", so the teacher knows who and which account. Their own Media shows "Của tôi" without an icon. The owner's email comes from the same user join as the name, within the tenant.

List page chrome (2026-10-21, Owner decision, UI Kit lists: categories, Templates, media library): (1) the visible page title above the card is gone: the breadcrumb already names the page, so the list sits right under the top bar. A page opts in with `@section('page_title_hidden')`; the layout keeps the `<h1 id="admin-page-title">` visually hidden for screen readers and the `aria-labelledby` of the sections. The current breadcrumb item (`strong[aria-current=page]`, every backend page) is a light chip (`--nav-tint` background, primary text). (2) The labels above the search and filter inputs are gone (they stay as visually hidden `<label>`s for screen readers): the label now lives inside the control, as "Từ khóa: tên Media hoặc tên tệp" in the search box and as the first option of each select ("Trạng thái: Tất cả", "Nơi sử dụng: Tất cả", "Nội dung cụ thể: Tất cả", "Trạng thái sử dụng: Tất cả", "Quyền chia sẻ: Tất cả", "Nguồn: Tất cả"; the multi-select also says "Nội dung cụ thể: chọn nơi sử dụng trước" while disabled). (3) Result messages (updated, deleted, shared, errors) are toasts in the top bar, right-aligned: the `.ui-toast-region` is fixed at 9px from the top and 24px from the right, inside the 66px bar, instead of below it.

Cleanup after the bulk delete and the library picker (2026-10-21, Owner decision): (1) the single-row delete routes of categories and Templates (`course-categories.destroy`, `course-templates.destroy`) and their controller methods are removed: nothing in the UI called them since the checkbox lists; deleting one or many goes through `DELETE /course-categories` and `DELETE /course-templates` only, and a test asserts the old routes are gone. The dead single-delete texts were removed from the language files. (2) In the activity form, choosing a Media from the library hides the processing choices that only make sense for a new upload: the content-languages group, the transcription and structure-extraction tick boxes and their "details" notes (`libraryMedia` in the form state, set by the pickers through the `library-media` event); picking a file in the upload tile brings them back. A test checks the form's `x-data` stays whole.

Fixed navigation (2026-10-21, Owner decision): the left sidebar and the top bar stay in place while the page scrolls. `#admin-app` clips with `overflow:clip` instead of `overflow:hidden` (a hidden ancestor would stop `position:sticky`); the sidebar is `sticky; top:0; height:100dvh` and scrolls on its own when its menu is long; the header is `sticky; top:0; z-index:40` (above the sidebar's 30, below the toast's 60). On phones (≤680px) the sidebar is still the drawer and only the top bar, with its breadcrumb row, stays. On tablets (681–1024px) the sidebar starts as the 68px icon rail when the user has not chosen manually, so the content keeps its width; a manual toggle is still remembered and wins. Verified in the browser at 1024-high desktop, 768 tablet and 375 phone: header top 0 after a 800px scroll, no horizontal scroll.

Dashboards (2026-10-22, Owner decision, from `lf-dashboard-redesign.html`): the admin and the teacher dashboard use the UI Kit (`admin-ui-kit.css`, wrapper `.lf-admin-ui.lf-admin-ui--dashboard`) instead of the old `admin-dashboard-*` / `teacher-dashboard-*` rules, which are removed from `admin-pages.css`. Parts: `.ui-dash-welcome` (bold greeting + guidance), `.ui-dash-title`, `.ui-dash-shortcuts` with `x-dashboard-shortcut` cards (icon tile, title, help, arrow-up-right), `.ui-dash-info` with `.ui-dash-card` (head with an outline `Sửa` button, `.ui-dash-summary` dl, head may carry a `ui-status` beside the title). Both dashboards share `partials/dashboard/user-card.blade.php`. Admin: three shortcuts (organization, users, my account), the tenant card (the status badge sits beside the card title, so the four fields form a balanced 2×2 like the user card) and the current-user card. Teacher: the six placeholder cards ("--", "will show here") are replaced by three shortcuts (My classes, Course templates, Media library) and the current-user card whose Edit goes to the teacher profile; the dead teacher card lang keys are removed. Layout: shortcuts 3 columns, cards 2 columns, one column at ≤900px, summary one column at ≤420px.

Toast on phones (2026-10-22): at ≤680px the toast region sits at `top: 74px`, just under the 66px sticky top bar, so it no longer covers the language and account buttons; wider screens keep the top-bar position.

Dashboard edit action (2026-10-22, Owner decision): the card header's edit control is the kit's icon-only `ux-row-edit` (square-pen icon, `aria-label` + `data-tooltip` "Sửa") instead of an outline text button, the same as the edit icon in the list tables. `square-pen` was added to `backend-icon`.

Dashboard edit forms as UI Kit popups (2026-10-22, Owner decision): the edit icons on the admin dashboard (organization, current user) and the teacher dashboard (current user) open the standard form popup (`data-ui-dialog-form-open`, shared host `x-ui-form-dialog-host`, fragment shell `x-ui-form-dialog`: title, Cancel + Confirm, discard confirmation, field errors, toast). The same GET routes (`admin.organization.edit`, `admin.my-account.edit`, `teacher.profile.edit`) answer an XHR with the popup fragment (`admin/organization/dialog`, `partials/dashboard/profile-dialog` for admin and teacher) and a normal visit with the full page, which stays for the password change and the full account form. The PATCH routes answer JSON `{message, redirect}` (dashboard) after flashing the toast, or 422 field errors; non-JSON requests keep the old redirect. The popup asks only for the editable fields: organization name, email, phone; profile name, phone, birth date, gender, plus the email for teachers (admins see it read-only: it is their sign-in name). The generic dialog messages are `LF_common_dialog_*`. Tests: `DashboardEditPopupTest`.

Menu names and order (Owner, 2026-12-29; replaces the names and the item list of the paragraph below): the group is "Nội dung đào tạo" and holds Chương trình học, Thư viện Media, Đầu ra & năng lực, Danh mục; Khóa học (`package` icon), Lớp học (`users`) and Ghi danh (`user-plus`) are first-level items after it. Term table: `docs/core/LF-Core-Course.md`.

Menu group "Khóa học" (2026-10-22, Owner decision; resumes the paused menu grouping): the sidebar now has one collapsible group `LF_navigation_group_course_content` (book-open icon) holding the course content pages. Admin: Danh mục sản phẩm, Template khóa học, Sản phẩm khóa học, Thư viện Media. Teacher: Danh mục sản phẩm, Template khóa học, Thư viện Media. Enrolment, classes ("Lớp học" / "Lớp của tôi") and "Đầu ra & năng lực" stay first-level after it. Children carry no icons (the group has one). A page inside the group opens it and marks the parent (`data-active-parent`); on the icon rail (tablet default, collapsed desktop) a click on the group icon expands the sidebar with the group open. Breadcrumbs are unchanged (Dashboard / page).

Account pages as summary + popups (2026-10-22, Owner decision): the full pages `admin/organization`, `admin/my-account` and `teacher/profile` no longer hold inline forms. They are summary cards (`ui-dash-card`) with the kit edit icon, and every edit goes through the popups: organization contact (`admin/organization/dialog`), profile (`partials/dashboard/profile-dialog`), and change password (`partials/account/password-dialog`, loaded from `admin.my-account.password.edit` / `teacher.profile.password.edit`, XHR only). The popups post JSON and get `{message, redirect}` or 422 field errors; a hidden `return` field (`page` from these pages, otherwise the dashboard) says where the redirect goes. A password change signs the user out and redirects to the login page with the status message. Non-JSON requests keep the old redirect responses. The unused inline-form CSS and `profile/partials/backend-password-modal` were removed. Popup footer: a long message wraps inside its own space and the Cancel/Confirm buttons never shrink (`.ui-modal__footer` wraps, `>.ui-button` is `flex: none`), found when a refused share revoke showed a long reason.

Users list (2026-10-22, Owner decision): `/admin/users` follows the UI Kit list contract (`#user-list.lf-admin-ui--list`, hidden page title, role tabs `mk-tabs` with counts that keep the search and status filter when the role changes, live filter with the search box and a status `data-ui-kit-select` whose first option reads "Trạng thái: Tất cả", outline create button in the filter row, `mk-table-scroll` table with the kit status pill and the icon-only `ux-row-edit` link, kit footer). The create label is short per role (`LF_admin_user_create_customer_admin|teacher|student`: "Thêm quản trị viên", "Thêm giáo viên", "Thêm học viên"). Users are not deleted (accounts are locked from their row, see 2026-12-24), so this list has no checkbox column and no bulk delete. Email and phone cells use `mk-text-cell--nowrap`. The old `admin-user-*` list CSS and three lang keys were removed.

Users: add, edit and reset password as popups (2026-10-22, Owner decision, all three roles): on `/admin/users` the create button, the edit icon and a new lock icon (reset password) open the standard form popup (`admin/users/dialog` for add and edit, `admin/users/password-dialog`; shared shell `x-ui-form-dialog`, now also usable with `method="POST"`). Add takes the role of the current tab as the preset; fields: name, email, phone, birth date, gender, role, plus the initial password and its confirmation when adding. Edit sends the same fields (role can change; demoting the last active customer admin answers a 422 field error on `role`). The reset popup asks for the new password twice, and for your own account also the current one; a change to your own password signs you out. `UserController::create/edit/editPassword` answer an XHR with the fragment; a normal visit to the create or edit link goes to the list (their full pages were removed 2026-12-24), and to the reset link answers 404; `store/update` answer JSON `{message, redirect}` (the list, on the role tab of the saved user, with the toast flashed) or 422 field errors, and keep the old redirects for non-JSON requests. Messages: `LF_admin_user_message_created|updated|password_reset`. Tests: `AdminUserPopupTest`.

Popup form audit against the standard popups (2026-10-22): the user popups (add, edit, reset password) and the dashboard popups were measured in the browser against the Categories popup. Same: dialog width (`data-columns="2"` = 800px), 366px columns with an 18px/22px gap, labels 14px/400, required marker colour, inputs and kit comboboxes 36px with the same border and radius, header and footer padding, title 18px/500, footer = Cancel + Confirm, no legacy `lf-`/`admin-`/`btn` classes inside. Fixed in this audit: (1) the edit title is "Sửa người dùng" (verb "Sửa" like "Sửa danh mục sản phẩm"; was "Chỉnh sửa người dùng"); (2) server field errors read "Email đã tồn tại." instead of a lowercase "email đã tồn tại." (the form fields now have capitalised `attributes` in `lang/vi/validation.php`); (3) gender is one control everywhere, the kit searchable select with a clear action (the profile popup used radio buttons, which cannot be unset). (The birth date gap noted here is closed below.)

UI Kit calendar (2026-10-22, Owner decision: the browser's native date picker is not the kit design): `resources/js/admin-ui-kit-date.js` is the application adapter for the kit's `ux-date` + `ux-calendar` (ported from the UI Kit Developer demo). Use the `x-ui-date-input` component (`id`, `name`, `value` as yyyy-mm-dd, optional `min`/`max`): the adapter turns `input[type=date][data-ui-kit-date]` into a read-only dd/mm/yyyy field with a calendar button and a popover calendar (previous/next month, month and year selects, Monday-first weeks, today ringed, selected day filled, footer "Xóa" / "Hôm nay"; days outside `min`/`max` are disabled, so a birth date cannot be in the future). The `name` moves to a hidden input that always holds yyyy-mm-dd, so the server and the dirty-form check are unchanged. Labels come from `LF_common_date_*` and `LF_common_weekday_*`. It is initialised on page load and on every dialog-form fragment. On touch screens the calendar is 330px wide. Used by the birth date in the user popup and the profile popup. Tests: `tests/js/admin-ui-kit-date.test.mjs` (helpers), real save checked in the browser (ISO reaches the database; Clear stores null).

UI Kit date and time (2026-10-28, Owner decision for the product popup): `<x-ui-date-input time ...>` renders `<input type="datetime-local" data-ui-kit-date>`, which `admin-ui-kit-date.js` turns into the kit field `dd/mm/yyyy hh:mm` with the same calendar plus an hour and a minute select under the days and "Xóa / Bây giờ / Xong" in the footer (picking a day keeps the calendar open). The server still receives `yyyy-mm-ddThh:mm`. Unlike the date-only field, the original input stays the value holder (id, name, Alpine `x-model` / `x-ref`, `min` / `max` read on every draw), hidden; the visible text is the companion `<id>-ui-kit` the label points at, so server 422 errors mark it like a kit select. A read-only field cannot show the browser's validity bubble, so a custom validity set on the holder (`setCustomValidity` + `reportValidity`) is shown inline as `ui-field__error` (`<id>-error`) and cleared when the value changes. Adopted by the four product date-time fields (registration and promotion windows); the lesson popup's `unlock_at` still uses the native control. Also: the white background of a kit date field now wins over the grey read-only rule (both `!important`); the dialog form puts the cursor in the first field that is not read-only, disabled or hidden. Verification: Node 275 (date-time parse/join/display, impossible values, date-time min/max), PHP product popup test (four kit date-time inputs, ISO value, featured switch, no group headings); real app on an active product: values shown as `01/07/2026 21:20`, days outside the registration window disabled in the promotion calendar, picking a day and 08:30 updates the holder and Alpine, the page's own order check shows "Thời gian kết thúc đăng ký phải sau thời gian bắt đầu." under the field and clears on fix, unchanged close asks nothing. Not verified: a real save round-trip, touch devices, screen reader.

Foldable filter bar on the enrollment list (2026-12-12, Owner decision; every list since 2026-12-21): `/admin/course-enrollments` has no separate "Bộ lọc nâng cao" panel and no `advanced_filters` parameter any more. Product, performer, source and the two dates are ordinary fields of the bar (the dates use `<x-ui-date-input>` with the new `placeholder` prop: "Ghi danh từ ngày" / "Ghi danh đến ngày"). The bar is `.mk-tablebar--fold`. Row 1 holds the fields that fit on one line, then the link "Thêm bộ lọc (N)" (N = fields folded away), then "Xóa bộ lọc" while a filter is in use, never folded away. Since 2026-12-21 "Xóa bộ lọc" is a text link in the same style in every filter bar, folded or not (`ui-button ui-button--text`; it was an outline button): use that class in a new list. The list buttons stay at the right of row 1 while no field is folded and everything fits; otherwise they take row 2, left-aligned (2026-12-21; they were always on row 2). The link opens every field and then reads "Thu gọn". Folded fields keep filtering. The bar opens on load when a folded field holds a value, and remembers being opened in `sessionStorage`. Markup: `<x-ui-filter-more />` is the last child of the filter form; it inlines `resources/js/admin-ui-kit-filterbar.js` once and runs it as soon as the form is parsed, so the fields are folded before the first paint. On a phone the first field (search) is never folded and the link sits under it. Another list can opt in with the same class and component; the quiz list (`/admin/assessments/quizzes`, Đề / Bài tập) and the course product list (`/admin/course-products`) did so on 2026-12-12, the three question bank lists (`/admin/assessments/questions`, `/passages`, `/rubrics`) both tabs of Giao bài (`/admin/assessments/assignments`, `/registrations`) and the lists of Kết quả & Chấm bài (`/admin/assessments/results`, `/interviews`) on 2026-12-21, then, the same day, every other list with filters (Template, course categories, Media, classes, frameworks, assessment categories, users): a new list uses it too. A field whose first choice is not the list's default carries `data-filter-idle` while it holds that default, so the bar does not open for it. Tests: `tests/js/admin-ui-kit-filterbar.test.mjs`, `CourseEnrollmentManagementTest`.

Menu button (2026-12-12, Owner decision, first use on the question list): "Nhập Excel" and "Xuất Excel" of `/admin|teacher/assessments/questions` are one outline button "Excel" (spreadsheet icon, chevron) whose list holds the two actions. `<x-ui-menu-button :label icon>` is the shared piece. It uses the disclosure pattern (`aria-expanded`). Click, Enter or ↓ opens the list, Esc closes it and returns the focus, a click outside closes it, and ↑/↓ move between entries. Choosing an entry closes the list. The list opens under the button and turns to the right edge when there is no room. It uses the select-list look (`ux-combo__list` border, shadow and radius, `ux-option` height and hover). Entries are `<a>` or `<button>` with `ui-menu-button__item`. An entry with an ⓘ sits in a `ui-menu-button__row`, as the export does when some questions cannot be exported. The export entry stays in the `export` live slot, so its link follows the filters after a live search. When the import popup closes, `admin-ui-kit-dialog-form.js` gives the focus to the menu's button, because the hidden entry cannot take it. Another list with several secondary actions (export, import, others) can use the same component. Checked in the real app: open/close, keyboard, import popup opens and the focus returns, export link after a live search.

Nhập Excel popup of the question list (2026-12-12, Owner request "chỉnh lại UIUX"): the popup is two columns, 800px (`data-modal-columns="2"`), instead of the three-column 1120px+ frame of the question form. A short rule sits under the title: "Mỗi dòng trong tệp là một câu hỏi hoặc một ngữ liệu, tối đa :max dòng". The three things to know form a numbered list in one info box (`ui-banner--info`), with "Tải file mẫu" on its right (under it on a narrow popup): the template, zipping media with the Excel file, and that one bad row stops the whole import. The file box is lower (72px). Once a file is chosen it shows the file name with a solid primary border and "Bấm hoặc kéo tệp khác vào để đổi". Danh mục carries an ⓘ saying that the category and status chosen apply to every question and passage of the file. The old single paragraph `LF_assessment_question_import_help` was replaced by `_lead` and three `_step_*` strings. Shared fix found on the way: on a phone (popup container ≤460px) every popup now falls to one column. Before, the "3 → 2 columns" rule had the stronger selector and kept 3-column popups at 2 columns, which cut off select labels. Checked in the real app at 1440px and 400px (layout, chosen-file state, one column on a phone, Excel menu on a phone).

Excel menu on the Ngữ liệu list (2026-12-12, Owner decision): `/admin|teacher/assessments/passages` has the same "Excel" menu button. "Nhập Excel" opens the question import popup (`questions.import.create`; its file takes Ngữ liệu rows with their questions), and the list reloads after an import. "Xuất Excel" (`passages.export`, live slot `export`) gives the passages of the current filters that the user may change, in the list order, each Ngữ liệu row followed by its questions, in the template columns, at most 5000 rows. A file exported there can be imported again.

Excel menu on the Tiêu chí chấm list (2026-12-12, Owner decision): `/admin|teacher/assessments/rubrics` has the same "Excel" menu button. Its "Nhập Excel" popup (`rubrics/import-dialog.blade.php`) has the layout of the question import popup: two columns, the file rule under the title, three numbered points with "Tải file mẫu", the file box, then Danh mục (ⓘ) and Trạng thái (Đang dùng / Đã lưu trữ). It takes only .xlsx or .csv, with no .zip. The file format and the rules are in `docs/quality/LF-List-Excel-Export-Proposal.md`.

Kiểm tra forms, tabs and lists against the kit (2026-12-22, Owner approved the 13 fixes): shared rules first. The page-size select of every list pads 5px, so "10 / trang" is no longer cut. A select that is off is grey all over (`.ux-combo__control:has(> input:disabled)`). Two cards in a row of a `.lf-admin-ui--list` page are 16px apart (`.mk-section:not([hidden]) + .mk-section`; the hidden panel of a tab leaves no gap, a page with its own grid gap keeps it). `data-ui-all-value="<value>"` on a `data-ui-kit-select` names the option that filters nothing though its value is not empty; the field then reads grey, as the other filters do ("Tất cả người chấm"). In the module: the question, passage and quiz lists keep a content column of ~200px (`.ui-asm-table--bank`, min 920px) and scroll sideways on a narrow card; Đề / Bài tập, Giao bài and Kết quả share their widths out again with 12px cells; number columns are centred; row icons sit on the middle of their input; Nhân bản, Thêm học viên, Cộng giờ and Cho làm lại are 800px popups; every form that saves says "Xác nhận".

Kiểm tra on phone and tablet (2026-12-22, Owner request: every screen, tab, list, popup and form on the three devices). Shared: `.ui-result-tabs` and `.ui-quiz-tabs` stay on one line at 640px and below and slide sideways, with the open tab brought into view by `admin-ui-kit-controls.js`; one or two buttons in a `.ui-summary-head` stay side by side above 640px and the title gives way; a split upload tile pair keeps its 10px gap whatever the length of the hint; the confirm button of `.lf-confirm-dialog` is `#485cc7`, as in the popups. In the module: Sửa luật shows each line as a card with labelled boxes (`data-label`) at 1024px and below; "Dùng cho việc gì" becomes stacked rows, Ghép tự động and Thang xếp loại fit the popup at 640px and below; in the question form (460px container) Đúng / Sai go under their statement and the kinds of a blank under its name. `.ui-asm-table--even` with `.ui-asm-col-figure` is the statistics table that has one text column and equal figure columns. Wide lists still scroll sideways inside their card on a tablet: the questions of a quiz or passage keep at least 800px and Ghi danh 1000px, so no text column is squeezed.

Khóa học menu against the kit (2026-12-23, Owner approved the 15 fixes; Template, Sản phẩm, Thư viện Media, Danh mục, Đầu ra & năng lực, on three devices). Shared: a page tab row with `ui-slide-tabs` stays on one line at 1024px and below and slides sideways, the open tab brought into view by `admin-ui-kit-controls.js`; a card head button never breaks (its group carries `mk-table-top__actions`), and a count beside the title goes under it on a phone; `mk-count-cell` is centred everywhere (it was right-aligned outside Kiểm tra); a checkbox with help is a `.ui-check-line`: the label, then `<x-info-tip>` outside it; a plain element with a hint takes `ui-tip` plus `data-tooltip`, not the browser's `title`. Exceptions that keep `title`: a name cut with an ellipsis in a picker, and the tile and buttons of a media slot (the tile clips its content). In the module: every Template tab shows the Template's name and status under the page title (`.ui-template-identity`); every popup form saves with "Xác nhận"; the filters read "Từ khóa: …", "Trạng thái: …", "Hiển thị: …", "Loại: …" (the product list hides archived products until asked, so its idle status reads "Trạng thái: Chưa lưu trữ"); the lesson popup is 800px; the static help of the product popup sits behind i-tips, only locks and states stay as captions; the teachers tab has STT and one add button; "Sẵn sàng xuất bản" is not shown when there is nothing to publish; the back link names the page it opens.

Enrollment pages against the kit (2026-12-23, Owner approved the 18 fixes): the bulk actions of `/admin/course-enrollments` open a native `<dialog class="ui-modal" data-columns="1">` (the old `admin-modal` popup and its CSS are gone), every popup there saves with "Xác nhận", and a greyed-out action says why by `data-tooltip` (nothing selected, or what the selection must be). Product names wrap inside their column. The enrollment date of the create page and of the edit popup is `<x-ui-date-input time>`. The Enrollment code is written `ENR-000059` on these pages through `App\Support\EnrollmentCode`; the list shows it and the search reads `ENR-000059`, `#59` or `59`, a phone number, and `%` or `_` literally. On a phone the wizard's bottom bar hides the pair meter until 80 pairs.

Class pages against the kit (2026-12-23, Owner approved the fixes): `/admin/course-cohorts` lists teacher, period and students in fixed-width columns (`ui-cohort-list`). No native `title` hint is left on the class pages: an element that is not a control takes `ui-tip` + `data-tooltip` (weekday, session count, "Buổi bù", "Đã sửa ngày", the marks of the schedule calendar, whose hints open inwards); a locked tab explains itself in the line under the tabs, on hover too. The popup that cancels a session offers "Quay lại", so its two buttons cannot be confused. A popup opened from a panel head does not inherit that head's `nowrap`.

Quản trị menu against the kit (2026-12-24, Owner approved the 21 fixes; dashboard figures left for later). Shared: a popup or inline form that can lose typed work asks "Bỏ thay đổi chưa lưu?" on Hủy, × and Esc, and opens clean the next time (`window.lfGuardedDialog`, `resources/js/guarded-dialog.js`, for a dialog already in the page; popups loaded by the dialog-form script already did). A form `reset` now also restores the kit date field and the kit select. Icons: `lock` / `lock-open` mean Khóa / Mở khóa, `key-round` means Đặt lại mật khẩu. In the module: `/admin/users` uses `ui-slide-tabs` and fixed columns (`ui-user-list`); between 600px and 960px of card width the columns narrow so the actions stay in sight without sideways scrolling, and Phân quyền does the same (`ui-teacher-permission-list`, up to 860px). Lock and unlock are a row button with the confirm dialog. The language choice of the account page is a kit select, and every save button reads "Xác nhận".
