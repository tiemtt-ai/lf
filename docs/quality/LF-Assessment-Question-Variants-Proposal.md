# LF Assessment Question Variants Proposal

Version: 1.0

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-16

Document Path: quality/LF-Assessment-Question-Variants-Proposal.md

---

# Mục đích

Đề xuất để Owner duyệt: **Câu tương đương** và **AI tạo câu tương tự**.

Mỗi lần làm lại đề, học sinh gặp đề **cùng số câu, cùng thứ tự dạng câu, cùng
điểm từng câu**, nhưng câu ở mỗi vị trí là một câu khác cùng dạng: đổi số liệu,
ngữ cảnh hoặc lời văn. Học sinh ôn được nhiều lần như gặp đề thật: dạng quen
nhưng nội dung mới.

Owner nêu nhu cầu ngày 2026-12-16 khi nhập đề cho hai học viên Trần Thuỳ Dung và
Trần Chí Thành (đề 49–59: Khoa học, Lịch sử, Địa lý, Công nghệ lớp 4; Toán 7,
Tiếng Anh 7).

Owner duyệt cả sáu điểm ngày 2026-12-16 ("Duyệt cả 6 điểm"). Nhà cung cấp AI cụ
thể cho Phần B (điểm 6) chưa chọn tại ngày đó; Phần B đã làm ngày 2026-12-30 theo
[ADR-0046](../adr/ADR-0046-Assessment-Question-Capture.md) D9, D10, với OpenAI.

---

# Hiện trạng

## Bốc câu mỗi lượt (ADR-0039) không dùng được cho nhu cầu này

Đã kiểm trên DB dev ngày 2026-12-16:

| Bốc câu mỗi lượt | Các đề đang nhập |
| --- | --- |
| Luật lọc theo Danh mục, Độ khó, Kỹ năng; **không giữ thứ tự dạng câu** | Mỗi đề chỉ có **1 danh mục**: luật không phân biệt được câu 1 với câu 2 |
| Không bốc Tự luận, Nói | Đề 53, 54 khoảng một nửa là Tự luận |
| Không bốc câu của ngữ liệu | Tiếng Anh 7 Practice Test có nhiều câu đọc hiểu theo bài đọc |
| Tối đa 20 dòng luật | Practice Test 40 câu |
| Không dùng cho Đề thi | Đề minh hoạ Toán 7, Practice Test đang để Đề thi |

Bốc câu mỗi lượt hợp với **luyện ngẫu nhiên theo chủ đề**. Nhu cầu ở đây khác:
**khung đề cố định, đổi câu ở từng vị trí**.

## Cái đã có để dùng lại

* **Nhân bản câu** (`questions.copy`): tạo bản sao câu lẻ của người bấm.
* Cơ chế lượt làm của ADR-0039: kho câu chụp vào phiên bản; bộ câu của lượt ghi
  vào `paper_order`; `AssessmentPaperOrder::apply` bỏ câu không thuộc lượt; ưu
  tiên câu chưa gặp; thống kê chỉ tính câu đã xuất hiện.
* AI: `AiProviderExecutionGate` (5 bước: allow-list, duyệt của tenant, quyền
  thương mại, giữ hạn mức, an toàn), `ai_model_runs` ghi vết mọi lần gọi.
  LF-AI ghi Assessment được có "Question suggestion". **Chưa có nhà cung cấp nào
  được bật**: allow-list `config/ai.php` rỗng; ADR-0018 chưa duyệt nhà cung cấp
  ngoài nào; Owner đã chốt phải có `saas_customer_settings` trước khi bật nhà
  cung cấp đầu tiên, và bảng này chưa có trên DB.

## Thực tế các hệ thống khác

Moodle (random question theo nhóm cho từng vị trí), Canvas (Question Group, bốc
1), Blackboard (Question Pool) làm được nhưng phải tạo nhóm cho từng vị trí, khá
cồng kềnh. Khan Academy, IXL: mỗi lần là câu khác cùng dạng. Các kỳ thi chuẩn
hoá dùng "họ câu" sinh từ câu mẫu. Điểm vướng chung: **công soạn câu tương
đương**; tính năng chỉ được dùng thật khi có ngân hàng sẵn hoặc công cụ sinh câu.

---

# Ai cần, dùng thế nào

| Đối tượng | Nhu cầu | Ví dụ |
| --- | --- | --- |
| Học sinh lớp 1–12, phụ huynh | Ôn đề cương học kỳ nhiều lần, không thuộc lòng đáp án | Đề cương Toán 7: câu 3 luôn là Điền đáp án ngắn về phân số, mỗi lần một phân số khác |
| Trường, giáo viên | Bài tập về nhà cùng khung, mỗi em một bộ câu, khó chép | Bài tập Khoa học lớp 4 |
| Trung tâm luyện thi | Đề luyện theo cấu trúc đề thi thật | Practice Test Tiếng Anh 7: bài đọc mỗi lần một bài khác cùng 5 câu hỏi |
| Trung tâm ngoại ngữ | Luyện dạng bài theo kỹ năng | Câu điền từ, đổi câu ví dụ và từ cần điền |

---

# Đề xuất

## Phần A — Câu tương đương

### A1. Câu gốc và câu tương đương ở ngân hàng

1. Một câu lẻ trong ngân hàng có thể có **câu tương đương**. Câu gốc cùng các câu
   tương đương của nó là một **nhóm tương đương**.
2. Câu tương đương phải **cùng dạng câu** với câu gốc. Độ khó, kỹ năng, danh mục
   mặc định chép từ câu gốc.
3. Câu tương đương là câu bình thường: có nội dung, đáp án, giải thích, ảnh, âm
   thanh, trạng thái Sẵn sàng; sửa, xoá, chia sẻ như câu khác.
4. Một câu tương đương không có câu tương đương của riêng nó (chỉ một tầng). Một
   nhóm tối đa **20 câu** (câu gốc + 19).
5. Nhóm nằm ở ngân hàng: dùng câu gốc ở đề nào thì đề đó cũng đổi được câu, không
   phải gắn lại từng đề.

Thao tác:

* Trên danh sách câu và form câu hỏi: nút **"Tạo câu tương đương"** (nhân bản câu
  thành câu tương đương rồi mở form để sửa số, lời văn) và **"AI tạo câu tương
  tự"** (Phần B).
* Form câu gốc có khối **"Câu tương đương (N)"** liệt kê các câu trong nhóm.
* Cột hoặc nhãn "có N câu tương đương" trên danh sách câu và trên tab Câu hỏi của
  đề.
* Gắn câu có sẵn vào nhóm: chọn câu cùng dạng, bấm "Đặt làm câu tương đương của…".
  Bỏ khỏi nhóm thì câu trở thành câu lẻ thường.

### A2. Ngữ liệu tương đương

1. Ngữ liệu (bài đọc, bài nghe) cũng có **ngữ liệu tương đương**. Đơn vị đổi là
   **cả ngữ liệu cùng các câu của nó**.
2. Ngữ liệu tương đương phải có **cùng số câu, cùng dạng câu theo đúng thứ tự**
   với ngữ liệu gốc. Không khớp thì không vào kho khi xuất bản, có báo rõ.
3. Thao tác giống A1: "Tạo ngữ liệu tương đương" nhân bản ngữ liệu cùng các câu
   để sửa.

### A3. Đề dùng câu tương đương

1. Đề **Câu cố định** soạn như hôm nay. Không có công tắc mới trên đề: câu nào có
   nhóm tương đương thì vị trí đó tự đổi câu mỗi lượt; câu nào chưa có thì giữ
   nguyên. Người soạn bổ sung dần được.
2. Tab Câu hỏi ghi tổng: **"12/16 vị trí có câu tương đương; mỗi lượt đổi câu ở 12
   vị trí."**
3. Điểm, thứ tự, phần (section) theo vị trí của đề như hôm nay. Mọi câu trong một
   vị trí cùng điểm của vị trí đó.
4. Đề Bốc câu mỗi lượt (ADR-0039) không dùng câu tương đương: hai cách giữ riêng.

### A4. Xuất bản

1. Xuất bản chụp vào phiên bản **mọi câu dùng được của từng nhóm**: Sẵn sàng,
   trong phạm vi người đang soạn (như Thêm câu hỏi), tệp đã sẵn sàng, đáp án hợp
   lệ. Mỗi câu chụp mang **số vị trí** và điểm của vị trí.
2. Câu gốc luôn vào kho (như hôm nay). Câu tương đương không dùng được thì bỏ qua,
   không chặn xuất bản; tab Xuất bản ghi "Vị trí 5: bỏ 2 câu tương đương chưa Sẵn
   sàng".
3. Kho một phiên bản tối đa **2.000 câu** (bằng ADR-0039).
4. Câu tương đương thêm sau khi xuất bản chỉ vào đề khi xuất bản lại; tab Xuất bản
   báo "Ngân hàng có thêm 8 câu tương đương chưa có trong phiên bản".

### A5. Học viên làm bài

1. Bắt đầu lượt làm: ở mỗi vị trí chọn một câu trong nhóm của vị trí đó, ghi vào
   `paper_order`. Làm tiếp, tải lại, đổi máy: cùng bộ câu.
2. **Ưu tiên câu chưa gặp** trong các lượt trước của cùng học viên trên cùng đề;
   gặp hết thì chọn câu **gặp lâu nhất**. Luôn bật.
3. Trộn câu, trộn lựa chọn (D10.6) áp dụng sau khi chọn câu, như hôm nay.
4. Lượt làm chỉ lưu, Kiểm tra, nộp câu trong bộ của nó (như ADR-0039 D4.4).
5. Xem thử của người soạn: mỗi lần mở chọn một bộ mẫu, có nút "Đổi bộ câu".

### A6. Điểm, kết quả, thống kê

1. Mọi lượt có cùng `max_score`, cùng số câu. Điểm đạt, Xếp loại, điểm chính
   thức, Kết quả học tập, Excel giữ cách tính.
2. Trang làm bài, kết quả, bài làm hiện đúng câu của lượt đó.
3. Chấm tay Tự luận: mỗi câu có tiêu chí chấm của nó, giáo viên chấm như hôm nay;
   trang chấm ghi "Câu tương đương của vị trí 4".
4. Thống kê: bảng **Theo vị trí** (gộp các câu tương đương: vị trí 3 – Điền đáp án
   ngắn, gặp 40 lần, đúng 55%) để thấy học sinh yếu ở dạng nào; mở một vị trí thấy
   từng câu, mỗi câu tính trên số lượt gặp nó.
5. Sửa đáp án sau khi thi (ADR-0036 1.8) áp dụng theo từng câu chụp như hôm nay.

### A7. Chế độ

1. Dùng cho **Luyện tập** và **Bài tập** (gồm Quiz trong khoá học).
2. **Đề thi**: mọi thí sinh cùng một đề, vị trí luôn dùng câu gốc; tab Câu hỏi ghi
   "Đề thi luôn dùng câu gốc". Đề minh hoạ, Practice Test dùng để ôn thì đặt chế
   độ Luyện tập. (Điểm cần Owner chọn.)
3. Chặng Bài thi tổ hợp: dùng câu gốc ở bản đầu (ngoài phạm vi).

## Phần B — AI tạo câu tương tự

### B1. Người soạn làm gì

1. Trên một câu: bấm **"AI tạo câu tương tự"**, chọn số câu (1–5) và cách đổi:
   ☐ Đổi số liệu ☐ Đổi ngữ cảnh, tên riêng ☐ Đổi lời văn, kèm ô **Ghi chú cho AI**
   (ví dụ "giữ số có hai chữ số", "dùng từ vựng Unit 3").
2. Trên đề: **"AI tạo câu tương tự cho cả đề"**, chọn số câu cho mỗi vị trí; mặc
   định chỉ vị trí chưa có câu tương đương. Đề 40 câu thì một lần bấm, xem duyệt
   một màn.
3. AI trả câu ứng viên trên **màn duyệt**: câu gốc bên trái, ứng viên bên phải,
   có đáp án và lời giải AI đưa ra. Mỗi ứng viên: **Nhận**, **Sửa rồi nhận**,
   **Bỏ**. Có "Nhận tất cả câu đã đánh dấu".
4. Nhận = lưu thành câu tương đương của câu gốc qua cùng service lưu câu hỏi của
   Assessment, trạng thái **Sẵn sàng** (người soạn đã xem). Có lựa chọn "Lưu
   nháp" để duyệt sau.
5. Không có gì tự vào đề hay tự xuất bản. AI chỉ đề xuất (ADR-0006, ADR-0017
   A3); người soạn quyết định.

### B2. AI được làm gì, không được làm gì

| Dạng câu | AI tạo câu tương tự |
| --- | --- |
| Trắc nghiệm một / nhiều đáp án, Đúng / Sai | Có: đổi đề bài, lựa chọn, đáp án đúng, giải thích |
| Điền đáp án ngắn, Đáp án số, Điền chỗ trống | Có: kèm đáp án chấp nhận và lời giải |
| Nối cặp, Sắp xếp | Có: đổi các cặp, các mục |
| Tự luận | Có: đề bài tương tự; dùng lại tiêu chí chấm của câu gốc |
| Nói | Không ở bản đầu (thường gắn âm thanh, ảnh) |
| Câu có ảnh, âm thanh | Không ở bản đầu: AI không đổi được ảnh, bài nghe cho khớp nội dung mới. Người soạn dùng "Tạo câu tương đương" và tự thay tệp |
| Ngữ liệu (bài đọc) | Bản sau (B-2): AI viết bài đọc mới cùng độ dài, trình độ, cùng số câu và dạng câu |

### B3. Chống sai

1. **Kiểm dạng dữ liệu**: ứng viên phải qua cùng kiểm tra của form câu hỏi (đủ
   lựa chọn, có đáp án đúng, khoá đáp án hợp lệ). Không qua thì bỏ, ghi "AI trả 1
   câu không hợp lệ, đã bỏ".
2. **Toán, đáp án số**: AI trả **lời giải từng bước** cùng đáp án. Màn duyệt luôn
   hiện lời giải. Với Đáp án số và Điền đáp án ngắn là số, LF gọi AI kiểm lại một
   lần độc lập (chỉ đưa đề bài, so đáp án); lệch thì gắn nhãn **"Cần kiểm tra"**
   và không cho "Nhận tất cả" câu đó.
3. **Trùng lặp**: ứng viên trùng nội dung câu gốc hay câu tương đương đã có thì bỏ.
4. Màn duyệt ghi rõ: "Câu do AI đề xuất. Hãy kiểm tra đáp án trước khi nhận."
5. Câu nhận từ AI ghi nguồn gốc (lần gọi trong `ai_model_runs`, phiên bản prompt)
   để tra lại. Học viên không thấy nhãn AI.

### B4. Dữ liệu gửi AI và chi phí

1. Chỉ gửi **nội dung câu hỏi** (đề bài, lựa chọn, đáp án, giải thích, dạng câu,
   độ khó, tên danh mục, ghi chú của người soạn). **Không gửi dữ liệu học viên.**
2. Đi qua `AiProviderExecutionGate` với purpose mới `assessment_question_variant`:
   allow-list, tenant bật xử lý ngoài cho purpose này, quyền thương mại, giữ hạn
   mức trước khi gọi. Không đủ điều kiện thì nút AI mờ đi, ghi lý do ("Trung tâm
   chưa bật AI", "Đã hết lượt AI tháng này").
3. Hạn mức tính theo **số câu ứng viên** mỗi tháng của trung tâm; màn bấm ghi "Còn
   N lượt tạo câu tháng này".
4. Ứng viên chưa duyệt giữ **7 ngày** cho người bấm, quá hạn tự xoá; câu đã nhận
   là câu thường của ngân hàng.

### B5. Điều kiện trước khi bật

Phần B cần nền AI chạy thật, hiện chưa có:

1. Owner chọn **nhà cung cấp và mô hình** (ví dụ Claude, OpenAI, Gemini), nơi
   chạy, chế độ lưu dữ liệu. ADR-0018 chưa duyệt nhà cung cấp ngoài nào: cần
   quyết định riêng (amendment ADR-0018 hoặc ADR mới).
2. Tạo `saas_customer_settings` (Owner đã chốt phải có trước nhà cung cấp đầu
   tiên), cấu hình quyền thương mại và hạn mức cho purpose mới.
3. Prompt template có phiên bản, ghi hash vào `ai_model_runs` (ADR-0006).

Vì vậy đề xuất làm **Phần A trước**, Phần B khi nền AI sẵn sàng. Phần A tự đứng
được: người soạn dùng "Tạo câu tương đương" thủ công.

## Ghi chú trên màn hình

| Nơi | Ghi chú |
| --- | --- |
| Khối "Câu tương đương" trên form câu | "Câu cùng dạng, khác số liệu hoặc lời văn. Mỗi lượt làm Luyện tập, Bài tập chọn một câu trong nhóm cho vị trí này; học viên được ưu tiên câu chưa gặp." |
| Tab Câu hỏi của đề | "12/16 vị trí có câu tương đương; mỗi lượt đổi câu ở 12 vị trí." Đề thi: "Đề thi luôn dùng câu gốc để mọi thí sinh cùng một đề." |
| Ngữ liệu tương đương | "Phải cùng số câu và cùng dạng câu theo thứ tự với ngữ liệu gốc." |
| Tab Xuất bản | Vị trí bỏ câu tương đương và lý do; số câu tương đương mới chưa vào phiên bản. |
| Nút AI | Tooltip: "AI đề xuất câu cùng dạng; bạn duyệt trước khi lưu. Không gửi dữ liệu học viên." Khi mờ: lý do. |
| Màn duyệt AI | "Câu do AI đề xuất. Hãy kiểm tra đáp án trước khi nhận." Nhãn "Cần kiểm tra" khi kiểm lại đáp án lệch. |
| Học viên: thẻ đề | "Mỗi lần làm, câu hỏi đổi nhưng cùng dạng và cùng cấu trúc đề." |
| "Dùng cho việc gì?" và guide nghiệp vụ | Phân biệt Câu tương đương (giữ khung đề) với Bốc câu mỗi lượt (bốc ngẫu nhiên theo luật). |

## Ngoài phạm vi

* Câu có tham số (số ngẫu nhiên, đáp án theo công thức).
* Câu tương đương ở chặng Bài thi tổ hợp và ở Đề thi.
* AI cho câu Nói, câu có ảnh hay âm thanh; AI viết ngữ liệu (để bản B-2).
* AI tự chấm hay tự xuất bản.
* Học viên tự chọn "làm lại đúng bộ câu cũ".

---

# Dữ liệu và schema (phác thảo để rà kiến trúc)

Có đổi schema; cần ADR, database docs, rà kiến trúc và kiểm migration trên
MariaDB 11.4 trước khi code.

| Bảng | Thay đổi | Ghi chú |
| --- | --- | --- |
| `core_assessment_questions` | `variant_of_id` BIGINT NULL, FK cùng `customer_id` tới câu gốc | NULL = câu gốc hoặc câu thường; chỉ một tầng |
| `core_assessment_passages` | `variant_of_id` BIGINT NULL, FK cùng `customer_id` | Ngữ liệu tương đương |
| `core_assessment_quiz_version_questions` | `slot_no` SMALLINT UNSIGNED NULL | Vị trí của câu trong kho; NULL ở phiên bản không có câu tương đương. Cân nhắc dùng chung `draw_line` thay cột mới khi rà kiến trúc |
| (AI) ứng viên chờ duyệt | Chưa chốt | Lựa chọn: bảng ứng viên riêng của Assessment, hoặc tái dùng nhóm bảng `ai_authoring_*`. Quyết ở bước rà kiến trúc Phần B |

* Bộ câu của lượt nằm trong `core_assessment_attempts.paper_order` có sẵn; đọc như
  phiên bản bốc câu (câu không có trong `paper_order` không thuộc lượt).
* Mọi truy vấn theo `customer_id`; nhóm tương đương không vượt tenant; câu trong
  kho chỉ lấy trong phạm vi người soạn.
* Dữ liệu có sẵn: mọi cột NULL, đề cũ chạy y như cũ.

---

# ADR và thứ tự làm

| Việc | Quyết định | Schema |
| --- | --- | --- |
| Phần A — Câu tương đương | ADR mới (dự kiến ADR-0042), liên quan ADR-0025, ADR-0036 D10.6, ADR-0039, ADR-0040, ADR-0041 | Có |
| Phần B — AI tạo câu tương tự | Amendment ADR-0018 hoặc ADR mới cho nhà cung cấp; purpose mới trong LF-AI | Có thể (ứng viên chờ duyệt, `saas_customer_settings`) |

Thứ tự:

1. Owner duyệt đề xuất → ADR Phần A + database docs → rà kiến trúc → migration
   (MariaDB 11.4) → code → test → LF-Core-Assessment, guide nghiệp vụ → thử
   trình duyệt (admin, giáo viên, học viên).
2. Song song: Owner chọn nhà cung cấp AI → quyết định ADR-0018 → nền AI chạy thật
   (`saas_customer_settings`, quyền thương mại, hạn mức) → Phần B.

---

# Rà hồi quy (LF-Regression-Audit)

Audit Level: **HIGH**: đụng ngân hàng câu, xuất bản, bắt đầu lượt làm, chấm,
thống kê; Phần B đụng AI và chi phí.

| Rủi ro | Cách giữ an toàn | Kiểm thử |
| --- | --- | --- |
| Đề thường đổi hành vi | Nhánh mới chỉ chạy khi phiên bản có câu mang `slot_no` | Bộ test Kiểm tra hiện có giữ nguyên |
| Lượt lệch số câu, lệch điểm | Một câu mỗi vị trí; điểm theo vị trí | Test nhiều lượt, nhóm 1 câu, nhóm đủ 20 |
| Ngữ liệu lệch cấu trúc | Kiểm cùng số câu, cùng dạng khi xuất bản | Test ngữ liệu tương đương không khớp |
| Đề thi bị đổi câu | Đề thi luôn dùng câu gốc | Test Đề thi có câu tương đương |
| Lộ câu chéo tenant, ngoài phạm vi | FK cùng `customer_id`, lọc phạm vi người soạn | Test tenant khác, giáo viên khác, câu chia sẻ |
| AI sai đáp án | Người soạn duyệt; lời giải; kiểm lại đáp án số | Test ứng viên không hợp lệ bị bỏ, nhãn "Cần kiểm tra" |
| AI gọi khi chưa được phép, vượt chi phí | Gate 5 bước, fail-closed | Test từng bước gate chặn, hạn mức đồng thời |

Lệnh tối thiểu sau khi làm: `php artisan test <tệp>`, `php artisan docs:lint`,
`php artisan schema:drift --docs-only`, kiểm migration trên MariaDB 11.4; thử
trình duyệt bằng admin, giáo viên, học viên (chặn submit khi thử).

---

# Việc cần Owner duyệt

1. **Câu tương đương ở ngân hàng** (nhóm theo câu gốc, một tầng, tối đa 20 câu,
   cùng dạng câu). Khuyến nghị: duyệt. Dùng lại được ở mọi đề.
2. **Không thêm công tắc trên đề**: vị trí có câu tương đương thì tự đổi câu mỗi
   lượt. Khuyến nghị: duyệt, vì đơn giản nhất cho người soạn.
3. **Chế độ**: Luyện tập và Bài tập; Đề thi luôn dùng câu gốc; đề ôn (Đề minh hoạ,
   Practice Test) chuyển sang Luyện tập. Khuyến nghị: duyệt.
4. **Ngữ liệu tương đương** trong bản đầu (cần cho đề Tiếng Anh). Khuyến nghị:
   duyệt.
5. **AI tạo câu tương tự** theo Phần B (duyệt trước khi lưu, không gửi dữ liệu
   học viên, hạn mức theo trung tâm), làm sau Phần A. Khuyến nghị: duyệt hướng.
6. **Nhà cung cấp AI** cho Phần B: Owner chọn, kèm quyết định theo ADR-0018.

*Owner duyệt cả sáu điểm ngày 2026-12-16 ("Duyệt cả 6 điểm"). Điểm 6: duyệt
hướng; nhà cung cấp và mô hình cụ thể chưa chọn, Phần B chờ lựa chọn này và
quyết định theo ADR-0018.*

*Phần A ghi thành [ADR-0042](../adr/ADR-0042-Assessment-Question-Variants.md)
(Approved 2026-12-16).*

---

End of LF-Assessment-Question-Variants-Proposal
