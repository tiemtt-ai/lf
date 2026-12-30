# LF-Core-Assessment.md

Version: 1.30

Document Status: Approved

Implementation Status: Partial

Last Updated: 2026-12-30

Document Path: core/LF-Core-Assessment.md

---

# LF-Core Assessment Architecture

Assessment là Evaluation Domain của LearnForge, xuất hiện với người dùng là
module **Kiểm tra**.

Assessment quản lý nguồn soạn thảo và bằng chứng đánh giá:

* Danh mục, câu hỏi, ngữ liệu
* Đề / bài tập và phiên bản xuất bản
* Ghi danh vào đề
* Lần làm bài và câu trả lời
* Chấm điểm, điểm số, đạt / không đạt, nhận xét

Assessment không phải Course Domain và không sở hữu Course Progress, Course
Completion, Certificate Eligibility hay thanh toán.

Quyết định nguồn:

* [ADR-0003 — Assessment Foundation](../adr/ADR-0003-Assessment-Foundation.md):
  ranh giới miền, snapshot, AI chỉ đề xuất, Media sở hữu file.
* [ADR-0025 — Assessment Simple Administration](../adr/ADR-0025-Assessment-Simple-Administration.md)
  (Approved 2026-11-06): đề là tài sản độc lập có phiên bản, ghi danh thay
  Enrollment ở giai đoạn 1, ngữ liệu, phạm vi giai đoạn 1. ADR-0025 thay các
  điểm tương ứng của ADR-0003.

---

# Phạm vi giai đoạn 1

Có:

* Danh mục, câu hỏi, ngữ liệu nhập bằng form.
* Đề / bài tập ghép thủ công, hoặc "Ghép tự động" khi soạn (ADR-0025 D6a);
  xuất bản phiên bản.
* Ghi danh: học viên tự đăng ký miễn phí đề *Mở đăng ký*, hoặc nhận qua một
  Lượt giao (ADR-0036 D4, từ đợt 4 thay "cấp" của ADR-0025 D7).
* "Bài kiểm tra của tôi", làm bài, tự chấm, giáo viên chấm điểm và nhận xét, kết quả.
* Bổ sung theo yêu cầu Owner 2026-11-06 (không đổi schema):
  * Nhập câu hỏi từ Excel (.xlsx) hoặc CSV trên trang Câu hỏi: mỗi dòng một
    câu, cột cố định theo file mẫu; kiểm hết rồi lưu trong một transaction, có
    dòng lỗi thì không lưu câu nào; mỗi dòng đi qua đúng quy tắc của form; câu
    thuộc người nhập. Chỉ văn bản thuần. Đọc file bằng `App\Support\SimpleXlsx`
    (ZipArchive + XMLReader), không thêm thư viện. Ngữ liệu và media nhập được từ
    2026-12-10 (mục dưới, Amendment 1.23).
  * Xuất Excel trên trang Câu hỏi: các câu đang thấy theo bộ lọc hiện tại
    (admin cả tenant, giáo viên chỉ câu của mình kể cả khi danh sách có câu dùng chung, ADR-0040), đúng các
    cột của file mẫu nên nhập lại được; tối đa 5.000 câu. Bỏ qua câu chỉ soạn
    được bằng form: Trắc nghiệm quá 6 lựa chọn (A–F) hoặc có ảnh trong lựa chọn
    (2026-12-05), Nối cặp có `=` ở vế trái (2026-12-10); số câu bỏ qua nằm trong ⓘ cạnh nút Xuất Excel
    (không còn dòng chữ dưới thanh nút). Nút theo UI Kit:
    Nhập Excel (`file-input`), Xuất Excel (`file-output`).
  * Excel từ đợt 2 (ADR-0036 D8, D9): thêm cột Mức độ nhận thức và Cách tính
    điểm (trống = Đúng hết). Đúng / Sai nhiều ý: các ý ở cột lựa chọn, đáp án
    `Đ,S,…`. Đáp án số: dạng câu "Đáp án số", đáp án `2,5 | 3 ± 0,05`. Điền chỗ
    trống: mỗi ô một dòng trong ô đáp án, `[1] Hà Nội | Ha Noi` (ô gõ) hoặc
    `[2] mèo | *chó` (ô chọn, `*` đánh dấu đúng; câu nháp chưa đánh dấu ghi
    `[2]* mèo | chó`).
  * Excel đủ dạng câu (ADR-0036 Amendment 1.23, D7.12, 2026-12-10): thêm bốn cột
    cuối Ngữ liệu, Ảnh, Âm thanh, Video (file cũ đọc theo vị trí vẫn đúng).
    Sắp xếp: mỗi mục một dòng ở ô đáp án, theo thứ tự đúng. Nối cặp: `trái =
    phải` mỗi dòng, `= phải` là vế phải thừa (tách ở dấu `=` đầu). Dòng Dạng =
    "Ngữ liệu" là một ngữ liệu (cột Ngữ liệu = tiêu đề, Đề bài = nội dung, lưu
    `plain`); câu ghi cùng tiêu đề (không phân biệt hoa thường) là câu con, theo
    thứ tự dòng; dòng Ngữ liệu phải ở trên, trùng tiêu đề là lỗi; không gắn vào
    ngữ liệu đã có. Nhập nhận .zip (một .xlsx / .csv và các tệp; bỏ thư mục
    `__MACOSX`, tệp ẩn; tối đa 1.000 tệp, 3 GB khi giải nén, mỗi tệp không quá
    cỡ .zip khai, vượt là lỗi cả tệp; tệp .xlsx / .csv trong .zip tối đa 5 MB như
    khi nhập riêng; tên dạng `./tên` hay `thư mục\tên` vẫn đọc; tệp .zip theo
    `UploadLimit`). Thư mục giải nén nằm ở `storage/app/tmp/assessment-import-*`,
    xoá khi nhập xong; thư mục còn sót (lỗi nặng giữa chừng) được
    `assessment:prune-import-temp` xoá mỗi giờ khi quá 60 phút. Dòng trống không
    tính vào giới hạn 500 dòng (2026-12-14). Cột Ảnh tối đa 5 tên (`;` hoặc xuống dòng), Âm thanh 1, Video 1
    (chỉ dòng Ngữ liệu); tên tìm theo đường dẫn trong .zip hoặc tên tệp duy nhất
    (không phân biệt hoa thường). Trước khi lưu: tên có tệp, đuôi đúng loại,
    `MediaService::assertAcceptable` (cỡ, nội dung như upload); tệp thừa trong .zip
    là lỗi; .xlsx / .csv có tên tệp mà không kèm .zip là lỗi cả tệp. Câu và ngữ
    liệu lưu trong một transaction, rồi tệp lưu qua
    `AssessmentPromptMediaService::sync` như form; tệp Media vẫn từ chối được nêu
    trong thông báo, câu vẫn lưu. Xuất Excel ghi dòng Ngữ liệu trước câu con (hai
    ngữ liệu trùng tiêu đề thêm `(2)`). Nút Xuất kèm tệp (.zip) đã bỏ 2026-12-11
    (Owner); từ 2026-12-14 (Owner) cột Ảnh, Âm thanh, Video của tệp xuất để trống
    để tệp nhập lại được mà không cần .zip; câu nhập lại không có media. Lời thoại ngữ liệu, ảnh lựa chọn vẫn
    soạn bằng form.
  * Cột Excel (ADR-0036 Amendment 1.16, D13.1): file mẫu và Xuất Excel luôn đủ
    cột, không theo danh mục. Dòng tiêu đề gồm toàn tên cột của LF (tiếng Việt
    hoặc Anh, không phân biệt hoa thường, bỏ phần "(…)") thì đọc theo tên, nên
    file thiếu cột vẫn nhập được; tiêu đề khác thì đọc theo vị trí. Để trống
    Cách tính điểm thì Đúng hết.
  * Tab Thống kê trong Kết quả & Chấm bài: theo một đề, gộp mọi phiên bản và
    ghi danh; chỉ tính bài đã nộp mà người xem được thấy (cùng phạm vi danh sách
    bài làm). Từ ADR-0036 Amendment 1.14 (D9.7) mỗi học viên tính một lần, bằng
    **điểm chính thức** (lượt cao nhất đã chấm xong, bằng điểm thì lượt nộp trước);
    học viên chưa có lượt chấm xong chỉ vào số "chờ chấm". Tổng quan (số học viên
    đã nộp kèm tổng số lượt, điểm trung bình, thấp nhất – cao nhất, tỉ lệ đạt) và
    từng câu nguồn trong các lượt chính thức: tỉ lệ làm đúng (câu tự chấm) hoặc điểm trung bình
    của bài đã chấm (tự luận, nói); Dễ từ 85%, Khó từ 30% trở xuống. Chỉ đọc.
    Câu Chia đều (ADR-0036 D9) tính tỉ lệ theo phần điểm đạt được
    (điểm ÷ điểm tối đa), không theo số bài đúng hết.
* Tiêu chí chấm (rubric) theo [ADR-0026](../adr/ADR-0026-Assessment-Rubric.md)
  (Owner duyệt 2026-11-06): bộ tiêu chí dùng lại gắn vào câu tự luận / nói,
  chụp vào phiên bản đề khi xuất bản, giáo viên chấm từng tiêu chí, điểm quy đổi
  về điểm của câu; học viên thấy điểm từng tiêu chí. Amendment 1.1 (Owner duyệt
  2026-12-06): bộ tiêu chí gắn được một Danh mục (`category_id` NULL = dùng
  chung), chỉ để sắp xếp và lọc; không vào `rubric_snapshot`, không giới hạn câu
  nào dùng bộ.
* Phân công chấm và nộp tệp cho câu tự luận theo
  [ADR-0027](../adr/ADR-0027-Assessment-Grader-Assignment-And-Essay-Files.md)
  (Owner duyệt 2026-11-07): xem Grading Architecture và Media Integration.
* Ghép tự động khi soạn theo ADR-0025 Amendment 1.2 (D6a, Owner duyệt
  2026-11-07): nút "Ghép tự động" cạnh "Thêm câu hỏi" trên trang đề. Người soạn
  chọn danh mục (mặc định tính cả danh mục con) và số câu theo kỹ năng × độ khó;
  `AssessmentQuizDraftService::autoPick` bốc ngẫu nhiên từng ô trong đúng tập
  câu của "Thêm câu hỏi" (câu lẻ `published`, trong phạm vi người soạn, chưa có
  trong đề), trả bản xem trước (`questions.auto-preview`, không lưu gì) và nói ô
  nào thiếu. Xác nhận đi qua `questions.add`, thêm theo thứ tự bản xem trước
  với điểm mặc định. Tối đa 200 câu một lần. Không có bảng mới.
  Từ ADR-0036 Amendment 1.16 (D13.1) mọi đề dùng một bảng kỹ năng × độ khó có
  thêm hàng "Chưa ghi kỹ năng" và cột "Chưa ghi độ khó" cho câu để trống trường
  đó (`AssessmentQuizDraftService::AUTO_AXES`, `autoCells()`). Phần có chỉ tiêu
  dạng câu chỉ bốc câu dạng đó (D11.2), popup ghi rõ; đổi phần thì xoá bản xem
  trước.
* **Tạo câu mới** (ADR-0036 Amendment 1.11, D12.5): nút trên trang đề và trong popup
  "Thêm câu hỏi" mở form câu hỏi (`questions.create?quiz_id=…&section_id=…`) có ô
  chọn phần thay cho ô trạng thái; danh mục mặc định là danh mục của đề. Lưu thì câu
  luôn **Sẵn sàng** rồi được thêm vào phần đã chọn như `questions.add`; thêm lỗi thì
  câu vừa tạo bị xoá. Chỉ đề đơn người dùng sửa được. Ô Điểm điền sẵn điểm chỉ tiêu
  của phần (hoặc 1) và đổi theo khi chọn phần khác; câu vào đề bằng đúng điểm trong
  form (`addQuestions(..., ownPoints: true)`), còn câu có sẵn thêm bằng "Thêm câu
  hỏi" hay "Ghép tự động" vẫn lấy điểm chỉ tiêu (rà UI 2026-12-03); hai popup đó ghi
  "n điểm (chỉ tiêu)" ở từng câu khi phần đang chọn có `quota_points`
  (`AssessmentQuizBuilderController::quotaPoints()`, popup Thêm câu hỏi đổi theo phần
  chọn), và Ghép tự động xoá danh sách đã bốc khi đổi bảng, danh mục hay danh mục
  con (`clearPick()`). Nút trong popup
  Thêm câu hỏi theo phần đang chọn ở popup (`x-bind:data-url`). Hộp Sửa điểm câu
  (`quizzes.questions.edit`) có nút "Sửa câu hỏi" mở `questions.edit` khi câu thuộc
  phạm vi người dùng (`AssessmentQuestionService::scoped`); lưu thì trang đề tải lại
  vùng câu hỏi, điểm riêng trong đề không đổi. Lỗi của hộp gọi ô là Điểm / Phần.
* **Xem thử** (D12.4): nút trên trang đề đơn mở tab mới `quizzes/{id}/preview`, trang
  làm bài của học viên dựng từ bản nháp như lúc xuất bản sẽ chụp
  (`AssessmentQuizPublishService::draftSnapshot()`, không kiểm điều kiện xuất bản,
  không ghi gì): không đồng hồ, không lưu, không lượt làm, không số lần nghe, không
  "chỉ ghi âm một lần", không ghi rời trang, không nộp; ô **Hiện đáp án** hiện đáp
  án đúng và giải thích dưới từng câu. Giáo viên xem thử **đề chung** thì dựng từ
  phiên bản đang xuất bản (đáp án đã sửa nếu có), không từ bản nháp của admin;
  dòng ghi chú đầu trang đổi thành "Xem thử bản đã xuất bản…" (sửa 2026-12-02,
  Owner chốt).
* Popup "Thêm câu hỏi" mở với 500 câu lẻ và 300 ngữ liệu mới nhất. Khi danh
  sách bị cắt, popup ghi rõ và ô lọc (từ 2 ký tự) hỏi thêm máy chủ
  (`questions.pick?q=`, khớp đề bài / tên ngữ liệu / danh mục, tối đa 100 dòng
  mỗi loại, cùng phạm vi người soạn), dòng tìm được nối vào danh sách, giữ các
  ô đã chọn (2026-11-22). Ngữ liệu không còn câu con `published` nào chưa có
  trong đề bị loại trước khi cắt, nên không chiếm chỗ của ngữ liệu khác; thêm
  ngữ liệu chỉ nhận ngữ liệu `published`, kể cả yêu cầu không đi qua popup
  (2026-11-27).
* Ngữ liệu (rà Kiểm tra 2026-12-05): ngữ liệu mới mặc định Sẵn sàng như câu hỏi;
  câu con mới mở form với Danh mục, Kỹ năng, Độ khó của ngữ liệu (sửa được,
  câu đã có giữ giá trị riêng); danh sách chỉ ghi Kỹ năng · Độ khó · số tệp đã
  có dưới tiêu đề, không ghi "Không chọn".
  Trang chi tiết: khung "Câu hỏi của ngữ liệu" cách khung thông tin 16px, cùng
  kiểu đầu khung; ⓘ ghi thứ tự là thứ tự khi thêm vào đề (đề đã có giữ thứ tự
  riêng); cảnh báo số câu con chưa `published` (không vào đề) hoặc "chưa có câu
  nào Sẵn sàng" (ngữ liệu bị loại khỏi popup thêm câu của đề); Kỹ năng, Độ khó
  chưa đặt ghi "Chưa đặt" màu xám; ↑ ↓ gửi bằng fetch (`moveQuestion` trả JSON
  khi được hỏi JSON) rồi tải lại vùng bảng, trang không tải lại.
* Dòng "Bản nháp có thay đổi chưa xuất bản" trên trang đề cũng hiện khi một câu,
  ngữ liệu hoặc tiêu chí chấm đã có trong đề được sửa ở ngân hàng sau lần xuất
  bản hiện hành (`AssessmentQuizDraftService::bankChangedSince`): phiên bản giữ
  snapshot nên bản sửa chỉ tới học viên khi xuất bản lại (2026-11-22). Không
  tính là thay đổi (2026-11-27): lưu cài đặt mà không đổi gì phiên bản chụp (tên,
  mô tả, loại, thời gian, số lượt, điểm đạt, cách hiện kết quả; danh mục không
  chụp), đổi thứ tự câu con trong ngữ liệu (đề giữ thứ tự riêng), lưu trữ hay
  khôi phục tiêu chí chấm (tiêu chí chụp như nhau ở mọi trạng thái; chỉ khi nội
  dung tiêu chí khác bản đã chụp mới tính).

Không có (làm sau hoặc bỏ): đề mà mỗi lượt làm một bộ câu khác, gói đề, thanh
toán / bán đề, chia sẻ giữa giáo viên, xếp lớp theo kết quả, mọi tính năng AI.
(Xếp loại có từ ADR-0036 Amendment 1.22, mục "Xếp loại" ở Grading Architecture.)

Đã có sau giai đoạn 1 (các mục riêng bên dưới): giao theo lớp qua Lượt giao
(ADR-0036 D4), gắn đề vào khoá học qua hoạt động Quiz (ADR-0032), Bài thi tổ hợp
kiểu HSA (ADR-0036 D5).

---

# Architecture Flow

```text
Danh mục
↓
Câu hỏi / Ngữ liệu (nguồn soạn thảo, sửa được)
↓ chọn tay
Bản nháp đề (phần, câu, điểm, cài đặt)
↓ Xuất bản
Phiên bản đề (bất biến, snapshot)
↓
Lượt giao (lớp / học viên chọn tay, giờ mở, hạn) → Ghi danh `assigned`
Ghi danh (tự đăng ký / được cấp trước đợt 4 / được giao) ── nguồn quyền
↓
Lần làm bài (khoá phiên bản) → Câu trả lời → Chấm
↓
Bằng chứng đánh giá (điểm, đạt / không đạt, nhận xét)
```

---

# Assessment Evaluation Principle

Assessment chỉ sinh:

```text
Attempt
Answer
Score
Pass / Fail
Grading
Feedback
```

Assessment không sở hữu:

```text
Course Progress
Course Completion
Certificate Eligibility
Promotion
Learning State
Payment
```

Domain khác đọc bằng chứng đánh giá và tự quyết định. Assessment không cập nhật
trực tiếp business state của Domain khác.

---

# Authoring And Snapshot Model

Nguồn soạn thảo:

```text
Category
Passage ── Questions
Question ── Content / Options / Media
```

Câu hỏi và ngữ liệu có lifecycle `draft` → `published` → `archived`; sửa được ở
mọi trạng thái trừ khi đã lưu trữ. Chỉ nguồn `published` được thêm vào đề.

Nội dung câu hỏi (đề bài, giải thích, đáp án, lựa chọn) luôn ghi và đọc theo
locale mặc định `vi` (`AssessmentQuestionService::CONTENT_LOCALE`, ADR-0025 D5),
không theo ngôn ngữ giao diện người dùng chọn trên header: danh sách, Xuất
Excel, trang đề và snapshot khi xuất bản đều dùng cùng một bản nội dung
(2026-11-26).

Đề có bản nháp sửa được. Khi xuất bản:

```text
Bản nháp đề + câu hỏi / ngữ liệu hiện tại
↓ snapshot
Quiz Version + Quiz Version Questions
```

Phiên bản đóng băng: chính sách (thời gian, số lượt, điểm đạt, cách hiện kết
quả), phần, thứ tự, điểm, nội dung câu, ngữ liệu, Media reference, lựa chọn và
đáp án đúng. Phiên bản không bao giờ thay đổi. Sửa câu hỏi hay bản nháp sau đó
chỉ có hiệu lực khi xuất bản lại.

Xuất bản bị chặn khi đề chưa có câu, câu hay ngữ liệu chưa `published`, câu
của một ngữ liệu không liền nhau trong một phần, câu chọn đáp án thiếu đáp án
đúng hợp lệ, một ảnh / âm thanh của câu hay ngữ liệu chưa `ready` (đang kiểm
virus, lỗi hoặc đã xoá: trang làm bài chỉ gắn tệp `ready`), hoặc đề có điểm đạt
mà tổng điểm bằng 0 (2026-11-27).

Nút Xuất bản / Xuất bản lại của đề thường và bài thi tổ hợp dùng hộp xác nhận
chung (`data-lf-confirm`): tiêu đề nêu số phiên bản sẽ tạo (`max(version_no) +
1`), nội dung nêu số câu và tổng điểm (tổ hợp: số chặng) và rằng phiên bản không
sửa, không xoá được; xuất bản lại còn nói học viên tự đăng ký bắt đầu làm từ lúc
đó dùng bản mới, còn bài đang làm, lượt giao và khoá học giữ bản đã chốt
(2026-12-03).

Nguồn soạn thảo đã vào một phiên bản chỉ được lưu trữ, không xoá cứng.

---

# Quiz Structure

```text
Quiz (bản nháp)
↓
Sections
↓
Quiz Questions (câu lẻ hoặc câu con của ngữ liệu, liền nhau)
```

Đề và bài tập là cùng một thực thể. Từ đợt 3 (ADR-0036 D3, 2026-11-27)
`assessment_type` là **chế độ** có cài đặt đi kèm; chọn chế độ trong form điền
sẵn cài đặt (`AssessmentQuizService::MODE_DEFAULTS`), người soạn sửa được:

| Chế độ | Thời gian | Số lượt | Hiện kết quả | Số lần nghe | Khoá |
|---|---|---|---|---|---|
| Bài tập (`exercise`) | Không giới hạn | 3 | Khi chấm xong cả bài: chỉ điểm (rà UI 2026-12-03) | Không giới hạn | |
| Đề thi (`exam`) | 60 phút | 1 | Khi chấm xong cả bài | 2 | Bắt buộc có thời gian (lưu và xuất bản) |
| Luyện tập (`practice`) | Không giới hạn | Không giới hạn | Ngay, không hiện điểm | Không giới hạn | Không tính vào Kết quả học tập; không chọn được làm Quiz của khoá học |

* `max_attempts` để trống là không giới hạn lượt (mọi chế độ).
* **Hiện kết quả** (`show_result_mode`): "Ngay khi nộp: điểm và đáp án"
  (`immediately`) hiện đáp án ngay, điểm từng câu có khi câu đó được chấm (tổng
  điểm tạm tính đến khi chấm xong); "Khi chấm xong cả bài: điểm và đáp án"
  (`after_grading`) hiện điểm, đáp án, nhận xét khi lượt làm ở trạng thái
  `graded`; "Khi chấm xong cả bài: chỉ điểm" (`score_only`) hiện điểm và nhận
  xét, không hiện đáp án; "Không cho học viên xem" (`hidden`) vẫn chấm, chỉ giáo
  viên xem. Đề chỉ có câu tự chấm được chấm ngay khi nộp. Nhãn có tooltip giải
  thích cả bốn tuỳ chọn, kèm lưu ý nhiều lượt (trừ Luyện tập) và giữ đáp án đến
  giờ đóng (D4.8) khi là Đề thi (rà Kiểm tra 2026-12-09).
* Bố cục form đề (rà Kiểm tra 2026-12-09): Tên đề (hai cột) và Danh mục; Giới
  thiệu; Loại, Hiện kết quả, Điểm đạt; Thời gian, Số lượt làm, Số lần nghe; các
  nút bật tắt. Ghi chú Luyện tập (nút Kiểm tra luôn hiện đáp án) mở đầu tooltip
  Hiện kết quả thay cho dòng dưới ô. Form sửa đề đã xuất bản nhắc "Thay đổi chỉ
  áp dụng cho học viên sau khi xuất bản lại" trong khung nền nhẹ (`ui-note-card`)
  đầu nội dung popup, như mô tả của Bài thi tổ hợp khi tạo.
* Tooltip form đề đồng bộ (rà Kiểm tra 2026-12-09): ô chọn (Loại, Hiện kết quả,
  Cách tính tổng; ở form chặng là Cách chọn đề, Cách tính điểm) liệt kê mọi lựa chọn,
  tên in đậm; ô số nêu giới hạn, nghĩa của ô trống và tác động (Thời gian: hết giờ
  bài tự nộp, Đề thi bắt buộc có; Số lượt làm: điểm chính thức là lượt cao nhất; Số
  lần nghe: có giới hạn thì không tua; Điểm đạt: để trống là không xét đạt). Mỗi ý
  một đoạn, cách nhau 6px.
* Tooltip form câu hỏi theo cùng quy tắc (rà Kiểm tra 2026-12-09): Dạng câu liệt kê
  cả chín dạng kèm ví dụ; Trạng thái nêu Nháp, Sẵn sàng, Đã lưu trữ; Cách tính điểm
  có ⓘ ở nhãn, nêu các cách dạng câu đang chọn cho (theo thứ tự nút chọn, kèm ví
  dụ) thay cho tooltip riêng trên từng nút; Kiểu đáp án tách Chữ / Số. Thời gian ghi
  âm, Thời gian chuẩn bị nêu giới hạn và nghĩa của ô trống; Giới hạn độ dài và Các
  cặp tách ý thành đoạn; tooltip thanh định dạng in đậm tên công cụ.
* Form ngữ liệu theo cùng quy tắc (rà Kiểm tra 2026-12-09): mô tả ngữ liệu nằm trong
  khung nền nhẹ đầu nội dung popup thay cho dòng dưới tiêu đề; tooltip Trạng thái nêu
  Nháp (đề có ngữ liệu Nháp không xuất bản được), Sẵn sàng, Đã lưu trữ (không thêm
  câu hỏi mới); tooltip Lời thoại tách hai ý.
* Form tiêu chí chấm theo cùng quy tắc (rà Kiểm tra 2026-12-09): "Đang dùng ở n câu
  hỏi…" nằm trong khung nền nhẹ đầu nội dung popup thay cho dòng cảnh báo dưới tiêu
  đề; Trạng thái có tooltip nêu Đang dùng, Đã lưu trữ (không gắn vào câu mới, câu đã
  gắn vẫn giữ); tooltip Danh mục và Tiêu chí tách hai ý.
* Form giao bài theo cùng quy tắc (rà Kiểm tra 2026-12-09): ghi chú phiên bản đề (giao
  mới) hoặc phần đổi được (sửa) nằm trong khung nền nhẹ đầu nội dung popup; Giao cho có
  tooltip nêu Một lớp (ai trong lớp nhận bài, lặp lại hằng tuần được) và Chọn học viên;
  ô hạn sau giờ mở của lịch lặp có tooltip cho mọi loại đề (Đề thi nói giờ đóng); tooltip
  Hạn nộp, Giờ đóng tách hai ý; Ngày kết thúc nói rõ tối đa một năm sau ngày bắt đầu.
* Các popup nhỏ theo cùng quy tắc (rà Kiểm tra 2026-12-09): Danh mục đưa "Đang dùng: …"
  vào khung nền nhẹ và tooltip Trạng thái nêu Đang dùng, Đã lưu trữ; Phân công chấm nêu
  cả Thêm vào và Thay thế; Ca phỏng vấn tách 1 chỗ / Nhiều chỗ thành mục, tooltip Đến
  giờ và Link phòng họp tách hai ý; tooltip Nguồn (chọn câu vào đề) và Chỉ tiêu (sửa
  phần) tách hai ý.
* Popup Sửa đáp án ở trang Kết quả (rà Kiểm tra 2026-12-09): tooltip Cách sửa nêu mọi
  cách sửa được của câu (Đổi đáp án đúng, Cho điểm tất cả), tên in đậm, luôn hiện.
* Trang Thống kê (rà Kiểm tra 2026-12-09): chú thích dài dưới tiêu đề mỗi phần chuyển
  vào tooltip cạnh tiêu đề. Câu hỏi: Dễ, Vừa, Khó (tên in đậm), số bài tối thiểu để xếp
  mức, cách tính câu tự luận và nói. Từng chặng: điểm tính vào tổng, Bỏ chặng, Số bài
  liệt, đề của chặng tự chọn. Phân bố điểm giữ một câu. Dòng "tính trên n học viên đã
  chấm xong" vẫn hiện dưới tiêu đề vì là số liệu, không phải giải thích.
* Trang chấm bài (rà Kiểm tra 2026-12-09): chú giải màu (Xanh, Đỏ) thành tooltip cạnh
  tiêu đề Bài làm; nhóm "Chấm theo «bộ tiêu chí»" có tooltip cách tính điểm câu từ tổng
  điểm tiêu chí; khi sửa điểm câu chấm tự động, lời dặn thành tooltip cạnh ô Điểm.
* Trang Giao bài (rà Kiểm tra 2026-12-09): giải thích phần Lặp lại hằng tuần thành
  tooltip cạnh tiêu đề; popup Thêm học viên, Cộng giờ, Cho làm lại đưa lời dặn vào khung
  nền nhẹ đầu nội dung popup thay cho dòng dưới tiêu đề; tooltip Hạn làm lại tách hai ý.
* Trang Đăng ký (tab Học viên của Giao bài, rà Kiểm tra 2026-12-09): tiêu đề cột Nguồn
  có tooltip nêu Tự đăng ký, Được giao (ghi danh cũ, không tạo mới), Lượt giao; cột
  Trạng thái nêu Đang hiệu lực, Hết lượt, Đã hủy (không bắt đầu lượt mới, bài đã nộp
  vẫn giữ). Tên in đậm như tooltip liệt kê lựa chọn ở các form.
* Thi Nói hẹn giờ (rà Kiểm tra 2026-12-09): tab Ca hỏi thi của bài thi tổ hợp đưa giải
  thích ca vào tooltip cạnh tiêu đề (tách hai ý: ca cho chặng nào; thí sinh đặt chậm
  nhất 2 giờ trước giờ ca), cột Trạng thái có tooltip Đang mở, Đã huỷ; popup Thêm/Sửa
  ca đưa lời dặn vào khung nền nhẹ; trang Lịch hỏi thi có tooltip cột Trạng thái (Chờ
  hỏi, Đang hỏi, Hoàn tất, Vắng), mỗi trạng thái gọi đúng tên nút (Bắt đầu hỏi, Hoàn
  tất) và Vắng chỉ chỗ mở lại (nút Hẹn lại ở kết quả bài thi); trang hỏi thi có tooltip
  cách tính điểm câu từ tiêu chí như trang chấm bài, lời báo chưa đến giờ ghi cả ngày ca.
* Tab Thông tin của đề (rà Kiểm tra 2026-12-09) xếp ba cột, hai hàng đầu chung cho
  đề thường và Bài thi tổ hợp: Loại, Danh mục, Thời gian; Số lượt làm, Hiện kết
  quả, Điểm đạt. Đề thường thêm Trộn thứ tự, Số lần nghe (khi đề có âm thanh), Chỉ
  ghi âm một lần (khi có câu Nói); Bài thi tổ hợp thêm Cách tính tổng, Làm tròn
  tổng (tách hai mục như form). Giới thiệu nằm cả hàng ở cuối.
* Form đề (rà UI 2026-12-03, 2026-12-07) không có tiêu đề nhóm, chỉ nhãn từng
  mục; mô tả dưới Loại chỉ nói điều không đổi được: Bài tập nộp sau hạn vẫn được (ghi nộp
  muộn), Đề thi bắt buộc có giờ, đóng đúng giờ, mở đăng ký được; cả hai tính vào
  Kết quả học tập. Không nhắc cài đặt mặc định vì người soạn sửa được.
* Bài tập mặc định "Khi chấm xong cả bài: chỉ điểm" (rà UI 2026-12-03): điểm chính thức
  là lượt cao nhất, nên đáp án hiện ngay khi nộp mà còn lượt làm thì lượt sau
  chép được. Tooltip của Hiện kết quả nêu lưu ý này (trừ Luyện tập); từ rà Kiểm
  tra 2026-12-09 không còn dòng cảnh báo đỏ dưới ô chọn. Chỉ đổi giá
  trị điền sẵn của form; đề đã có giữ cài đặt của nó.
* **Giờ công bố đáp án** (ADR-0036 Amendment 1.7, D4.8): Đề thi được giao qua
  Lượt giao có Giờ đóng (gồm Bài thi tổ hợp và lượt làm con) giữ đáp án, giải
  thích, lời thoại, điểm từng câu và nhận xét tới Giờ đóng + thời lượng làm bài
  + ân hạn (`AssessmentLearnerService::answersReleaseAt()`); trước đó học viên
  chỉ thấy tổng điểm và Đạt / Chưa đạt theo cách hiện kết quả, trang kết quả ghi
  "Đáp án và nhận xét hiện từ …". Tính từ lượt giao mỗi lần đọc: sửa Giờ đóng
  thì đổi theo. Còn bài đang làm được Cộng giờ quá mốc đó thì đáp án chờ tới hạn
  muộn nhất của các bài đang làm + ân hạn (sửa 2026-12-02). Không áp dụng cho Bài tập, Luyện tập, Đề thi tự đăng ký, Quiz
  trong khoá học và lượt giao cũ không có Giờ đóng. Bài thi tổ hợp đang giữ đáp án
  vẫn hiện điểm từng chặng cạnh tổng điểm: điểm chặng không lộ đáp án hay điểm từng
  câu (Amendment 1.17, D4.8 mục 9).
* Luyện tập có nút **Kiểm tra** ở từng câu tự chấm: lưu câu trả lời đang có,
  chấm ngay như lúc nộp và khoá câu (`answers.checked_at`); nộp bài giữ điểm
  đã kiểm tra. Câu Nói không có nút này. Câu Tự luận có nút Kiểm tra (ADR-0036
  Amendment 1.26, 2026-12-14): lưu và khoá bài viết cùng tệp đính kèm, không chấm
  (câu Chờ chấm, nộp bài vẫn chờ giáo viên), hiện Đáp án mẫu (`reference_answer`).
  Trang kết quả Luyện tập cũng hiện Đáp án mẫu; Bài tập, Đề thi thì không.
  `chk_asm_ans_checked` cho câu gõ chữ đã kiểm tra được Chờ chấm hoặc Đã chấm
  (migration `2026_12_14_000100_allow_checked_text_answers_pending`), và cho câu
  Điền chỗ trống đã kiểm tra được giáo viên sửa điểm (migration
  `2026_12_22_000100_widen_assessment_checked_and_keep_order_checks`). Kiểm tra luôn hiện đúng/sai, đáp
  án, giải thích (`partials/checked`), không theo `show_result_mode`; form đề ở
  Luyện tập ghi chú dưới Hiện kết quả rằng mục này chỉ áp dụng cho trang kết quả
  sau khi nộp (rà UI 2026-12-03). Mô tả Loại không còn hứa "làm lại không giới
  hạn": `max_attempts` vẫn áp dụng cho Luyện tập. Đổi Loại khỏi Đề thi thì lỗi
  thiếu Thời gian trên form được xoá. Lỗi server của form Đề, Phần, Câu hỏi, Ngữ
  liệu gọi ô bằng nhãn trên form (tham số attributes của `validate()`), ví dụ
  "Thời gian làm bài (phút) không được lớn hơn 1440.", không còn tên khoá tiếng
  Anh hay "Tên buổi học" của bảng tên chung.
* Luyện tập **không hiện điểm** cho học viên (ADR-0036 Amendment 1.25, 2026-12-14):
  `AssessmentLearnerService::visibility()` đặt `score = false` khi phiên bản đề là
  `practice`. Trang làm bài không ghi tổng điểm và điểm từng câu; Kiểm tra chỉ ghi
  đúng/sai; trang kết quả ẩn khối điểm (điểm, %, Đạt / Chưa đạt, Xếp loại) và điểm
  tiêu chí rubric, mỗi câu ghi Đúng / Chưa đúng / Đúng một phần / Chờ chấm / Đã
  chấm; thẻ đề và lượt ở Bài kiểm tra của tôi không ghi điểm. Lượt vẫn được chấm,
  người soạn và giáo viên vẫn thấy điểm. Theo phiên bản: lượt trên phiên bản cũ
  trước khi đổi sang Luyện tập giữ chế độ cũ.
* **Số lần nghe** (`listen_limit`, 1–10) áp cho mọi audio đề bài của câu và
  ngữ liệu, chụp vào phiên bản; server đếm từng lần phát
  (`core_assessment_attempt_media_plays`, khoá dòng lượt làm), trang làm bài
  chặn tua khi có giới hạn.
* **Lời thoại** (`transcript`) của câu hoặc ngữ liệu có audio: chỉ chụp khi có
  audio, học viên thấy cùng lúc với đáp án. Từ rà UI 2026-12-03 form không gửi
  lời thoại khi không có Tệp nghe, và server bỏ lời thoại của câu / ngữ liệu
  không còn audio (`AssessmentQuestionController::keepsAudio`).
* **Giới hạn độ dài tự luận** (từ hoặc ký tự, tối thiểu / tối đa,
  `AnswerLength`): trang làm bài đếm khi gõ, trang chấm hiện số đếm và tô màu khi
  lệch; chỉ cảnh báo, không chặn nộp. Form (rà UI 2026-12-03) chỉ hiện Tối
  thiểu / Tối đa khi đã chọn đơn vị, nhãn kèm đơn vị; chọn đơn vị mà để trống cả
  hai thì báo lỗi thay vì lưu thành không giới hạn. Giới hạn không vượt sức chứa
  ô trả lời (20.000 ký tự): tối đa 5.000 từ hoặc 20.000 ký tự
  (`AnswerLength::CEILINGS`, rà Kiểm tra 2026-12-05). Khối Tùy chọn thêm (chỉ hiện
  với Tự luận, Nói) mở sẵn vì chứa cài đặt chính của hai dạng. **Ghi âm tối đa** (10–1800 giây) cho câu
  Nói: hết giờ trang làm bài tự dừng và lưu. Khi ghi âm có thanh mức âm; 5 giây đầu
  gần như không có tiếng thì báo "Không nghe thấy tiếng, kiểm tra micro" (rà Kiểm
  tra 2026-12-05, chỉ trên trang làm bài).
* **Trộn thứ tự** (ADR-0036 Amendment 1.2, D10.6, đợt 3A): hai cài đặt của đề,
  `shuffle_questions` và `shuffle_options`, chụp vào phiên bản; Đề thi điền sẵn
  bật cả hai, Bài tập và Luyện tập tắt; Bài thi tổ hợp không có (đề thành phần
  dùng cài đặt của phiên bản đã chốt). Lúc tạo lượt làm, `AssessmentPaperOrder`
  chốt thứ tự vào `attempts.paper_order`: câu đổi chỗ trong phần của nó, nhóm câu
  cùng ngữ liệu đi liền và giữ thứ tự; lựa chọn của Trắc nghiệm một / nhiều đáp
  án đổi chỗ, nhãn gán lại theo vị trí; danh sách của từng ô chọn trong Điền
  chỗ trống cũng đổi chỗ, mỗi ô riêng (`options.<câu>.<số ô>`, rà UI
  2026-12-03). Câu đặt **Giữ nguyên thứ tự lựa chọn**
  (`questions.keep_option_order`, chụp vào `question_snapshot`) không bị trộn; ô này
  có ở câu trắc nghiệm và câu Điền chỗ trống có ô chọn.
  Trang làm bài, trang kết quả và trang chấm đọc cùng thứ tự
  (`AssessmentAttemptService::paperQuestions()`), số câu theo thứ tự đó; xem
  trước, Thống kê theo thứ tự phiên bản. Chấm dùng `key` nên không đổi. Đề và
  lượt làm có trước đợt 3A không trộn.
* **Rời trang khi thi** (D10.7, chỉ Đề thi, kể cả lượt làm con của Bài thi tổ hợp
  và Quiz của khoá học): trang làm bài báo server khi bị ẩn hoặc mất tiêu điểm
  sang cửa sổ khác (không tính khung nhúng, ô chọn tệp, nộp bài, về trang bài thi
  tổ hợp) và khi hiện lại; mở lại trang cũng kết thúc lần rời đang mở. Server ghi
  giờ vào `core_assessment_attempt_leaves`, bỏ lần dưới 2 giây, một lần mở mỗi
  lượt làm, tối đa 100; lượt làm kết thúc thì lần đang mở kết thúc theo. Học viên
  thấy hộp nhắc lần thứ mấy; giáo viên thấy số lần, tổng thời gian và từng lần ở
  trang chấm (trang bài thi tổ hợp cộng các chặng). Không tự nộp, không chặn.
  Trình duyệt tự động không ẩn tab thật: lần thử trên trình duyệt 2026-11-27 giả
  lập sự kiện ẩn / hiện.
* **Chỉ ghi âm một lần** (ADR-0036 Amendment 1.3, D10.8, đợt 3B): cài đặt của đề
  `record_once`, chụp vào phiên bản; Đề thi điền sẵn bật, Bài tập và Luyện tập
  tắt; ô luôn hiện ở form đề đơn (Amendment 1.16); Bài thi tổ hợp không có. Khi bật, câu Nói không có Ghi lại, không chọn tệp;
  `saveRecording()` từ chối bản thứ hai dưới khoá lượt làm (gửi lại đúng tệp cũ
  thì bỏ qua) và tệp vừa tải lên bị xoá. Lưu hỏng thì trang giữ bản ghi và cho
  "Gửi lại bản ghi".
* **Thời gian chuẩn bị** (D10.9): `questions.prepare_seconds` (5–600, chỉ câu
  Nói), chụp vào `question_snapshot`. Câu có thời gian chuẩn bị hiện "Bắt đầu":
  trang xin quyền micro, server ghi `answers.prepare_started_at` một lần
  (`startPreparing()`), trang đếm ngược phần còn lại theo giờ server rồi tự ghi
  âm; "Nói ngay" ghi sớm. Tải lại trang thì đếm tiếp, hết rồi thì hiện Ghi âm.
  Dòng câu trả lời chưa có tệp vẫn là câu bỏ trống. Lần thử trên trình duyệt
  2026-11-28 dùng micro giả lập (luồng âm thanh tạo bằng Web Audio).

Công thức của lựa chọn (Owner 2026-12-05): nút ∑ cuối mỗi ô lựa chọn Trắc nghiệm
(`data-markup-tool="formula"`, sau nút Ảnh, hiện cả khi lựa chọn có ảnh). Nút
Ảnh của lựa chọn mở popup "Ảnh của lựa chọn …" (`x-ref="choiceImage"`, cùng kiểu
`ui-markup-popup--image`) với Tải lên (bấm ô tệp ẩn của dòng) | Thư viện
(`pickOptionLibrary`) đặt con trỏ vào công thức đầu của lựa chọn rồi dùng công cụ Công thức của
thanh định dạng; lựa chọn có `\(` hiện dòng vẽ công thức bằng KaTeX dưới ô
(`.lf-math`, `drawMath` của assessment-markup.js). Không có ô tích bật / tắt.

Đề / Bài tập (rà Kiểm tra 2026-12-06): danh sách nhường chỗ cho cột Tên đề (các
cột khác hẹp lại, tên xuống tối đa 2 dòng, `ui-asm-table--quizzes`; rà lại
2026-12-07: ô cách lề 12px, dòng mô tả dưới tên chỉ xuống dòng sau dấu "·"); ↑ ↓ của phần
và câu trong tab Câu hỏi gửi bằng fetch (`moveSection`, `moveItem` trả JSON khi
được hỏi JSON) rồi tải lại các vùng của trang, không tải lại trang.

Tiêu chí chấm (rà Kiểm tra 2026-12-05): bộ người dùng được dùng nhưng không sửa
(giáo viên với bộ được chia sẻ, ADR-0041 D9) có nút Xem, `GET …/rubrics/{id}` (ajax,
`rubrics.show`, phạm vi `usable()`), popup chỉ đọc; nút "Thêm tiêu chí" ghi số
đếm `n/20`. Danh sách có bộ lọc Kỹ năng (`skill_type`, Owner 2026-12-06).

Danh mục của tiêu chí chấm (ADR-0026 Amendment 1.1, triển khai 2026-12-06):
form có ô Danh mục (đường dẫn đầy đủ, mặc định "Dùng chung (không danh mục)",
chọn mới phải `active` cùng tenant, danh mục đang gắn đã lưu trữ vẫn giữ). Danh
sách lọc `category_id` đúng danh mục được chọn, không gồm danh mục con; đường dẫn
danh mục hiện dưới tên bộ và trên dòng thông tin của popup Xem. Ô chọn tiêu chí
trên form câu hỏi xếp theo nhóm: cùng danh mục với câu, dùng chung, còn lại;
trong nhóm theo tên (`AssessmentRubricService::options`, `title_order`); đổi
Danh mục của câu thì thứ tự đổi theo mà không mất lựa chọn. Danh mục đếm bộ tiêu
chí trong cột Đang dùng và chặn xoá khi còn bộ gắn
(`AssessmentCategoryService::USAGE_TABLES['rubrics']`).

Xem mẫu trên form câu hỏi (Owner 2026-12-05): liên kết "Xem mẫu" bên phải nhãn Dạng
câu mở popup của dạng câu đang chọn, gồm mô tả, cách nhập, ảnh form đã điền
(đánh số 4 bước), ảnh câu đó ở trang làm bài, dưới ảnh đó là Cách tính điểm
(các cách của dạng, dùng lại câu giải thích của form, và khi nào bắt buộc chọn)
cùng Tùy chọn và quy định của dạng (`sample_scoring_note_*`, `sample_options_*`),
và liên kết tải PDF 9 dạng (mỗi dạng hai trang: cách nhập; học viên thấy, cách
tính điểm, tùy chọn). Câu mẫu Đúng / Sai có 4 ý (hiện đủ ba cách tính điểm), Tự
luận bật Cho nộp tệp và giới hạn 30–100 từ, Nói ghi âm tối đa 60 giây. Điền đáp
án ngắn có hai mẫu, kiểu Chữ và kiểu Số (`*-short_answer_number.png`, câu "Số
pi" có sai số 0,01): popup mở theo Kiểu đáp án của form và có nút Chữ / Số để
xem mẫu kia mà không đổi form; PDF thêm một trang kiểu Số.
Ảnh ở `public/guides/question-types/` (`form-<dạng>.png`, `learner-<dạng>.png`),
PDF ở `public/guides/LF-Huong-dan-9-dang-cau-hoi.pdf` (bản lưu trong
`docs/guide`). Ảnh chụp từ 9 câu mẫu và đề nháp "Đề mẫu 9 dạng câu" (trang Xem
thử) trong dữ liệu demo; đổi giao diện form hoặc trang làm bài thì chụp lại và
dựng lại PDF bằng `storage/app/question-guide-build/` (`open.js`, `build.php`,
không đưa vào git).

**Chỉ tiêu phần** (ADR-0036 D11.4). Mẫu đề bị bỏ (Amendment 1.16, D13.2): "Tạo
đề" mở thẳng form đề, đề mới có một phần. Chỉ tiêu (`quota_*`: số câu, dạng câu,
điểm mỗi câu, cách tính điểm) đặt trong form phần; đề tạo từ mẫu trước đây giữ
phần và chỉ tiêu. Chỉ tiêu là gợi ý: câu thêm vào phần có chỉ tiêu điểm lấy điểm
của chỉ tiêu; trang đề hiện "Chỉ tiêu: n / m câu" và đánh dấu câu lệch dạng;
xuất bản lệch chỉ tiêu chỉ cảnh báo. Dạng câu, điểm mỗi câu, cách tính điểm cần
số câu (server báo lỗi nếu thiếu); form phần làm mờ ba ô đó kèm gợi ý "Nhập Số câu
trước" đến khi có số câu, ô mờ không gửi đi nên xoá số câu là bỏ chỉ tiêu (rà UI
2026-12-03). Đánh giá năng lực kiểu HSA dùng Bài thi tổ hợp (đợt 5).

**Nhân bản đề** (D11.4): nút "Nhân bản" ở danh sách đề và trang đề, chọn **Kèm
câu hỏi** (cùng câu trong ngân hàng) hoặc **Chỉ khung** (cài đặt, phần, chỉ
tiêu). Bản sao là bản nháp của người nhân bản, tên "Bản sao của …", chưa mở
đăng ký; không chép phiên bản, ghi danh, người chấm. Câu đã lưu trữ, thuộc ngữ
liệu đã lưu trữ, hay người nhân bản không còn với tới bị bỏ và được báo số câu.

**Form soạn luôn đủ lựa chọn** (ADR-0036 Amendment 1.16, D13.1, Owner 2026-12-02;
bỏ Bộ khung của D6 và Amendment 1.10). Form không đổi theo danh mục, không có
dòng "Bộ khung: …", không có tab Bộ khung:

* Danh sách Câu hỏi, Ngữ liệu, Đề hiện mọi bản ghi người dùng được xem và mọi
  bộ lọc; ô danh mục ở danh sách và form đưa mọi danh mục `active`.
* Form câu hỏi: đủ 9 dạng câu theo thứ tự đăng ký; đủ ba trường phân loại (Kỹ
  năng, Độ khó, Mức độ nhận thức), để trống thì thôi; Cách tính điểm (dạng câu có
  từ hai cách) bắt buộc, câu mới chưa chọn sẵn, lưu mà chưa chọn thì báo "Chọn cách
  tính điểm."; giải thích từng cách hiện ở tooltip khi rê chuột (rà UI 2026-12-03;
  máy chủ chỉ bắt buộc khi form gửi `scoring_asked`, Excel vẫn mặc định Đúng hết). Bố cục (rà UI Kit 2026-12-02): dòng đầu Dạng câu |
  Danh mục | Trạng thái | Điểm; dòng hai là trường phân loại và Cách tính điểm;
  hướng dẫn thanh công cụ nằm sau nút ⓘ, một nút Công thức (Owner 2026-12-03)
  luôn hiện; ảnh của đề bài chỉ thêm bằng nút Ảnh trên thanh công cụ (Owner
  2026-12-03): popup Ảnh tải lên hoặc chọn từ Thư viện rồi đặt ảnh ở đầu, giữa
  hay cuối nội dung; 5 ô ảnh nằm ẩn trong form; khi lưu, ảnh không còn dòng
  `[[image:n]]` trong nội dung thì không gửi (ảnh mới) hoặc bị gỡ (ảnh đã lưu);
  câu cũ có ảnh nằm dưới nội dung mở ra với dòng `[[image:n]]` ở cuối nên hiện
  như cũ. Mọi chỗ chọn tệp dùng một cặp **Tải lên | Thư viện** (Owner
  2026-12-03): Tệp nghe (và Video của ngữ liệu) là hai ô nhỏ 76px, popup Ảnh có hai
  ô cùng icon, ảnh của lựa chọn có hai icon trong mép phải ô chữ; ô đã có tệp chỉ
  còn một ô (xem / bỏ); các lựa chọn (rà UI 2026-12-03): tích
  ô bên trái (nút tròn với câu một đáp án) để đánh dấu đúng (chữ cái
  xanh lá, cả dòng nền xanh), mỗi lựa
  chọn là chữ, ảnh hoặc cả hai, nút ảnh nằm trong mép phải ô chữ và ảnh hiện
  ngay dưới chữ, ô chữ tự cao theo nội dung và không xuống dòng; ô "Đánh số" cạnh
  nhãn Các lựa chọn: A, B, C hoặc 1, 2, 3 theo từng câu (lưu ở
  `option_label`); ô tích "Không đảo thứ tự … của câu này" (`keep_option_order`)
  nằm dưới danh sách lựa chọn; rubric, giới hạn độ dài, ghi
  âm, chuẩn bị, đáp án mẫu, cho nộp tệp (câu chấm tay) gập trong **Tùy chọn
  thêm**, tự mở khi có giá trị; popup rộng 1240px.
* Form ngữ liệu luôn có Kỹ năng; ảnh thêm bằng nút Ảnh như form câu hỏi, tệp
  của ngữ liệu còn Tệp nghe và Video, cùng kiểu ô nhỏ một hàng (Owner
  2026-12-03). Form đề đơn luôn có Số lần nghe và Chỉ ghi âm một lần.
* Form ngữ liệu (rà UI 2026-12-03): hàng đầu Tiêu đề (rộng hai cột) và Trạng
  thái, kèm dòng "Đề có ngữ liệu Nháp không xuất bản được"; hàng sau Danh mục,
  Kỹ năng, Độ khó. Lời thoại chỉ gửi khi có Tệp nghe; server bỏ lời thoại của
  ngữ liệu không còn (hoặc chưa có) audio, kể cả khi yêu cầu vẫn gửi
  (`AssessmentPassageController::transcriptWithAudio`).
* Form Tiêu chí chấm (rà UI 2026-12-03): bộ đang gắn vào câu hỏi thì đầu form
  ghi "Đang dùng ở N câu hỏi…" (sửa áp dụng cho các câu đó; đề đã xuất bản giữ
  snapshot đến lần xuất bản sau). Ô điểm có đơn vị "điểm", mô tả tiêu chí một
  dòng tự cao theo nội dung; dòng Tổng điểm nằm cạnh nút Thêm tiêu chí, kèm cách
  quy đổi "Điểm câu = điểm đạt ÷ tổng × điểm của câu trong đề". Lỗi của một ô
  tiêu chí (thiếu tên / điểm, điểm 0, quá 2 chữ số thập phân…) mang tên ô
  (`items[1][max_points]`) nên form tô đúng ô đó và báo dưới mục Tiêu chí kèm
  số dòng, không ở chân popup.
* Form Danh mục chỉ có tên, danh mục cha, trạng thái, mô tả. Cột
  `categories.framework` không còn được đọc; vì CHECK của cột, danh mục gốc vẫn
  được ghi `general`, danh mục con `NULL` (bỏ cột ở một đợt schema sau).
* Form câu hỏi (rà UI 2026-12-03): dưới Trạng thái có dòng "Đề chỉ thêm được
  câu Sẵn sàng"; nhãn Điểm có ⓘ "Điểm mặc định khi thêm vào đề; sửa được trong
  từng đề". Câu mới mặc định Sẵn sàng (lưu dở thì chọn Nháp). Form sửa câu đang
  nằm trong bản nháp của đề ghi "Đang dùng trong N đề: bản nháp của đề đổi theo
  khi lưu; đề đã xuất bản giữ bản cũ đến khi xuất bản lại". Xem trước hiện cả câu
  khi con trỏ ở đề bài hay ở một lựa chọn / ý / cặp / mục: đề bài rồi các lựa
  chọn A, B…, ý a, b…, cặp "trái → phải", mục gây nhiễu, mục sắp xếp (ô trống ghi
  "(trống)"); con trỏ ở Lời thoại, Đáp án mẫu, Giải thích thì xem riêng ô đó. Lỗi
  của phần trả lời (lựa chọn, ý, ô trống, cặp, mục, đáp án chấp nhận) hiện ngay
  dưới dòng hướng dẫn của phần đó và con trỏ vào ô trả lời đầu tiên còn trống
  (không có thì ô đầu tiên): khung mang `data-ui-error-for` gọi các ô ấy bằng
  `data-ui-error-focus`, chỗ hiện lỗi là `data-ui-error-slot`
  (`admin-ui-kit-dialog-form.js`, dùng chung, chỉ có tác dụng ở form gắn hai
  thuộc tính này).
* Danh mục (rà UI 2026-12-03): mọi ô chọn danh mục (form và bộ lọc Câu hỏi,
  Ngữ liệu, Đề, Ghép tự động, Nhập Excel, Danh mục cha) hiện đường dẫn "Tiếng
  Hàn › TOPIK I", xếp theo cây (`AssessmentCategoryService::options` /
  `parentOptions`). Cùng một cha (hoặc cùng là gốc) không có hai danh mục trùng
  tên, không phân biệt hoa thường, khoảng trắng, dạng Unicode; chỉ kiểm khi tên
  hoặc cha đổi, nên cặp trùng có từ trước vẫn lưu được khi không đổi. Form sửa
  ghi "Đang dùng: N câu hỏi · N ngữ liệu · N đề · N danh mục con"; dưới Trạng
  thái có dòng giải thích Lưu trữ.
* Lõi làm bài, chấm, thống kê, phiên bản đề không đổi.

Dạng câu (ADR-0036 D8, đợt 2 xong 2026-11-27): `single_choice`,
`multiple_choice`, `true_false` (1–6 ý, mỗi ý Đúng / Sai; câu một ý để trống chữ
thì đề bài là ý cần nhận định), `short_answer` (kiểu chữ, hoặc kiểu số: gõ `0,5`
hay `0.5`, tối đa 12 chữ số phần nguyên và 6 chữ số thập phân, có sai số cho
phép), `fill_blank` (ô `[[1]]`, `[[2]]`… trong đề bài, nút "Chèn ô trống"; mỗi ô
là ô gõ hoặc ô chọn, trên form ghi "Học viên gõ" / "Học viên chọn"; tối đa 20 ô.
Form: mỗi đáp án chấp nhận một dòng như Đáp án ngắn; trong khung mỗi ô, nút "+"
ở cuối dòng (cạnh nút xoá, bấm được khi dòng đã có chữ; Enter cũng vậy) thêm
dòng mới ngay dưới, thay nút Thêm đáp án / Thêm lựa chọn dưới khung; ô "Học
viên chọn" mới không có lựa chọn nào đánh dấu sẵn (Nháp lưu được, Sẵn sàng thì
báo "đúng 1 lựa chọn đúng"); đổi sang dạng khác thì mỗi `[[n]]` trong đề bài
thành "……" (`\[[n]]` và trong công thức giữ nguyên), quay lại Điền chỗ trống khi
đề bài chưa sửa thì các `[[n]]` trở lại; gõ `[[n]]` mới vào đề thì
thêm ô; xoá một ô thì bỏ `[[n]]` khỏi đề và đánh số lại các ô sau; Xem trước
của đề bài vẽ mỗi ô như học viên thấy, ô gõ hoặc danh sách chọn, rà UI
2026-12-03), `matching` (2–10 cặp, tối đa 5 vế phải gây
nhiễu, vế phải xáo một lần khi xuất bản), `ordering` (2–10 mục, xáo một lần khi
xuất bản sao cho khác thứ tự đúng), `essay`, `speaking`. Câu trả lời của Đúng /
Sai, Điền chỗ trống, Nối cặp, Sắp xếp lưu ở `response_data` (`answer_type`
`structured`); phiên bản Đúng / Sai chụp trước đợt 2 vẫn làm và chấm như cũ.
Sắp xếp và Nối cặp chấm theo chữ của mục (2026-11-30): hai mục cùng chữ ("the /
cat / saw / the / dog"; hai vế phải cùng là "động vật") là một với học viên nên
đặt mục nào vào chỗ của mục kia cũng đúng. Hai vế trái giống nhau (so như
đáp án gõ: không phân biệt hoa thường, khoảng trắng) thì không lưu được câu
Sẵn sàng, bản nháp vẫn giữ (2026-12-05). Trắc nghiệm cũng vậy với hai lựa chọn
chỉ có chữ giống nhau (lựa chọn có ảnh không so), và ô chọn của Điền chỗ trống
có hai lựa chọn giống nhau; đổi Nhiều đáp án sang Một đáp
án thì chỉ giữ lựa chọn đúng đầu tiên (2026-12-05). Câu Đáp án số hiện dòng cách gõ dưới
ô trả lời ở trang làm bài ("1.200" được đọc là 1,2, không phải một nghìn hai
trăm); dấu trừ `−` (U+2212) được đọc như `-`.
Trang kết quả hiện từng phần (đã chọn / đáp án, theo quyền xem đáp án) và nhãn
"Đúng một phần". Mức độ nhận thức (`cognitive_level`, tuỳ chọn): Nhận biết,
Thông hiểu, Vận dụng, Vận dụng cao; có bộ lọc ở trang Câu hỏi. Luật của từng dạng nằm một chỗ (ADR-0036 D1 quy tắc 2,
2026-11-27): mỗi dạng là một lớp trong `app/Services/Assessment/QuestionTypes/`,
đăng ký ở `QuestionTypes`. Lớp đó quyết định lựa chọn lưu từ form, điều kiện để
câu dùng được, snapshot lựa chọn và đáp án khi xuất bản, cách lưu, chấm và coi
là đã trả lời một câu trả lời, ô đáp án Excel, partial vùng trả lời ở trang làm
bài (`tenant/assessments/answers/`). Service, controller và form hỏi lớp dạng
câu (`answersWithOptions`, `gradedByHand`, `allowsFileAnswer`…) thay vì liệt kê
mã dạng. Thêm dạng mới là thêm một lớp và một partial. Kỹ năng: `reading`, `listening`, `writing`, `speaking`,
`other`. Độ khó: `easy`, `medium`, `hard`.

## Bốc câu mỗi lượt ([ADR-0039](../adr/ADR-0039-Assessment-Draw-Rules.md))

* Luyện tập và Bài tập có hai cách lấy câu ở tab Câu hỏi: **Câu cố định** (danh
  sách như trước) và **Bốc câu mỗi lượt**. Đề thi và chặng của Bài thi tổ hợp
  chỉ dùng câu cố định; đề bốc câu không hiện trong danh sách chọn đề cho chặng.
  Đổi cách lấy câu khi đề còn câu hoặc còn dòng luật thì bị chặn, kèm lý do.
* Luật là bảng tối đa 20 dòng: Danh mục (gồm danh mục con) · Độ khó · Kỹ năng ·
  Số câu · Điểm/câu; ô trống là "tất cả". Mỗi lượt tối đa 200 câu. Mỗi câu thuộc
  dòng đầu tiên khớp với nó. Bảng sửa luật hiện ngay "Ngân hàng có" cho từng dòng.
* Chỉ bốc câu lẻ đã xuất bản của 8 dạng tự chấm (không Tự luận, Nói, câu của
  ngữ liệu), trong phạm vi câu người soạn thấy được. Câu sai luật đáp án hoặc
  media chưa sẵn sàng bị bỏ khỏi kho.
* Xuất bản chụp **kho câu** (tối đa 2.000 câu) vào `core_assessment_quiz_version_questions`
  với `draw_line` và điểm của dòng; dòng thiếu câu chặn xuất bản và nói dòng
  nào, cần bao nhiêu, có bao nhiêu. Câu thêm vào ngân hàng sau đó chỉ vào kho
  khi xuất bản lại; tab Xuất bản báo khi ngân hàng đã có thêm câu.
* Bắt đầu lượt: mỗi dòng bốc đủ số câu, ưu tiên câu học viên chưa gặp ở các lượt
  trước của đề; bộ câu lưu ở `paper_order.questions` nên tải lại vẫn là bộ cũ.
  Lưu, Kiểm tra, nộp chỉ nhận câu trong bộ (`AssessmentAttemptService::onPaper`);
  điểm tối đa = Σ số câu × điểm/câu của phiên bản.
* Thống kê theo câu chỉ liệt kê câu đã xuất hiện, mỗi câu tính trên số lượt gặp
  nó; bảng **Theo dòng luật** của phiên bản bốc câu mới nhất cho số lần gặp và
  tỉ lệ đúng từng dòng. Trang bài làm ghi đây là bộ câu riêng của lượt; Xem thử
  bốc một bộ mẫu từ bản nháp.
* Mã: `AssessmentDrawRules` (đọc, kiểm, bốc), `AssessmentDrawService` (đếm,
  đổi cách, lưu luật), `AssessmentQuizPublishService::draftSnapshot`,
  `AssessmentAttemptService::drawPaperOrder`, `AssessmentPaperOrder::apply`.

## Câu tương đương ([ADR-0042](../adr/ADR-0042-Assessment-Question-Variants.md))

* Câu lẻ có thể có **câu tương đương** cùng dạng (`variant_of_id`); ngữ liệu có
  **ngữ liệu tương đương**. Một tầng, tối đa 20 một nhóm. Danh sách Câu hỏi, Ngữ
  liệu và mọi bộ chọn (Thêm câu hỏi, Ghép tự động, kho Bốc câu, Xuất Excel, Dùng
  chung) chỉ có câu gốc; nhóm mở ở `questions?variant_of=<id>` và khối Ngữ liệu
  tương đương trên trang ngữ liệu.
* Tạo (bản sao Nháp), Gắn câu có sẵn (câu lẻ cùng dạng của mình, chưa có nhóm,
  chưa ở bản nháp đề nào; chia sẻ riêng bị bỏ), Tách khỏi nhóm. Quyền sửa và
  chia sẻ theo câu gốc. Nhóm giữ một dạng câu. Xoá câu gốc là xoá cả nhóm (câu
  tương đương trước); nhóm có câu đã dùng thì bị chặn kèm lý do.
* Xuất bản phiên bản Luyện tập, Bài tập của đề câu cố định chụp thêm câu tương
  đương Sẵn sàng, đáp án hợp lệ, tệp sẵn sàng (ngữ liệu: Sẵn sàng và **khớp** —
  cùng số câu con Sẵn sàng và cùng dạng theo thứ tự) sau mọi câu gốc, với
  `variant_slot` = vị trí; câu gốc của vị trí có nhóm cũng có `variant_slot`. Tối
  đa 2.000 dòng. Câu không đủ điều kiện bị bỏ, không chặn; tab Xuất bản ghi "Nếu
  xuất bản bây giờ" từng vị trí: số câu vào đề, số câu bỏ theo lý do. Ngữ liệu chưa
  khớp ghi lệch ở đâu. Phiên bản Đề thi không chụp câu tương đương.
  `question_count`, `total_points` tính theo vị trí.
* Bắt đầu lượt: mỗi vị trí lấy một câu (ngữ liệu: một ngữ liệu cho mọi vị trí của
  nó), ưu tiên câu học viên chưa gặp, gặp hết thì câu gặp lâu nhất; bộ câu ở
  `paper_order.questions`; trộn áp dụng sau. Chặng Bài thi tổ hợp, Phỏng vấn,
  Nhân bản đề đọc câu gốc; lượt không có `paper_order` đọc câu gốc. Lưu, Kiểm
  tra, ghi âm, chuẩn bị, tệp, lượt nghe chỉ nhận câu trong bộ.
* Thống kê có bảng **Theo vị trí**, mỗi vị trí mở ra từng câu (số lần trả lời, tỉ
  lệ); bảng theo câu chỉ liệt kê câu đã gặp ở vị trí
  có nhóm. Trang bài làm ghi "Câu tương đương của vị trí N". Tab Câu hỏi ghi số vị
  trí có câu tương đương; thẻ đề học viên ghi câu đổi mỗi lần; Xem thử có **Đổi
  bộ câu**.
* Mã: `AssessmentQuestionService` (`createVariant`, `attachVariants`,
  `detachVariant`), `AssessmentPassageVariantService`,
  `AssessmentQuizPublishService::variantItems`, `AssessmentPaperOrder::pickVariants`,
  `roots`, `isVariant`, `AssessmentStatisticsService::variantSlots`.

---

# Registration, Attempt And Answer

```text
Quiz Registration
↓
Attempt (khoá Quiz Version)
↓
Answers
↓
Answer Files (ghi âm)
```

* Mỗi lần làm bài có đúng một nguồn quyền. Giai đoạn 1 là ghi danh vào đề.
* Mỗi học viên có tối đa một ghi danh đang hiệu lực không qua lượt giao cho mỗi
  đề, và tối đa một ghi danh đang hiệu lực cho mỗi lượt giao. Mỗi ghi danh có đủ
  `max_attempts` lượt.
* **Tự đăng ký một lần** (ADR-0036 Amendment 1.7, D4.9): học viên tự đăng ký một
  đề một lần, ở mọi chế độ; ghi danh tự đăng ký đã hết lượt hoặc bị huỷ thì không
  đăng ký lại được, thẻ đề và danh mục đề ghi "Đã hết lượt. Cần làm lại thì báo
  giáo viên." Lượt mới đến từ một Lượt giao học viên chọn tay.
* **Đề thi không vừa Mở đăng ký vừa được giao** (D4.10): Đề thi đang Mở đăng ký
  thì không giao được; Đề thi có lượt giao đang hiệu lực (chưa huỷ, chưa qua Giờ
  đóng) hoặc có chuỗi giao lặp đang chạy thì không mở đăng ký được (chuỗi phải
  dừng trước; sửa 2026-12-02, trước đó chuỗi tự dừng ở ngày kế với lý do sai). Khi
  mở đăng ký, lượt giao xét theo **phiên bản đã chốt lúc giao**: lượt giao Đề thi
  vẫn chặn dù đề đã xuất bản lại thành Bài tập, lượt giao Bài tập (kể cả không hạn)
  không chặn dù đề đã xuất bản lại thành Đề thi (Amendment 1.17, 2026-12-04).
  Giáo viên giao đề chung đang mở đăng ký được báo nhờ quản trị đóng đăng ký (hộp
  Giao bài và lỗi máy chủ, `AssessmentAssignmentService::examOpenMessage()`), vì
  không mở được trang đề chung (2026-12-04). Bài tập, Luyện tập không bị ràng buộc; cần cả
  hai thì nhân bản đề. Xuất bản lại với chế độ khác bản đang xuất bản bị chặn
  khi đề đang Mở đăng ký hoặc có chuỗi giao lặp đang chạy
  (`AssessmentQuizPublishService::assertModeKept()`; đóng đăng ký / dừng chuỗi
  trước; sửa 2026-12-02, Owner chốt).

## Ngân hàng chung ([ADR-0040](../adr/ADR-0040-Assessment-Shared-Bank.md), [ADR-0041](../adr/ADR-0041-Resource-Sharing-Levels.md))

* Câu hỏi lẻ và ngữ liệu có ba mức **Chia sẻ với** (ADR-0041): **Chỉ mình tôi**
  (mặc định; quản trị vẫn thấy), **Người được chọn** (một hoặc nhiều giáo viên
  đang hoạt động của trung tâm, tối đa 200; không chọn quản trị, không chọn chính
  mình) và **Cả trung tâm** (mọi giáo viên, kể cả người vào sau). Cả trung tâm là
  `is_shared` (`shared_by`, `shared_at` ghi người bật và lúc bật); Người được chọn
  là các dòng `core_assessment_shares` (một dòng một người, xoá khi gỡ, không giữ
  lịch sử; xoá câu, ngữ liệu thì dòng đi theo). Hai mức không chồng nhau: đổi mức
  thì xoá phần của mức kia. Câu con của ngữ liệu theo ngữ liệu, không có mức riêng
  (CHECK `chk_asm_question_shared_lone`). Code chung ở `AssessmentSharing`
  (luật kiểm, `apply()` hàng loạt, `chosenFor()`, nhãn).
* Đặt mức: quản trị với mọi câu, ngữ liệu; người tạo với của mình. **Chỉ ở danh
  sách** (ADR-0041 Amendment 1.3): nút **Chia sẻ** của Câu hỏi, Ngữ liệu (component
  `x-share-audience` trong hộp; các dòng đã chọn, hoặc mọi dòng theo bộ lọc mà người
  đó sửa được; chọn đúng một dòng thì hộp mở ở mức hiện tại, còn nhiều dòng hay theo
  bộ lọc thì chưa chọn mức nào và nút **Áp dụng cho N …** khoá đến khi chọn, để không
  lỡ tay đưa cả loạt về Chỉ mình tôi; rà UI 2026-12-12). Route
  `questions.share.*`, `passages.share.*`. Form tạo, sửa không có mục Chia sẻ; lưu
  form không đổi mức (không còn `share_scope` trong luật kiểm của form, service
  `save()` không ghi `is_shared`); tài nguyên mới ở Chỉ mình tôi.
* Hai phạm vi trong code: `scoped()` là phạm vi **sửa** (giữ nghĩa cũ);
  `usable()` của `AssessmentQuestionService`, `AssessmentPassageService` là phạm vi
  **dùng** = sửa ∪ Cả trung tâm ∪ được chọn (câu con theo ngữ liệu dùng được).
  Dùng `usable()`: danh sách Câu hỏi, Ngữ liệu (lọc **Nguồn**: Mọi nguồn / Của
  tôi / Được chia sẻ với tôi, với quản trị là Đang chia sẻ; cột Người tạo; nhãn
  Cả trung tâm / N giáo viên / Được chia sẻ với tôi), xem chỉ đọc (form câu hỏi
  khoá, trang ngữ liệu không nút sửa), thêm vào đề (popup Thêm câu hỏi có nhãn và
  lọc **Của ai**; danh sách bị cắt thì lọc hỏi thêm máy chủ
  `questions.pick?source=`), Ghép tự động, Bốc câu mỗi lượt, nhân bản câu và đề.
  Giữ `scoped()`: sửa, xoá, đổi trạng thái, đổi mức chia sẻ, Xuất Excel, thêm câu
  con, nút Sửa câu hỏi trong trang đề.
* Sửa câu dùng chung: bản nháp mọi đề đang dùng đổi theo, đề đã xuất bản giữ bản
  cũ; trang đề gắn nhãn chia sẻ cho câu đó. Thu hẹp hay thu hồi chia sẻ luôn được
  (ADR-0041 D5): câu đã nằm trong đề vẫn ở đó và vẫn xuất bản được; người mất
  quyền không thêm mới, Bốc câu không bốc từ lần xuất bản sau; thông báo nói số đề
  của người khác còn giữ (`AssessmentSharing::apply()`). Xoá giữ quy tắc cũ.
* **Nhân bản câu** (câu lẻ dùng được, `questions.copy`): câu mới của người bấm,
  cùng nội dung, đáp án, media (ghi nơi dùng media cho câu mới), danh mục, thuộc
  tính; giữ trạng thái (Lưu trữ thành Nháp); mức Chỉ mình tôi. Tiêu chí chấm
  chỉ đi theo khi người bấm chọn được nó (`usable()`, đang dùng), không thì bản
  sao không có tiêu chí (2026-12-14).
* **Nhân bản đề chung**: giáo viên nhân bản đề đã xuất bản được chia sẻ cho mình
  (`AssessmentQuizService::assignable()`), lấy từ **phiên bản đang xuất bản**
  (cài đặt, phần, câu cố định; phần không mang chỉ tiêu), không lấy bản nháp người
  tạo đang sửa (2026-12-14, `copySource()`); người tạo, quản trị nhân bản từ bản
  nháp như cũ. Câu không dùng được (không chia sẻ,
  lưu trữ) bị bỏ, hộp Nhân bản báo trước số câu; bản sao ở mức Chỉ mình tôi. Danh
  sách Đề / Bài tập của giáo viên có lọc Nguồn Của tôi (mặc định) / **Được chia sẻ
  với tôi** / Mọi nguồn (`source=shared|all`; link cũ `source=common` vẫn dùng
  được); dòng của người khác chỉ có Xem thử và Nhân bản.
* **Đề và tiêu chí chấm ba mức** (ADR-0041 D9, đợt 2): `is_shared`, `shared_by`,
  `shared_at` ở `core_assessment_quizzes`, `core_assessment_rubrics`; Người được
  chọn là dòng `core_assessment_shares` có `quiz_id` / `rubric_id`. Phạm vi dùng:
  `assignable()` của đề (của mình; đề **đã xuất bản** của người khác ở mức Cả
  trung tâm hoặc chọn mình; Bài thi tổ hợp cũng vậy từ Amendment 1.2, người nhận
  chỉ giao),
  `usable()` của tiêu chí chấm (của mình, Cả trung tâm, chọn mình). Nút Chia sẻ ở
  danh sách (`quizzes.share.*`, `rubrics.share.*`; form không có), lọc Nguồn, nhãn mức.
  Dòng nhắc số đề thi `is_shared` trên danh sách Đề của quản trị (D9.7) đã bỏ
  (Owner 2026-12-14); xem đề đang chia sẻ bằng lọc Nguồn.
  Sửa lượt giao đọc `quiz_kind` từ đề, không qua `assignable()`, để thu hồi không
  làm hỏng lượt giao cũ.
* Kết quả, Thống kê, chấm bài không đổi: vẫn theo đề.

## Bài thi tổ hợp (ADR-0036 D5, đợt 5)

* Là một đề `quiz_kind = composite`, luôn ở chế độ Đề thi; tạo bằng nút **Tạo bài
  thi tổ hợp** cạnh "Tạo đề" trên danh sách đề (ADR-0036 Amendment 1.16, D13.2;
  thay thẻ trong hộp mẫu đề của D12.2); bộ lọc loại có "Bài thi tổ hợp". Dùng chung
  ghi danh, mở đăng ký, Lượt giao, số lượt và cách hiện kết quả của đề. Không có
  phần, câu hỏi, nhân bản. Gắn được vào khoá học như đề đơn (ADR-0032
  Amendment 1.3, đợt 3D-2): Activity Quiz chọn được bài thi tổ hợp, xuất bản khoá
  chốt phiên bản; số lượt, ngưỡng đạt, tiến độ và Kết quả học tập lấy từ lượt làm
  tổ hợp; lượt làm con không tính lượt; huỷ ghi danh đóng các chặng chưa xong.
* Trang đề có tab **Thông tin** | **Chặng** | **Xuất bản**. Tối đa 10 chặng, đổi
  thứ tự bằng nút lên / xuống. Mỗi chặng có tên, thời gian (phút) và cách chọn đề:
  **Cố định** (đúng một đề) hoặc **Tự chọn** (2–10 đề, học viên chọn K, 1 ≤ K <
  số đề; phải quy đổi). Lỗi của form chặng gọi ô bằng nhãn form (rà UI 2026-12-03).
  Đổi sang **Nói hẹn giờ** khi ô thời lượng đang trống thì ô tự điền 15 phút (mặc
  định của chặng Nói); ô đã có số thì giữ (rà Kiểm tra 2026-12-09).
  Tab Chặng (rà UI 2026-12-07):
  dưới mô tả có tổng số chặng, thời gian (kèm giờ nghỉ) và tổng điểm; mỗi thông số
  của chặng (giờ, nghỉ, cách chọn đề, quy đổi) và điểm, trạng thái của đề có
  tooltip giải nghĩa; chặng chưa đủ đề để xuất bản hiện nhãn "Thiếu đề".
* **Cách tính điểm chặng** (ADR-0036 Amendment 1.20, D5.11, đợt 3F): **Điểm gốc**,
  **Quy đổi tỉ lệ** (điểm đạt ÷ điểm tối đa của đề × điểm quy đổi) hoặc **Theo bảng
  quy đổi** (dòng "từ điểm gốc → điểm chặng"; 2–201 dòng, dòng đầu từ 0, điểm gốc
  tăng dần, điểm chặng không giảm; tra dòng có điểm gốc lớn nhất không vượt điểm
  đạt). Bảng dán được hai cột từ Excel (Tab, `;` hoặc khoảng trắng, dấu phẩy thập
  phân) hoặc chép từ chặng khác của bài thi người dùng sửa được; LF không có bảng
  sẵn. Chặng Tự chọn không dùng Điểm gốc. Xuất bản chặng theo bảng cần các đề trong
  chặng cùng tổng điểm và điểm gốc của dòng cuối không vượt K × tổng điểm đó.
* **Điểm liệt** (D5.13): mỗi chặng có thể đặt; điểm chặng (sau quy đổi) ≤ điểm liệt
  thì bài thi Không đạt dù tổng cao; chặng bỏ (0 điểm) cũng liệt. Bài thi có điểm
  liệt luôn có kết luận Đạt / Không đạt kể cả khi không đặt điểm đạt. Trang kết quả
  (quản trị và học viên) hiện nhãn "Liệt" ở chặng và "liệt chặng n" cạnh Chưa đạt;
  Thống kê Từng chặng có cột "Số bài liệt" khi có chặng đặt điểm liệt; trong khoá
  học, lượt làm bị liệt không làm Activity đạt. Trang kết quả của học viên có tooltip
  (rê chuột hoặc chạm) ở điểm chặng đã quy đổi ("Điểm gốc 2 / 3, quy đổi …") và ở nhãn
  "Liệt" (2026-12-08). Các trang Kiểm tra của học viên viết số thập phân theo ngôn
  ngữ (`App\Support\ScoreNumber`): tiếng Việt dấu phẩy ("120,83"), tiếng Anh dấu chấm.
* **Cách tính tổng** (D5.12): Cộng các chặng (mặc định) hoặc Trung bình các chặng;
  Làm tròn tổng 0,25 / 0,5 / 1 (điểm giữa làm tròn lên) hoặc không làm tròn. Điểm
  tối đa = tổng hoặc trung bình điểm tối đa các chặng; tab Thông tin hiện điểm đạt
  quy ra điểm ("≈ 6,5 / 9 điểm").
* Form tạo / sửa Bài thi tổ hợp (rà Kiểm tra 2026-12-09): mô tả ngắn trong khung
  nền nhẹ (`ui-note-card`) đầu nội dung popup, chỉ khi tạo. Bố cục như form đề
  thường: Tên đề (hai cột) và Danh mục; Giới thiệu; Số lượt làm, Hiện kết quả,
  Điểm đạt; Cách tính tổng, Làm tròn tổng (Owner chọn giống form đề thường dù
  hàng cuối còn một chỗ trống).
* Tab Chặng (rà Kiểm tra 2026-12-09): mô tả đầu khung một dòng (làm lần lượt, giờ
  riêng, tối đa 10 chặng); quy tắc nộp sớm và giờ thừa nằm trong tooltip của ô tổng
  phút. Các cột STT, Điểm, Trạng thái, Thao tác căn giữa; nút thao tác xếp trên lưới
  năm ô, nút xoá đề ở ô cuối nên nằm thẳng dưới nút xoá chặng.
* Form Thêm/Sửa chặng: hàng 1 Tên chặng, Thời gian; hàng 2 Cách chọn đề, Cách tính
  điểm (tooltip mỗi nhóm liệt kê mọi lựa chọn; chặng Tự chọn thêm lý do không dùng
  Điểm gốc ở đầu tooltip); hàng 3 các ô số đang dùng (Số đề chọn, Điểm quy đổi, Điểm
  liệt, Nghỉ sau chặng hoặc Hạn thi Nói) chia đều một hàng; Bảng quy đổi cuối form.
  Bảng quy đổi nhập từng dòng (rà Kiểm tra 2026-12-09): cột #, Từ điểm gốc, Điểm
  chặng, nút xoá; nút Thêm dòng kèm số dòng/201; form mới có sẵn hai dòng, dòng đầu 0.
  Dán hai cột từ Excel vào một ô thì điền các dòng từ ô đó trở xuống; dán một cột thì
  điền cột đó. Gửi lên vẫn là văn bản cũ (mỗi dòng một mức, Tab ở giữa), bỏ dòng trống.
* Tab Câu hỏi: cột Điểm căn giữa như STT, Trạng thái, Thao tác; nút thao tác xếp
  trên lưới bốn ô (lên, xuống, sửa, xoá phần), nên nút của câu thẳng dưới nút của phần.
* Tab Xuất bản (đề thường và bài thi tổ hợp): cột Phiên bản căn trái; Xuất bản lúc,
  Người xuất bản, Số câu, Tổng điểm căn giữa và rộng bằng nhau.
* **Giờ nghỉ** (ADR-0036 Amendment 1.5, D5.9, đợt 3D-1): mỗi chặng có "Nghỉ sau
  chặng" 0–60 phút (0 là không nghỉ); chặng cuối không có giờ nghỉ (màn soạn
  không hiện, xuất bản chép 0). Thời gian của bài thi = tổng giờ chặng + tổng
  giờ nghỉ.
* Đề thành phần: đề đơn đã xuất bản, không ở chế độ Luyện tập, chưa có trong
  bài thi (chế độ xét theo phiên bản đã xuất bản, không theo bản nháp; xuất bản
  bài thi khoá các đề thành phần trong lúc chốt — sửa 2026-12-02); giáo viên chỉ dùng đề mình tạo. Thời lượng và số lượt của đề thành
  phần không dùng; số lần nghe theo đề thành phần.
* Xuất bản chốt các chặng và phiên bản hiện hành của từng đề thành phần
  (`quiz_version_stages`, `quiz_version_stage_items`). Thời gian = tổng các
  chặng; tổng điểm = tổng điểm tối đa các chặng. Xuất bản lại đề thành phần không
  đổi bài thi đã xuất bản; trang bài thi báo có thay đổi chưa xuất bản.
* Làm bài: lượt làm của bài thi có một dòng `attempt_stages` cho mỗi chặng. Chặng
  1 bắt đầu cùng lượt làm; nộp chặng (nút **Nộp chặng**, hoặc nộp hết đề của
  chặng) thì chặng sau bắt đầu ngay, hoặc sau giờ nghỉ nếu chặng có đặt; giờ thừa
  không cộng dồn. Hết giờ (cộng ân
  hạn) thì chặng kết thúc ở hạn của nó và chặng sau bắt đầu từ đó, kể cả khi học
  viên vắng mặt: server tính lại khi mở trang và `assessment:close-overdue`.
  Trang bài thi tổ hợp tự tải lại sau hạn + ân hạn, nên học viên chờ ở trang này
  (không ở trang làm đề) thấy chặng sau đã chạy khoảng thời gian ân hạn.
* Trong giờ nghỉ, chặng sau còn `pending`; trang bài thi hiện đồng hồ nghỉ và nút
  **Vào chặng sau** (có xác nhận) để vào sớm, bỏ phần nghỉ còn lại. Hết giờ nghỉ
  thì chặng sau tự bắt đầu đúng giờ hết nghỉ, kể cả khi học viên vắng; trang tự
  tải lại lúc hết nghỉ, `assessment:close-overdue` quét cả bài thi đang nghỉ.
* Chặng cố định tạo lượt làm con của đề ngay khi bắt đầu; chặng tự chọn tạo K
  lượt làm con khi học viên chọn (một lần, không đổi). Lượt làm con không có
  ghi danh, hạn bằng hạn của chặng; lượt làm con của chặng tự chọn bắt đầu lúc
  học viên chọn, không phải lúc chặng bắt đầu (sửa 2026-12-07). Không chọn đề thì chặng được 0 điểm.
* Điểm chặng tính theo cách tính điểm của chặng, có khi mọi lượt làm con của chặng
  đã chấm xong. Điểm bài thi theo cách tính tổng (cộng hoặc trung bình, rồi làm
  tròn); bài thi
  `graded` khi mọi lượt làm con đã chấm. Chấm lại lượt làm con tính lại bài thi.
* Kết quả & Chấm bài: tab Tất cả liệt kê bài thi, không liệt kê lượt làm con; Chờ
  chấm liệt kê lượt làm con (kèm "Trong bài thi tổ hợp … · Chặng n"), không liệt
  kê bài thi. Rà Kết quả 2026-12-09: dòng bài thi chưa chấm xong ghi Điểm "—" (không
  ghi tổng tạm tính "0 / 100"), Người chấm "Theo từng chặng", Trạng thái **Chờ thi
  Nói** khi các chặng làm liền đã xong mà chặng Nói hẹn giờ chưa xong (như trang học
  viên), còn lại Chờ chấm / Đã chấm. Đề thành phần chờ chấm chỉ có trong tab Chờ chấm
  (mỗi đề một dòng), nên số dòng tab Chờ chấm có thể nhiều hơn lọc "Chờ chấm" ở tab
  Tất cả; dòng bài thi ở tab Tất cả ghi thêm "N đề chờ chấm", link tới phần Chặng của
  trang bài thi, nơi đề chờ chấm có nút Chấm. Thống kê của đề thành phần không tính lượt làm con. Thống kê của
  bài thi tổ hợp (D5.10, đợt 3D-1) thay bảng từng câu bằng **Phân bố điểm** (10
  khoảng 10%) và **Từng chặng** (điểm tối đa, trung bình, thấp nhất – cao nhất
  theo điểm tính vào tổng, số bài bỏ chặng, số bài liệt; chặng tự chọn kèm số người chọn và
  điểm trung bình % của từng đề); chỉ tính bài đã chấm xong. Giáo viên tạo
  bài thi đọc được lượt làm con của nó. Kết quả của lượt làm con hiện theo cách
  hiện kết quả của bài thi, sau khi bài thi kết thúc.
* Database: [core_assessment_quiz_stages](../database/assessment/core_assessment_quiz_stages.md),
  [core_assessment_quiz_stage_items](../database/assessment/core_assessment_quiz_stage_items.md),
  [core_assessment_quiz_version_stages](../database/assessment/core_assessment_quiz_version_stages.md),
  [core_assessment_quiz_version_stage_items](../database/assessment/core_assessment_quiz_version_stage_items.md),
  [core_assessment_attempt_stages](../database/assessment/core_assessment_attempt_stages.md).

### Chặng Nói hẹn giờ ([ADR-0038](../adr/ADR-0038-Assessment-Speaking-Interview-Stage.md), đợt 3D-3)

* Loại chặng thứ ba **Nói hẹn giờ**: đúng một đề chỉ có câu Nói, tối đa một chặng
  mỗi bài thi, luôn đứng cuối (không đổi thứ tự), không có giờ nghỉ; "Thời lượng
  mỗi buổi" tối đa 120 phút và "Hạn thi Nói" 1–60 ngày (mặc định 14). Thời gian
  của bài thi chỉ tính các chặng làm liền.
* Sau khi xuất bản, trang đề có tab **Ca hỏi thi**: **Mở ca** một ca hoặc nhiều ca
  liền nhau trong ngày (từ giờ – đến giờ, tối đa 40 ca), giám khảo là giáo viên
  hoặc quản trị đang hoạt động, 1–50 chỗ, tại trung tâm (địa điểm) hoặc trực tuyến
  (link https), ghi chú. Một giám khảo không có hai ca trùng giờ. Ca đã có người
  đặt chỉ đổi giám khảo, nơi thi, link, ghi chú (thí sinh được báo); **Huỷ ca**
  huỷ các lịch đặt và báo thí sinh; ca chưa từng có lịch thì xoá được. Ca đang
  có thí sinh được hỏi (chặng Nói `in_progress`) không huỷ được: giám khảo bấm
  Hoàn tất trước (sửa 2026-12-02).
* Thí sinh đặt lịch từ lúc bắt đầu bài thi, trên trang bài thi và trang kết quả:
  chọn ca còn chỗ, bắt đầu sau lúc hiện tại + 2 giờ và trước hạn thi Nói (= lúc
  bắt đầu bài thi + số ngày hạn). Đặt, đổi, huỷ được đến trước giờ ca 2 giờ; link
  phòng họp hiện từ 15 phút trước giờ ca. Xong các chặng làm liền thì bài thi ở
  "Chờ thi Nói" (`submitted`, chờ chấm).
* Quản trị và giáo viên tạo bài thi đặt hộ, đổi, huỷ lịch ở trang kết quả bài thi
  (Kết quả & Chấm bài), kể cả sau mốc 2 giờ; quản trị **Hẹn lại** chặng đã đóng vì
  vắng hoặc quá hạn (hạn mới = lúc hẹn lại + số ngày hạn).
* **Lịch hỏi thi** (`/{admin|teacher}/assessments/interviews`) là tab của Kết quả &
  Chấm bài (ADR-0036 Amendment 1.21; trước là mục menu riêng), chia Hôm nay |
  Sắp tới | Đã qua chưa ghi bằng nút chọn; quản trị lọc theo bài thi, giám khảo,
  ngày. Tab chỉ hiện khi trung tâm đã có bài thi tổ hợp có chặng Nói hẹn giờ (nháp
  hoặc đã xuất bản) hoặc đã có ca (Amendment 1.11, D12.2); giáo viên thấy tab khi
  thêm điều kiện soạn đề được hoặc là giám khảo của một ca. Giám khảo không có
  quyền xem kết quả thấy mục Kết quả & Chấm bài mở thẳng tab này, chỉ một tab. Địa
  chỉ vẫn mở được. Từ giờ ca, giám khảo mở
  thí sinh: **Bắt đầu hỏi** tạo lượt làm con của đề Nói (học viên không làm được
  đề này, cũng không nộp được nó hay kết thúc chặng: `submitChild()` từ chối và
  "Nộp chặng" chỉ tính chặng làm liền, 2026-11-30), nhập điểm từng câu hoặc theo tiêu chí chấm, nhận xét, **Hoàn tất** thì
  lượt làm con chấm xong và chặng đóng (`examiner`); **Vắng** (chỉ trước khi hỏi)
  cho chặng 0 điểm. Chấm lại ở Kết quả & Chấm bài; giám khảo xem và chấm lại được
  lượt làm con mình hỏi.
* Quá hạn thi Nói mà không có lịch đang đặt: `assessment:close-overdue` đóng chặng
  (`timeout`, 0 điểm); có lịch thì chờ giám khảo ghi. Huỷ Enrollment đóng chặng Nói chưa xong
  (`enrollment_cancelled`), huỷ ghi danh hay huỷ Lượt giao đóng cả bài thi
  (`registration_cancelled`, Amendment 1.13); lịch bị huỷ với `enrollment_cancelled`;
  ghi danh đã huỷ không đặt ca, không Hẹn lại. Thông báo ở chuông học viên: nhắc 24 giờ trước ca
  (`assessment:notify-interviews` mỗi phút; đặt trong vòng 24 giờ thì không nhắc),
  lịch bị huỷ, lịch thay đổi.
* Database: [core_assessment_interview_slots](../database/assessment/core_assessment_interview_slots.md),
  [core_assessment_interview_bookings](../database/assessment/core_assessment_interview_bookings.md);
  cột `stage_mode`, `interview_due_days`, `interview_due_at` (Amendment ADR-0038 của
  ba bảng chặng).

## Lượt giao (ADR-0036 D4, đợt 4)

* Mục menu **Giao bài** (ADR-0036 Amendment 1.11, D12.1; trước là "Ghi danh") mở
  tab **Lượt giao** (`/{admin|teacher}/assessments/assignments`), tab thứ hai là
  **Ghi danh**. Nút **Giao bài** ở toolbar hai
  tab và ở trang đề (thay "Cấp cho học viên") mở popup: đề đã xuất bản (kèm chế
  độ), giao cho **Một lớp** hoặc **Chọn học viên** (danh sách ghi "Học viên được
  chọn"), Giờ mở (trống là ngay),
  Hạn nộp (Bài tập) hoặc Giờ đóng (Đề thi, bắt buộc từ 2026-11-30, D4.8; lượt
  giao cũ không có Giờ đóng giữ nguyên), "Khoá khi hết hạn" (chỉ Bài tập), ghi
  chú. Luyện tập không có hạn. Rà UI 2026-12-03: dưới ô Đề hiện cài đặt của
  phiên bản hiện hành (chế độ, thời gian, số lượt, hiện kết quả; form sửa hiện
  của phiên bản đã giao); Đề thi đang mở đăng ký ghi "· Đang mở đăng ký" trong
  danh sách và cảnh báo ngay khi chọn (D4.10, máy chủ vẫn chặn); "Khoá khi hết
  hạn" chỉ bật được khi đã có hạn (Hạn nộp, hoặc số ngày / giờ khi lặp lại); hạn
  sau giờ mở là hai ô có đơn vị "ngày", "giờ".
* **Lặp lại hằng tuần** (ADR-0036 Amendment 1.4, D4.7, đợt 3C-1): khi giao cho
  lớp, bật "Lặp lại hằng tuần" thay Giờ mở / Hạn bằng các thứ trong tuần, giờ
  mở, hạn sau giờ mở (số ngày, số giờ; trống là không hạn), từ ngày, đến ngày
  (tối đa một năm). Lưu tạo một chuỗi (`core_assessment_assignment_series`),
  chưa giao gì. Tác vụ `assessment:run-assignment-series` (mỗi phút) tạo lượt
  giao của từng lần đúng giờ mở, bằng quy tắc giao thường, phiên bản hiện hành
  lúc đó, với tư cách người tạo chuỗi. Lần bị lỡ được tạo bù nếu chưa quá hạn
  (không hạn: trong 24 giờ). Lần không tạo được thì chuỗi tự dừng kèm lý do (đề
  không còn dùng được, lớp không hoạt động, người tạo hết quyền, giờ không hợp
  chế độ). Mục **Giao lặp lại** dưới bảng Lượt giao hiện lịch, lần mở tới, trạng
  thái và nút **Dừng** (người tạo hoặc admin); "người tạo hết quyền" gồm cả giáo
  viên bị thu quyền `assessment.authoring` (kiểm theo nhóm quyền lúc tác vụ chạy,
  2026-11-30); lượt giao thuộc chuỗi có nhãn
  "Lặp hằng tuần". Chuỗi không sửa; từng lượt giao sửa, huỷ riêng.
* **Nhắc học viên** ([ADR-0037](../adr/ADR-0037-Notifications.md), đợt 3C-2):
  tác vụ `assessment:notify-assignments` (mỗi phút) gửi thông báo "Bài đã mở"
  tới mọi học viên làm được bài lúc giờ mở, và "Sắp hết hạn" 24 giờ trước hạn
  tới người chưa nộp (bỏ khi hạn cách giờ mở không quá 24 giờ). Thông báo bị lỡ
  chỉ gửi bù khi chưa quá hạn (không hạn: trong 24 giờ); lượt giao có trước đợt
  này không gửi gì. Sửa giờ mở sang tương lai hoặc sửa hạn thì gửi lại theo mốc
  mới. Trang chi tiết lượt giao có nút **Nhắc học viên** gửi người chưa nộp, tối
  đa một lần mỗi 12 giờ, tắt khi lượt giao đã huỷ, chưa mở, đã đóng hoặc không
  còn ai. Học viên xem ở chuông trên header site học viên; bấm thông báo mở thẻ
  bài ở tab Bài thi của tôi (`/my-courses?tab=exams&assignment={id}`, từ 2026-12-15). Lượt giao cho lớp không gửi (và nút Nhắc
  không đếm) thành viên lớp có ghi danh của lượt giao đã bị huỷ riêng ở trang
  Ghi danh, vì người đó không làm được bài (sửa 2026-12-02).
* Lượt giao chốt phiên bản hiện hành của đề lúc giao; lượt làm, số lượt và điểm
  theo phiên bản đó. Xuất bản lại không đổi lượt giao, không chuyển ghi danh của
  lượt giao sang `exhausted`.
* Giao cho lớp: thành viên `active` nhận ghi danh ngay; người vào lớp sau nhận
  khi mở trang Học tập của tôi (tab Bài thi), nếu lượt giao còn hiệu lực
  và chưa đóng: chưa qua hạn, hoặc là Bài tập / Luyện tập không khoá khi hết hạn
  (nộp muộn như cả lớp; sửa 2026-12-02, Owner chốt, trước đó bị đếm và nhắc mà
  không nhận được bài). Đề thi qua giờ đóng, Bài tập khoá: không nhận, người giao
  dùng Cho làm lại. Người rời lớp giữ bài đã làm nhưng không bắt đầu lượt mới.
  Trang lượt giao liệt kê cả người chưa mở trang ("Chưa mở trang") và ghi dưới
  tên học viên số lượt đã làm đề đó ngoài lượt giao này (D4.11).
* Đề thi: chỉ bắt đầu trong [giờ mở, giờ đóng); đã bắt đầu thì làm đủ thời gian.
  Bài tập: quá hạn vẫn làm, bài nộp sau hạn có nhãn **Nộp muộn** (ở "Đề thi của
  tôi", Kết quả & Chấm bài, trang bài làm, trang lượt giao); khoá khi hết hạn
  thì sau hạn không bắt đầu được và bài đang làm tự nộp ở hạn (`timeout`). Đổi
  hạn của lượt giao khoá cập nhật hạn của bài đang làm.
* Học viên thấy hạn / giờ đóng trên thẻ đề và lý do chưa làm được (chưa mở, đã
  đóng, lượt giao bị huỷ, đã rời lớp).
* **Cộng giờ, Cho làm lại** (ADR-0036 Amendment 1.15, D4.16): người giao và quản
  trị có hai nút trên dòng từng học viên. **Cộng giờ** (5–120 phút) cho bài đang
  làm có giới hạn giờ, không phải bài thi tổ hợp; trang làm bài nhận hạn mới khi
  lưu câu trả lời, đồng hồ hết theo hạn cũ thì không nộp. **Cho làm lại** khi học
  viên hết lượt hoặc lượt giao đã đóng với họ: thêm đúng một lượt, lượt giao có hạn
  thì kèm **hạn riêng** ("Làm đến", không sớm hơn hạn chung; trang lượt giao chỉ
  ghi "Hạn riêng" khi muộn hơn hạn chung) thay hạn chung cho học viên đó (bắt đầu lượt,
  khoá khi hết hạn, Nộp muộn); người chưa mở trang được tạo ghi danh. Lượt cũ giữ,
  điểm chính thức là lượt cao nhất. Đáp án Đề thi chờ đến hạn riêng muộn nhất.
  Bài đang làm hiện "Đang làm từ …". Sửa lượt giao (hạn, khoá) tính lại hạn của
  bài đang làm và giữ phần đã Cộng giờ (sửa 2026-12-02).
  Học viên được Cho làm lại mà chưa dùng lượt đó tính là chưa nộp tới hạn riêng:
  nút Nhắc đếm và gửi họ (kể cả sau khi lượt giao đã đóng, kèm hạn riêng), và hạn
  riêng muộn hơn hạn chung thì có "Sắp hết hạn" riêng 24 giờ trước (D4.16.5, sửa
  2026-12-02; test `AssessmentAssignmentNotificationTest`).
* Sửa lượt giao: giờ mở, hạn, khoá, ghi chú. Thêm học viên: chỉ lượt giao chọn
  tay; ai đang có ghi danh `active` hoặc đã hết lượt (`exhausted`) của lượt giao
  được bỏ qua và không hiện trong hộp chọn (cần làm thêm thì dùng Cho làm lại,
  ADR-0036 Amendment 1.19); người đã bị gỡ (`cancelled`) được thêm lại bằng một
  ghi danh mới với đủ số lượt
  ([core_assessment_quiz_registrations](../database/assessment/core_assessment_quiz_registrations.md)
  Amendment D4). Huỷ lượt giao huỷ mọi ghi danh đang hiệu lực của nó.
* **Huỷ lượt giao hoặc huỷ riêng ghi danh** (ADR-0036 Amendment 1.13, D4.15): bài
  đang làm dừng ngay sau khi lệnh huỷ lưu, chấm từ câu đã lưu,
  `submit_reason = registration_cancelled` (trang bài làm ghi "Dừng vì huỷ ghi danh
  / lượt giao"); bài thi tổ hợp kết thúc mọi chặng, chặng Nói đóng và lịch huỷ.
  Trong lúc chờ, bài của ghi danh đã huỷ không nhận câu trả lời, không nộp được; mở
  lại bài hoặc `assessment:close-overdue` đóng nốt. Hộp xác nhận huỷ lượt giao báo
  số bài đang làm sẽ dừng. Bài đã nộp giữ và tính như thường; trang kết quả của
  học viên và của giáo viên có nhãn "Lượt giao đã huỷ". Bài trong khoá học giữ luật
  `enrollment_cancelled`. Huỷ lượt giao cũng đóng chặng Nói và huỷ lịch của học viên
  đã hết lượt (đã làm xong phần làm liền); ghi danh đó giữ trạng thái `exhausted`
  (ADR-0038 D5.4, sửa 2026-12-02). Hộp xác nhận huỷ lượt giao (trang lượt giao và
  danh sách) nêu thêm số bài thi đang chờ hoặc đang thi Nói sẽ đóng chặng Nói và huỷ
  lịch.
* Ai giao được: admin mọi đề, mọi lớp `active`, mọi học viên đang hoạt động.
  Giáo viên đề mình tạo và **đề chung** (đề đơn đã xuất bản được chia sẻ cho mình,
  ADR-0041 D9, cả Bài thi tổ hợp từ Amendment 1.2; ADR-0036 Amendment 1.12, D4.13), cho lớp `active` mình dạy với vai trò giáo viên chính
  hoặc giáo viên (không gồm trợ giảng) và học viên của các lớp đó. Ô chọn đề của
  hộp Giao bài ghi "Đề chung" sau tên đề chung; giáo viên Xem thử được đề chung
  (từ trang lượt giao) nhưng không mở, sửa, xuất bản, mở đăng ký, nhân bản hay sửa
  đáp án nó; danh sách Đề / Bài tập của giáo viên mặc định chỉ có đề mình tạo.
* Ai thấy lượt giao (D4.12, D4.14): admin; người tạo đề; người giao; giáo viên của
  lớp được giao (giáo viên chính / giáo viên còn `active` ở lớp). Những người này
  thấy cả mọi lượt làm của lượt giao (Kết quả & Chấm bài, Thống kê, xuất Excel), kể
  cả của học viên đã rời lớp và lượt làm con của bài thi tổ hợp, và chấm được nếu
  có `assessment.grading`. **Sửa giờ, thêm học viên, huỷ**: chỉ người giao và
  admin (403 với người khác, nút ẩn); người tạo đề và giáo viên của lớp chỉ xem
  và bấm **Nhắc**. Tab Ghi danh theo cùng luật: ghi danh của lượt giao do người
  khác giao bị khoá ô chọn, huỷ thì 409; người tạo đề vẫn huỷ ghi danh tự đăng ký
  vào đề mình (`AssessmentRegistrationService::mayCancel()`, sửa 2026-12-02, Owner
  chốt). Giáo viên thấy ở tab Ghi danh cả ghi danh của lượt giao mình tạo, kể cả
  lượt giao đề chung, và huỷ được từng dòng; ghi danh khác của đề chung không hiện,
  tên đề chung không có link sang trang đề (`AssessmentRegistrationService::scoped()`,
  Amendment 1.17, 2026-12-04). Thôi dạy lớp thì mất quyền theo lớp; bài mình đã chấm hoặc đang
  giữ vẫn xem được như mọi người chấm.
* Ghi danh `granted` có trước đợt 4 giữ nguyên; ứng dụng không tạo `granted`
  mới. Database: [core_assessment_quiz_assignments](../database/assessment/core_assessment_quiz_assignments.md).
* Bắt đầu, đếm lượt, giờ làm bài và nộp đều do server quyết trong transaction.
* Câu trả lời lưu theo từng câu trong lúc làm; mở lại thì làm tiếp.
* Nút Nộp gửi cả form (không cần JavaScript). Mỗi câu mang dấu của câu trả lời
  mà trang đó biết đã lưu (`answers[id][saved]`, tự lưu cập nhật dấu); câu nào
  form gửi vẫn đúng dấu đó thì server không ghi lại, nên tab hay thiết bị mở từ
  trước không xoá câu đã trả lời ở nơi khác (2026-11-27).
* Lần làm trong khóa học mà Enrollment bị hủy (một dòng hay hàng loạt) kết thúc
  ngay sau khi hủy, chấm từ câu đã lưu, `submit_reason = enrollment_cancelled`;
  `assessment:close-overdue` đóng nốt lần còn sót. Không cộng tiến độ khóa học
  ([core_assessment_attempts](../database/assessment/core_assessment_attempts.md)
  Amendment 2026-11-27).
* Đáp án ngắn so khớp sau khi chuẩn hoá dấu tiếng Việt về một dạng (NFC), gộp
  mọi khoảng trắng (cả khoảng trắng không ngắt và khoảng trắng toàn giác của bộ
  gõ) thành một dấu cách, bỏ khoảng trắng hai đầu, không phân biệt hoa thường;
  ký tự khác giữ nguyên (`x²` khác `x2`) (2026-11-27). Chữ và số toàn chiều rộng
  (`１２`, `ＡＢＣ`) là chữ và số thường, cả ở Đáp án số; hai cách đặt dấu thanh của
  oa, oe, uy cuối tiếng là một (`hòa` = `hoà`); cặp nguyên âm khác không gộp (`cuả`
  khác `của`). Ô gõ của Điền chỗ trống theo cùng luật (`QuestionTypes\TypedText`,
  Amendment 1.17, 2026-12-04).
* Câu trả lời thuộc đúng phiên bản của lần làm bài và giữ nhãn / nội dung lựa
  chọn đã chọn.
* Đáp án đúng và giải thích không gửi cho học viên trước khi lần làm bài kết
  thúc; sau đó theo `show_result_mode`.

---

# Grading Architecture

```text
Nộp bài
↓
Tự chấm câu khách quan (server, từ snapshot)
↓
Câu essay / speaking → Chờ chấm → Giáo viên chấm điểm + nhận xét
↓
Tổng điểm, đạt / không đạt
```

* Cách tính điểm theo từng câu (ADR-0036 D9, 2026-11-27), chụp vào phiên bản
  (`scoring_method`): **Đúng hết** (`all_or_nothing`), **Chia đều**
  (`per_part`: tỉ lệ = số phần đúng ÷ số phần), **Lũy tiến** (trước gọi Thang THPT;
  `thpt_true_false`, chỉ Đúng / Sai đúng 4 ý: 1–2–3–4 ý đúng được 10%, 25%,
  50%, 100%). Trắc nghiệm nhiều đáp án Chia đều: `max(0, đúng/C − sai/W)` (C số
  đáp án đúng, W số lựa chọn sai). Sắp xếp Chia đều: số mục đứng đúng vị trí.
  Điểm câu = tỉ lệ × điểm của câu, làm tròn 2 chữ số; `is_correct` khi tỉ lệ =
  1. Form không chọn sẵn: dạng có từ hai cách trở lên bắt chọn khi lưu (Đúng /
  Sai chỉ 1 ý không hỏi, vì ba cách cho cùng điểm; Lũy tiến chỉ hiện khi đúng
  4 ý); Excel thiếu cột thì Đúng hết;
  câu một phần (Một đáp án, Đáp án ngắn, Tự luận, Nói) luôn Đúng hết. Phiên bản
  cũ chưa có cột vẫn chấm Đúng hết như trước.
* Sửa điểm câu tự chấm dạng gõ (Đáp án ngắn, Điền chỗ trống; ADR-0036 D9): ở
  trang chấm, người được chấm bài đó (cùng quyền chấm câu tự luận) sửa điểm và
  ghi nhận xét. Lần sửa đầu thêm một bản ghi `system_auto` giữ điểm máy chấm
  (không hiện hành), rồi bản ghi của giáo viên; bài không quay lại Chờ chấm,
  không giữ bài. Câu chọn đáp án (Một / Nhiều đáp án, Đúng / Sai, Nối cặp, Sắp
  xếp) không sửa tay được từng bài; đáp án sai thì dùng Sửa đáp án (dưới đây).
* Trang chấm (rà UI 2026-12-03): mỗi câu lưu riêng không tải lại trang
  (`assessment-grading.js`; `grade()` trả JSON khi được hỏi JSON); trang đọc lại
  phần Tóm tắt và câu vừa lưu, điều đang gõ ở câu khác giữ nguyên; lỗi 422 hiện
  dưới form của câu. "Chờ chấm · còn N câu" là link tới câu chờ chấm đầu tiên;
  bài không còn câu chờ có nút "Bài tiếp theo chờ chấm" (bài khác đầu tiên của
  tab Chờ chấm của người đó). Form Sửa điểm của câu tự chấm gập sau link "Sửa
  điểm"; "Sửa đáp án" nằm ở đầu câu, cạnh điểm.
* **Sửa đáp án sau khi đã thi** (ADR-0036 Amendment 1.8, D9.6): quản trị và người
  tạo đề bấm "Sửa đáp án" trên một câu tự chấm ở tab Thống kê hoặc trang bài
  làm, ghi lý do, chọn **Đổi đáp án đúng** (Một / Nhiều đáp án, Đúng / Sai: chọn
  lại trong các lựa chọn đã chụp; Đáp án ngắn, Điền chỗ trống: thêm đáp án chấp
  nhận, ô chọn thì chọn lại) hoặc **Cho điểm tất cả** (mọi dạng tự chấm, gồm Nối
  cặp, Sắp xếp và Đúng / Sai chụp trước đợt 2). Phiên bản đề không đổi: bản sửa
  lưu ở `core_assessment_version_question_corrections`, đáp án hiệu lực là bản
  sửa hiện hành (`AssessmentKeyCorrectionService::effective()`, mọi chỗ chấm và
  hiện đáp án đọc qua `versionQuestions()`). Lưu xong mọi lượt đã nộp của phiên
  bản đó được chấm lại: câu trả lời đổi điểm có thêm bản ghi chấm
  `key_correction` (lần đầu kèm một dòng `system_auto` giữ điểm cũ), tổng điểm,
  đạt / không đạt, điểm chặng và tiến độ khoá học tính lại; điểm giáo viên đã sửa
  tay được giữ. Chấm lại chạy trong yêu cầu tối đa 20 giây, phần còn lại do tác
  vụ `assessment:apply-key-corrections` (mỗi phút). Lượt nộp sau đó chấm theo đáp
  án hiệu lực. Học viên thấy điểm mới, đáp án đã sửa, dòng "Đáp án câu này đã
  được sửa ngày …" (không thấy lý do) và nhận thông báo ở chuông. Câu trong ngân
  hàng không tự đổi. Quay về đáp án gốc bằng một bản sửa mang đáp án gốc.
* Mỗi lần chấm hoặc chấm lại là một bản ghi; một bản ghi hiện hành mỗi câu; tổng
  điểm tính lại từ điểm hiện hành của các câu.
* Điểm chấm tay trong `0..điểm tối đa của câu`, kiểm ở server.
* Câu essay / speaking bỏ trống được hệ thống chấm 0 điểm khi nộp (bản ghi
  chấm `system_auto`), không vào Chờ chấm; người chấm vẫn chấm lại được
  (ADR-0025 D11).
* Câu essay chỉ có tệp (không gõ chữ) không tính là bỏ trống (ADR-0027 D5).
* Giáo viên lưu điểm câu đầu tiên của bài đang chờ chấm mà chưa ai giữ thì tự
  nhận chấm bài đó; giáo viên khác chỉ xem được (ADR-0027 Amendment 1.1). Admin
  và người tạo đề chấm không giữ bài.
* Người chấm (ADR-0027 D1–D3, Amendment 1.2), ba tầng:
  1. Admin của tenant, người tạo đề, người đã cấp ghi danh.
  2. Giáo viên chấm của đề: gán ở danh sách Đề / Bài tập (chọn một hay nhiều
     đề, lọc danh mục rồi chọn tất cả để giao cả loạt; "Thêm vào" hoặc "Thay
     thế") hoặc nút "Giao chấm đề" ở trang đề. Admin mọi đề, người tạo đề đề
     của mình. Không còn gán theo danh mục; lệnh
     `php artisan assessment:copy-category-graders` chép gán danh mục cũ sang
     từng đề (chạy một lần trước khi phát hành).
  3. Người giữ bài: tự "Nhận chấm" hoặc tự nhận khi lưu điểm. Không còn giao
     từng bài; lần giao `assigned` cũ giữ tới khi xong hoặc bỏ người giữ.
* Mỗi bài tối đa một người giữ. Khi đã có người giữ, người chấm tầng 1–2 khác
  chỉ xem; admin và người tạo đề vẫn chấm được. Bỏ người giữ: người giữ bấm
  "Thôi chấm"; admin, người tạo đề bấm "Gỡ người chấm" (hỏi xác nhận; rà UI
  2026-12-03). Điểm đã lưu giữ nguyên. Bài chấm xong thì lần giao chuyển `completed`; người đó vẫn xem
  và chấm lại được bài đó. Admin hoặc người tạo đề cho điểm cuối thì lần giao
  chuyển `released` (2026-11-27).
* Người giữ không còn chấm được (ngừng hoạt động, mất quyền `assessment.grading`)
  được hệ thống trả bài trước khi người khác xem danh sách, mở bài, nhận chấm
  hay lưu điểm, nên không chặn giáo viên khác (2026-11-27).
* Danh sách bài làm có cột Người chấm và bộ lọc theo người chấm; giáo viên ở tab
  Chờ chấm mặc định thấy "Của tôi và chưa ai nhận". Hai tab khác việc (rà Kết quả
  2026-12-09): **Tất cả bài làm** là sổ kết quả, mới nộp trước (bài đang làm cuối);
  **Chờ chấm** là danh sách việc, nộp trước chấm trước. Bộ lọc Trạng thái của tab
  Tất cả dùng đúng chữ của cột: Đang làm, Chờ thi Nói (khi đã dùng chặng Nói hẹn
  giờ), Chờ chấm, Đã chấm, Chấm tự động; file Excel ghi cùng chữ và để trống Điểm,
  % của bài thi tổ hợp chưa chấm xong (vẫn ghi Điểm tối đa). Ô Điểm luôn hai
  dòng: điểm, rồi "15,79% · Tạm tính" hoặc Đạt / Chưa đạt; số thập phân dấu phẩy
  như trang học viên. Danh sách đề có cột Người
  chấm (số giáo viên, "Chưa có"; nhãn cảnh báo chỉ ở đề đã xuất bản, đề nháp ghi
  chữ thường; bài thi tổ hợp ghi "—" vì chấm ở đề thành phần — rà lại 2026-12-07). Popup Giao chấm xếp giáo viên đang giữ ít bài
  lên trước và ghi số đề đã chọn mỗi người đang chấm.

Khi có AI (sau này), quy tắc của ADR-0003 áp dụng: AI chỉ là đề xuất, giáo viên
quyết. Rubric chụp vào phiên bản đề khi xuất bản (ADR-0026 D4, sửa ADR-0003);
câu có rubric: điểm câu = tổng điểm tiêu chí ÷ tổng rubric × điểm của câu.

## Xếp loại (ADR-0036 Amendment 1.22, D9.8)

* Đề (cả ba chế độ) và Bài thi tổ hợp có mục **Xếp loại** cuối form cài đặt: một
  công tắc, bật thì hiện các dòng "Từ điểm → Xếp loại" (2–20 dòng, dòng đầu từ 0,
  "Từ điểm" tăng dần, nhãn tối đa 50 ký tự, không trùng). Dán được hai cột từ
  Excel; **Chép thang từ đề khác** liệt kê đề có thang mà người soạn sửa được.
  Mỗi dòng ghi % tương ứng với điểm tối đa của bản nháp. Tab Thông tin của đề ghi
  thang trên một dòng ("Kém từ 0 · Khá từ 6,5 · …").
* Xếp theo **điểm tổng** (bài thi tổ hợp: tổng đã Cộng / Trung bình và làm tròn).
  Lượt làm nhận nhãn của dòng có "Từ điểm" lớn nhất không vượt điểm tổng
  (`GradeScale::label`).
* Thang chụp vào phiên bản (`grade_scale`); sửa thang là thay đổi chưa xuất bản.
  Xuất bản chặn khi "Từ điểm" của dòng cuối vượt điểm tối đa của phiên bản.
* `core_assessment_attempts.grade_label` ghi ở cùng chỗ ghi Đạt
  (`AssessmentAttemptService::recalculate`, `AssessmentCompositeAttemptService`):
  chỉ khi đã chấm xong; lượt con của chặng không có nhãn; chặng liệt vẫn giữ nhãn.
  Lượt làm cũ giữ nhãn theo phiên bản của nó.
* Nơi hiện: cột Xếp loại ở danh sách bài làm (khi trang có nhãn hoặc đề đã lọc có
  thang) và ô lọc Xếp loại khi đã chọn một đề; trang bài làm (quản trị, giáo viên);
  Thống kê có bảng **Phân bố xếp loại** theo điểm chính thức; cột Xếp loại trong
  Excel kết quả (sau cột Kết quả); trang lượt giao dưới điểm chính thức. Học viên
  thấy nhãn dưới điểm ở trang kết quả, trên thẻ đề (từng lượt và điểm chính thức)
  và Kết quả học tập, chỉ khi điểm được hiện theo cách hiện kết quả.
* Xếp loại không đổi Đạt, tiến độ khoá học hay điểm chính thức.
* **Xem thang** (D9.8.12): link cạnh nhãn ở trang bài làm, cạnh Phân bố xếp loại
  ở Thống kê và ở mục Xếp loại của trang lượt giao; popup chỉ xem
  (`assessments/quizzes/partials/grade-scale-view`) hiện thang của phiên bản, tô
  dòng của bài đang xem. Nút **Sửa thang trong cài đặt đề** chỉ cho quản trị và
  tác giả đề, dẫn tới `?tab=info#grade_scale` (form cài đặt tự mở ở mục Xếp loại).

---

# Roles And Experience

| Vai trò | Quyền |
|---|---|
| `customer_admin` | Quản lý danh mục; xem, sửa mọi câu hỏi, ngữ liệu, tiêu chí chấm, đề, ghi danh, kết quả của tenant; chấm mọi bài |
| `teacher` | Xem, sửa câu hỏi, ngữ liệu, tiêu chí chấm, đề do mình tạo (không đổi người tạo); xem, dùng ra đề và nhân bản câu hỏi, ngữ liệu chia sẻ cho cả trung tâm hoặc cho mình, nhân bản đề chung (ADR-0040, ADR-0041); dùng thêm tiêu chí chấm, đề được chia sẻ cho cả trung tâm hoặc cho mình (ADR-0041 D9); chọn danh mục; giao đề của mình và đề chung cho lớp mình dạy và học viên của lớp đó (Lượt giao, Amendment 1.12); chấm bài thuộc đề mình tạo hoặc ghi danh mình cấp, bài của đề mình được giao chấm, bài mình giữ; giao chấm đề mình tạo; nhận chấm; là giám khảo của ca hỏi thi được phân (hỏi, chấm, ghi vắng). Soạn và giao cần quyền `assessment.authoring`, chấm cần `assessment.grading` (ADR-0033); giáo viên chỉ có quyền soạn mở bài làm của đề mình thì chỉ xem. Từ Amendment 1.12 (2026-12-02): giáo viên của lớp thấy và chấm bài của lượt giao cho lớp mình, người giao thấy bài của lượt giao mình tạo, dù đề do ai tạo |
| `student` | Xem danh sách đề *Mở đăng ký*, tự đăng ký; nhận bài được giao (Lượt giao) và Quiz trong khoá học; làm bài, đặt lịch chặng Nói hẹn giờ, xem "Đề thi của tôi" và kết quả của chính mình |
| Khách | Xem danh sách đề *Mở đăng ký* (chỉ thông tin giới thiệu) |

Khu quản trị: mục **Kiểm tra** trên left menu ở `/admin/assessments` và
`/teacher/assessments`, xếp theo luồng việc (ADR-0036 Amendment 1.21, 2026-12-09):
**Ngân hàng câu hỏi** (tab Câu hỏi | Ngữ liệu | Tiêu chí chấm), Đề / Bài tập,
Giao bài (tab Lượt giao | Ghi danh), Kết quả & Chấm bài (tab Tất cả bài làm |
Chờ chấm | Lịch hỏi thi khi đã dùng chặng Nói hẹn giờ | Thống kê), cuối cùng
**Danh mục** (chỉ quản trị; dùng chung cho câu hỏi, ngữ liệu, tiêu chí chấm, đề
và phạm vi chấm). Địa chỉ từng trang giữ nguyên; trang con đánh dấu mục menu chứa
nó. Học viên dùng mục **Assessments** trên website tenant; không có portal học
viên riêng.

"Bài kiểm tra của tôi" (trước 2026-12-02 là "Đề thi của tôi"; ADR-0036 Amendment
1.11, D12.3) gộp vào tab **Bài thi của tôi** (`/my-courses?tab=exams`) từ
2026-12-15; `/assessments/my` chuyển hướng sang đó. Kết quả từng lượt của một đề
ở Lịch sử làm bài (`/assessments/registrations/{id}/history`). Menu học viên giữ
nguyên 8 mục theo Guardrails. Trang làm bài và kết
quả nằm dưới `/assessments/attempts/{id}`; mục Assessments trên menu vẫn được
đánh dấu đang chọn.

Rà phía học viên 2026-12-06:

* "Bài kiểm tra của tôi" xếp đề còn làm được (ghi danh `active`, lượt giao chưa
  huỷ) trước, hạn gần nhất trước, không hạn sau cùng; các đề còn lại giữ thứ tự
  cũ (hết lượt, rồi trạng thái khác; mới đăng ký trước). 10 thẻ một trang
  (`AssessmentLearnerController::MINE_PER_PAGE`). Liên kết của thông báo lượt
  giao là `/assessments/my?assignment={id}#assignment-{id}`: trang tự mở đúng
  trang chứa thẻ đó.
* Thẻ có từ 2 lượt đã nộp trở lên ghi **Điểm chính thức** (D9.7, tính trên các
  lượt được xem điểm; Luyện tập không có).
* Lượt chờ chấm ghi "Chờ chấm · — / tổng", không ghi điểm tạm tính như điểm
  thật. Trang kết quả (cả Bài thi tổ hợp) hiện "— / tổng" và dòng "Tạm tính X
  điểm từ câu đã chấm; còn N câu chờ giáo viên chấm".
* Lượt giao đã huỷ: thẻ mang nhãn "Lượt giao đã huỷ" và "Lượt giao này đã bị
  huỷ." (kể cả ghi danh đã hết lượt), không ghi giờ đóng, không bảo "báo giáo
  viên".

---

# Media Integration

Media Domain sở hữu file thật của câu hỏi, ngữ liệu và ghi âm Speaking.
Assessment chỉ lưu `media_file_id` và ghi `media_file_usages`
(`assessment_question`, `assessment_passage`, `assessment_quiz`,
`assessment_quiz_version`, `assessment_answer`). Phiên bản đề giữ usage riêng để
file không bị xoá khi tác giả gỡ khỏi câu hỏi.

**Ảnh bìa của đề** (ADR-0036 Amendment 1.24, D3.1, 2026-12-14): đề đơn và Bài thi
tổ hợp có tối đa một ảnh bìa, usage `assessment_quiz` / `cover_image`
(`AssessmentQuizCoverService`). Ô Ảnh bìa ở form đề (dưới Giới thiệu): tải lên, chọn
từ Thư viện, bỏ ảnh; ảnh mới được tải xong mới gỡ ảnh cũ. Ảnh không chụp vào phiên
bản: đổi có hiệu lực ngay, không đánh dấu chờ xuất bản lại. Thẻ đề ở trang Bài thi,
tab Bài thi của tôi và hàng đề ở Bài kiểm tra của tôi hiện ảnh `ready` (phủ khung, `alt` rỗng), không có thì giữ
biểu tượng chung. Xoá đề gỡ usage; nhân bản đề mang ảnh theo khi người nhân bản
dùng được Media đó. Thư viện Media ghi đề ở "Dùng ở", mở trang đề.

Ảnh, audio của câu hỏi và ảnh, audio, video của ngữ liệu được tải lên trong form
hoặc chọn từ Thư viện Media (bộ chọn chung của ADR-0021: admin chọn mọi file của
tenant, giáo viên chỉ file của mình hoặc được chia sẻ). Server kiểm file chọn
(cùng tenant, đúng loại, `ready`, quyền dùng) trước khi lưu; chọn file khác thì
chỉ gỡ usage, không xoá file của thư viện.

File tải lên trong form mang tên là đầu đề bài ở dạng chữ trên một dòng (bỏ dấu
định dạng, `[[image:n]]`; ô trống thành `(1) ____`; hàng bảng cách nhau bởi ` / `),
thêm "— Ảnh n" cho ảnh đề bài
và "— B" cho ảnh lựa chọn. Cột "Dùng ở" của Thư viện gọi câu hỏi theo cùng cách
(rà Câu hỏi 2026-12-04).

Từ ADR-0036 D7 (2026-11-27) một câu có tối đa 5 ảnh dưới đề bài (mỗi file một
lần) và mỗi lựa chọn có thể kèm một ảnh (`media_file_id` của lựa chọn); lựa chọn
chỉ có ảnh cũng hợp lệ. Câu giữ một usage `image` cho mỗi file nó hiện, chỉ gỡ
khi không còn ô ảnh hay lựa chọn nào dùng file đó. Xuất bản chờ ảnh lựa chọn
`ready` như ảnh đề bài và chụp ảnh vào `options_snapshot`. Form sửa câu mở được
khi ảnh lựa chọn chưa `ready` (ghi "Ảnh đang xử lý") hoặc `failed` ("Ảnh lỗi");
ảnh lựa chọn chỉ nhận jpg, jpeg, png, gif, webp, và tệp thay bị từ chối thì ảnh
cũ giữ nguyên (sửa 2026-12-02; test `AssessmentFormattedContentTest`).

Đề bài, lựa chọn, giải thích, đáp án mẫu và nội dung ngữ liệu soạn trong form là
văn bản có đánh dấu (`content_format = markup`): đậm, nghiêng, gạch chân, chỉ số
trên / dưới, công thức LaTeX và hoá học, có thanh công cụ và Xem trước. Lưu dạng
chữ, không lưu HTML; khi hiện mới đổi sang HTML (`AssessmentMarkup`), công thức
vẽ bằng KaTeX + mhchem ở trình duyệt. Từ đợt 3E (ADR-0036 Amendment 1.6,
2026-11-28): nút Công thức mở popup soạn công thức trực quan (MathLive, tải khi
mở lần đầu; KaTeX không vẽ được thì không chèn); nút Bảng (đề bài, giải thích, đáp án mẫu, nội
dung ngữ liệu) và Ảnh (đề bài, nội dung ngữ liệu) chèn hoặc sửa khối tại con trỏ.
Bảng và Ảnh luôn bấm được (rà UI 2026-12-03): con trỏ đang ở ô không nhận khối
(ví dụ ô lựa chọn) thì khối vào ô nhận khối dùng gần nhất (vị trí con trỏ cũ),
không có thì vào đề bài / nội dung ngữ liệu. Popup Ảnh, Bảng, Công thức có dòng nói chỗ sẽ
chèn ("Chèn vào Câu hỏi, sau: “…”", đầu / cuối ô, hoặc "Sửa phần đang chọn");
chèn xong đoạn vừa chèn được bôi chọn, phím gõ tiếp hay Backspace không ghi đè
nó, nút công cụ bấm tiếp coi con trỏ ở sau nó.
Popup Ảnh ("Chèn ảnh vào nội dung", Owner 2026-12-03) hiện chính các ảnh đang
có trong mục Tệp bên dưới để bấm chọn, đánh dấu "Đã chèn" ở ảnh đã dùng; nút
"Tải ảnh lên" trong popup đưa tệp vào ô ảnh trống kế tiếp và chọn luôn ảnh đó.
Xem trước vẽ ảnh thật của ô ảnh đó, kể cả ảnh vừa chọn chưa lưu (rà Câu hỏi
2026-12-04); ô chưa có hình (đang xử lý) giữ khung "Ảnh n". Ảnh của lựa chọn nằm cuối hàng
của lựa chọn như trang làm bài; lựa chọn chỉ có ảnh không ghi "(trống)".
Popup Công thức: Enter chèn, Esc đóng popup, không có bàn phím ảo của MathLive
(bảng ký hiệu thay thế). Từ 2026-12-03 (Owner) thanh công cụ chỉ còn một nút
Công thức (bỏ cả nút x², x₂: số mũ và chỉ số dưới dùng xⁿ, xₙ trong popup; chữ
cũ có `^{…}`, `_{…}` vẫn hiện đúng) và popup không còn nút Trực quan / LaTeX: nút H₂O trong bảng ký hiệu
chuyển ô soạn sang LaTeX để viết `\ce{…}`, công thức `\ce` hay công thức trình
soạn trực quan không đọc được tự mở ở ô LaTeX có xem trước, xoá hết thì quay lại
soạn trực quan. Popup rộng 960px; công thức dài cuộn ngang trong ô soạn theo
con trỏ, không làm popup giãn. Popup Bảng: Enter xuống ô dưới, dán được khối ô chép
từ Excel / Word, thu nhỏ bảng không mất chữ đã gõ, bảng trống không chèn được
(rà UI 2026-12-03).
Ảnh đã đặt bằng `[[image:n]]` hiện giữa chữ và không hiện lại bên dưới; ảnh chưa
đặt hiện dưới đề bài (câu Điền chỗ trống: dưới đề có ô điền). Ảnh đã đặt mà Media
còn đang xử lý hiện ô chờ "Ảnh n · đang xử lý". Lưu bị chặn khi chữ trỏ tới ảnh
chưa có. Ngữ liệu có tối đa 5 ảnh. Nội dung cũ và nhập Excel là `plain`, hiện
y như gõ; mở nội dung `plain` trong form thì các dấu đặc biệt được thêm `\` để
lưu lại vẫn hiện như cũ. Cú pháp: [core_assessment_question_contents.md](../database/assessment/core_assessment_question_contents.md).

File tải lên được Media kiểm sau khi câu hỏi / ngữ liệu đã lưu. Khi **tạo mới**
mà Media từ chối file, câu hỏi / ngữ liệu vừa tạo bị xoá lại và form báo lỗi:
popup vẫn mở nên giữ lại sẽ sinh bản trùng ở lần bấm lưu sau. Khi **sửa**, các
trường đã lưu được giữ và media cũ không đổi (2026-11-26).

Tệp bài tự luận (ADR-0027 D5): câu essay bật "Cho nộp tệp"
(`allow_file_answer`, chụp vào `question_snapshot` khi xuất bản). Học viên tải
tối đa 3 tệp mỗi câu khi bài còn mở, mỗi tệp gửi ngay khi chọn và xoá được;
tệp không còn dùng thì bị xoá. Định dạng: JPG, PNG, WEBP (Media `image`), HEIC /
HEIF (Media `other`, vì tập `image` của LF-Media không có HEIC và trình duyệt
thường không hiển thị được), PDF, DOCX (Media `document`); controller kiểm cả
extension và MIME. Gắn `core_assessment_answer_files` với `file_role =
essay_attachment` và usage `assessment_answer` / `attachment`. Người chấm thấy
ảnh ngay trên trang chấm, mở PDF / DOCX / HEIC qua URL ký; học viên thấy tệp
của mình trên trang kết quả. Không OCR, trích xuất hay AI trên tệp này
(ADR-0018).

Tệp chỉ có link khi Media `ready` (quét virus xong). Quét chạy sau khi tải lên,
nên trang làm bài hiện "đang kiểm tra an toàn" rồi tự hỏi lại danh sách tệp của
câu (`GET /assessments/attempts/{id}/files/{questionId}`, 2 giây một lần, tối đa
30 lần) cho tới khi tệp có link. Đường này chỉ trả tệp của chính học viên, chỉ
cho câu được nộp tệp và chỉ khi bài còn mở (đã đóng thì 409 như lưu câu trả lời).

Trang kết quả của học viên và trang chấm chỉ hiện chú thích màu (xanh = đáp án
đúng, đỏ = chọn sai) khi đề có câu lựa chọn; đề chỉ có tự luận / nói thì không.

---

# Course Integration

Đề gắn vào khoá học qua hoạt động `quiz` của Course Template theo
[ADR-0032](../adr/ADR-0032-Course-Quiz-Activity.md) (đã triển khai). Gói đề chưa
có.

* **Chọn đề** (Owner 2026-11-10): popup lọc / chọn, chỉ đề `published` của
  tenant; giáo viên chỉ thấy đề mình tạo, admin thấy mọi đề. Đề Luyện tập không
  chọn được (ADR-0036 D3); Bài thi tổ hợp đã xuất bản chọn được như đề đơn
  (ADR-0032 Amendment 1.3).
* **Xuất bản khoá** (ADR-0032 D1) chốt phiên bản hiện hành của đề vào Version
  Activity. Xuất bản bị chặn khi đề không dùng được (nháp, lưu trữ, chưa có phiên
  bản, Luyện tập), khi hoạt động Quiz là bài học thử, hoặc khi quy tắc hoàn
  thành là "đạt" mà đề đặt cách hiện kết quả "Không cho học viên xem"
  (`CourseTemplatePublishGraphValidator`). Đề xuất bản lại không đổi khoá đã
  xuất bản.
* **Nguồn quyền là Enrollment** (ADR-0032 D2): lượt làm trong khoá có
  `enrollment_id` và `version_activity_id`, không dùng ghi danh, không hiện ở "Đề
  thi của tôi"; số lượt theo `max_attempts` của phiên bản đã chốt.
* **Hoàn thành hoạt động** (ADR-0032 D3) do Course quyết từ bằng chứng đánh giá:
  lấy lượt `graded` có điểm phần trăm cao nhất, "đạt" so với ngưỡng của hoạt
  động, không dùng điểm đạt của đề. Certificate tự quyết eligibility.

Thanh toán / bán đề (sau này) dùng chung luồng đơn hàng và thanh toán với khoá
học; Assessment không có cổng thanh toán riêng.

---

# AI Integration

## Tạo đề từ ảnh, tệp ([ADR-0046](../adr/ADR-0046-Assessment-Question-Capture.md))

* Nút **Tạo đề từ ảnh, tệp** ở Đề / Bài tập và Ngân hàng câu hỏi, chỉ hiện khi trung tâm
  đã được bật (`assessment:capture-enable`) và người dùng có quyền `assessment.authoring`.
  Route `{admin|teacher}.assessments.quizzes.captures.*`, URL `…/assessments/quizzes/captures`.
* Người soạn chụp hoặc chọn tối đa 20 ảnh (đổi thứ tự, xoay, bỏ được), hoặc tải một PDF,
  DOCX và chọn khoảng trang; đọc trong hàng đợi (`RunAssessmentCapture`).
* AI đọc thành câu chờ duyệt ở `core_assessment_capture_items`, chưa phải câu hỏi. Lượt gọi
  thứ hai giải lại mà không thấy đáp án lượt đầu; lệch thì câu mang nhãn **Kiểm lại đáp án**.
* Màn duyệt đặt trang gốc cạnh câu: **Nhận**, **Nhận và sửa**, **Bỏ** (khôi phục được), chỉnh
  khung hình cắt từ trang, **Nhận các câu không có nhãn**. Nhận thì câu vào ngân hàng của người
  soạn: đủ đáp án là Sẵn sàng, thiếu là Nháp.
* **Tạo đề nháp** ghép các câu đã nhận ở trạng thái Sẵn sàng theo thứ tự trang và đóng lần nạp.
  Đề ở dạng Nháp, xuất bản như mọi đề khác.
* Chỉ người tạo lần nạp thấy và thao tác được. Tệp, ảnh trang và câu chưa nhận xoá sau 7 ngày
  không sửa (`assessment:capture-prune`).
* **Soạn câu mới** (D8) dùng cùng màn: người soạn chọn số câu theo mức độ nhận thức (tổng tối
  đa 40), dạng câu và ghi chú; AI chỉ dùng kiến thức trên trang. Mỗi câu có **Căn cứ trên
  trang** ở màn duyệt.

## AI tạo câu tương tự ([ADR-0046](../adr/ADR-0046-Assessment-Question-Capture.md) D9, D10)

* Nút **AI tạo câu tương tự** ở trang nhóm câu (`questions?variant_of=<id>`) và tab Câu hỏi của
  đề Luyện tập, Bài tập có câu cố định. Trung tâm đồng ý riêng cho mục đích
  `assessment_question_variant`. Route `…quizzes.captures.similar`, `…similar.store`.
* Chọn số câu mỗi câu gốc (1–5), cách đổi và ghi chú; trên đề mặc định chỉ vị trí chưa có câu
  tương đương. Mỗi lần tối đa 60 câu; mỗi 5 câu tính 1 trang của hạn mức.
* Bỏ qua câu Nói, câu có ảnh hay âm thanh, câu của ngữ liệu và câu người soạn không được sửa.
* Màn duyệt đặt câu gốc cạnh câu mới. **Nhận** đưa câu vào nhóm câu tương đương với điểm, danh
  mục, độ khó của câu gốc; **Nhận, để Nháp** giữ ở Nháp. Đề đã xuất bản chỉ dùng câu mới từ
  lần xuất bản sau.
* Mã: `CaptureOriginals`, `CaptureNormalizer::variants`, `AssessmentQuestionService::saveVariant`.

Các việc khác của AI (gợi ý chấm, nhận xét) chưa có. Khi làm, AI chỉ đề xuất, giáo viên
quyết định cuối; lưu provider / model / prompt version (ADR-0003, ADR-0017).

---

# Track Integration

Track Domain có thể ghi raw events (bắt đầu, nộp, chấm xong). Assessment giữ
business records; Track không thay Attempt, Answer hoặc Grading.

---

# Database Namespace

```text
core_assessment_*
```

Bảng giai đoạn 1 và bảng hoãn: xem
[database/assessment/README.md](../database/assessment/README.md).

---

# Design Rules

1. Mọi Assessment business data có `customer_id`; khoá ngoại nội bộ dùng khoá kép
   `(id, customer_id)`.
2. Cross-domain references cùng tenant.
3. Assessment là Evaluation Domain, không phải Course Domain.
4. Học viên chỉ làm bài trên phiên bản đề đã xuất bản, không bao giờ trên bản
   nháp.
5. Phiên bản đề và câu đã đóng băng không bao giờ thay đổi.
6. Mỗi lần làm bài có đúng một nguồn quyền: ghi danh vào đề (tự đăng ký hoặc
   Lượt giao), Enrollment của khoá học (ADR-0032 D2), hoặc chặng của một lượt làm
   Bài thi tổ hợp (lượt làm con, ADR-0036 D5).
7. Câu trả lời thuộc lần làm bài và câu của đúng phiên bản.
8. Chấm, giờ làm bài, số lượt do server quyết; không tin dữ liệu chấm từ client.
9. Đáp án đúng không gửi cho học viên trước khi lần làm bài kết thúc.
10. File thật thuộc Media Domain.
11. AI (khi có) chỉ là đề xuất; rubric chấm và xem lại chỉ đọc snapshot trong
    phiên bản đề.
12. Bằng chứng Assessment không tự quyết Course completion / certificate.
13. Course Activity Progress là source of truth cho activity completion.
14. Cross-domain effect dùng Evidence / Event / Request; Domain đích tự quyết.

---

# Implementation Status

Cập nhật 2026-11-30.

| Phần | Trạng thái |
|---|---|
| Danh mục, câu hỏi (mọi dạng), ngữ liệu, media câu hỏi | Đã làm |
| Đề / bài tập: nháp, ghép câu, phần, xuất bản phiên bản | Đã làm |
| Ghi danh: học viên tự đăng ký; admin / giáo viên cấp (đến đợt 4, sau đó qua Lượt giao) | Đã làm |
| Học viên: danh sách đề, "Đề thi của tôi", làm bài có đồng hồ, tự lưu, ghi âm Speaking, nộp, kết quả theo `show_result_mode` | Đã làm |
| Tự chấm câu khách quan; giáo viên chấm essay / speaking, chấm lại | Đã làm |
| Media Library: tên và liên kết cho bản ghi âm, phiên bản đề | Đã làm |
| Chọn ảnh / audio / video từ Thư viện Media cho câu hỏi và ngữ liệu | Đã làm |
| Hết giờ: trình duyệt tự nộp; server đóng lần làm bài quá hạn khi đọc (`submit_reason = timeout`, ân hạn `assessment.deadline_grace_seconds`) | Đã làm |
| Kiểm chứng trình duyệt phía giáo viên | Đã làm (trừ nghe bài nói thuộc đề giáo viên) |
| Micro thật, Safari / iOS | Chưa |
| Nhập / Xuất Excel câu hỏi, tab Thống kê | Đã làm; đủ dạng câu, ngữ liệu, ảnh và âm thanh qua .zip (ADR-0036 Amendment 1.23) đã làm 2026-12-10; Xuất kèm tệp bỏ 2026-12-11 (test `AssessmentExcelFullImportTest`) |
| Tiêu chí chấm (ADR-0026): trang quản lý, chọn trong câu hỏi, chụp khi xuất bản, chấm từng tiêu chí, học viên xem điểm tiêu chí | Đã làm |
| Phân công chấm (ADR-0027 D1–D4, Amendment 1.1–1.2): giao chấm theo đề ở danh sách Đề / Bài tập (nhiều đề một lần), Nhận chấm, tự nhận khi lưu điểm, Trả lại, cột và bộ lọc Người chấm | Đã làm |
| Nộp tệp cho câu tự luận (ADR-0027 D5): "Cho nộp tệp" trong form và Excel, tải / xoá tệp khi làm bài, xem tệp khi chấm và ở kết quả | Đã làm |
| Ghép tự động khi soạn (ADR-0025 D6a): bảng kỹ năng × độ khó, bản xem trước, báo ô thiếu | Đã làm |
| Ghép tự động và Excel câu hỏi theo bộ khung (ADR-0036 D6, D11.2): trục bảng, chỉ tiêu dạng câu của phần, cột file mẫu / xuất, đọc theo tên cột, Thang THPT mặc định khi nhập | Đã làm 2026-11-27, bỏ bởi Amendment 1.16 (không đổi schema; test `AssessmentQuizAutoTest`, `AssessmentQuestionImportTest`) |
| Bộ khung theo danh mục, form tự đổi; bỏ "Đang soạn cho", "Trung tâm dạy gì?", bộ khung mặc định; tab Bộ khung chỉ để xem (ADR-0036 Amendment 1.10, D6.10–D6.11, thay Amendment 1.9) | Đã làm 2026-12-02, Bộ khung bỏ bởi Amendment 1.16 cùng ngày (migration `2026_12_02_000100_drop_assessment_user_preferences`; test `AssessmentModesFrameworksTest`, `AssessmentQuestionImportTest`) |
| Gom luật sáu dạng câu về `QuestionTypes` (ADR-0036 D1.2), không đổi hành vi | Đã làm 2026-11-27 |
| Nội dung có định dạng và công thức, 5 ảnh dưới đề bài, ảnh trong lựa chọn (ADR-0036 D7) | Đã làm 2026-11-27 (migration `2026_11_27_000200_add_assessment_formatted_content_and_images`) |
| Đợt 2 (ADR-0036 D8, D9): Đúng / Sai nhiều ý, Đáp án số, Điền chỗ trống, Nối cặp, Sắp xếp, điểm từng phần, mức độ nhận thức, sửa điểm câu tự chấm | Đã làm 2026-11-27 (database docs Amendment D8–D9; migration `2026_11_27_000300_add_assessment_question_types_and_partial_scoring`; test `AssessmentPartialScoringTest`) |
| Đợt 3 (ADR-0036 D3, D6, D10, D11): bộ khung, ba chế độ Bài tập / Đề thi / Luyện tập, mẫu đề, nhân bản đề, số lần nghe, lời thoại, giới hạn tự luận và ghi âm, kiểm tra từng câu khi Luyện tập | Đã làm 2026-11-27 (database docs Amendment D3–D11; migration `2026_11_27_000400_add_assessment_modes_frameworks_and_templates`, kiểm trên MariaDB 11.4; test `AssessmentModesFrameworksTest`) |
| Đợt 4 (ADR-0036 D4): Lượt giao cho lớp / học viên chọn tay, giờ mở, hạn nộp / giờ đóng, khoá khi hết hạn, ghi danh tạo muộn, Nộp muộn, tab Ghi danh \| Lượt giao; thay "Cấp cho học viên" | Đã làm 2026-11-27 (database docs `core_assessment_quiz_assignments`, Amendment D4; migration `2026_11_27_000500_create_assessment_quiz_assignments`, kiểm trên MariaDB 11.4; test `AssessmentAssignmentTest`) |
| Đợt 5 (ADR-0036 D5): Bài thi tổ hợp — chặng cố định / tự chọn, điểm quy đổi, xuất bản chốt phiên bản đề thành phần, đồng hồ theo chặng tự chuyển chặng, chấm lượt làm con, Kết quả và Thống kê tách lượt làm con | Đã làm 2026-11-27 (database docs 5 bảng chặng, Amendment D5; migration `2026_11_27_000600_create_assessment_composite_exams`, kiểm trên MariaDB 11.4; test `AssessmentCompositeExamTest`) |
| Đợt 3A (ADR-0036 Amendment 1.2, D10.6–D10.7): trộn thứ tự câu trong từng phần và lựa chọn trắc nghiệm, chốt theo lượt làm; ghi lại và nhắc khi rời trang lúc làm Đề thi | Đã làm 2026-11-27 (database docs Amendment D10.6–D10.7, bảng mới `core_assessment_attempt_leaves`; migration `2026_11_27_000700_add_assessment_shuffle_and_leaves`, kiểm trên MariaDB 11.4; test `AssessmentShuffleAndLeavesTest`; thử trên trình duyệt) |
| Đợt 3B (ADR-0036 Amendment 1.3, D10.8–D10.9): chỉ ghi âm một lần; thời gian chuẩn bị trước khi nói | Đã làm 2026-11-28 (database docs Amendment D10.8–D10.9; migration `2026_11_28_000100_add_assessment_speaking_record_once_and_prepare`, kiểm trên MariaDB 11.4; test `AssessmentSpeakingOnceAndPrepareTest`; thử trên trình duyệt với micro giả lập) |
| Đợt 3C-1 (ADR-0036 Amendment 1.4, D4.7): giao lặp lại theo tuần | Đã làm 2026-11-28 (`core_assessment_assignment_series`, Amendment D4.7 của `core_assessment_quiz_assignments`; migration `2026_11_28_000200_create_assessment_assignment_series`, kiểm trên MariaDB 11.4; tác vụ `assessment:run-assignment-series`; test `AssessmentAssignmentSeriesTest`; thử trên trình duyệt). Nhắc nhở (3C-2) chờ ADR-0037 |
| Đợt 3C-2 ([ADR-0037](../adr/ADR-0037-Notifications.md)): nhắc Lượt giao qua thông báo trong web, chuông ở site học viên | Đã làm 2026-11-28 (`notification_inbox`, Amendment ADR-0037 D4 của `core_assessment_quiz_assignments`; migration `2026_11_28_000300_create_notification_inbox_and_assignment_notify`, kiểm trên MariaDB 11.4; tác vụ `assessment:notify-assignments`, `notifications:prune`; test `AssessmentAssignmentNotificationTest`) |
| Đợt 3D-1 (ADR-0036 Amendment 1.5, D5.9–D5.10): giờ nghỉ giữa chặng, thống kê Bài thi tổ hợp | Đã làm 2026-11-28 (`break_minutes` ở `core_assessment_quiz_stages`, `core_assessment_quiz_version_stages`; migration `2026_11_28_000400_add_assessment_stage_break_minutes`, kiểm trên MariaDB 11.4; test trong `AssessmentCompositeExamTest`) |
| Đợt 3D-2 ([ADR-0032 Amendment 1.3](../adr/ADR-0032-Course-Quiz-Activity.md)): gắn Bài thi tổ hợp vào khoá học | Đã làm 2026-11-28 (không đổi schema; test trong `AssessmentCompositeExamTest`; thử trên trình duyệt) |
| Đợt 3D-3 ([ADR-0038](../adr/ADR-0038-Assessment-Speaking-Interview-Stage.md)): chặng Nói hẹn giờ — ca hỏi thi, thí sinh đặt lịch, giám khảo hỏi và chấm, vắng, quá hạn, hẹn lại, nhắc lịch | Đã làm 2026-11-28 (`core_assessment_interview_slots`, `core_assessment_interview_bookings`, Amendment ADR-0038 của ba bảng chặng; migration `2026_11_28_000500_create_assessment_interview_stage`, kiểm trên MariaDB 11.4; tác vụ `assessment:notify-interviews`; test `AssessmentInterviewStageTest`) |
| Đợt 3E (ADR-0036 Amendment 1.6): trình gõ công thức trực quan, bảng, ảnh xen giữa chữ, ngữ liệu 5 ảnh | Đã làm 2026-11-28 (không đổi schema; snapshot `media` thêm `sort_order`; thư viện MathLive; test trong `AssessmentFormattedContentTest`; thử trên trình duyệt) |
| Gắn đề và Bài thi tổ hợp vào khoá học ([ADR-0032](../adr/ADR-0032-Course-Quiz-Activity.md), Amendment 1.3) | Đã làm |
| ADR-0036 Amendment 1.7 (D4.8–D4.11): giờ công bố đáp án của Đề thi được giao, Giờ đóng bắt buộc, tự đăng ký một lần, Đề thi không vừa Mở đăng ký vừa được giao, ghi chú đã làm trước đó | Đã làm 2026-11-30 (không đổi schema; test `AssessmentAssignmentTest`, `AssessmentLearnerTest`) |
| ADR-0036 Amendment 1.8 (D9.6): sửa đáp án của phiên bản và chấm lại | Đã làm 2026-11-30 (`core_assessment_version_question_corrections`, Amendment D9.6 của `core_assessment_gradings`; migration `2026_11_30_000100_create_assessment_version_question_corrections`, kiểm trên MariaDB 11.4; tác vụ `assessment:apply-key-corrections`; test `AssessmentKeyCorrectionTest`) |
| Sửa sau rà soát 2026-11-30: Sắp xếp / Nối cặp chấm theo chữ của mục; dòng cách gõ Đáp án số; mẫu Tốt nghiệp THPT – Ngữ văn đủ 10 điểm; chuỗi giao lặp dừng khi người tạo mất quyền soạn; học viên không nộp được chặng Nói hẹn giờ; trang bài làm cho giáo viên không có quyền chấm | Đã làm (không đổi schema; test trong `AssessmentPartialScoringTest`, `AssessmentModesFrameworksTest`, `AssessmentAssignmentSeriesTest`, `AssessmentInterviewStageTest`, `AssessmentResultGradingTest`) |
| Sửa sau rà soát 2026-12-01: huỷ ghi danh / huỷ Lượt giao đóng chặng Nói hẹn giờ chưa xong và huỷ lịch (ADR-0038 D5.4); ghi danh đã huỷ không đặt ca, không Hẹn lại | Đã làm (không đổi schema; test `AssessmentInterviewStageTest`) |
| Bỏ Bộ khung và Mẫu đề (ADR-0036 Amendment 1.16, D13): form luôn đủ dạng câu, trường phân loại và công cụ; Tạo đề mở thẳng form; nút Tạo bài thi tổ hợp trở lại; Excel đủ cột; Ghép tự động một bảng kỹ năng × độ khó có hàng và cột Chưa ghi | Đã làm 2026-12-02 (không đổi schema; test `AssessmentModesFrameworksTest`, `AssessmentQuizAutoTest`, `AssessmentQuestionImportTest`, `AssessmentAuthoringShortcutsTest`) |
| Gọn module cho người mới (ADR-0036 Amendment 1.11, D12): menu Giao bài, bài thi tổ hợp từ hộp mẫu đề, Lịch hỏi thi hiện khi dùng, chữ "Bài kiểm tra của tôi" và "giao", Xem thử bản nháp, Tạo câu mới ngay trong đề | Đã làm 2026-12-02 (không đổi schema; `draftSnapshot()` dùng chung với xuất bản; test `AssessmentAuthoringShortcutsTest`, `AssessmentNavigationTest`) |
| Giáo viên theo lớp, đề chung, quyền sửa / huỷ lượt giao (ADR-0036 Amendment 1.12, D4.12–D4.14) | Đã làm 2026-12-02 (không đổi schema; test `AssessmentClassTeachersTest`) |
| Huỷ lượt giao / ghi danh dừng bài đang làm (ADR-0036 Amendment 1.13, D4.15) | Đã làm 2026-12-02 (migration `2026_12_02_000200_allow_registration_cancelled_submit_reason`; test `AssessmentAssignmentTest`, `AssessmentInterviewStageTest`) |
| Điểm chính thức khi làm nhiều lượt: lượt cao nhất đã chấm, ở Kết quả học tập, thẻ đề, trang lượt giao, Thống kê (mỗi học viên một lượt), cột "Tính điểm" khi xuất Excel (ADR-0036 Amendment 1.14, D9.7) | Đã làm 2026-12-02 (không đổi schema; `AssessmentAttemptService::official()`; test `AssessmentStatisticsTest`, `AssessmentLearnerTest`, `AssessmentAssignmentTest`) |
| Cộng giờ cho bài đang làm và Cho làm lại (thêm một lượt, hạn riêng) cho từng học viên trên trang lượt giao; trang làm bài theo hạn mới (ADR-0036 Amendment 1.15, D4.16) | Đã làm 2026-12-02 (migration `2026_12_02_000300_add_retake_to_assessment_quiz_registrations`; test `AssessmentStudentActionsTest`) |
| Sửa sau rà soát 2026-12-02 (12 lỗi): mỗi ô Điền chỗ trống một lần trong đề bài (câu cũ có ô lặp vẫn vẽ ô đầu, chỗ sau thành (n) ____); Nối cặp có vế phải trùng chữ chọn được cho cả hai; Kiểm tra (Luyện tập) giữ câu văn của Điền chỗ trống; hết giờ hoặc bấm Nộp: dừng ghi âm, chờ tệp đang gửi tối đa 15 giây; Quiz trong khoá: bài đang làm luôn làm tiếp được dù truy cập vừa đóng (ghi danh khoá huỷ thì không); Đề thi đang mở đăng ký không Sửa lượt giao sang hạn còn hiệu lực, không Cho làm lại, và hạn riêng còn chạy tính là đang giao (D4.10); sửa đáp án: dưới Cho điểm tất cả đáp án là lần Đổi đáp án đúng gần nhất, kết thúc được mà không thêm đáp án (D9.6); ca hỏi thi: đếm chỗ và giờ trùng của giám khảo đọc có khoá, ca đã Hoàn tất / Vắng giữ giờ, ca đang hỏi giữ giám khảo; lượt giao đã huỷ (ghi danh đã hết lượt) không Hẹn lại, close-overdue đóng nốt; xuất bản lại bỏ chặng Nói thì vẫn mở ca cho thí sinh phiên bản cũ đang chờ (`AssessmentInterviewService::interviewStage()`) | Đã làm 2026-12-02 (không đổi schema; test `AssessmentPartialScoringTest`, `AssessmentModesFrameworksTest`, `CourseQuizActivityTest`, `AssessmentStudentActionsTest`, `AssessmentKeyCorrectionTest`, `AssessmentInterviewStageTest`; đã thử trên trình duyệt 2026-12-02, ghi âm lúc hết giờ thử bằng micro giả). Cùng lượt thử: nút Sửa đáp án ở trang Bài làm và Thống kê trước đó không mở hộp (thiếu khung hộp thoại) và lưu xong trang không hiện điểm mới; đã sửa, lưu xong trang tải lại kèm thông báo |
| Năm việc sau rà toàn module lần hai (ADR-0036 Amendment 1.17): người giao đề chung thấy và huỷ ghi danh của lượt giao mình ở tab Ghi danh; mở đăng ký xét phiên bản đã chốt lúc giao; điểm chặng của bài thi tổ hợp hiện khi đáp án còn bị giữ (chỉ đổi tài liệu); chấm câu gõ coi chữ / số toàn chiều rộng và hai cách đặt dấu oa, oe, uy là một | Đã làm 2026-12-04 (không đổi schema; test `AssessmentRegistrationManagementTest`, `AssessmentStudentActionsTest`, `AssessmentLearnerTest`) |
| Đợt 3F (ADR-0036 Amendment 1.20, D5.11–D5.13): bảng quy đổi điểm chặng, cách tính tổng (cộng / trung bình, làm tròn), điểm liệt | Đã làm 2026-12-08 (`score_method`, `score_table`, `eliminatory_score` ở `core_assessment_quiz_stages`, `core_assessment_quiz_version_stages`; `total_method`, `total_rounding` ở `core_assessment_quizzes`, `core_assessment_quiz_versions`; `is_eliminated` ở `core_assessment_attempt_stages`; migration `2026_12_08_000100_add_assessment_composite_scoring`, kiểm trên MariaDB 11.4; test `CompositeScoringTest`, `AssessmentCompositeExamTest`) |
| Menu Kiểm tra theo luồng việc (ADR-0036 Amendment 1.21, D12.6): 5 mục; Ngân hàng câu hỏi gồm tab Câu hỏi, Ngữ liệu, Tiêu chí chấm; Lịch hỏi thi thành tab của Kết quả & Chấm bài; Danh mục cuối menu | Đã làm 2026-12-09 (không đổi route, quyền, schema; test `AssessmentNavigationTest`, `AssessmentAuthoringShortcutsTest`) |
| Xếp loại (ADR-0036 Amendment 1.22, D9.8): thang "Từ điểm → Xếp loại" cho đề và Bài thi tổ hợp, chụp vào phiên bản; nhãn của lượt đã chấm ở Kết quả, Thống kê (Phân bố xếp loại), Excel, lượt giao và trang học viên | Đã làm 2026-12-10 (`grade_scale` ở `core_assessment_quizzes`, `core_assessment_quiz_versions`; `grade_label` ở `core_assessment_attempts`; migration `2026_12_10_000100_add_assessment_grade_scale`, kiểm trên MariaDB 11.4; `GradeScale`; test `AssessmentGradeScaleTest`, `AssessmentCompositeExamTest`) |
| Ảnh bìa của đề (ADR-0036 Amendment 1.24, D3.1): một ảnh cho đề đơn và Bài thi tổ hợp, chọn ở form đề, hiện trên thẻ đề của học viên | Đã làm 2026-12-14 (usage `media_file_usages` `assessment_quiz` / `cover_image`, không migration; `AssessmentQuizCoverService`; test `AssessmentQuizCoverTest`) |
| Ngân hàng chung (ADR-0040): câu hỏi lẻ, ngữ liệu Dùng chung với giáo viên; phạm vi dùng `usable()` tách phạm vi sửa `scoped()`; bật/tắt hàng loạt theo dòng chọn hoặc bộ lọc; nhân bản câu; nhân bản đề chung | Đã làm 2026-12-10 (`is_shared`, `shared_by`, `shared_at` ở `core_assessment_questions`, `core_assessment_passages`; migration `2026_12_10_000300_add_assessment_shared_bank`, kiểm trên MariaDB 11.4; test `AssessmentSharedBankTest`) |
| Chia sẻ ba mức (ADR-0041 Đợt 1): Chỉ mình tôi / Người được chọn / Cả trung tâm cho câu hỏi lẻ, ngữ liệu và Media; thu hồi Media luôn được (thay ADR-0021 D7) | Đã làm 2026-12-11 (`core_assessment_shares`, migration `2026_12_11_000100_create_assessment_shares`, kiểm trên MariaDB 11.4; test `AssessmentSharedBankTest`, `MediaSharingTest`). Đợt 2 (ADR-0041 D9: đề, tiêu chí chấm) đã làm 2026-12-11, migration `2026_12_11_000200_add_quiz_rubric_sharing` (đề đơn đã xuất bản và tiêu chí của quản trị nhận Cả trung tâm); Bài thi tổ hợp theo Amendment 1.2, migration `2026_12_11_000300_share_composite_quizzes`; kiểm trên MariaDB 11.4 |
| Bốc câu mỗi lượt (ADR-0039): Luyện tập, Bài tập lấy câu theo luật Danh mục · Độ khó · Kỹ năng · Số câu · Điểm/câu; kho chụp khi xuất bản, mỗi lượt một bộ ưu tiên câu chưa gặp; Thống kê theo dòng luật | Đã làm 2026-12-10 (`draw_rules` ở `core_assessment_quizzes`, `core_assessment_quiz_versions`; `draw_line` ở `core_assessment_quiz_version_questions`; migration `2026_12_10_000200_add_assessment_draw_rules`, kiểm trên MariaDB 11.4; test `AssessmentDrawRulesTest`) |
| Câu tương đương (ADR-0042): nhóm câu, ngữ liệu cùng dạng ở ngân hàng; phiên bản Luyện tập, Bài tập chụp nhóm, mỗi lượt một câu mỗi vị trí ưu tiên câu chưa gặp; Đề thi dùng câu gốc; Thống kê theo vị trí | Đã làm 2026-12-16 (`variant_of_id` ở `core_assessment_questions`, `core_assessment_passages`; `variant_slot` ở `core_assessment_quiz_version_questions`; migration `2026_12_16_000100_add_assessment_question_variants`, kiểm trên MariaDB 11.4; test `AssessmentQuestionVariantsTest`; xoá nhóm có câu đã dùng bị chặn, Owner chốt D9.1) |
| Tạo đề từ ảnh, PDF, DOCX (ADR-0046): AI đọc thành câu chờ duyệt, người soạn nhận rồi tạo đề nháp | Chép đề đã làm 2026-12-29; Soạn câu mới, AI tạo câu tương tự đã làm 2026-12-30 (`core_assessment_captures`, `core_assessment_capture_items`; migration `2026_12_29_000200_create_assessment_captures`, `2026_12_30_000100_extend_assessment_captures`, kiểm trên MariaDB 11.4; test `AssessmentCaptureTest`, `QuestionCaptureTest`, `assessment-capture.test.mjs`). Cả ba việc đã chạy với OpenAI thật 2026-12-30 |
| Mọi mục "Không có" ở Phạm vi giai đoạn 1 | Chưa làm |

Kiểm chứng: [LF-Assessment-Learner-Regression-Audit](../quality/LF-Assessment-Learner-Regression-Audit.md).

---

# Final Statement

Assessment đo lường kết quả học tập và sinh bằng chứng đánh giá. Module Kiểm tra
gồm: soạn câu hỏi, ghép đề thủ công hoặc tự động, xuất bản phiên bản, ghi danh
và giao bài, làm bài, chấm; đề dùng độc lập hoặc gắn vào khoá học. Phiên bản đề giữ lịch sử bất biến; Media giữ file;
Course và Certificate tự quyết trạng thái của mình khi được tích hợp.

Mọi thay đổi kiến trúc tiếp theo phải qua ADR mới hoặc amendment được Owner chấp
thuận.

---

End of LF-Core-Assessment
