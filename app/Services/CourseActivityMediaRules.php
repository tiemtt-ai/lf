<?php

namespace App\Services;

class CourseActivityMediaRules
{
    public const OWNER_TYPE = 'course_activity';

    public const UPLOADED_TYPES = ['video', 'audio', 'document'];

    public static function isUploadedType(string $type): bool
    {
        return in_array($type, self::UPLOADED_TYPES, true);
    }

    /** The Media fits the Activity type by the same content rules its upload passed (MediaService). */
    public static function isCompatible(object $media, string $type): bool
    {
        return self::isUploadedType($type)
            && $media->file_type === $type
            && app(MediaService::class)->fileContentIsAllowed(
                $type,
                (string) $media->mime_type,
                $media->extension !== null ? strtolower((string) $media->extension) : null
            );
    }
}
