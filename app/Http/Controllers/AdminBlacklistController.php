<?php

namespace App\Http\Controllers;

use App\Models\Blacklist;
use App\Models\BlacklistReason;
use App\Models\Borrower;
use App\Models\Classroom;
use App\Models\Semester;
use App\Services\SystemSettings;
use App\Support\FilterInput;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdminBlacklistController extends Controller
{
    public function users(Request $request)
    {
        $query = Blacklist::with([
            'borrower:id,identity_code,name,department',
            'classroom:id,code',
            'blacklistDetails.reason:id,reason',
        ]);

        // 只接受純量值：網址被改成陣列時視為未填（避免 HTTP 500）
        $search = FilterInput::string($request, 'search');
        if ($search !== '') {
            $query->whereHas('borrower', function ($q) use ($search) {
                $q->where('identity_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $blacklists = $query
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(function ($blacklist) {
                return [
                    'id' => $blacklist->id,
                    'borrower_identity_code' => $blacklist->borrower?->identity_code,
                    'borrower_name' => $blacklist->borrower?->name,
                    'borrower_department' => $blacklist->borrower?->department,
                    'classroom_code' => $blacklist->classroom?->code,
                    'banned_until' => $blacklist->banned_until?->format('Y-m-d'),
                    'reasons' => $blacklist->blacklistDetails
                        ->map(fn ($detail) => $detail->reason?->reason)
                        ->filter()
                        ->values()
                        ->all(),
                ];
            });

        return Inertia::render('Admin/Blacklist', [
            'blacklists' => $blacklists,
            'blacklistReasons' => BlacklistReason::query()
                ->orderBy('id')
                ->get(['id', 'reason']),
            'classrooms' => Classroom::query()->orderBy('code')->get(['id', 'code', 'name']),
            'defaultBannedUntil' => $this->resolveDefaultBlacklistEndDate(),
            'defaultBannedUntilHint' => $this->defaultBlacklistHint(),
            'storeBlacklistUrl' => route('admin.users.blacklist.store'),
            'filters' => FilterInput::only($request, ['search']),
        ]);
    }

    public function storeBlacklist(Request $request)
    {
        $validated = $request->validate([
            'identity_code' => ['required', 'string', 'exists:borrowers,identity_code'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'reason_ids' => ['required', 'array', 'min:1'],
            'reason_ids.*' => ['integer', 'distinct', 'exists:blacklist_reasons,id'],
            // 只接受日期（Y-m-d）；停權至當天結束
            'banned_until' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'banned_until.date_format' => '停權日期格式須為 YYYY-MM-DD。',
        ]);

        $borrower = Borrower::query()
            ->where('identity_code', $validated['identity_code'])
            ->firstOrFail();

        $bannedUntilDate = (string) ($validated['banned_until'] ?? $this->resolveDefaultBlacklistEndDate());
        $reasonIds = collect($validated['reason_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $classroomId = isset($validated['classroom_id']) ? (int) $validated['classroom_id'] : null;

        $bannedUntil = Carbon::parse($bannedUntilDate)->endOfDay();

        // 同一借用人序列化處理，重複送出相同內容（連點、重送）只留一筆
        $created = Cache::lock("admin:blacklist:{$borrower->id}", 10)->block(5, function () use ($borrower, $bannedUntil, $reasonIds, $classroomId): bool {
            if ($this->hasIdenticalBlacklist($borrower->id, $classroomId, $bannedUntil, $reasonIds->all())) {
                return false;
            }

            DB::transaction(function () use ($borrower, $bannedUntil, $reasonIds, $classroomId): void {
                $blacklist = Blacklist::create([
                    'borrower_id' => $borrower->id,
                    'classroom_id' => $classroomId,
                    'banned_until' => $bannedUntil,
                ]);

                $blacklist->blacklistDetails()->createMany(
                    $reasonIds->map(fn ($reasonId) => ['reason_id' => $reasonId])->all()
                );
            });

            return true;
        });

        return back()->with('success', $created ? '黑名單已新增。' : '已有相同的黑名單紀錄，未重複新增。');
    }

    /**
     * 是否已有完全相同（借用人、教室、停權日、原因）的黑名單。
     *
     * @param  array<int, int>  $reasonIds
     */
    private function hasIdenticalBlacklist(int $borrowerId, ?int $classroomId, Carbon $bannedUntil, array $reasonIds): bool
    {
        sort($reasonIds);

        return Blacklist::query()
            ->with('blacklistDetails')
            ->where('borrower_id', $borrowerId)
            ->where('classroom_id', $classroomId)
            ->whereDate('banned_until', $bannedUntil->toDateString())
            ->get()
            ->contains(function (Blacklist $blacklist) use ($reasonIds) {
                $existing = $blacklist->blacklistDetails->pluck('reason_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

                return $existing === $reasonIds;
            });
    }

    private function defaultBlacklistHint(): string
    {
        $default = app(SystemSettings::class)->blacklistDefault();

        return $default['mode'] === SystemSettings::BLACKLIST_MODE_DAYS
            ? "預設為停權 {$default['days']} 天（可在系統設定修改）"
            : '預設為目前學期結束日（可在系統設定修改）';
    }

    /**
     * 未指定停權日期時的預設值（後台「系統設定」可選：到本學期結束，或固定天數）。
     */
    private function resolveDefaultBlacklistEndDate(): string
    {
        $default = app(SystemSettings::class)->blacklistDefault();
        if ($default['mode'] === SystemSettings::BLACKLIST_MODE_DAYS) {
            return now()->addDays($default['days'])->toDateString();
        }

        $semester = Semester::findByDate(now())
            ?? Semester::query()
                ->whereDate('end_date', '>=', now()->toDateString())
                ->orderBy('end_date')
                ->first();

        return $semester?->end_date?->format('Y-m-d') ?? now()->toDateString();
    }
}
