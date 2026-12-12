<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Support\SimpleXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Nhập / Xuất Excel of Tiêu chí chấm (Owner 2026-12-12): one row per criterion, rows of one name make one rubric, a file
 * with any bad row saves nothing, the importer owns the rubrics, and an export imports back.
 */
class AssessmentRubricImportTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments/rubrics';

    private const TEACHER = 'https://tenant-a.localhost/teacher/assessments/rubrics';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private const HEADER = ['Tên bộ tiêu chí', 'Mô tả bộ', 'Kỹ năng', 'Tiêu chí', 'Mô tả tiêu chí', 'Điểm tối đa'];

    private int $customerId;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https']);

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin');
        $this->teacher = $this->createUser($this->customerId, 'teacher');
    }

    public function test_the_template_imports_as_rubrics_owned_by_the_importer(): void
    {
        $category = $this->category('Viết');
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        $response = $this->actingAs($this->teacher)->get(self::TEACHER.'/import/template')->assertOk();
        $this->assertStringContainsString('filename="mau-nhap-tieu-chi-cham-', $response->headers->get('Content-Disposition'));
        file_put_contents($path, $response->getContent());
        $this->assertSame(self::HEADER, SimpleXlsx::read($path)[0]);

        $this->actingAs($this->teacher)
            ->post(self::TEACHER.'/import', ['file' => new UploadedFile($path, 'mau.xlsx', null, null, true), 'category_id' => $category, 'status' => 'active'], self::AJAX)
            ->assertCreated()
            ->assertJson(['message' => 'Đã nhập 2 bộ tiêu chí chấm.']);

        $rubrics = DB::table('core_assessment_rubrics')->orderBy('id')->get();
        $this->assertSame(['Viết đoạn văn', 'Nói theo chủ đề'], $rubrics->pluck('title')->all());
        $this->assertSame(['writing', 'speaking'], $rubrics->pluck('skill_type')->all());
        $this->assertSame([10.0, 7.5], $rubrics->map(fn ($r) => (float) $r->total_points)->all());
        $this->assertSame([$this->teacher->id], $rubrics->pluck('created_by')->unique()->values()->all());
        $this->assertSame([$category], $rubrics->pluck('category_id')->unique()->values()->all());
        $this->assertSame(['active'], $rubrics->pluck('status')->unique()->values()->all());
        $items = DB::table('core_assessment_rubric_items')->where('rubric_id', $rubrics[0]->id)->orderBy('sort_order')->get();
        $this->assertSame(['Nội dung', 'Ngữ pháp', 'Từ vựng'], $items->pluck('title')->all());
        $this->assertSame([1, 2, 3], $items->pluck('sort_order')->map(fn ($n) => (int) $n)->all());
    }

    public function test_rows_join_by_name_in_any_column_order_and_a_csv_with_semicolons_reads(): void
    {
        // English headers in another order, ";" as Excel saves CSV in Vietnamese locales; a later row of a rubric joins it.
        $csv = "Criterion;Max points;Rubric name;Skill\nÝ 1;2;Bộ A;Writing\nÝ 1;1,5;Bộ B;\nÝ 2;3;bộ a;\n";
        $this->actingAs($this->admin)
            ->post(self::ADMIN.'/import', ['file' => UploadedFile::fake()->createWithContent('a.csv', $csv), 'status' => 'archived'], self::AJAX)
            ->assertCreated()
            ->assertJson(['message' => 'Đã nhập 2 bộ tiêu chí chấm.']);

        $a = DB::table('core_assessment_rubrics')->where('title', 'Bộ A')->first();
        $this->assertSame(['writing', 'archived', 5.0], [$a->skill_type, $a->status, (float) $a->total_points]);
        $this->assertSame(2, DB::table('core_assessment_rubric_items')->where('rubric_id', $a->id)->count());
    }

    public function test_a_file_with_a_bad_row_saves_nothing_and_names_every_row(): void
    {
        $rows = [self::HEADER,
            ['', '', '', 'Ý', '', '1'],
            ['Bộ A', '', 'Bơi lội', 'Ý', '', '1'],
            ['Bộ B', '', '', '', '', '1'],
            ['Bộ B', '', '', 'Ý', '', '0'],
            ['Bộ B', '', '', 'Ý', '', '1,255'],
        ];
        foreach (range(1, 21) as $n) {
            $rows[] = ['Bộ C', '', '', 'Ý '.$n, '', '1'];
        }
        $response = $this->actingAs($this->admin)
            ->post(self::ADMIN.'/import', ['file' => $this->xlsx($rows), 'status' => 'active'], self::AJAX)
            ->assertUnprocessable();

        $this->assertSame(implode("\n", [
            'Dòng 2: thiếu tên bộ tiêu chí.',
            'Dòng 3: kỹ năng "Bơi lội" không hợp lệ.',
            'Dòng 4: thiếu tên tiêu chí.',
            'Dòng 5: điểm tối đa "0" không hợp lệ (lớn hơn 0, tối đa 2 chữ số thập phân).',
            'Dòng 6: điểm tối đa "1,255" không hợp lệ (lớn hơn 0, tối đa 2 chữ số thập phân).',
            'Dòng 27: bộ "Bộ C" đã đủ 20 tiêu chí.',
        ]), $response->json('errors.file.0'));
        $this->assertSame(0, DB::table('core_assessment_rubrics')->count());

        // A category the tenant does not have stops the file at the rubric's first row, and nothing stays.
        $other = $this->category('Khác', $this->createTenant('tenant-b'));
        $this->actingAs($this->admin)
            ->post(self::ADMIN.'/import', ['file' => $this->xlsx([self::HEADER, ['Bộ D', '', '', 'Ý', '', '1']]), 'category_id' => $other, 'status' => 'active'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', fn (string $message) => str_starts_with($message, 'Dòng 2: '));
        $this->assertSame(0, DB::table('core_assessment_rubrics')->count());
        $this->actingAs($this->admin)
            ->post(self::ADMIN.'/import', ['file' => $this->xlsx([self::HEADER]), 'status' => 'active'], self::AJAX)
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'File không có tiêu chí nào (dòng 1 là tiêu đề cột).');
    }

    public function test_export_follows_scope_and_filters_and_imports_back(): void
    {
        $file = fn (string $title) => $this->xlsx([self::HEADER,
            [$title, 'Mô tả', 'Viết', 'Nội dung', 'Đủ ý', '4'],
            [$title, '', '', 'Ngữ pháp', '', '2,5'],
        ]);
        $this->actingAs($this->teacher)->post(self::TEACHER.'/import', ['file' => $file('Bài viết'), 'status' => 'active'], self::AJAX)->assertCreated();
        $this->actingAs($this->admin)->post(self::ADMIN.'/import', ['file' => $file('Bài viết'), 'status' => 'active'], self::AJAX)->assertCreated();
        $otherTenant = $this->createTenant('tenant-b');
        $otherAdmin = $this->createUser($otherTenant, 'customer_admin');
        $this->actingAs($otherAdmin)->post('https://tenant-b.localhost/admin/assessments/rubrics/import', ['file' => $file('Bài viết'), 'status' => 'active'], self::AJAX)->assertCreated();

        // A teacher gets their own rubric only; description and skill on its first row.
        $teacherRows = $this->exportAs($this->teacher, self::TEACHER.'/export');
        $this->assertSame([self::HEADER,
            ['Bài viết', 'Mô tả', 'Viết', 'Nội dung', 'Đủ ý', '4'],
            ['Bài viết', '', '', 'Ngữ pháp', '', '2.5'],
        ], $teacherRows);

        // An admin gets both of the tenant, the second told apart by (2), never another tenant's.
        $adminRows = $this->exportAs($this->admin, self::ADMIN.'/export');
        $this->assertCount(5, $adminRows);
        $this->assertEqualsCanonicalizing(['Bài viết', 'Bài viết (2)'], array_values(array_unique(array_column(array_slice($adminRows, 1), 0))));
        $this->assertCount(1, $this->exportAs($this->admin, self::ADMIN.'/export?keyword=không-có'));
        $this->assertCount(3, $this->exportAs($this->admin, self::ADMIN.'/export?source=mine'));

        // What comes out goes back in as it was.
        $path = tempnam(sys_get_temp_dir(), 'exp');
        file_put_contents($path, SimpleXlsx::write($teacherRows));
        $this->actingAs($this->teacher)
            ->post(self::TEACHER.'/import', ['file' => new UploadedFile($path, 'tieu-chi.xlsx', null, null, true), 'status' => 'active'], self::AJAX)
            ->assertCreated();
        $again = $this->exportAs($this->teacher, self::TEACHER.'/export');
        $this->assertSame($teacherRows[1], $again[1]);
        $this->assertSame([...array_slice($teacherRows, 1), ...array_slice($teacherRows, 1)],
            array_map(fn (array $row) => array_replace($row, [0 => 'Bài viết']), array_slice($again, 1)));

        $student = $this->createUser($this->customerId, 'student');
        $this->actingAs($student)->get(self::TEACHER.'/export')->assertForbidden();
        $this->actingAs($student)->post(self::TEACHER.'/import', ['file' => $file('X'), 'status' => 'active'], self::AJAX)->assertForbidden();
    }

    public function test_the_rubric_list_has_the_excel_menu_and_the_popup(): void
    {
        $html = $this->actingAs($this->admin)->get(self::ADMIN.'?keyword=abc')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="ui-menu-button"'));
        $this->assertMatchesRegularExpression('#class="ui-menu-button".*?data-url="'.preg_quote(self::ADMIN, '#').'/import".*?data-ui-live-region="export".*?href="'
            .preg_quote(self::ADMIN, '#').'/export\?keyword=abc"#s', $html);

        $this->actingAs($this->teacher)->get(self::TEACHER.'/import', self::AJAX)->assertOk()
            ->assertSee('data-modal-columns="2"', false)
            ->assertSee('action="'.self::TEACHER.'/import"', false)
            ->assertSee('href="'.self::TEACHER.'/import/template"', false)
            ->assertSee('value="active" selected', false)
            ->assertSeeText('mỗi bộ tối đa 20 tiêu chí');
        $this->actingAs($this->teacher)->get(self::TEACHER.'/import')->assertNotFound();
    }

    /** @return list<list<string>> */
    private function exportAs(User $user, string $url): array
    {
        $response = $this->actingAs($user)->get($url)->assertOk();
        $this->assertStringContainsString('attachment; filename="tieu-chi-cham-', $response->headers->get('Content-Disposition'));
        $path = tempnam(sys_get_temp_dir(), 'exp');
        file_put_contents($path, $response->getContent());

        return SimpleXlsx::read($path);
    }

    /** @param  list<list<string>>  $rows */
    private function xlsx(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('tieu-chi.xlsx', SimpleXlsx::write($rows));
    }

    private function category(string $name, ?int $customerId = null): int
    {
        return DB::table('core_assessment_categories')->insertGetId([
            'customer_id' => $customerId ?? $this->customerId, 'name' => $name, 'slug' => Str::slug($name).'-'.uniqid(),
            'framework' => 'general', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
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
