{{--
    資料列：左欄標籤、右欄內容，以細線分隔。
    $rows：[['標籤', '內容'], ...]；內容一律跳脫。
    $withSchedule（預設 true）：接著列出日期與節次（單日兩列；跨日每天一列並附合計）。
    $afterRows：接在日期與節次之後的列（例如不通過原因）。
--}}
@php
    $period = fn (array $schedule) => \App\Support\PeriodLabel::list(array_column($schedule['slots'], 'name'));
    $scheduleRows = [];
    if ($withSchedule ?? true) {
        if (count($dateSchedules) === 1) {
            $scheduleRows[] = ['日期', $dateSchedules[0]['date']];
            $scheduleRows[] = ['節次', $period($dateSchedules[0])];
        } else {
            foreach ($dateSchedules as $index => $schedule) {
                $scheduleRows[] = [$index === 0 ? '日期' : '', $schedule['date'] . '　' . $period($schedule)];
            }
            $scheduleRows[] = ['合計', '共 ' . count($dateSchedules) . ' 天、' . $totalSlotCount . ' 節'];
        }
    }
    $allRows = array_merge($rows ?? [], $scheduleRows, $afterRows ?? []);
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse; border-top: 1px solid #e5e7eb;">
    @foreach ($allRows as [$label, $value])
        <tr>
            <td style="width: 88px; padding: 8px 12px 8px 0; border-bottom: 1px solid #e5e7eb; color: #6b7280; vertical-align: top; white-space: nowrap;">{{ $label }}</td>
            <td style="padding: 8px 0; border-bottom: 1px solid #e5e7eb; color: #111827; vertical-align: top;">{{ $value !== '' && $value !== null ? $value : '-' }}</td>
        </tr>
    @endforeach
</table>
