# ADR-0036 — Assessment Universal Platform

Version: 1.8

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-11-30

Proposal Date: 2026-11-27

Approval Date: 2026-11-27

Approved By: LearnForge Architecture Owner

Document Path: adr/ADR-0036-Assessment-Universal-Platform.md

Related ADRs:

* [ADR-0003 — Assessment Foundation](ADR-0003-Assessment-Foundation.md) — giữ nguyên các nguyên tắc nền
* [ADR-0025 — Assessment Simple Administration](ADR-0025-Assessment-Simple-Administration.md) — ADR này sửa một phần
* [ADR-0026 — Assessment Rubric](ADR-0026-Assessment-Rubric.md)
* [ADR-0027 — Assessment Grader Assignment And Essay Files](ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md)
* [ADR-0031 — Learner Learning Results](ADR-0031-Learner-Learning-Results.md)
* [ADR-0032 — Course Quiz Activity](ADR-0032-Course-Quiz-Activity.md)

Related Specification:

* [LF-Core-Assessment](../core/LF-Core-Assessment.md)
* [database/assessment](../database/assessment/README.md)

---

# Context

Module Kiểm tra theo ADR-0025 được thiết kế quanh nhu cầu của trung tâm ngoại
ngữ: sáu dạng câu, nội dung văn bản thuần, phân loại theo kỹ năng nghe – nói –
đọc – viết, ghi danh từng học viên vào từng đề.

Owner nêu ngày 2026-11-26 và 2026-11-27:

1. Khách hàng của LearnForge gồm học sinh lớp 1–12, sinh viên và các trung tâm;
   nội dung gồm cả môn văn hoá (Toán, Lý, Hoá, Văn…), không chỉ ngoại ngữ.
2. Mục tiêu là **một nền tảng Kiểm tra mà đối tượng nào cũng dùng được**: giáo
   viên ngoại ngữ, giáo viên cấp 1, cấp 2, cấp 3 tạo bài tập về nhà và bài thi,
   người làm đề luyện thi đại học, kể cả đề đánh giá năng lực kiểu HSA (nhiều
   phần thi làm liên tiếp, có phần tự chọn môn).
3. Đối tượng nào cũng cần cả bài không đếm giờ lẫn bài có đếm giờ.
4. Giao diện phải trực quan cho từng đối tượng mà hạ tầng không bị rối.

Đối chiếu với hiện trạng cho thấy module chưa đáp ứng ở sáu chỗ: nội dung không
có công thức và định dạng; thiếu dạng câu của đề tốt nghiệp THPT và của bài tập
tiểu học; không có điểm từng phần; phân loại chỉ hợp với ngoại ngữ; không giao
được cho lớp kèm thời hạn; không có bài thi gồm nhiều phần thi có giờ riêng.

Nhiều điểm trong số này sửa quyết định đã duyệt của ADR-0025 (bỏ HSA, văn bản
thuần, không có điểm từng phần, không có thời gian mở / đóng, giao theo lớp làm
sau), nên cần ADR mới trước database docs và migration.

ADR này là **ADR tổng**: ghi mô hình và các quyết định nghiệp vụ đã thống nhất.
Tên bảng, cột và ràng buộc do database docs của từng đợt quyết định (xem
[Lộ trình](#lộ-trình)).

---

# Decision

## D1 — Một lõi, khác biệt nằm ở cấu hình

Mọi đối tượng dùng chung một ngân hàng câu hỏi, một bộ dạng câu, một luồng xuất
bản – làm bài – chấm. Khác biệt giữa các đối tượng nằm ở lớp cấu hình, không ở
module, bảng hay menu riêng.

```text
GIAO DIỆN   "Đang soạn cho ai?" → "Bài tập, Đề thi hay Luyện tập?" → "Từ mẫu nào?"
                  │                          │                          │
CẤU HÌNH      Bộ khung                    Chế độ                     Mẫu đề
                  │                          │                          │
LÕI           Câu hỏi → Nhóm câu → Đề → Bài thi tổ hợp
              Lượt giao → Lượt làm → Chấm
```

Năm quy tắc giữ hạ tầng gọn:

1. **Lõi không đọc bộ khung.** Bộ khung chỉ tác động lúc soạn (ẩn bớt, điền
   sẵn). Câu hỏi và đề lưu giá trị thật của chính nó; làm bài, chấm và thống kê
   không có nhánh theo đối tượng. Đổi hay bỏ một bộ khung không làm hỏng dữ liệu.
2. **Mỗi dạng câu là một khối tự chứa**: tự biết form soạn, cách hiện khi làm
   bài, cách chấm và nội dung chụp khi xuất bản. Luật của sáu dạng hiện có được
   gom về một chỗ trước khi thêm dạng mới.
3. **Một cách tính điểm.** Mỗi dạng trả về điểm từ 0 đến điểm tối đa của câu;
   tổng điểm, đạt / không đạt và thống kê không cần biết dạng câu.
4. **Phân loại bằng cột cố định**, không có trường tuỳ biến theo trung tâm.
5. **Cấu hình do hệ thống cấp sẵn** ở giai đoạn đầu (bộ khung, chế độ, mẫu đề);
   trung tâm chưa tự tạo.

## D2 — Mô hình bốn tầng và Lượt giao

```text
Câu hỏi        dạng + nội dung + đáp án + cách tính điểm
   ↓
Nhóm câu       nhiều câu chung một đoạn đọc / bài nghe (Ngữ liệu, đã có)
   ↓
Đề             các phần, câu, điểm, một đồng hồ (đã có); ba chế độ (D3)
   ↓
Bài thi tổ hợp nhiều chặng làm liên tiếp, mỗi chặng giờ riêng (D5)

Đề / Bài thi tổ hợp → Lượt giao (D4) → Lượt làm → Chấm
```

Tầng dưới không biết tầng trên: câu hỏi không biết mình nằm trong đề nào, đề
không biết mình nằm trong bài thi tổ hợp hay lượt giao nào.

Nguyên tắc snapshot của ADR-0003 và ADR-0025 giữ nguyên ở mọi tầng: nguồn soạn
thảo sửa được, bản đã xuất bản bất biến, lượt làm đọc bản đã xuất bản.

## D3 — Ba chế độ của Đề

Bài tập, Đề thi và Luyện tập là **ba chế độ của cùng một thực thể Đề**, không
phải ba thực thể. Mọi bộ khung đều tạo được cả ba.

| | Bài tập | Đề thi | Luyện tập |
|---|---|---|---|
| Đồng hồ | Không | Có, bắt buộc | Không |
| Số lượt | Vài lượt | 1 | Không giới hạn |
| Biết đúng sai | Sau khi nộp | Sau khi chấm | Ngay từng câu (D10.5) |
| Tính vào kết quả học tập | Có | Có | Không |
| Ai khởi xướng | Giáo viên giao | Giáo viên giao | Học viên tự làm |

* Chọn chế độ thì các cài đặt tự theo bảng trên; giáo viên vẫn chỉnh được, trừ
  hai mục khoá: Đề thi luôn có giờ, Luyện tập không tính vào kết quả.
* "Thi thử" là chế độ Đề thi.
* Kiểm tra đầu vào / xếp lớp: để ngỏ, làm sau (cần thang xếp loại).
* Khảo sát (không có đáp án đúng) không thuộc module Kiểm tra.

## D4 — Lượt giao

Lượt giao là một lần giao một đề (hoặc một bài thi tổ hợp) cho một lớp hoặc một
nhóm học viên, kèm thời gian. Nó tách vận hành khỏi nội dung:

| Thuộc về Đề | Thuộc về Lượt giao |
|---|---|
| Câu hỏi, điểm, các phần | Giao cho ai |
| Chế độ, thời lượng làm bài | Mở từ lúc nào |
| Số lượt, cách hiện kết quả | Hạn nộp / giờ đóng |
| | Ai giao, giao lúc nào |

Học viên có ba đường tới một đề: tự đăng ký đề đang mở đăng ký (giữ nguyên);
được giao (mới, thay "Cấp cho học viên": cấp đề cho vài học viên là một lượt
giao không có hạn); đề nằm trong khoá học qua hoạt động Quiz (giữ nguyên theo
ADR-0032).

Mỗi học viên trong lượt giao vẫn nhận một ghi danh như hiện nay, có tham chiếu
về lượt giao; làm bài, chấm và thống kê không đổi.

1. **Giao cho ai.** Một lớp, hoặc danh sách học viên chọn tay. Học viên vào lớp
   sau khi giao tự nhận bài nếu còn trong hạn; học viên rời lớp giữ bài đã làm,
   không làm lượt mới.
2. **Quá hạn nộp (Bài tập).** Vẫn cho nộp, đánh dấu "nộp muộn", giáo viên tự
   quyết khi chấm. Mỗi lượt giao có tuỳ chọn "khoá khi hết hạn".
3. **Giờ đóng (Đề thi).** Phải bắt đầu trong khung giờ mở; đã bắt đầu thì được
   làm hết thời lượng của đề, kể cả khi vượt giờ đóng.
4. **Phiên bản đề.** Lượt giao chốt phiên bản đề tại lúc giao, như hoạt động
   Quiz của khoá học.
5. **Số lượt.** Theo cài đặt của đề; chưa cho mỗi lượt giao đặt riêng.
6. **Ai được giao.** Quản trị giao mọi đề cho mọi lớp; giáo viên giao đề mình
   tạo cho lớp mình dạy.

Luyện tập không cần lượt giao. Giao lặp lại: Amendment 1.4 (D4.7). Nhắc nhở qua
thông báo: làm sau, cần ADR-0037 Thông báo.

## D5 — Bài thi tổ hợp

```text
Bài thi tổ hợp
 ├─ Chặng 1 · có giờ riêng · cố định:  một đề
 ├─ Chặng 2 · có giờ riêng · cố định:  một đề
 └─ Chặng 3 · có giờ riêng · tự chọn:  chọn K trong N đề
```

1. **Ghép từ các đề đã xuất bản; đồng hồ đặt ở chặng**, không ở đề thành phần.
   Thời lượng và số lượt riêng của đề thành phần không dùng khi nằm trong tổ
   hợp; khi giao riêng thì vẫn dùng. Mỗi đề thành phần vẫn sinh lượt làm, câu
   trả lời và chấm như một đề thường.
2. **Chuyển chặng.** Làm theo thứ tự; xong chặng nào khoá chặng đó. Nộp sớm thì
   sang chặng sau ngay; thời gian thừa không cộng dồn.
3. **Đồng hồ chạy liên tục.** Hết giờ một chặng thì chặng sau tự bắt đầu, dù thí
   sinh có mặt hay không. Chặng trôi qua mà không làm tính 0 điểm.
4. **Chặng tự chọn.** Người soạn đặt "chọn K trong N"; thí sinh chọn khi bắt đầu
   chặng đó, chọn xong không đổi.
5. **Kết quả.** Điểm từng chặng và tổng điểm. Mỗi chặng có thể đặt số điểm quy
   đổi (tỉ lệ thuận). Chưa có thang chuẩn hoá theo độ khó câu hỏi.
6. **Xuất bản.** Tổ hợp có nháp và xuất bản; khi xuất bản chốt phiên bản của
   từng đề thành phần.
7. **Giao và số lượt.** Được giao hoặc mở đăng ký như một đề; số lượt đặt trên
   tổ hợp. Chỉ có ở chế độ Đề thi.
8. **Ai ghép.** Quản trị ghép từ mọi đề của trung tâm; giáo viên chỉ từ đề mình
   tạo.

Bài thi tổ hợp khác "gói đề": gói đề là nhiều đề bán hoặc cấp chung, làm lúc nào
cũng được; bài thi tổ hợp làm liền một mạch trong một lần ngồi.

Làm sau: giờ nghỉ định sẵn giữa các chặng, chặng thi nói theo lịch hẹn, thống kê
riêng cho tổ hợp.

## D6 — Bộ khung

Bộ khung là bộ cấu hình cho một nhóm đối tượng. Nó quyết định bốn thứ: dạng câu
đưa ra trước, trường phân loại hiển thị (và trục của "Ghép tự động"), công cụ
soạn bật sẵn, mẫu đề gợi ý.

| | Ngoại ngữ | Tiểu học | THCS | THPT | Tổng quát |
|---|---|---|---|---|---|
| Dạng câu đưa ra trước | Trắc nghiệm, Điền chỗ trống, Nói, Tự luận | Nối cặp, Sắp xếp, Điền chỗ trống, chọn tranh | Trắc nghiệm, Điền chỗ trống, Tự luận | Trắc nghiệm, Đúng / Sai nhiều ý, Đáp án số, Tự luận | Tất cả |
| Trường phân loại | Kỹ năng, Độ khó | Độ khó | Mức độ nhận thức | Mức độ nhận thức | Độ khó |
| Công cụ bật sẵn | Số lần nghe, ghi âm | Ảnh trong lựa chọn | Công thức | Công thức | Tất cả |
| Mẫu đề gợi ý | TOPIK, kiểm tra kỹ năng | Phiếu bài tập | 15 phút, giữa kỳ | Tốt nghiệp THPT, đánh giá năng lực | Đề trống |

1. **Gắn vào danh mục gốc**, danh mục con kế thừa. Đầu các trang Kiểm tra có ô
   "Đang soạn cho: …": chọn xong thì danh sách câu hỏi, ngữ liệu, đề chỉ hiện
   phần thuộc bộ khung đó và form mở theo bộ khung đó. Lựa chọn được nhớ theo
   người dùng; trung tâm chỉ bật một bộ khung thì ô này không hiện.
2. **Năm bộ khung ban đầu:** Ngoại ngữ, Tiểu học, THCS, THPT, Tổng quát. Tổng
   quát dành cho đại học và mọi trường hợp khác. "Luyện thi" không phải bộ
   khung: dùng bộ khung THPT cộng mẫu đề và bài thi tổ hợp.
3. **Một danh mục gốc một bộ khung**; danh mục con không đặt lại.
4. **Không giới hạn nội dung.** Đề thuộc bộ khung này vẫn thêm được câu của bộ
   khung khác; tổ hợp ghép được đề từ nhiều bộ khung.
5. **Chưa có danh mục thì dùng Tổng quát** và hiện ở mọi lựa chọn "Đang soạn
   cho". Không bắt buộc chọn danh mục.
6. **Đổi bộ khung của danh mục đã có câu hỏi: cho phép.** Dữ liệu giữ nguyên, kể
   cả giá trị của trường đang bị ẩn.
7. **Quản trị bật bộ khung, giáo viên chỉ dùng.** Lần đầu vào module, quản trị
   chọn trung tâm dạy gì; hệ thống tạo sẵn danh mục gốc tương ứng.

Luôn có lối "hiện tất cả dạng" để dùng dạng câu ngoài nhóm đưa ra trước.

## D7 — Nội dung có định dạng và công thức

Mở lại quyết định văn bản thuần của Owner ngày 2026-11-06.

1. Nội dung câu hỏi có định dạng và công thức.
2. **Lưu văn bản có đánh dấu, không lưu HTML.** Người soạn dùng thanh công cụ và
   khung xem trước. Không cần bộ làm sạch HTML; Nhập / Xuất Excel, snapshot và
   tìm kiếm giữ nguyên là chữ.
3. **Định dạng đợt đầu:** đậm, nghiêng, gạch chân, chỉ số trên và dưới, công
   thức toán, công thức hoá học, xuống dòng. Chưa có bảng, màu chữ, cỡ chữ.
4. **Áp dụng cho:** đề bài, lựa chọn, giải thích, đáp án mẫu, nội dung ngữ liệu.
   Bài làm của học viên vẫn là chữ thường; bài cần viết công thức thì nộp ảnh
   (ADR-0027 D5).
5. **Ảnh không chèn giữa dòng chữ.** Một câu có tối đa 5 ảnh, hiện dưới đề bài
   theo thứ tự; mỗi lựa chọn có thể kèm 1 ảnh.
6. **Gõ công thức bằng thanh công cụ chèn mẫu** (phân số, căn, mũ, chỉ số…), xem
   trước ngay. Trình gõ công thức trực quan: làm sau.
7. **Nội dung cũ và Excel giữ nguyên.** Câu đã soạn hiển thị như trước.
8. **Thành phần dùng chung**, đợt này chỉ áp dụng trong module Kiểm tra.

Làm sau: nhập đề từ tệp Word, bảng, ảnh xen giữa chữ.

## D8 — Dạng câu

Người soạn thấy chín dạng:

| Dạng | Tình trạng |
|---|---|
| Trắc nghiệm một đáp án | Giữ |
| Trắc nghiệm nhiều đáp án | Giữ, thêm điểm từng phần |
| Đúng / Sai | Mở rộng: 1–6 ý, mỗi ý chọn Đúng hoặc Sai |
| Đáp án ngắn | Mở rộng: thêm kiểu số bên cạnh kiểu chữ |
| Điền chỗ trống | Mới |
| Nối cặp | Mới |
| Sắp xếp | Mới |
| Tự luận | Giữ |
| Nói | Giữ |

1. **Đúng / Sai nhiều ý** là một dạng duy nhất; 4 ý là dạng phần II của đề tốt
   nghiệp THPT.
2. **Đáp án ngắn kiểu số** so theo giá trị ("0,5" và "0.5" là một), có "sai số
   cho phép" tuỳ chọn. Chưa nhận phân số.
3. **Điền chỗ trống** soạn ngay trong đề bài; mỗi ô có thể có nhiều đáp án chấp
   nhận; mỗi ô là ô gõ hoặc ô chọn từ danh sách.
4. **Nối cặp** cho thêm mục gây nhiễu. Nối cặp và Sắp xếp trên điện thoại không
   bắt kéo thả.
5. **Giáo viên sửa được điểm câu tự chấm dạng gõ chữ** (Đáp án ngắn, Điền chỗ
   trống), có ghi lịch sử. Các dạng chọn không cho sửa.
6. **Thêm trường "Mức độ nhận thức" bốn bậc**: nhận biết, thông hiểu, vận dụng,
   vận dụng cao.
7. **Excel đợt đầu:** nhập và xuất sáu dạng cũ, Đúng / Sai nhiều ý, đáp án số và
   Điền chỗ trống. Nối cặp và Sắp xếp chỉ soạn bằng form.

## D9 — Điểm từng phần

Sửa ADR-0025 D10 ("Không có điểm từng phần"). Mỗi câu có một "Cách tính điểm":

* **Đúng hết mới có điểm** — cách hiện nay; mọi câu đã có giữ cách này.
* **Chia đều theo số ý đúng.**
* **Thang THPT** — chỉ cho Đúng / Sai 4 ý: đúng 1 ý 10%, 2 ý 25%, 3 ý 50%, 4 ý
  100% điểm của câu.

Quy tắc đi kèm:

* Mặc định theo bộ khung: THPT dùng thang THPT cho Đúng / Sai 4 ý và chia đều
  cho các dạng nhiều ý khác; các bộ khung còn lại mặc định chia đều.
* Trắc nghiệm nhiều đáp án khi chia đều: chọn sai bị trừ tương ứng, thấp nhất 0.
* Không có điểm âm cho cả câu.
* Cách tính điểm đi theo câu và được chụp vào phiên bản khi xuất bản; bài đã làm
  không bị tính lại.
* Kết quả có thêm trạng thái "đúng một phần"; thống kê từng câu dùng điểm trung
  bình đạt được cho các dạng có điểm từng phần.

## D10 — Giới hạn khi làm bài

1. **Số lần nghe đặt ở Đề**, không ở audio. Mặc định: Đề thi 2 lần, Bài tập và
   Luyện tập không giới hạn. Trình duyệt đếm và server ghi nhớ (tải lại trang
   không nghe thêm được). Đây không phải biện pháp chặn tuyệt đối.
2. **Tách lời thoại.** Ngữ liệu và câu hỏi có audio có hai ô: "Nội dung hiện khi
   làm bài" và "Lời thoại"; lời thoại chỉ hiện sau khi nộp, cùng lúc với đáp án.
   Dữ liệu cũ giữ nguyên chỗ.
3. **Tự luận:** đặt được số từ hoặc số ký tự tối thiểu và tối đa. Trang làm bài
   hiện bộ đếm và cảnh báo, không chặn nộp; người chấm thấy số từ.
4. **Nói:** đặt được thời gian ghi âm tối đa, hết giờ tự dừng; vẫn cho ghi lại
   trước khi nộp.
5. **Luyện tập:** học viên bấm kiểm tra từng câu để biết đúng sai và xem giải
   thích ngay. Chỉ chế độ Luyện tập có; Bài tập và Đề thi vẫn theo ADR-0025 D10
   (không gửi đáp án trước khi lượt làm kết thúc).

Trộn thứ tự câu và lựa chọn, rời trang khi thi: Amendment 1.2 (D10.6, D10.7).
"Chỉ ghi âm một lần", thời gian chuẩn bị trước khi nói: Amendment 1.3 (D10.8,
D10.9).

## D11 — Mẫu cấu trúc đề

Một mẫu chứa bộ khung, chế độ mặc định, thời lượng và danh sách phần; mỗi phần
có **chỉ tiêu**: số câu, dạng câu, điểm mỗi câu, cách tính điểm. Mẫu của bài thi
tổ hợp chứa thêm các chặng.

1. **Mẫu đợt đầu:** Đề trống (mọi bộ khung); Kiểm tra 15 phút và Kiểm tra giữa
   kỳ / cuối kỳ (THCS, THPT); Tốt nghiệp THPT theo từng môn; Phiếu bài tập (Tiểu
   học); TOPIK I (Ngoại ngữ); Đánh giá năng lực kiểu HSA (tổ hợp). Số câu và
   thời lượng của từng mẫu kỳ thi lấy theo cấu trúc chính thức đã công bố.
2. **Chỉ tiêu là gợi ý, không chặn.** Trang ghép đề hiện tiến độ từng phần;
   xuất bản lệch chỉ tiêu thì cảnh báo nhưng vẫn cho. "Ghép tự động" bốc theo
   chỉ tiêu.
3. **Dựng xong thì đề tự do**, không còn ràng buộc với mẫu.
4. **Thêm "Nhân bản đề"** (kèm câu hoặc chỉ khung), là cách để trung tâm có mẫu
   riêng khi chưa có màn quản lý mẫu.

---

# Thay đổi so với các ADR trước

| Trước | ADR-0036 |
| --- | --- |
| ADR-0025 Phạm vi: "Đề tổ hợp kiểu HSA: bỏ" | Bài thi tổ hợp (D5) |
| ADR-0025 Phạm vi: "Giao đề theo lớp: làm sau"; D7: "Không có thời gian mở/đóng" | Lượt giao có lớp, giờ mở, hạn nộp (D4) |
| ADR-0025 D5: sáu dạng câu; kỹ năng và độ khó | Chín dạng (D8); thêm mức độ nhận thức |
| ADR-0025 D6: `assessment_type` chỉ là nhãn để lọc | Ba chế độ có cài đặt đi kèm (D3) |
| ADR-0025 D7: admin / giáo viên "cấp" đề cho từng học viên | "Cấp" trở thành lượt giao không hạn (D4) |
| ADR-0025 D10: "Không có điểm từng phần" | Cách tính điểm theo từng câu (D9) |
| ADR-0025 D10: không gửi đáp án trước khi lượt làm kết thúc | Giữ cho Bài tập và Đề thi; Luyện tập cho kiểm tra từng câu (D10.5) |
| ADR-0025 D11: chỉ câu tự luận / nói được chấm tay | Thêm sửa điểm câu tự chấm dạng gõ chữ (D8.5) |
| Owner 2026-11-06: nội dung văn bản thuần | Văn bản có đánh dấu, có công thức (D7) |
| ADR-0025 D3: danh mục chỉ để nhóm | Danh mục gốc mang bộ khung (D6) |
| ADR-0025 D12: đáp án hiện ngay ở `immediately`, hoặc ở `after_grading` khi chấm xong | Đề thi được giao: đáp án và nhận xét chờ tới khi lượt giao đóng (D4.8, Amendment 1.7) |
| ADR-0025 D8: hết lượt thì học viên đăng ký lại để có lượt mới | Tự đăng ký một đề một lần; làm lại qua Lượt giao (D4.9, Amendment 1.7) |
| ADR-0036 D4: ba đường tới một đề chạy song song | Đề thi không vừa Mở đăng ký vừa được giao (D4.10, Amendment 1.7) |
| ADR-0025 D10, ADR-0036 D9: câu chọn đáp án không sửa điểm được | Sửa đáp án của phiên bản và chấm lại (D9.6, Amendment 1.8) |

Giữ nguyên: nguyên tắc nền của ADR-0003 (tenant, snapshot, chấm ở server, file
thuộc Media, Assessment chỉ sinh bằng chứng); quyền trong tenant của ADR-0025 D9;
rubric (ADR-0026); phân công chấm và nộp tệp (ADR-0027); Quiz trong khoá học
(ADR-0032). "Kết quả học tập" (ADR-0031) không tính lượt làm ở chế độ Luyện tập.

---

# Ngoài phạm vi

* Kiểm tra đầu vào / xếp lớp và thang xếp loại: để ngỏ, làm sau.
* Bộ luyện tập theo luật (mỗi lượt một bộ câu bốc từ ngân hàng): làm sau, cần
  ADR riêng như ADR-0025 đã ghi.
* Gói đề, thanh toán, bán đề: làm sau.
* Chia sẻ câu hỏi và đề giữa giáo viên: giai đoạn 2 theo ADR-0025. Hệ quả: giáo
  viên chỉ giao và ghép đề mình tạo (D4.6, D5.8).
* Nhập đề từ tệp Word, mọi tính năng AI.
* Trung tâm tự tạo bộ khung và mẫu đề.
* Khảo sát.

---

# Lộ trình

| Đợt | Nội dung | Quyết định |
|---|---|---|
| 0 | Sửa các lỗi từ đợt rà 2026-11-26 (nộp bài từ tab cũ ghi đè đáp án, so khớp đáp án ngắn, các lỗi mức thấp) | Không thuộc ADR này |
| 1 | Gom luật dạng câu về một chỗ; nội dung có định dạng và công thức; nhiều ảnh, ảnh trong lựa chọn | D1.2 và D7 xong 2026-11-27 |
| 2 | Điểm từng phần; dạng câu mới và mở rộng; mức độ nhận thức; sửa điểm tay | D8, D9 xong 2026-11-27 |
| 3 | Bộ khung, ba chế độ, mẫu đề, nhân bản đề, giới hạn khi làm bài | D3, D6, D10, D11 xong 2026-11-27 |
| 4 | Lượt giao | D4 xong 2026-11-27 |
| 5 | Bài thi tổ hợp | D5 xong 2026-11-27 |
| 3A | Trộn thứ tự câu và lựa chọn; rời trang khi thi | Amendment 1.2, xong 2026-11-27 |
| 3B | Chỉ ghi âm một lần; thời gian chuẩn bị trước khi nói | Amendment 1.3, xong 2026-11-28 |
| 3C-1 | Giao lặp lại theo tuần | Amendment 1.4, xong 2026-11-28 |
| 3C-2 | Nhắc nhở Lượt giao qua thông báo | [ADR-0037](ADR-0037-Notifications.md), xong 2026-11-28 |
| 3D-1 | Giờ nghỉ giữa chặng; thống kê riêng của Bài thi tổ hợp | Amendment 1.5, xong 2026-11-28 |
| 3D-2 | Gắn Bài thi tổ hợp vào khoá học | [ADR-0032 Amendment 1.3](ADR-0032-Course-Quiz-Activity.md), xong 2026-11-28 |
| 3D-3 | Chặng Nói theo lịch hẹn | [ADR-0038](ADR-0038-Assessment-Speaking-Interview-Stage.md), xong 2026-11-28 |
| 3E | Trình gõ công thức trực quan; bảng; ảnh xen giữa chữ | Amendment 1.6, xong 2026-11-28 |

* Mỗi đợt có database docs riêng và được rà trước khi viết migration, theo
  Architecture Workflow của dự án.
* Mỗi đợt xong là dùng được; không đợt nào để lại tính năng dở dang chờ đợt sau.

---

# Consequences

* Đợt 1 đến 5 đều đổi cấu trúc dữ liệu của miền Assessment. Mức rà soát khi
  triển khai là HIGH ([LF-Regression-Audit](../quality/LF-Regression-Audit.md)):
  chạm snapshot đã xuất bản, cách chấm và route học viên.
* Phiên bản đề và lượt làm đã có phải tiếp tục đọc và chấm đúng như lúc tạo: câu
  cũ giữ "đúng hết mới có điểm", nội dung cũ hiển thị như trước.
* Thêm thư viện hiển thị công thức ở phía trình duyệt. Không thêm bộ làm sạch
  HTML vì không lưu HTML.
* Lượt giao theo lớp nối Assessment với Cohort. Assessment vẫn chỉ sinh bằng
  chứng; lớp và khoá học tự quyết việc của mình (ADR-0003).
* Lượt làm có thêm nguồn quyền từ bài thi tổ hợp, bên cạnh ghi danh vào đề và
  Enrollment + Version Activity. Quy tắc "mỗi lượt làm đúng một nguồn quyền" của
  ADR-0025 D7 giữ nguyên.
* Sau khi duyệt phải cập nhật `LF-Core-Assessment.md`,
  `database/assessment/README.md`, tài liệu các bảng bị đổi hoặc thêm, LF-INDEX
  và Manifest, theo từng đợt.

---

# Alternatives Rejected

* **Module hoặc menu riêng cho từng đối tượng**: nhân bản toàn bộ luồng soạn,
  làm bài và chấm; trái mục tiêu một nền tảng dùng chung.
* **Tách Bài tập và Đề thi thành hai thực thể**: trùng phần làm bài và chấm;
  khác biệt chỉ là cài đặt (ADR-0025 đã bác vì cùng lý do).
* **Hạn nộp và giờ mở đặt trên Đề**: giao cùng một đề cho hai lớp với hai hạn
  khác nhau phải nhân bản đề.
* **Giờ riêng và tự chọn đặt trong từng phần của một đề**: đề thành phần không
  dùng lại được, một người phải soạn cả đề.
* **Đồng hồ đặt ở đề thành phần của tổ hợp**: không làm được chặng "chọn K trong
  N đề làm chung một khoảng thời gian".
* **Chọn bộ khung mỗi lần tạo câu hoặc đề**: nhiều thao tác, dữ liệu dễ lẫn.
* **Trình soạn thảo lưu HTML**: cần bộ làm sạch ở server, làm hỏng Nhập / Xuất
  Excel, phải bóc thẻ ở snapshot, tìm kiếm và thống kê.
* **Trường phân loại tuỳ biến theo trung tâm**: làm rối truy vấn, bộ lọc và
  "Ghép tự động".

---

# Amendment 1.2 — Trộn thứ tự và rời trang khi thi (Approved 2026-11-27)

Hai mục "Làm sau" của D10, làm ở đợt 3A. Owner chốt nghiệp vụ ngày 2026-11-27:
trộn câu trong từng phần; rời trang thì ghi lại và nhắc, không tự nộp. Owner
duyệt toàn văn và tài liệu database ngày 2026-11-27 ("Duyệt, làm tiếp"). Đã làm
2026-11-27 (migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`, test
`AssessmentShuffleAndLeavesTest`).

## D10.6 — Trộn thứ tự câu và lựa chọn

1. **Hai cài đặt của Đề:** "Trộn thứ tự câu" và "Trộn thứ tự lựa chọn", chụp vào
   phiên bản khi xuất bản. Chọn chế độ thì điền sẵn: Đề thi bật cả hai, Bài tập
   và Luyện tập tắt cả hai; người soạn vẫn đổi được. Bài thi tổ hợp không có cài
   đặt này: mỗi đề thành phần dùng cài đặt của phiên bản đã chốt.
2. **Trộn câu trong từng phần.** Thứ tự các phần giữ nguyên. Trong một phần, đơn
   vị được trộn là một câu lẻ hoặc cả nhóm câu của một ngữ liệu; câu trong nhóm
   ngữ liệu giữ thứ tự. Đề không chia phần thì cả đề là một phần.
3. **Trộn lựa chọn** chỉ cho Trắc nghiệm một đáp án và nhiều đáp án. Nhãn A, B,
   C… gán lại theo vị trí mới. Câu có lựa chọn kiểu "Tất cả các đáp án trên" đặt
   **"Giữ nguyên thứ tự lựa chọn"** ở câu hỏi. Đúng / Sai, Đúng / Sai nhiều ý,
   Điền chỗ trống không trộn; Nối cặp và Sắp xếp giữ cách trộn một lần khi xuất
   bản (D8.4).
4. **Thứ tự chốt riêng cho mỗi lượt làm** lúc bắt đầu và không đổi sau đó (tải
   lại trang vẫn như cũ). Lượt làm lại có thứ tự mới. Trang làm bài, trang kết
   quả của học viên và trang chấm của giáo viên cùng hiện đúng thứ tự học viên
   đã thấy, số câu theo thứ tự đó. Xem trước đề và Thống kê theo thứ tự của
   phiên bản.
5. Lượt làm đã có và phiên bản đã xuất bản giữ nguyên (không trộn).

## D10.7 — Rời trang khi đang làm Đề thi

1. **Chỉ áp cho Đề thi** (`exam`), kể cả lượt làm con của Bài thi tổ hợp và hoạt
   động Quiz của khoá học dùng Đề thi. Không có cài đặt bật / tắt.
2. **Một lần rời trang** là khi trang làm bài bị ẩn (đổi tab, thu nhỏ, khoá máy)
   hoặc cửa sổ mất tiêu điểm sang ứng dụng khác, từ 2 giây trở lên. Trang tự
   chuyển (nộp bài, Nộp chặng, quay về trang bài thi tổ hợp) không tính. Đóng
   hoặc tải lại trang rồi mở lại tính là một lần rời, kéo dài đến lúc mở lại.
3. **Ghi lại** thời điểm rời và quay lại theo giờ server. Lượt làm kết thúc khi
   học viên còn đang rời thì lần rời đó kết thúc ở lúc nộp. Tối đa 100 lần mỗi
   lượt làm.
4. **Nhắc học viên** khi quay lại bằng hộp thông báo của trang làm bài: đã rời
   trang lần thứ mấy, mỗi lần đều được ghi lại và giáo viên xem được. Không tự
   nộp, không chặn làm tiếp.
5. **Giáo viên thấy** ở trang chấm của lượt làm: số lần, tổng thời gian và danh
   sách từng lần. Trang bài thi tổ hợp cộng các chặng.
6. Đây là dấu hiệu để giáo viên xem xét, không phải biện pháp chặn: không phát
   hiện được máy thứ hai, và có thể tính cả lúc máy tự khoá.

## Còn làm sau

"Chỉ ghi âm một lần", thời gian chuẩn bị trước khi nói: Amendment 1.3. Nhắc nhở
và giao lặp lại (3C); giờ nghỉ, thống kê riêng, gắn vào khoá học, chặng Nói theo
lịch hẹn của Bài thi tổ hợp (3D); trình gõ công thức trực quan, bảng, ảnh xen
giữa chữ (3E).

## Dữ liệu

Cột `shuffle_questions`, `shuffle_options` ở `quizzes` và `quiz_versions`;
`keep_option_order` ở `questions` (chụp vào `question_snapshot`);
`paper_order` ở `attempts`; bảng mới `core_assessment_attempt_leaves`. Chi tiết
ở các tài liệu bảng (Amendment D10.6–D10.7).

---

# Amendment 1.3 — Thi Nói: ghi âm một lần, thời gian chuẩn bị (Approved 2026-11-28)

Hai mục "Làm sau" còn lại của D10.4, làm ở đợt 3B. Owner chốt nghiệp vụ ngày
2026-11-28: "Chỉ ghi âm một lần" đặt ở Đề, Đề thi bật sẵn; thời gian chuẩn bị
đếm ngược rồi tự ghi âm, server nhớ lúc bắt đầu. Owner duyệt toàn văn và tài
liệu database ngày 2026-11-28 ("Duyệt, làm tiếp"). Đã làm 2026-11-28 (migration
`2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`, test
`AssessmentSpeakingOnceAndPrepareTest`).

## D10.8 — Chỉ ghi âm một lần

1. **Cài đặt của Đề** "Chỉ ghi âm một lần", chụp vào phiên bản khi xuất bản.
   Chọn chế độ thì điền sẵn: Đề thi bật, Bài tập và Luyện tập tắt; người soạn
   vẫn đổi được. Bài thi tổ hợp không có cài đặt này: mỗi đề thành phần dùng cài
   đặt của phiên bản đã chốt.
2. **Khi bật**, mỗi câu Nói của lượt làm chỉ lưu một bản ghi: bấm Ghi âm là ghi,
   bấm Dừng (hoặc hết thời gian ghi âm tối đa) là lưu. Không có nút Ghi lại,
   không chọn tệp có sẵn. Học viên nghe lại bản vừa ghi ngay trên trang.
3. **Server từ chối bản ghi thứ hai** của câu đã có bản ghi; gửi lại đúng tệp đã
   lưu thì bỏ qua. Lưu không thành công (mất mạng) thì trang giữ bản ghi và cho
   gửi lại chính bản đó, không cho ghi bản mới.
4. Chưa có bản ghi nào được lưu thì vẫn ghi được, kể cả sau khi đóng trang giữa
   lúc đang ghi. Đây không phải biện pháp chặn tuyệt đối, giống số lần nghe.
5. Tắt thì như D10.4: ghi lại được trước khi nộp.

## D10.9 — Thời gian chuẩn bị trước khi nói

1. **Đặt ở từng câu Nói**: số giây chuẩn bị từ 5 đến 600; để trống là không có.
   Chụp vào phiên bản khi xuất bản. Áp cho mọi chế độ.
2. **Câu có thời gian chuẩn bị** hiện nút "Bắt đầu" thay cho "Ghi âm". Bấm thì
   trang xin quyền micro trước; được quyền mới bắt đầu đếm ngược chuẩn bị. Hết
   giờ chuẩn bị, trang tự ghi âm. Nút "Nói ngay" bắt đầu ghi sớm hơn.
3. **Server nhớ lúc bắt đầu chuẩn bị**, một lần cho mỗi câu trong mỗi lượt làm.
   Tải lại trang thì đếm tiếp phần còn lại; hết rồi thì hiện nút Ghi âm ngay,
   không chuẩn bị lại. Giờ theo server.
4. Chuẩn bị chỉ có trước lần ghi đầu. Ghi lại (khi đề không bật D10.8) thì ghi
   ngay.
5. Không có micro hoặc học viên không cho quyền thì trang báo như hiện nay; chọn
   tệp có sẵn vẫn được khi đề không bật D10.8 (khi đó không có chuẩn bị).
6. Hết giờ chuẩn bị mà trình duyệt không tự ghi được (ví dụ quyền micro bị thu
   lại), trang hiện nút Ghi âm để học viên bấm.
7. Thời gian làm bài của đề vẫn chạy trong lúc chuẩn bị; hết giờ làm bài thì nộp
   như hiện nay.

## Còn làm sau

Nhắc nhở và giao lặp lại (3C); giờ nghỉ, thống kê riêng, gắn vào khoá học, chặng
Nói theo lịch hẹn của Bài thi tổ hợp (3D); trình gõ công thức trực quan, bảng,
ảnh xen giữa chữ (3E).

## Dữ liệu

Cột `record_once` ở `quizzes` và `quiz_versions`; `prepare_seconds` ở
`questions` (chụp vào `question_snapshot`); `prepare_started_at` ở `answers`.
Chi tiết ở các tài liệu bảng (Amendment D10.8–D10.9).

---

# Amendment 1.4 — Giao lặp lại theo tuần (Approved 2026-11-28)

Mục "Làm sau" của D4, làm ở đợt 3C-1. Owner chốt ngày 2026-11-28: giao lặp theo
tuần; làm giao lặp trước, nhắc nhở sau. Nhắc nhở (đợt 3C-2) cần nền tảng thông
báo dùng chung nên có ADR riêng (ADR-0037); Owner đã chọn chuông trong web trước
(email để sau), nhắc lúc bài mở, trước hạn 24 giờ và khi giáo viên bấm "Nhắc".
Owner duyệt toàn văn và tài liệu database ngày 2026-11-28 ("Duyệt, làm tiếp").
Đã làm 2026-11-28 (migration `2026_11_28_000200_create_assessment_assignment_series`,
kiểm trên MariaDB 11.4; tác vụ `assessment:run-assignment-series` chạy mỗi phút;
test `AssessmentAssignmentSeriesTest`; thử trên trình duyệt).

## D4.7 — Giao lặp lại

1. **Chuỗi giao lặp.** Khi giao cho một lớp, người giao bật "Lặp lại hằng tuần"
   và chọn: các thứ trong tuần, giờ mở, thời hạn mỗi lần (số ngày và giờ sau giờ
   mở; để trống là không hạn), "khoá khi hết hạn" (chỉ Bài tập), ngày bắt đầu và
   ngày kết thúc (cách nhau tối đa một năm).
2. **Chỉ giao cho lớp.** Danh sách học viên chọn tay không lặp được.
3. **Mỗi lần đến giờ mở**, server tạo một lượt giao như D4: thành viên đang ở lớp
   nhận ghi danh, học viên vào lớp sau nhận theo D4.1. Lượt giao chốt phiên bản
   hiện hành của đề **lúc tạo**: xuất bản bản mới thì các lần sau dùng bản mới,
   lần đã tạo giữ bản của nó. Trước giờ mở, lần đó chưa có và học viên chưa thấy.
4. **Lần đầu** là lần có giờ mở từ lúc tạo chuỗi trở đi. Lần bị lỡ (máy chủ dừng)
   được tạo bù nếu chưa qua hạn của nó; lần không hạn được tạo bù trong vòng 24
   giờ. Quá thế thì bỏ qua.
5. **Chuỗi tự dừng** và ghi lý do khi một lần không tạo được: đề bị lưu trữ hoặc
   không còn phiên bản, lớp không còn hoạt động, người tạo chuỗi không còn quyền
   giao (D4.6), hoặc giờ của lần đó không hợp lệ với chế độ của phiên bản (D4.2,
   D4.3). Hết ngày kết thúc thì chuỗi kết thúc.
6. **Dừng chuỗi:** người tạo hoặc quản trị bấm "Dừng". Các lượt giao đã tạo giữ
   nguyên. Chuỗi không sửa được: muốn đổi thì dừng và tạo chuỗi mới.
7. **Mỗi lượt giao của chuỗi** sửa và huỷ riêng như lượt giao thường; huỷ một
   lần không dừng chuỗi.
8. **Quyền** như D4.6, kiểm lúc tạo chuỗi và lúc tạo từng lần (theo người tạo
   chuỗi). Ai thấy được lượt giao thì thấy chuỗi của nó.
9. Ngày giờ theo múi giờ của hệ thống (Asia/Ho_Chi_Minh).
10. Danh sách Lượt giao có thêm mục "Giao lặp lại": đề, lớp, lịch, lần mở kế
    tiếp, trạng thái và lý do dừng; lượt giao thuộc chuỗi có nhãn "Lặp hằng
    tuần".

## Dữ liệu

Bảng mới `core_assessment_assignment_series`; cột `series_id`, `series_date` ở
`core_assessment_quiz_assignments`. Chi tiết ở các tài liệu bảng (Amendment
D4.7).

---

# Amendment 1.5 — Giờ nghỉ giữa chặng, thống kê Bài thi tổ hợp (Approved 2026-11-28)

Hai mục "Làm sau" của D5, làm ở đợt 3D-1. Owner chốt ngày 2026-11-28: chia 3D
thành ba đợt (3D-1 giờ nghỉ và thống kê; 3D-2 gắn vào khoá học; chặng Nói theo
lịch hẹn để sau cùng); giờ nghỉ định sẵn, vào chặng sau sớm được; thống kê gồm
tổng, từng chặng và đề của chặng tự chọn. Owner duyệt toàn văn, tài liệu
database và bốn điểm chốt ngày 2026-11-28 ("Duyệt, làm tiếp"). Đã làm
2026-11-28 (migration `2026_11_28_000400_add_assessment_stage_break_minutes`, kiểm
trên MariaDB 11.4; test trong `AssessmentCompositeExamTest`; thử trên trình
duyệt: soạn chặng có giờ nghỉ, học viên nghỉ rồi chặng sau tự bắt đầu, trang
Thống kê).

## D5.9 — Giờ nghỉ giữa chặng

1. **Người soạn đặt số phút nghỉ sau từng chặng** (0–60; 0 là không nghỉ). Chặng
   cuối không có giờ nghỉ.
2. **Đồng hồ vẫn chạy liên tục** (D5.3). Chặng kết thúc, sớm hay hết giờ, thì
   giờ nghỉ bắt đầu; hết giờ nghỉ, chặng sau tự bắt đầu, dù thí sinh có mặt hay
   không.
3. **Vào sớm.** Trong giờ nghỉ, thí sinh bấm "Vào chặng sau" (có xác nhận) thì
   chặng sau bắt đầu ngay; giờ nghỉ còn lại bỏ, không cộng dồn.
4. **Màn giờ nghỉ** hiện đồng hồ đếm ngược, tên và giờ của chặng sau. Trong giờ
   nghỉ không xem hay sửa được chặng trước.
5. **Thời lượng của phiên bản tổ hợp** là tổng giờ các chặng cộng tổng giờ nghỉ
   (giờ dài nhất của một lần ngồi). Chặng tự chọn vẫn chọn đề khi chặng bắt đầu,
   tức sau giờ nghỉ.
6. Giờ nghỉ chốt vào phiên bản khi xuất bản, như giờ chặng (D5.6).

## D5.10 — Thống kê Bài thi tổ hợp

Tab Thống kê của một Bài thi tổ hợp đọc lượt làm tổ hợp (không đọc lượt làm con
như đề thường), trong phạm vi người xem được thấy như mọi thống kê:

1. **Tổng:** số bài nộp, đã chấm xong, chờ chấm; điểm trung bình, cao nhất, thấp
   nhất (%); tỉ lệ đạt; phân bố điểm theo 10 khoảng 10%.
2. **Từng chặng:** điểm tối đa, điểm trung bình, cao nhất, thấp nhất (điểm tính
   vào tổng, tức điểm quy đổi nếu có), số bài bỏ chặng (chặng trôi qua không có
   câu trả lời hoặc chưa chọn đề).
3. **Chặng tự chọn:** mỗi đề thành phần có số người chọn và điểm trung bình
   (điểm gốc, %).
4. Chỉ tính bài đã chấm xong cả tổ hợp; gộp mọi phiên bản của tổ hợp, chặng
   nhận theo thứ tự chặng của phiên bản mới nhất.

Thống kê từng câu của đề thành phần vẫn xem ở chính đề đó (lượt làm con không
tính vào, như hiện nay).

## Còn làm sau

Gắn Bài thi tổ hợp vào khoá học (3D-2): Owner chốt luật như Đề thi đơn (hoạt
động Quiz chọn được đề tổ hợp, chốt phiên bản lúc xuất bản khoá, số lượt, điểm
đạt và kết quả học tập lấy từ tổ hợp, học viên làm bằng màn chặng hiện có); viết
thành Amendment của ADR-0032 ở đợt đó. Chặng Nói theo lịch hẹn: làm sau, cần ADR
riêng.

## Dữ liệu

`break_minutes` ở `core_assessment_quiz_stages` và
`core_assessment_quiz_version_stages`. Không thêm cột ở
`core_assessment_attempt_stages`: giờ nghỉ là khoảng giữa `submitted_at` của
chặng trước và `started_at` của chặng sau. Thống kê không đổi dữ liệu. Chi tiết
ở các tài liệu bảng (Amendment D5.9).

## Điểm Owner chốt khi duyệt

Owner duyệt cả bốn điểm ngày 2026-11-28:

1. Giờ nghỉ tối đa 60 phút mỗi lần.
2. Giờ nghỉ áp cho cả chặng kết thúc vì hết giờ, không chỉ chặng nộp sớm.
3. Tổ hợp đã xuất bản không có giờ nghỉ (giữ 0); muốn có thì sửa nháp và xuất
   bản lại.
4. Số bài bỏ chặng tính chặng không có câu trả lời nào.

# Amendment 1.6 — Trình gõ công thức, bảng, ảnh xen giữa chữ (Approved 2026-11-28)

Ba mục "Làm sau" của D7, làm ở đợt 3E. Owner chốt ngày 2026-11-28: công thức gõ
trong popup trực quan; học viên chưa gõ công thức (D7.4 giữ nguyên); bảng đơn
giản, không gộp ô; ảnh là khối đứng giữa các đoạn, ba cỡ. Cả ba vẫn lưu bằng
văn bản có đánh dấu (D7.2): không lưu HTML, không đổi schema. Owner duyệt toàn
văn và bốn điểm chốt ngày 2026-11-28 ("Duyệt, làm tiếp").

## D7.9 — Trình gõ công thức trực quan

1. **Nút ∑ mở popup gõ công thức trực quan**: phân số, căn, mũ, chỉ số hiện
   ngay khi gõ, có bàn phím công thức ảo trên điện thoại và máy tính bảng. Hai
   nút phân số và căn mở popup với mẫu tương ứng.
2. **Lưu không đổi:** popup trả về LaTeX và chèn vào ô dạng `\( … \)` như hiện
   nay. Câu đã soạn, phiên bản đã xuất bản, Excel không đổi.
3. **Sửa công thức có sẵn:** đặt con trỏ trong một `\( … \)` rồi bấm ∑, popup mở
   với công thức đó; bấm Chèn thì thay đúng chỗ.
4. **Công thức hoá học** (`\ce{…}`) và công thức popup không đọc được mở ở chế
   độ gõ LaTeX: ô chữ kèm xem trước. Nút H₂O giữ như cũ.
5. **Xem trước bằng KaTeX**, cùng bộ vẽ trang học viên dùng. Công thức KaTeX
   không vẽ được thì không chèn được, popup báo lỗi.
6. **Thư viện MathLive** (npm, giấy phép MIT), chạy ở trình duyệt, không gọi
   dịch vụ ngoài; chỉ tải khi mở popup lần đầu ở trang soạn. Trang học viên
   không tải.
7. **Học viên chưa gõ công thức.** Bài làm vẫn là chữ thường; bài cần công thức
   thì nộp ảnh (ADR-0027 D5). Đáp án ngắn vẫn so chữ và số (D8).

## D7.10 — Bảng

1. **Nút Bảng** mở hộp: chọn số hàng, số cột, có dòng tiêu đề hay không, điền
   từng ô rồi Chèn. Đặt con trỏ trong một bảng có sẵn rồi bấm Bảng thì hộp mở
   với bảng đó, thêm hoặc bớt được hàng, cột.
2. **Bảng đơn giản:** không gộp ô. Tối đa 10 cột, 30 hàng.
3. **Ô có định dạng** như chữ thường: đậm, nghiêng, gạch chân, chỉ số, công
   thức, ô trống `[[n]]` của Điền chỗ trống. Mỗi ô một dòng, không xuống dòng
   trong ô.
4. **Áp dụng cho** đề bài, giải thích, đáp án mẫu, nội dung ngữ liệu. Không áp
   dụng cho lựa chọn và lời thoại.
5. **Màn hình hẹp:** bảng cuộn ngang trong khung của nó, trang không vỡ.
6. **Nơi chỉ hiện chữ** (danh sách, tiêu đề, trích đoạn) hiện mỗi hàng một
   dòng, các ô cách nhau bằng ` | `. Xuất Excel ghi nguyên văn bản đã lưu; nhập
   Excel vẫn là văn bản thuần (D7.7).

## D7.11 — Ảnh xen giữa chữ

1. **Nút Ảnh** đặt một trong các ảnh đã tải của câu (hoặc ngữ liệu) vào vị trí
   con trỏ, chọn cỡ nhỏ, vừa (mặc định) hoặc rộng. Ảnh không phóng to quá cỡ
   gốc.
2. **Ảnh là khối đứng riêng giữa các đoạn**, không nằm trong dòng chữ, không
   nằm trong ô bảng.
3. **Ảnh đã đặt trong chữ không hiện lại dưới đề bài**; ảnh chưa đặt vẫn hiện
   dưới đề bài theo thứ tự như hiện nay (D7.5). Một ảnh đặt được nhiều lần.
4. **Áp dụng cho** đề bài và nội dung ngữ liệu. Ngữ liệu nhận tối đa 5 ảnh như
   câu hỏi (hiện là 1).
5. **Không lưu được** khi chữ trỏ tới ảnh chưa tải hoặc vừa xoá; trình soạn báo
   "Ảnh n chưa có".
6. **Phiên bản đã xuất bản** vẽ ảnh theo danh sách ảnh đã chụp vào phiên bản, nên
   sửa ảnh của câu sau đó không đổi bài đã giao.

## Dữ liệu

Không đổi schema. Thêm cú pháp vào `markup` (bảng, ảnh) ở
`core_assessment_question_contents` (ngữ liệu dùng chung cú pháp); ngữ liệu
dùng 5 dòng `prompt_image` (`sort_order` 1–5) ở
`core_assessment_question_media`, như câu hỏi. Chi tiết ở các tài liệu bảng
(Amendment 2026-11-28, 3E).

## Điểm Owner chốt khi duyệt

Owner duyệt cả bốn điểm ngày 2026-11-28:

1. Ngữ liệu nâng từ 1 lên 5 ảnh (D7.11.4).
2. Chữ trỏ tới ảnh không có thì chặn lưu, không lưu kèm cảnh báo (D7.11.5).
3. Bảng viết tay sai cú pháp (thiếu dấu `|`, vượt 10 cột hoặc 30 hàng) hiện
   nguyên như chữ, không báo lỗi khi lưu; bảng chèn bằng hộp Bảng luôn đúng.
4. Không có mô tả ảnh (alt) riêng; trình đọc màn hình đọc "Ảnh n".

---

# Amendment 1.7 — Đề thi được giao: giờ công bố đáp án, tự đăng ký một lần (Approved 2026-11-30)

Rà soát module ngày 2026-11-30 tìm ra hai chỗ làm kỳ thi thật mất chặt chẽ: đề
chỉ có câu tự chấm hiện đáp án ngay lúc nộp trong khi lượt giao còn mở, và "đăng
ký lại" cho lượt mới không giới hạn. Phân tích ở
[LF-Assessment-Exam-Integrity-Proposal](../quality/LF-Assessment-Exam-Integrity-Proposal.md)
(phần 1 và 2). Owner duyệt cả sáu điểm của đề xuất ngày 2026-11-30 ("Duyệt cả
6"). Không đổi schema. Đã làm 2026-11-30 (test `AssessmentAssignmentTest`,
`AssessmentLearnerTest`).

## D4.8 — Giờ công bố đáp án của Đề thi được giao

1. **Phạm vi:** lượt làm ở chế độ Đề thi thuộc một Lượt giao có Giờ đóng, gồm
   Bài thi tổ hợp và lượt làm con của nó.
2. **Giờ công bố** = Giờ đóng của lượt giao + thời lượng làm bài của phiên bản +
   ân hạn nộp muộn. Học viên vào phút cuối vẫn làm đủ giờ (D4.3), nên trước mốc
   này còn người đang làm.
3. **Trước giờ công bố** học viên thấy tổng điểm và Đạt / Chưa đạt theo cách hiện
   kết quả của đề; chưa thấy đáp án đúng, giải thích, lời thoại, đúng sai và điểm
   từng câu, nhận xét và điểm tiêu chí.
4. **Từ giờ công bố** hiện đúng theo `show_result_mode` (ADR-0025 D12). "Chỉ hiện
   điểm" và "Không hiện" không đổi.
5. Giờ công bố tính từ lượt giao mỗi lần đọc, không lưu: sửa Giờ đóng thì đổi
   theo. Trang kết quả ghi giờ đáp án hiện.
6. **Giao Đề thi phải có Giờ đóng** (lượt giao thường và chuỗi giao lặp). Lượt
   giao có trước Amendment này mà không có Giờ đóng giữ nguyên, không giữ đáp án
   và sửa được mà vẫn để trống; lượt giao đã có Giờ đóng thì không bỏ được.
   Chuỗi giao lặp của Đề thi tạo trước đó mà không có hạn tự dừng ở lần kế tiếp
   với lý do giờ không hợp chế độ (D4.7.5).
7. Không áp dụng cho Bài tập, Luyện tập, Đề thi học viên tự đăng ký và Quiz
   trong khoá học.
8. Chấp nhận: cùng một đề giao cho hai lớp ở hai khung giờ là hai lượt giao, lớp
   đóng trước thấy đáp án trước. Không gộp giờ công bố của nhiều lượt giao.

## D4.9 — Tự đăng ký một lần

1. Mỗi học viên tự đăng ký một đề một lần, ở mọi chế độ. Đã có ghi danh
   `self_registered` của đề đó (`active`, `exhausted` hay `cancelled`) thì không
   tự đăng ký nữa. Sửa ADR-0025 D8.
2. Cho làm lại là việc của người giao: một Lượt giao học viên chọn tay cho một
   ghi danh mới với đủ số lượt (D4).
3. Trang "Đề thi của tôi" và danh mục đề không còn nút "Đăng ký lại"; hiện lời
   nhắc báo giáo viên.
4. Ghi danh đã có giữ nguyên. Khi có thanh toán đề, mua lại để có lượt mới là
   quyết định riêng.

## D4.10 — Đề thi: Mở đăng ký và Lượt giao không chạy cùng lúc

1. Đề thi đang Mở đăng ký thì không giao được (lượt giao thường và từng lần của
   chuỗi giao lặp).
2. Đề thi có lượt giao đang hiệu lực (chưa huỷ, chưa qua Giờ đóng hoặc không có
   Giờ đóng) thì không mở đăng ký được.
3. Chế độ xét theo phiên bản hiện hành của đề. Bài tập và Luyện tập không bị
   ràng buộc. Cần cả hai thì nhân bản đề (D11.4).
4. Đề đang ở cả hai trạng thái từ trước giữ nguyên; quy tắc chặn thao tác mới.

## D4.11 — Ghi chú đã làm đề trước đó

Trang lượt giao ghi dưới tên học viên số lượt đã nộp của chính đề đó ngoài lượt
giao này (tự đăng ký, lượt giao khác, khoá học, chặng của bài thi tổ hợp). Chỉ để
người giao biết; không chặn.

## Dữ liệu

Không đổi schema. Quy tắc ở
[core_assessment_quiz_registrations](../database/assessment/core_assessment_quiz_registrations.md)
và [core_assessment_quiz_assignments](../database/assessment/core_assessment_quiz_assignments.md)
(Amendment 2026-11-30).

---

# Amendment 1.8 — Sửa đáp án sau khi đã thi (Approved 2026-11-30)

Phần 3 của
[LF-Assessment-Exam-Integrity-Proposal](../quality/LF-Assessment-Exam-Integrity-Proposal.md):
phiên bản đề bất biến gồm cả đáp án đúng, nên đáp án đánh nhầm không sửa được
sau khi học viên đã nộp. Owner duyệt ngày 2026-11-30 (điểm 5 và 6 của đề xuất)
và duyệt tài liệu database cùng ngày ("Duyệt, làm tiếp"). Đã làm 2026-11-30
(migration `2026_11_30_000100_create_assessment_version_question_corrections`,
kiểm trên MariaDB 11.4; tác vụ `assessment:apply-key-corrections` chạy mỗi phút;
test `AssessmentKeyCorrectionTest`).

## D9.6 — Sửa đáp án của một câu trong phiên bản

1. **Ai:** quản trị và người tạo đề.
2. **Ở đâu:** nút "Sửa đáp án" trên từng câu ở tab Thống kê của đề và ở trang
   bài làm. Bắt buộc ghi lý do.
3. **Cho điểm tất cả:** mọi lượt làm phiên bản đó được trọn điểm câu này, kể cả
   bỏ trống. Dùng cho mọi dạng câu tự chấm.
4. **Đổi đáp án đúng:** Một đáp án, Nhiều đáp án, Đúng / Sai chọn lại đáp án
   đúng trong các lựa chọn đã chụp; Đáp án ngắn, Điền chỗ trống thêm đáp án được
   chấp nhận. Nối cặp và Sắp xếp ở đợt đầu chỉ có "Cho điểm tất cả".
5. **Chấm lại một lần** mọi lượt đã nộp của phiên bản đó. Câu trả lời đổi điểm
   có thêm một bản ghi chấm loại `key_correction`; điểm cũ ở lại lịch sử. Tổng
   điểm, đạt / không đạt, điểm chặng của Bài thi tổ hợp và tiến độ khoá học tính
   lại; tiến độ đã hoàn thành không thu hồi (ADR-0032 D3).
6. Điểm người chấm đã sửa tay cho câu đó ở một lượt làm được giữ; màn sửa báo số
   lượt như vậy.
7. **Phiên bản không đổi.** Bản sửa lưu ở bảng riêng; đáp án hiệu lực là bản sửa
   hiện hành. Lượt làm sau trên phiên bản đó chấm theo đáp án đã sửa. Sửa lại thì
   bản sau thay bản trước, lịch sử giữ đủ.
8. **Học viên** thấy điểm mới, đáp án đã sửa và dòng báo câu đã được sửa (theo
   quyền xem đáp án, D4.8); nhận thông báo chuông khi điểm đổi (ADR-0037).
9. Câu trong ngân hàng không tự đổi; màn sửa nhắc và dẫn tới câu để sửa cho các
   lần xuất bản sau.

## Dữ liệu

Bảng mới `core_assessment_version_question_corrections`; `grading_type` thêm
`key_correction` và cột `correction_id` ở `core_assessment_gradings`. Chi tiết ở
các tài liệu bảng (Amendment 2026-11-30, D9.6).

## Điểm Owner chốt khi duyệt tài liệu database

1. Đổi đáp án đúng của câu gõ chữ chỉ thêm đáp án chấp nhận, không bỏ đáp án cũ.
2. Điểm người chấm đã sửa tay cho câu đó được giữ, không bị chấm lại đè lên.
3. Không có nút hoàn tác: quay về đáp án gốc bằng một bản sửa mang đáp án gốc.

---

# Owner Decisions (2026-11-26 và 2026-11-27)

Owner thống nhất trong hội thoại, theo thứ tự:

* Đối tượng khách hàng và mục tiêu một nền tảng dùng chung (Context).
* Ba chế độ Bài tập, Đề thi, Luyện tập; Kiểm tra đầu vào / xếp lớp để ngỏ.
* Lượt giao: đồng ý cả sáu điểm (D4).
* Bài thi tổ hợp: đồng ý cả tám điểm (D5).
* Bộ khung: đồng ý cả bảy điểm (D6).
* Nội dung có định dạng và công thức: đồng ý cả tám điểm (D7).
* Dạng câu và điểm từng phần: đồng ý cả chín điểm (D8, D9).
* Mẫu đề, giới hạn khi làm bài, thứ tự các đợt: đồng ý cả ba nhóm, giữ thứ tự
  đợt 0 → 5 (D10, D11, Lộ trình).

Ba nội dung được nêu trong hội thoại nhưng Owner chưa trả lời riêng; Owner xác
nhận cả ba khi duyệt ADR ngày 2026-11-27:

1. Năm quy tắc hạ tầng của D1.
2. Bảng cài đặt mặc định của ba chế độ và hai mục khoá ở D3.
3. Danh sách "Ngoài phạm vi": Bộ luyện tập theo luật, Gói đề, Khảo sát.

---

# Owner Approval

```text
Role: LearnForge Architecture Owner
Date: 2026-11-27
Decision: Approved — duyệt toàn văn, gồm ba nội dung trên; bắt đầu đợt 1
```

---

## Owner

Architecture Team

## Primary Consumers

* Developer
* Reviewer
* AI Agent
