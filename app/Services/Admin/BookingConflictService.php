<?php

namespace App\Services\Admin;

use App\Models\Booking;
use App\Models\CourseSchedule;
use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 找出短期借用申請與其他佔用來源（其他借用、課表/長期借用、假日）的時段衝突。
 *
 * 由於 booking_slot_locks 有唯一鍵，兩筆 pending/approved 借用本身不會重疊；
 * 但「不通過 / 已取消」的申請若要重新改為通過，仍可能撞上其他借用的鎖，
 * 而課表與假日則可能在申請送出後才被匯入，因此三種來源都要比對。
 */
class BookingConflictService
{
    public const TYPE_BOOKING = 'booking';

    public const TYPE_COURSE = 'course';

    public const TYPE_HOLIDAY = 'holiday';

    /**
     * 批次計算多筆借用的衝突。
     *
     * @param  Collection<int, Booking>  $bookings  需預先載入 bookingDates.timeSlots
     * @return array<int, array<int, array{type:string,date:string,slot:string,title:string,detail:?string,booking_id:?int}>>
     */
    public function conflictsFor(Collection $bookings): array
    {
        $bookings = $bookings->filter(fn (Booking $b) => $b->classroom_id !== null)->values();
        if ($bookings->isEmpty()) {
            return [];
        }

        $bookings->loadMissing('bookingDates.timeSlots');

        $requested = $this->requestedSlots($bookings);
        if ($requested->isEmpty()) {
            return [];
        }

        $dates = $requested->pluck('date')->unique()->values();
        $classroomIds = $requested->pluck('classroom_id')->unique()->values();

        $lockIndex = $this->loadLockIndex($classroomIds, $dates);
        $holidays = Holiday::query()
            ->whereIn('date', $dates->all())
            ->where('is_release_slot', false)
            ->get()
            ->keyBy(fn (Holiday $h) => Carbon::parse($h->date)->toDateString());
        $courses = $this->loadCourses($classroomIds, $dates);

        $result = [];
        foreach ($requested as $slot) {
            $bookingId = $slot['booking_id'];
            $key = $this->slotKey($slot['classroom_id'], $slot['date'], $slot['time_slot_id']);

            $lock = $lockIndex[$key] ?? null;
            if ($lock && (int) $lock->booking_id !== $bookingId) {
                $result[$bookingId][] = [
                    'type' => self::TYPE_BOOKING,
                    'date' => $slot['date'],
                    'slot' => $slot['slot'],
                    'title' => $lock->reason ?: '短期借用',
                    'detail' => $lock->borrower_name,
                    'booking_id' => (int) $lock->booking_id,
                ];
            }

            if ($holiday = $holidays->get($slot['date'])) {
                $result[$bookingId][] = [
                    'type' => self::TYPE_HOLIDAY,
                    'date' => $slot['date'],
                    'slot' => $slot['slot'],
                    'title' => $holiday->name ?: '假日',
                    'detail' => null,
                    'booking_id' => null,
                ];
            }

            foreach ($this->matchingCourses($courses, $slot) as $course) {
                $result[$bookingId][] = [
                    'type' => self::TYPE_COURSE,
                    'date' => $slot['date'],
                    'slot' => $slot['slot'],
                    'title' => $course->course_name ?: '課程',
                    'detail' => $course->teacher_name,
                    'booking_id' => null,
                ];
            }
        }

        return $result;
    }

    /**
     * 回傳「有衝突的待審核申請」ID 清單。
     *
     * @return array<int, int>
     */
    public function pendingConflictIds(): array
    {
        $pending = Booking::query()
            ->with('bookingDates.timeSlots')
            ->where('status_enum', Booking::STATUS_PENDING)
            ->get(['id', 'classroom_id']);

        return array_map('intval', array_keys($this->conflictsFor($pending)));
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return Collection<int, array{booking_id:int,classroom_id:int,date:string,time_slot_id:int,slot:string}>
     */
    private function requestedSlots(Collection $bookings): Collection
    {
        return $bookings->flatMap(function (Booking $booking) {
            return $booking->bookingDates->flatMap(function ($bookingDate) use ($booking) {
                $date = $bookingDate->date?->format('Y-m-d');
                if (! $date) {
                    return [];
                }

                return $bookingDate->timeSlots->map(fn ($timeSlot) => [
                    'booking_id' => (int) $booking->id,
                    'classroom_id' => (int) $booking->classroom_id,
                    'date' => $date,
                    'time_slot_id' => (int) $timeSlot->id,
                    'slot' => (string) $timeSlot->name,
                ]);
            });
        })->values();
    }

    /**
     * @return array<string, object>
     */
    private function loadLockIndex(Collection $classroomIds, Collection $dates): array
    {
        return DB::table('booking_slot_locks as l')
            ->join('bookings as b', 'b.id', '=', 'l.booking_id')
            ->leftJoin('borrowers as br', 'br.id', '=', 'b.borrower_id')
            ->whereIn('l.classroom_id', $classroomIds->all())
            ->whereIn('l.date', $dates->all())
            ->get(['l.booking_id', 'l.classroom_id', 'l.date', 'l.time_slot_id', 'b.reason', 'br.name as borrower_name'])
            ->keyBy(fn ($lock) => $this->slotKey(
                (int) $lock->classroom_id,
                Carbon::parse($lock->date)->toDateString(),
                (int) $lock->time_slot_id,
            ))
            ->all();
    }

    /**
     * 生效期間與申請日期重疊的課表與長期借用（只看課程自身的起訖日，與學期無關）。
     *
     * @return Collection<int, CourseSchedule>
     */
    private function loadCourses(Collection $classroomIds, Collection $dates): Collection
    {
        return CourseSchedule::query()
            ->with('timeSlots:id')
            ->whereIn('classroom_id', $classroomIds->all())
            ->overlapping($dates->min(), $dates->max())
            ->get();
    }

    /**
     * @param  array{classroom_id:int,date:string,time_slot_id:int}  $slot
     * @return Collection<int, CourseSchedule>
     */
    private function matchingCourses(Collection $courses, array $slot): Collection
    {
        if ($courses->isEmpty()) {
            return collect();
        }

        $dayOfWeek = Carbon::parse($slot['date'])->dayOfWeekIso;

        return $courses->filter(function (CourseSchedule $course) use ($slot, $dayOfWeek) {
            if ((int) $course->classroom_id !== $slot['classroom_id']
                || (int) $course->day_of_week !== $dayOfWeek
                || ! $course->isActiveOn($slot['date'])) {
                return false;
            }

            return $course->timeSlots->contains('id', $slot['time_slot_id']);
        })->values();
    }

    private function slotKey(int $classroomId, string $date, int $timeSlotId): string
    {
        return "{$classroomId}|{$date}|{$timeSlotId}";
    }
}
