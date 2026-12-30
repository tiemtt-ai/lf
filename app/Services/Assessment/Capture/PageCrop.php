<?php

namespace App\Services\Assessment\Capture;

use RuntimeException;

/** Cuts a frame out of a page image LF made or cleaned itself (JPEG, PNG or WEBP, at most CaptureFiles::PAGE_PIXELS). */
final class PageCrop
{
    /** @param  array{x: float, y: float, w: float, h: float}  $frame  shares of the page */
    public static function jpeg(string $page, array $frame, string $target): void
    {
        $image = @imagecreatefromstring((string) file_get_contents($page));
        if ($image === false) {
            throw new RuntimeException('Page image cannot be read.');
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $x = (int) floor($frame['x'] * $width);
        $y = (int) floor($frame['y'] * $height);
        $w = max(1, min($width - $x, (int) ceil($frame['w'] * $width)));
        $h = max(1, min($height - $y, (int) ceil($frame['h'] * $height)));
        // On white: a PNG page may be transparent, JPEG is not.
        $cut = imagecreatetruecolor($w, $h);
        imagefill($cut, 0, 0, (int) imagecolorallocate($cut, 255, 255, 255));
        imagecopy($cut, $image, 0, 0, $x, $y, $w, $h);
        if (! imagejpeg($cut, $target, 90)) {
            throw new RuntimeException('Cut image cannot be written.');
        }
    }
}
