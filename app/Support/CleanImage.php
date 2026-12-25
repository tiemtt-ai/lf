<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Imagick;
use RuntimeException;

/**
 * The upright copy of an uploaded picture without its metadata (a phone photo carries where it was taken), in a temporary
 * file the caller deletes. HEIC becomes JPEG, so every browser shows it. Shared by the profile photo (ADR-0044) and the
 * tenant logo (ADR-0045).
 */
final class CleanImage
{
    /** Larger pictures are not decoded: a small file can hold one that fills the memory. */
    private const MAX_SIDE = 12000;

    /**
     * @param  array{0: int, 1: int}|null  $fit  scaled down to fit this width and height, never up
     *
     * @throws \Throwable when the file is not a picture that can be read
     */
    public static function from(UploadedFile $file, string $extension, ?array $fit = null): UploadedFile
    {
        $source = self::sourceFormat($file);
        $format = match (true) {
            in_array($extension, ['heic', 'heif', 'jpg', 'jpeg'], true) => 'jpeg',
            default => $extension,
        };
        $path = tempnam(sys_get_temp_dir(), 'lf-image-');
        try {
            if (! class_exists(Imagick::class)) {
                // A server without Imagick cannot read HEIC; the others are kept as they came.
                if ($source === 'heic') {
                    throw new RuntimeException('HEIC needs Imagick.');
                }
                copy($file->getRealPath(), $path);

                return new UploadedFile($path, $file->getClientOriginalName(), $file->getMimeType(), null, true);
            }

            // The format is named, so Imagick never picks another reader (SVG, MVG…) from what the file contains.
            $image = new Imagick($source.':'.$file->getRealPath());
            if ($image->getNumberImages() > 1) {
                $image->setIteratorIndex(0);
                $image = $image->getImage();
            }
            $image->autoOrient();
            $image->stripImage();
            if ($fit !== null && ($image->getImageWidth() > $fit[0] || $image->getImageHeight() > $fit[1])) {
                $image->thumbnailImage($fit[0], $fit[1], true);
            }
            $image->setImageFormat($format);
            if ($format === 'jpeg') {
                $image->setImageCompressionQuality(90);
            }
            $image->writeImage($format.':'.$path);
            $image->clear();
        } catch (\Throwable $exception) {
            @unlink($path);

            throw $exception;
        }
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.'.($format === 'jpeg' ? 'jpg' : $format);

        return new UploadedFile($path, $name, 'image/'.$format, null, true);
    }

    /** What the file really is, whatever its name says. */
    private static function sourceFormat(UploadedFile $file): string
    {
        if (in_array($file->getMimeType(), ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'], true)) {
            return 'heic';
        }
        $info = @getimagesize($file->getRealPath());
        $format = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => 'jpeg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => throw new RuntimeException('Not a JPEG, PNG, WEBP or HEIC picture.'),
        };
        if (max($info[0], $info[1]) > self::MAX_SIDE) {
            throw new RuntimeException('The picture has too many pixels.');
        }

        return $format;
    }
}
