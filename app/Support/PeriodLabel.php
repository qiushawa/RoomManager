<?php

namespace App\Support;

/**
 * 節次名稱的顯示格式（與前端 utils/period.ts 的 toArabicPeriod 規則相同）。
 */
class PeriodLabel
{
    private const DIGITS = ['一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5, '六' => 6, '七' => 7, '八' => 8, '九' => 9];

    /**
     * 節次名稱轉阿拉伯數字：一 → 1、十一 → 11、第五節 → 5、中午午休／午休 → 午休。
     */
    public static function arabic(string $name): string
    {
        $raw = trim($name);
        if ($raw === '午休' || $raw === '中午午休') {
            return '午休';
        }

        $core = preg_replace(['/^第/u', '/節$/u'], '', $raw);
        if (ctype_digit($core)) {
            return (string) (int) $core;
        }
        if ($core === '十') {
            return '10';
        }
        if (preg_match('/^十(.)$/u', $core, $m) && isset(self::DIGITS[$m[1]])) {
            return (string) (10 + self::DIGITS[$m[1]]);
        }

        return isset(self::DIGITS[$core]) ? (string) self::DIGITS[$core] : $raw;
    }

    /**
     * 節次清單，例如「1、2、午休」。
     *
     * @param  iterable<int, string>  $names
     */
    public static function list(iterable $names): string
    {
        return collect($names)->map(fn ($name) => self::arabic((string) $name))->implode('、');
    }
}
