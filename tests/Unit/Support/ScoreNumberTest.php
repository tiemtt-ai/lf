<?php

namespace Tests\Unit\Support;

use App\Support\ScoreNumber;
use Tests\TestCase;

class ScoreNumberTest extends TestCase
{
    public function test_vietnamese_uses_a_decimal_comma_and_drops_trailing_zeros(): void
    {
        app()->setLocale('vi');

        $this->assertSame('120,83', ScoreNumber::format('120.8333'));
        $this->assertSame('37,5', ScoreNumber::format(37.50));
        $this->assertSame('50', ScoreNumber::format('50.00'));
        $this->assertSame('1200', ScoreNumber::format(1200));
    }

    public function test_english_keeps_the_decimal_point(): void
    {
        app()->setLocale('en');

        $this->assertSame('120.83', ScoreNumber::format('120.8333'));
        $this->assertSame('37.5', ScoreNumber::format(37.5));
    }
}
