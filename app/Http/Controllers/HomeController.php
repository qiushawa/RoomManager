<?php

namespace App\Http\Controllers;

use App\Http\Requests\Booking\CancelBookingRequest;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Models\Classroom;
use App\Models\TimeSlot;
use App\Models\Booking;
use App\Services\Booking\BookingCancellationService;
use App\Services\Booking\BookingCreationService;
use App\Services\RoomAvailabilityService;
use App\Events\BookingCreatedEvent;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class HomeController extends Controller
{
    protected $availabilityService;
    protected $bookingCreationService;
    protected $bookingCancellationService;

    public function __construct(
        RoomAvailabilityService $availabilityService,
        BookingCreationService $bookingCreationService,
        BookingCancellationService $bookingCancellationService,
    )
    {
        $this->availabilityService = $availabilityService;
        $this->bookingCreationService = $bookingCreationService;
        $this->bookingCancellationService = $bookingCancellationService;
    }

    public function index(Request $request)
    {
        // 1. 基礎資料 (保持不變)
        // 注意：這裡前端需要用到 code，請確保你的 Classroom 查詢有 select 'code'
        // 只獲取啟用的教室，並且只選取必要的欄位 (id, name, code)
        $buildings = $this->navigationBuildings();
        $periods = TimeSlot::orderBy('start_time')->get(['id', 'name as code', 'name as label', 'start_time', 'end_time']);

        // 2. 接收參數
        $dateParam = $request->input('date', now()->format('Y-m-d'));
        $targetRoomCode = $request->input('room_code');

        // 從 flash session 讀取高亮資訊 (用於轉址後顯示剛申請的時段)
        $highlight = session('highlight');

        $baseDate = Carbon::parse($dateParam);
        $startDate = $baseDate->copy()->startOfWeek(CarbonInterface::MONDAY);
        $endDate = $startDate->copy()->addDays(6);

        // 3. 批次查詢所有教室的佔用狀況
        // 收集所有教室 ID
        $allClassrooms = collect();
        foreach ($buildings as $building) {
            $allClassrooms = $allClassrooms->merge($building['rooms']);
        }

        // 轉為 Eloquent Collection 以使用 load 方法
        $allClassrooms = \Illuminate\Database\Eloquent\Collection::make($allClassrooms);

        // 預載入關聯 (減少 N+1)
        // 注意：這裡 $allClassrooms 裡的項目是 Model 實例，可以直接 load
        $allClassrooms->load([
            'bookings' => function ($query) use ($startDate, $endDate) {
                $query
                    ->whereIn('status_enum', Booking::activeStatusEnums())
                    ->whereHas('bookingDates', function ($dateQuery) use ($startDate, $endDate) {
                        $dateQuery->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')]);
                    });
            },
            'courseSchedules'
        ]);

        $allOccupiedData = $this->availabilityService->getBatchOccupiedData(
            $allClassrooms,
            $startDate,
            $endDate
        );

        return Inertia::render('Home', [
            'buildings' => $buildings,
            'periods' => $periods,
            'allOccupiedData' => $allOccupiedData, // 傳遞所有資料
            // 短期申請規則（後台「系統設定」）：前台提示並在送出前先檢查
            'bookingRules' => app(\App\Services\SystemSettings::class)->bookingRules(),
            'filters' => [
                'date' => $baseDate->format('Y-m-d'),
                'room_code' => $targetRoomCode, // <--- 回傳給前端的是 code
                'highlight' => $highlight // 高亮剛申請的時段
            ]
        ]);
    }

    /**
     * 使用導覽（站內頁面）：借用流程說明，並顯示目前的借用規則。
     */
    public function guide()
    {
        return Inertia::render('Guide', [
            'bookingRules' => app(\App\Services\SystemSettings::class)->bookingRules(),
        ]);
    }

    /**
     * 左側教室選單：依系統設定的館別列出啟用中的教室（首頁與使用導覽共用）。
     *
     * @return array<int, array{name: string, rooms: mixed}>
     */
    private function navigationBuildings(): array
    {
        $buildings = [];
        $buildingConfigs = collect(app(\App\Services\SystemSettings::class)->buildings());

        foreach ($buildingConfigs as $config) {
            $prefixes = collect($config['match_prefixes'] ?? [])
                ->filter(fn ($prefix) => is_string($prefix) && $prefix !== '')
                ->map(fn ($prefix) => strtoupper($prefix))
                ->values();

            $codePrefix = (string) $prefixes->first();
            if ($codePrefix === '') {
                continue;
            }

            $buildingName = (string) ($config['home_name'] ?? $config['label'] ?? $config['code'] ?? $codePrefix);
            $buildings[] = [
                'name' => $buildingName,
                'rooms' => Classroom::where('code', 'like', "{$codePrefix}%")
                    ->where('is_active', true)
                    ->get(['id', 'name', 'code'])
            ];
        }

        return $buildings;
    }

    public function store(StoreBookingRequest $request)
    {
        $requestData = $request->validated();

        try {
            $result = $this->bookingCreationService->create($requestData);
            $booking = $result['booking'];
            $selectionRows = $result['selection_rows'];
            $borrower = $result['borrower'];
        } catch (QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? '');
            $driverCode = (string) ($e->errorInfo[1] ?? '');
            $errorMessage = (string) ($e->errorInfo[2] ?? '');

            if ($sqlState === '23000' && $driverCode === '1062' && str_contains($errorMessage, 'uk_booking_date_time_slot')) {
                return back()->withErrors([
                    'selections' => '所選時段已被其他申請占用，請重新整理後再試。',
                ]);
            }

            throw $e;
        }

        $firstSelection = $selectionRows->first();

        $roomCode = $requestData['classroom_code'];
        $date = $firstSelection['date'];

        if ($borrower->email) {
            $bookingId = $booking->getKey();
            DB::afterCommit(function () use ($bookingId): void {
                event(new BookingCreatedEvent($bookingId));
            });
        }

        $selectionCount = $selectionRows->count();
        $successMessage = $selectionCount > 1
            ? "預約已成功提交！共 {$selectionCount} 天（單一申請）。"
            : '預約已成功提交！';

        $highlightSlots = TimeSlot::whereIn('id', $firstSelection['time_slot_ids'])
            ->orderBy('start_time')
            ->pluck('name')
            ->toArray();

        return redirect("/Home?date=" . $date . "&room_code=" . $roomCode)
            ->with('success', $successMessage)
            ->with('highlight', [
                'date' => $date,
                'slots' => $highlightSlots
            ]);
    }

    public function showCancelConfirmation(CancelBookingRequest $request, string $booking)
    {
        $bookingModel = $this->bookingCancellationService->findBookingForCancellation($booking);

        if (! $bookingModel) {
            return Inertia::render('BookingCancellation', [
                'mode' => 'confirm',
                'state' => 'missing',
                'summary' => null,
                'cancelActionUrl' => null,
                'homeUrl' => route('home.index'),
            ]);
        }

        return Inertia::render('BookingCancellation', [
            'mode' => 'confirm',
            'state' => $bookingModel->status_enum === 'pending' ? 'confirm' : ($bookingModel->status_enum === 'cancelled' ? 'cancelled' : 'locked'),
            'summary' => $this->bookingCancellationService->formatBookingSummary($bookingModel),
            'cancelActionUrl' => URL::signedRoute('bookings.cancel.destroy', ['booking' => $bookingModel->id]),
            'homeUrl' => route('home.index'),
        ]);
    }

    public function destroy(CancelBookingRequest $request, string $booking)
    {
        $bookingModel = $this->bookingCancellationService->findBookingForCancellation($booking);

        if (! $bookingModel) {
            return Inertia::render('BookingCancellation', [
                'mode' => 'result',
                'state' => 'missing',
                'summary' => null,
                'cancelActionUrl' => null,
                'homeUrl' => route('home.index'),
            ]);
        }

        $summary = $this->bookingCancellationService->formatBookingSummary($bookingModel);

        if ($bookingModel->status_enum !== 'pending') {
            return Inertia::render('BookingCancellation', [
                'mode' => 'result',
                'state' => $bookingModel->status_enum === 'cancelled' ? 'cancelled' : 'locked',
                'summary' => $summary,
                'cancelActionUrl' => null,
                'homeUrl' => route('home.index'),
            ]);
        }

        $this->bookingCancellationService->cancelPendingBooking($bookingModel);

        return Inertia::render('BookingCancellation', [
            'mode' => 'result',
            'state' => 'cancelled',
            'summary' => $summary,
            'cancelActionUrl' => null,
            'homeUrl' => route('home.index'),
        ]);
    }
}
