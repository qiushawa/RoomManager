<?php

namespace App\Services\Admin;

use App\Models\BlacklistReason;
use App\Models\Booking;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\TimeSlot;
use Illuminate\Support\Facades\DB;

/**
 * 「數據統計」頁資料：承接舊版「教室數據統計」的所有圖表。
 *
 * - 各教室借用次數
 * - 各問題發生次數
 * - 各教室問題發生次數
 * - 各教室完善率（1 - 問題次數 / 借用次數）
 * - 單一教室各問題發生次數
 * - 各時段借用熱度
 *
 * 借用次數以「使用日期落在學期內、狀態為待審核或已通過」的申請計算；
 * 問題次數以「建立於學期期間的黑名單紀錄」計算。
 */
class AdminStatisticsService
{
    /**
     * @return array<string, mixed>
     */
    public function build(?int $semesterId): array
    {
        $semesters = Semester::query()->orderByDesc('start_date')->get();
        $semester = ($semesterId ? $semesters->firstWhere('id', $semesterId) : null)
            ?? Semester::findByDate(now())
            ?? $semesters->first();

        $reasons = BlacklistReason::query()->orderBy('id')->get(['id', 'reason']);
        $rooms = Classroom::query()->orderBy('code')->get(['id', 'code', 'name', 'is_active']);
        $timeSlots = TimeSlot::query()->orderBy('start_time')->get(['id', 'name']);

        $semesterOptions = $semesters
            ->map(fn (Semester $s) => ['id' => (int) $s->id, 'label' => $s->display_name])
            ->values()
            ->all();

        if (! $semester) {
            return [
                'semester' => null,
                'semesters' => $semesterOptions,
                'rooms' => $rooms->map(fn ($room) => $this->roomRow($room, 0, 0, array_fill(0, $reasons->count(), 0)))->all(),
                'reasons' => $reasons->map(fn ($r) => ['id' => (int) $r->id, 'reason' => $r->reason, 'count' => 0])->all(),
                'slots' => $timeSlots->map(fn ($s) => ['name' => $s->name, 'count' => 0])->all(),
                'unassigned_problem_count' => 0,
            ];
        }

        $start = $semester->start_date->toDateString();
        $end = $semester->end_date->toDateString();

        $borrowByRoom = DB::table('booking_dates')
            ->join('bookings', 'booking_dates.booking_id', '=', 'bookings.id')
            ->whereBetween('booking_dates.date', [$start, $end])
            ->whereIn('bookings.status_enum', Booking::activeStatusEnums())
            ->selectRaw('bookings.classroom_id, count(DISTINCT bookings.id) as total')
            ->groupBy('bookings.classroom_id')
            ->pluck('total', 'bookings.classroom_id');

        $blacklistsInSemester = DB::table('blacklists')
            ->whereBetween('blacklists.created_at', ["{$start} 00:00:00", "{$end} 23:59:59"]);

        $problemsByRoom = (clone $blacklistsInSemester)
            ->whereNotNull('classroom_id')
            ->selectRaw('classroom_id, count(*) as total')
            ->groupBy('classroom_id')
            ->pluck('total', 'classroom_id');

        $unassigned = (clone $blacklistsInSemester)->whereNull('classroom_id')->count();

        $detailRows = (clone $blacklistsInSemester)
            ->join('blacklist_details', 'blacklist_details.blacklist_id', '=', 'blacklists.id')
            ->selectRaw('blacklists.classroom_id, blacklist_details.reason_id, count(*) as total')
            ->groupBy('blacklists.classroom_id', 'blacklist_details.reason_id')
            ->get();

        $reasonTotals = [];
        $roomReasonTotals = [];
        foreach ($detailRows as $row) {
            $reasonId = (int) $row->reason_id;
            $reasonTotals[$reasonId] = ($reasonTotals[$reasonId] ?? 0) + (int) $row->total;
            if ($row->classroom_id !== null) {
                $roomReasonTotals[(int) $row->classroom_id][$reasonId] = (int) $row->total;
            }
        }

        $slotPopularity = DB::table('booking_date_time_slot')
            ->join('booking_dates', 'booking_date_time_slot.booking_date_id', '=', 'booking_dates.id')
            ->join('bookings', 'booking_dates.booking_id', '=', 'bookings.id')
            ->whereBetween('booking_dates.date', [$start, $end])
            ->whereIn('bookings.status_enum', Booking::activeStatusEnums())
            ->selectRaw('booking_date_time_slot.time_slot_id, count(*) as total')
            ->groupBy('booking_date_time_slot.time_slot_id')
            ->pluck('total', 'booking_date_time_slot.time_slot_id');

        return [
            'semester' => [
                'id' => (int) $semester->id,
                'label' => $semester->display_name,
                'start_date' => $start,
                'end_date' => $end,
            ],
            'semesters' => $semesterOptions,
            'rooms' => $rooms->map(fn (Classroom $room) => $this->roomRow(
                $room,
                (int) ($borrowByRoom[$room->id] ?? 0),
                (int) ($problemsByRoom[$room->id] ?? 0),
                $reasons->map(fn ($reason) => (int) ($roomReasonTotals[$room->id][$reason->id] ?? 0))->all(),
            ))->all(),
            'reasons' => $reasons->map(fn ($reason) => [
                'id' => (int) $reason->id,
                'reason' => $reason->reason,
                'count' => (int) ($reasonTotals[$reason->id] ?? 0),
            ])->all(),
            'slots' => $timeSlots->map(fn ($slot) => [
                'name' => $slot->name,
                'count' => (int) ($slotPopularity[$slot->id] ?? 0),
            ])->all(),
            'unassigned_problem_count' => $unassigned,
        ];
    }

    /**
     * @param  array<int, int>  $problemsByReason
     * @return array<string, mixed>
     */
    private function roomRow(Classroom $room, int $borrowCount, int $problemCount, array $problemsByReason): array
    {
        return [
            'id' => (int) $room->id,
            'code' => $room->code,
            'name' => $room->name,
            'is_active' => (bool) $room->is_active,
            'borrow_count' => $borrowCount,
            'problem_count' => $problemCount,
            'perfect_rate' => $borrowCount > 0
                ? round(max(0, 1 - $problemCount / $borrowCount) * 100, 1)
                : null,
            'problems_by_reason' => array_values($problemsByReason),
        ];
    }
}
