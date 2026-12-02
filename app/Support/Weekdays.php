<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * 星期（ISO：1=週一 … 7=週日）與日期區間的計算。
 */
class Weekdays
{
    private const LABELS = [1 => '一', 2 => '二', 3 => '三', 4 => '四', 5 => '五', 6 => '六', 7 => '日'];

    /**
     * 區間 [$from, $to]（含頭尾）內實際出現的星期。
     *
     * @return array<int, int>
     */
    public static function between(string $from, string $to): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();
        if ($start->gt($end)) {
            return [];
        }

        $days = [];
        for ($date = $start->copy(); $date->lte($end) && count($days) < 7; $date->addDay()) {
            $days[$date->dayOfWeekIso] = $date->dayOfWeekIso;
        }
        ksort($days);

        return array_values($days);
    }

    public static function occursBetween(int $weekday, string $from, string $to): bool
    {
        return in_array($weekday, self::between($from, $to), true);
    }

    /**
     * 所選星期中，在區間內沒有任何一天的星期。
     *
     * @param  array<int, int>  $weekdays
     * @return array<int, int>
     */
    public static function missingBetween(array $weekdays, string $from, string $to): array
    {
        $present = self::between($from, $to);

        return array_values(array_filter(
            array_map('intval', $weekdays),
            fn (int $day) => ! in_array($day, $present, true),
        ));
    }

    /**
     * @param  array<int, int>  $weekdays
     */
    public static function labels(array $weekdays): string
    {
        return implode('、', array_map(fn ($day) => '週'.(self::LABELS[(int) $day] ?? '?'), $weekdays));
    }
}
