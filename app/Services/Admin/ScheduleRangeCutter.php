<?php

namespace App\Services\Admin;

use App\Models\CourseSchedule;
use App\Support\Weekdays;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 從課表／長期借用列中「挖掉」一段期間，只影響所選期間：
 * - 期間之前、之後的部分保留（必要時把一列拆成前後兩列）
 * - 起日一律提到今天以後：已過去的節次是使用紀錄，不會被刪改
 * - 拆出來的部分若在期間內沒有該星期的任何一天（使用次數為零），直接捨棄
 *
 * 呼叫端需自行包在交易中，並先以 lockForUpdate 取得列。
 */
class ScheduleRangeCutter
{
    /**
     * @param  Collection<int, CourseSchedule>  $rows
     * @return int 受影響（被縮短、拆分或刪除）的列數
     */
    public static function cut(Collection $rows, string $from, string $to): int
    {
        $from = max(Carbon::parse($from)->toDateString(), now()->toDateString());
        $to = Carbon::parse($to)->toDateString();
        if ($from > $to) {
            return 0;
        }

        $dayBefore = Carbon::parse($from)->subDay()->toDateString();
        $dayAfter = Carbon::parse($to)->addDay()->toDateString();
        $affected = 0;

        foreach ($rows as $row) {
            $start = $row->start_date?->toDateString();
            $end = $row->end_date?->toDateString();
            if ($start === null || $end === null || $end < $from || $start > $to) {
                continue;
            }

            $affected++;
            $weekday = (int) $row->day_of_week;
            $keepBefore = $start < $from && Weekdays::occursBetween($weekday, $start, $dayBefore);
            $keepAfter = $end > $to && Weekdays::occursBetween($weekday, $dayAfter, $end);

            if ($keepAfter) {
                if ($keepBefore) {
                    // 期間落在中間：拆成前後兩段
                    $after = $row->replicate(['created_at', 'updated_at']);
                    $after->start_date = $dayAfter;
                    $after->save();
                    $after->timeSlots()->sync($row->timeSlots()->pluck('time_slots.id')->all());
                    $row->update(['end_date' => $dayBefore]);
                } else {
                    $row->update(['start_date' => $dayAfter]);
                }
            } elseif ($keepBefore) {
                $row->update(['end_date' => $dayBefore]);
            } else {
                $row->delete();
            }
        }

        return $affected;
    }
}
