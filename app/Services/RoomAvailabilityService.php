<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Classroom;
use App\Models\TimeSlot;
use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class RoomAvailabilityService
{
    /** @var Collection */
    protected $timeSlots;

    private const LEVEL_MANUAL_LONG_TERM = 15;

    public function __construct()
    {
        // 載入所有時段並依開始時間排序，用於計算區間
        $this->timeSlots = TimeSlot::orderBy('start_time')->get();
    }

    // --- 主要邏輯 ---

    /**
     * 取得特定教室、日期範圍內的佔用狀況
     *
     * @param int|null $excludeBookingId 排除的短期申請（管理端檢視某筆申請時，不把它自己算成佔用）
     */
    /**
     * @param  bool  $withRefs  後台用：每格附上來源紀錄的 id（booking_id／schedule_id），供點選跳轉；前台不提供
     */
    public function getOccupiedData(int $classroomId, Carbon $startDate, Carbon $endDate, ?int $excludeBookingId = null, bool $withRefs = false): array
    {
        $room = Classroom::find($classroomId);
        if (!$room) {
            return [];
        }

        return $this->calculateOccupancy($room, $startDate, $endDate, null, $excludeBookingId, $withRefs);
    }

    /**
     * 批次取得多間教室的佔用狀況
     * @param Collection<int, Classroom> $rooms 必須預先載入 bookings, courseSchedules (範圍內)
     */
    public function getBatchOccupiedData(Collection $rooms, Carbon $startDate, Carbon $endDate): array
    {
        // 預先取出範圍內的假日 (一次查詢)
        $holidays = Holiday::whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])->get();

        $result = [];
        foreach ($rooms as $room) {
            $result[$room->code] = $this->calculateOccupancy($room, $startDate, $endDate, $holidays);
        }

        return $result;
    }

    private function calculateOccupancy(Classroom $room, Carbon $startDate, Carbon $endDate, ?Collection $holidays = null, ?int $excludeBookingId = null, bool $withRefs = false): array
    {
        if (is_null($holidays)) {
            $holidays = Holiday::whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])->get();
        }

        $room->loadMissing([
            'bookings.bookingDates.timeSlots',
            'courseSchedules.timeSlots',
        ]);

        // 先將短期借用依日期索引，避免每一天都重新掃描所有 booking。
        $bookingsByDate = [];
        $activeBookings = $room->bookings
            ->whereIn('status_enum', Booking::activeStatusEnums())
            ->when($excludeBookingId !== null, fn ($bookings) => $bookings->where('id', '!=', $excludeBookingId));
        foreach ($activeBookings as $booking) {
            $status = $booking->status_enum === Booking::STATUS_PENDING ? Booking::STATUS_PENDING : Booking::STATUS_APPROVED;
            $bookingLevel = (int) ($booking->level ?? Booking::levelForStatus($status));
            $basePayload = [
                'status' => $status,
                'level' => $bookingLevel,
                'title' => $booking->reason,
                'applicant' => $booking->borrower ? $booking->borrower->name : null,
                'instructor' => $booking->teacher,
                'booking_id' => (int) $booking->id,
            ];

            $bookingDates = $booking->bookingDates
                ->filter(fn ($bookingDate) => !empty($bookingDate->date))
                ->values();

            if ($bookingDates->isNotEmpty()) {
                foreach ($bookingDates as $bookingDate) {
                    $dateKey = $bookingDate->date?->format('Y-m-d');
                    if (empty($dateKey)) {
                        continue;
                    }

                    $slots = $bookingDate->timeSlots->pluck('name')->values()->all();
                    if (empty($slots)) {
                        continue;
                    }

                    $bookingsByDate[$dateKey][] = $basePayload + ['slots' => $slots];
                }
            }
        }

        $occupiedData = [];
        $currentDate = $startDate->copy();

        while ($currentDate->lte($endDate)) {
            $dateStr = $currentDate->format('Y-m-d');
            $occupiedSlots = collect();

            // 檢查假日
            $holiday = $holidays->firstWhere('date', $dateStr);
            if ($holiday && !$holiday->is_release_slot) {
                $occupiedData[$dateStr] = $this->timeSlots->pluck('name')->mapWithKeys(function ($name) {
                    return [$name => 'holiday'];
                })->toArray();
                $currentDate->addDay();
                continue;
            }

            // 檢查固定課表與長期借用：只看課程自身的生效期間（上課週），與學期無關
            $courses = $room->courseSchedules
                ->where('day_of_week', $currentDate->dayOfWeekIso)
                ->filter(fn ($course) => $course->isActiveOn($dateStr));
            foreach ($courses as $course) {
                $slots = $course->timeSlots->pluck('name')->values()->all();
                $scheduleLevel = $this->resolveSchedulePriorityLevel((string) ($course->type ?? 'manual'));
                foreach ($slots as $slot) {
                    $occupiedSlots->push([
                        'slot' => $slot,
                        'status' => 'course',
                        'level' => $scheduleLevel,
                        'title' => $course->course_name,
                        'instructor' => $course->teacher_name,
                        'schedule_id' => (int) $course->id,
                    ]);
                }
            }

            // 檢查短期預約（新結構優先，舊資料相容）
            foreach ($bookingsByDate[$dateStr] ?? [] as $bookingData) {
                foreach ($bookingData['slots'] as $slot) {
                    $occupiedSlots->push([
                        'slot' => $slot,
                        'status' => $bookingData['status'],
                        'level' => (int) ($bookingData['level'] ?? Booking::LEVEL_PENDING),
                        'title' => $bookingData['title'],
                        'applicant' => $bookingData['applicant'],
                        'instructor' => $bookingData['instructor'],
                        'booking_id' => $bookingData['booking_id'],
                    ]);
                }
            }

            if ($occupiedSlots->isNotEmpty()) {
                $bestBySlot = [];
                foreach ($occupiedSlots as $item) {
                    $slotName = (string) ($item['slot'] ?? '');
                    if ($slotName === '') {
                        continue;
                    }

                    $current = $bestBySlot[$slotName] ?? null;
                    if ($current === null) {
                        $bestBySlot[$slotName] = $item;
                        continue;
                    }

                    $currentLevel = (int) ($current['level'] ?? 0);
                    $nextLevel = (int) ($item['level'] ?? 0);
                    if ($nextLevel > $currentLevel) {
                        $bestBySlot[$slotName] = $item;
                    }
                }

                $occupiedData[$dateStr] = collect($bestBySlot)
                    ->mapWithKeys(function ($item, $slotName) use ($withRefs) {
                        $val = ['status' => $item['status']];
                        if (!empty($item['title'])) $val['title'] = $item['title'];
                        if (!empty($item['applicant'])) $val['applicant'] = $item['applicant'];
                        if (!empty($item['instructor'])) $val['instructor'] = $item['instructor'];
                        if ($withRefs && !empty($item['booking_id'])) $val['booking_id'] = $item['booking_id'];
                        if ($withRefs && !empty($item['schedule_id'])) $val['schedule_id'] = $item['schedule_id'];
                        return [$slotName => $val];
                    })
                    ->toArray();
            }

            $currentDate->addDay();
        }

        return $occupiedData;
    }

    private function resolveSchedulePriorityLevel(string $type): int
    {
        if ($type === 'course') {
            return Booking::LEVEL_COURSE;
        }

        return self::LEVEL_MANUAL_LONG_TERM;
    }

}
