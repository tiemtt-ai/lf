<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Services\Assessment\AssessmentMarkup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Văn bản có đánh dấu and pictures of a question (ADR-0036 D7): marked-up prompt, choices, explanation and passage
 * shown as HTML only when drawn, up to five prompt images, one image per choice, all frozen in the published version.
 */
class AssessmentFormattedContentTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://tenant-a.localhost';

    private const ADMIN = 'https://tenant-a.localhost/admin/assessments';

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private int $customerId;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://localhost', 'app.base_domain' => 'localhost', 'app.tenant_scheme' => 'https', 'media.disk' => 'media_local']);
        Storage::fake('media_local');

        $this->customerId = $this->createTenant('tenant-a');
        $this->admin = $this->createUser($this->customerId, 'customer_admin');
    }

    public function test_markup_renders_marks_and_formulas_and_escapes_everything_else(): void
    {
        $html = fn (string $text) => (string) AssessmentMarkup::html($text, AssessmentMarkup::MARKUP);

        $this->assertSame('<strong>đậm</strong> <em>nghiêng</em> <u>gạch</u> x<sup>2</sup> H<sub>2</sub>O', $html('**đậm** *nghiêng* __gạch__ x^{2} H_{2}O'));
        $this->assertSame('a<br>b', $html("a\r\nb"));
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt; <strong>&amp;</strong>', $html('<script>alert(1)</script> **&**'));
        // Nothing inside a formula is a mark; its TeX is kept for KaTeX and stays readable until drawn.
        $this->assertSame('<span class="lf-math" data-tex="\frac{a*b}{c_1}">\( \frac{a*b}{c_1} \)</span>', $html('\( \frac{a*b}{c_1} \)'));
        $this->assertSame('<span class="lf-math" data-tex="\ce{H2O &lt;- &quot;x&quot;}">\( \ce{H2O &lt;- &quot;x&quot;} \)</span>', $html('\( \ce{H2O <- "x"} \)'));
        // A backslash keeps the sign; a mark without its pair or with a space inside stays as typed.
        $this->assertSame('*không* 2 * 3 * 4 **mở', $html('\*không\* 2 * 3 * 4 **mở'));
        // Placeholder characters typed into the content cannot inject kept HTML.
        $this->assertSame('ab', $html("a\u{E000}b"));

        // Plain content (before D7, Excel) is shown exactly as typed.
        $this->assertSame('**không đậm** &lt;b&gt;', (string) AssessmentMarkup::html('**không đậm** <b>', AssessmentMarkup::PLAIN));
        $this->assertSame('**không đậm**', (string) AssessmentMarkup::html('**không đậm**', null));

        // Lists read the text without marks; a formula becomes its TeX.
        $this->assertSame("đậm và x^2 < 3\nH2", AssessmentMarkup::plain("**đậm** và \\( x^2 \\) < 3\nH_{2}", AssessmentMarkup::MARKUP));
        $this->assertSame('**a**', AssessmentMarkup::plain('**a**', AssessmentMarkup::PLAIN));

        // Opening plain content in the editor escapes only what would change, so it still shows the same.
        $this->assertSame('Câu hỏi thường', AssessmentMarkup::fromPlain('Câu hỏi thường'));
        $escaped = AssessmentMarkup::fromPlain('2*3*4 = x_{1} \\ y');
        $this->assertSame('2\\*3\\*4 = x\\_\\{1\\} \\\\ y', $escaped);
        $this->assertSame(e('2*3*4 = x_{1} \\ y'), (string) AssessmentMarkup::html($escaped, AssessmentMarkup::MARKUP));
    }

    public function test_the_editor_saves_markup_and_opens_plain_content_unchanged(): void
    {
        $id = $this->question(['prompt' => '**Chọn** \( x^2 \)', 'explanation' => 'Vì *vậy*']);
        $this->assertSame('markup', DB::table('core_assessment_question_contents')->where('question_id', $id)->value('content_format'));

        // The list shows the prompt as text.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions')->assertOk()->assertSeeText('Chọn x^2')->assertDontSeeText('**Chọn**');

        // A question written before D7 (plain) opens with its signs escaped, so saving keeps how it reads.
        DB::table('core_assessment_question_contents')->where('question_id', $id)->update(['prompt' => '2*3*4', 'content_format' => 'plain']);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$id.'/edit', self::AJAX)->assertOk()
            ->assertSee('2\*3\*4', false)
            ->assertSee('data-markup-editor', false)
            ->assertSee('data-markup-field', false);

        // Công thức of a choice (Owner 2026-12-05): every choice ends with a ∑, the toolbar's formula tool, and no switch.
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$id.'/edit', self::AJAX)->assertOk()
            ->assertSee('data-markup-tool="formula"', false)
            ->assertSee('x-on:click="editFormula(option, $el)"', false)
            ->assertDontSee('formulaChoices', false)
            // Ảnh of a choice is one tool whose popup offers Tải lên | Thư viện; the file input stays in the row.
            ->assertSee('x-on:click="openChoiceImage(index, $el)"', false)
            ->assertSee('x-ref="choiceImage"', false)
            ->assertSee(':name="\'option_image_files[\' + index + \']\'"', false);
    }

    public function test_preview_renders_the_text_for_authors_only(): void
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/markup-preview', ['text' => '**a** <b>'], self::AJAX)
            ->assertOk()->assertExactJson(['html' => '<strong>a</strong> &lt;b&gt;']);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/markup-preview', ['text' => str_repeat('a', 50001)], self::AJAX)->assertUnprocessable();

        $student = $this->createUser($this->customerId, 'student');
        $this->actingAs($student)->postJson(self::ADMIN.'/markup-preview', ['text' => 'a'], self::AJAX)->assertStatus(403);
    }

    public function test_the_preview_draws_each_blank_as_the_student_sees_it(): void
    {
        // Điền chỗ trống: a typed blank is a field, a picked one a list of its choices, a number without a row "(n) ____".
        $html = $this->actingAs($this->admin)->postJson(self::ADMIN.'/markup-preview', [
            'text' => 'Thủ đô [[1]], con [[2]], thêm [[3]]',
            'blanks' => [['no' => 1, 'kind' => 'input'], ['no' => 2, 'kind' => 'select', 'choices' => ['mèo', ' ', '**chó**']]],
        ], self::AJAX)->assertOk()->json('html');
        $this->assertStringContainsString('<input type="text" class="ui-markup-blank" aria-label="'.e(__('lf.LF_assessment_question_blank_label', ['no' => 1])).'" placeholder="(1)"', $html);
        $this->assertStringContainsString('<select class="ui-markup-blank ui-markup-blank--select" aria-label="'.e(__('lf.LF_assessment_question_blank_label', ['no' => 2])).'"><option value="">(2)</option><option>mèo</option><option>chó</option></select>', $html);
        $this->assertStringContainsString('<span class="lf-blank-ref">(3) ____</span>', $html);

        // Without blanks (any other field) [[n]] stays text, as before.
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/markup-preview', ['text' => 'a [[1]]'], self::AJAX)
            ->assertOk()->assertExactJson(['html' => 'a [[1]]']);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/markup-preview', ['text' => 'a', 'blanks' => [['no' => 1, 'kind' => 'x']]], self::AJAX)->assertUnprocessable();
    }

    public function test_the_preview_shows_the_whole_question_under_its_prompt(): void
    {
        // rà UI 2026-12-03: choices, statements, pairs (left → right), distractors and items render under the prompt.
        $html = $this->actingAs($this->admin)->postJson(self::ADMIN.'/markup-preview', [
            'text' => 'Chọn',
            'parts' => [
                ['kind' => 'item', 'label' => 'A', 'text' => '\\(x^2\\)'],
                ['kind' => 'item', 'label' => 'B', 'text' => ' '],
                ['kind' => 'pair', 'label' => '1.', 'text' => '**trái**', 'answer' => 'phải'],
                ['kind' => 'extra', 'text' => '<b>'],
            ],
        ], self::AJAX)->assertOk()->json('html');
        $this->assertStringStartsWith('Chọn<ol class="ui-markup-preview-parts">', $html);
        $this->assertStringContainsString('<span class="ui-markup-preview-parts__label">A</span><span class="ui-markup-preview-parts__text"><span class="lf-math"', $html);
        $this->assertStringContainsString(e(__('lf.LF_assessment_markup_preview_part_empty')), $html);
        $this->assertStringContainsString('<strong>trái</strong> <span class="ui-markup-preview-parts__arrow" aria-hidden="true">→</span> phải', $html);
        $this->assertStringContainsString(e(__('lf.LF_assessment_markup_preview_distractor')).'</span><span class="ui-markup-preview-parts__text">&lt;b&gt;', $html);
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/markup-preview', ['text' => 'a', 'parts' => [['kind' => 'x', 'text' => 'a']]], self::AJAX)->assertUnprocessable();
    }

    public function test_a_question_shows_up_to_five_prompt_images_each_once(): void
    {
        $files = [];
        foreach (['prompt_image', 'prompt_image_2', 'prompt_image_3', 'prompt_image_4', 'prompt_image_5'] as $n => $slot) {
            // Different sizes: the Media library keeps one file for identical content.
            $files[$slot.'_file'] = UploadedFile::fake()->image("h{$n}.png", 20 + $n, 20);
        }
        $id = $this->question($files);

        $rows = DB::table('core_assessment_question_media')->where('question_id', $id)->orderBy('sort_order')->get();
        $this->assertSame([1, 2, 3, 4, 5], $rows->pluck('sort_order')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['prompt_image'], $rows->pluck('media_role')->unique()->values()->all());
        $this->assertSame(5, DB::table('media_file_usages')->where('owner_type', 'assessment_question')->where('owner_id', $id)
            ->where('usage_type', 'image')->where('status', 'active')->count());

        // Removing the third keeps the others in their slots.
        $this->update($id, ['remove_prompt_image_3' => 1]);
        $this->assertSame([1, 2, 4, 5], DB::table('core_assessment_question_media')->where('question_id', $id)->orderBy('sort_order')
            ->pluck('sort_order')->map(fn ($v) => (int) $v)->all());

        // The same file may not fill two slots.
        $first = (int) $rows[0]->media_file_id;
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/'.$id, $this->payload(['_method' => 'PUT', 'prompt_image_3_library_id' => $first]), self::AJAX)
            ->assertUnprocessable();
        $this->assertSame(4, DB::table('core_assessment_question_media')->where('question_id', $id)->count());
    }

    public function test_a_choice_keeps_one_image_with_its_usage(): void
    {
        $id = $this->question([
            'options' => [['text' => '', 'correct' => 1], ['text' => 'Hai', 'correct' => 0]],
            'option_image_files' => [0 => UploadedFile::fake()->image('a.png', 20, 20)],
        ]);
        $options = DB::table('core_assessment_question_options')->where('question_id', $id)->orderBy('sort_order')->get();
        // A choice may be only a picture.
        $this->assertSame(['', 'Hai'], $options->pluck('option_text')->map(fn ($v) => (string) $v)->all());
        $image = (int) $options[0]->media_file_id;
        $this->assertNotSame(0, $image);
        $this->assertNull($options[1]->media_file_id);
        $usage = fn (int $media) => DB::table('media_file_usages')->where('media_file_id', $media)->where('owner_type', 'assessment_question')
            ->where('owner_id', $id)->where('usage_type', 'image')->value('status');
        $this->assertSame('active', $usage($image));

        // The editor sends the saved image back by id; it stays.
        $this->update($id, ['options' => [['text' => 'Một', 'correct' => 1, 'media_id' => $image], ['text' => 'Hai', 'correct' => 0]]]);
        $this->assertSame($image, (int) DB::table('core_assessment_question_options')->where('question_id', $id)->where('sort_order', 1)->value('media_file_id'));
        $this->assertSame('active', $usage($image));
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$id.'/edit', self::AJAX)->assertOk()->assertSee('\u0022media_id\u0022:'.$image, false);

        // A replacement upload releases the old one; leaving the id out removes the image.
        $this->update($id, ['options' => [['text' => 'Một', 'correct' => 1, 'media_id' => $image], ['text' => 'Hai', 'correct' => 0]],
            'option_image_files' => [0 => UploadedFile::fake()->image('b.png', 30, 20)]]);
        $replaced = (int) DB::table('core_assessment_question_options')->where('question_id', $id)->where('sort_order', 1)->value('media_file_id');
        $this->assertNotSame($image, $replaced);
        $this->assertSame('detached', $usage($image));
        $this->assertSame('active', $usage($replaced));

        $this->update($id, ['options' => [['text' => 'Một', 'correct' => 1], ['text' => 'Hai', 'correct' => 0]]]);
        $this->assertSame(0, DB::table('core_assessment_question_options')->where('question_id', $id)->whereNotNull('media_file_id')->count());
        $this->assertSame('detached', $usage($replaced));
        $this->assertTrue(DB::table('media_files')->where('id', $replaced)->exists());
    }

    public function test_a_choice_image_still_processing_or_failed_opens_the_editor_and_a_rejected_replacement_keeps_it(): void
    {
        $id = $this->question([
            'options' => [['text' => 'Một', 'correct' => 1], ['text' => 'Hai', 'correct' => 0]],
            'option_image_files' => [0 => UploadedFile::fake()->image('a.png', 20, 20)],
        ]);
        $image = (int) DB::table('core_assessment_question_options')->where('question_id', $id)->where('sort_order', 1)->value('media_file_id');

        // The editor opens without a link and says why there is no picture.
        foreach (['processing' => 'processing', 'uploaded' => 'processing', 'failed' => 'failed'] as $status => $state) {
            DB::table('media_files')->where('id', $image)->update(['status' => $status]);
            $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$id.'/edit', self::AJAX)->assertOk()
                ->assertSee('\u0022media_id\u0022:'.$image, false)->assertSee('\u0022image_url\u0022:null', false)
                ->assertSee('\u0022image_state\u0022:\u0022'.$state.'\u0022', false);
        }
        DB::table('media_files')->where('id', $image)->update(['status' => 'ready']);

        // A file that is not an accepted picture is refused before anything is swapped.
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/'.$id, $this->payload(['_method' => 'PUT',
            'options' => [['text' => 'Một', 'correct' => 1, 'media_id' => $image], ['text' => 'Hai', 'correct' => 0]],
            'option_image_files' => [0 => UploadedFile::fake()->create('c.bmp', 10, 'image/bmp')],
        ]), self::AJAX)->assertUnprocessable();
        $this->assertSame($image, (int) DB::table('core_assessment_question_options')->where('question_id', $id)->where('sort_order', 1)->value('media_file_id'));
        $this->assertSame('active', DB::table('media_file_usages')->where('media_file_id', $image)->where('owner_type', 'assessment_question')
            ->where('owner_id', $id)->value('status'));
    }

    public function test_a_choice_cannot_point_at_a_file_the_user_may_not_use(): void
    {
        $other = $this->createTenant('tenant-b');
        $foreign = $this->mediaRow($this->createUser($other, 'customer_admin'), $other);
        $notReady = $this->mediaRow($this->admin, $this->customerId, 'image', 'processing');
        $audio = $this->mediaRow($this->admin, $this->customerId, 'audio');

        foreach ([$foreign, $notReady, $audio] as $mediaId) {
            $this->actingAs($this->admin)->post(self::ADMIN.'/questions', $this->payload([
                'options' => [['text' => 'Một', 'correct' => 1, 'media_id' => $mediaId], ['text' => 'Hai', 'correct' => 0]],
            ]), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('options');
        }
        $this->assertSame(0, DB::table('core_assessment_questions')->count());

        // A teacher may not pick an admin's unshared file either.
        $teacher = $this->createUser($this->customerId, 'teacher');
        $adminImage = $this->mediaRow($this->admin, $this->customerId);
        $this->actingAs($teacher)->post(self::SITE.'/teacher/assessments/questions', $this->payload([
            'options' => [['text' => 'Một', 'correct' => 1, 'media_id' => $adminImage], ['text' => 'Hai', 'correct' => 0]],
        ]), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors('options');
        $this->assertSame(0, DB::table('core_assessment_questions')->count());
    }

    public function test_publishing_freezes_format_and_choice_images_and_waits_for_ready_files(): void
    {
        $id = $this->question([
            'prompt' => '**Chọn** \( \frac{1}{2} \)',
            'explanation' => 'Vì *vậy*',
            'options' => [['text' => '*Sai*', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]],
            'option_image_files' => [1 => UploadedFile::fake()->image('b.png', 20, 20)],
        ]);
        $image = (int) DB::table('core_assessment_question_options')->where('question_id', $id)->where('sort_order', 2)->value('media_file_id');
        $passage = $this->passage('Bài đọc', 'Đoạn **in đậm**');
        $quiz = $this->quiz([$id], [$passage]);
        $base = self::ADMIN.'/quizzes/'.$quiz;

        DB::table('media_files')->where('id', $image)->update(['status' => 'processing']);
        $this->actingAs($this->admin)->from($base)->post($base.'/publish')->assertSessionHasErrors('publish');
        $this->assertSame(0, DB::table('core_assessment_quiz_versions')->count());

        DB::table('media_files')->where('id', $image)->update(['status' => 'ready']);
        $this->actingAs($this->admin)->from($base)->post($base.'/publish')->assertSessionHasNoErrors();

        $version = DB::table('core_assessment_quiz_versions')->sole();
        $row = DB::table('core_assessment_quiz_version_questions')->where('question_id', $id)->sole();
        $this->assertSame('markup', json_decode($row->question_snapshot, true)['content_format']);
        $this->assertSame([
            ['key' => 1, 'label' => 'A', 'text' => '*Sai*'],
            ['key' => 2, 'label' => 'B', 'text' => 'Đúng', 'media' => ['media_file_id' => $image, 'media_role' => 'option_image']],
        ], json_decode($row->options_snapshot, true));
        $this->assertSame('markup', json_decode($version->passages_snapshot, true)[(string) $passage]['content_format']);
        // The version holds the choice image too.
        $this->assertTrue(DB::table('media_file_usages')->where('media_file_id', $image)->where('owner_type', 'assessment_quiz_version')
            ->where('owner_id', $version->id)->where('status', 'active')->exists());
    }

    public function test_taking_and_reviewing_show_marks_formulas_and_choice_images(): void
    {
        $id = $this->question([
            'prompt' => '**Chọn** \( \frac{1}{2} \)',
            'explanation' => 'Vì *vậy*',
            'options' => [['text' => '*Sai*', 'correct' => 0], ['text' => 'Đúng', 'correct' => 1]],
            'option_image_files' => [1 => UploadedFile::fake()->image('b.png', 20, 20)],
        ]);
        $passage = $this->passage('Bài đọc', 'Đoạn **in đậm**');
        $plain = $this->question(['prompt' => 'Câu cũ **không đậm**']);
        DB::table('core_assessment_question_contents')->where('question_id', $plain)->update(['content_format' => 'plain']);
        $quiz = $this->quiz([$id, $plain], [$passage]);
        $base = self::ADMIN.'/quizzes/'.$quiz;
        $this->actingAs($this->admin)->post($base.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($base.'/registration', ['open' => '1'])->assertSessionHasNoErrors();

        $student = $this->createUser($this->customerId, 'student');
        $this->actingAs($student)->post(self::SITE.'/assessments/'.$quiz.'/register')->assertSessionHasNoErrors();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');
        $this->actingAs($student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');

        $this->actingAs($student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('<strong>Chọn</strong>', false)
            ->assertSee('<span class="lf-math" data-tex="\frac{1}{2}">', false)
            ->assertSee('<em>Sai</em>', false)
            ->assertSee('Đoạn <strong>in đậm</strong>', false)
            ->assertSee('lf-exam-option__image', false)
            // A question written before D7 still reads as typed.
            ->assertSee('Câu cũ **không đậm**', false)
            ->assertDontSee('Vì <em>vậy</em>', false);

        $vq = (int) DB::table('core_assessment_quiz_version_questions')->where('question_id', $id)->value('id');
        $this->actingAs($student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => [
            $vq => ['present' => '1', 'option_keys' => ['2']],
        ]])->assertRedirect(self::SITE.'/assessments/attempts/'.$attempt.'/result');

        $this->actingAs($student)->get(self::SITE.'/assessments/attempts/'.$attempt.'/result')->assertOk()
            ->assertSee('<strong>Chọn</strong>', false)->assertSee('Vì <em>vậy</em>', false)->assertSee('lf-exam-option__image', false);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSee('<strong>Chọn</strong>', false)->assertSee('<em>Sai</em>', false)->assertSee('ui-result-option__image', false)
            ->assertSee('Đoạn <strong>in đậm</strong>', false);
    }

    public function test_tables_and_image_lines_are_blocks_and_read_as_text_in_lists(): void
    {
        $html = fn (string $text, ?array $images = null) => (string) AssessmentMarkup::html($text, AssessmentMarkup::MARKUP, null, $images);

        // A header row (second line of ---), inline marks and formulas in cells; `\|` and a `|` inside a formula stay in the cell.
        $table = "Bảng:\n| **x** | \\( |x| \\) |\n| --- | --- |\n| 1 | a\\|b |\n\nSau";
        $this->assertSame('Bảng:<div class="lf-table-wrap"><table class="lf-table"><thead><tr><th><strong>x</strong></th>'
            .'<th><span class="lf-math" data-tex="|x|">\( |x| \)</span></th></tr></thead><tbody><tr><td>1</td><td>a|b</td></tr></tbody></table></div>Sau', $html($table));
        // A short row is padded; no header without the --- line.
        $this->assertSame('<div class="lf-table-wrap"><table class="lf-table"><tbody><tr><td>a</td><td>b</td></tr><tr><td>c</td><td></td></tr></tbody></table></div>',
            $html("| a | b |\n| c |"));
        // Past 10 columns (or 30 rows) it stays text, as typed (Amendment 1.6, point 3).
        $wide = '| '.implode(' | ', range(1, 11)).' |';
        $this->assertSame(e($wide), $html($wide));
        $this->assertStringNotContainsString('<table', $html(implode("\n", array_fill(0, 31, '| a |'))));
        // Blanks work in cells.
        $this->assertStringContainsString('<td>(1)</td>', (string) AssessmentMarkup::html('| [[1]] |', AssessmentMarkup::MARKUP, fn (int $n) => "($n)"));

        // An image line is drawn where it stands, in its size; a missing file or a list leaves a line break.
        $images = [2 => ['url' => 'https://cdn.test/2.png', 'id' => 7]];
        $this->assertSame('A<figure class="lf-figure lf-figure--small"><img data-exam-media="7" src="https://cdn.test/2.png" alt="Ảnh 2" loading="lazy"></figure>B',
            $html("A\n[[image:2|small]]\nB", $images));
        $this->assertSame('A<br>B', $html("A\n[[image:1]]\nB", $images));
        $this->assertSame('A<br>B', $html("A\n[[image:2]]\nB"));
        // Not on a line of its own, it is text.
        $this->assertSame('x [[image:2]]', $html('x [[image:2]]', $images));
        // The editor's preview numbers its box, for the form to put the picture of image slot 3 in (rà Câu hỏi 2026-12-04).
        $this->assertStringContainsString('lf-figure--wide lf-figure--placeholder" data-figure="3">Ảnh 3</div>', (string) AssessmentMarkup::preview('[[image:3|wide]]'));

        // Choices, statements and transcripts take inline marks only (D7.10.4).
        $this->assertSame('| <strong>a</strong> |', (string) AssessmentMarkup::line('| **a** |', AssessmentMarkup::MARKUP));
        $this->assertSame('[[image:1]]', (string) AssessmentMarkup::line('[[image:1]]', AssessmentMarkup::MARKUP));

        // Lists: a row per line, cells joined by " | "; image lines dropped.
        $this->assertSame("Bảng:\nx | |x|\n1 | a|b\nSau", AssessmentMarkup::plain($table, AssessmentMarkup::MARKUP));
        $this->assertSame("A\nB", AssessmentMarkup::plain("A\n[[image:2]]\nB", AssessmentMarkup::MARKUP));

        // Which images a text places, and the media list without them (numbered by sort_order, else position).
        $this->assertSame([2, 4], AssessmentMarkup::placed("[[image:2]]\nx\n[[image:4|wide]]\n[[image:2]]", AssessmentMarkup::MARKUP));
        $this->assertSame([], AssessmentMarkup::placed('[[image:2]]', AssessmentMarkup::PLAIN));
        $media = [
            ['media_file_id' => 10, 'media_role' => 'prompt_image', 'sort_order' => 1],
            ['media_file_id' => 11, 'media_role' => 'prompt_image', 'sort_order' => 3],
            ['media_file_id' => 12, 'media_role' => 'prompt_audio', 'sort_order' => 1],
        ];
        $this->assertSame([10, 12], array_column(AssessmentMarkup::unplaced($media, '[[image:3]]', AssessmentMarkup::MARKUP), 'media_file_id'));
        $this->assertSame([1 => ['url' => 'u10', 'id' => 10], 3 => ['url' => null, 'id' => 11]], AssessmentMarkup::figures($media, [10 => 'u10']));
        $old = [['media_file_id' => 10, 'media_role' => 'prompt_image'], ['media_file_id' => 11, 'media_role' => 'prompt_image']];
        $this->assertSame([10], array_column(AssessmentMarkup::unplaced($old, '[[image:2]]', AssessmentMarkup::MARKUP), 'media_file_id'));

        // Plain content opened in the editor keeps `|` and an image token as typed.
        $escaped = AssessmentMarkup::fromPlain("| a |\n[[image:1]]");
        $this->assertSame(e("| a |\n[[image:1]]"), str_replace('<br>', "\n", (string) AssessmentMarkup::html($escaped, AssessmentMarkup::MARKUP)));
    }

    public function test_saving_refuses_a_text_that_places_an_image_it_does_not_have(): void
    {
        $image = fn (string $name, int $width) => UploadedFile::fake()->image($name, $width, 20);

        // Question: image 2 is placed but only image 1 is there.
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions', $this->payload([
            'prompt' => "Xem hình\n[[image:2]]", 'prompt_image_file' => $image('a.png', 21),
        ]), self::AJAX)->assertUnprocessable()->assertJsonValidationErrors(['prompt' => 'Ảnh 2 chưa có']);
        $this->assertSame(0, DB::table('core_assessment_questions')->count());

        $id = $this->question(['prompt' => "Xem hình\n[[image:2]]", 'prompt_image_2_file' => $image('b.png', 22)]);
        // Removing it while the text still places it is refused; replacing it in the same save is not.
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/'.$id, $this->payload(['_method' => 'PUT', 'prompt' => "Xem hình\n[[image:2]]", 'remove_prompt_image_2' => 1]), self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors('prompt');
        $this->update($id, ['prompt' => "Xem hình\n[[image:2]]", 'remove_prompt_image_2' => 1, 'prompt_image_2_file' => $image('c.png', 23)]);
        $this->update($id, ['prompt' => 'Không còn đặt ảnh', 'remove_prompt_image_2' => 1]);
        $this->assertSame(0, DB::table('core_assessment_question_media')->where('question_id', $id)->count());

        // Passage: five image slots (Amendment 1.6, point 1); image 5 must be there to be placed.
        $this->actingAs($this->admin)->post(self::ADMIN.'/passages', ['title' => 'Bài', 'content' => "Đoạn\n[[image:5|wide]]", 'status' => 'published'], self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['content' => 'Ảnh 5 chưa có']);
        $files = [];
        foreach (['prompt_image', 'prompt_image_2', 'prompt_image_3', 'prompt_image_4', 'prompt_image_5'] as $n => $slot) {
            $files[$slot.'_file'] = $image("p{$n}.png", 30 + $n);
        }
        $this->actingAs($this->admin)->post(self::ADMIN.'/passages', ['title' => 'Bài', 'content' => "Đoạn\n[[image:5|wide]]", 'status' => 'published'] + $files, self::AJAX)
            ->assertCreated();
        $passage = (int) DB::table('core_assessment_passages')->max('id');
        $this->assertSame([1, 2, 3, 4, 5], DB::table('core_assessment_question_media')->where('passage_id', $passage)->where('media_role', 'prompt_image')
            ->orderBy('sort_order')->pluck('sort_order')->map(fn ($v) => (int) $v)->all());
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages/'.$passage)->assertOk()
            ->assertSee('lf-figure lf-figure--wide', false)->assertSeeText('Ảnh 4');
    }

    public function test_a_placed_image_is_drawn_in_the_text_and_not_again_below_it(): void
    {
        $id = $this->question([
            'prompt' => "Quan sát\n[[image:2|small]]\n| a | b |\n| --- | --- |\n| 1 | 2 |",
            'prompt_image_file' => UploadedFile::fake()->image('a.png', 41, 20),
            'prompt_image_2_file' => UploadedFile::fake()->image('b.png', 42, 20),
        ]);
        [$first, $second] = DB::table('core_assessment_question_media')->where('question_id', $id)->orderBy('sort_order')->pluck('media_file_id')->map(fn ($v) => (int) $v)->all();
        $this->actingAs($this->admin)->post(self::ADMIN.'/passages', ['title' => 'Bài', 'content' => "Đọc\n[[image:1]]", 'status' => 'published',
            'prompt_image_file' => UploadedFile::fake()->image('p.png', 43, 20)], self::AJAX)->assertCreated();
        $passage = (int) DB::table('core_assessment_passages')->max('id');
        $passageImage = (int) DB::table('core_assessment_question_media')->where('passage_id', $passage)->value('media_file_id');
        $this->question(['passage_id' => $passage, 'prompt' => 'Câu của bài đọc']);
        $quiz = $this->quiz([$id], [$passage]);
        $base = self::ADMIN.'/quizzes/'.$quiz;
        $this->actingAs($this->admin)->post($base.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($base.'/registration', ['open' => '1'])->assertSessionHasNoErrors();

        // The version keeps each image's number.
        $snapshot = json_decode(DB::table('core_assessment_quiz_version_questions')->where('question_id', $id)->value('question_snapshot'), true);
        $this->assertSame([['media_file_id' => $first, 'media_role' => 'prompt_image', 'sort_order' => 1], ['media_file_id' => $second, 'media_role' => 'prompt_image', 'sort_order' => 2]], $snapshot['media']);

        $student = $this->createUser($this->customerId, 'student');
        $this->actingAs($student)->post(self::SITE.'/assessments/'.$quiz.'/register')->assertSessionHasNoErrors();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');
        $this->actingAs($student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');

        $page = $this->actingAs($student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSee('<figure class="lf-figure lf-figure--small"><img data-exam-media="'.$second.'"', false)
            ->assertSee('<div class="lf-table-wrap"><table class="lf-table"><thead><tr><th>a</th>', false)
            ->assertSee('<figure class="lf-figure lf-figure--medium"><img data-exam-media="'.$passageImage.'"', false)
            ->getContent();
        // Each image once: the placed ones only in the text, image 1 below the prompt as before.
        $this->assertSame(1, substr_count($page, 'data-exam-media="'.$second.'"'));
        $this->assertSame(1, substr_count($page, 'data-exam-media="'.$passageImage.'"'));
        $this->assertSame(1, substr_count($page, 'class="lf-exam-media" data-exam-media="'.$first.'"'));

        $this->actingAs($student)->post(self::SITE.'/assessments/attempts/'.$attempt.'/submit', ['answers' => []]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/results/'.$attempt)->assertOk()
            ->assertSee('lf-figure lf-figure--small', false)->assertSee('<table class="lf-table">', false);
    }

    public function test_an_image_saved_below_the_text_opens_in_the_editor_as_an_image_line(): void
    {
        // Images go in only with the Ảnh tool (rà UI 2026-12-03): one saved below the text opens as a line at its end,
        // where it showed, so saving the form keeps it.
        $this->assertSame("Câu\n[[image:2]]\n[[image:1]]\n[[image:3]]", AssessmentMarkup::withImageLines("Câu\n[[image:2]]\n", [1, 2, 3]));
        $this->assertSame('Câu', AssessmentMarkup::withImageLines('Câu', []));
        $this->assertSame('[[image:1]]', AssessmentMarkup::withImageLines('', [1]));

        $id = $this->question([
            'prompt' => 'Quan sát hình',
            'prompt_image_file' => UploadedFile::fake()->image('a.png', 44, 20),
            'prompt_image_2_file' => UploadedFile::fake()->image('b.png', 45, 20),
        ]);
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$id.'/edit', self::AJAX)->assertOk()
            ->assertSee("Quan sát hình\n[[image:1]]\n[[image:2]]</textarea>", false)
            ->assertSee('data-markup-image-store', false);

        $this->actingAs($this->admin)->post(self::ADMIN.'/passages', ['title' => 'Bài', 'content' => 'Đọc', 'status' => 'published',
            'prompt_image_file' => UploadedFile::fake()->image('p.png', 46, 20)], self::AJAX)->assertCreated();
        $passage = (int) DB::table('core_assessment_passages')->max('id');
        $this->actingAs($this->admin)->get(self::ADMIN.'/passages/'.$passage.'/edit', self::AJAX)->assertOk()
            ->assertSee("Đọc\n[[image:1]]</textarea>", false);
    }

    public function test_choices_are_numbered_as_the_author_picks_and_keep_it_on_the_paper(): void
    {
        // Đánh số (rà UI 2026-12-03): 1, 2, 3 is kept as the choices' labels; A, B, C is no label.
        $id = $this->question(['option_numbering' => 'number', 'options' => [['text' => 'Một', 'correct' => 1], ['text' => '', 'correct' => 0], ['text' => 'Ba', 'correct' => 0]]]);
        $labels = fn () => DB::table('core_assessment_question_options')->where('question_id', $id)->orderBy('sort_order')->pluck('option_label')->all();
        $this->assertSame(['1', '2'], $labels(), 'an empty row is left out and the labels stay consecutive');
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/'.$id.'/edit', self::AJAX)->assertOk()
            ->assertSee("numbering: 'number'", false);
        $quiz = $this->quiz([$id], []);
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $snapshot = json_decode(DB::table('core_assessment_quiz_version_questions')->where('question_id', $id)->value('options_snapshot'), true);
        $this->assertSame(['1', '2'], array_column($snapshot, 'label'));
        // The learner sees the numbers, also when the quiz shuffles the choices (labels stay 1, 2 from the top).
        DB::table('core_assessment_quizzes')->where('id', $quiz)->update(['shuffle_options' => true]);
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/publish')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(self::ADMIN.'/quizzes/'.$quiz.'/registration', ['open' => '1'])->assertSessionHasNoErrors();
        $student = $this->createUser($this->customerId, 'student');
        $this->actingAs($student)->post(self::SITE.'/assessments/'.$quiz.'/register')->assertSessionHasNoErrors();
        $registration = (int) DB::table('core_assessment_quiz_registrations')->value('id');
        $this->actingAs($student)->post(self::SITE.'/assessments/registrations/'.$registration.'/start');
        $attempt = (int) DB::table('core_assessment_attempts')->value('id');
        $this->actingAs($student)->get(self::SITE.'/assessments/attempts/'.$attempt)->assertOk()
            ->assertSeeInOrder(['<span class="lf-exam-option__label">1</span>', '<span class="lf-exam-option__label">2</span>'], false)
            ->assertDontSee('<span class="lf-exam-option__label">A</span>', false);

        $this->update($id, ['option_numbering' => 'letter']);
        $this->assertSame([null, null], $labels());
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/'.$id, $this->payload(['_method' => 'PUT', 'option_numbering' => 'circled']), self::AJAX)
            ->assertUnprocessable();
    }

    public function test_the_editor_asks_for_a_scoring_method_when_the_type_offers_a_choice(): void
    {
        // Cách tính điểm (rà UI 2026-12-03): a new question picks none; the editor (scoring_asked) cannot save without one.
        $multiple = ['question_type' => 'multiple_choice', 'options' => [['text' => 'Một', 'correct' => 1], ['text' => 'Hai', 'correct' => 1], ['text' => 'Ba', 'correct' => 0]]];
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions', $this->payload($multiple + ['scoring_asked' => '1']), self::AJAX)
            ->assertUnprocessable()->assertJsonValidationErrors(['scoring_method' => __('lf.LF_assessment_question_scoring_required')]);
        $id = $this->question($multiple + ['scoring_asked' => '1', 'scoring_method' => 'all_or_nothing']);
        $this->assertSame('all_or_nothing', DB::table('core_assessment_questions')->where('id', $id)->value('scoring_method'));
        // A type with one way of scoring is not asked; a caller that does not show the choice (Excel, older forms) gets
        // all or nothing, as before.
        $this->question(['scoring_asked' => '1']);
        $other = $this->question($multiple);
        $this->assertSame('all_or_nothing', DB::table('core_assessment_questions')->where('id', $other)->value('scoring_method'));
        $this->actingAs($this->admin)->get(self::ADMIN.'/questions/create', self::AJAX)->assertOk()
            ->assertSee('get scoringValue() { return this.scoringChoices.includes(this.scoring) ? this.scoring : null; }', false)
            // Xem mẫu: the popup of the chosen type and the PDF of the 9 types, whose files are in public/guides.
            ->assertSeeText(__('lf.LF_assessment_question_sample_button'))
            ->assertSee('guides/LF-Huong-dan-9-dang-cau-hoi.pdf', false);
        $this->assertFileExists(public_path('guides/LF-Huong-dan-9-dang-cau-hoi.pdf'));
        foreach ([...\App\Services\Assessment\QuestionTypes\QuestionTypes::keys(), 'short_answer_number'] as $type) {
            $this->assertFileExists(public_path('guides/question-types/form-'.$type.'.png'));
            $this->assertFileExists(public_path('guides/question-types/learner-'.$type.'.png'));
        }
    }

    // ---- fixtures ----

    /** @param  array<string, mixed>  $extra */
    private function payload(array $extra = []): array
    {
        return $extra + [
            'question_type' => 'single_choice', 'default_points' => '1', 'status' => 'published', 'prompt' => 'Chọn đáp án',
            'options' => [['text' => 'Một', 'correct' => 1], ['text' => 'Hai', 'correct' => 0]],
        ];
    }

    /** @param  array<string, mixed>  $extra */
    private function question(array $extra = []): int
    {
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions', $this->payload($extra), self::AJAX)->assertCreated();

        return (int) DB::table('core_assessment_questions')->max('id');
    }

    /** @param  array<string, mixed>  $extra */
    private function update(int $id, array $extra): void
    {
        $this->actingAs($this->admin)->post(self::ADMIN.'/questions/'.$id, $this->payload($extra + ['_method' => 'PUT']), self::AJAX)->assertOk();
    }

    private function passage(string $title, string $content): int
    {
        $this->actingAs($this->admin)->post(self::ADMIN.'/passages', ['title' => $title, 'content' => $content, 'status' => 'published'], self::AJAX)->assertCreated();
        $passage = (int) DB::table('core_assessment_passages')->max('id');
        $this->question(['passage_id' => $passage, 'prompt' => 'Câu của bài đọc']);

        return $passage;
    }

    /**
     * @param  list<int>  $questionIds
     * @param  list<int>  $passageIds
     */
    private function quiz(array $questionIds, array $passageIds): int
    {
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes', [
            'title' => 'Đề định dạng', 'assessment_type' => 'exam', 'duration_minutes' => '60', 'max_attempts' => '1', 'show_result_mode' => 'immediately',
        ], self::AJAX)->assertCreated();
        $quiz = (int) DB::table('core_assessment_quizzes')->max('id');
        $section = (int) DB::table('core_assessment_quiz_sections')->where('quiz_id', $quiz)->value('id');
        $this->actingAs($this->admin)->postJson(self::ADMIN.'/quizzes/'.$quiz.'/questions', [
            'quiz_section_id' => $section, 'question_ids' => $questionIds, 'passage_ids' => $passageIds,
        ], self::AJAX)->assertCreated();

        return $quiz;
    }

    private function mediaRow(User $owner, int $customerId, string $type = 'image', string $status = 'ready'): int
    {
        $name = uniqid('m').($type === 'image' ? '.png' : '.mp3');

        return DB::table('media_files')->insertGetId([
            'customer_id' => $customerId, 'uploaded_by' => $owner->id,
            'file_type' => $type, 'mime_type' => $type === 'image' ? 'image/png' : 'audio/mpeg', 'original_name' => $name, 'display_name' => $name,
            'extension' => pathinfo($name, PATHINFO_EXTENSION), 'storage_disk' => 'media_local', 'storage_bucket' => 'lf-test-media', 'storage_region' => 'ap-southeast-1',
            'storage_key' => "tenants/{$customerId}/library/{$name}", 'checksum' => 'sha256:'.hash('sha256', $customerId.$name),
            'file_size_bytes' => 32, 'visibility' => 'private', 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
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
            'customer_id' => $customerId, 'name' => ucfirst($role).' '.uniqid(), 'email' => $role.'-'.$customerId.'-'.uniqid().'@example.test',
            'password' => Hash::make('password123'), 'role' => $role, 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }
}
