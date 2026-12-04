<?php

namespace App\Services\Assessment;

use Closure;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Văn bản có đánh dấu of the Kiểm tra module (ADR-0036 D7, core_assessment_question_contents Amendment 2026-11-27).
 * Content is stored as text, never HTML; this turns it into HTML when shown, escaping everything else:
 *
 *   **đậm**  *nghiêng*  __gạch chân__  ^{trên}  _{dưới}  \( công thức \)  line breaks  \* \_ \^ \{ \} \[ \| \\ (the sign itself)
 *
 * Two block marks stand on lines of their own (ADR-0036 Amendment 1.6, đợt 3E):
 *
 *   | ô | ô |      a table: consecutive lines starting and ending with `|`; a second line of `---` cells makes the first
 *   |---|---|     one its header. At most 10 columns and 30 rows, no merged cells; a block that breaks this is text.
 *   [[image:n]]  image n of the question or passage (`prompt_image`, sort_order n), `|small` or `|wide` for its size.
 *
 * Điền chỗ trống (D8.3) puts its blanks in the prompt as `[[n]]`, outside formulas; a caller that draws blanks passes
 * `$blank`, which gives the HTML of blank n. Everywhere else `[[n]]` is text.
 *
 * A formula is left to the browser (KaTeX with mhchem, resources/js/assessment-math.js): it becomes
 * `<span class="lf-math" data-tex="…">\(…\)</span>`, readable as text until drawn. A mark without its closing pair
 * stays as typed. `plain` content (everything written before D7, and Excel imports) is shown exactly as before.
 */
final class AssessmentMarkup
{
    public const PLAIN = 'plain';

    public const MARKUP = 'markup';

    public const FORMATS = [self::PLAIN, self::MARKUP];

    /** Placeholders live in the Unicode private use area, which typed content never needs. */
    private const PRIVATE_USE = '/[\x{E000}-\x{F8FF}]/u';

    /** A blank `[[n]]`: one or two digits, 1–20 are the ones a question may use. */
    private const BLANK = '\\[\\[([1-9][0-9]?)\\]\\]';

    /** A line holding only an image `[[image:n]]`, `[[image:n|small]]` or `[[image:n|wide]]` (D7.11). */
    private const IMAGE_LINE = '/^\s*\[\[image:([1-9])(?:\|(small|wide))?\]\]\s*$/u';

    /** A table line starts and ends with `|` (D7.10). */
    private const TABLE_LINE = '/^\s*\|.*\|\s*$/u';

    public const TABLE_MAX_COLUMNS = 10;

    public const TABLE_MAX_ROWS = 30;

    public const IMAGE_SIZES = ['small', 'medium', 'wide'];

    /**
     * @param  Closure(int): string|null  $blank  the HTML of blank n
     * @param  array<int, array{url: string|null, id?: int}>|null  $images  image n (see figures()); null leaves image lines out
     */
    public static function html(?string $text, ?string $format, ?Closure $blank = null, ?array $images = null): HtmlString
    {
        $text = (string) $text;
        if ($format === self::MARKUP) {
            return new HtmlString(self::render($text, $blank, $images));
        }

        return new HtmlString($blank === null ? e($text) : (string) preg_replace_callback(
            '/'.self::BLANK.'/u', fn (array $m) => $blank((int) $m[1]), e($text),
        ));
    }

    /** An option, a statement or a transcript: inline marks only, so a table or image line stays text (D7.10.4). */
    public static function line(?string $text, ?string $format): HtmlString
    {
        $text = (string) $text;

        return new HtmlString($format === self::MARKUP
            ? self::inline(str_replace(["\r\n", "\r"], "\n", (string) preg_replace(self::PRIVATE_USE, '', $text)))
            : e($text));
    }

    /**
     * The editor's preview: images are numbered boxes, since new uploads have no URL until saved. With `$blanks` (the
     * Điền chỗ trống rows of the form, by number: kind and choice texts) each [[n]] is drawn as the student sees it, a
     * field to type in or a list to pick from (rà UI 2026-12-03); a number without a row reads "(n) ____".
     *
     * @param  array<int, array{kind: string, choices: list<string>}>|null  $blanks
     */
    public static function preview(?string $text, ?array $blanks = null): HtmlString
    {
        $draw = $blanks === null ? null : function (int $no) use ($blanks): string {
            $blank = $blanks[$no] ?? null;
            if ($blank === null) {
                return '<span class="lf-blank-ref">'.e(self::blankText($no)).'</span>';
            }
            $label = e(__('lf.LF_assessment_question_blank_label', ['no' => $no]));
            if ($blank['kind'] === 'select') {
                $options = '<option value="">'.e('('.$no.')').'</option>';
                foreach ($blank['choices'] as $choice) {
                    $options .= '<option>'.e(self::plain($choice, self::MARKUP)).'</option>';
                }

                return '<select class="ui-markup-blank ui-markup-blank--select" aria-label="'.$label.'">'.$options.'</select>';
            }

            return '<input type="text" class="ui-markup-blank" aria-label="'.$label.'" placeholder="('.$no.')" autocomplete="off">';
        };

        return new HtmlString(self::render((string) $text, $draw, true));
    }

    /** A question's prompt where it is read, not answered: Điền chỗ trống shows its blanks as `(n) ____`. */
    public static function prompt(?string $text, ?string $format, ?string $questionType, ?array $images = null): HtmlString
    {
        return self::html($text, $format, $questionType === 'fill_blank'
            ? fn (int $n) => '<span class="lf-blank-ref">'.e(self::blankText($n)).'</span>' : null, $images);
    }

    /**
     * The images a snapshot media list holds, by number: `prompt_image` rows by their sort_order (lists written before
     * 3E have none, so their position) => the file and the URL the page was given for it.
     *
     * @param  iterable<array{media_file_id: int, media_role: string, sort_order?: int}>  $media
     * @param  array<int|string, string|null>  $urls  media_file_id => URL
     * @return array<int, array{url: string|null, id: int}>
     */
    public static function figures(iterable $media, array|\ArrayAccess $urls): array
    {
        $figures = [];
        foreach ($media as $item) {
            if (($item['media_role'] ?? null) === 'prompt_image') {
                $figures[(int) ($item['sort_order'] ?? count($figures) + 1)] = ['url' => $urls[$item['media_file_id']] ?? null, 'id' => (int) $item['media_file_id']];
            }
        }

        return $figures;
    }

    /** The image numbers a text places on its own lines (D7.11). @return list<int> */
    public static function placed(?string $text, ?string $format): array
    {
        if ($format !== self::MARKUP || ! str_contains((string) $text, '[[image:')) {
            return [];
        }
        $found = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", (string) $text)) as $line) {
            if (preg_match(self::IMAGE_LINE, $line, $m)) {
                $found[(int) $m[1]] = (int) $m[1];
            }
        }

        return array_values($found);
    }

    /**
     * The editor's text with every saved image on a line of its own: the form adds images only through the Ảnh tool
     * and keeps only the images its text places (rà UI 2026-12-03), so an image saved below the text (D7.11.3) opens
     * as an image line at the end, where it showed.
     *
     * @param  list<int>  $numbers  the image numbers that hold an image
     */
    public static function withImageLines(?string $text, array $numbers): ?string
    {
        $missing = array_values(array_diff($numbers, self::placed($text, self::MARKUP)));
        if ($missing === []) {
            return $text;
        }
        sort($missing);
        $lines = implode("\n", array_map(fn (int $n): string => '[[image:'.$n.']]', $missing));

        return rtrim((string) $text) === '' ? $lines : rtrim((string) $text)."\n".$lines;
    }

    /**
     * A media list without the images its text already places: they are shown where the text puts them, the others
     * below it as before (D7.11.3).
     *
     * @param  list<array{media_file_id: int, media_role: string, sort_order?: int}>  $media
     * @return list<array{media_file_id: int, media_role: string, sort_order?: int}>
     */
    public static function unplaced(array $media, ?string $text, ?string $format): array
    {
        $placed = self::placed($text, $format);
        if ($placed === []) {
            return $media;
        }
        $n = 0;

        return array_values(array_filter($media, function (array $item) use ($placed, &$n): bool {
            if (($item['media_role'] ?? null) !== 'prompt_image') {
                return true;
            }
            $n++;

            return ! in_array((int) ($item['sort_order'] ?? $n), $placed, true);
        }));
    }

    /** How lists and other text-only places show blank n. */
    public static function blankText(int $n): string
    {
        return '('.$n.') ____';
    }

    /** The blank numbers a prompt uses, in order of first appearance. @return list<int> */
    public static function blanks(?string $text, ?string $format): array
    {
        return array_values(array_unique(self::blankMarks($text, $format)));
    }

    /** Every `[[n]]` of a prompt in order, a number used twice listed twice. @return list<int> */
    public static function blankMarks(?string $text, ?string $format): array
    {
        $found = [];
        self::html($text, $format, function (int $n) use (&$found) {
            $found[] = $n;

            return '';
        });

        return $found;
    }

    /**
     * The text without its marks, for lists, excerpts and titles; `$blanks` shows `[[n]]` as `(n) ____`. A table's rows
     * stand a line each, or apart by `$rowGlue` where the text goes on one line.
     */
    public static function plain(?string $text, ?string $format, bool $blanks = false, string $rowGlue = "\n"): string
    {
        $text = (string) $text;
        if ($format !== self::MARKUP) {
            return $blanks ? (string) preg_replace_callback('/'.self::BLANK.'/u', fn (array $m) => self::blankText((int) $m[1]), $text) : $text;
        }

        $html = (string) preg_replace('/<span class="lf-math" data-tex="([^"]*)">.*?<\/span>/su', '$1',
            self::render($text, $blanks ? fn (int $n) => e(self::blankText($n)) : null));
        // A table reads a row per line, its cells apart by " | " (D7.10.6).
        $html = (string) preg_replace(['/<div class="lf-table-wrap">/u', '/<\/t[hd]>\s*<t[hd]>/u', '/<\/tr>\s*(?=(?:<\/thead><tbody>)?<tr>)/u', '/<\/tr>\s*/u'],
            ["\n", ' | ', $rowGlue, "\n"], $html);
        $text = html_entity_decode(strip_tags(str_replace('<br>', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\n{3,}/u', "\n\n", $text), "\n");
    }

    /**
     * The text as `plain()` reads it, on one line and cut to `$limit` characters: the name of a file the text shows, as
     * the Media library lists it (`Nhìn hình (1) ____ …`, not the marks and lines of the editor). A table's rows stay
     * apart (`A | B / 1 | 2`).
     */
    public static function excerpt(?string $text, ?string $format, bool $blanks, int $limit): string
    {
        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', self::plain($text, $format, $blanks, ' / '))), $limit, '…');
    }

    /**
     * Lists show a question by its prompt as text: rows read with `prompt` and `content_format` get the prompt
     * without marks, in place.
     *
     * @template T of iterable<object>
     *
     * @param  T  $rows
     * @return T
     */
    public static function plainPrompts(iterable $rows): iterable
    {
        foreach ($rows as $row) {
            if (property_exists($row, 'prompt')) {
                $row->prompt = self::plain($row->prompt, $row->content_format ?? null, ($row->question_type ?? null) === 'fill_blank');
            }
        }

        return $rows;
    }

    /**
     * Plain content to open in the editor, which saves markup: signs that would become marks get a backslash, so the
     * text still shows as it did. Text that has nothing to change is returned as is.
     */
    public static function fromPlain(?string $text): string
    {
        $text = (string) $text;
        if (self::render($text) === str_replace("\n", '<br>', e($text))) {
            return $text;
        }

        $text = (string) preg_replace('/([\\\\*_^{}|])/u', '\\\\$1', $text);

        // `\[` keeps an image line as text; a blank `[[n]]` of plain content stays a blank.
        return (string) preg_replace('/\[\[image:/u', '\\\\[[image:', $text);
    }

    /**
     * The text cut into blocks: a table, an image line, or the text between them. One empty line next to a block is
     * the break that sets it apart, so it is not drawn again.
     *
     * @param  array<int, array{url: string|null, id: int}>|true|null  $images  true draws numbered boxes (the editor's preview)
     */
    private static function render(string $text, ?Closure $blank = null, array|true|null $images = null): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) preg_replace(self::PRIVATE_USE, '', $text));
        if (! str_contains($text, '|') && ! str_contains($text, '[[image:')) {
            return self::inline($text, $blank);
        }
        $lines = explode("\n", $text);
        $html = [];
        $buffer = [];
        $flush = function (bool $beforeBlock) use (&$buffer, &$html, $blank): void {
            if ($beforeBlock && $buffer !== [] && end($buffer) === '') {
                array_pop($buffer);
            }
            if ($buffer !== []) {
                $html[] = self::inline(implode("\n", $buffer), $blank);
            }
            $buffer = [];
        };
        $afterBlock = false;
        for ($i = 0, $count = count($lines); $i < $count; $i++) {
            $line = $lines[$i];
            if (preg_match(self::IMAGE_LINE, $line, $m)) {
                $flush(true);
                $html[] = self::figure((int) $m[1], $m[2] ?? 'medium', $images);
                $afterBlock = true;

                continue;
            }
            if (preg_match(self::TABLE_LINE, $line)) {
                $block = [$line];
                while ($i + 1 < $count && preg_match(self::TABLE_LINE, $lines[$i + 1])) {
                    $block[] = $lines[++$i];
                }
                $table = self::table($block, $blank);
                if ($table !== null) {
                    $flush(true);
                    $html[] = $table;
                    $afterBlock = true;

                    continue;
                }
                array_push($buffer, ...$block);
                $afterBlock = false;

                continue;
            }
            if ($afterBlock && $line === '' && $buffer === []) {
                $afterBlock = false;

                continue;
            }
            $afterBlock = false;
            $buffer[] = $line;
        }
        $flush(false);

        return implode('', $html);
    }

    /** @param  array<int, array{url: string|null, id: int}>|true|null  $images */
    private static function figure(int $n, string $size, array|true|null $images): string
    {
        // Where images are not drawn (lists, a missing file) the line still breaks the text.
        if ($images === null) {
            return '<br>';
        }
        // The editor's preview: a numbered box, which the form fills with the picture its image slot n holds.
        if ($images === true) {
            return '<div class="lf-figure lf-figure--'.$size.' lf-figure--placeholder" data-figure="'.$n.'">'.e(__('lf.LF_assessment_markup_image_alt', ['number' => $n])).'</div>';
        }
        $url = $images[$n]['url'] ?? null;
        if ($url === null) {
            // An image of the text whose file is still being processed (just uploaded) says so where it will stand.
            return isset($images[$n]) ? '<div class="lf-figure lf-figure--'.$size.' lf-figure--placeholder">'
                .e(__('lf.LF_assessment_markup_image_alt', ['number' => $n]).' · '.__('lf.LF_assessment_passage_media_processing')).'</div>' : '<br>';
        }

        // data-exam-media: an expired link is fetched again like the other media of the paper.
        $media = isset($images[$n]['id']) ? ' data-exam-media="'.(int) $images[$n]['id'].'"' : '';

        return '<figure class="lf-figure lf-figure--'.$size.'"><img'.$media.' src="'.e($url).'" alt="'.e(__('lf.LF_assessment_markup_image_alt', ['number' => $n])).'" loading="lazy"></figure>';
    }

    /**
     * A table block, or null when it breaks the rules and stays text (D7.10).
     *
     * @param  list<string>  $lines
     */
    private static function table(array $lines, ?Closure $blank): ?string
    {
        $rows = array_map(fn (string $line) => self::cells($line), $lines);
        $header = count($rows) > 1 && $rows[1] !== [] && collect($rows[1])->every(fn (string $cell) => (bool) preg_match('/^\s*:?-{3,}:?\s*$/u', $cell));
        if ($header) {
            array_splice($rows, 1, 1);
        }
        $columns = max(array_map('count', $rows));
        if ($columns < 1 || $columns > self::TABLE_MAX_COLUMNS || count($rows) > self::TABLE_MAX_ROWS) {
            return null;
        }
        $row = function (array $cells, string $tag) use ($columns, $blank): string {
            $cells = array_pad($cells, $columns, '');

            return '<tr>'.implode('', array_map(fn (string $cell) => '<'.$tag.'>'.self::inline(trim($cell), $blank).'</'.$tag.'>', $cells)).'</tr>';
        };
        $head = $header ? '<thead>'.$row(array_shift($rows), 'th').'</thead>' : '';

        return '<div class="lf-table-wrap"><table class="lf-table">'.$head.'<tbody>'.implode('', array_map(fn (array $cells) => $row($cells, 'td'), $rows)).'</tbody></table></div>';
    }

    /** The cells of a table line: split on `|` not kept by a backslash, nor inside a formula. @return list<string> */
    private static function cells(string $line): array
    {
        $line = trim($line);
        $line = substr($line, 1, -1);
        $cells = [];
        $cell = '';
        $math = false;
        for ($i = 0, $length = strlen($line); $i < $length; $i++) {
            $char = $line[$i];
            if ($char === '\\' && $i + 1 < $length) {
                $next = $line[$i + 1];
                if (! $math && $next === '(') {
                    $math = true;
                } elseif ($math && $next === ')') {
                    $math = false;
                }
                $cell .= $char.$next;
                $i++;

                continue;
            }
            if ($char === '|' && ! $math) {
                $cells[] = $cell;
                $cell = '';

                continue;
            }
            $cell .= $char;
        }
        $cells[] = $cell;

        return $cells;
    }

    /** Text without blocks: formulas, kept signs, blanks, inline marks and line breaks. */
    private static function inline(string $text, ?Closure $blank = null): string
    {
        $kept = [];
        $keep = function (string $html) use (&$kept): string {
            $kept[] = $html;

            return mb_chr(0xE000 + count($kept) - 1);
        };

        // One pass from the left: a formula (nothing inside it is a mark), a sign kept by its backslash, or a blank.
        $text = (string) preg_replace_callback('/\\\\\((.+?)\\\\\)|\\\\([*_^\\\\{}\[|])'.($blank ? '|'.self::BLANK : '').'/su', fn (array $m) => match (true) {
            isset($m[3]) => $keep($blank((int) $m[3])),
            isset($m[2]) && $m[2] !== '' => $keep(e($m[2])),
            default => $keep('<span class="lf-math" data-tex="'.e(trim($m[1])).'">'.e($m[0]).'</span>'),
        }, $text);

        $html = e($text);
        foreach ([
            '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u' => '<strong>$1</strong>',
            '/__(?=\S)(.+?)(?<=\S)__/u' => '<u>$1</u>',
            '/\*(?=\S)(.+?)(?<=\S)\*/u' => '<em>$1</em>',
            '/\^\{([^{}\n]+)\}/u' => '<sup>$1</sup>',
            '/_\{([^{}\n]+)\}/u' => '<sub>$1</sub>',
        ] as $pattern => $replacement) {
            $html = (string) preg_replace($pattern, $replacement, $html);
        }
        $html = str_replace("\n", '<br>', $html);

        return (string) preg_replace_callback('/[\x{E000}-\x{F8FF}]/u', fn (array $m) => $kept[mb_ord($m[0]) - 0xE000] ?? '', $html);
    }
}
