<?php

namespace App\Support\Ai;

/** One page image on the local disk and the text layer it came with, if any (ADR-0046 D2). */
final readonly class CapturePage
{
    public function __construct(
        public int $number,
        public string $path,
        public string $mimeType,
        public ?string $text = null,
    ) {}
}
