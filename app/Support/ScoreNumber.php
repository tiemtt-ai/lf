<?php

namespace App\Support;

/**
 * Điểm số hiển thị trên trang (học viên, giáo viên, quản trị): tối đa 2 chữ số thập phân, bỏ số 0 thừa,
 * dấu thập phân theo ngôn ngữ (vi: "37,5"; en: "37.5"). Chỉ dùng để hiển thị,
 * không dùng cho giá trị gửi về server.
 */
final class ScoreNumber
{
    public static function format(mixed $value, int $decimals = 2): string
    {
        $text = rtrim(rtrim(number_format((float) $value, $decimals, '.', ''), '0'), '.');

        return app()->getLocale() === 'vi' ? str_replace('.', ',', $text) : $text;
    }
}
