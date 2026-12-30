# LF Assessment Question Capture Proposal

Version: 1.0

Document Status: Review

Implementation Status: Not Applicable

Last Updated: 2026-12-29

Document Path: quality/LF-Assessment-Question-Capture-Proposal.md

---

# Mục đích

Đề xuất để Owner duyệt: **Tạo đề từ ảnh, PDF, DOCX**. Người soạn chụp đề thi, bài
tập hoặc trang sách ngay trên LF, hay tải tệp lên; LF đọc thành câu hỏi, người
soạn duyệt rồi có đề nháp.

Yêu cầu của Owner ngày 2026-12-29:

* chụp ảnh ngay từ LF và xử lý luôn, hoặc tải lên DOCX, PDF;
* bản đầu dùng OpenAI vì đã có tài khoản, sau này chuyển sang Claude.

Quyết định kiến trúc đi kèm:
[ADR-0046](../adr/ADR-0046-Assessment-Question-Capture.md) (Approved 2026-12-29; đợt 1 đã code).

---

# Hiện trạng

## Đã thử được gì

Ngày 2026-12-16, 7 đề lớp 7 (đề 53–59, 231 câu, cả Toán và Tiếng Anh) được nhập
từ ảnh chụp bằng Claude Code, ngoài LF. **OpenAI chưa được thử trên các ảnh này.**

| Gặp phải | Yêu cầu rút ra |
| --- | --- |
| Ảnh không in đáp án, AI phải tự giải | Ghi rõ đáp án có trong tài liệu hay do AI giải, kèm lời giải ngắn |
| Dấu khoanh trên ảnh là của học sinh, có chỗ sai | Không lấy dấu khoanh, chữ viết tay làm đáp án |
| Đề gốc có lỗi in | Chép đúng bản gốc, đánh dấu chỗ nghi lỗi, người soạn quyết định |
| Lượt rà cuối vẫn sửa 99 chỗ, có 2 câu hai đáp án đúng (gồm cả câu tương đương soạn thêm) | AI rà lần hai trước khi đưa duyệt |
| Phần Nghe không có âm thanh | Báo thiếu tệp, câu ở trạng thái Nháp |

Chưa thử: soạn câu mới từ trang sách giáo khoa.

## Dùng lại được

* 9 dạng câu, văn bản có đánh dấu (công thức, bảng, ảnh trong câu), ngữ liệu.
* `AssessmentQuestionService::save`, `AssessmentPassageService::save`: câu từ AI
  chịu cùng quy tắc như form; `AssessmentQuizDraftService::addQuestions`: đưa vào
  đề nháp.
* `CleanImage`: xoay đúng chiều, bỏ metadata (vị trí chụp), HEIC thành JPEG.
* `LocalDocumentProcessingProvider`: DOCX sang PDF (LibreOffice), PDF sang ảnh
  trang và lấy lớp chữ (Poppler), chạy trong máy chủ LF.
* `AiProviderExecutionGate`, `ai_model_runs`, sổ giữ hạn mức
  `saas_usage_reservations`.

## Còn thiếu

* Nhà cung cấp AI đầu tiên được duyệt (ADR-0018); allow-list `config/ai.php` rỗng.
* Bảng `saas_customer_settings`: có tài liệu, chưa có migration; Owner đã chốt phải
  có trước nhà cung cấp đầu tiên.
* Nơi giữ câu chờ duyệt, màn chụp, màn duyệt.

---

# Đề xuất

## 1. Đưa tài liệu vào

Nút **Tạo đề từ ảnh, tệp** ở danh sách Đề và danh sách Câu hỏi. Ai có quyền soạn đề
(quản trị; giáo viên có `assessment.authoring`) thì dùng được.

| Cách | Cách làm |
| --- | --- |
| **Chụp ảnh** | Điện thoại, máy tính bảng: mở camera sau, chụp liên tiếp nhiều trang. Máy tính có webcam: chụp trong popup |
| **Tải tệp** | Ảnh JPG, PNG, WEBP, HEIC; PDF; DOCX. Chọn nhiều tệp hoặc kéo thả |

1. Ảnh các trang hiện thành dải nhỏ: đổi thứ tự, xoay, chụp lại, bỏ trang.
2. Bấm **Xong** là LF xử lý luôn, không qua bước nào khác. Trang hiện tiến độ;
   rời trang thì việc vẫn chạy, xong có thông báo ở chuông.
3. Giới hạn một lần: **20 trang**, mỗi tệp 20 MB. Quá 20 trang thì chọn khoảng trang.
4. Ảnh quá mờ hoặc quá nhỏ: báo ngay ở trang đó để chụp lại, chưa tốn lượt AI.
5. Camera trong trang web cần HTTPS (hoặc `localhost`). Không mở được camera thì
   nút Chụp ảnh chuyển sang ứng dụng camera của máy.

**DOCX và PDF đi cùng luồng với ảnh chụp**: DOCX đổi sang PDF, mỗi trang PDF thành
một ảnh, tất cả trong máy chủ LF. Nhờ vậy công thức và hình giữ đúng như bản in, và
người soạn luôn đối chiếu được câu với trang gốc. Tệp có sẵn lớp chữ thì gửi kèm
chữ của trang để AI đọc dấu tiếng Việt chính xác hơn.

Phương án không chọn: đọc thẳng nội dung DOCX. Công thức MathType, hình vẽ, ô chữ
và số thứ tự tự động dễ mất, lại phải làm một luồng riêng.

## 2. Chọn việc cần làm

| Lựa chọn | Nghĩa |
| --- | --- |
| **Chép đề** (mặc định) | Chép đúng từng câu có trong tài liệu, giữ thứ tự, phần, điểm nếu có ghi |
| **Soạn câu mới** (đợt 2) | Soạn câu từ nội dung trang sách: chọn số câu, dạng câu, mức độ nhận thức |

Kèm: danh mục, tên đề. Không bắt chọn dạng câu khi Chép đề; AI nhận theo tài liệu.

## 3. AI đọc

1. Lượt 1: đọc các trang, trả danh sách câu theo khuôn dữ liệu cố định của LF.
2. LF kiểm từng câu bằng quy tắc của form (đủ lựa chọn, có đáp án, công thức hợp lệ).
3. Lượt 2: AI rà lại, tự giải độc lập và so đáp án. Lệch, hoặc có hơn một đáp án
   đúng, thì gắn nhãn **Cần kiểm tra**.
4. Hình vẽ trong đề: AI chỉ vị trí hình, LF cắt từ ảnh trang vào câu; người soạn
   chỉnh khung cắt được.
5. Bài đọc kèm câu hỏi thành Ngữ liệu và các câu con.
6. Chữ trong tài liệu chỉ là nội dung cần chép. Câu nào trong ảnh có vẻ ra lệnh cho
   AI thì không được làm theo.

## 4. Màn duyệt

Trang gốc bên trái, câu hỏi bên phải; bấm câu nào thì trang gốc cuộn tới chỗ đó.
Trên điện thoại hai phần thành hai tab.

* Nhãn đáp án: **Có trong tài liệu** hoặc **AI giải** (kèm lời giải).
* Nhãn cảnh báo: **Cần kiểm tra**, **Đọc chưa chắc**, **Nghi lỗi in**, **Thiếu tệp nghe**.
* Mỗi câu: **Nhận**, **Sửa**, **Bỏ**. "Nhận tất cả" bỏ qua câu có nhãn cảnh báo.
* **Tạo đề nháp**: câu đã nhận vào ngân hàng của người soạn, rồi vào đề nháp theo
  đúng thứ tự, phần, điểm. Có lựa chọn "Chỉ thêm vào ngân hàng".
* Không có gì tự xuất bản, tự giao hay tự chia sẻ.
* Câu chưa nhận giữ **7 ngày** rồi tự xoá cùng ảnh, tệp gốc.

## 5. Dữ liệu gửi đi

* Gửi: ảnh trang, lớp chữ của trang, tên dạng câu, mức độ. Không gửi tên trung tâm,
  tên người soạn, dữ liệu học viên.
* Màn chụp nhắc: "Chỉ chụp đề trắng, không chụp bài có tên học sinh."
* Theo [tài liệu của OpenAI](https://developers.openai.com/api/docs/guides/your-data)
  (đọc 2026-12-29): dữ liệu qua API không dùng để huấn luyện, trừ khi tự bật chia
  sẻ; **nhật ký giám sát giữ tối đa 30 ngày**; không lưu dữ liệu (ZDR) phải liên hệ
  OpenAI duyệt.
* Cổng AI của LF hiện chỉ cho nhà cung cấp giữ dữ liệu trong lúc xử lý
  (`max_retention_class = transient`), nên **OpenAI mặc định sẽ bị chặn**. Owner cần
  chọn, xem điểm duyệt 3.

## 6. Mô hình và chi phí

Giá theo [bảng giá OpenAI](https://developers.openai.com/api/docs/pricing), đọc
2026-12-29, USD cho 1 triệu token:

| Mô hình | Vào | Ra | Ước tính một đề 4 trang, 40 câu, hai lượt |
| --- | --- | --- | --- |
| `gpt-6.2-sol` | 2,00 | 10,00 | khoảng 0,4 USD |
| `gpt-6.1-terra` | 1,00 | 5,00 | khoảng 0,2 USD |

Ước tính giả định khoảng 56.000 token vào và 30.000 token ra. OpenAI không ghi cách
tính token ảnh cho hai mô hình này, nên phải đo ở Đợt 0.

Chặn chi phí ở hai nơi: hạn mức số trang mỗi tháng theo trung tâm trong LF, và giới
hạn chi tiêu của dự án trên trang OpenAI.

## 7. Đổi sang Claude sau này

Màn hình, dữ liệu và quy tắc duyệt chỉ biết khuôn dữ liệu của LF, không biết nhà
cung cấp. Đổi sang Claude gồm: viết adapter mới, thêm vào allow-list, trung tâm
đồng ý lại cho nhà cung cấp mới, chạy lại bộ đề mẫu. Câu đã nhận không bị ảnh hưởng.

LF gọi **Claude API**, không phải Claude Code; đó là tài khoản tính tiền riêng.

---

# Thứ tự làm

| Đợt | Việc | Xong khi |
| --- | --- | --- |
| 0 | Chạy ảnh của đề 53–59 qua hai mô hình OpenAI, so với 231 câu đã rà | Có số câu đúng, số câu phải sửa, chi phí thật; chọn được mô hình |
| 1 | Chép đề: chụp ảnh, PDF, DOCX, màn duyệt, đề nháp | Giáo viên tự làm trọn một đề trên điện thoại và máy tính |
| 2 | Soạn câu mới từ trang sách | Câu đúng nội dung trang, đúng mức độ đã chọn |
| 3 | AI tạo câu tương tự | [Phần B](LF-Assessment-Question-Variants-Proposal.md) đã duyệt hướng 2026-12-16 |

Đợt 0 chạy bằng script riêng, không đụng code hay DB của LF.

Ngoài phạm vi: chấm bài làm của học sinh từ ảnh, nhận chữ viết tay, tự tạo âm thanh
cho phần Nghe, học viên tự dùng.

---

# Rà hồi quy (LF-Regression-Audit)

Audit Level: **HIGH**: nhà cung cấp ngoài đầu tiên, schema mới, dữ liệu theo tenant,
chi phí.

| Rủi ro | Cách giữ an toàn |
| --- | --- |
| Gọi AI khi chưa được phép, vượt chi phí | Chỉ gọi qua cổng 5 bước; hết hạn mức thì báo trước khi chạy |
| Lộ khoá API | Chỉ nằm ở `.env` máy chủ; adapter đọc sau khi cổng cho phép; không vào log |
| Lộ tệp, câu chờ duyệt chéo tenant hoặc giữa giáo viên | Mọi truy vấn theo `customer_id` và người tạo |
| AI sai mà vẫn vào đề | Người soạn nhận từng câu; nhãn cảnh báo; không tự xuất bản |
| Tệp độc hại, DOCX quá lớn | Kiểm loại tệp thật, quét virus, giới hạn trang và dung lượng của Media |
| Bấm hai lần tạo hai đề, tính tiền hai lần | Một lần nạp có một mã; chạy lại dùng lại mã đó |
| Câu chép từ sách bị đưa ra công khai | Câu mới để riêng cho người soạn, không tự chia sẻ |

---

# Việc cần Owner duyệt

1. **Luồng**: chụp trên LF hoặc tải ảnh, PDF, DOCX → AI đọc → duyệt → đề nháp.
   Khuyến nghị: duyệt.
2. **OpenAI là nhà cung cấp đầu tiên**, chỉ cho việc đọc và soạn câu hỏi.
   Khuyến nghị: duyệt.
3. **OpenAI giữ nhật ký tối đa 30 ngày**: cho phép riêng việc này, với điều kiện chỉ
   gửi đề trắng. Khuyến nghị: duyệt; nếu không thì phải xin ZDR trước.
4. **Giới hạn**: 20 trang một lần, câu chưa nhận giữ 7 ngày. Khuyến nghị: duyệt.
5. **Đợt 0**: gửi ảnh của đề 53–59 sang OpenAI để đo. Khuyến nghị: duyệt, bỏ trang
   nào có tên học sinh.

---

End of LF-Assessment-Question-Capture-Proposal
