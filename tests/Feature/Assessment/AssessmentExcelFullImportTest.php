<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Support\SimpleXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * Nhập Excel đủ dạng câu (ADR-0036 Amendment 1.23, D7.12): Ngữ liệu rows and their questions in one sheet, and the
 * Ảnh / Âm thanh / Video columns naming files of an uploaded .zip; Xuất kèm tệp writes a .zip that imports again.
 */
class AssessmentExcelFullImportTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments/questions';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments/questions';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const HEADER = ['Dạng câu', 'Đề bài', 'Lựa chọn A', 'Lựa chọn B', 'Đáp án đúng', 'Điểm', 'Ngữ liệu', 'Ảnh', 'Âm thanh', 'Video'];

    private int $customerId;

    private User $admin;

    private User $teacher;

    /** @var list<string> */
    private array $temp = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin');
        $this->teacher = $this->createUser($this->customerId, 'teacher');
    }

    protected function tearDown(): void
    {
        foreach ($this->temp as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    public function test_a_zip_brings_passages_with_their_questions_and_files(): void
    {
        $rows = [self::HEADER,
            ['Ngữ liệu', 'Nội dung bài nghe', '', '', '', '', 'Bài nghe 1', 'tranh.png', 'am-thanh/nghe.mp3', 'clip.mp4'],
            ['Trắc nghiệm một đáp án', 'Câu một', 'Có', 'Không', 'A', '1', 'Bài nghe 1', 'hinh-cau.png', '', ''],
            ['Đúng / Sai', 'Câu hai', '', '', 'Đúng', '1', 'bài nghe 1', '', '', ''],
            ['Sắp xếp', 'Câu lẻ', '', '', "một\nhai\nba", '1', '', '', 'NGHE.mp3', ''],
        ];
        $zip = $this->zip($rows, ['tranh.png' => $this->png(), 'hinh-cau.png' => $this->png(40), 'am-thanh/nghe.mp3' => $this->mp3(), 'clip.mp4' => $this->mp4()]);

        $this->actingAs($this->teacher)->post(self::TEACHER.'/import', ['file' => $zip, 'status' => 'published'], self::AJAX)
            ->assertCreated()->assertJson(['message' => 'Đã nhập 3 câu hỏi. Thêm 1 ngữ liệu.']);

        $passage = DB::table('core_assessment_passages')->first();
        $this->assertSame(['Bài nghe 1', 'Nội dung bài nghe', 'plain', 'published', (int) $this->teacher->id],
            [$passage->title, $passage->content, $passage->content_format, $passage->status, (int) $passage->created_by]);
        $questions = DB::table('core_assessment_questions')->orderBy('id')->get();
        // The title names the passage in any case; its questions keep the order of the rows.
        $this->assertSame([[(int) $passage->id, 1], [(int) $passage->id, 2], [null, null]],
            $questions->map(fn ($q) => [$q->passage_id === null ? null : (int) $q->passage_id, $q->passage_sort_order === null ? null : (int) $q->passage_sort_order])->all());

        $media = DB::table('core_assessment_question_media as m')->join('media_files as f', 'f.id', '=', 'm.media_file_id')
            ->orderBy('m.id')->get(['m.passage_id', 'm.question_id', 'm.media_role', 'f.original_name', 'f.file_type', 'f.uploaded_by']);
        $this->assertSame([
            [(int) $passage->id, null, 'prompt_image', 'tranh.png'],
            [(int) $passage->id, null, 'prompt_audio', 'nghe.mp3'],
            [(int) $passage->id, null, 'prompt_video', 'clip.mp4'],
            [null, (int) $questions[0]->id, 'prompt_image', 'hinh-cau.png'],
            [null, (int) $questions[2]->id, 'prompt_audio', 'nghe.mp3'],
        ], $media->map(fn ($m) => [$m->passage_id === null ? null : (int) $m->passage_id, $m->question_id === null ? null : (int) $m->question_id, $m->media_role, $m->original_name])->all());
        // The same sound twice is one Media file of the importer; every file is in use.
        $this->assertSame(4, DB::table('media_files')->where('uploaded_by', $this->teacher->id)->count());
        $this->assertSame(5, DB::table('media_file_usages')->where('status', 'active')->count());
    }

    public function test_names_and_rows_are_checked_before_anything_is_saved(): void
    {
        $post = fn (UploadedFile $file) => $this->actingAs($this->admin)->post(self::ADMIN.'/import', ['file' => $file, 'status' => 'published'], self::AJAX);
        $row = fn (int $line, string $key, array $replace = []) => __('lf.LF_assessment_question_import_error_row',
            ['row' => $line, 'message' => __('lf.LF_assessment_question_import_error_'.$key, $replace)]);
        $single = fn (string $prompt, string $passage = '', string $image = '', string $video = '') => ['Trắc nghiệm một đáp án', $prompt, 'Có', 'Không', 'A', '1', $passage, $image, '', $video];

        // A file name without a .zip: the whole file is refused.
        $post($this->xlsx([self::HEADER, $single('Câu', image: 'a.png')]))->assertUnprocessable()
            ->assertJsonPath('errors.file.0', __('lf.LF_assessment_question_import_error_media_without_zip', ['count' => 1]));

        // Each row names what is wrong.
        $zip = $this->zip([self::HEADER,
            $single('Câu trước ngữ liệu', 'Bài A'),
            ['Ngữ liệu', 'Nội dung', '', '', '', '', 'Bài A', '', '', ''],
            ['Ngữ liệu', 'Lần hai', '', '', '', '', 'bài a', '', '', ''],
            ['Ngữ liệu', '', '', '', '', '', 'Bài trống', '', '', ''],
            $single('Thiếu tệp', image: 'khong-co.png'),
            $single('Trùng tên', image: 'trung.png'),
            $single('Sai loại', image: 'nghe.mp3'),
            $single('Video ở câu', video: 'clip.mp4'),
        ], ['a/trung.png' => $this->png(), 'b/trung.png' => $this->png(30), 'nghe.mp3' => $this->mp3(), 'clip.mp4' => $this->mp4()]);
        $errors = explode("\n", $post($zip)->assertUnprocessable()->json('errors.file.0'));
        $this->assertSame([
            $row(2, 'passage_missing', ['title' => 'Bài A']),
            $row(4, 'passage_repeat', ['title' => 'bài a', 'row' => 3]),
            $row(5, 'passage_empty'),
            $row(6, 'media_missing', ['name' => 'khong-co.png']),
            $row(7, 'media_ambiguous', ['name' => 'trung.png']),
            $row(8, 'media_kind', ['name' => 'nghe.mp3', 'kind' => __('lf.LF_assessment_question_import_media_image')]),
            $row(9, 'media_video_row'),
        ], $errors);

        // A file no row names, and a .zip without a sheet.
        $post($this->zip([self::HEADER, $single('Câu', image: 'a.png')], ['a.png' => $this->png(), 'thua.png' => $this->png(30)]))->assertUnprocessable()
            ->assertJsonPath('errors.file.0', __('lf.LF_assessment_question_import_error_zip_unused', ['names' => 'thua.png']));
        $post($this->zip(null, ['a.png' => $this->png()]))->assertUnprocessable()
            ->assertJsonPath('errors.file.0', __('lf.LF_assessment_question_import_error_zip_sheet'));

        $this->assertSame(0, DB::table('core_assessment_questions')->count());
        $this->assertSame(0, DB::table('core_assessment_passages')->count());
        $this->assertSame(0, DB::table('media_files')->count());
    }

    public function test_export_with_files_imports_again_as_it_was(): void
    {
        $zip = $this->zip([self::HEADER,
            ['Ngữ liệu', 'Nội dung', '', '', '', '', 'Thư mời', 'tranh.png', 'nghe.mp3', ''],
            ['Đúng / Sai', 'Câu con', '', '', 'Sai', '1', 'Thư mời', '', '', ''],
            ['Nối cặp', 'Nối', '', '', "a = 1\nb = 2\n= 3", '2', '', 'hinh.png', '', ''],
        ], ['tranh.png' => $this->png(), 'nghe.mp3' => $this->mp3(), 'hinh.png' => $this->png(40)]);
        $this->actingAs($this->admin)->post(self::ADMIN.'/import', ['file' => $zip, 'status' => 'published'], self::AJAX)->assertCreated();

        // Xuất Excel names the files; Xuất kèm tệp puts them in a .zip with the sheet.
        $sheet = $this->sheetOf($this->actingAs($this->admin)->get(self::ADMIN.'/export')->assertOk()->getContent());
        $this->assertSame(['Ngữ liệu', 'Thư mời'], [$sheet[1][0], $sheet[1][17]]);
        $this->assertMatchesRegularExpression('/^\d+-tranh\.png$/', $sheet[1][18]);
        $this->assertMatchesRegularExpression('/^\d+-nghe\.mp3$/', $sheet[1][19]);
        $this->assertSame(['Đúng / Sai', 'Thư mời'], [$sheet[2][0], $sheet[2][17]]);
        $this->assertSame(['Nối cặp', "a = 1\nb = 2\n= 3"], [$sheet[3][0], $sheet[3][8]]);

        $response = $this->actingAs($this->admin)->get(self::ADMIN.'/export?files=1')->assertOk();
        $this->assertSame('application/zip', $response->headers->get('Content-Type'));
        $path = $response->getFile()->getPathname();
        $archive = new ZipArchive;
        $archive->open($path);
        $names = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $names[] = $archive->getNameIndex($i);
        }
        $archive->close();
        $this->assertCount(4, $names);
        $this->assertContains($sheet[1][18], $names);
        $copy = tempnam(sys_get_temp_dir(), 'exp').'.zip';
        copy($path, $copy);
        $this->temp[] = $copy;

        // The teacher brings the same back as their own.
        $this->actingAs($this->teacher)->post(self::TEACHER.'/import', ['file' => new UploadedFile($copy, 'xuat.zip', null, null, true), 'status' => 'draft'], self::AJAX)
            ->assertCreated()->assertJson(['message' => 'Đã nhập 2 câu hỏi. Thêm 1 ngữ liệu.']);
        $this->assertSame(3, DB::table('core_assessment_question_media as m')
            ->join('media_files as f', 'f.id', '=', 'm.media_file_id')->where('f.uploaded_by', $this->teacher->id)->count());
        $child = DB::table('core_assessment_questions')->where('created_by', $this->teacher->id)->whereNotNull('passage_id')->first();
        $this->assertSame((int) DB::table('core_assessment_passages')->where('created_by', $this->teacher->id)->value('id'), (int) $child->passage_id);
    }

    // ---- fixtures ----

    /**
     * @param  list<list<string>>|null  $rows  null: no sheet
     * @param  array<string, string>  $files  path in the .zip => content
     */
    private function zip(?array $rows, array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.zip';
        $this->temp[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        if ($rows !== null) {
            $zip->addFromString('cau-hoi.xlsx', SimpleXlsx::write($rows));
        }
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->addFromString('__MACOSX/._tranh.png', 'x');
        $zip->close();

        return new UploadedFile($path, 'ngan-hang.zip', 'application/zip', null, true);
    }

    /** @param  list<list<string>>  $rows */
    private function xlsx(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cau-hoi.xlsx', SimpleXlsx::write($rows));
    }

    /** @return list<list<string>> */
    private function sheetOf(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xl');
        $this->temp[] = $path;
        file_put_contents($path, $content);

        return SimpleXlsx::read($path);
    }

    private function png(int $width = 20): string
    {
        $image = imagecreatetruecolor($width, 10);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function mp3(): string
    {
        return "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x64".str_repeat("\x00", 413), 4);
    }

    private function mp4(): string
    {
        return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 256);
    }

    private function createTenant(string $slug): int
    {
        return DB::table('saas_customers')->insertGetId([
            'name' => $slug, 'slug' => $slug, 'subdomain' => $slug, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createUser(int $customerId, string $role): User
    {
        return User::forceCreate([
            'customer_id' => $customerId,
            'name' => ucfirst(str_replace('_', ' ', $role)).' '.uniqid(),
            'email' => $role.'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }
}
