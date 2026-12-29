# Tài liệu nghiệp vụ module Kiểm tra

Version: 1.21

Document Status: Draft

Implementation Status: Implemented

Last Updated: 2026-12-22

Document Path: guide/LF-Assessment-Business-Guide.md

---

# 1. Mục đích

Tài liệu mô tả nghiệp vụ của module **Kiểm tra** theo đúng những gì đã có trên
code đến ngày 2026-12-04: ai làm được gì, theo trình tự nào, hệ thống áp dụng
quy tắc gì. Tài liệu dành cho người vận hành, đào tạo, hỗ trợ khách hàng và
người kiểm thử.

Tài liệu không mô tả bảng dữ liệu hay kiến trúc. Phần đó nằm ở các tài liệu ghi
ở [mục 16](#16-tài-liệu-liên-quan). Khi tài liệu này khác ADR hoặc
[LF-Core-Assessment](../core/LF-Core-Assessment.md) thì hai nguồn đó đúng.

Những gì chưa có trên code được gom ở [mục 15](#15-chưa-có).

Bản 1.1 (2026-12-02) cập nhật theo ADR-0036 Amendment 1.11–1.16: menu Giao bài,
Xem thử, Tạo câu mới trong đề, giáo viên theo lớp và đề chung, hủy lượt giao dừng
bài đang làm, điểm chính thức, Cộng giờ và Cho làm lại; bỏ Bộ khung và Mẫu đề,
form soạn luôn đủ mọi lựa chọn.

Bản 1.2 (2026-12-02): mọi mốc thời gian ghi ngày trước giờ; nhắc quá sớm báo giờ
được nhắc lại; nhắc theo hạn riêng của học viên được Cho làm lại.

Bản 1.3 (2026-12-02), sau khi rà toàn module: sửa lượt giao giữ giờ đã cộng;
đáp án chờ bài đang làm được Cộng giờ; hủy lượt giao đóng cả chặng Nói của học
viên đã hết lượt và hộp xác nhận báo số bài thi chờ thi Nói; không hủy được ca
đang hỏi thi; đề thành phần xét theo phiên bản đã xuất bản; ảnh lựa chọn chưa
sẵn sàng vẫn mở được form, chỉ nhận jpg, png, gif, webp và giữ ảnh cũ khi tệp
thay bị từ chối.

Bản 1.4 (2026-12-02), bốn việc Owner chốt sau khi rà: người vào lớp sau hạn của
Bài tập không khóa vẫn nhận bài; ghi danh của lượt giao chỉ người giao hoặc quản
trị hủy được; không đổi chế độ khi xuất bản lại lúc đề đang mở đăng ký hay đang
giao lặp lại; giáo viên Xem thử đề chung thấy bản đã xuất bản.

Bản 1.5 (2026-12-02), sửa 12 lỗi của lần rà toàn module: mỗi ô Điền chỗ trống
chỉ xuất hiện một lần trong câu; Kiểm tra giữ câu văn của câu Điền chỗ trống;
hết giờ thì dừng ghi âm và chờ tệp gửi xong rồi mới nộp; Quiz trong khóa đang
làm dở vẫn làm tiếp được khi bài học bị khóa lại; Đề thi đang mở đăng ký không
mở lại hay Cho làm lại lượt giao, Cho làm lại còn hạn thì chưa mở đăng ký được;
sửa đáp án giữ đáp án đã sửa khi Cho điểm tất cả và kết thúc được mà không thêm
đáp án; ca đã hỏi giữ giờ, ca đang hỏi giữ giám khảo; không Hẹn lại chặng Nói
của lượt giao đã hủy; xuất bản lại bỏ chặng Nói vẫn mở ca cho thí sinh đang chờ;
Nối cặp có hai vế phải trùng chữ chấm đúng cả hai.

Bản 1.6 (2026-12-03), sau khi rà các form: sửa đề mà đổi chế độ thì giữ cài đặt
đang có; giao lặp lại Đề thi bắt buộc có "Đóng sau giờ mở".

Bản 1.7 (2026-12-03), sau khi rà giao diện các form: danh mục không trùng tên
trong cùng danh mục cha và hiện cả đường dẫn; điểm của câu là điểm mặc định khi
thêm vào đề; bỏ âm thanh thì lời thoại bị xóa khi lưu; form cài đặt đề chia ba
nhóm và đổi tên các cách hiện kết quả; chọn đề khi giao bài hiện cài đặt của
đề; chấm lưu từng câu, có Thôi chấm / Gỡ người chấm; "Thang THPT" đổi thành
"Lũy tiến". Câu mới mặc định Sẵn sàng; form sửa câu ghi số đề đang
dùng; Xem trước hiện cả câu.

Bản 1.8 (2026-12-04), năm việc Owner chốt sau lần rà toàn module thứ hai
(ADR-0036 Amendment 1.17): giáo viên giao đề chung thấy và hủy ghi danh của lượt
giao mình; mở đăng ký xét chế độ của phiên bản đã giao; bài thi tổ hợp hiện điểm
từng chặng cả khi đáp án còn bị giữ; chấm câu gõ coi chữ số toàn chiều rộng và hai
cách đặt dấu (hòa / hoà) là một.

Bản 1.9 (2026-12-08): thêm [mục 2.1](#21-dùng-kiểm-tra-cho-việc-gì), hình thức, đối
tượng, kỳ thi và cách tổ chức mà module đáp ứng; popup "Dùng cho việc gì?" ở trang
Đề / Bài tập.

Bản 1.10 (2026-12-08): Bài thi tổ hợp có cách tính điểm chặng (Điểm gốc, Quy đổi
tỉ lệ, Theo bảng quy đổi), điểm liệt, cách tính tổng (cộng / trung bình, làm tròn)
— [mục 8](#8-bài-thi-tổ-hợp); cập nhật bảng kỳ thi ở mục 2.1.

Bản 1.12 (2026-12-10, ADR-0039): Luyện tập và Bài tập **Bốc câu mỗi lượt** — mỗi
lượt một bộ câu mới bốc từ ngân hàng theo luật ([mục 7.4](#74-trang-đề)); Thống kê
theo dòng luật ([mục 12.2](#122-quản-trị-và-giáo-viên)).

Bản 1.19 (2026-12-16, ADR-0042): **Câu tương đương** — Luyện tập, Bài tập giữ
khung đề, mỗi lượt đổi câu ở từng vị trí sang câu cùng dạng ([mục 7.4](#74-trang-đề)).

Bản 1.20 (2026-12-16): đồng hồ làm bài cảnh báo hai mức, cam khi còn 10 phút, đỏ kèm
"Sắp hết giờ" khi còn 5 phút.

---

# 2. Tổng quan

Kiểm tra là nơi trung tâm soạn câu hỏi, ghép đề, đưa đề tới học viên, chấm và
xem kết quả. Một đề dùng được theo ba cách:

* **Độc lập**: học viên tự đăng ký đề đang mở, hoặc được giáo viên giao.
* **Trong khóa học**: đề là một hoạt động Quiz của khóa.
* **Trong Bài thi tổ hợp**: đề là một chặng của bài thi nhiều chặng.

Luồng chung:

```text
Danh mục
↓
Câu hỏi, Ngữ liệu, Tiêu chí chấm
↓
Đề / Bài tập (bản nháp)
↓ Xuất bản
Phiên bản đề (không đổi nữa)
↓
Tự đăng ký · Lượt giao · Quiz trong khóa học · Chặng của Bài thi tổ hợp
↓
Học viên làm bài và nộp
↓
Máy tự chấm câu khách quan · Giáo viên chấm Tự luận và Nói
↓
Kết quả, Thống kê
```

Hai nguyên tắc xuyên suốt:

1. Học viên chỉ làm trên **phiên bản đã xuất bản**. Sửa câu hỏi hay bản nháp
   sau đó chỉ tới học viên khi xuất bản lại; bài đã làm giữ nguyên theo phiên
   bản cũ.
2. Giờ làm bài, số lượt và điểm do máy chủ quyết định. Đáp án không gửi cho học
   viên trước khi bài kết thúc.

## 2.1 Dùng Kiểm tra cho việc gì

Mục này giúp trung tâm chọn đúng hình thức cho từng việc. Chỉ ghi những gì đã có
trên code; phần chưa làm được ghi ở cột Lưu ý và ở [mục 15](#15-chưa-có).

Trong app, liên kết **Dùng cho việc gì?** cuối dòng mô tả của trang Đề / Bài tập
mở popup ba tab Hình thức | Đối tượng | Kỳ thi với cùng nội dung (rút gọn); sửa mục
này thì sửa cả chữ của popup. Ô ⓘ của Chế độ và popup Tạo bài thi tổ hợp có thêm
một vế "Dùng cho …".

**Theo hình thức**

| Hình thức | Dùng cho | Ví dụ |
|---|---|---|
| Luyện tập | Tự ôn, bấm Kiểm tra từng câu để biết đúng sai ngay; không tính vào Kết quả học tập | Ôn từ vựng, luyện dạng bài, đề ôn trước kỳ thi |
| Bài tập | Bài về nhà, bài sau buổi học; có hạn nộp, làm nhiều lượt | Bài tập về nhà tiểu học, bài tập chương, bài viết nộp ảnh hoặc tệp |
| Bốc câu mỗi lượt (cách lấy câu của Luyện tập, Bài tập) | Mỗi lượt là một bộ câu mới bốc từ ngân hàng theo luật (bao nhiêu câu, danh mục, độ khó, kỹ năng nào); không dùng cho Đề thi, Bài thi tổ hợp | Luyện từ vựng không lặp, bài tập về nhà mỗi em một đề, đề luyện ngắn mỗi ngày |
| Câu tương đương (Luyện tập, Bài tập câu cố định) | Giữ số câu, thứ tự dạng câu và điểm từng câu; mỗi lượt đổi câu ở từng vị trí sang một câu cùng dạng (đổi con số, ngữ cảnh, lời văn). Khác Bốc câu mỗi lượt: khung đề không đổi | Ôn thi nhiều lần với đề cùng cấu trúc đề thật, Toán đổi số, đọc hiểu đổi bài đọc |
| Đề thi | Bài kiểm tra một môn hoặc một kỹ năng, có giờ làm, khung giờ mở – đóng, trộn câu, ghi lại số lần rời trang | Kiểm tra 15 phút, 1 tiết, giữa kỳ, cuối kỳ, thi thử một môn |
| Bài thi tổ hợp | Kỳ thi nhiều phần làm liền trong một buổi, mỗi phần có giờ riêng; có phần tự chọn, giờ nghỉ, thi Nói theo ca với giám khảo | Thi thử THPT nhiều môn, đánh giá năng lực, thi thử 4 kỹ năng ngoại ngữ |
| Quiz trong khóa học | Kiểm tra cuối bài, cuối chương; đặt điều kiện Đạt để qua bài | Bài kiểm tra sau mỗi chương của khóa tự học hoặc lớp |

**Theo đối tượng**

| Đối tượng | Việc thường dùng | Dạng câu và công cụ hợp |
|---|---|---|
| Tiểu học (lớp 1–5) | Bài tập về nhà, kiểm tra cuối tuần, cuối kỳ | Trắc nghiệm có ảnh, Đúng / Sai, Điền chỗ trống (ô chọn), Nối cặp, Sắp xếp, câu có âm thanh |
| THCS, THPT | Kiểm tra thường xuyên và định kỳ, thi thử vào lớp 10, thi thử tốt nghiệp THPT | Trắc nghiệm, Đúng / Sai 4 ý chấm Lũy tiến, Đáp án số (phần trả lời ngắn của đề THPT), công thức toán và hóa học, Tự luận nộp ảnh bài giải; Mức độ nhận thức để lập ma trận đề |
| Luyện thi đại học | Đề thi thử tốt nghiệp, đánh giá năng lực / tư duy | Như THPT; Bài thi tổ hợp cho đề nhiều phần có phần tự chọn |
| Sinh viên | Kiểm tra giữa kỳ, cuối kỳ, bài tập nộp tệp | Trắc nghiệm, Tự luận nộp tệp (PDF, DOCX, ảnh), chấm theo Tiêu chí chấm |
| Trung tâm ngoại ngữ | Bài tập 4 kỹ năng, kiểm tra cuối khóa, thi thử chứng chỉ | Nghe giới hạn số lần nghe, Nói ghi âm có thời gian chuẩn bị, Viết chấm theo Tiêu chí chấm, chặng Nói hẹn giờ có giám khảo |

**Theo kỳ thi**

| Kỳ thi | Cách dựng | Lưu ý |
|---|---|---|
| Kiểm tra 15 phút, 1 tiết, giữa kỳ, cuối kỳ | Một Đề thi, giao cho lớp có giờ mở – đóng | Ghép tự động theo kỹ năng × độ khó khi soạn |
| Thi thử tốt nghiệp THPT (từ 2025) | Mỗi môn một Đề thi ba phần (trắc nghiệm, Đúng / Sai, trả lời ngắn); hoặc cả kỳ là một Bài thi tổ hợp: Toán, Văn là chặng cố định, môn chọn là chặng Tự chọn; mỗi chặng quy đổi về thang 10, điểm liệt 1 | Chặng "chọn 2 trong N" dùng chung một khoảng giờ; muốn mỗi môn chọn có giờ riêng thì làm hai chặng "chọn 1" với hai bộ đề nhân bản, hệ thống không chặn chọn trùng môn. Cả kỳ làm liền trong một buổi |
| Đánh giá năng lực / tư duy (HSA, TSA) | Bài thi tổ hợp, mỗi phần một chặng có giờ riêng, phần tự chọn là chặng Tự chọn, điểm quy đổi theo thang của kỳ thi; đề một buổi không chia giờ thì dùng một Đề thi nhiều phần | Quy đổi tỉ lệ; thang không tuyến tính thì dùng bảng quy đổi |
| Thi thử vào lớp 10 | Mỗi môn một Đề thi | Chưa gom các môn thi ở nhiều ngày thành một kỳ thi |
| Thi thử IELTS, VSTEP, Cambridge | Bài thi tổ hợp: Nghe → Đọc → Viết làm liền, Nói là chặng hẹn giờ có giám khảo; Nghe, Đọc theo bảng quy đổi ra band, tổng là trung bình làm tròn 0,5 | Người soạn tự dán bảng quy đổi; chưa xếp bậc (A1–C2) |
| Thi thử TOEIC Nghe – Đọc | Bài thi tổ hợp hai chặng, mỗi chặng theo bảng quy đổi (5–495), tổng là phép cộng | Người soạn tự dán bảng quy đổi |
| Kiểm tra đầu vào | Một Đề thi, mở đăng ký hoặc giao | Dùng Xếp loại để gắn trình độ theo điểm; xếp lớp vẫn do người làm |
| Thi học sinh giỏi nhiều vòng trong một buổi | Bài thi tổ hợp | |

**Theo cách tổ chức**

* **Thi tại lớp cùng giờ:** Đề thi giao cho lớp, Giờ mở – Giờ đóng; Cộng giờ cho
  từng học viên khi cần.
* **Làm ở nhà:** Bài tập có hạn nộp; giao lặp lại hằng tuần cho bài tập đều đặn.
* **Thi thử mở rộng:** mở đăng ký để học viên tự đăng ký (mỗi người một lần).
* **Trong khóa học:** Quiz là một hoạt động của bài học.
* **Thi Nói trực tiếp:** chặng Nói hẹn giờ, ca tại trung tâm hoặc trực tuyến.
* **Giám sát:** chỉ có trộn câu, trộn lựa chọn và ghi lại số lần rời trang; không
  có camera, không khóa trình duyệt. Kỳ thi quan trọng nên tổ chức trong phòng có
  giám thị.

---

# 3. Vai trò

| Vai trò | Làm được |
|---|---|
| Quản trị trung tâm | Quản lý Danh mục. Xem, sửa mọi câu hỏi, ngữ liệu, tiêu chí chấm, đề, ghi danh, lượt giao, kết quả của trung tâm. Giao mọi đề cho mọi lớp đang hoạt động và mọi học viên. Chấm mọi bài. |
| Giáo viên | Xem, sửa câu hỏi, ngữ liệu, tiêu chí chấm, đề do mình tạo; dùng thêm câu hỏi, ngữ liệu, tiêu chí chấm, đề được chia sẻ cho cả trung tâm hoặc cho mình (mục 6.6). Giao đề mình tạo và **đề chung** đã xuất bản (của quản trị hoặc giáo viên khác) cho lớp mình dạy (giáo viên chính hoặc giáo viên, không gồm trợ giảng) và học viên của các lớp đó. Thấy và chấm bài của đề mình tạo, đề mình được giao chấm, bài mình đang giữ, và bài của lượt giao cho lớp mình dạy. Làm giám khảo ca hỏi thi được phân. |
| Học viên | Xem đề đang mở đăng ký, tự đăng ký, nhận bài được giao, làm bài, đặt lịch thi Nói, xem kết quả của mình. |
| Khách | Xem danh sách đề đang mở đăng ký (chỉ thông tin giới thiệu). |

Giáo viên cần quyền trong nhóm quyền của mình:

* **Soạn và giao đề**: câu hỏi, ngữ liệu, tiêu chí chấm, đề, ghi danh, lượt
  giao; xem kết quả của đề mình.
* **Chấm bài**: được giao chấm, nhận chấm và chấm.

Giáo viên chỉ có quyền chấm vào thẳng trang Kết quả & Chấm bài. Giáo viên chỉ
có quyền soạn mở được bài làm của đề mình nhưng chỉ xem.

Phạm vi của giáo viên tính theo người tạo đề, cộng thêm theo lớp:

* Giáo viên của lớp thấy lượt giao cho lớp đó và mọi bài làm của lượt giao ấy
  (Kết quả & Chấm bài, Thống kê, Xuất Excel), dù đề do ai tạo; có quyền chấm thì
  chấm được. Học viên đã rời lớp vẫn tính theo lượt giao. Thôi dạy lớp thì mất
  phần xem theo lớp.
* Người tạo lượt giao thấy lượt giao đó và các bài làm của nó.
* **Đề chung** là đề đã xuất bản được chia sẻ cho giáo viên (mục 6.6): cả
  trung tâm hoặc người được chọn, của quản trị hay của giáo viên khác. Giáo viên
  giao, Xem thử và **Nhân bản** được đề chung; không sửa, xuất bản, lưu trữ, mở
  đăng ký hay sửa đáp án. Đề chung hiện ở danh sách Đề / Bài tập của giáo viên khi
  lọc Nguồn **Được chia sẻ với tôi** hoặc **Mọi nguồn** (chỉ có Xem thử và Nhân
  bản; Bài thi tổ hợp chỉ giao từ Giao bài), với tên, chế độ, thời gian, số câu
  của bản đã xuất bản, kể cả khi người tạo đang sửa bản nháp; và ở nhóm "Đề chung" trong ô chọn đề
  của hộp Giao bài.
* Đề chưa chia sẻ của người khác không dùng được.

---

# 4. Màn hình

Khu quản trị và khu giáo viên có mục **Kiểm tra** trên menu trái:

| Mục | Nội dung |
|---|---|
| Danh mục | Cây danh mục. Chỉ quản trị. |
| Câu hỏi | Ngân hàng câu hỏi, Nhập / Xuất Excel. |
| Ngữ liệu | Đoạn văn, bài nghe, video dùng chung cho một nhóm câu. |
| Tiêu chí chấm | Bộ tiêu chí cho câu Tự luận và Nói. |
| Đề / Bài tập | Danh sách đề, Bài thi tổ hợp, giao chấm. |
| Giao bài | Hai tab **Lượt giao** (mở sẵn) và **Ghi danh**. |
| Kết quả & Chấm bài | Ba tab **Tất cả bài làm**, **Chờ chấm**, **Thống kê**. |
| Lịch hỏi thi | Các ca thi Nói hẹn giờ. Chỉ hiện khi trung tâm đã có bài thi tổ hợp có chặng Nói hẹn giờ (kể cả bản nháp) hoặc đã có ca hỏi thi. |

Học viên dùng mục **Bài thi** trên website của trung tâm để xem và đăng ký đề,
và tab **Bài thi của tôi** (/my-courses?tab=exams) cho đề đã đăng ký hoặc được
giao (gồm cả Bài tập, Đề thi, Luyện tập). Từ 2026-12-15 trang "Bài kiểm tra của
tôi" (/assessments/my) gộp vào tab này; địa chỉ cũ dẫn sang đó. Thông báo hiện ở
chuông trên đầu trang. Mục **Đã kết thúc** gồm đề đã hết lượt và đăng ký đã hủy;
đăng ký hủy chưa làm lượt nào bị ẩn khi đề đó còn hiện ở chỗ khác (lượt giao hủy
rồi giao lại), đề chỉ còn bản hủy thì giữ một bản mới nhất. Trên thẻ đề, trạng
thái nằm thành nhãn nhỏ sau dòng số lượt: cam "Đang làm dở", xám cho "Lượt giao đã
hủy", "Hết lượt", "Đề đã ngừng"; thẻ hẹp thì nhãn xuống dòng. Chỉ cảnh báo (ví dụ đề
chưa mở, đã đóng) còn nằm trong ô màu riêng ngay trên hai nút. Đề làm được ngay
không có nhãn.
Trên điện thoại, đề có ảnh bìa hiện ảnh đầy chiều ngang thẻ; đề dùng ảnh mặc định
giữ ảnh nhỏ bên trái cạnh tên đề cho thẻ gọn (rà giao diện 2026-12-17).

---

# 5. Thuật ngữ

| Thuật ngữ | Nghĩa |
|---|---|
| Ngữ liệu | Nội dung dùng chung (bài đọc, bài nghe, video) cho nhiều câu hỏi con. |
| Phần | Một nhóm câu trong đề, ví dụ Nghe, Đọc. |
| Chỉ tiêu | Số câu, dạng câu, điểm mỗi câu gợi ý cho một phần. Không chặn. |
| Phiên bản | Bản chụp của đề lúc xuất bản. Không đổi. |
| Ghi danh | Quyền làm một đề của một học viên, kèm số lượt. |
| Lượt giao | Một lần giáo viên giao một đề cho một lớp hoặc một nhóm học viên, kèm giờ mở và hạn. |
| Lượt làm | Một lần học viên làm bài. |
| Điểm chính thức | Điểm của lượt cao nhất trong các lượt đã chấm xong; dùng khi học viên làm nhiều lượt. |
| Đề chung | Đề đã xuất bản được chia sẻ cho giáo viên; giáo viên giao, xem thử và nhân bản được. |
| Bài thi tổ hợp | Bài thi gồm nhiều chặng làm liên tiếp, mỗi chặng là một hoặc vài đề. |
| Lượt làm con | Lượt làm một đề thành phần bên trong Bài thi tổ hợp. |
| Tiêu chí chấm | Rubric: bảng tiêu chí và điểm cho câu chấm tay. |

---

# 6. Soạn nội dung

## 6.1 Danh mục

* Danh mục là cây nhiều cấp, có trạng thái bật / tắt. Chỉ quản trị quản lý;
  giáo viên chỉ chọn.
* Form danh mục gồm tên, danh mục cha, trạng thái, mô tả. Cùng một danh mục
  cha không có hai danh mục trùng tên. Form sửa ghi danh mục đang được bao
  nhiêu câu hỏi, ngữ liệu, đề, bộ tiêu chí chấm, danh mục con dùng. Danh mục
  còn được dùng thì không xóa được.
* Danh sách Danh mục xếp theo cây: danh mục cha trước, danh mục con thụt vào
  ngay dưới, cùng cấp xếp theo tên. Cột **Đang dùng** ghi số câu hỏi, ngữ liệu,
  đề, bộ tiêu chí chấm, danh mục con (hoặc "Chưa dùng"), cùng cách ghi với form
  sửa.
* Ô chọn danh mục ở mọi nơi hiện cả đường dẫn, ví dụ "Tiếng Hàn › TOPIK I".
* Lưu trữ: danh mục không chọn được cho nội dung mới; nội dung đã gắn vẫn giữ.
* Danh mục chỉ để sắp xếp và lọc. Form câu hỏi, ngữ liệu, đề, tiêu chí chấm
  không đổi theo danh mục: luôn đủ mọi dạng câu, mọi trường phân loại và mọi
  công cụ (công thức, âm thanh, ảnh trong lựa chọn, Số lần nghe, Chỉ ghi âm một
  lần). Trường nào không cần thì để trống.
* Danh sách Câu hỏi, Ngữ liệu, Đề / Bài tập hiện mọi nội dung người dùng được
  xem; lọc theo danh mục bằng ô lọc.

## 6.2 Câu hỏi

Chín dạng câu (Đáp án ngắn có thêm kiểu số):

| Dạng | Cách làm | Chấm |
|---|---|---|
| Trắc nghiệm một đáp án | Chọn một lựa chọn; 2–20 lựa chọn, không được có hai lựa chọn giống nhau | Máy |
| Trắc nghiệm nhiều đáp án | Chọn nhiều lựa chọn; 2–20 lựa chọn, không được có hai lựa chọn giống nhau | Máy |
| Đúng / Sai | 1–6 ý, mỗi ý chọn Đúng hoặc Sai | Máy |
| Điền đáp án ngắn | Gõ chữ; không phân biệt hoa thường, khoảng trắng thừa, chữ số toàn chiều rộng (１２), cách đặt dấu hòa / hoà | Máy, giáo viên sửa điểm được |
| Đáp án số | Gõ số (`0,5` hay `0.5`), có sai số cho phép | Máy, giáo viên sửa điểm được |
| Điền chỗ trống | Tối đa 20 ô trong đề bài, mỗi ô xuất hiện một lần; mỗi ô là ô gõ hoặc ô chọn (2–10 lựa chọn, không được có hai lựa chọn giống nhau) | Máy, giáo viên sửa điểm được |
| Nối cặp | 2–10 cặp, thêm tối đa 5 vế gây nhiễu | Máy |
| Sắp xếp | 2–10 mục, xếp bằng nút lên / xuống | Máy |
| Tự luận | Gõ chữ; có thể cho nộp tệp | Giáo viên |
| Nói (ghi âm) | Ghi âm trên trình duyệt hoặc tải tệp | Giáo viên |

Thông tin của một câu:

* Đề bài, lựa chọn, đáp án, giải thích, đáp án mẫu.
* Phân loại: Danh mục, Kỹ năng (Đọc, Nghe, Viết, Nói, Khác), Độ khó (Dễ, Vừa,
  Khó), Mức độ nhận thức (Nhận biết, Thông hiểu, Vận dụng, Vận dụng cao).
* Trạng thái: Bản nháp → Sẵn sàng → Lưu trữ. Chỉ câu Sẵn sàng thêm được vào đề.
* Câu mới mặc định Sẵn sàng; câu còn soạn dở thì chọn Bản nháp để lưu. Sửa một câu
  đang nằm trong đề thì form ghi số đề đang dùng: bản nháp của các đề đó đổi
  theo, đề đã xuất bản giữ câu cũ đến khi xuất bản lại.
  Câu đã vào một phiên bản đề chỉ lưu trữ được, không xóa.
* Cách tính điểm (xem [mục 11.1](#111-máy-tự-chấm)).
* Tùy chọn theo dạng: Giữ nguyên thứ tự lựa chọn (trắc nghiệm); Cho nộp tệp,
  giới hạn số từ hoặc ký tự (Tự luận); Ghi âm tối đa, Thời gian chuẩn bị (Nói);
  Tiêu chí chấm (Tự luận, Nói); Lời thoại (câu có audio; bỏ audio thì lời
  thoại cũng bị xóa khi lưu).
* Điểm của câu là điểm mặc định khi thêm vào đề; mỗi đề sửa được điểm riêng.
* Giới hạn độ dài: chọn đơn vị (từ / ký tự) rồi nhập Tối thiểu hoặc Tối đa,
  không quá 5.000 từ hoặc 20.000 ký tự. Chỉ nhắc học viên, không chặn nộp bài.
* Liên kết **Xem mẫu** trên form (bên phải nhãn Dạng câu) mở mẫu của dạng câu
  đang chọn: form đã điền một ví dụ cơ bản bên cạnh hình câu đó khi học viên làm
  bài, cách tính điểm, các tùy chọn và quy định của dạng đó, kèm liên kết tải
  hướng dẫn PDF 9 dạng câu.

Nội dung có định dạng:

* Đề bài, lựa chọn, giải thích, đáp án mẫu và nội dung ngữ liệu gõ được chữ
  đậm, nghiêng, gạch chân, chỉ số trên / dưới, công thức toán và hóa học, bảng.
  Có thanh công cụ, trình gõ công thức trực quan và Xem trước. Xem trước của
  câu hỏi hiện cả đề bài và các lựa chọn / ý / cặp / mục như học viên đọc.
* Ảnh của lựa chọn: nút Ảnh trong ô lựa chọn mở popup "Ảnh của lựa chọn …" với
  hai ô Tải lên | Thư viện, giống popup Ảnh của nội dung.
* Công thức trong lựa chọn trắc nghiệm: nút ∑ cuối mỗi ô lựa chọn (sau nút Ảnh)
  mở trình gõ công thức cho đúng lựa chọn đó (đã có công thức thì mở
  để sửa); lựa chọn có công thức hiện thêm dòng công thức đã vẽ (½, ¼…) dưới ô.
* Ảnh: tối đa 5 ảnh cho đề bài, đặt giữa chữ hoặc để dưới đề bài; mỗi lựa chọn
  kèm được một ảnh. Âm thanh: một tệp cho mỗi câu.
* Ảnh của lựa chọn nhận jpg, jpeg, png, gif, webp. Tệp thay bị từ chối thì câu
  không lưu và ảnh cũ giữ nguyên. Ảnh đang xử lý hay bị lỗi vẫn mở được form
  sửa: ô ảnh ghi "Ảnh đang xử lý" hoặc "Ảnh lỗi: bỏ ảnh rồi chọn ảnh khác".
* Ảnh, âm thanh tải lên ngay trong form hoặc chọn từ Thư viện Media. Quản trị
  chọn mọi tệp của trung tâm, giáo viên chọn tệp của mình hoặc được chia sẻ.
* Bài làm của học viên là chữ thường, không có định dạng.

## 6.3 Ngữ liệu

* Một ngữ liệu có tên, nội dung, tối đa 5 ảnh, một âm thanh, một video và các
  câu hỏi con.
* Trang chi tiết ngữ liệu cho thêm, sửa, xóa câu con và đổi thứ tự (↑ ↓ đổi
  ngay tại chỗ, không tải lại trang). Thứ tự này dùng khi thêm ngữ liệu vào đề;
  đề đã có ngữ liệu giữ thứ tự riêng. Giáo viên sở hữu ngữ liệu sửa được mọi
  câu con.
* Chỉ câu con Sẵn sàng vào đề cùng ngữ liệu. Trang chi tiết báo số câu chưa Sẵn
  sàng; chưa có câu nào Sẵn sàng thì ngữ liệu chưa thêm được vào đề.
* Khi thêm ngữ liệu vào đề, các câu con đi liền nhau trong một phần.
* Trạng thái như câu hỏi: Bản nháp → Sẵn sàng → Lưu trữ. Ngữ liệu mới mặc định
  Sẵn sàng như câu hỏi; chưa soạn xong thì chọn Bản nháp. Đề có ngữ liệu còn Bản nháp
  không xuất bản được.
* Câu con mới tự điền sẵn Danh mục, Kỹ năng, Độ khó của ngữ liệu; sửa được.
* Lời thoại chỉ có khi ngữ liệu có âm thanh; bỏ âm thanh thì lời thoại cũng
  bị xóa khi lưu.

## 6.4 Tiêu chí chấm

* Một bộ tiêu chí gồm tối đa 20 tiêu chí, mỗi tiêu chí có điểm tối đa. Bộ tiêu
  chí phân loại theo **Danh mục** và Kỹ năng, cả hai không bắt buộc; danh sách
  lọc theo tên, Danh mục, Kỹ năng và trạng thái.
* Danh mục để trống là bộ **dùng chung** cho mọi môn. Đường dẫn danh mục hiện
  dưới tên bộ. Lọc theo một danh mục chỉ ra bộ gắn đúng danh mục đó, không gồm
  danh mục con. Danh mục không giới hạn câu nào dùng bộ: câu thuộc danh mục nào
  cũng chọn được mọi bộ.
* Trên form câu hỏi, ô Tiêu chí chấm đưa lên đầu các bộ cùng danh mục với câu,
  rồi bộ dùng chung, rồi các bộ khác; đổi Danh mục của câu thì thứ tự đổi theo,
  bộ đang chọn giữ nguyên.
* Gắn vào câu Tự luận hoặc Nói. Khi xuất bản đề, tiêu chí được chụp vào phiên
  bản; sửa bộ tiêu chí sau đó không đổi bài đã làm.
* Giáo viên chấm từng tiêu chí. Điểm câu = tổng điểm tiêu chí ÷ tổng điểm bộ
  tiêu chí × điểm của câu. Học viên thấy điểm từng tiêu chí.
* Quản trị quản lý mọi bộ; giáo viên quản lý bộ của mình và dùng được bộ của
  quản trị. Bộ của quản trị có nút **Xem** (biểu tượng mắt) mở popup chỉ đọc:
  hướng dẫn chung và từng tiêu chí với điểm tối đa, mô tả cách cho điểm.
* Sửa một bộ đang gắn vào câu hỏi thì các câu đó đổi theo; form ghi rõ số câu
  đang dùng. Đề đã xuất bản giữ tiêu chí cũ đến lần xuất bản sau.

## 6.5 Nhập và Xuất Excel câu hỏi

* **Nhập Excel** nhận tệp .xlsx hoặc CSV theo tệp mẫu, tối đa 500 dòng, mỗi
  dòng một câu hoặc một ngữ liệu. Hệ thống kiểm hết rồi mới lưu: có một dòng lỗi
  thì không lưu gì và báo từng dòng lỗi.
* Nhập được cả chín dạng câu. **Sắp xếp**: ô Đáp án ghi mỗi mục một dòng, theo
  thứ tự đúng. **Nối cặp**: mỗi dòng `vế trái = vế phải`; dòng `= vế phải` là vế
  phải thừa; vế trái không chứa dấu `=`.
* **Ngữ liệu**: một dòng có Dạng câu = "Ngữ liệu", cột Ngữ liệu là tiêu đề, cột
  Đề bài là nội dung. Các câu ghi cùng tiêu đề ở cột Ngữ liệu là câu con, theo
  thứ tự dòng. Dòng Ngữ liệu phải nằm trên các câu con; hai dòng Ngữ liệu không
  trùng tiêu đề. Ngữ liệu luôn được tạo mới, không gắn vào ngữ liệu đã có.
* **Ảnh, âm thanh, video**: nén tệp Excel cùng các tệp thành một **.zip** rồi
  nhập tệp .zip. Cột Ảnh ghi tối đa 5 tên tệp (cách nhau bằng `;`), Âm thanh
  một tên, Video một tên (chỉ dòng Ngữ liệu). Tên phải có trong .zip; tệp trong
  .zip mà không dòng nào dùng cũng báo lỗi. Tệp lưu vào Thư viện Media của người
  nhập, cùng giới hạn như tải bằng form.
* Nội dung vẫn là chữ thường: công thức, chữ đậm, bảng, lời thoại ngữ liệu và
  ảnh trong từng lựa chọn soạn bằng form.
* Tệp mẫu luôn đủ cột. Tệp có dòng tiêu đề đúng tên cột của LF thì thiếu cột
  vẫn nhập được. Để trống Cách tính điểm thì câu tính Đúng hết.
* **Xuất Excel** xuất các câu đang thấy theo bộ lọc, tối đa 5.000 câu, cùng
  cột với tệp mẫu nên nhập lại được. Câu con đi sau dòng Ngữ liệu của nó; cột
  Ảnh, Âm thanh, Video để trống, nên câu nhập lại từ tệp xuất không có ảnh, âm
  thanh, video (gắn lại bằng form hoặc nhập kèm .zip). Câu trắc nghiệm quá 6 lựa chọn (A–F) hoặc có
  ảnh trong lựa chọn, câu Nối cặp có dấu `=` ở vế trái bị bỏ qua; số câu bỏ qua
  xem ở ⓘ cạnh nút Xuất Excel.

## 6.6 Ngân hàng chung của trung tâm

Một trung tâm dựng một ngân hàng câu cho nhiều giáo viên mà không phải chép tay.

* Mức chia sẻ chỉ đặt ở **một chỗ**: nút **Chia sẻ** trên trang danh sách (Câu
  hỏi, Ngữ liệu, Đề / Bài tập, Tiêu chí chấm) và nút Chia sẻ của từng tệp ở Thư
  viện Media. Form tạo, sửa không có mục Chia sẻ; lưu form không đổi mức. Tài
  nguyên mới ở Chỉ mình tôi; muốn chia sẻ thì tick dòng đó ở danh sách rồi bấm
  Chia sẻ.
* Câu hỏi lẻ và ngữ liệu có ba mức:
  * **Chỉ mình tôi** (mặc định): chỉ người tạo dùng; quản trị trung tâm vẫn thấy.
  * **Người được chọn**: tìm và tick một hoặc nhiều giáo viên của trung tâm.
  * **Cả trung tâm**: mọi giáo viên, kể cả người vào sau.
  Câu con của ngữ liệu theo ngữ liệu. Người nhận thêm ngữ liệu vào đề ở "Thêm câu
  hỏi", chỉ câu Sẵn sàng đi theo; ngữ liệu không vào Ghép tự động, Bốc câu và chưa
  nhân bản được; hộp Chia sẻ ngữ liệu ghi cả số câu đi theo. Chỉ chọn được giáo
  viên, vì quản trị đã thấy mọi thứ.
* Quản trị đặt mức cho mọi câu, ngữ liệu; giáo viên đặt cho của mình. Hộp
  **Chia sẻ** áp cho các dòng đã chọn hoặc mọi dòng theo bộ lọc hiện tại, mỗi
  lựa chọn ghi số dòng, nút **Áp dụng cho N câu** cũng vậy. Chọn đúng một dòng thì
  hộp mở ở mức đang đặt (đổi sang Theo bộ lọc vẫn giữ mức đó); áp cho nhiều dòng
  thì chưa chọn sẵn mức nào, phải chọn mức rồi mới bấm được. Chọn **Người được
  chọn** thì phải tick ít nhất một giáo viên nút mới sáng; mỗi giáo viên một dòng, ghi số lớp đang dạy và số chương trình học
  được phân công cạnh tên, email ở bên phải; giáo viên ít lớp, ít chương trình nhất đứng
  đầu, bận nhất ở cuối. Hộp
  Chia sẻ đề ghi thêm số đề chưa xuất bản (ví dụ "29 đề · 6 chưa xuất bản"), vì
  người nhận chỉ thấy đề đã xuất bản.
* Danh sách có ô lọc **Nguồn** (Mọi nguồn / Của tôi / Được chia sẻ với tôi; quản
  trị thấy Đang chia sẻ), cột Người tạo và nhãn: Cả trung tâm, N giáo viên, hoặc
  Được chia sẻ với tôi.
* Giáo viên với câu dùng chung của người khác: xem (form khóa, chỉ đọc), thêm vào
  đề (hộp Thêm câu hỏi có nhãn và lọc Của ai), Ghép tự động, Bốc câu mỗi lượt, **Nhân bản** thành câu của mình rồi sửa bản
  đó. Không sửa, xóa, đổi trạng thái, đổi mức chia sẻ; Xuất Excel chỉ lấy câu của
  mình; không thêm câu con vào ngữ liệu của người khác.
* Người tạo sửa câu dùng chung: bản nháp mọi đề đang có câu đổi theo, kể cả đề
  của giáo viên khác; đề đã xuất bản giữ bản cũ. Trang đề gắn nhãn chia sẻ cho
  câu đó.
* Thu hẹp hay thu hồi chia sẻ luôn được: câu đã nằm trong đề của giáo viên vẫn ở
  đó và vẫn xuất bản được; người mất quyền không thêm mới; đề Bốc câu không bốc
  câu đó từ lần xuất bản sau. Thông báo nói số đề của người khác còn giữ câu.
* **Đề** (cả Bài thi tổ hợp) và **Tiêu chí chấm** dùng cùng ba mức, đặt ở nút
  **Chia sẻ** của danh sách. Đề chỉ đến tay người nhận khi đã xuất bản; người
  nhận Xem thử, giao cho lớp mình và Nhân bản (câu riêng tư trong đề bị bỏ khi nhân
  bản); Bài thi tổ hợp thì người nhận chỉ giao. Tiêu chí chấm: người nhận xem và chọn cho câu tự luận, câu nói của mình.
  Danh sách có lọc Nguồn và nhãn như Câu hỏi.
* Đề và tiêu chí chấm mới, kể cả của quản trị, mặc định **Chỉ mình tôi**. Lúc
  chuyển sang cách mới, đề, Bài thi tổ hợp đã xuất bản và tiêu chí của quản trị
  nhận **Cả trung tâm** để giáo viên vẫn dùng như cũ. Đề thi thật nên đặt Chỉ mình
  tôi; lọc Nguồn "Đang chia sẻ" để xem các đề đang chia sẻ.
* Thư viện Media dùng cùng ba mức. Thu hồi Media luôn được; nơi giáo viên đang
  dùng giữ nguyên, chỉ không gắn vào chỗ mới.
* Nhân bản câu: câu mới của người bấm, cùng nội dung, đáp án, media, danh mục;
  giữ trạng thái (Lưu trữ thành Bản nháp); không dùng chung. Chỉ câu lẻ. Tiêu chí
  chấm chỉ đi theo khi người bấm cũng được dùng tiêu chí đó.
* Nhân bản đề chung: bản sao lấy đúng bản đang xuất bản (bản giáo viên Xem thử),
  không lấy những gì người tạo đang sửa mà chưa xuất bản lại. Câu giáo viên không
  dùng được (không dùng chung, lưu trữ) bị bỏ; hộp Nhân bản báo trước số câu bị bỏ.
* Để riêng câu đề thi thật: câu dùng chung, giáo viên nào cũng xem được đáp án.

---

# 7. Đề / Bài tập

## 7.1 Ba chế độ

Đề và bài tập là một loại bản ghi, khác nhau ở **chế độ**. Khi tạo đề, chọn chế
độ thì form điền sẵn cài đặt; người soạn sửa được. Khi sửa đề, đổi chế độ không
đổi cài đặt đang có; chỉ khi chuyển sang Đề thi mà Thời gian còn trống thì form
điền 60 phút. Bộ lọc ở danh sách đề và ô Loại trong form xếp theo thứ tự Luyện
tập, Bài tập, Đề thi (bộ lọc có thêm Bài thi tổ hợp ở cuối); đề mới vẫn chọn sẵn
Bài tập.

| | Bài tập | Đề thi | Luyện tập |
|---|---|---|---|
| Thời gian | Không giới hạn | 60 phút, bắt buộc có | Không giới hạn |
| Số lượt | 3 | 1 | Không giới hạn |
| Hiện kết quả | Khi chấm xong cả bài: chỉ điểm | Khi chấm xong cả bài | Ngay khi nộp |
| Số lần nghe | Không giới hạn | 2 | Không giới hạn |
| Trộn câu, trộn lựa chọn | Tắt | Bật | Tắt |
| Chỉ ghi âm một lần | Tắt | Bật | Tắt |
| Học viên thấy điểm | Có | Có | Không |
| Tính vào Kết quả học tập | Có | Có | Không |
| Dùng làm Quiz của khóa học | Được | Được | Không |
| Kiểm tra từng câu khi làm | Không | Không | Có |

## 7.2 Cài đặt của đề

Form xếp các ô thành hàng ba cột, không để trống: Tên đề và Danh mục; Giới
thiệu; Loại, Hiện kết quả, Điểm đạt (chọn Loại sẽ điền sẵn các ô còn lại); Thời
gian, Số lượt, Số lần nghe; rồi các nút trộn và ghi âm một lần. Bài thi tổ hợp
mở đầu giống vậy (Tên đề và Danh mục; Giới thiệu), rồi Số lượt, Hiện kết quả,
Điểm đạt; Cách tính tổng, Làm tròn tổng. Cả hai loại kết thúc bằng công tắc
**Xếp loại**.

* Tên, mô tả, danh mục, chế độ.
* **Thời gian** (phút) và **Số lượt** (để trống là không giới hạn).
* **Điểm đạt** (phần trăm). Để trống thì đề không xét Đạt / Chưa đạt.
* **Hiện kết quả** (nút ⓘ cạnh nhãn giải thích cả bốn tùy chọn):
  * Ngay khi nộp: điểm và đáp án: học viên thấy đáp án ngay; câu nào đã chấm
    thì có điểm ngay, câu chờ giáo viên chấm có điểm khi giáo viên chấm xong câu
    đó.
  * Khi chấm xong cả bài: điểm và đáp án: học viên chưa thấy gì cho đến khi mọi
    câu đã chấm, rồi thấy tất cả một lần.
  * Khi chấm xong cả bài: chỉ điểm: như trên nhưng không hiện đáp án và lời
    giải; vẫn hiện nhận xét: dưới điểm, trang kết quả liệt kê các câu có nhận xét
    của giáo viên, không kèm điểm câu hay điểm từng tiêu chí.
  * Không cho học viên xem: học viên không thấy điểm, đáp án và nhận xét, kể cả
    câu máy chấm; bài vẫn được chấm, giáo viên xem được.

  Câu tự chấm được chấm ngay khi nộp, nên đề chỉ có câu tự chấm thì hai tùy chọn
  "Khi chấm xong cả bài" vẫn cho thấy kết quả ngay. Đề thi giao có giờ đóng giữ
  đáp án và nhận xét đến khi lượt giao đóng. Chọn "Ngay khi nộp: điểm và đáp án" mà cho làm nhiều lượt thì học
  viên thấy đáp án từ lượt đầu và lượt sau dễ đạt điểm tối đa (lượt cao nhất là
  điểm chính thức); lưu ý này nằm trong nút ⓘ, không hiện dòng đỏ dưới ô chọn.
* **Số lần nghe** (1–10) áp cho mọi âm thanh đề bài. Khi có giới hạn, học viên
  không tua được.
* **Trộn thứ tự câu** (trong từng phần; câu cùng ngữ liệu vẫn đi liền) và
  **Trộn lựa chọn** (trắc nghiệm, và danh sách của ô chọn trong Điền chỗ
  trống). Câu tích "Không đảo thứ tự" giữ nguyên. Mỗi lượt làm có một thứ tự riêng, chốt lúc
  bắt đầu; trang chấm và trang kết quả hiện đúng thứ tự học viên đã thấy.
* **Chỉ ghi âm một lần** cho câu Nói.
* **Xếp loại** (không bắt buộc, cho cả ba chế độ và Bài thi tổ hợp): bật công tắc
  rồi nhập các dòng **Từ điểm → Xếp loại**, ví dụ 0 Kém, 5 Trung bình, 6,5 Khá,
  8 Giỏi; hoặc bậc VSTEP 0 Chưa xét bậc, 4 Bậc 3, 6 Bậc 4, 8,5 Bậc 5. Bài đã
  chấm xong nhận nhãn của dòng có "Từ điểm" lớn nhất không vượt **điểm tổng**
  (bài thi tổ hợp: tổng sau khi cộng / trung bình và làm tròn). Từ 2 đến 20
  dòng, dòng đầu từ 0, "Từ điểm" tăng dần, nhãn không trùng. Dán được hai cột từ
  Excel, hoặc **Chép thang từ đề khác**. Cạnh mỗi dòng ghi % tương ứng với điểm
  tối đa hiện có của đề. Xếp loại không thay Điểm đạt; bài thi có chặng liệt vẫn
  có nhãn theo điểm. Thang chốt vào phiên bản khi xuất bản: sửa thang cần xuất
  bản lại, bài đã chấm giữ nhãn cũ. Xuất bản bị chặn nếu dòng cuối vượt điểm tối
  đa của đề.
* **Ảnh bìa** (không bắt buộc, cả đề đơn và Bài thi tổ hợp, từ 2026-12-14): một
  ảnh, tải lên hoặc chọn từ Thư viện Media, nằm dưới Giới thiệu. Thẻ đề ở trang
  Bài thi, tab Bài thi của tôi và trang Lịch sử làm bài của học viên hiện ảnh này thay cho biểu tượng chung.
  Ảnh không thuộc phiên bản: đổi hay bỏ thì học viên thấy ngay, không cần xuất bản
  lại. Xóa đề gỡ ảnh (tệp vẫn ở Thư viện); nhân bản đề mang ảnh theo nếu người
  nhân bản dùng được tệp đó.

## 7.3 Tạo đề

* **Tạo đề** mở thẳng form đề; đề mới có một phần. Không có mẫu đề.
* Mỗi phần đặt được **chỉ tiêu** trong form phần: số câu, dạng câu, điểm mỗi
  câu. Câu thêm vào phần có chỉ tiêu điểm lấy điểm của chỉ tiêu. Phải nhập Số
  câu trước: đến lúc đó Dạng câu, Điểm mỗi câu, Cách tính điểm mờ đi; xóa Số câu
  là bỏ chỉ tiêu.
* Chỉ tiêu là gợi ý: trang đề hiện "Chỉ tiêu: n / m câu" và đánh dấu câu lệch
  dạng; xuất bản lệch chỉ tiêu chỉ cảnh báo.
* **Nhân bản** đề: Kèm câu hỏi (cùng câu trong ngân hàng) hoặc Chỉ khung (cài
  đặt, phần, chỉ tiêu). Bản sao là bản nháp của người nhân bản, không mang theo
  phiên bản, ghi danh, người chấm.

## 7.4 Trang đề

Trang đề có các tab **Thông tin**, **Câu hỏi**, **Người chấm**, **Xuất bản**.
Tab Người chấm chỉ hiện khi đề có câu Tự luận hoặc Nói.

**Xem thử** (đề đơn, người soạn được đề đó; giáo viên xem thử được cả đề chung):
mở trang làm bài dựng từ bản nháp đang soạn, đúng như học viên sẽ thấy sau khi
xuất bản. Giáo viên xem thử đề chung thấy bản đã xuất bản, tức bản sẽ được giao,
không thấy bản nháp quản trị đang sửa; dòng ghi chú đầu trang ghi rõ đang xem bản
đã xuất bản. Chọn, gõ, kéo thả, nghe được; không đồng hồ, không lưu, không tạo lượt
làm, không áp số lần nghe và chỉ ghi âm một lần. Nút **Hiện đáp án** bật / tắt
đáp án đúng và giải thích. Bài thi tổ hợp xem thử từng đề thành phần.

Tab Câu hỏi của Luyện tập và Bài tập có ô **Cách lấy câu**: **Câu cố định** (mọi
học viên làm cùng danh sách câu, như dưới đây) hoặc **Bốc câu mỗi lượt**. Đề thi
luôn là câu cố định. Muốn đổi cách khi đề đã có câu hoặc có dòng luật thì phải bỏ
hết câu / dòng trước; ô bị khóa ghi rõ lý do.

**Bốc câu mỗi lượt** ([ADR-0039](../adr/ADR-0039-Assessment-Draw-Rules.md)):

* **Sửa luật** mở bảng tối đa 20 dòng; mỗi dòng: Danh mục (gồm danh mục con) ·
  Độ khó · Kỹ năng · Số câu · Điểm mỗi câu; ô để "Tất cả" thì không lọc. Ví dụ:
  "Chương 1 · Dễ · 10 câu · 0,5 điểm" và "Chương 1 · Khó · 5 câu · 1 điểm" cho
  mỗi lượt 15 câu, 10 điểm. Tối đa 200 câu một lượt.
* Cột **Ngân hàng có** đếm ngay số câu dòng đó bốc được (đỏ khi ít hơn số câu
  cần). Một câu khớp nhiều dòng thì chỉ thuộc dòng đầu tiên.
* Chỉ bốc câu lẻ, Sẵn sàng, của 8 dạng **tự chấm** (máy chấm ngay khi nộp:
  Trắc nghiệm một / nhiều đáp án, Đúng / Sai, Điền đáp án ngắn, Đáp án số, Điền
  chỗ trống, Nối cặp, Sắp xếp). Không bốc Tự luận, Nói (cần giáo viên chấm) và
  câu của ngữ liệu. Ghi chú này hiện ngay trên trang.
* **Xuất bản** chụp các câu khớp luật thành kho của phiên bản; dòng thiếu câu
  thì không xuất bản được và báo dòng nào, cần bao nhiêu, có bao nhiêu. Câu thêm
  vào ngân hàng sau đó chỉ được bốc khi **xuất bản lại**; tab Xuất bản báo khi
  ngân hàng đã có thêm câu.
* Mỗi lượt làm bốc đủ số câu từng dòng, **ưu tiên câu học viên chưa gặp** ở các
  lượt trước; hết câu mới thì lấy lại câu đã gặp. Tải lại trang vẫn là bộ cũ.
  Điểm tối đa của mọi lượt bằng nhau (tổng số câu × điểm mỗi câu).
* Xem thử bốc một bộ mẫu từ bản nháp. Đề bốc câu không chọn được làm chặng của
  Bài thi tổ hợp.

**Câu tương đương** ([ADR-0042](../adr/ADR-0042-Assessment-Question-Variants.md)):
dành cho đề câu cố định muốn học viên làm nhiều lần, mỗi lần cùng khung đề nhưng
câu khác.

* Ở Ngân hàng, cột thao tác của câu lẻ có nút **Câu tương đương** (biểu tượng
  lớp): mở nhóm của câu đó. **Tạo câu tương đương** chép câu gốc thành câu Bản nháp
  trong nhóm để sửa con số, ngữ cảnh, lời văn; **Gắn câu có sẵn** đưa câu lẻ cùng
  dạng của bạn (chưa có nhóm, chưa nằm trong bản nháp đề nào) vào nhóm; **Tách
  khỏi nhóm** trả câu về câu lẻ thường. Một nhóm tối đa 20 câu, cùng một dạng câu.
* Danh sách Câu hỏi và hộp Thêm câu hỏi chỉ có câu gốc, ghi "N câu tương đương".
  Danh sách Câu hỏi có bộ lọc **Có câu tương đương** / **Chưa có câu tương đương**
  (chỉ câu lẻ); câu con của ngữ liệu tương đương ghi "Thuộc ngữ liệu tương đương «…»".
  Chia sẻ đặt ở câu gốc; người được chia sẻ dùng cả nhóm, không sửa được.
* Ngữ liệu: danh sách Ngữ liệu chỉ có ngữ liệu gốc, ghi "N ngữ liệu tương đương", có
  bộ lọc **Có ngữ liệu tương đương** / **Chưa có ngữ liệu tương đương**.
  Trang ngữ liệu có khối **Ngữ liệu tương đương** (Tạo, Gắn). Ngữ liệu
  tương đương phải **khớp**: các câu con Sẵn sàng cùng số câu, cùng dạng theo thứ
  tự; chưa khớp thì trang ghi "Chưa khớp với ngữ liệu gốc" kèm chỗ lệch (ví dụ
  "câu con thứ 2 là Tự luận, ngữ liệu gốc là Trắc nghiệm một đáp án") và không vào đề.
* Tab Câu hỏi của đề và dòng chữ nhỏ dưới tên đề ở danh sách Đề / Bài tập ghi "N/M
  vị trí có câu tương đương" (danh sách không ghi với Đề thi). Danh sách này có bộ lọc
  **Có câu tương đương** / **Chưa có câu tương đương**, chỉ gồm Luyện tập, Bài tập câu
  cố định. Chỉ câu tương đương Sẵn sàng, đáp án hợp lệ vào đề khi **xuất bản**; câu thêm hay sửa sau đó chỉ vào đề
  khi xuất bản lại. **Đề thi luôn dùng câu gốc.** Tab Xuất bản ghi **Nếu xuất bản bây
  giờ**: mỗi vị trí bao nhiêu câu tương đương vào đề, bao nhiêu bị bỏ và vì sao (chưa
  Sẵn sàng, đáp án chưa hợp lệ, tệp chưa sẵn sàng, chưa khớp ngữ liệu gốc, vượt 2.000
  câu).
* Mỗi lượt làm lấy một câu ở mỗi vị trí, **ưu tiên câu học viên chưa gặp**; gặp hết
  thì lấy câu gặp lâu nhất. Tải lại vẫn là bộ cũ. Mọi lượt cùng số câu, cùng điểm
  tối đa. Thẻ đề của học viên ghi "Mỗi lần làm, câu hỏi đổi nhưng cùng dạng và
  cùng cấu trúc đề". Xem thử có nút **Đổi bộ câu**.
* Xóa câu gốc là xóa cả nhóm; nếu một câu trong nhóm đã dùng trong đề thì không
  xóa được, hãy chuyển Lưu trữ.

Câu cố định:

* **Thêm phần**, sửa, xóa, đổi thứ tự phần.
* **Thêm câu hỏi**: chọn câu lẻ hoặc cả ngữ liệu từ ngân hàng (chỉ nội dung Sẵn
  sàng, trong phạm vi người soạn, chưa có trong đề). Có ô lọc tìm thêm khi danh
  sách dài. Câu, ngữ liệu được chia sẻ có nhãn chia sẻ; lọc **Của ai**
  (Tất cả / Của tôi / Được chia sẻ với tôi) để chỉ xem câu của mình hoặc câu được chia sẻ.
* **Tạo câu mới** (trên trang đề và trong hộp Thêm câu hỏi): mở form câu hỏi
  với ô chọn phần thay cho ô trạng thái, danh mục mặc định là danh mục của đề.
  Lưu thì câu luôn **Sẵn sàng**, vào ngân hàng và được thêm vào phần đã chọn;
  câu chưa đủ đáp án thì form báo lỗi. Chỉ đề đơn còn bản nháp sửa được.
  Trong hộp Thêm câu hỏi, Tạo câu mới mở với phần đang chọn ở hộp đó.
  Ô Điểm điền sẵn điểm chỉ tiêu của phần và đổi theo phần đã chọn; câu vào đề
  bằng đúng điểm ghi trong form.
* **Ghép tự động**: chọn danh mục và số câu theo từng ô của bảng kỹ năng × độ
  khó; hàng "Chưa ghi kỹ năng" và cột "Chưa ghi độ khó" lấy câu để trống trường
  đó. Phần có chỉ tiêu dạng câu chỉ bốc câu dạng đó. Hệ thống
  bốc ngẫu nhiên, cho xem trước, báo ô nào thiếu câu; bấm thêm thì mới lưu. Tối
  đa 200 câu một lần. Sau khi thêm, đề là đề cố định như ghép tay. Sửa bảng,
  danh mục hay "Tính cả danh mục con" sau khi bốc thì danh sách đã bốc bị xóa,
  phải bốc lại.
* Trong hộp Thêm câu hỏi và Ghép tự động, phần đang chọn có chỉ tiêu điểm thì
  mỗi câu ghi điểm đó, ví dụ "0,25 điểm (chỉ tiêu)", vì câu vào phần lấy điểm
  chỉ tiêu chứ không lấy điểm trong ngân hàng.
* Đặt điểm từng câu, đổi thứ tự (↑ ↓ đổi ngay tại chỗ, không tải lại trang; cả
  câu lẫn phần), bỏ câu. Hộp Sửa điểm câu có nút **Sửa câu
  hỏi** mở form câu hỏi đầy đủ (khi người dùng sửa được câu đó); lưu thì bản
  nháp của mọi đề đang dùng câu đổi theo, điểm riêng trong đề giữ nguyên.

## 7.5 Xuất bản và vòng đời

* **Xuất bản** tạo một phiên bản mới, chụp cài đặt, phần, thứ tự, điểm, nội
  dung câu, ngữ liệu, tệp, đáp án, tiêu chí chấm.
* Nút Xuất bản / Xuất bản lại (đề thường và bài thi tổ hợp) hỏi lại trước khi
  làm: số phiên bản sẽ tạo, số câu và tổng điểm (bài thi tổ hợp: số chặng),
  phiên bản không sửa, không xóa được. Khi xuất bản lại, hộp còn nói học viên tự
  đăng ký bắt đầu làm từ lúc đó dùng bản mới; bài đang làm, lượt giao và khóa
  học đã có giữ bản của chúng.
* Xuất bản bị chặn khi: đề chưa có câu; có câu hay ngữ liệu chưa Sẵn sàng; câu
  của một ngữ liệu không liền nhau trong một phần; câu chọn đáp án thiếu đáp án
  đúng; có ảnh hay âm thanh chưa kiểm xong; đề có điểm đạt mà tổng điểm bằng
  0; Đề thi chưa có thời gian; đổi chế độ (Đề thi, Bài tập, Luyện tập) so với
  bản đang xuất bản trong lúc đề đang mở đăng ký hoặc đang được giao lặp lại.
  Đóng đăng ký hoặc dừng giao lặp lại trước rồi mới đổi.
* Trang đề báo "Bản nháp có thay đổi chưa xuất bản" khi bản nháp, hoặc một câu,
  ngữ liệu, tiêu chí chấm đã có trong đề, được sửa sau lần xuất bản gần nhất.
* Trạng thái đề: Bản nháp → Đã xuất bản → Đã lưu trữ (khôi phục được). Đề đã có
  phiên bản không xóa được.
* **Mở / Đóng đăng ký**: đề đã xuất bản và đang mở đăng ký hiện ở trang Bài thi
  của website để học viên tự đăng ký.

---

# 8. Bài thi tổ hợp

Dùng cho kỳ thi nhiều phần làm liên tiếp, có thể có phần tự chọn môn (kiểu
đánh giá năng lực).

* Tạo bằng nút **Tạo bài thi tổ hợp** ở danh sách đề. Luôn ở chế độ Đề thi.
  Trang đề có tab **Thông tin**, **Chặng**, **Xuất bản** (và **Ca hỏi thi** khi
  có chặng Nói hẹn giờ).
* Tối đa 10 chặng. Mỗi chặng có tên, thời gian (tối đa 600 phút), giờ nghỉ sau
  chặng (0–60 phút) và cách chọn đề:
  * **Cố định**: đúng một đề.
  * **Tự chọn**: 2–10 đề, học viên chọn K đề (1 ≤ K < số đề) khi bắt đầu chặng,
    không đổi lại. Phải quy đổi (tỉ lệ hoặc theo bảng).
  * **Nói hẹn giờ**: xem [mục 8.2](#82-chặng-nói-hẹn-giờ).
* **Cách tính điểm chặng**:
  * **Điểm gốc**: điểm đạt trên đề.
  * **Quy đổi tỉ lệ**: điểm đạt ÷ điểm tối đa của đề × điểm quy đổi.
  * **Theo bảng quy đổi**: mỗi dòng "từ điểm gốc → điểm chặng"; điểm đạt rơi vào
    dòng có điểm gốc lớn nhất không vượt nó. Dán hai cột từ Excel hoặc chép bảng
    từ chặng khác. Dòng đầu từ 0, điểm gốc tăng dần, điểm chặng không giảm, tối
    đa 201 dòng. Khi xuất bản, các đề của chặng phải cùng tổng điểm.
* **Điểm liệt** (không bắt buộc): điểm chặng nhỏ hơn hoặc bằng số này thì bài thi
  Không đạt dù tổng cao; chặng bỏ không làm cũng liệt. Bài thi có điểm liệt luôn
  có kết luận Đạt / Không đạt, kể cả khi không đặt điểm đạt.
* **Cách tính tổng** (tab Thông tin): Cộng các chặng hoặc Trung bình các chặng;
  Làm tròn tổng 0,25 / 0,5 / 1 (điểm giữa làm tròn lên: 6,25 → 6,5) hoặc không
  làm tròn.
* Đề thành phần là đề đơn đã xuất bản, không phải Luyện tập. Chế độ xét theo
  phiên bản đã xuất bản: đề xuất bản là Luyện tập rồi đổi bản nháp sang Đề thi
  thì chưa ghép được cho tới khi xuất bản lại. Giáo viên chỉ ghép
  từ đề mình tạo. Thời gian và số lượt của đề thành phần không dùng; đồng hồ đặt
  ở chặng, số lượt đặt ở bài thi.
* Xuất bản chốt các chặng và phiên bản hiện hành của từng đề thành phần. Xuất
  bản lại một đề thành phần không đổi bài thi đã xuất bản.
* Bài thi tổ hợp dùng chung ghi danh, mở đăng ký, Lượt giao và gắn vào khóa học
  như một đề đơn.

## 8.1 Làm bài thi tổ hợp

* Chặng 1 bắt đầu cùng lượt làm. Bấm **Nộp chặng** (hoặc nộp hết đề của chặng)
  thì sang chặng sau ngay, hoặc sau giờ nghỉ nếu có. Giờ thừa không cộng dồn.
* Đồng hồ chạy liên tục. Hết giờ thì chặng kết thúc và chặng sau tự bắt đầu, kể
  cả khi học viên vắng mặt. Chặng trôi qua không làm được 0 điểm.
* Trong giờ nghỉ, học viên bấm **Vào chặng sau** để vào sớm. Hết giờ nghỉ thì
  chặng sau tự chạy.
* Điểm chặng tính theo cách tính điểm của chặng; điểm bài thi theo cách tính
  tổng. Chặng bị liệt hiện nhãn "Liệt" ở trang kết quả, bài thi ghi "Chưa đạt ·
  liệt chặng n"; trong khóa học, bài bị liệt không làm hoạt động đạt và không tính vào điểm danh. Thống kê
  Từng chặng có cột "Số bài liệt". Bài thi chấm xong khi mọi
  lượt làm con đã chấm xong; chấm lại một lượt làm con thì bài thi tính lại.

## 8.2 Chặng Nói hẹn giờ

Dành cho phần thi Nói có giám khảo hỏi trực tiếp.

* Mỗi bài thi có tối đa một chặng Nói hẹn giờ, luôn đứng cuối, gồm đúng một đề
  chỉ có câu Nói. Đặt "Thời lượng mỗi buổi" (tối đa 120 phút) và "Hạn thi Nói"
  (1–60 ngày kể từ lúc bắt đầu bài thi, mặc định 14).
* Sau khi xuất bản, quản trị hoặc người tạo đề **Mở ca** ở tab Ca hỏi thi: một
  ca hoặc nhiều ca liền nhau trong ngày (tối đa 40 ca), mỗi ca có giám khảo,
  1–50 chỗ, thi tại trung tâm (địa điểm) hoặc trực tuyến (link), ghi chú. Một
  giám khảo không có hai ca trùng giờ.
* Ca đã có người đặt hoặc đã hỏi xong (Hoàn tất, Vắng) không đổi giờ được. Ca
  đang hỏi một thí sinh không đổi giám khảo được.
* Ca đã có người đặt chỉ đổi được giám khảo, nơi thi, link, ghi chú; hủy ca thì
  hủy các lịch đã đặt. Thí sinh được báo ở cả hai trường hợp. Ca đang có thí
  sinh được hỏi (đã Bắt đầu hỏi, chưa Hoàn tất) không hủy được: giám khảo bấm
  Hoàn tất trước.
* Thí sinh đặt lịch từ lúc bắt đầu bài thi: chọn ca còn chỗ, bắt đầu sau hiện
  tại ít nhất 2 giờ và trước hạn thi Nói. Đặt, đổi, hủy được đến trước giờ ca 2
  giờ. Link phòng trực tuyến hiện từ 15 phút trước giờ ca.
* Làm xong các chặng làm liền thì bài thi ở trạng thái "Chờ thi Nói".
* Quản trị và giáo viên tạo bài thi đặt hộ, đổi, hủy lịch ở trang kết quả của
  bài thi, kể cả sau mốc 2 giờ.
* Đến giờ ca, giám khảo vào **Lịch hỏi thi**, mở thí sinh, bấm **Bắt đầu hỏi**,
  nhập điểm từng câu hoặc theo tiêu chí chấm, ghi nhận xét rồi **Hoàn tất**.
  **Vắng** (chỉ trước khi hỏi) cho chặng 0 điểm. Học viên không tự làm hay nộp
  được đề của chặng này.
* Giám khảo xem lại được bài mình đã hỏi bằng nút Xem kết quả, kể cả khi nhóm quyền
  không có Soạn và giao đề hay Chấm bài; chấm lại thì cần quyền Chấm bài.
* Quá hạn thi Nói mà không có lịch đang đặt thì chặng đóng với 0 điểm; còn lịch
  thì chờ giám khảo ghi. Quản trị **Hẹn lại** được chặng đã đóng vì vắng hoặc
  quá hạn, trừ khi ghi danh, lượt giao hoặc ghi danh khóa học đã hủy.
* Xuất bản lại bài thi mà bỏ chặng Nói thì tab Ca hỏi thi vẫn còn, mở ca được
  cho đến khi không còn thí sinh nào của phiên bản cũ chờ thi Nói.

---

# 9. Đưa đề tới học viên

Mỗi lượt làm có đúng một nguồn quyền: ghi danh (tự đăng ký hoặc Lượt giao), ghi
danh khóa học, hoặc chặng của một Bài thi tổ hợp.

## 9.1 Tự đăng ký

* Học viên vào **Bài thi** → Tất cả đề, bấm **Đăng ký miễn phí** ở đề đang mở.
  Đề vào tab Bài thi của tôi với đủ số lượt của đề.
* Mỗi học viên tự đăng ký một đề **một lần**. Hết lượt hoặc bị hủy thì không
  đăng ký lại được; muốn làm lại thì giáo viên giao bằng một Lượt giao.

## 9.2 Lượt giao

Nút **Giao bài** ở trang Giao bài và ở trang đề:

* Chọn đề đã xuất bản (giáo viên: đề mình tạo hoặc đề chung), giao cho **Một lớp** hoặc **Chọn học viên**.
  Chọn đề xong, form hiện cài đặt của đề (thời gian, số lượt, hiện kết quả). Đề
  thi đang mở đăng ký có ghi "Đang mở đăng ký" và không giao được tới khi đóng
  đăng ký. Với đề chung, giáo viên không vào được trang đề nên câu báo nhắc nhờ
  quản trị đóng đăng ký.
* **Giờ mở** (để trống là ngay). **Hạn nộp** cho Bài tập, **Giờ đóng** cho Đề
  thi (bắt buộc). Luyện tập không có hạn. Lúc giao, hạn hay giờ đóng phải còn ở
  phía trước; muốn đóng sớm thì sửa lượt giao sau khi giao. Chỉ chọn được ngày
  trước năm 2038.
* Lượt giao chốt phiên bản của đề lúc giao. Xuất bản lại không đổi lượt giao.
* Mỗi học viên có một ghi danh cho mỗi lượt giao, đủ số lượt của đề. Muốn cho
  một học viên làm lại thì dùng **Cho làm lại** ở trang lượt giao; muốn cả lớp
  làm lại thì giao lại.

Quy tắc theo chế độ:

| | Bài tập | Đề thi |
|---|---|---|
| Bắt đầu làm | Từ giờ mở; sau hạn vẫn làm được | Chỉ trong khoảng giờ mở – giờ đóng |
| Sau hạn | Bài nộp sau hạn có nhãn **Nộp muộn** | Không bắt đầu được; đã bắt đầu thì làm đủ thời gian |
| Khóa khi hết hạn | Tùy chọn: sau hạn không bắt đầu được, bài đang làm tự nộp ở hạn | Không áp dụng |
| Xem đáp án | Theo cài đặt Hiện kết quả | Sau giờ đóng cộng thời gian làm bài |

Giao cho lớp:

* Học viên đang học trong lớp nhận bài ngay. Người vào lớp sau nhận bài khi mở
  tab Bài thi của tôi, nếu lượt giao còn hiệu lực và chưa đóng: chưa qua
  hạn, hoặc đã qua hạn nhưng là Bài tập không khóa (nộp muộn như cả lớp, được
  tính và được nhắc như cả lớp). Đề thi đã qua giờ đóng và Bài tập khóa khi hết
  hạn thì không nhận; người giao dùng **Cho làm lại** nếu muốn cho làm.
* Người rời lớp giữ bài đã làm nhưng không bắt đầu lượt mới.

Quản lý lượt giao:

* Đầu trang lượt giao: tên đề, trạng thái và các nút (Xem thử, Thêm học viên,
  Nhắc học viên, Sửa, Hủy đứng cuối); bên dưới là thông tin của lượt giao
  (Giao cho, Giờ mở, Hạn hoặc Giờ đóng, Số lượt làm, Người giao, Nhắc học viên,
  Ghi chú).
* Trang lượt giao liệt kê từng học viên: đã làm, chưa làm, "Chưa mở trang",
  "Đang làm từ …", nộp muộn, **điểm chính thức** kèm số lượt đã nộp, và số lượt
  đã làm đề đó ngoài lượt giao này.
* **Sửa** giờ mở, hạn, khóa, ghi chú, thêm học viên (lượt giao cho học viên được chọn) và
  **Hủy**: người tạo lượt giao và quản trị. **Xem** và **Nhắc học viên**: thêm
  người tạo đề và giáo viên của lớp được giao.
* **Hủy lượt giao** hủy mọi ghi danh đang hiệu lực của nó; hủy riêng một ghi
  danh ở tab Ghi danh cũng vậy. Ghi danh thuộc lượt giao chỉ người giao và quản
  trị hủy được; người tạo đề thấy nhưng ô chọn bị khóa. Giáo viên giao đề chung
  thấy ở tab Ghi danh các học viên của lượt giao mình và hủy được từng người. Người tạo đề vẫn hủy
  được ghi danh học viên tự đăng ký vào đề của mình. Bài **đang làm dừng ngay**, chấm từ câu đã lưu
  như một lần nộp (câu Tự luận, Nói có bài thì vào Chờ chấm), ghi "Dừng vì hủy
  ghi danh / lượt giao". Bài thi tổ hợp đang làm kết thúc, chặng chưa làm 0
  điểm, lịch thi Nói chưa diễn ra bị hủy. Học viên đã làm xong các chặng làm
  liền (kể cả đã hết lượt) mà còn chờ hoặc đang thi Nói cũng bị đóng chặng Nói
  và hủy lịch. Hộp xác nhận báo trước số bài sẽ bị dừng và số bài thi chờ thi
  Nói sẽ đóng. Bài đã nộp giữ và tính như thường; trang kết quả và trang bài làm có
  nhãn **Lượt giao đã hủy**.
* Một **Đề thi** không vừa Mở đăng ký vừa được giao: đang mở đăng ký thì không
  giao được, đang có lượt giao hiệu lực thì không mở đăng ký được. Cần cả hai
  thì nhân bản đề. Bài tập và Luyện tập không bị ràng buộc này. Đề thi đang mở
  đăng ký cũng không **Sửa** lượt giao sang hạn mới còn hiệu lực và không **Cho
  làm lại**; một học viên còn hạn riêng của Cho làm lại cũng tính là đang giao.
  Khi mở đăng ký, mỗi lượt giao xét theo chế độ của **phiên bản đã giao**: lượt
  giao Đề thi vẫn chặn dù đề đã xuất bản lại thành Bài tập; lượt giao Bài tập
  không chặn dù đề đã xuất bản lại thành Đề thi.

Thao tác cho từng học viên (trên trang lượt giao; người tạo lượt giao và quản
trị; chỉ khi lượt giao còn hiệu lực và ghi danh của học viên chưa bị hủy):

* **Cộng giờ**: khi học viên đang làm một bài có giới hạn giờ (không phải bài
  thi tổ hợp). Chọn 5–120 phút; hạn của lượt đang làm được cộng thêm từ lúc
  muộn hơn giữa hạn cũ và hiện tại. Trang làm bài nhận giờ mới ở lần lưu câu kế
  tiếp; đồng hồ về 0 mà giờ đã được cộng thì không nộp, trang mở lại với giờ
  mới. **Sửa** lượt giao (hạn, khóa, ghi chú) tính lại hạn của bài đang làm và
  giữ phần đã cộng. Với Đề thi, đáp án chờ tới khi bài được cộng giờ hết giờ.
* **Cho làm lại**: khi học viên không còn bắt đầu được lượt mới và không có bài
  đang làm (hết lượt, hoặc lượt giao đã đóng với họ). Học viên của lớp chưa mở
  trang cũng được. Học viên được đúng một lượt mới; lượt giao có hạn thì chọn
  **Làm đến** (hạn riêng, sau hiện tại và không sớm hơn hạn chung; trang chỉ ghi
  "Hạn riêng" khi muộn hơn hạn chung). Lượt cũ giữ nguyên. Với Đề thi, đáp án
  chờ tới khi lượt giao đóng với mọi học viên, tức sau hạn riêng muộn nhất.
* Không có nộp hộ. Bài tập không giờ đang làm để nguyên, trang chỉ hiện "Đang
  làm từ …".
* Học viên được Cho làm lại mà chưa làm lượt mới vẫn được **Nhắc** (kể cả sau
  khi lượt giao đã đóng) và nhận "Sắp hết hạn" 24 giờ trước hạn riêng; thông báo
  ghi hạn riêng của họ.

## 9.3 Giao lặp lại hằng tuần

* Khi giao cho lớp, bật **Lặp lại hằng tuần**: chọn các thứ trong tuần, giờ mở,
  hạn sau giờ mở (từ 15 phút đến 30 ngày, để trống là không hạn; Đề thi bắt
  buộc có, gọi là "Đóng sau giờ mở"), từ ngày, đến ngày (tối đa một năm).
* Đến đúng giờ mở của từng lần, hệ thống tự tạo một lượt giao với phiên bản
  hiện hành của đề lúc đó.
* Lần bị lỡ được tạo bù nếu chưa quá hạn. Lần không tạo được (đề không còn dùng
  được, lớp ngừng hoạt động, người tạo hết quyền) thì chuỗi tự dừng kèm lý do.
* Mục **Giao lặp lại** dưới bảng Lượt giao hiện lịch, lần mở tới, trạng thái và
  nút **Dừng** (người tạo chuỗi và quản trị). Chuỗi không sửa được; từng lượt
  giao sửa, hủy riêng. Chuỗi dùng được đề chung; mỗi lượt giao của chuỗi có
  người giao là người tạo chuỗi.

## 9.4 Trong khóa học

* Hoạt động Quiz của khóa chọn một đề hoặc Bài thi tổ hợp đã xuất bản (không
  chọn được Luyện tập). Giáo viên chỉ thấy đề mình tạo.
* Xuất bản khóa chốt phiên bản của đề. Đề xuất bản lại không đổi khóa đã xuất
  bản.
* Quyền làm bài đến từ ghi danh khóa học; bài này không hiện ở Bài thi của tôi.
* Khóa học tự quyết hoạt động đã hoàn thành hay chưa từ lượt đã chấm có điểm
  phần trăm cao nhất, so với ngưỡng đặt ở hoạt động.
* Bài đang làm dở luôn làm tiếp được, kể cả khi bài học hay hoạt động vừa bị
  khóa lại hoặc hết thời hạn truy cập; chỉ lượt mới bị chặn.
* Hủy ghi danh khóa học thì bài đang làm kết thúc ngay, chấm từ câu đã lưu.

---

# 10. Học viên làm bài

* **Bài thi của tôi** hiện đề đã đăng ký hoặc được giao, số lượt còn lại, hạn /
  giờ đóng, điểm chính thức và lý do chưa làm được (chưa mở, đã đóng, lượt giao
  bị hủy, đã rời lớp). Đề còn làm được đứng trước, hạn gần nhất trước. Kết quả
  từng lần nằm ở trang **Lịch sử làm bài** của đề, mở từ trang kết quả.
* Đề còn làm được đứng đầu, đề có hạn gần nhất trước, đề không có hạn sau cùng;
  đề đã hết lượt hoặc bị hủy ở dưới. Mỗi trang 10 đề. Bấm thông báo lượt giao
  thì mở đúng trang có đề đó.
* Lượt chờ chấm ghi "Chờ chấm · — / tổng điểm". Đề của lượt giao đã hủy mang
  nhãn **Lượt giao đã hủy**.
* **Trang làm bài** (rà giao diện 2026-12-15):
  * Khung bên phải có thanh tiến độ và ô số câu để nhảy tới từng câu. Ô của câu
    đã trả lời màu xanh dương. Ở Luyện tập, câu đã Kiểm tra đổi màu theo kết
    quả: xanh lá là đúng, vàng là đúng một phần hoặc chờ chấm, đỏ là sai. Dưới ô
    số câu có chú thích màu (chỉ ở đề có nút Kiểm tra). Ô của câu đang xem có
    viền đậm.
  * Câu Tự luận đã Kiểm tra: cạnh nhãn Chờ chấm có dòng "Bạn tự so với đáp án
    mẫu; giáo viên sẽ chấm câu này."; Đáp án mẫu nằm trong khung nền xanh lá
    nhạt, đặt dưới khung bài làm để so.
  * Trên điện thoại, khung này là một thanh trên cùng. Bấm "Đã trả lời n / tổng"
    để mở hoặc đóng ô số câu.
  * Lựa chọn trắc nghiệm được đánh dấu bằng ô chữ cái A, B, C…, không có vòng
    tròn chọn riêng.
  * Số câu (Câu 1, Câu 2…) nằm trong nhãn bo tròn nền xanh nhạt, ở cả trang làm
    bài và trang kết quả, để dễ thấy chỗ bắt đầu mỗi câu.
* **Trang kết quả** (rà giao diện 2026-12-15):
  * Khi học viên được xem đáp án, khung bên phải (đứng yên khi cuộn, như trang
    làm bài) có dòng đếm hai cột (Đúng, Chưa đúng, Đúng một phần, Chờ chấm,
    Chưa trả lời) và ô số câu tô màu: Đúng xanh lá, Chưa đúng đỏ, Đúng một phần
    vàng, Chờ chấm xanh nhạt viền nét đứt, Chưa trả lời trắng; bấm ô để tới câu
    đó, ô câu đang xem được viền đậm. Nhãn trên mỗi thẻ câu và nhãn Chờ chấm của
    cả lượt dùng cùng màu đó. Dưới đường kẻ mảnh là nút Làm lại và nút Lịch sử
    làm bài. Điểm và thời gian ở khung bên
    trái. Trên điện thoại khung này nằm dưới khung kết quả, không đứng yên; Bắt
    đầu, Nộp lúc, Thời gian làm bài gộp thành một khung nhỏ, mỗi mục một dòng. Đề
    chưa cho xem đáp án thì không có khung phải; hai nút nằm trong khung kết
    quả.
  * Link quay lại trên cùng về Bài thi của tôi; bài trong khóa học về bài học
    hoặc lớp.
  * Câu Đúng/Sai: mỗi ý một dòng, bên phải ghi "Bạn chọn: Đúng · Đáp án: Sai"
    (hoặc "Chưa trả lời · …") như câu Trắc nghiệm. Chỗ trống nhận nhiều cách
    viết ghi "Đáp án: 1 600 (hoặc 1600, 1.600)".
  * Nút **Lịch sử làm bài** mở /assessments/registrations/{id}/history: đầu trang là
    đề (ảnh bìa nhỏ, tên, dạng, số câu, thời gian, số lượt) và nút Làm tiếp hoặc
    Làm lại; dưới là các lần làm, mới nhất ở trên. Mỗi lần một dòng bấm được cả
    dòng: điểm (hoặc "Đúng x/y câu") kèm thanh tỉ lệ và
    con số % ngay sau thanh (tỉ lệ điểm, hoặc tỉ lệ câu đúng với Luyện tập), so với lần trước (▲/▼ số
    câu hoặc số điểm), thời gian làm bài; lần tốt nhất có nhãn Điểm chính thức
    (đề có điểm) hoặc Cao nhất (Luyện tập); lượt đang làm mở Làm tiếp. Link
    quay lại trên cùng về Bài thi của tôi. Lần làm Luyện tập (không hiện điểm) ghi "Đúng x/y câu" thay cho
    "Đã nộp".
  * Câu học viên không trả lời gì ghi "Chưa trả lời", ô số câu xám, không đếm
    vào Sai. Câu Tự luận bỏ trống được 0 điểm ngay khi nộp, không vào hàng Chờ
    chấm, nên trang không ghi "Đã chấm" cho câu đó.
  * Ở cả trang làm bài và trang kết quả, bấm ô số câu thì trang cuộn từ từ tới
    câu đó (dưới một giây); máy đặt chế độ giảm chuyển động thì nhảy ngay.
  * Ngữ liệu dùng chung cho một nhóm câu (bài đọc, bài nghe) hiện đầy đủ ở chỗ
    của nó. Khi cuộn qua, một khung gọn (tên và phần đầu bài, khoảng 15% chiều
    cao màn hình, cuối mờ dần) đứng yên trên cùng, ngay dưới thanh menu (trên
    điện thoại dưới cả thanh "Đã trả lời" của trang làm bài), trong lúc cuộn qua
    các câu của nhóm; qua câu cuối thì khung ẩn. Khung không có thanh cuộn
    riêng. Bấm **Xem thêm** thì khung mở hết bài ngay tại chỗ, có **Thu gọn**;
    bài dài hơn chỗ trống trên màn hình, hoặc bài có ảnh (khung không chép
    ảnh, âm thanh, video), thì trang cuộn lên bài đầy đủ. Bấm ô số câu thì câu
    hiện ngay dưới khung, không bị che (rà giao diện 2026-12-17).
  * Ý bỏ trống (Đúng / Sai, Điền chỗ trống, Nối cặp, Sắp xếp) hiện khung xám
    "Chưa trả lời"; khung đỏ chỉ dành cho ý đã trả lời mà sai. Điểm không đổi.
  * Thời gian làm bài từ một giờ trở lên ghi theo giờ và phút.
  * Câu trắc nghiệm không ghi tên dạng câu. Các dạng khác vẫn ghi để học viên
    biết cách trả lời. Nút Kiểm tra mờ đi khi câu chưa có câu trả lời.
  * Trang làm bài và trang Bài thi tổ hợp không có nút nổi AI Speak và nút cuộn
    lên đầu trang.
* **Tự lưu**: câu trả lời lưu theo từng câu trong lúc làm. Thoát ra rồi mở lại
  thì làm tiếp. Mở cùng bài ở tab hoặc thiết bị khác không ghi đè câu đã trả
  lời ở nơi kia.
* **Đồng hồ** theo giờ máy chủ, chỉnh lại sau mỗi lần lưu câu (khi người giao
  Cộng giờ). Hết giờ trang tự nộp; đang ghi âm thì dừng và lưu, tệp đang gửi
  (ghi âm, tệp Tự luận) được chờ tối đa 15 giây rồi mới nộp. Học viên vắng mặt thì hệ
  thống tự đóng bài (có 30 giây ân hạn) và chấm từ câu đã lưu.
  Còn 10 phút thì đồng hồ chuyển màu cam; còn 5 phút thì chuyển đỏ và hiện chữ
  "Sắp hết giờ". Đề hay chặng ngắn hơn 15 phút thì đổi màu khi còn hai phần ba và
  một phần ba thời gian. Bài thi tổ hợp cũng vậy, trừ lúc đang đếm giờ nghỉ giữa chặng.
* **Nghe**: đếm số lần phát theo giới hạn của đề, hiện "Còn n lần nghe".
* **Nói**: ghi âm trên trình duyệt hoặc tải tệp. Có thể có thời gian chuẩn bị
  (đếm ngược rồi tự ghi, bấm "Nói ngay" để ghi sớm), giới hạn thời gian ghi (hết
  giờ tự dừng và lưu), chỉ ghi âm một lần (không ghi lại, không chọn tệp).
* **Nối cặp**: mỗi vế phải dùng cho một dòng (vế trùng chữ thì đủ số lần nó có).
  Chọn lại vế đang dùng ở dòng khác thì vế đó chuyển sang dòng mới, dòng cũ trống và
  trang báo để học viên chọn lại.
* **Tự luận**: đếm số từ hoặc ký tự khi gõ, cảnh báo khi lệch giới hạn nhưng
  không chặn nộp. Câu bật Cho nộp tệp nhận tối đa 3 tệp (JPG, PNG, WEBP, HEIC,
  PDF, DOCX); tệp hiện link sau khi kiểm an toàn xong.
* **Luyện tập**: mỗi câu tự chấm có nút **Kiểm tra**, chấm ngay và khóa câu đó.
  Câu Tự luận cũng có nút Kiểm tra: bài viết được lưu và khóa, câu ghi Chờ chấm
  (giáo viên vẫn chấm sau), rồi hiện **Đáp án mẫu** để học viên tự so. Trang kết
  quả Luyện tập cũng hiện Đáp án mẫu. Câu Nói không có nút này.
  Câu Điền chỗ trống vẫn hiện câu văn, ô trống thành (n) ____. Kiểm tra luôn
  hiện đúng/sai, đáp án và giải thích của câu đó, dù Hiện kết quả chọn gì; Hiện
  kết quả chỉ áp dụng cho trang kết quả sau khi nộp (form ghi chú điều này). Số
  lượt làm của Luyện tập để trống là không giới hạn, nhập số thì giới hạn đúng
  số đó. Học viên **không thấy điểm** ở Luyện tập: trang làm bài, Kiểm tra, trang
  kết quả, thẻ đề và Lịch sử làm bài chỉ ghi Đúng / Chưa đúng / Đúng một
  phần / Chờ chấm / Đã chấm. Bài vẫn được chấm, giáo viên vẫn thấy điểm. Lượt đã
  mở trước khi đề đổi sang Luyện tập giữ cách hiện cũ (ADR-0036 Amendment 1.25).
* **Rời trang khi thi** (chỉ Đề thi): mỗi lần học viên chuyển tab hoặc cửa sổ
  được ghi lại, học viên thấy hộp nhắc lần thứ mấy. Hệ thống không tự nộp,
  không chặn; giáo viên thấy số lần và tổng thời gian ở trang chấm.
* **Nộp bài**: có hộp xác nhận. Câu Tự luận, Nói bỏ trống được 0 điểm ngay và
  không vào hàng chờ chấm.

---

# 11. Chấm bài

## 11.1 Máy tự chấm

Câu khách quan được chấm ngay khi nộp, theo đáp án của phiên bản. Cách tính
điểm đặt ở từng câu:

| Cách tính | Quy tắc |
|---|---|
| Đúng hết | Đúng toàn bộ mới có điểm. |
| Chia đều | Điểm theo số phần đúng ÷ số phần. Trắc nghiệm nhiều đáp án: chọn sai bị trừ, thấp nhất 0, không có điểm âm. Sắp xếp: đếm mục đứng đúng vị trí. |
| Lũy tiến | Chỉ Đúng / Sai đúng 4 ý: đúng 1, 2, 3, 4 ý được 10%, 25%, 50%, 100% điểm câu (cách chấm của đề thi THPT; trước gọi là Thang THPT). |

Câu một phần (Một đáp án, Đáp án ngắn, Tự luận, Nói) luôn Đúng hết. Sắp xếp và
Nối cặp so theo chữ của mục, nên hai mục cùng chữ đổi chỗ cho nhau vẫn đúng; hai
vế phải trùng chữ thì chọn chữ đó cho cả hai vế trái đều được tính đúng.

## 11.2 Giáo viên chấm

* Bài có câu Tự luận hoặc Nói vào tab **Chờ chấm**. Giáo viên xem bài viết, tệp
  nộp, nghe ghi âm, cho điểm (0 đến điểm tối đa của câu) và nhận xét; có tiêu
  chí chấm thì cho điểm từng tiêu chí. Tab Chờ chấm chỉ có bài đã nộp nên không
  có ô lọc Trạng thái; câu chưa chấm ghi "Chờ chấm · — / điểm tối đa".
* Mỗi lần chấm lại được lưu thành lịch sử; điểm bài tính lại từ điểm hiện hành.
* Chấm xong mọi câu chờ thì bài chuyển "Đã chấm xong" và xét Đạt / Chưa đạt.
* Mỗi câu bấm lưu riêng, trang không tải lại nên điểm đang gõ ở câu khác không
  mất. Bấm "Chờ chấm · còn N câu" để tới câu cần chấm đầu tiên; chấm xong bài,
  nút **Bài tiếp theo chờ chấm** mở bài nộp sớm nhất còn chờ, như thứ tự của tab.
* **Sửa điểm câu tự chấm dạng gõ** (Đáp án ngắn, Đáp án số, Điền chỗ trống):
  bấm "Sửa điểm" dưới câu để mở form, sửa điểm và ghi nhận xét; hệ thống giữ
  điểm máy chấm trong lịch sử.

## 11.3 Ai chấm

* Luôn chấm được: quản trị, người tạo đề.
* **Giáo viên chấm của đề**: gán bằng **Giao chấm** ở danh sách Đề / Bài tập
  (chọn một hay nhiều đề, "Thêm vào" hoặc "Thay thế") hoặc **Giao chấm đề** ở
  trang đề. Quản trị gán cho mọi đề, người tạo đề gán cho đề của mình.
* **Người giữ bài**: giáo viên bấm **Nhận chấm**, hoặc tự nhận khi lưu điểm câu
  đầu tiên của bài chưa ai giữ. Mỗi bài một người giữ; giáo viên khác chỉ xem.
* **Thôi chấm** (người giữ) hoặc **Gỡ người chấm** (quản trị, người tạo đề; có
  hỏi xác nhận): bài về "Chưa ai nhận", điểm đã lưu giữ nguyên. Người giữ ngừng
  hoạt động hoặc mất quyền chấm thì hệ thống tự trả bài.
* Tab Chờ chấm của giáo viên mặc định lọc "Của tôi và chưa ai nhận".

## 11.4 Sửa đáp án sau khi đã thi

Dùng khi phát hiện đáp án của đề sai sau khi học viên đã làm.

* Quản trị và người tạo đề bấm **Sửa đáp án** trên một câu tự chấm ở tab Thống
  kê hoặc trang bài làm, ghi lý do và chọn:
  * **Đổi đáp án đúng**: chọn lại đáp án (trắc nghiệm, Đúng / Sai) hoặc thêm
    đáp án chấp nhận (Đáp án ngắn, Điền chỗ trống).
  * **Cho điểm tất cả**: mọi bài được trọn điểm câu đó. Đáp án đã sửa trước đó
    vẫn giữ; muốn thôi Cho điểm tất cả thì chọn Đổi đáp án đúng và để trống ô
    thêm đáp án.
* Mọi bài đã nộp của phiên bản đó được chấm lại: điểm câu, tổng điểm, Đạt /
  Chưa đạt, điểm chặng và tiến độ khóa học tính lại. Điểm giáo viên đã sửa tay
  được giữ. Bài nộp sau đó chấm theo đáp án mới; câu đã bấm Kiểm tra trong lượt
  Luyện tập còn đang làm cũng được chấm lại ngay, không gửi thông báo.
* Học viên thấy điểm mới, dòng "Đáp án câu này đã được sửa ngày …" và nhận
  thông báo ở chuông; không thấy lý do.
* Phiên bản đề và câu trong ngân hàng không tự đổi. Muốn quay về đáp án gốc thì
  sửa lại một lần nữa.

---

# 12. Kết quả

## 12.1 Học viên

* Trang kết quả hiện theo cài đặt **Hiện kết quả** của đề: điểm, Đạt / Chưa
  đạt, đáp án, giải thích, lời thoại, nhận xét, điểm từng tiêu chí, nhãn "Đúng
  một phần". Số điểm có nhãn **Điểm** đứng trước, cùng dòng; bên phải là nhãn **Tỉ lệ điểm** (ⓘ giải thích: điểm ÷ điểm
  tối đa, so với Điểm đạt) kèm % và thanh tỉ lệ (điện thoại: xuống dưới điểm); Đạt / Chưa đạt ở dòng dưới. Câu trắc nghiệm bỏ trống
  chỉ ghi "Chưa trả lời" ở đầu câu, không thêm dòng "Không trả lời." dưới các
  lựa chọn (rà giao diện 2026-12-17).
* Bài còn câu chờ chấm hiện điểm "— / tổng điểm" và dòng "Tạm tính X điểm từ
  câu đã chấm; còn N câu chờ giáo viên chấm"; điểm và Đạt / Chưa đạt có khi giáo
  viên chấm xong.
* **Đề thi được giao** giữ đáp án, giải thích, điểm từng câu và nhận xét tới
  Giờ đóng cộng thời gian làm bài. Trước đó học viên chỉ thấy tổng điểm và Đạt /
  Chưa đạt; trang ghi "Đáp án và nhận xét hiện từ …". Còn bài đang làm được
  Cộng giờ quá mốc đó thì đáp án chờ tới hạn của bài ấy. Không áp dụng cho Bài
  tập, Luyện tập, Đề thi tự đăng ký và Quiz trong khóa học.
* Bài thi tổ hợp hiện điểm từng chặng và tổng, kể cả khi đáp án còn bị giữ.
* Đề có thang **Xếp loại** thì dưới điểm có dòng "Xếp loại: …"; thẻ đề ở Bài
  kiểm tra của tôi và Kết quả học tập ghi nhãn sau điểm. Nhãn chỉ hiện khi điểm
  được hiện.
* **Điểm chính thức** khi làm nhiều lượt: lượt cao nhất (theo %) trong các lượt
  đã chấm xong; bằng điểm thì lượt nộp trước; chưa có lượt chấm xong thì "Chờ
  chấm". Dùng thống nhất ở Bài thi của tôi, Lịch sử làm bài, trang lượt giao, tiến độ khóa
  học, Thống kê và điểm trung bình của Kết quả học tập. Học viên chỉ thấy điểm
  theo cài đặt Hiện kết quả của đề. Luyện tập không có điểm chính thức.

## 12.2 Quản trị và giáo viên

* **Tất cả bài làm**: tìm theo từ khóa, lọc theo đề, trạng thái, người chấm; nhãn
  Nộp muộn, Lượt giao đã hủy; vẫn liệt kê mọi lượt. Cột **Điểm** có Đạt / Chưa
  đạt hoặc Tạm tính dưới điểm; cột **Tỉ lệ điểm** (kèm ⓘ) đứng riêng cạnh nó (rà
  giao diện 2026-12-17). **Xuất Excel** theo bộ lọc,
  có cột **Tính điểm** đánh dấu lượt chính thức (Luyện tập để trống) và cột **Xếp loại**. Có bài mang
  nhãn thì danh sách có cột **Xếp loại**; chọn một đề có thang thì có thêm ô lọc
  Xếp loại. Bài thi tổ hợp hiện một dòng;
  lượt làm con chỉ hiện ở tab Chờ chấm.
* **Thống kê** theo một đề, **mỗi học viên một lượt** (lượt chính thức): số học
  viên đã nộp kèm tổng số lượt, điểm trung bình, thấp nhất – cao nhất (theo
  thang điểm của đề, vd 1,67 / 10, dòng dưới ghi Tỉ lệ điểm kèm ⓘ; các lượt khác
  tổng điểm thì quy về tổng điểm phiên bản mới nhất), tỉ lệ
  đạt; từng câu có tỉ lệ làm đúng (hoặc điểm trung bình với câu chấm tay) và
  nhãn Dễ (từ 85%) / Khó (từ 30% trở xuống) khi có từ 5 bài trở lên. Học viên
  chưa có lượt chấm xong chỉ vào số "Chờ chấm"; khi còn người chờ chấm, bảng
  từng câu ghi "Tính trên N học viên đã chấm xong; M học viên chờ chấm chưa được
  tính". Cách tính này ghi ngay cạnh ô chọn đề.
* Đề có thang xếp loại: Thống kê có bảng **Phân bố xếp loại** (số bài và tỉ lệ
  mỗi nhãn, theo lượt chính thức). Trang lượt giao ghi nhãn dưới điểm chính thức;
  trang bài làm có ô Xếp loại.
* Link **Xem thang** (trang bài làm, Thống kê, trang lượt giao) mở bảng thang đầy
  đủ: khoảng điểm, nhãn, % của điểm tối đa; trang bài làm tô dòng của bài đó.
  Bảng chỉ để xem, theo thang của phiên bản bài đã làm. Muốn sửa, bấm **Sửa thang
  trong cài đặt đề** (quản trị và người tạo đề): form cài đặt đề mở ở mục Xếp
  loại; sửa xong xuất bản lại, bài đã làm giữ nhãn cũ.
* Đề **Bốc câu mỗi lượt**: bảng từng câu chỉ có câu đã xuất hiện, mỗi câu tính
  trên số lượt gặp nó; thêm bảng **Theo dòng luật** (phiên bản bốc câu mới nhất):
  mỗi dòng có số lần gặp và tỉ lệ đúng, để biết phần nào học viên còn yếu. Trang
  bài làm ghi đây là bộ câu riêng của lượt đó.
* Đề có **Câu tương đương**: thêm bảng **Theo vị trí** (số câu trong nhóm, số lần
  trả lời, tỉ lệ đúng của mỗi vị trí, câu nào hiện cũng tính); bấm **Xem N câu** ở
  một vị trí để thấy từng câu, mỗi câu tính trên số lần nó được trả lời; bảng từng câu chỉ
  có câu đã xuất hiện, câu tương đương ghi "Câu tương đương của vị trí N".
* Thống kê của Bài thi tổ hợp gồm phân bố điểm và số liệu từng chặng (điểm
  trung bình, số bài bỏ chặng, số người chọn từng đề ở chặng tự chọn).
* Trang bài làm hiện câu trả lời theo thứ tự học viên đã thấy, lịch sử chấm, số
  lần rời trang. Ngữ liệu của một nhóm câu hiện đầy đủ; khi cuộn qua, khung
  gọn của nó đứng yên dưới thanh trên cùng, kèm Xem thêm, như trang của học viên
  (mục 10; rà giao diện 2026-12-17). Phần Tóm tắt có ô **Tỉ lệ điểm** riêng cạnh
  ô Điểm, kèm ⓘ giải thích. Câu trắc nghiệm bỏ trống ghi "Chưa trả lời" ở ô điểm
  của câu, không thêm dòng dưới các lựa chọn.

---

# 13. Thông báo cho học viên

Hiện ở chuông trên đầu website học viên:

| Thông báo | Khi nào |
|---|---|
| Bài đã mở | Lúc lượt giao tới giờ mở |
| Sắp hết hạn | 24 giờ trước hạn, gửi người chưa nộp |
| Nhắc từ giáo viên | Giáo viên bấm **Nhắc học viên** ở trang lượt giao (tối đa một lần mỗi 12 giờ) |
| Lịch thi Nói | 24 giờ trước ca; khi trung tâm đặt hộ, khi ca bị hủy hoặc thay đổi |
| Đáp án đã sửa | Sau khi đáp án một câu được sửa và bài được chấm lại |

Mốc thời gian trong thông báo và trên các trang ghi ngày trước giờ, ví dụ
"Đóng lúc 03/12/2026 16:00". Khoảng giờ của ca thi Nói ghi giờ trước, ví dụ
"09:00–09:15 · 03/12/2026".

Nhắc học viên khi chưa đủ 12 giờ từ lần nhắc trước thì nút bị khóa, dưới nút
ghi "Nhắc lại được sau …" kèm giờ được nhắc lại; trang mở từ trước nên nút còn
bấm được thì hộp báo lỗi ghi đúng câu đó.

Chưa có thông báo qua email.

---

# 14. Việc hệ thống tự làm và các giới hạn

Các việc chạy tự động mỗi phút (cần bộ lập lịch của máy chủ đang chạy):

* Đóng bài quá giờ, đóng bài của ghi danh vừa bị hủy còn sót, chuyển chặng của Bài thi tổ hợp, đóng chặng Nói quá hạn.
* Tạo lượt giao của chuỗi giao lặp lại.
* Gửi thông báo bài mở, sắp hết hạn, nhắc lịch thi Nói.
* Chấm lại phần còn lại sau khi sửa đáp án.

Các giới hạn chính:

| Mục | Giới hạn |
|---|---|
| Ảnh đề bài của một câu / ảnh của một ngữ liệu | 5 |
| Ô trong câu Điền chỗ trống | 20 |
| Cặp của Nối cặp, mục của Sắp xếp | 2–10 |
| Tiêu chí trong một bộ tiêu chí chấm | 20 |
| Dòng mỗi lần Nhập Excel / câu mỗi lần Xuất Excel | 500 / 5.000 |
| Câu mỗi lần Ghép tự động | 200 |
| Số lần nghe | 1–10 |
| Thời gian chuẩn bị câu Nói / ghi âm tối đa | 5–600 giây / 10–1.800 giây |
| Tệp nộp cho một câu Tự luận | 3 |
| Chặng của Bài thi tổ hợp / đề của chặng tự chọn | 10 / 2–10 |
| Thời gian một chặng / giờ nghỉ | 600 phút / 0–60 phút |
| Ca mở một lần / chỗ mỗi ca | 40 / 1–50 |
| Ân hạn khi hết giờ | 30 giây |
| Cộng giờ mỗi lần | 5–120 phút |

---

# 15. Chưa có

* Bốc câu mỗi lượt cho Đề thi, chặng của Bài thi tổ hợp, câu Tự luận, Nói và
  câu của ngữ liệu; bốc theo dạng câu hay Mức độ nhận thức.
* Gói đề, bán đề, thanh toán.
* Chia sẻ cho tổ bộ môn; nhiều giáo viên cùng soạn một đề; nhân bản ngữ liệu;
  chuyển quyền sở hữu khi giáo viên nghỉ. (Chia sẻ cho từng giáo viên và giáo
  viên chia sẻ đề của mình đã có, xem mục 6.6.)
* Thang xếp loại hay bảng quy đổi có sẵn (IELTS, TOEIC, VSTEP): người soạn tự
  nhập hoặc chép từ đề khác. Xếp lớp tự động theo nhãn; xếp loại nhiều điều kiện
  (ví dụ "Giỏi khi không môn nào dưới 6,5").
* Kỳ thi nhiều ngày (trừ chặng Nói hẹn giờ), thi thích ứng theo kết quả phần trước.
* Tính năng AI (tạo câu hỏi, gợi ý chấm, nhận xét).
* Nhập đề từ Word; nhập ảnh trong từng lựa chọn, lời thoại ngữ liệu từ Excel.
* Thông báo qua email.
* Nộp hộ học viên.
* Múi giờ riêng theo từng trung tâm (để ADR riêng).
* Kiểm thử bằng micro thật và trên Safari / iOS chưa làm.

---

# 16. Tài liệu liên quan

* [LF-Core-Assessment](../core/LF-Core-Assessment.md): chính sách miền nghiệp
  vụ và trạng thái triển khai.
* [ADR-0025](../adr/ADR-0025-Assessment-Simple-Administration.md): module Kiểm
  tra, đề và phiên bản, ghi danh.
* [ADR-0026](../adr/ADR-0026-Assessment-Rubric.md): tiêu chí chấm.
* [ADR-0027](../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md):
  phân công chấm, nộp tệp tự luận.
* [ADR-0031](../adr/ADR-0031-Learner-Learning-Results.md): Kết quả học tập.
* [ADR-0032](../adr/ADR-0032-Course-Quiz-Activity.md): Quiz trong khóa học.
* [ADR-0036](../adr/ADR-0036-Assessment-Universal-Platform.md): ba chế độ,
  dạng câu, Lượt giao, Bài thi tổ hợp, sửa đáp án; Amendment 1.11–1.16 cho các
  thay đổi của bản 1.1.
* [ADR-0037](../adr/ADR-0037-Notifications.md): thông báo.
* [ADR-0038](../adr/ADR-0038-Assessment-Speaking-Interview-Stage.md): chặng Nói
  hẹn giờ.
* [database/assessment/README.md](../database/assessment/README.md): bảng dữ
  liệu.
