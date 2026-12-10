# LF Assessment Grade Scale Proposal

Version: 1.0

Document Status: Approved

Implementation Status: Not Applicable

Last Updated: 2026-12-10

Document Path: quality/LF-Assessment-Grade-Scale-Proposal.md

---

# Mục đích

Đề xuất để Owner duyệt: **Xếp loại** cho đề và Bài thi tổ hợp. Đây là việc "để
sau" của [ADR-0025](../adr/ADR-0025-Assessment-Simple-Administration.md) ("Thang
xếp loại (Giỏi/Khá…): làm sau") và của
[ADR-0036](../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.20
(Điểm Owner chốt 2026-12-08, mục 5: "Xếp loại / bậc để sau"). Owner chọn làm
tiếp việc này ngày 2026-12-10.

Tài liệu này chỉ là đề xuất. Không sửa ADR, database docs hay code trước khi
Owner duyệt.

---

# Hiện trạng

Lượt làm đã chấm có ba kết quả: **điểm**, **tỉ lệ %** và **Đạt / Không đạt**
(`core_assessment_attempts.score`, `score_percentage`, `passed`).

* Đề đơn: Đạt khi % ≥ Điểm đạt (`pass_score_percentage`).
* Bài thi tổ hợp: điểm chặng theo Điểm gốc / Quy đổi tỉ lệ / Bảng quy đổi
  (D5.11), tổng Cộng hoặc Trung bình có làm tròn (D5.12), Đạt khi không chặng nào
  liệt và đạt Ngưỡng (D5.13).

Không có cách gắn **nhãn** cho một khoảng điểm. Trung tâm và trường đang phải tự
tra bảng ngoài LF:

| Nhu cầu | Ví dụ | LF hôm nay |
| --- | --- | --- |
| Học lực thang 10 | Giỏi ≥ 8; Khá ≥ 6,5; Trung bình ≥ 5; Yếu ≥ 3,5; Kém | Chỉ có điểm |
| Bậc VSTEP (trung bình 4 kỹ năng, làm tròn 0,5) | 4,0–5,5 Bậc 3; 6,0–8,0 Bậc 4; 8,5–10 Bậc 5; dưới 4,0 Chưa xét bậc | Có tổng 6,5; không có chữ "Bậc 4" |
| Trình độ CEFR từ một bài thi | A1 / A2 / B1 / B2 / C1 | Chỉ có điểm |
| Kiểm tra đầu vào | 0–40 điểm: lớp Cơ bản; 41–70: Trung cấp; 71–100: Nâng cao | Chỉ có điểm; ADR-0036 ghi "cần thang xếp loại" |

---

# Đề xuất

## 1. Thang xếp loại gắn vào từng đề

1. Đề (cả Bài tập, Đề thi, Luyện tập) và Bài thi tổ hợp có mục **Xếp loại** trong
   form cài đặt, ngay dưới Điểm đạt. Để trống là không xếp loại (mặc định, như
   hôm nay).
2. Thang là các dòng **"Từ điểm → Xếp loại"**, cùng cách nhập với Bảng quy đổi
   của chặng (D5.11):

   | Từ điểm | Xếp loại |
   | --- | --- |
   | 0 | Kém |
   | 3,5 | Yếu |
   | 5 | Trung bình |
   | 6,5 | Khá |
   | 8 | Giỏi |

3. Điểm tính là **điểm tổng** của lượt làm (đề đơn: tổng điểm; Bài thi tổ hợp:
   tổng sau Cộng / Trung bình và làm tròn của D5.12), không phải %. Lý do: VSTEP,
   thang 10, đầu vào đều nói bằng điểm; người soạn nhìn thấy đúng số học viên
   thấy. Bên cạnh mỗi dòng ghi % tương ứng để dễ đối chiếu ("≈ 65%").
4. Lượt làm rơi vào dòng có "Từ điểm" lớn nhất không vượt điểm tổng.
5. Luật của thang: 2–20 dòng; dòng đầu từ 0 (mọi bài đã chấm đều có nhãn); "Từ
   điểm" tăng dần, tối đa hai chữ số thập phân; nhãn 1–50 ký tự, không trùng nhau
   trong một thang.
6. **Nhập thang:** dán hai cột từ Excel, hoặc **Chép thang từ đề khác** (đề mà
   người soạn mở được). LF không dựng sẵn thang nào (cùng quyết định với bảng quy
   đổi ngày 2026-12-08).
7. **Khi xuất bản:** "Từ điểm" của dòng cuối không vượt điểm tối đa của phiên
   bản. Sai thì chặn xuất bản, báo rõ ("Dòng Giỏi từ 8 điểm, đề chỉ có 7 điểm").
8. Thang **chốt vào phiên bản** như Điểm đạt. Sửa thang là thay đổi chưa xuất
   bản; lượt làm cũ giữ nhãn theo phiên bản của nó.

## 2. Khi nào có nhãn

1. Chỉ khi lượt làm **đã chấm xong** (như Đạt hiện nay). Bài chờ chấm câu tự luận
   / nói chưa có nhãn.
2. Chấm lại, sửa điểm câu, sửa đáp án (D9.6) tính lại nhãn theo thang của phiên
   bản đó, cùng chỗ đang tính lại `passed`.
3. **Liệt** (D5.13): bài thi tổ hợp có chặng liệt **vẫn có nhãn theo điểm**, kèm
   "Liệt" như hôm nay. Lý do: VSTEP, đầu vào không có liệt; với thi thử THPT,
   chữ "Không đạt — liệt chặng …" đã đủ rõ. (Điểm cần Owner chọn, xem cuối.)
4. Đề thành phần làm trong một chặng **không** hiện nhãn riêng; chỉ bài thi tổ
   hợp có nhãn. Đề đó dùng độc lập thì vẫn theo thang của nó.
5. Xếp loại **độc lập với Đạt**: không đổi cách xét Đạt, không đổi tiến độ khoá
   học (ADR-0032). Một đề có thể có cả hai, hoặc chỉ một.

## 3. Ai thấy ở đâu

| Nơi | Thêm gì |
| --- | --- |
| Kết quả & Chấm bài: danh sách bài làm | Cột **Xếp loại** khi đề có thang; ô lọc Xếp loại khi đã lọc một đề |
| Trang bài làm (quản trị, giáo viên) | Nhãn cạnh tổng điểm |
| Thống kê đề / bài thi tổ hợp | Bảng **Phân bố xếp loại**: số bài và % mỗi nhãn, theo lượt chính thức (D9.7) |
| Xuất Excel kết quả | Cột Xếp loại |
| Trang lượt giao | Nhãn cạnh điểm chính thức của từng học viên |
| Học viên: trang kết quả, thẻ đề, Kết quả học tập (ADR-0031) | Nhãn cạnh điểm, **theo cách hiện kết quả**: chỉ hiện khi điểm đã được hiện |

Hoạt động Quiz trong khoá học hiện nhãn ở trang kết quả của lượt làm như đề độc
lập; không thêm điều kiện hoàn thành theo nhãn.

## 4. Ngoài phạm vi

* Tự xếp lớp theo nhãn (kiểm tra đầu vào chỉ ra nhãn; xếp lớp vẫn do người).
* Thư viện thang dùng chung của trung tâm; thang dựng sẵn.
* Xếp loại theo nhiều điều kiện (ví dụ "Giỏi khi tổng ≥ 8 và không môn nào dưới
  6,5"). Điều kiện từng chặng hôm nay chỉ có Điểm liệt.
* Nhãn cho từng chặng (band IELTS từng kỹ năng đã là điểm chặng của bảng quy đổi).
* Chứng chỉ ghi nhãn (Certificate chưa nhận kết quả Kiểm tra).

---

# Dữ liệu và schema

Có đổi schema, cần database docs và kiểm migration trên MariaDB 11.4 sau khi
Owner duyệt.

| Bảng | Thêm cột | Ghi chú |
| --- | --- | --- |
| `core_assessment_quizzes` | `grade_scale` JSON NULL | Bản đang soạn; NULL là không xếp loại |
| `core_assessment_quiz_versions` | `grade_scale` JSON NULL | Chụp khi xuất bản, bất biến |
| `core_assessment_attempts` | `grade_label` VARCHAR(50) NULL | Nhãn lúc chấm xong; NULL khi chưa chấm xong, không có thang, hoặc lượt con của chặng |

* JSON dạng `[{"from": "0.00", "label": "Kém"}, …]`, cùng kiểu với `score_table`.
* Lưu nhãn vào lượt làm (không tính khi đọc) để lọc, thống kê, xuất Excel không
  phải đọc phiên bản; nhãn luôn được ghi lại ở mọi chỗ đang ghi `passed`.
* Dữ liệu có sẵn: mọi cột NULL, không tính lại lượt làm cũ. Không bảng mới, không
  đổi quyền, không thêm route (ô lọc là tham số của trang Kết quả có sẵn).
* Mọi truy vấn theo `customer_id` như hiện nay; Chép thang chỉ đọc đề cùng tenant
  mà người soạn mở được.

---

# ADR và thứ tự làm

| Việc | Sửa quyết định nào | Schema |
| --- | --- | --- |
| Thang, nhãn, nơi hiện | ADR-0036 Amendment 1.22: thêm D9.8 Xếp loại; sửa mục Ngoài phạm vi (bỏ "thang xếp loại"); ghi chú ở ADR-0025 | Có |
| Nhãn ở Kết quả học tập | Ghi bổ sung ADR-0031 (chỉ hiện, không đổi cách tính) | Không |

Thứ tự: Owner duyệt đề xuất → Amendment 1.22 + database docs ba bảng → rà kiến
trúc → migration (kiểm MariaDB 11.4) → code → test → cập nhật LF-Core-Assessment,
guide nghiệp vụ.

---

# Rà hồi quy (LF-Regression-Audit)

Audit Level: **HIGH** — thêm vào snapshot phiên bản và vào đường tính lại điểm
sau chấm.

| Rủi ro | Cách giữ an toàn | Kiểm thử |
| --- | --- | --- |
| Đạt / tiến độ khoá đổi theo | Không động vào cách tính `passed`, Activity Progress | Test cũ giữ nguyên kết quả |
| Nhãn lệch sau chấm lại, sửa đáp án, chấm câu tự luận | Ghi nhãn ở cùng hàm ghi `passed` (đề đơn và bài thi tổ hợp) | Test nhãn trước và sau từng đường |
| Học viên thấy nhãn khi điểm còn giấu | Đọc qua cùng quy tắc hiện kết quả | Test từng cách hiện kết quả |
| Phiên bản cũ đổi nhãn khi sửa thang | Thang chụp vào phiên bản | Test sửa thang không đổi lượt làm cũ |
| Lộ chéo tenant qua Chép thang | Chỉ đọc đề cùng `customer_id`, người soạn mở được | Test tenant khác → 404 |

Lệnh tối thiểu sau khi làm: `php artisan test`, `php artisan docs:lint`,
`php artisan schema:drift --docs-only`, kiểm migration trên MariaDB 11.4; thử
trên trình duyệt bằng admin, giáo viên, học viên (chặn submit khi thử).

---

# Việc cần Owner duyệt

Owner duyệt cả năm điểm theo khuyến nghị ngày 2026-12-10 ("Duyệt cả 5"). Quyết định nằm ở
[ADR-0036](../adr/ADR-0036-Assessment-Universal-Platform.md) Amendment 1.22 (đã làm 2026-12-10).

1. Thang gắn vào từng đề, chép được từ đề khác; không thư viện dùng chung, không
   thang dựng sẵn. Khuyến nghị: duyệt (giống bảng quy đổi 08/12).
2. Xếp theo **điểm tổng**, không theo %. Khuyến nghị: điểm.
3. Bài thi tổ hợp có chặng liệt: vẫn có nhãn theo điểm (kèm "Liệt"), hay không
   xếp loại. Khuyến nghị: vẫn có nhãn.
4. Áp dụng cho cả ba chế độ và Bài thi tổ hợp. Khuyến nghị: duyệt.
5. Nơi hiện như bảng phần 3, gồm ô lọc và Phân bố xếp loại trong Thống kê.
   Khuyến nghị: duyệt.

---

End of LF-Assessment-Grade-Scale-Proposal
