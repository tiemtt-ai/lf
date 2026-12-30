<?php

namespace App\Exceptions;

use RuntimeException;

/** A capture that stopped, with the code stored in core_assessment_captures.error_code; never a provider's own message. */
final class QuestionCaptureFailure extends RuntimeException
{
    /** Every code has a sentence: lf.LF_assessment_capture_error_<code>. */
    public const CODES = [
        'no_files', 'file_rejected', 'file_unreadable', 'convert_unavailable', 'too_many_pages', 'page_range', 'scan_timeout',
        'not_enabled', 'quota', 'no_questions', 'nothing_made', 'output_too_long', 'refused', 'provider_busy', 'provider_failed', 'interrupted',
    ];

    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
