# ADR-0036 — Assessment Universal Platform

Version: 1.26

Status: Approved

Implementation Status: Implemented

Last Updated: 2026-12-14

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

> Bỏ bởi Amendment 1.16 (2026-12-02): không còn bộ khung, form luôn như Tổng quát.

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
   Điền chỗ trống. Nối cặp và Sắp xếp chỉ soạn bằng form. *Cập nhật 2026-12-10:
   Nối cặp, Sắp xếp, ngữ liệu, ảnh và âm thanh nhập được (Amendment 1.23, D7.12).*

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

> D11.1–D11.3 bỏ bởi Amendment 1.16 (2026-12-02); giữ D11.4 và chỉ tiêu của phần.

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

* Kiểm tra đầu vào / xếp lớp và thang xếp loại: để ngỏ, làm sau. *Cập nhật
  2026-12-10: thang xếp loại có ở Amendment 1.22 (D9.8); xếp lớp vẫn để ngỏ.*
* Bộ luyện tập theo luật (mỗi lượt một bộ câu bốc từ ngân hàng): làm sau, cần
  ADR riêng như ADR-0025 đã ghi. *Cập nhật 2026-12-10: có ở
  [ADR-0039](ADR-0039-Assessment-Draw-Rules.md) cho Luyện tập và Bài tập.*
* Gói đề, thanh toán, bán đề: làm sau.
* Chia sẻ câu hỏi và đề giữa giáo viên: giai đoạn 2 theo ADR-0025. Hệ quả: giáo
  viên chỉ giao và ghép đề mình tạo (D4.6, D5.8). *Cập nhật 2026-12-10: câu hỏi,
  ngữ liệu Dùng chung và nhân bản đề chung có ở
  [ADR-0040](ADR-0040-Assessment-Shared-Bank.md).*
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
| 3F | Bảng quy đổi điểm chặng, cách tính tổng, điểm liệt | Amendment 1.20, xong 2026-12-08 |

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
   > Sửa bởi Amendment 1.17 (2026-12-04): khi mở đăng ký, xét phiên bản đã chốt lúc giao.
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

# Amendment 1.9 — Tab Bộ khung, bộ khung mặc định (Approved 2026-12-01)

> Được thay bởi Amendment 1.10 (2026-12-02): bỏ bộ khung mặc định, "Đang soạn
> cho" và màn hình lần đầu; tab Bộ khung chỉ để xem.

Rà soát phần 1 của module Kiểm tra (Danh mục, Bộ khung) ngày 2026-12-01. Owner
chốt trong hội thoại: trang Danh mục có hai tab, Danh mục (mở sẵn) và Bộ khung;
tab Bộ khung chỉ để xem và chọn bộ khung mặc định; "Đang soạn cho" luôn mở ở bộ
khung mặc định; nội dung của bộ khung không còn dùng vẫn hiện. Thiết lập bên
trong mỗi bộ khung chỉ để xem vì hệ thống chạy theo registry trong code (D1 quy
tắc 5 giữ nguyên). Sửa D6.1 và D6.7.

Lý do: quản trị không có chỗ thấy bộ khung quyết định những gì; lưu trữ danh
mục gốc làm câu hỏi, ngữ liệu, đề bên trong biến mất khỏi mọi danh sách khi
tenant còn từ hai bộ khung khác (đã chạy thử xác nhận ngày 2026-12-01).

## D6.8 — Tab Bộ khung của Danh mục

1. **Trang Danh mục có hai tab**: Danh mục (mở sẵn) và Bộ khung. Chỉ
   `customer_admin`; không thêm mục menu.
2. Tab Bộ khung có câu hỏi **"Bạn muốn thêm kiểm tra cho đối tượng nào?"**: chọn
   một trong năm bộ khung làm **mặc định**, bấm Lưu.
3. Bảng năm bộ khung, **chỉ xem**: tên, ý nghĩa, nhãn Mặc định, bộ khung có đang
   trong "Đang soạn cho" không; những gì bộ khung quyết định (dạng câu đưa ra
   trước, trường phân loại, công cụ bật sẵn, trục Ghép tự động, mẫu đề gợi ý,
   cách tính điểm câu mới), đọc thẳng từ registry `Frameworks` và
   `QuizTemplates`; số danh mục gốc, câu hỏi, ngữ liệu, đề thuộc bộ khung.
4. **Bộ khung đang dùng** (các lựa chọn của "Đang soạn cho") là bộ khung của các
   danh mục gốc `active` **cộng bộ khung mặc định**. Không có gì thì chỉ Tổng
   quát. Không có nút bật / tắt: thêm bộ khung bằng danh mục gốc hoặc bằng cách
   chọn nó làm mặc định.
5. **Lần đầu vào module** (D6.7 sửa): tenant chưa lưu bộ khung mặc định thì
   quản trị được dẫn tới tab Bộ khung ở dạng "Trung tâm dạy gì?": chọn các bộ
   khung và một bộ khung mặc định; mỗi bộ khung chọn có một danh mục gốc mang tên
   bộ khung như trước. Bỏ qua thì Tổng quát là mặc định và không tạo danh mục.

## D6.1 sửa — "Đang soạn cho" mở ở bộ khung mặc định

1. Mỗi lần đăng nhập, "Đang soạn cho" ở Câu hỏi, Ngữ liệu, Đề / Bài tập mở ở bộ
   khung mặc định của trung tâm.
2. Người soạn đổi được; lựa chọn giữ trong phiên đăng nhập (session), không nhớ
   sang lần đăng nhập sau và không nhớ trên thiết bị khác.
3. Lựa chọn trong session không còn là bộ khung đang dùng thì mở bộ khung mặc
   định.
4. Chỉ một bộ khung đang dùng thì ô không hiện, như trước.

## D6.9 — Nội dung của bộ khung không còn dùng

1. Câu hỏi, ngữ liệu, đề có danh mục thuộc một bộ khung không còn dùng (mọi
   danh mục gốc của nó đã lưu trữ và nó không phải mặc định) **hiện ở mọi lựa
   chọn "Đang soạn cho"**, như nội dung không có danh mục (D6.5). Nội dung không
   bao giờ bị ẩn vì bộ khung.
2. Form của các bản ghi đó vẫn mở theo bộ khung của danh mục gốc.
3. Danh mục thuộc bộ khung không còn dùng không được đưa ra để chọn cho nội dung
   mới; bản ghi đang mang danh mục đó giữ nguyên khi lưu.

## Dữ liệu

Bảng mới `core_assessment_settings` (cài đặt module Kiểm tra của tenant, một
dòng; cột `default_framework`). Migration điền dòng cho tenant đã dùng module:
mặc định là bộ khung đầu tiên (thứ tự registry) của các danh mục gốc `active`,
không có thì Tổng quát. Bảng `core_assessment_user_preferences` không còn dùng
và bị xoá trong cùng migration. Chi tiết ở tài liệu bảng (Amendment 2026-12-01).

## Điểm Owner chốt

Owner duyệt bản đầu ("Duyệt, làm tiếp") rồi đổi ý cùng ngày 2026-12-01: không
thêm mục menu, bộ khung là tab thứ hai của Danh mục, chỉ xem và chọn mặc định;
bộ khung đang dùng theo danh mục gốc cộng mặc định.

1. Lựa chọn "Đang soạn cho" giữ trong phiên đăng nhập; đăng nhập lại mở bộ khung
   mặc định.
2. Không có bật / tắt bộ khung; danh mục gốc vẫn chọn được cả năm bộ khung.
3. Xoá bảng `core_assessment_user_preferences`.

---

# Amendment 1.10 — Bộ khung theo danh mục, form tự đổi (Approved 2026-12-02)

> Được thay bởi Amendment 1.16 (2026-12-02): bỏ bộ khung.

Owner xem lại phần Bộ khung ngày 2026-12-01 và 2026-12-02: luồng hiện tại cứng
nhắc. Quản trị phải chọn bộ khung ngay lần đầu vào module; ô "Đang soạn cho" lọc
mọi danh sách; form chỉ cho chọn danh mục của bộ khung đang chọn. Owner chốt:
gỡ luồng đó, bộ khung đặt ngầm qua danh mục, form câu hỏi tự đổi theo danh mục
được chọn; các phần khác (Đề, Lượt giao, làm bài, chấm, kết quả) không đổi.

Thay D6.1, D6.5, D6.7 và toàn bộ Amendment 1.9 (D6.8, D6.1 sửa, D6.9). Giữ D6.2
(năm bộ khung), D6.3 (một danh mục gốc một bộ khung), D6.4 (không giới hạn nội
dung), D6.6 (đổi bộ khung giữ dữ liệu), bảng của D6, câu "hiện tất cả dạng", và
D1 quy tắc 1 (bộ khung chỉ ảnh hưởng lúc soạn; làm bài, chấm, thống kê không rẽ
nhánh theo nó). Registry `Frameworks` và `QuizTemplates` giữ nguyên.

## D6.10 — Bộ khung lấy từ danh mục

1. **Đặt ở danh mục gốc**, trong form danh mục (ô "Bộ khung", mặc định Tổng
   quát); danh mục con kế thừa. Quản trị đặt; giáo viên chỉ dùng.
2. **Form câu hỏi liệt kê mọi danh mục `active`** của trung tâm. Chọn hoặc đổi
   danh mục thì form đổi ngay, không tải lại trang, theo bộ khung của danh mục
   gốc: dạng câu đưa ra trước, trường phân loại, công cụ soạn bật sẵn.
3. **Không chọn danh mục thì Tổng quát**: hiện đủ dạng câu, đủ trường, đủ công
   cụ. Không bắt buộc danh mục, như trước.
4. **Trường đã có giá trị luôn hiện**, kể cả khi bộ khung đang chọn không hiện
   trường đó; người soạn thấy và xoá được. Lưu không đổi giá trị của trường
   người soạn không động tới (D6.6).
5. **Cách tính điểm mặc định** (Thang THPT cho Đúng / Sai ở THPT) chỉ áp cho câu
   mới khi người soạn chưa tự chọn cách tính; đổi danh mục sau khi đã chọn tay
   không ghi đè.
6. **Ngữ liệu** theo cùng cách: ô Kỹ năng hiện theo bộ khung của danh mục đã
   chọn, hoặc khi đã có giá trị.
7. **Đề**: công cụ Số lần nghe và Ghi âm một lần ở form đề theo bộ khung của danh
   mục đề, đổi ngay khi đổi danh mục; đề đang có giá trị thì vẫn hiện (như
   trước). Ghép tự động lấy trục theo bộ khung của danh mục đề (như trước).
8. **Tạo đề từ mẫu**: hiện mọi mẫu, chia nhóm theo bộ khung (Đề trống đứng đầu).
   Không còn lọc mẫu theo "Đang soạn cho".
9. **Nhập câu hỏi từ Excel**: tệp mẫu có cột theo bộ khung của danh mục chọn ở
   trang nhập; chưa chọn danh mục thì tệp mẫu Tổng quát (đủ cột). Đọc tệp vẫn
   theo tên cột như trước.

## D6.11 — Gỡ bỏ

1. **Ô "Đang soạn cho"** ở đầu các trang Kiểm tra và lựa chọn lưu trong session.
2. **Lọc danh sách theo bộ khung.** Danh sách Câu hỏi, Ngữ liệu, Đề hiện mọi bản
   ghi người dùng được xem, lọc bằng danh mục như trước. Bộ lọc dạng câu và
   trường phân loại ở danh sách hiện đủ.
3. **Màn hình "Trung tâm dạy gì?"** lần đầu vào module, và việc tự tạo danh mục
   gốc theo bộ khung.
4. **Bộ khung mặc định** và khái niệm "bộ khung đang dùng". Mọi danh mục gốc
   `active` đều chọn được; nội dung không bao giờ bị ẩn vì bộ khung.
5. **Tab Bộ khung** của trang Danh mục: xem điểm Owner cần chốt số 1.

## Dữ liệu

Không đổi cột của bảng đang dùng. `core_assessment_categories.framework` và hai
CHECK của nó giữ nguyên (danh mục gốc luôn có bộ khung, mặc định `general`).

Bảng `core_assessment_settings` (Amendment 1.9) chỉ giữ bộ khung mặc định nên
không còn dùng. Migration `2026_12_01_000100_create_assessment_settings` chưa
commit, mới chạy trên DB dev: xem điểm Owner cần chốt số 2.

## Điểm Owner chốt

Owner duyệt ngày 2026-12-02 ("Duyệt"), cùng hai đề xuất:

1. **Tab Bộ khung giữ, chỉ để xem**: bảng năm bộ khung và những gì mỗi bộ khung
   quyết định, số danh mục gốc và nội dung thuộc bộ khung; bỏ câu hỏi chọn mặc
   định và cột "đang dùng".
2. **Không có bảng `core_assessment_settings`**: migration
   `2026_12_01_000100_create_assessment_settings` (chưa commit) được rollback trên
   DB dev sau khi backup và viết lại thành
   `2026_12_02_000100_drop_assessment_user_preferences`, chỉ xoá
   `core_assessment_user_preferences`.

Bộ khung chọn một lần ở danh mục gốc (đổi được về sau); câu hỏi, ngữ liệu, đề
theo danh mục của chính nó; không danh mục là Tổng quát.

---

# Amendment 1.11 — Gọn module cho người mới (Approved 2026-12-02)

> Đã làm 2026-12-02 (không đổi schema; test `AssessmentAuthoringShortcutsTest`). Xem thử dựng từ
> `AssessmentQuizPublishService::draftSnapshot()`, phần chụp bản nháp tách ra từ xuất bản.

Báo cáo rà soát ngày 2026-11-30 (mục 4) chỉ ra người mới chỉ cần năm bước:
**Câu hỏi → Đề → Giao bài → Làm bài → Chấm và xem điểm**, nhưng đang gặp nhiều
mục menu, nhiều đường tới đề và các tính năng chuyên sâu luôn hiện. Owner duyệt
nhóm đề xuất gọn module ngày 2026-12-02 và chốt bốn điểm thiết kế (cuối mục
này). Thêm D12. Không đổi schema.

Múi giờ theo từng trung tâm (cũng nêu trong báo cáo) là thay đổi nền tảng SaaS,
đụng mọi module: **không thuộc Amendment này**, để ADR riêng.

## D12.1 — Menu "Giao bài"

1. Mục menu "Ghi danh" đổi tên thành **"Giao bài"** (quản trị và giáo viên), mở
   thẳng danh sách Lượt giao.
2. Hai tab đổi thứ tự: **Lượt giao** (mở sẵn) | **Ghi danh**. Route và quyền giữ
   nguyên; chỉ đổi nhãn, đích của mục menu và thứ tự tab.

## D12.2 — Bài thi tổ hợp và Lịch hỏi thi hiện khi cần

Không có công tắc, không lưu cài đặt:

1. Nút **"Tạo bài thi tổ hợp"** rời thanh nút của trang Đề / Bài tập; bài thi tổ
   hợp được tạo từ hộp **Chọn mẫu đề**, ở nhóm cuối "Bài thi nhiều chặng" (một
   thẻ, kèm mô tả ngắn: nhiều chặng giờ riêng, chặng tự chọn, chặng Nói hẹn giờ).
   Bộ lọc "Bài thi tổ hợp" ở danh sách đề giữ nguyên.
2. Mục menu **"Lịch hỏi thi"** chỉ hiện khi trung tâm đã có ít nhất một bài thi
   tổ hợp có chặng Nói hẹn giờ (bản nháp hoặc đã xuất bản), hoặc đã có ca hỏi
   thi. Với giáo viên giữ điều kiện hiện có (soạn đề, hoặc là giám khảo của một
   ca) cộng điều kiện trên. Route không đổi: mở thẳng địa chỉ vẫn vào được theo
   quyền như trước.
   > Sửa bởi Amendment 1.21 (2026-12-09): Lịch hỏi thi là tab của Kết quả & Chấm bài.

## D12.3 — Chữ phía học viên và chữ "cấp"

1. Trang của học viên: **"Đề thi của tôi"** đổi thành **"Bài kiểm tra của tôi"**,
   vì trang chứa cả Bài tập, Đề thi, Luyện tập. Các câu nhắc tới trang này đổi
   theo.
2. Chữ **"cấp đề" / "Được cấp"** (ghi danh `granted` có trước Lượt giao) đổi theo
   cách gọi "giao": **"Được giao (trước Lượt giao)"** ở nguồn ghi danh,
   **"Người giao đề (cũ)"** ở vai trò người chấm. Dữ liệu `granted` giữ nguyên.

## D12.4 — Xem thử đề như học viên

1. Trang đề (đề đơn) có nút **"Xem thử"** cho người soạn được đề đó (quản trị;
   giáo viên với đề mình tạo, cần `assessment.authoring`).
2. Xem thử mở trang làm bài **từ bản nháp đang soạn**, dựng như lúc xuất bản sẽ
   chụp (thứ tự phần, câu, ngữ liệu, media, định dạng), trong vỏ trang học viên.
3. Chọn, gõ, kéo thả, nghe, xem được như học viên; **không đồng hồ, không lưu,
   không tạo lượt làm, không đếm lượt, không ghi rời trang**; không áp số lần
   nghe và "chỉ ghi âm một lần" (ghi âm thử không gửi lên server).
4. Nút **"Hiện đáp án"** bật / tắt đáp án đúng và giải thích ngay trên trang,
   theo cách trang kết quả hiện. Đáp án mẫu của câu tự luận / Nói không hiện.
5. Bài thi tổ hợp không có Xem thử riêng: xem thử từng đề thành phần.

## D12.5 — Tạo câu hỏi ngay trong đề

1. Hộp **"Thêm câu"** của trang ghép đề có thêm nút **"Tạo câu mới"**, mở form
   câu hỏi như ở Ngân hàng câu hỏi (mọi dạng câu, ngữ liệu, media, rubric), bộ
   khung theo danh mục của đề (D6.10).
2. Lưu xong: câu ở trạng thái **Sẵn sàng**, danh mục mặc định là danh mục của đề
   (đổi được trong form), rồi **tự thêm vào phần đang chọn** với điểm mặc định của
   câu, như "Thêm câu" từ ngân hàng. Câu vẫn nằm trong ngân hàng để dùng lại.
3. Câu chưa đủ điều kiện Sẵn sàng (đáp án, lựa chọn…) bị form báo lỗi như khi lưu
   Sẵn sàng ở ngân hàng; không lưu nháp ngầm.
4. Chỉ đề đơn còn bản nháp sửa được; người dùng cần quyền soạn câu và quyền sửa
   đề đó, như hai thao tác riêng hiện nay. Lưu câu và thêm vào đề là **một
   transaction**: lỗi khi thêm thì câu cũng không được tạo.

## Dữ liệu

Không đổi bảng, cột hay CHECK. Không có bảng cài đặt mới.

## Điểm Owner chốt (2026-12-02, khi duyệt nhóm đề xuất; Owner duyệt toàn văn cùng ngày: "Duyệt, làm đi")

1. Bài thi tổ hợp và Lịch hỏi thi **hiện tự động** theo dữ liệu (D12.2), không
   có công tắc bật / tắt.
2. Múi giờ theo trung tâm **tách ADR riêng**.
3. Xem thử từ **bản nháp, bấm thử được**, không lưu (D12.4).
4. Câu tạo trong đề lưu **Sẵn sàng**, tự vào phần đang chọn (D12.5).

---

# Amendment 1.12 — Giáo viên theo lớp, đề chung (Approved 2026-12-02)

> Đã làm 2026-12-02 (không đổi schema; test `AssessmentClassTeachersTest`).

Báo cáo rà soát 2026-11-30, mục 4 (mức vừa): giáo viên thấy bài theo người tạo đề,
không theo lớp. Quản trị tạo đề chung và giao cho 10A thì giáo viên dạy 10A không
xem được kết quả lớp mình, cũng không tự giao được đề chung đó. Owner chốt ba điểm
ngày 2026-12-02 (cuối mục này). Sửa D4.6; thêm D4.12–D4.14. Không đổi schema.

"Giáo viên của lớp" ở mục này là giáo viên có vai trò giáo viên chính hoặc giáo
viên, còn `active` ở lớp (không gồm trợ giảng), như D4.6 và Owner 2026-11-27.

## D4.12 — Giáo viên của lớp thấy và chấm bài của lớp

1. Giáo viên của lớp thấy **lượt giao cho lớp đó** (trang Giao bài, trang chi tiết
   lượt giao, tiến độ từng học viên) và **mọi lượt làm thuộc các ghi danh của lượt
   giao đó** (Kết quả & Chấm bài, Thống kê, xuất Excel), dù đề do ai tạo.
2. Có quyền chấm bài (`assessment.grading`) thì chấm được các lượt làm đó như người
   được giao chấm (ADR-0027): nhận chấm, giữ bài, trả lại theo luật hiện có.
3. Học viên đã rời lớp vẫn tính theo lượt giao: bài họ làm trong lượt giao đó vẫn
   hiện với giáo viên của lớp.
4. Thôi dạy lớp (không còn `active` ở lớp) thì mất quyền xem theo lớp; quyền theo
   các đường khác (tạo đề, được giao chấm, đang giữ bài) giữ nguyên.
5. Người tạo lượt giao (`assigned_by`) thấy lượt giao đó và các lượt làm của nó, kể
   cả lượt giao chọn tay học viên.

## D4.13 — Đề chung

> **Mở rộng bởi ADR-0041 D9 (2026-12-11).** "Đề chung" nay là đề đã
> xuất bản được chia sẻ cho giáo viên (Cả trung tâm hoặc Người được chọn), của quản
> trị hay của giáo viên khác; đề mới mặc định Chỉ mình tôi. Đề đơn đã xuất bản của
> quản trị lúc chuyển nhận Cả trung tâm. Từ ADR-0041 Amendment 1.2 Bài thi tổ hợp
> cũng vậy (người nhận chỉ giao); quy tắc "do quản trị tạo" dưới đây không còn dùng.

1. **Đề chung** là đề (đơn hoặc bài thi tổ hợp) do quản trị tạo. Giáo viên có quyền
   soạn và giao đề (`assessment.authoring`) chọn được đề chung **đã xuất bản** khi
   Giao bài và khi tạo Giao lặp lại, cho lớp mình dạy hoặc học viên các lớp đó.
2. Giáo viên **xem thử** được đề chung (D12.4), nhưng không sửa, không xuất bản,
   không lưu trữ, không mở đăng ký, không nhân bản, không sửa đáp án (D9.6) đề chung.
   Danh sách Đề / Bài tập của giáo viên vẫn chỉ gồm đề mình tạo; đề chung hiện ở ô
   chọn đề của hộp Giao bài, nhóm riêng "Đề chung".
3. Đề do giáo viên khác tạo vẫn không dùng được.
4. Mọi luật của lượt giao giữ nguyên (D4.1–D4.11), kể cả D4.10: đề thi đang mở đăng
   ký thì không giao được.

## D4.14 — Ai sửa, huỷ, nhắc một lượt giao

1. **Sửa giờ, thêm học viên, huỷ** lượt giao: người tạo lượt giao và quản trị.
2. **Xem, Nhắc học viên** (ADR-0037): thêm người tạo đề và giáo viên của lớp (lượt
   giao cho lớp).
3. Giao lặp lại (D4.7): dừng chuỗi vẫn là người tạo chuỗi và quản trị như hiện nay.
   Mỗi ngày của chuỗi tạo lượt giao với người tạo chuỗi là người giao, kể cả khi
   chuỗi dùng đề chung.

## D4.6 sửa — Ai được giao

Quản trị giao mọi đề cho mọi lớp và học viên. Giáo viên giao đề mình tạo và đề
chung đã xuất bản (D4.13) cho lớp mình dạy và học viên các lớp đó.

## Dữ liệu

Không đổi bảng hay cột. Quyền xem lượt làm thêm hai đường đọc theo dữ liệu có sẵn:
`core_assessment_quiz_assignments.assigned_by` và `cohort_id` với
`core_course_cohort_teachers` (vai trò, trạng thái).

## Điểm Owner chốt (2026-12-02; Owner duyệt toàn văn cùng ngày: "Duyệt, làm đi")

1. Giáo viên của lớp **thấy và chấm được** bài của lượt giao cho lớp mình (D4.12).
2. Giáo viên **được giao đề chung** của quản trị, chỉ giao và xem thử (D4.13).
3. **Người giao và quản trị** sửa / huỷ lượt giao; giáo viên của lớp và người tạo
   đề xem và nhắc (D4.14).

---

# Amendment 1.13 — Huỷ lượt giao dừng bài đang làm (Approved 2026-12-02)

> Đã làm 2026-12-02 (migration `2026_12_02_000200_allow_registration_cancelled_submit_reason`, đã chạy trên DB dev;
> test `AssessmentAssignmentTest`, `AssessmentInterviewStageTest`).

Báo cáo rà soát 2026-11-30, mục 5 (mức vừa): huỷ lượt giao không dừng bài đang làm.
Giao nhầm, huỷ lúc 8:10 thì học viên đang làm vẫn "Làm tiếp", nộp và có điểm. Owner
chốt ba điểm ngày 2026-12-02 (cuối mục này). Thêm D4.15. Sửa một phần nguyên tắc
"huỷ ghi danh không đổi lượt làm đã có" của ADR-0025 cho lượt làm **đang làm**;
lượt làm đã nộp giữ nguyên.

## D4.15 — Huỷ ghi danh, huỷ lượt giao

1. **Bài đang làm dừng ngay.** Huỷ lượt giao (huỷ mọi ghi danh của nó) hoặc huỷ
   riêng một ghi danh ở trang Ghi danh (mọi nguồn: tự đăng ký, được giao, cấp cũ):
   mọi lượt làm `in_progress` của các ghi danh đó kết thúc lúc huỷ, chấm từ câu đã
   lưu như một lần nộp, `submit_reason = registration_cancelled`. Câu tự luận / Nói
   có bài thì vào Chờ chấm như mọi lần nộp.
2. **Bài thi tổ hợp:** chặng đang chạy kết thúc cùng lượt làm con của nó, chặng
   chưa bắt đầu kết thúc không làm (0 điểm), bài thi kết thúc; chặng Nói hẹn giờ
   chưa xong đóng và lịch huỷ như ADR-0038 D5.4. Cùng lý do
   `registration_cancelled` cho lượt làm và chặng; lịch hỏi thi vẫn ghi
   `cancel_reason = enrollment_cancelled`.
3. **Thứ tự khoá:** việc dừng chạy sau khi lệnh huỷ commit, từng lượt làm một
   transaction (như Enrollment bị huỷ, Amendment 2026-11-27 của lượt làm). Trong
   lúc chờ, lượt làm của ghi danh đã huỷ không nhận câu trả lời và không nộp được;
   tác vụ `assessment:close-overdue` đóng nốt lượt làm còn sót.
4. **Hộp xác nhận huỷ** (lượt giao, ghi danh) báo trước số bài đang làm sẽ bị dừng.
5. **Bài đã nộp, kể cả bài bị dừng, giữ và tính như thường:** vẫn chấm, vẫn ở Kết
   quả & Chấm bài, Thống kê, học viên vẫn xem kết quả theo cách hiện kết quả của
   đề. Trang kết quả và trang bài làm có nhãn **"Lượt giao đã huỷ"** khi lượt giao
   của nó đã huỷ; lượt làm bị dừng ghi "Dừng vì huỷ ghi danh / lượt giao".
6. Lượt làm trong khoá học (Enrollment) giữ luật cũ (`enrollment_cancelled`).

## Dữ liệu

Mở rộng hai CHECK, không thêm cột:

* `core_assessment_attempts.chk_asm_att_reason` thêm `registration_cancelled`;
  cột `submit_reason` nới từ VARCHAR(20) lên VARCHAR(30) để chứa giá trị 22 ký tự
  (Owner duyệt 2026-12-02 khi MariaDB tạm bắt được).
* `core_assessment_attempt_stages.chk_asm_ats_reason` thêm `registration_cancelled`.

Chi tiết ở tài liệu hai bảng (Amendment 2026-12-02). Migration chỉ viết sau khi
Owner duyệt tài liệu.

## Điểm Owner chốt (2026-12-02; Owner duyệt toàn văn và tài liệu hai bảng cùng ngày: "Duyệt, làm đi")

1. Bài đang làm **dừng ngay**, chấm từ câu đã lưu; hộp xác nhận báo trước số bài.
2. Bài đã nộp của lượt giao bị huỷ **giữ và tính như thường**, có nhãn.
3. **Lý do nộp mới**, phân biệt với huỷ ghi danh khoá học. Tên giá trị là
   `registration_cancelled` vì huỷ lượt giao là huỷ mọi ghi danh của nó, và huỷ
   riêng một ghi danh cũng dùng lý do này.

---

# Amendment 1.14 — Điểm chính thức khi làm nhiều lượt (Approved 2026-12-02)

> Đã làm 2026-12-02 (không đổi schema; `AssessmentAttemptService::official()`; test `AssessmentStatisticsTest`).
> Sửa ADR-0031 D3: điểm trung bình của Kết quả học tập lấy điểm chính thức thay lần nộp gần nhất.

Báo cáo rà soát 2026-11-30, mục 6 (mức vừa): "điểm của học viên" khi làm nhiều lượt
có ba cách tính. Tiến độ khoá học lấy lượt cao nhất, Kết quả học tập lấy lượt mới
nhất cho điểm trung bình, Thống kê tính mọi lượt (em làm 3 lần nặng gấp 3). Owner
chốt hai điểm ngày 2026-12-02 (cuối mục này). Thêm D9.7. Không đổi schema.

## D9.7 — Điểm chính thức

1. **Điểm chính thức** của một học viên là **lượt cao nhất** (theo % điểm) trong các
   lượt đã chấm xong (`graded`), trong phạm vi đang xét:
   * một ghi danh: thẻ đề ở Bài kiểm tra của tôi, Kết quả học tập;
   * một lượt giao: trang chi tiết lượt giao;
   * một hoạt động Quiz của khoá học: tiến độ khoá học (đã làm như vậy, ADR-0032);
   * một đề: Thống kê của đề (mọi ghi danh, mọi phiên bản của đề).
   Hai lượt bằng điểm thì lấy lượt nộp trước. Chưa có lượt chấm xong thì chưa có
   điểm chính thức ("Chờ chấm" nếu có lượt đang chờ).
2. Học viên chỉ thấy điểm chính thức trong các lượt mà cách hiện kết quả của đề cho
   xem điểm (ADR-0025 D12, D4.8).
3. **Kết quả học tập** (ADR-0031): điểm trung bình lấy điểm chính thức của mỗi đề,
   thay cho lượt mới nhất.
4. **Trang lượt giao:** mỗi học viên hiện điểm chính thức kèm số lượt đã nộp; lượt
   cuối vẫn xem được trong danh sách lượt.
5. **Thống kê của đề:** mỗi học viên một lượt, là lượt chính thức của họ. Điểm
   trung bình, cao nhất, thấp nhất, tỉ lệ đạt, phân bố điểm và độ khó từng câu chỉ
   tính các lượt đó. Đầu tab ghi rõ số học viên và tổng số lượt đã nộp. Học viên
   chưa có lượt chấm xong chỉ vào số "Chờ chấm".
6. **Kết quả & Chấm bài** vẫn liệt kê mọi lượt (đây là danh sách việc chấm). Xuất
   Excel kết quả thêm cột **"Tính điểm"**, đánh dấu lượt chính thức của học viên
   trong đề đó.
7. Lượt làm con của bài thi tổ hợp không có điểm chính thức riêng; bài thi tổ hợp
   theo cùng luật ở tầng lượt làm tổ hợp. Luyện tập không có điểm chính thức (không
   vào Kết quả học tập, như D3).

## Dữ liệu

Không đổi bảng, cột hay chỉ mục. Điểm chính thức tính khi đọc từ
`core_assessment_attempts` (`status`, `score_percentage`, `submitted_at`).

## Điểm Owner chốt (2026-12-02; Owner duyệt toàn văn cùng ngày: "Duyệt, làm đi")

1. Điểm chính thức là **lượt cao nhất**, dùng thống nhất ở mọi nơi trên.
2. Thống kê của đề tính **mỗi học viên một lượt**.

# Amendment 1.15 — Thao tác cho từng học viên (Approved 2026-12-02)

Báo cáo rà soát 2026-11-30, mục 7 (mức vừa): trang lượt giao không có thao tác cho
riêng một học viên. Mất điện giữa giờ thì không gia hạn được, bài đã tự nộp thì không
cho làm lại được, học viên vắng hôm thi thì không mở lại được. Owner chọn phương án
gọn nhất ngày 2026-12-02 (cuối mục này). Thêm D4.16.

## D4.16 — Cộng giờ, Cho làm lại

Trên trang chi tiết lượt giao, mỗi dòng học viên có thêm hai nút. Chỉ người giao và
quản trị dùng được (D4.14), chỉ khi lượt giao còn `active` và ghi danh của học viên
không bị huỷ.

1. **Cộng giờ.** Hiện khi học viên đang có lượt làm `in_progress` có giới hạn giờ
   (`deadline_at`), không phải bài thi tổ hợp. Người giao chọn số phút (5–120);
   hạn của lượt đó thành `max(deadline_at, now) + số phút`. Chỉ đổi lượt đang làm,
   không đổi lượt giao hay học viên khác. Lượt đã tự nộp vì hết giờ thì dùng Cho làm
   lại.
2. **Trang làm bài theo hạn mới.** Mỗi lần lưu câu trả lời, trang nhận lại số giây
   còn lại và chỉnh đồng hồ. Đồng hồ về 0 mà hạn trên máy chủ đã được cộng thì không
   nộp bài: câu trả lời được lưu, trang mở lại với giờ mới.
3. **Cho làm lại.** Hiện khi học viên không còn bắt đầu được lượt mới và không có
   lượt đang làm: đã hết lượt, hoặc lượt giao đã đóng với học viên (Đề thi qua giờ
   đóng, Bài tập khoá khi hết hạn). Học viên của lớp chưa mở trang (chưa có ghi danh)
   cũng được, khi đó ghi danh được tạo.
   * Học viên được **đúng một lượt mới**: số lượt cộng thêm của ghi danh tăng vừa đủ
     để còn một lượt (không tăng khi vẫn còn lượt). Ghi danh `exhausted` trở lại
     `active`.
   * Lượt giao có hạn nộp / giờ đóng thì người giao chọn **hạn riêng** ("Làm đến",
     sau thời điểm hiện tại và không sớm hơn hạn chung, Amendment 1.18). Với học viên đó, hạn của lượt giao là thời điểm muộn
     hơn giữa hạn chung và hạn riêng: dùng khi kiểm bắt đầu lượt mới (D4.2, D4.3),
     khi tính hạn của lượt Bài tập khoá khi hết hạn và khi đánh dấu "Nộp muộn".
     Lượt giao không có hạn thì không có hạn riêng.
   * Lượt cũ giữ nguyên; điểm chính thức vẫn là lượt cao nhất (D9.7).
   * Đề thi: đáp án của lượt giao chờ đến khi lượt giao đóng với **mọi** học viên
     (D4.8), tức là sau hạn riêng muộn nhất.
4. **Không làm:** nộp hộ (bài có giờ tự nộp khi hết giờ; Bài tập không giờ vẫn nộp
   muộn được), tự nộp Bài tập không giờ khi đến hạn. Bài đang làm hiện "Đang làm từ
   …" trên trang lượt giao để người giao biết.
5. **Nhắc theo hạn riêng** (Owner duyệt 2026-12-02 khi rà lại phần 6). Học viên
   được Cho làm lại mà chưa dùng lượt đó (chưa bắt đầu, hoặc đang làm) tính là
   "chưa nộp" tới hạn riêng: nút Nhắc đếm và gửi cho họ, không tắt vì lượt giao đã
   đóng khi còn người như vậy; thông báo Nhắc ghi hạn riêng của họ. Hạn riêng muộn
   hơn hạn chung thì "Sắp hết hạn" gửi riêng 24 giờ trước hạn riêng (một lần cho mỗi
   học viên và mốc), không gửi theo hạn chung. Đề không giới hạn lượt: lượt nộp sau
   hạn chung là lượt làm lại.

## Dữ liệu

[core_assessment_quiz_registrations](../database/assessment/core_assessment_quiz_registrations.md)
thêm hai cột, migration `2026_12_02_000300_add_retake_to_assessment_quiz_registrations`:

* `extra_attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0: số lượt cộng thêm; số lượt
  được làm là `max_attempts + extra_attempts` (bỏ qua khi `max_attempts` NULL).
* `personal_due_at` TIMESTAMP NULL: hạn riêng, chỉ cho ghi danh của lượt giao
  (`CHECK (personal_due_at IS NULL OR assignment_id IS NOT NULL)`).

Cộng giờ chỉ đổi `deadline_at` của lượt làm, không thêm cột.

## Điểm Owner chốt (2026-12-02; Owner duyệt phương án "2 nút": "Duyệt, làm đi")

1. Chỉ thêm **Cộng giờ** và **Cho làm lại**; không nộp hộ.
2. Cho làm lại giữ lượt cũ, điểm chính thức lấy lượt cao nhất.
3. Bài tập không giờ đang làm để nguyên, chỉ hiện "Đang làm từ …".

---

# Amendment 1.16 — Bỏ Bộ khung và Mẫu đề (Approved 2026-12-02)

Owner xem lại module ngày 2026-12-02: với người dùng không chuyên, Kiểm tra đang
quá phức tạp. Owner chốt: giữ mọi tính năng, giao diện soạn gọn như trước đợt 1
(2026-11-26); không còn Bộ khung, form luôn như Tổng quát, đủ lựa chọn cho người
dùng tự chọn; không cần mẫu đề. Không đổi schema.

Thay D6 (cả bảng), D6.10, D6.11, D11.1–D11.3, D12.2 mục 1 và các chỗ còn lại của
Amendment 1.9, 1.10 nói về bộ khung. Giữ D11.4 (Nhân bản đề) và chỉ tiêu của phần
(người soạn đặt trong form Phần).

## D13.1 — Không còn Bộ khung

1. **Form câu hỏi** luôn đưa đủ chín dạng câu (bỏ nút "Hiện tất cả dạng"), đủ ba
   trường phân loại (Kỹ năng, Độ khó, Mức độ nhận thức), đủ công cụ soạn (công
   thức, âm thanh của đề bài, ảnh trong lựa chọn). Không còn dòng "Bộ khung: …".
   Các trường phân loại vẫn không bắt buộc.
2. **Cách tính điểm của câu mới** theo dạng câu; Thang THPT vẫn chọn tay được.
   Nhập Excel cũng vậy.
3. **Form ngữ liệu** luôn có ô Kỹ năng. **Form đề** luôn có Số lần nghe và Chỉ
   ghi âm một lần.
4. **Danh mục** không còn ô Bộ khung; trang Danh mục không còn tab Bộ khung
   (route `admin.assessments.categories.frameworks` bị gỡ).
5. **Excel**: tệp mẫu và tệp xuất luôn đủ cột.
6. **Ghép tự động** dùng một bảng Kỹ năng × Độ khó cho mọi đề, thêm hàng "Chưa ghi
   kỹ năng" và cột "Chưa ghi độ khó" để câu bỏ trống trường vẫn được bốc.
7. Làm bài, chấm, thống kê không đổi (chưa bao giờ đọc bộ khung, D1 quy tắc 1).

## D13.2 — Không còn Mẫu đề

1. **"Tạo đề"** mở thẳng form đề: chế độ Bài tập, một phần, như trước đợt 1.
2. **"Tạo bài thi tổ hợp"** trở lại thành nút cạnh "Tạo đề" trên trang Đề / Bài
   tập (thay D12.2 mục 1).
3. Đề đã tạo từ mẫu giữ nguyên phần và chỉ tiêu; chỉ tiêu vẫn sửa trong form Phần.

## Dữ liệu

Không migration. `core_assessment_categories.framework` không còn được đọc; để
giữ hai CHECK của cột, service ghi `general` cho danh mục gốc mới hoặc vừa sửa và
NULL cho danh mục con. Gỡ cột để một migration sau, theo quy trình Database.

## Điểm Owner chốt (2026-12-02)

Owner: "giữ tính năng những giao diện đơn giản như ngày 26 tháng 11, không muốn
bộ khung nữa, luôn là dạng tổng quát hiện các lựa chọn cho người dùng chọn, không
cần bộ đề mẫu"; chọn phương án B (giữ tính năng, gọn giao diện).

---

# Amendment 1.17 — Năm việc sau rà toàn module lần hai (Approved 2026-12-04)

> Đã làm 2026-12-04 (không đổi schema; test `AssessmentRegistrationManagementTest`,
> `AssessmentStudentActionsTest`, `AssessmentLearnerTest`).

Lần rà toàn module thứ hai (2026-12-02) để lại năm việc chờ Owner. Owner duyệt cả
năm theo đề xuất ngày 2026-12-04 ("Duyệt cả 5"). Sửa D4.10 mục 3, thêm D4.13 mục 5,
D4.8 mục 9, D8 mục 8. Không đổi schema.

## D4.13 (bổ sung) — Người giao đề chung thấy ghi danh của mình

5. Ở tab **Ghi danh**, giáo viên thấy ghi danh của đề mình tạo **và** ghi danh của
   lượt giao mình đã tạo, kể cả lượt giao đề chung; huỷ được từng dòng của lượt giao
   mình (D4.14). Ghi danh khác của đề chung (tự đăng ký, lượt giao của người khác)
   không hiện. Ô lọc Đề gồm thêm đề chung mình đã giao; tên đề chung không có link
   sang trang đề (giáo viên không mở trang đề chung, mục 2).

## D4.10 (sửa mục 3) — Chế độ xét theo phiên bản đã giao

3. Khi **mở đăng ký**, chế độ xét theo **phiên bản đã chốt lúc giao** của từng lượt
   giao đang hiệu lực (hoặc còn hạn riêng của Cho làm lại), không theo phiên bản
   hiện hành: còn lượt giao Đề thi thì không mở đăng ký, dù đề đã xuất bản lại thành
   Bài tập; lượt giao Bài tập (kể cả không hạn) không chặn, dù đề đã xuất bản lại
   thành Đề thi. Khi **giao** (mục 1) vẫn xét phiên bản hiện hành, vì lượt giao mới
   chốt đúng phiên bản đó. Chuỗi giao lặp vẫn xét phiên bản hiện hành (chế độ không
   đổi được khi chuỗi đang chạy). Câu báo: "Đề này đang được giao dưới dạng Đề thi…".

## D4.8 (bổ sung) — Điểm chặng khi đáp án còn bị giữ

9. Bài thi tổ hợp đang giữ đáp án vẫn hiện **điểm từng chặng** cạnh tổng điểm (theo
   cách hiện kết quả). Điểm chặng là tổng của một phần, không lộ đáp án hay điểm từng
   câu. Đổi tài liệu, không đổi trang.

## D8 (bổ sung) — Cách gõ khác của cùng một đáp án

8. Khi chấm Đáp án ngắn và ô gõ của Điền chỗ trống: chữ và số toàn chiều rộng của bộ
   gõ châu Á (`１２`, `ＡＢＣ`) là chữ và số thường; Đáp án số cũng vậy (`１２，５` =
   `12,5`). Hai cách đặt dấu thanh của **oa, oe, uy ở cuối tiếng** là một (`hòa` =
   `hoà`, `khỏe` = `khoẻ`, `thủy` = `thuỷ`). Chỉ hai luật này, không dùng NFKC trọn
   vẹn vì NFKC biến `x²` thành `x2`, trái quy tắc đang có. Cặp nguyên âm khác không
   gộp (`cuả` vẫn sai với `của`). Áp dụng khi chấm mới hoặc chấm lại; bài đã chấm giữ
   điểm.

## Điểm Owner chốt (2026-12-04)

Owner: "Duyệt cả 5" — người giao thấy và huỷ ghi danh của lượt giao mình; sửa tài
liệu về điểm chặng; một quy tắc theo phiên bản đã chốt lúc giao cho cả hai việc mở
đăng ký; coi chữ số toàn chiều rộng và hai cách đặt dấu là một.

---

# Amendment 1.18 — Hạn riêng không sớm hơn hạn chung (Approved 2026-12-04)

> Đã làm 2026-12-04 (không đổi schema; test `AssessmentStudentActionsTest`).

Thử Cho làm lại trên trình duyệt (2026-12-04): giáo viên chọn được "Làm đến" sớm hơn
hạn chung. Hạn đó không có tác dụng (hạn của học viên là thời điểm muộn hơn, D4.16
mục 3) nhưng trang lượt giao vẫn ghi "Hạn riêng", dễ hiểu nhầm là học viên phải làm
xong sớm hơn. Sửa D4.16 mục 3.

## D4.16 (sửa mục 3) — Hạn riêng

* "Làm đến" phải sau thời điểm hiện tại **và không sớm hơn hạn chung** của lượt giao;
  lịch chọn ngày không cho chọn ngày sớm hơn. Bằng hạn chung thì được (giá trị mặc
  định khi lượt giao còn mở).
* Trang lượt giao chỉ ghi "Hạn riêng" khi hạn riêng **muộn hơn** hạn chung (kể cả khi
  hạn chung được dời sau đó).

## Điểm Owner chốt (2026-12-04)

Owner: "Chặn ngày sớm hơn".

---

# Amendment 1.19 — Thêm học viên không gồm người đã hết lượt (Approved 2026-12-04)

> Đã làm 2026-12-04 (không đổi schema; test `AssessmentStudentActionsTest`).

Thử Thêm học viên trên trình duyệt (2026-12-04): học viên đã dùng hết lượt của lượt
giao vẫn hiện trong hộp Thêm học viên; thêm lại thì có ghi danh mới đủ lượt, trang
lượt giao có hai dòng cho cùng học viên và dòng cũ mất nút Cho làm lại. Quy tắc
thêm lại người hết lượt có từ trước Cho làm lại (Amendment 1.15).

## D4 (bổ sung) — Ai được Thêm học viên

* Thêm học viên vào lượt giao chọn tay bỏ qua người có ghi danh `active` **hoặc
  `exhausted`** của chính lượt giao đó; hộp chọn không hiện họ. Cần cho làm thêm
  thì dùng **Cho làm lại** (D4.16). Chỉ người bị gỡ khỏi lượt giao (`cancelled`)
  được thêm lại bằng một ghi danh mới.
* Một lượt giao **mới** vẫn là một ghi danh mới đủ lượt (D4.9 mục 2).

## Điểm Owner chốt (2026-12-04)

Owner: "Bỏ đi" (bỏ người đã hết lượt khỏi Thêm học viên).

---

# Amendment 1.20 — Bảng quy đổi điểm, cách tính tổng, điểm liệt (Approved 2026-12-08)

> Đã làm 2026-12-08 (đợt 3F): migration `2026_12_08_000100_add_assessment_composite_scoring` (kiểm trên MariaDB 11.4, lên / xuống), test `CompositeScoringTest`, `AssessmentCompositeExamTest`; thử trên trình duyệt.

Rà Bài thi tổ hợp ngày 2026-12-08: phần tổ chức (chặng, đồng hồ, tự chọn, giờ
nghỉ, chặng Nói hẹn giờ) đáp ứng thi thử THPT, đánh giá năng lực, thi 4 kỹ năng;
phần **tính điểm** thì chưa. D5.5 chỉ có quy đổi tỉ lệ thuận và tổng là phép cộng:

* Không ra được band IELTS, điểm TOEIC, bậc VSTEP: các kỳ thi này đổi số câu đúng
  sang điểm theo **bảng**, không tỉ lệ thuận (IELTS Nghe 30/40 câu → band 7,0,
  không phải 6,75).
* IELTS, VSTEP lấy **trung bình** các kỹ năng rồi làm tròn đến 0,5; LF chỉ cộng.
* Không có **điểm liệt**: thi thử THPT (môn ≤ 1,0 điểm thì trượt dù tổng cao) và
  các kỳ thi đòi mỗi phần tối thiểu không xét đạt đúng được.

Owner yêu cầu ngày 2026-12-08 ("ok làm"). Thêm D5.11, D5.12, D5.13; sửa D5.5.
Mọi cài đặt mới mặc định như hiện nay; phiên bản và lượt làm có sẵn không đổi.

## D5.11 — Cách tính điểm chặng

1. Mỗi chặng chọn một trong ba cách: **Điểm gốc** (như hiện nay), **Quy đổi tỉ lệ**
   (điểm quy đổi của D5.5, như hiện nay) hoặc **Theo bảng quy đổi**. Chặng Tự chọn
   phải có Quy đổi tỉ lệ hoặc Theo bảng (thay quy tắc "bắt buộc điểm quy đổi").
2. **Bảng quy đổi** là các dòng "Từ điểm gốc → Điểm chặng", ví dụ IELTS Nghe:
   `0 → 0`, `…`, `30 → 7`, `32 → 7,5`, `35 → 8`, `37 → 8,5`, `39 → 9`. Điểm gốc của
   chặng (tổng điểm các lượt làm con, như `raw_score` hiện nay) rơi vào dòng có
   "Từ điểm gốc" lớn nhất không vượt nó. Điểm gốc lẻ (điểm từng phần) vẫn tra được.
3. Luật của bảng: 2–201 dòng; dòng đầu từ 0; "Từ điểm gốc" tăng dần; Điểm chặng
   không giảm, ≥ 0 (TOEIC bắt đầu từ 5 được); tối đa hai chữ số thập phân. Điểm tối
   đa của chặng là Điểm chặng của dòng cuối.
4. **Nhập bảng:** dán hai cột từ Excel vào ô nhập, hoặc **Chép bảng từ chặng khác**
   (chặng của bài thi tổ hợp mà người soạn mở được). LF không dựng sẵn bảng của
   IELTS, TOEIC…: trung tâm tự nhập bảng mình dùng.
5. **Khi xuất bản**, chặng dùng bảng phải có các đề thành phần **cùng tổng điểm**
   (chặng Tự chọn), và "Từ điểm gốc" của dòng cuối không vượt điểm tối đa gốc của
   chặng (chặng Tự chọn: K × tổng điểm một đề). Sai thì chặn xuất bản, báo rõ chặng.
6. Bảng chốt vào phiên bản khi xuất bản (D5.6). Chấm lại, sửa đáp án lượt làm con
   thì tra lại bảng của phiên bản đó.

## D5.12 — Cách tính tổng

1. Bài thi tổ hợp có **Cách tính tổng**: **Cộng** (mặc định, như hiện nay) hoặc
   **Trung bình** các chặng (chặng bỏ, 0 điểm, vẫn tính).
2. **Làm tròn tổng**: Không (mặc định) | 0,25 | 0,5 | 1, đến bội gần nhất, **điểm
   giữa làm tròn lên** (IELTS: 6,25 → 6,5; 6,75 → 7; 6,125 → 6). Chỉ làm tròn tổng,
   không làm tròn điểm chặng.
3. Điểm tối đa của bài thi: Cộng thì tổng điểm tối đa các chặng (như hiện nay);
   Trung bình thì trung bình điểm tối đa các chặng. Tỉ lệ % và Ngưỡng đạt tính trên
   tổng đã làm tròn; ô Ngưỡng đạt (%) của bài thi tổ hợp ghi kèm số điểm tương ứng
   ("≈ 6,5 / 9").
4. Chốt vào phiên bản khi xuất bản. Đề đơn không có hai cài đặt này.

## D5.13 — Điểm liệt

1. Mỗi chặng có ô **Điểm liệt** (để trống là không có): điểm chặng (sau quy đổi)
   **nhỏ hơn hoặc bằng** Điểm liệt thì chặng bị liệt, như quy chế THPT ("≤ 1,0").
   0 ≤ Điểm liệt < điểm tối đa của chặng; chặng Điểm gốc kiểm khi xuất bản.
2. Bài thi có ít nhất một chặng đặt Điểm liệt thì luôn xét đạt: **Đạt** khi không
   chặng nào liệt **và** đạt Ngưỡng đạt (nếu có). Chặng bỏ (0 điểm) là liệt.
3. Chỉ xét khi bài thi đã chấm xong (như đạt hiện nay). Trang kết quả (quản trị,
   giáo viên, học viên) ghi "Liệt" ở chặng và "Không đạt — liệt chặng …" ở tổng,
   theo cách hiện kết quả (cùng chỗ với điểm chặng, D4.8 mục 9).
4. **Thống kê** (D5.10): mỗi chặng có thêm "Số bài liệt"; tỉ lệ đạt đã tính liệt.
5. **Khoá học** (ADR-0032 Amendment 1.3): hoạt động Quiz điều kiện "Đạt" dùng bài
   thi tổ hợp thì lượt làm có chặng liệt **không đạt**, dù % vượt ngưỡng của hoạt
   động. Ghi bổ sung vào ADR-0032 khi làm.

## D5.5 (sửa)

5. **Kết quả.** Điểm từng chặng và tổng điểm. Điểm chặng theo D5.11, tổng theo
   D5.12, đạt theo D5.13. Chưa có thang chuẩn hoá theo độ khó câu hỏi.

## Ngoài phạm vi

* **Xếp loại / bậc** theo tổng (VSTEP B1–C1, CEFR, Giỏi – Khá): vẫn để ngỏ như mục
  "thang xếp loại" của Ngoài phạm vi. *Cập nhật 2026-12-10: có ở Amendment 1.22 (D9.8).*
* Thư viện bảng quy đổi dùng chung của trung tâm; bảng dựng sẵn của kỳ thi quốc tế.
* Thi nhiều ngày, thi thích ứng, ghép đề của giáo viên khác.

## Dữ liệu

* `core_assessment_quiz_stages`, `core_assessment_quiz_version_stages`: thêm
  `score_method` (`raw`, `proportional`, `table`), `score_table` (JSON, bảng
  quy đổi), `eliminatory_score` (Điểm liệt). `converted_points` giữ nguyên, chỉ có
  khi `proportional`.
* `core_assessment_quizzes`, `core_assessment_quiz_versions`: thêm `total_method`
  (`sum`, `average`), `total_rounding` (0,25 | 0,5 | 1 | NULL); NULL ở đề đơn.
* `core_assessment_attempt_stages`: thêm `is_eliminated` (chặng bị liệt; NULL khi
  chưa có điểm hoặc chặng không đặt Điểm liệt).
* Dòng có sẵn: chặng có `converted_points` nhận `proportional`, còn lại `raw`; bài
  thi tổ hợp nhận `sum`, không làm tròn. Không tính lại lượt làm cũ.
* Chi tiết ở các tài liệu bảng (Amendment 2026-12-08). Mức rà HIGH
  ([LF-Regression-Audit](../quality/LF-Regression-Audit.md)): đổi cách chấm, snapshot
  phiên bản, đạt trong khoá học.

## Điểm Owner chốt (2026-12-08)

Owner: "Duyệt" — duyệt toàn văn, tài liệu database và năm điểm:

1. Bảng quy đổi gắn từng chặng, nhập bằng dán từ Excel hoặc chép từ chặng khác;
   chưa có thư viện bảng dùng chung, không dựng sẵn bảng IELTS / TOEIC.
2. Cách tính tổng Cộng | Trung bình; làm tròn 0,25 | 0,5 | 1, điểm giữa làm tròn lên.
3. Điểm liệt theo nghĩa "≤" như THPT; chặng bỏ là liệt.
4. Liệt thì không đạt cả trong khoá học (ADR-0032).
5. Xếp loại / bậc để sau.

---

# Amendment 1.21 — Menu Kiểm tra theo luồng việc (Approved 2026-12-09)

> Đã làm 2026-12-09 (không đổi route, quyền, schema; test `AssessmentNavigationTest`, `AssessmentAuthoringShortcutsTest`).

Menu Kiểm tra có 8 mục ngang hàng, trong đó Ngữ liệu, Tiêu chí chấm, Lịch hỏi
thi và Danh mục là phần phụ trợ của một bước khác. Owner hỏi ngày 2026-12-09 có
nên chỉ để mục chính theo luồng quan trọng và gom phần phụ; Owner chọn phương án
5 mục ("Làm theo 5 mục"), sau khi chỉ ra Danh mục dùng cho cả đề nên không gom
vào Ngân hàng câu hỏi. Thêm D12.6; sửa D12.2 mục 2.

## D12.6 — Năm mục theo luồng soạn → ghép đề → giao → chấm

1. Thứ tự menu (quản trị): **Ngân hàng câu hỏi**, Đề / Bài tập, Giao bài, Kết quả
   & Chấm bài, **Danh mục** cuối cùng. Giáo viên như trên, không có Danh mục.
2. **Ngân hàng câu hỏi** mở Câu hỏi; ba trang Câu hỏi | Ngữ liệu | Tiêu chí chấm
   là tab của mục này, cùng kiểu tab trang như Giao bài. Tiêu đề trang là tên mục,
   dòng mô tả là của từng tab.
3. **Lịch hỏi thi** là tab của Kết quả & Chấm bài (Tất cả bài làm | Chờ chấm |
   Lịch hỏi thi | Thống kê). Hôm nay | Sắp tới | Đã qua chưa ghi thành nút chọn
   trong tab. Giám khảo không có quyền xem kết quả thấy mục Kết quả & Chấm bài mở
   thẳng tab này, chỉ một tab.
4. **Danh mục** đứng riêng vì dùng chung cho câu hỏi, ngữ liệu, tiêu chí chấm, đề
   và phạm vi chấm; ở cuối vì là việc thiết lập.
5. Route, quyền và điều kiện hiện Lịch hỏi thi (D12.2) giữ nguyên; trang của
   tab đánh dấu mục menu chứa nó và breadcrumb mang tên mục đó.

## D12.2 (sửa mục 2)

Điều kiện hiện "Lịch hỏi thi" áp cho **tab** trong Kết quả & Chấm bài, không còn
là mục menu (D12.6).

---

# Amendment 1.22 — Xếp loại (Approved 2026-12-10)

> Đã làm 2026-12-10: migration `2026_12_10_000100_add_assessment_grade_scale` (kiểm trên MariaDB 11.4, lên / xuống), `GradeScale`, test `AssessmentGradeScaleTest`, `AssessmentCompositeExamTest`; thử trên trình duyệt. Xem thang (mục 12) làm cùng ngày.

Xếp loại là việc "để sau" của ADR-0025 và của Amendment 1.20 (Điểm Owner chốt
2026-12-08, mục 5). Đề xuất:
[LF-Assessment-Grade-Scale-Proposal](../quality/LF-Assessment-Grade-Scale-Proposal.md).
Owner duyệt ngày 2026-12-10 ("Duyệt cả 5"). Thêm D9.8; mục "thang xếp loại" của
Ngoài phạm vi thôi áp dụng. Có đổi schema (ba cột).

## D9.8 — Xếp loại

1. Đề (Bài tập, Đề thi, Luyện tập) và Bài thi tổ hợp có mục **Xếp loại** trong
   cài đặt, dưới Điểm đạt. Để trống là không xếp loại (mặc định, như trước).
2. **Thang xếp loại** là các dòng "Từ điểm → Xếp loại", ví dụ `0 → Kém`,
   `3,5 → Yếu`, `5 → Trung bình`, `6,5 → Khá`, `8 → Giỏi`; hoặc VSTEP `0 → Chưa
   xét bậc`, `4 → Bậc 3`, `6 → Bậc 4`, `8,5 → Bậc 5`.
3. Xếp theo **điểm tổng** của lượt làm, không theo %: đề đơn là tổng điểm; Bài thi
   tổ hợp là tổng sau Cộng / Trung bình và làm tròn (D5.12). Lượt làm nhận nhãn
   của dòng có "Từ điểm" lớn nhất không vượt điểm tổng. Form ghi % tương ứng của
   mỗi dòng khi biết điểm tối đa.
4. Luật của thang: 2–20 dòng; dòng đầu từ 0; "Từ điểm" tăng dần, ≥ 0, tối đa hai
   chữ số thập phân; nhãn 1–50 ký tự, không trùng nhau trong một thang.
5. **Nhập thang:** gõ từng dòng, dán hai cột từ Excel, hoặc **Chép thang từ đề
   khác** (đề cùng tenant mà người soạn mở được). Không có thư viện thang dùng
   chung, không thang dựng sẵn.
6. **Khi xuất bản:** "Từ điểm" của dòng cuối không vượt điểm tối đa của phiên bản;
   sai thì chặn xuất bản, báo rõ dòng. Thang **chốt vào phiên bản**; sửa thang là
   thay đổi chưa xuất bản, lượt làm cũ giữ nhãn theo phiên bản của nó.
7. **Khi nào có nhãn:** chỉ khi lượt làm đã chấm xong (như Đạt). Chấm tay, chấm
   lại, sửa đáp án (D9.6) ghi lại nhãn theo thang của phiên bản, ở cùng chỗ ghi
   lại Đạt. Lượt làm của đề thành phần trong một chặng không có nhãn riêng; chỉ
   lượt làm Bài thi tổ hợp có.
8. **Liệt** (D5.13): bài thi tổ hợp có chặng liệt vẫn có nhãn theo điểm, kèm
   "Liệt" như trước.
9. Xếp loại **độc lập với Đạt**: không đổi cách xét Đạt, tiến độ hoạt động Quiz
   trong khoá học (ADR-0032) hay điểm chính thức (D9.7).
10. **Nơi hiện:** danh sách bài làm ở Kết quả & Chấm bài (cột Xếp loại khi đề đã
    lọc có thang hoặc trang có lượt làm có nhãn; ô lọc Xếp loại khi đã lọc một
    đề); trang bài làm; Thống kê (Phân bố xếp loại theo lượt chính thức); xuất
    Excel kết quả; trang lượt giao; phía học viên ở trang kết quả, thẻ đề và Kết
    quả học tập (ADR-0031), **theo cách hiện kết quả**: nhãn chỉ hiện khi điểm đã
    hiện.
11. Ngoài phạm vi: tự xếp lớp theo nhãn; thư viện thang; xếp loại nhiều điều kiện;
    nhãn từng chặng; chứng chỉ ghi nhãn.
12. **Xem thang** (Owner 2026-12-10): trang bài làm (cạnh nhãn), Thống kê (cạnh
    Phân bố xếp loại) và trang lượt giao (mục Xếp loại) có link nhỏ **Xem thang**
    mở popup chỉ xem: từng khoảng điểm ("Từ 5 đến dưới 8", dòng cuối "Từ 8 đến
    10"), nhãn và % của điểm tối đa; trang bài làm tô dòng của bài đó. Popup đọc
    thang của **phiên bản** bài đó làm (lượt giao: phiên bản được giao; Thống kê:
    phiên bản mới nhất có thang) và ghi số phiên bản. Popup **không sửa thang**:
    người sửa được đề (quản trị, tác giả đề) thấy nút **Sửa thang trong cài đặt
    đề**, mở trang đề với form cài đặt ở mục Xếp loại; sửa xong cần xuất bản lại,
    bài đã làm giữ nhãn cũ. Giáo viên chỉ chấm thì xem được, không có nút sửa.

## Dữ liệu

* `core_assessment_quizzes.grade_scale` JSON NULL: thang của bản đang soạn.
* `core_assessment_quiz_versions.grade_scale` JSON NULL: chụp khi xuất bản.
* `core_assessment_attempts.grade_label` VARCHAR(50) NULL: nhãn lúc chấm xong.
* Dữ liệu có sẵn để NULL, không tính lại. Chi tiết ở tài liệu bảng (Amendment
  2026-12-10). Mức rà HIGH: thêm vào snapshot phiên bản và đường tính lại điểm.

## Điểm Owner chốt (2026-12-10)

Owner: "Duyệt cả 5" — theo khuyến nghị của đề xuất:

1. Thang gắn vào từng đề, chép được từ đề khác; không thư viện, không thang dựng sẵn.
2. Xếp theo điểm tổng, không theo %.
3. Bài thi tổ hợp có chặng liệt vẫn có nhãn theo điểm, kèm "Liệt".
4. Áp dụng cho cả ba chế độ và Bài thi tổ hợp.
5. Hiện ở các nơi của mục 10, gồm ô lọc và Phân bố xếp loại trong Thống kê.

---

# Amendment 1.23 — Nhập Excel đủ dạng câu (Approved 2026-12-10)

> Đã làm 2026-12-10: `AssessmentQuestionImportService` (`open()`, .zip, dòng Ngữ liệu, cột tệp, `exportData()`), `Matching` / `Ordering` `importFields` / `exportCells`, `MediaService::assertAcceptable`; test `AssessmentExcelFullImportTest`, `AssessmentQuestionImportTest`, `AssessmentPartialScoringTest`. Không migration.

Đề xuất:
[LF-Assessment-Full-Excel-Import-Proposal](../quality/LF-Assessment-Full-Excel-Import-Proposal.md).
Owner duyệt ngày 2026-12-10 ("Duyệt 4 điểm nhập Excel"). Sửa D8.7 (Nối cặp, Sắp
xếp chỉ soạn bằng form) và phần ngữ liệu, tệp của D7.7. Không đổi schema.

## D7.12 — Nhập / Xuất Excel đủ dạng câu

1. **Nối cặp, Sắp xếp** ghi ở cột Đáp án, mỗi dòng một mục:
   * Sắp xếp: các mục theo thứ tự đúng, 2–10 mục.
   * Nối cặp: `vế trái = vế phải`, 2–10 cặp; dòng `= vế phải` là vế phải thừa,
     tối đa 5. Tách ở dấu `=` đầu tiên, nên vế trái không chứa `=`; câu có vế trái
     chứa `=` chỉ soạn bằng form (Xuất Excel bỏ, có báo số câu bỏ).
2. **Ngữ liệu** nằm cùng trang tính, cột **Ngữ liệu**:
   * Dòng có Dạng = **Ngữ liệu**: cột Ngữ liệu là tiêu đề, cột Câu hỏi là nội
     dung; Kỹ năng, Độ khó dùng cột sẵn có; danh mục và trạng thái theo hộp nhập.
   * Dòng câu hỏi ghi cùng tiêu đề là câu con, theo thứ tự dòng; dòng Ngữ liệu
     phải nằm phía trên câu con của nó.
   * Tiêu đề chỉ tìm trong tệp; hai dòng Ngữ liệu trùng tiêu đề là lỗi. Không gắn
     vào ngữ liệu đã có trên LF.
   * Xuất Excel ghi dòng Ngữ liệu ngay trước các câu con có trong tệp; hai ngữ liệu
     trùng tiêu đề được thêm số `(2)`, `(3)`.
3. **Ảnh, âm thanh, video:**
   * Nhập nhận thêm **.zip** chứa đúng một tệp .xlsx / .csv và các tệp media.
   * Cột **Ảnh** (tối đa 5 tên, cách nhau bằng `;` hoặc xuống dòng), **Âm thanh**
     (1 tên), **Video** (1 tên, chỉ dòng Ngữ liệu). Tên tìm theo đường dẫn trong
     .zip, hoặc theo tên tệp không phân biệt hoa thường khi chỉ có một tệp tên đó.
   * Trước khi lưu, mọi tên phải có tệp, đúng loại và cỡ như tải bằng form; tệp
     trong .zip mà không dòng nào dùng cũng là lỗi. Tệp .xlsx / .csv không kèm .zip
     mà có tên trong ba cột này cũng là lỗi.
   * Câu và ngữ liệu lưu trong một giao dịch; tệp lưu vào Thư viện Media sau đó,
     như form. Tệp nào vẫn bị Media từ chối thì câu vẫn lưu, thông báo nêu tên tệp.
   * Ảnh của từng lựa chọn vẫn chỉ gắn bằng form (câu có ảnh lựa chọn: Xuất Excel
     bỏ như trước).
4. **Xuất Excel** (.xlsx) ghi tên tệp ở ba cột, dạng `mã media-tên tệp`. *Cập
   nhật 2026-12-11: Owner bỏ nút Xuất kèm tệp (.zip) cùng code; xuất chỉ còn tệp
   Excel.* *Cập nhật 2026-12-14: Owner chọn để trống ba cột này khi xuất, vì tệp
   có tên tệp mà không kèm .zip bị từ chối cả tệp (mục 3) nên tệp xuất không nhập
   lại được.*
5. Giữ nguyên: nội dung chữ thường (D7.7), một dòng lỗi thì không lưu gì, tối đa
   500 dòng mỗi lần nhập (tính cả dòng Ngữ liệu), 5.000 câu mỗi lần xuất; .zip
   theo giới hạn tệp hiện có. Câu, ngữ liệu nhập vào không Dùng chung (ADR-0040).
   Lời thoại của ngữ liệu không có cột, soạn bằng form.

---

# Amendment 1.24 — Ảnh bìa của đề (Approved 2026-12-14)

> Đã làm 2026-12-14: `AssessmentQuizCoverService`, ô Ảnh bìa ở form đề và Bài thi tổ hợp, thẻ đề ở trang Bài thi, tab Bài thi của tôi và hàng đề ở Bài kiểm tra của tôi; `config/media.php` thêm `assessment_quiz`; database docs `media_file_usages` 1.4; test `AssessmentQuizCoverTest`. Không migration.

Owner yêu cầu ngày 2026-12-14 ("Làm ảnh bìa cho đề") để thẻ đề của học viên có
ảnh riêng thay cho biểu tượng chung. Không đổi schema.

## D3.1 — Ảnh bìa

1. Mỗi đề (đề đơn và Bài thi tổ hợp) có **tối đa một ảnh bìa**, không bắt buộc.
   Ảnh lưu ở Thư viện Media; đề giữ nó bằng một dòng `media_file_usages`
   `owner_type = assessment_quiz`, `owner_id` = id đề, `usage_type = cover_image`.
   Không thêm bảng, không thêm cột. Media Domain vẫn sở hữu tệp; Assessment kiểm
   đề thuộc tenant và người sửa có quyền sửa đề (`scoped()`).
2. Ô **Ảnh bìa** ở form tạo / sửa đề và Bài thi tổ hợp: tải ảnh lên hoặc chọn từ
   Thư viện (giáo viên chỉ chọn được Media của mình hoặc được chia sẻ, ADR-0041),
   bỏ ảnh. Ảnh mới được tải và kiểm trước khi ảnh cũ được gỡ; ảnh bị Media từ chối
   thì đề giữ ảnh cũ.
3. Ảnh bìa là phần trình bày như Danh mục, **không chụp vào phiên bản**: đổi hoặc
   bỏ có hiệu lực ngay với học viên, không đánh dấu đề có thay đổi chờ xuất bản lại
   (`content_updated_at` không đổi).
4. Thẻ đề ở trang **Bài thi**, tab **Bài thi của tôi** (Khóa học của tôi) và hàng đề ở trang **Bài kiểm tra của tôi** (ảnh nhỏ đầu hàng, cập nhật 2026-12-14) hiện ảnh khi Media ở
   trạng thái `ready` (link ký có hạn như mọi Media); không có ảnh, ảnh chưa xử lý
   xong hoặc lỗi thì giữ biểu tượng chung. Ảnh phủ khung thẻ (`object-fit: cover`)
   và chỉ để trang trí (`alt` rỗng) vì tên đề đã ở ngay dưới.
5. **Xoá đề** gỡ ảnh bìa (usage `detached`); tệp vẫn ở Thư viện Media.
   **Nhân bản đề** mang theo ảnh bìa khi người nhân bản dùng được Media đó; không
   thì bản sao không có ảnh bìa.
6. Thư viện Media ghi đề ở cột "Dùng ở" (tên đề), mở trang đề.

---

# Amendment 1.25 — Luyện tập không hiện điểm cho học viên (Approved 2026-12-14)

> Đã làm 2026-12-14: `AssessmentLearnerService::visibility()`, trang làm bài, kết quả Kiểm tra từng câu, trang kết quả, thẻ đề ở trang Bài thi; test `AssessmentModesFrameworksTest`. Không migration.

Owner chốt ngày 2026-12-14: đề Luyện tập là đề cương để ôn, "không cần điểm".
Không đổi schema; câu vẫn có điểm và lượt vẫn được chấm như cũ (người soạn, giáo
viên vẫn thấy điểm ở trang quản trị).

## D3.2 — Luyện tập không hiện điểm

1. Với phiên bản đề `assessment_type = practice`, học viên **không thấy điểm nào**:
   tổng điểm đề ở thẻ đề và đầu trang làm bài, điểm từng câu, điểm sau khi bấm
   Kiểm tra, khối điểm của trang kết quả (điểm, %, Đạt / Chưa đạt, Xếp loại),
   điểm của từng lượt ở Bài kiểm tra của tôi và điểm tiêu chí rubric.
2. Thay cho điểm, mỗi câu ghi **Đúng / Chưa đúng / Đúng một phần**; câu chấm tay
   ghi **Chờ chấm** hoặc **Đã chấm**. Đáp án và giải thích vẫn theo D10.5 (Kiểm
   tra) và cách Hiện kết quả của đề. Lượt ở Bài kiểm tra của tôi ghi Đã nộp / Chờ
   chấm.
3. Áp dụng theo phiên bản: lượt làm trên phiên bản cũ của đề trước khi đổi sang
   Luyện tập vẫn theo chế độ cũ. Luyện tập vẫn không có Điểm chính thức (D9.7) và
   không vào Kết quả học tập (D3).

---

# Amendment 1.26 — Kiểm tra câu Tự luận ở Luyện tập (Approved 2026-12-14)

> Owner duyệt 2026-12-14, kể cả migration. Đã làm 2026-12-14: `AssessmentAttemptService::check()`, `checkable()`, khoá
> tệp đính kèm; `partials/checked`, `partials/answer-explain`; test `AssessmentModesFrameworksTest`. Migration
> `2026_12_14_000100_allow_checked_text_answers_pending` thay `chk_asm_ans_checked` của `core_assessment_answers`
> (Database Docs: [core_assessment_answers](../database/assessment/core_assessment_answers.md), Amendment 2026-12-14).

Owner chốt ngày 2026-12-14: câu Tự luận của đề Luyện tập cũng có nút Kiểm tra, để
học viên tự so bài với đáp án mẫu. Sửa quy tắc "câu chấm tay không có nút này" của
D10.5 cho Tự luận; câu Nói vẫn không có.

## D10.5.1 — Kiểm tra câu Tự luận

1. Ở phiên bản đề `assessment_type = practice`, câu Tự luận có nút **Kiểm tra** như
   câu tự chấm. Cần có chữ hoặc tệp đính kèm mới kiểm tra được.
2. Kiểm tra lưu bài viết, **khoá câu** (`answers.checked_at`): không sửa chữ, không
   thêm hay xoá tệp, không kiểm tra lại. Hệ thống không chấm: câu ở trạng thái
   **Chờ chấm** (`grading_status = pending`) như khi nộp.
3. Sau Kiểm tra, câu hiện **Đáp án mẫu** (`reference_answer` chụp trong phiên bản)
   và giải thích nếu có. Trang kết quả của Luyện tập cũng hiện Đáp án mẫu theo cách
   Hiện kết quả của đề. Bài tập và Đề thi không hiện Đáp án mẫu cho học viên.
4. Nộp bài giữ bài viết đã kiểm tra; lượt có câu Tự luận đã kiểm tra mà chưa chấm
   vẫn chờ giáo viên chấm (`submitted`, `pending`). Không hiện điểm (Amendment 1.25).
5. Dữ liệu: `checked_at` được có ở câu `answer_type = text` khi Chờ chấm (`score`
   NULL) hoặc Đã chấm; câu khác vẫn chỉ khi chấm tự động xong. Câu Nói không có.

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
