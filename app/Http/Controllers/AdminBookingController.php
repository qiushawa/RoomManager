<?php

namespace App\Http\Controllers;

use App\Events\BookingStatusUpdatedEvent;
use App\Models\Booking;
use App\Services\Admin\AdminBookingQueryService;
use App\Services\BookingSlotLockService;
use App\Services\RoomAvailabilityService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdminBookingController extends Controller
{
    private const RESULT_UPDATED = 'updated';

    private const RESULT_UNCHANGED = 'unchanged';

    private const RESULT_CONFLICT = 'conflict';

    public function __construct(private readonly AdminBookingQueryService $bookingQuery) {}

    public function bookings(Request $request)
    {
        return $this->renderList($request, 'Admin/Bookings');
    }

    public function reviews(Request $request)
    {
        return $this->renderList($request, 'Admin/ReviewList', Booking::STATUS_PENDING, [Booking::STATUS_PENDING]);
    }

    public function borrowingRecords(Request $request)
    {
        return $this->renderList($request, 'Admin/BorrowingRecords', null, [
            Booking::STATUS_APPROVED,
            Booking::STATUS_REJECTED,
            Booking::STATUS_CANCELLED,
        ]);
    }

    public function updateBookingStatus(Request $request, Booking $booking, BookingSlotLockService $bookingSlotLockService)
    {
        $validated = $request->validate([
            'status' => 'required|integer|in:1,2,3',
            'reason' => 'nullable|string|max:500',
        ]);

        $nextStatusEnum = Booking::enumFromLegacyStatus((int) $validated['status']);

        $result = $this->applyStatus($booking, $nextStatusEnum, $validated['reason'] ?? null, $bookingSlotLockService);

        return match ($result) {
            // 把不通過／已取消的申請重新改為通過時，時段可能已被其他借用佔用
            self::RESULT_CONFLICT => back()->with('error', '無法通過：申請的時段已被其他借用佔用。'),
            // 重複送出（連點、重送）不改寫原本的審核時間與審核人
            self::RESULT_UNCHANGED => back()->with('success', '此申請已是這個狀態，未重複變更。'),
            default => back()->with('success', '預約狀態已更新。'),
        };
    }

    /**
     * 批次通過（承接舊版「自動審核」）：只處理仍為待審核的申請，逐筆獨立交易，
     * 任一筆失敗不影響其他筆。
     */
    public function batchUpdateBookingStatus(Request $request, BookingSlotLockService $bookingSlotLockService)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer|distinct',
            'status' => 'required|integer|in:1',
        ]);

        $bookings = Booking::query()
            ->whereIn('id', $validated['ids'])
            ->where('status_enum', Booking::STATUS_PENDING)
            ->get();

        $approved = 0;
        foreach ($bookings as $booking) {
            if ($this->applyStatus($booking, Booking::STATUS_APPROVED, null, $bookingSlotLockService) === self::RESULT_UPDATED) {
                $approved++;
            }
        }

        $skipped = count($validated['ids']) - $approved;

        return back()->with(
            $skipped > 0 ? 'error' : 'success',
            $skipped > 0
                ? "已通過 {$approved} 筆，{$skipped} 筆未處理（已非待審核或時段已被佔用）。"
                : "已通過 {$approved} 筆申請。",
        );
    }

    /**
     * 套用審核狀態、同步時段鎖並排程通知信。
     * 以列鎖重新讀取狀態：已是目標狀態時不做任何變更（不改寫原審核時間、不重寄通知）。
     *
     * @return self::RESULT_*
     */
    private function applyStatus(Booking $booking, string $nextStatusEnum, ?string $reason, BookingSlotLockService $bookingSlotLockService): string
    {
        $managerId = auth()->guard('admin')->id();

        $payload = [
            'status_enum' => $nextStatusEnum,
            'level' => Booking::levelForStatus($nextStatusEnum),
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ];

        if ($nextStatusEnum === Booking::STATUS_APPROVED) {
            $payload['approved_by'] = $managerId;
            $payload['approved_at'] = now();
        } elseif ($nextStatusEnum === Booking::STATUS_REJECTED) {
            $payload['rejected_by'] = $managerId;
            $payload['rejected_at'] = now();
            $payload['rejection_reason'] = trim((string) $reason) ?: null;
        }

        try {
            $changed = DB::transaction(function () use ($booking, $nextStatusEnum, $payload, $bookingSlotLockService): bool {
                $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->first();
                if (! $locked || $locked->status_enum === $nextStatusEnum) {
                    return false;
                }

                $locked->update($payload);
                $locked->refresh();
                $bookingSlotLockService->syncForBooking($locked);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            $booking->refresh();

            return self::RESULT_CONFLICT;
        }

        $booking->refresh();
        if (! $changed) {
            return self::RESULT_UNCHANGED;
        }

        if (! empty($booking->borrower?->email)) {
            $bookingId = $booking->getKey();
            DB::afterCommit(function () use ($bookingId): void {
                event(new BookingStatusUpdatedEvent($bookingId));
            });
        }

        return self::RESULT_UPDATED;
    }

    /**
     * 申請節次表用：該教室一週（週一至週日）的其他佔用（課表、長期借用、其他短期申請、假日），
     * 不含這筆申請本身。
     */
    public function occupancy(Request $request, Booking $booking, RoomAvailabilityService $availability)
    {
        $validated = $request->validate([
            'week_start' => 'required|date_format:Y-m-d',
        ]);

        $start = Carbon::parse($validated['week_start'])->startOfWeek(Carbon::MONDAY);
        $end = $start->copy()->addDays(6);

        return response()->json([
            'week_start' => $start->toDateString(),
            'occupied' => $booking->classroom_id
                ? $availability->getOccupiedData((int) $booking->classroom_id, $start, $end, $booking->id, withRefs: true)
                : [],
        ]);
    }

    /**
     * 單筆申請（與列表相同格式）：從節次表點選其他申請時開啟詳情，不受目前列表篩選影響。
     */
    public function show(Booking $booking)
    {
        return response()->json(['booking' => $this->bookingQuery->item($booking)]);
    }

    public function notifications()
    {
        $pending = Booking::with(['borrower', 'classroom', 'bookingDates.timeSlots'])
            ->where('status_enum', 'pending')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($b) {
                $summary = $b->getDateSummaryData('Y-m-d');

                return [
                    'id' => $b->id,
                    'date' => $summary['first_date'],
                    'date_summary' => $summary['summary'],
                    'is_multi_day' => $summary['is_multi_day'],
                    'created_at' => $b->created_at->diffForHumans(),
                    'borrower_name' => $b->borrower?->name,
                    'classroom_code' => $b->classroom?->code,
                    'time_slots' => $b->bookingDates
                        ->flatMap(fn ($bookingDate) => $bookingDate->timeSlots)
                        ->unique('id')
                        ->sortBy('start_time')
                        ->pluck('name')
                        ->values()
                        ->all(),
                ];
            });

        return response()->json([
            'count' => Booking::where('status_enum', Booking::STATUS_PENDING)->count(),
            'items' => $pending,
        ]);
    }

    /**
     * @param  array<int, string>|null  $allowedStatuses
     */
    private function renderList(Request $request, string $component, ?string $defaultStatus = null, ?array $allowedStatuses = null)
    {
        $filters = $this->bookingQuery->filtersFrom($request, $defaultStatus);

        return Inertia::render($component, [
            'bookings' => $this->bookingQuery->paginate($filters, $allowedStatuses),
            'filters' => $this->bookingQuery->filtersForView($filters),
            'buildings' => $this->bookingQuery->buildingOptions(),
            'periods' => $this->bookingQuery->periods(),
        ]);
    }
}
