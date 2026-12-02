<?php

namespace App\Services\Admin;

use App\Services\SystemSettings;
use App\Models\Booking;
use App\Models\BookingDate;
use App\Models\TimeSlot;
use App\Support\FilterInput;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * 管理端短期借用列表的共用查詢：篩選、排序、分頁與列資料格式化。
 * 審核工作區、短期借用管理、借用紀錄三個頁面皆共用此服務。
 */
class AdminBookingQueryService
{
    public const FLAG_CONFLICT = 'conflict';

    public const FLAG_TODAY = 'today';

    private const PER_PAGE = 20;

    /** @var array<int, int>|null */
    private ?array $pendingConflictIds = null;

    /** @var array<int, array<string, mixed>>|null 館別清單（同一次請求內只讀一次） */
    private ?array $buildings = null;

    public function __construct(
        private readonly BookingConflictService $conflictService,
        private readonly SystemSettings $systemSettings,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildings(): array
    {
        return $this->buildings ??= $this->systemSettings->buildings();
    }

    /**
     * 從 request 取出列表篩選條件。
     *
     * @return array{status:?string,search:?string,building:?string,flag:?string,date:?string}
     */
    public function filtersFrom(Request $request, ?string $defaultStatus = null): array
    {
        // 只接受純量值：網址被改成陣列時視為未填（避免 HTTP 500）
        $rawStatus = FilterInput::nullableString($request, 'status') ?? $defaultStatus;
        $flag = FilterInput::string($request, 'flag');
        $building = strtoupper(FilterInput::string($request, 'building'));
        $date = FilterInput::string($request, 'date');

        return [
            'status' => Booking::enumFromFilterValue($rawStatus),
            'search' => FilterInput::string($request, 'search') ?: null,
            'building' => $this->buildingPrefixes($building) ? $building : null,
            'flag' => in_array($flag, [self::FLAG_CONFLICT, self::FLAG_TODAY], true) ? $flag : null,
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) ? $date : null,
        ];
    }

    /**
     * 將內部篩選條件轉為前端使用的格式（status 以 enum 字串表示，'all' 代表不限）。
     *
     * @param  array{status:?string,search:?string,building:?string,flag:?string,date:?string}  $filters
     * @return array{status:string,search:string,building:string,flag:string,date:string}
     */
    public function filtersForView(array $filters): array
    {
        return [
            'status' => $filters['status'] ?? 'all',
            'search' => $filters['search'] ?? '',
            'building' => $filters['building'] ?? '',
            'flag' => $filters['flag'] ?? '',
            'date' => $filters['date'] ?? '',
        ];
    }

    /**
     * @param  array{status:?string,search:?string,building:?string,flag:?string,date:?string}  $filters
     * @param  array<int, string>|null  $allowedStatuses  限定可查詢的狀態（例如紀錄頁不含待審核）
     */
    public function paginate(array $filters, ?array $allowedStatuses = null): LengthAwarePaginator
    {
        $query = Booking::query()
            ->with(['borrower', 'classroom', 'bookingDates.timeSlots'])
            ->addSelect([
                'bookings.*',
                'first_booking_date' => BookingDate::query()
                    ->select('date')
                    ->whereColumn('booking_id', 'bookings.id')
                    ->orderBy('date')
                    ->limit(1),
            ]);

        if ($allowedStatuses !== null) {
            $query->whereIn('status_enum', $allowedStatuses);
        }

        if ($filters['status']) {
            $query->where('status_enum', $filters['status']);
        }

        $this->applySearch($query, $filters['search']);
        $this->applyBuilding($query, $filters['building']);

        if ($filters['date'] ?? null) {
            $query->whereHas('bookingDates', fn (Builder $q) => $q->whereDate('date', $filters['date']));
        }

        if ($filters['flag'] === self::FLAG_CONFLICT) {
            $query->whereIn('bookings.id', $this->pendingConflictIds() ?: [0]);
        } elseif ($filters['flag'] === self::FLAG_TODAY) {
            $query->whereHas('bookingDates', fn (Builder $q) => $q->whereDate('date', now()->toDateString()));
        }

        // 待審核：越早要用的越前面；其他狀態：最新的在前面
        if ($filters['status'] === Booking::STATUS_PENDING) {
            $query->orderBy('first_booking_date')->orderBy('created_at');
        } else {
            $query->orderByRaw("CASE WHEN status_enum = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('first_booking_date')
                ->orderByDesc('created_at');
        }

        $paginator = $query->paginate(self::PER_PAGE)->withQueryString();

        $conflicts = $this->conflictService->conflictsFor($paginator->getCollection());

        return $paginator->through(fn (Booking $booking) => $this->formatBooking($booking, $conflicts[$booking->id] ?? []));
    }

    /**
     * 單筆申請（含衝突），格式與列表相同。
     *
     * @return array<string, mixed>
     */
    public function item(Booking $booking): array
    {
        $booking->loadMissing(['borrower', 'classroom', 'bookingDates.timeSlots']);
        $conflicts = $this->conflictService->conflictsFor($booking->newCollection([$booking]));

        return $this->formatBooking($booking, $conflicts[$booking->id] ?? []);
    }

    /**
     * 頂部待辦狀態列的計數。
     *
     * @return array{pending:int,conflict:int,today:int}
     */
    public function summary(): array
    {
        return [
            'pending' => Booking::query()->where('status_enum', Booking::STATUS_PENDING)->count(),
            'conflict' => count($this->pendingConflictIds()),
            'today' => Booking::query()
                ->where('status_enum', Booking::STATUS_APPROVED)
                ->whereHas('bookingDates', fn (Builder $q) => $q->whereDate('date', now()->toDateString()))
                ->count(),
        ];
    }

    /**
     * 節次表用的時段（與主頁借用表格相同：code／label 皆為時段名稱，附上課時間）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function periods(): array
    {
        return TimeSlot::query()
            ->orderBy('start_time')
            ->get(['id', 'name as code', 'name as label', 'start_time', 'end_time'])
            ->toArray();
    }

    /**
     * @return array<int, array{code:string,label:string}>
     */
    public function buildingOptions(): array
    {
        return collect($this->buildings())
            ->filter(fn ($item) => is_array($item) && ! empty($item['code']))
            ->map(fn ($item) => [
                'code' => strtoupper((string) $item['code']),
                'label' => (string) ($item['label'] ?? $item['code']),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function pendingConflictIds(): array
    {
        return $this->pendingConflictIds ??= $this->conflictService->pendingConflictIds();
    }

    private function applySearch(Builder $query, ?string $search): void
    {
        if (! $search) {
            return;
        }

        $like = "%{$search}%";
        $query->where(function (Builder $q) use ($like) {
            $q->whereHas('classroom', fn (Builder $c) => $c->where('code', 'like', $like)->orWhere('name', 'like', $like))
                ->orWhereHas('borrower', fn (Builder $b) => $b->where('name', 'like', $like)
                    ->orWhere('identity_code', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like))
                ->orWhere('reason', 'like', $like)
                ->orWhere('teacher', 'like', $like);
        });
    }

    private function applyBuilding(Builder $query, ?string $building): void
    {
        $prefixes = $building ? $this->buildingPrefixes($building) : [];
        if (empty($prefixes)) {
            return;
        }

        $query->whereHas('classroom', function (Builder $c) use ($prefixes) {
            $c->where(function (Builder $inner) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $inner->orWhere('code', 'like', "{$prefix}%");
                }
            });
        });
    }

    /**
     * @return array<int, string>
     */
    private function buildingPrefixes(string $buildingCode): array
    {
        if ($buildingCode === '') {
            return [];
        }

        $config = collect($this->buildings())
            ->first(fn ($item) => strtoupper((string) ($item['code'] ?? '')) === $buildingCode);

        return collect($config['match_prefixes'] ?? [])
            ->filter(fn ($prefix) => is_string($prefix) && $prefix !== '')
            ->map(fn ($prefix) => strtoupper($prefix))
            ->values()
            ->all();
    }

    private function resolveBuildingLabel(?string $classroomCode): ?string
    {
        if (! $classroomCode) {
            return null;
        }

        $code = strtoupper($classroomCode);
        foreach ($this->buildings() as $item) {
            foreach ($item['match_prefixes'] ?? [] as $prefix) {
                if (is_string($prefix) && $prefix !== '' && str_starts_with($code, strtoupper($prefix))) {
                    return (string) ($item['label'] ?? $item['code']);
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $conflicts
     * @return array<string, mixed>
     */
    public function formatBooking(Booking $booking, array $conflicts = []): array
    {
        $summary = $booking->getDateSummaryData('Y-m-d');

        return [
            'id' => $booking->id,
            'date' => $summary['first_date'],
            'date_summary' => $summary['summary'],
            'is_multi_day' => $summary['is_multi_day'],
            'status' => Booking::intFromStatusEnum($booking->status_enum),
            'status_enum' => $booking->status_enum,
            'reason' => $booking->reason,
            'teacher' => $booking->teacher,
            'rejection_reason' => $booking->rejection_reason,
            'created_at' => $booking->created_at->format('Y-m-d H:i'),
            'reviewed_at' => ($booking->approved_at ?? $booking->rejected_at)
                ? Carbon::parse($booking->approved_at ?? $booking->rejected_at)->format('Y-m-d H:i')
                : null,
            'borrower' => $booking->borrower ? [
                'name' => $booking->borrower->name,
                'identity_code' => $booking->borrower->identity_code,
                'department' => $booking->borrower->department,
                'email' => $booking->borrower->email,
                'phone' => $booking->borrower->phone,
            ] : null,
            'classroom' => $booking->classroom ? [
                'code' => $booking->classroom->code,
                'name' => $booking->classroom->name,
                'building' => $this->resolveBuildingLabel($booking->classroom->code),
            ] : null,
            'time_slots' => $booking->bookingDates
                ->flatMap(fn ($bookingDate) => $bookingDate->timeSlots)
                ->unique('id')
                ->sortBy('start_time')
                ->pluck('name')
                ->values()
                ->all(),
            'booking_dates' => $booking->bookingDates
                ->filter(fn ($bookingDate) => $bookingDate->date !== null)
                ->map(fn ($bookingDate) => [
                    'date' => $bookingDate->date->format('Y-m-d'),
                    'time_slots' => $bookingDate->timeSlots->pluck('name')->values()->all(),
                ])
                ->values()
                ->all(),
            'conflicts' => array_values($conflicts),
        ];
    }
}
