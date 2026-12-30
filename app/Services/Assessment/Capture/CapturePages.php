<?php

namespace App\Services\Assessment\Capture;

use App\Exceptions\DocumentCommandFailure;
use App\Exceptions\QuestionCaptureFailure;
use App\Services\DocumentProcessRunner;
use App\Support\Ai\CapturePage;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Throwable;

/**
 * Every source becomes page images on this server (ADR-0046 D2): photos are pages already; DOCX goes to PDF, PDF to one
 * image and one text layer per page. Page images are kept for the review screen.
 */
final class CapturePages
{
    public const MAX_PAGES = 20;

    private const MAX_TEXT = 20000;

    public function __construct(
        private readonly CaptureFiles $files,
        private readonly DocumentProcessRunner $runner,
    ) {}

    /**
     * @param  list<array{kind: string, media_file_id: int, name: string, from: int|null, to: int|null}>  $sources
     * @return list<array{number: int, path: string, mime: string, text: string|null, media_file_id: int|null}>
     *                                                                                                          media_file_id null: a new page image the caller stores
     */
    public function prepare(int $captureId, array $sources, string $workspace): array
    {
        $pages = [];
        foreach ($sources as $i => $source) {
            $path = $workspace.'/source-'.$i.'.'.$source['kind'];
            try {
                $this->files->copy((int) $source['media_file_id'], $captureId, $path);
            } catch (Throwable) {
                throw new QuestionCaptureFailure('file_unreadable');
            }
            if ($source['kind'] === 'image') {
                $pages[] = ['path' => $path, 'mime' => $this->imageMime($path), 'text' => null, 'media_file_id' => (int) $source['media_file_id']];
            } else {
                $pdf = $source['kind'] === 'docx' ? $this->toPdf($path, $workspace) : $path;
                array_push($pages, ...$this->fromPdf($pdf, $source['from'] ?? null, $source['to'] ?? null, $workspace));
            }
        }
        if ($pages === []) {
            throw new QuestionCaptureFailure('no_files');
        }
        if (count($pages) > self::MAX_PAGES) {
            throw new QuestionCaptureFailure('too_many_pages');
        }

        return array_map(fn (array $page, int $i) => ['number' => $i + 1] + $page, $pages, array_keys($pages));
    }

    /**
     * The pages of an earlier attempt, copied from Media again.
     *
     * @param  list<array{media_file_id: int, text: string|null}>  $stored
     * @return list<array{number: int, path: string, mime: string, text: string|null, media_file_id: int|null}>
     */
    public function restore(int $captureId, array $stored, string $workspace): array
    {
        return array_map(function (array $page, int $i) use ($captureId, $workspace): array {
            $path = $workspace.'/page-'.($i + 1);
            $this->files->copy((int) $page['media_file_id'], $captureId, $path);

            return ['number' => $i + 1, 'path' => $path, 'mime' => $this->imageMime($path), 'text' => $page['text'], 'media_file_id' => (int) $page['media_file_id']];
        }, $stored, array_keys($stored));
    }

    /** @param  array{number: int, path: string, mime: string, text: string|null}  $page */
    public static function forProvider(array $page): CapturePage
    {
        return new CapturePage($page['number'], $page['path'], $page['mime'], $page['text']);
    }

    public static function upload(string $path, int $number): UploadedFile
    {
        return new UploadedFile($path, 'page-'.$number.'.jpg', 'image/jpeg', null, true);
    }

    private function toPdf(string $docx, string $workspace): string
    {
        // Its own LibreOffice profile: two conversions never share one, and links inside the document are not fetched.
        $profile = $workspace.'/office-profile';
        mkdir($profile.'/user', 0700, true);
        file_put_contents($profile.'/user/registrymodifications.xcu', '<?xml version="1.0" encoding="UTF-8"?>
<oor:items xmlns:oor="http://openoffice.org/2001/registry" xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
<item oor:path="/org.openoffice.Office.Common/Security/Scripting"><prop oor:name="BlockUntrustedRefererLinks" oor:op="fuse"><value>true</value></prop></item>
<item oor:path="/org.openoffice.Office.Common/Security/Scripting"><prop oor:name="MacroSecurityLevel" oor:op="fuse"><value>3</value></prop></item>
</oor:items>');
        $out = $workspace.'/office-out';
        mkdir($out, 0700);
        $this->command('soffice_binary', ['-env:UserInstallation=file://'.$profile, '--headless', '--convert-to', 'pdf', '--outdir', $out, $docx], 300);
        $pdf = $out.'/'.pathinfo($docx, PATHINFO_FILENAME).'.pdf';
        if (! is_file($pdf)) {
            throw new QuestionCaptureFailure('file_unreadable');
        }

        return $pdf;
    }

    /** @return list<array{path: string, mime: string, text: string|null, media_file_id: null}> */
    private function fromPdf(string $pdf, ?int $from, ?int $to, string $workspace): array
    {
        $info = $this->command('pdfinfo_binary', [$pdf], 60);
        $count = preg_match('/^Pages:\s+(\d+)/m', $info, $m) ? (int) $m[1] : 0;
        if ($count < 1) {
            throw new QuestionCaptureFailure('file_unreadable');
        }
        $from ??= 1;
        $to = min($to ?? $count, $count);
        if ($from < 1 || $from > $to) {
            throw new QuestionCaptureFailure('page_range');
        }
        if ($to - $from + 1 > self::MAX_PAGES) {
            throw new QuestionCaptureFailure('too_many_pages');
        }

        $pages = [];
        for ($n = $from; $n <= $to; $n++) {
            $base = $workspace.'/pdf-'.$n;
            // Scaled to a fixed size, so a page of any paper size gives an image of a known weight.
            $this->command('pdftoppm_binary', ['-jpeg', '-jpegopt', 'quality=88', '-scale-to', (string) CaptureFiles::PAGE_PIXELS,
                '-f', (string) $n, '-l', (string) $n, '-singlefile', $pdf, $base], 120);
            if (! is_file($base.'.jpg')) {
                throw new QuestionCaptureFailure('file_unreadable');
            }
            $text = $this->command('pdftotext_binary', ['-layout', '-enc', 'UTF-8', '-f', (string) $n, '-l', (string) $n, $pdf, '-'], 60);
            $text = trim(mb_substr(mb_convert_encoding($text, 'UTF-8', 'UTF-8'), 0, self::MAX_TEXT), " \n\r\t\f\0");
            $pages[] = ['path' => $base.'.jpg', 'mime' => 'image/jpeg', 'text' => $text === '' ? null : $text, 'media_file_id' => null];
        }

        return $pages;
    }

    /**
     * @param  string  $binary  key of config media.processing.local_document
     * @param  list<string>  $arguments
     */
    private function command(string $binary, array $arguments, int $timeout): string
    {
        try {
            return $this->runner->run([(string) config('media.processing.local_document.'.$binary), ...$arguments], $timeout);
        } catch (DocumentCommandFailure $exception) {
            // 127: the tool is not installed on this server; anything else is about the file.
            throw new QuestionCaptureFailure($exception->exitCode === 127 ? 'convert_unavailable' : 'file_unreadable');
        } catch (RuntimeException) {
            throw new QuestionCaptureFailure('file_unreadable');
        }
    }

    private function imageMime(string $path): string
    {
        $mime = @getimagesize($path)['mime'] ?? null;
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new QuestionCaptureFailure('file_unreadable');
        }

        return $mime;
    }
}
