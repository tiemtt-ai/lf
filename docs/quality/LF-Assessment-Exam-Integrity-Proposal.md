# LF Assessment Exam Integrity Proposal

Version: 0.3

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-11-30

Document Path: quality/LF-Assessment-Exam-Integrity-Proposal.md

---

# Mục đích

Đề xuất để Owner duyệt: ba thay đổi quy tắc của module Kiểm tra để dùng được cho
kỳ thi thật ở trường và trung tâm. Ba điểm này là kết quả rà soát module ngày
2026-11-30 (Owner yêu cầu: logic cơ bản, dễ hiểu với người mới, chặt chẽ cho cả
bài tập lẫn tổ chức thi).

| # | Vấn đề hôm nay | Đề xuất |
| --- | --- | --- |
| 1 | Đáp án lộ khi kỳ thi còn mở | Đề thi được giao: đáp án chỉ hiện sau khi lượt giao đóng |
| 2 | "Đăng ký lại" làm số lượt mất tác dụng | Mỗi học viên tự đăng ký một đề một lần; cho làm lại là việc của giáo viên |
| 3 | Sai đáp án không sửa được sau khi thi | Thao tác "Sửa đáp án" trên phiên bản đề, chấm lại mọi bài |

Owner duyệt cả sáu điểm ở cuối tài liệu ngày 2026-11-30 ("Duyệt cả 6"). Quyết
định nằm ở [ADR-0036](../adr/ADR-0036-Assessment-Universal-Platform.md)
Amendment 1.7 (phần 1 và 2) và Amendment 1.8 (phần 3), cả hai đã làm
2026-11-30. Khi tài liệu này khác ADR thì theo
ADR.

---

# Phần 1 — Đáp án chỉ hiện khi kỳ thi đã đóng

## Hiện trạng

Cách hiện kết quả (`show_result_mode`, ADR-0025 D12) có bốn lựa chọn; Đề thi
điền sẵn "Sau khi chấm xong". Đề chỉ có câu tự chấm được chấm xong ngay lúc
nộp, nên "Sau khi chấm xong" thành "ngay khi nộp"
(`AssessmentLearnerService::visibility()` không đọc giờ đóng của lượt giao).

Ví dụ: lớp 10A được giao đề 15 phút, mở 8:00, đóng 20:00. Em nộp lúc 8:20 thấy
toàn bộ đáp án và giải thích; bạn vào thi lúc 19:00 đã có đáp án. Mọi mẫu Tốt
nghiệp THPT trừ Ngữ văn đều rơi vào trường hợp này.

Cách tránh hôm nay là chọn "Chỉ hiện điểm" hoặc "Không hiện", nhưng lựa chọn này
chụp vào phiên bản đề nên học viên không bao giờ xem được đáp án của lượt đó.

## Đề xuất

1. **Phạm vi:** lượt làm ở chế độ Đề thi, thuộc một Lượt giao có Giờ đóng. Gồm cả
   Bài thi tổ hợp.
2. **Giờ công bố đáp án** = Giờ đóng của lượt giao + thời lượng làm bài của đề.
   Lý do cộng thời lượng: học viên vào phút cuối vẫn được làm đủ giờ (ADR-0036
   D4.3), nên trước mốc này vẫn có người đang làm.
3. **Trước giờ công bố**, học viên chỉ thấy tổng điểm và Đạt / Chưa đạt (khi
   cách hiện kết quả của đề cho thấy điểm). Chưa thấy: đáp án đúng, giải thích,
   lời thoại, đúng sai và điểm từng câu, nhận xét của giáo viên.
4. **Từ giờ công bố**, hiện đúng như cách hiện kết quả của đề hôm nay. "Chỉ hiện
   điểm" và "Không hiện" không đổi.
5. Trang kết quả ghi rõ: "Đáp án hiện từ 21:00 ngày 02/12".
6. Giờ công bố tính ra từ lượt giao, không lưu: sửa Giờ đóng thì giờ công bố đổi
   theo.
7. **Giao Đề thi phải có Giờ đóng.** Hôm nay để trống được, khi đó đề mở mãi và
   quy tắc trên không có mốc. Lượt giao cũ không có Giờ đóng giữ nguyên, hành xử
   như hôm nay.

Không đổi: Bài tập và Luyện tập (phản hồi ngay là mục đích), Đề thi học viên tự
đăng ký, Quiz trong khoá học (không có khung giờ chung).

## Người dùng thấy gì

* Giáo viên: không thêm ô nào ngoài việc Giờ đóng thành bắt buộc với Đề thi.
  Popup Giao bài có một dòng: "Đáp án hiện cho học viên sau giờ đóng cộng thời
  lượng làm bài."
* Học viên: nộp xong thấy điểm, kèm dòng báo giờ đáp án mở.

## Dữ liệu và schema

Không migration. Sửa `visibility()` để nhận lượt giao của lượt làm; trang kết
quả, trang kết quả Bài thi tổ hợp và các đường trả media / lời thoại sau khi nộp
đọc cùng một kết quả.

## Điểm phải chấp nhận

* Cùng một đề giao cho hai lớp ở hai ngày khác nhau là hai lượt giao: lớp thi
  trước thấy đáp án trước khi lớp sau thi. Đề thi chung nên giao cùng khung giờ;
  thi lệch ngày thì dùng đề khác hoặc chọn "Chỉ hiện điểm". Không đề xuất gộp
  giờ công bố của nhiều lượt giao: một lượt giao tạo sau sẽ giấu lại đáp án đã
  hiện.
* Học viên nộp sớm phải chờ đến giờ công bố mới xem được đáp án.

---

# Phần 2 — Số lượt làm là giới hạn thật

## Hiện trạng

ADR-0025 D8: số lượt tính theo từng ghi danh; hết lượt thì học viên "đăng ký
lại" để có đủ lượt mới. Quy tắc này lấy từ question_bank, nơi mỗi lần đăng ký là
một lần mua. LF chưa có thanh toán đề, nên đăng ký lại là miễn phí và không giới
hạn.

Ví dụ: Đề thi 1 lượt đang Mở đăng ký. Học viên làm, xem đáp án, bấm "Đăng ký
lại", làm lại được 100%, lặp bao nhiêu lần cũng được. Ghi danh bị giáo viên huỷ
cũng tự đăng ký lại được.

Thêm nữa, tự đăng ký và Lượt giao của cùng một đề là hai ghi danh riêng
(ADR-0036 D4): học viên làm trước bản tự đăng ký rồi mới thi bản được giao, và
thấy hai thẻ cùng tên ở "Đề thi của tôi".

## Đề xuất

1. **Mỗi học viên tự đăng ký một đề một lần.** Đã có ghi danh tự đăng ký của đề
   đó (đang hiệu lực, hết lượt hay đã huỷ) thì không tự đăng ký nữa. Bỏ nút
   "Đăng ký lại"; thẻ đề ghi "Đã hết lượt. Cần làm lại thì báo giáo viên."
2. **Cho làm lại là việc của giáo viên**, bằng thứ đã có: Giao bài cho học viên
   chọn tay (một lượt giao mới có đủ số lượt). Không thêm chức năng.
3. **Đề thi: Mở đăng ký và Lượt giao không chạy cùng lúc.**
   * Đề thi đang Mở đăng ký thì không giao được; popup báo "Đóng đăng ký trước,
     hoặc nhân bản đề để giao".
   * Đề thi có lượt giao đang hiệu lực (chưa huỷ, chưa qua giờ đóng) thì không
     mở đăng ký được.
   * Bài tập và Luyện tập không bị ràng buộc này.
4. Trang lượt giao ghi chú học viên nào đã từng làm đề này trước đó (số lượt),
   để giáo viên biết khi dùng lại một đề từng mở tự do.

## Người dùng thấy gì

* Giáo viên: "Số lượt làm" đúng nghĩa đen. Muốn cho một em làm lại thì Giao bài
  cho em đó.
* Học viên: một đề một thẻ trong đa số trường hợp; hết lượt thì thấy lời nhắc
  thay cho nút đăng ký lại.

## Dữ liệu và schema

Không migration. Ghi danh đã có giữ nguyên; học viên đang có hai thẻ vẫn thấy
hai thẻ. Đề thi đang vừa Mở đăng ký vừa có lượt giao giữ nguyên trạng thái, quy
tắc chỉ chặn thao tác mới. Cần đếm số đề như vậy trên tenant thật trước khi phát
hành.

## Điểm phải chấp nhận

* Trung tâm mở đề thi thử công khai và cũng muốn giao đề đó cho lớp phải nhân
  bản đề (nút Nhân bản đã có).
* Xuất bản lại đề với nội dung mới không cho học viên đã hết lượt đăng ký lại;
  cần đợt mới thì tạo đề mới hoặc giao bài.
* Khi có thanh toán đề, "mua lại để có lượt mới" sẽ là quyết định riêng.

---

# Phần 3 — Sửa đáp án sau khi đã thi

## Hiện trạng

Phiên bản đề bất biến, gồm cả đáp án đúng. Giáo viên chỉ sửa tay được điểm câu
gõ (Đáp án ngắn, Điền chỗ trống) của từng bài một; câu chọn đáp án không sửa
được, kể cả quản trị. Xuất bản lại chỉ có tác dụng với lượt làm sau.

Ví dụ: đề 40 câu, câu 17 đánh nhầm đáp án B thay vì C, 200 em đã nộp. Hôm nay
không có cách nào đưa điểm về đúng.

## Đề xuất

1. **Ai:** quản trị và người tạo đề.
2. **Ở đâu:** nút **Sửa đáp án** trên từng câu ở tab Thống kê của đề (nơi thấy
   câu có tỉ lệ đúng bất thường) và ở trang bài làm.
3. **Hai thao tác**, bắt buộc ghi lý do:
   * **Cho điểm tất cả:** mọi bài làm phiên bản đó được trọn điểm câu này, kể
     cả bài bỏ trống. Dùng được cho mọi dạng câu tự chấm.
   * **Đổi đáp án đúng:** với Một đáp án, Nhiều đáp án, Đúng / Sai thì chọn lại
     đáp án đúng trong các lựa chọn đã chụp; với Đáp án ngắn, Điền chỗ trống thì
     thêm đáp án được chấp nhận. Nối cặp và Sắp xếp ở đợt đầu chỉ có "Cho điểm
     tất cả".
4. **Chấm lại một lần cho mọi bài đã nộp của phiên bản đó.** Câu trả lời đổi
   điểm có thêm một bản ghi chấm loại mới (`key_correction`), điểm cũ nằm lại
   trong lịch sử như khi sửa điểm câu gõ. Tổng điểm, Đạt / Chưa đạt, điểm chặng
   của Bài thi tổ hợp và tiến độ khoá học tính lại; tiến độ đã hoàn thành không
   thu hồi (ADR-0032 D3).
5. Điểm giáo viên đã sửa tay cho câu đó ở một bài được giữ; popup báo số bài
   như vậy.
6. **Phiên bản đề không đổi.** Bản sửa lưu ở bảng riêng; đáp án hiệu lực là bản
   sửa mới nhất. Lượt làm sau này trên phiên bản đó chấm theo đáp án đã sửa. Sửa
   lần nữa thì bản sau thay bản trước, lịch sử giữ đủ.
7. **Học viên:** trang kết quả hiện điểm mới, đáp án đã sửa và dòng "Đáp án câu
   này đã được sửa ngày …". Chuông thông báo "Điểm bài … đã được cập nhật"
   (ADR-0037).
8. **Ngân hàng câu hỏi không tự đổi.** Popup nhắc và có link mở câu trong ngân
   hàng để sửa, rồi xuất bản lại cho các lượt giao sau.

## Dữ liệu và schema

Cần database docs duyệt trước migration:

* Bảng mới `core_assessment_version_question_corrections`: câu của phiên bản,
  loại (`full_credit`, `answer_key`), đáp án thay thế, lý do, người sửa, thời
  điểm, cờ hiện hành.
* `core_assessment_gradings.grading_type` thêm `key_correction`; sửa hai CHECK
  của bảng (loại hợp lệ; loại nào có người chấm).
* Kiểm trên MariaDB 11.4 như các đợt trước.

## Điểm phải chấp nhận

* Điểm của bài đã công bố có thể đổi, cả tăng lẫn giảm (đổi đáp án đúng làm
  người chọn đáp án cũ mất điểm). "Cho điểm tất cả" chỉ tăng.
* Một lần sửa trên đề có rất nhiều bài chạy nền; trong lúc chạy trang Thống kê
  báo đang chấm lại.

## Phương án đã loại

* Sửa thẳng snapshot của phiên bản: phá quy tắc bất biến (Design Rule 5), mất
  dấu vết đáp án lúc thi.
* Chấm lại theo phiên bản mới sau khi xuất bản lại: khoá lựa chọn giữa hai phiên
  bản có thể khác nhau (Nối cặp, Sắp xếp xáo lại khi xuất bản), không ánh xạ
  chắc chắn được.

---

# ADR và thứ tự làm

| Phần | Sửa quyết định nào | Schema | Thứ tự |
| --- | --- | --- | --- |
| 1 | ADR-0025 D12, ADR-0036 D4 (thêm D4.8) | Không | Đợt A |
| 2 | ADR-0025 D8, ADR-0036 D4 (ba đường tới đề) | Không | Đợt A |
| 3 | ADR-0036 D9 (thêm D9.x) | Có | Đợt B, sau database docs |

Đợt A viết thành một Amendment của ADR-0036; đợt B một Amendment riêng kèm
database docs.

---

# Rà hồi quy (LF-Regression-Audit)

Audit Level: **HIGH** — đổi quy tắc hiện kết quả, quy tắc ghi danh và thêm đường
đổi điểm hàng loạt.

| Rủi ro | Cách giữ an toàn | Kiểm thử |
| --- | --- | --- |
| Đáp án vẫn lộ qua đường khác (media, lời thoại, JSON) | Mọi đường đọc chung `visibility()` | Test từng đường trước và sau giờ công bố |
| Bài tập, Luyện tập, Quiz trong khoá bị giấu đáp án nhầm | Quy tắc chỉ bật với Đề thi có lượt giao và Giờ đóng | Test ba trường hợp không đổi |
| Học viên đang có ghi danh cũ bị mất quyền | Không sửa dữ liệu; chỉ chặn đăng ký mới | Test ghi danh `active` cũ vẫn làm được |
| Giáo viên không cho làm lại được | Giao bài chọn tay cho học viên đã hết lượt vẫn chạy | Test giao lại cho học viên đã hết lượt |
| Chấm lại sai hoặc chạy hai lần | Một giao dịch có khoá theo câu của phiên bản; bản ghi chấm mới cho từng thay đổi | Test điểm trước và sau, chạy lặp không đổi kết quả |
| Bài thi tổ hợp, tiến độ khoá lệch sau chấm lại | Gọi lại đúng các bước sau chấm tay hiện có | Test điểm chặng và Activity Progress |
| Lộ chéo tenant | Mọi truy vấn theo `customer_id` | Test tenant khác → 404 |

Lệnh tối thiểu sau khi làm: `php artisan test`, `php artisan docs:lint`,
`php artisan schema:drift --docs-only`; đợt B thêm kiểm migration trên MariaDB
11.4; thử trên trình duyệt bằng admin, giáo viên, học viên (chặn submit khi thử).

---

# Việc cần Owner duyệt

Owner duyệt cả sáu điểm theo khuyến nghị ngày 2026-11-30.

1. Phần 1: đáp án Đề thi được giao chỉ hiện từ Giờ đóng + thời lượng. Khuyến
   nghị: duyệt.
2. Phần 1.7: giao Đề thi bắt buộc có Giờ đóng. Khuyến nghị: duyệt.
3. Phần 2.1: tự đăng ký một lần cho mọi chế độ, hay chỉ Đề thi. Khuyến nghị:
   mọi chế độ, để "Số lượt làm" có một nghĩa.
4. Phần 2.3: Đề thi không vừa Mở đăng ký vừa có lượt giao. Khuyến nghị: duyệt.
5. Phần 3: hai thao tác ở đợt đầu, quản trị và người tạo đề được sửa. Khuyến
   nghị: duyệt.
6. Phần 3.7: gửi thông báo chuông cho học viên khi điểm đổi. Khuyến nghị: có.

---

End of LF-Assessment-Exam-Integrity-Proposal
