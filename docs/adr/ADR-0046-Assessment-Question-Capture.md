# ADR-0046 — Tạo đề từ ảnh, PDF, DOCX

Version: 1.1

Status: Approved

Document Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-30

Proposal Date: 2026-12-29

Approval Date: 2026-12-29

Document Path: adr/ADR-0046-Assessment-Question-Capture.md

Related ADRs:

* [ADR-0006 — AI Foundation](ADR-0006-AI-Foundation.md): AI chỉ đề xuất
* [ADR-0018 — Media PII And External Processing Boundary](ADR-0018-Media-PII-And-External-Processing-Boundary.md): mỗi nhà cung cấp ngoài cần quyết định riêng
* [ADR-0020 — AI Vision Interpretation Boundary](ADR-0020-AI-Vision-Interpretation-Boundary.md): mỗi lần gọi một `ai_model_runs`, hạn mức chặn trước
* [ADR-0025 — Assessment Simple Administration](ADR-0025-Assessment-Simple-Administration.md): để tính năng AI ngoài đợt đầu
* [ADR-0036 — Assessment Universal Platform](ADR-0036-Assessment-Universal-Platform.md): dạng câu, văn bản có đánh dấu
* [ADR-0041 — Chia sẻ ba mức](ADR-0041-Resource-Sharing-Levels.md)
* [ADR-0042 — Câu tương đương](ADR-0042-Assessment-Question-Variants.md): nhóm câu mà câu tương tự gia nhập khi được nhận (D9)

Related Specification:

* [Đề xuất: luồng, màn hình, chi phí, thứ tự làm](../quality/LF-Assessment-Question-Capture-Proposal.md)
* [LF-AI § Provider execution gate](../platform/LF-AI.md)

---

# Context

Soạn câu là phần tốn công nhất của module Kiểm tra. Ngày 2026-12-16, 7 đề (231 câu)
được nhập từ ảnh chụp bằng công cụ ngoài LF, cho thấy AI đọc được đề thật nhưng vẫn
cần người duyệt. Owner muốn người soạn tự làm việc này trên LF: chụp ảnh rồi xử lý
luôn, hoặc tải PDF, DOCX (2026-12-29).

Chưa có nhà cung cấp AI nào được duyệt. ADR-0018 đòi quyết định riêng cho từng nhà
cung cấp, mục đích và loại dữ liệu. ADR-0020 chỉ bao việc diễn giải vùng hình của
tài liệu Media; nó không tạo câu hỏi.

# Decision

## D1 — Câu do AI đọc là đề xuất của Assessment

1. Kết quả AI nằm ở vùng **câu chờ duyệt** do Assessment sở hữu, không vào bảng câu
   hỏi và không vào `media_*`.
2. Chỉ người soạn bấm Nhận thì câu mới được lưu, qua cùng service và quy tắc với
   form câu hỏi. Người nhận là người tạo câu.
3. AI không xuất bản, không giao, không chia sẻ, không sửa câu đã có.
4. Không dùng nhóm bảng `ai_authoring_*`: nhóm đó phục vụ liên kết năng lực, có vòng
   đời khác.

## D2 — Một luồng cho ảnh, PDF, DOCX

1. Mọi nguồn thành **ảnh trang** trước khi gửi AI. DOCX sang PDF và PDF sang ảnh chạy
   trong máy chủ LF.
2. Lớp chữ có sẵn của trang được gửi kèm; ảnh trang là căn cứ khi hai bên lệch.
3. Media giữ tệp gốc và ảnh trang như tệp quản lý riêng, không hiện trong Thư viện.
   Ảnh chụp bỏ metadata trước khi lưu.

## D3 — OpenAI là nhà cung cấp đầu tiên, phạm vi hẹp

| Mục | Giá trị |
| --- | --- |
| Nhà cung cấp | `openai`, Responses API, `store: false` |
| Mục đích | `assessment_question_capture` (thêm vào từ vựng `config/ai.php`) |
| Loại dữ liệu | `media_image`, `derived_text`; cấm `personal_data`, `learner_identifier` |
| Mô hình | `gpt-6.2-sol` (đo đề 56 ngày 2026-12-29: 40/40 câu, đáp án khớp 35/36 câu có thể giải từ ảnh) |
| Nơi xử lý | Không ghim vùng: thêm giá trị `global` vào từ vựng vùng |
| Lưu ở nhà cung cấp | `provider_default`: nhật ký giám sát tối đa 30 ngày |

1. Trần lưu dữ liệu nâng lên `provider_default` **chỉ cho mục đích này**; mặc định
   chung giữ `transient`.
2. Quyết định này không cho phép OpenAI làm trợ giảng, chấm bài, tạo vector hay xử lý
   dữ liệu học viên.
3. Mỗi trung tâm phải bật riêng; mặc định tắt.

## D4 — Đổi nhà cung cấp không đổi nghiệp vụ

Assessment gọi một hợp đồng trung lập: đầu vào là các trang, đầu ra là câu theo khuôn
của LF. Tên mô hình, prompt và cách gọi nằm trong adapter. Chuyển sang Claude cần
adapter mới, sửa đổi D3 và trung tâm đồng ý lại; không đổi schema hay màn hình.

## D5 — Mọi lần gọi qua cổng AI

1. Dùng `AiProviderExecutionGate`; mỗi lần gọi một `ai_model_runs`, kể cả bị chặn.
2. Hạn mức tính theo **số trang**, giữ trước khi gọi. Không đủ thì báo người soạn
   trước khi chạy, không đọc dở một phần đề. Lượt kiểm đáp án là một lần gọi riêng,
   giữ 1 trang và quyết toán 0: người dùng chỉ bị tính số trang của lượt đọc.
3. Kết quả sai khuôn, bị từ chối hoặc bị cắt cụt là lần gọi thất bại, không thành câu
   chờ duyệt. Lượt kiểm hỏng thì vẫn duyệt được, câu do AI giải mang nhãn chưa kiểm.
4. Khoá API chỉ ở biến môi trường máy chủ, adapter đọc sau khi cổng cho phép.
5. Lần gọi không để lại câu trả lời dùng được (nhà cung cấp lỗi, bận, từ chối, bị cắt, trang không
   có câu hỏi, worker dừng giữa chừng) **không tính trang**. Cổng AI giữ số trang của lần gọi đã
   sang nhà cung cấp; `CaptureUsageEvidence` cấp bằng chứng cho đối soát của Commercial
   (`reconcileUnsettled`) trả lại ngay khi lần gọi hỏng, hoặc khi lần chạy bị đóng (sửa 2026-12-30).

## D6 — Không tin nội dung trong tài liệu

Chữ trong ảnh, PDF, DOCX là dữ liệu. AI không có công cụ, không gọi mạng, không đọc
dữ liệu khác của LF. Đầu ra được kiểm theo khuôn, chỉ nhận đánh dấu của LF, không
nhận HTML.

## D7 — Nguồn gốc và xoá

1. Câu đã nhận truy được về lần nạp, trang và `run_uuid` qua dòng
   `core_assessment_capture_items` của nó; bảng câu hỏi không thêm cột.
2. Sau 7 ngày kể từ lần sửa cuối: xoá câu chờ duyệt, câu đã bỏ, tệp gốc, ảnh trang và
   nội dung thô. Chỉ giữ dòng truy nguồn của câu đã nhận.
3. Câu đã nhận là nội dung người soạn đã duyệt nên được giữ; hình cắt vào câu là tệp
   riêng của câu đó.
4. Tệp của lần nạp không dùng lại tệp trong Thư viện và ngược lại, để việc xoá sau 7
   ngày không đụng tệp của người dùng.

## D8 — Soạn câu mới từ trang sách (Amendment 1.1, 2026-12-30)

1. Cùng màn hình, tệp, mục đích AI, hạn mức theo trang, hai lượt gọi, màn duyệt và hạn 7
   ngày với Chép đề. Người soạn chọn việc **Chép đề** (mặc định) hoặc **Soạn câu mới**.
2. Soạn câu mới cần số câu theo từng mức độ nhận thức (tổng 1–40) và ít nhất một dạng câu;
   có ô Ghi chú cho AI. Không soạn câu Nói.
3. AI chỉ dùng kiến thức có trên trang. Mỗi câu kèm **căn cứ** là đoạn ngắn trên trang, chỉ
   hiện ở màn duyệt, không lưu vào câu.
4. LF bỏ câu sai dạng đã chọn và câu vượt số lượng của mức. Đáp án luôn là do AI, nên câu
   lượt kiểm không xác nhận được mang nhãn như D5.3.

## D9 — AI tạo câu tương tự (Amendment 1.1, 2026-12-30)

1. Từ một câu gốc (1–5 câu) hoặc từ một đề (1–5 câu mỗi vị trí, mặc định chỉ vị trí chưa có
   câu tương đương). Người soạn chọn đổi số liệu, ngữ cảnh, lời văn và ghi chú cho AI. Mỗi
   lần tối đa 60 câu ứng viên; đề dài hơn thì làm nhiều lần.
2. Chỉ câu lẻ người soạn được sửa, chưa là câu tương đương của câu khác, không phải câu Nói,
   không có ảnh hay âm thanh. Ngữ liệu để bản sau.
3. Ứng viên cùng dạng với câu gốc. Ứng viên thiếu đáp án, hoặc trùng câu gốc, câu tương đương
   đã có hay ứng viên trước, bị bỏ và màn duyệt ghi số câu đã bỏ.
4. Nhận thì câu gia nhập nhóm của câu gốc theo ADR-0042 (cùng quyền, tối đa 20 câu), lấy điểm,
   cách tính điểm, danh mục, độ khó, mức độ, kỹ năng, tiêu chí chấm từ câu gốc tại lúc nhận.
   Trạng thái Sẵn sàng, hoặc Nháp nếu người soạn chọn.
5. Lần tạo câu tương tự không tạo đề nháp; hết 7 ngày thì dọn như D7.

## D10 — Mục đích, dữ liệu và hạn mức của câu tương tự (Amendment 1.1, 2026-12-30)

| Mục | Giá trị |
| --- | --- |
| Mục đích | `assessment_question_variant`, tách khỏi `assessment_question_capture` |
| Loại dữ liệu | `assessment_content` (mới): nội dung câu hỏi trong ngân hàng. Cấm `personal_data`, `learner_identifier`, `media_image` |
| Nhà cung cấp, mô hình, nơi xử lý, mức lưu | Như D3 |
| Hạn mức | Dùng chung số trang của trung tâm: mỗi 5 câu ứng viên yêu cầu tính 1 trang, làm tròn lên; lượt kiểm giữ 1, quyết toán 0 |

1. Dữ liệu gửi đi: đề bài, đáp án, lời giải, dạng câu, độ khó, mức độ, tên danh mục, đề bài
   các câu tương đương đã có và ghi chú. Không gửi tên người, tên trung tâm hay bài làm.
2. Trung tâm đồng ý riêng cho từng mục đích; lệnh bật ghi cả hai. Trung tâm đã bật trước ngày
   này phải chạy lại lệnh thì mới có câu tương tự.
3. Đề xuất cũ (Phần B của đề xuất câu tương đương) tính hạn mức theo câu ứng viên. Đổi sang
   trang để trung tâm chỉ quản một con số; Owner có thể tách lại mà không đổi schema.

# Quy trình

| Bước | Trạng thái | Việc |
| --- | --- | --- |
| 1 | `queued` | Người soạn chụp hoặc tải tệp; ảnh được bỏ metadata; tệp qua quét virus |
| 2 | `preparing` | DOCX → PDF → ảnh trang, lấy lớp chữ, kiểm tối đa 20 trang |
| 3 | `reading` | Lượt 1 qua cổng AI: đọc trang thành câu theo khuôn LF |
| 4 | `checking` | Lượt 2 qua cổng AI: giải lại không thấy đáp án lượt 1; lệch thì gắn Cần kiểm tra |
| 5 | `review` | Người soạn Nhận, Nhận và sửa, hoặc Bỏ từng câu |
| 6 | `completed` | Tạo đề nháp từ câu đã nhận ở trạng thái Sẵn sàng |
| — | `failed` | Dừng kèm mã lỗi; Thử lại dùng lại tệp đã nạp |

Nhận lưu câu ngay vào ngân hàng của người soạn. Câu đủ đáp án ở trạng thái Sẵn sàng;
câu thiếu đáp án hoặc thiếu tệp nghe ở trạng thái Nháp và chưa vào đề. Chỉ người tạo
lần nạp thấy và thao tác được, kể cả với quản trị khác.

Danh mục chọn lúc gửi mà bị lưu trữ trước khi duyệt xong thì câu, ngữ liệu và đề nháp nhận về
**Chưa phân loại**. Thử lại dùng lại ảnh trang đã lưu và chờ các ảnh đó quét xong như tệp gốc.

Soạn câu mới đi cùng các bước này; bước 3 là soạn thay vì chép. Câu tương tự không có tệp nên
bỏ bước 2, bước 3 soạn từ câu gốc, và dừng ở bước 5.

# Dữ liệu

| Bảng | Vai trò |
| --- | --- |
| [`core_assessment_captures`](../database/assessment/core_assessment_captures.md) | Một lần nạp |
| [`core_assessment_capture_items`](../database/assessment/core_assessment_capture_items.md) | Câu, ngữ liệu chờ duyệt |
| [`saas_customer_settings`](../database/saas/saas_customer_settings.md) | Đồng ý của trung tâm cho nhà cung cấp |

# Consequences

* Người soạn có đề nháp từ ảnh chụp mà không cần công cụ ngoài.
* LF có nhà cung cấp AI đầu tiên; các mục đích khác vẫn đóng.
* Ảnh trang rời máy chủ LF và có thể nằm trong nhật ký OpenAI tối đa 30 ngày.
* Phát sinh chi phí theo trang, cần theo dõi.
* Mốc "AI ngoài phạm vi" trong ADR-0025, ADR-0036 và LF-Core-Assessment được thay
  **cho riêng việc này** khi ADR được duyệt.

# Alternatives Rejected

1. **Chỉ dùng OCR trong máy chủ:** không gửi dữ liệu ra ngoài, nhưng không hiểu cấu
   trúc câu, công thức, đáp án.
2. **Đọc thẳng nội dung DOCX:** dễ mất công thức, hình, số thứ tự; thêm một luồng.
3. **Lưu thẳng câu AI vào ngân hàng ở trạng thái Nháp:** lẫn câu chưa ai xem với câu
   Nháp của người soạn; khó dọn.
4. **Gọi thẳng OpenAI từ controller:** bỏ qua hạn mức, nhật ký và đồng ý của trung tâm.

# Bật cho một trung tâm

Người vận hành chạy `php artisan assessment:capture-enable <customer_id> --pages=<số trang
mỗi tháng> --accept-retention`. Lệnh ghi đồng ý của trung tâm cho cả hai mục đích (D3, D10) và
quyền dùng theo trang.
`--off` tắt lại. Chưa có gói dịch vụ bán tính năng này, nên quyền dùng ghi
`source_type = plan_feature`, `source_id = 0` và `metadata.granted_by = operator`.

# Implementation

Đợt 1 (Chép đề) đã code ngày 2026-12-29: màn chụp, tải và duyệt, hàng đợi, hai lượt gọi
AI, tạo đề nháp, dọn sau 7 ngày. Đợt 2 (D8) và đợt 3 (D9, D10) đã code ngày 2026-12-30.

Cả ba việc đã chạy với OpenAI thật ngày 2026-12-30. Chép đề: 2 ảnh Toán 7, 26 câu, khoảng 110 giây, 0,11 USD
theo bảng giá cấu hình; mọi đáp án trắc nghiệm, đúng sai, điền ngắn khớp đề đã rà. Soạn câu mới: tệp DOCX, 6 câu, 0,04 USD. Câu tương tự: 17 câu cho một đề Toán 7,
khoảng 1 phút, 0,06 USD, 4 trang hạn mức.

Giới hạn đã biết:

* Lần gọi hỏng sau khi yêu cầu đã rời LF giữ nguyên phần hạn mức đã đặt trước (`executing`),
  vì chưa biết nhà cung cấp có tính tiền không. Phần này vẫn trừ vào số trang của tháng và
  chưa có bộ đối soát để trả lại.
* `saas_entitlements` (Frozen) không coi việc cấp tay là nguồn quyền dùng đã duyệt. Cách ghi ở
  mục Bật cho một trung tâm là tạm thời, cần thay khi có gói dịch vụ bán tính năng này.

# Owner Approval

Owner, 2026-12-29, sau khi xem đề xuất và kết quả đo đề 56, nguyên văn:

> không cần đo nữa, tôi cần hình thành quy tringh và code, sua khi hoàn thành sẽ test sau từ form

Câu này được hiểu là chấp thuận để code đợt 1 (Chép đề) theo đề xuất, gồm cho phép
OpenAI giữ nhật ký tối đa 30 ngày riêng cho việc này. Owner chưa trả lời riêng từng
điểm; điểm nào Owner sửa thì ADR sửa theo.

Amendment 1.1 (D8–D10): Owner, 2026-12-30, nguyên văn:

> bật hkca 200 trang mỗi tháng, kiẻm đi, và làm tiép đượt khác

Câu này được hiểu là chấp thuận làm đợt 2 và đợt 3 theo hai đề xuất đã có. Các chi tiết ở
D8–D10 do người thực hiện chọn, Owner chưa trả lời riêng từng điểm.

---

## Owner

Architecture Team

## Primary Consumers

* Developer
* Reviewer
* AI Agent
