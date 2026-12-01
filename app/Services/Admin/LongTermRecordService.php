<?php

namespace App\Services\Admin;

use App\Models\CourseSchedule;
use App\Support\PeriodLabel;
use App\Support\Weekdays;
use App\Models\TimeSlot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 長期借用紀錄：合併「手動新增」與「課表匯入」的歷史資料。
 * 生效期間只看紀錄自身的起訖日（上課週），與學期無關。
 *
 * 資料表中一門課／一次手動新增會依星期（以及同日不連續的節次）拆成多列 course_schedule，
 * 這裡把「同教室、同類型、同課程名稱、同開課班級、同老師、同起訖日」的列合併為一筆紀錄，
 * 因此跨日的課程仍視為同一筆借用。修改與刪除也以整筆（整組列）為單位。
 */
class LongTermRecordService
{
    public const KIND_MANUAL = 'manual';

    public const KIND_IMPORT = 'import';

    /** 期間狀態：進行中／尚未開始／已結束（以今天判斷） */
    public const STATUS_ACTIVE = 'active';

    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_ENDED = 'ended';

    public function __construct(
        private readonly LongTermCourseScheduleService $courseScheduleService,
        private readonly ManualLongTermConflictService $conflictService,
    ) {}

    /**
     * @param  array{status:?string,kind:?string,building:?string,search:?string}  $filters
     * @return array{records: array<int, array<string, mixed>>}
     */
    public function list(array $filters): array
    {
        $today = now()->toDateString();

        $query = CourseSchedule::query()->with([
            'classroom' => fn ($q) => $q->withTrashed(),
            'timeSlots:id,name,start_time',
        ]);

        match ($filters['status'] ?? null) {
            self::STATUS_ACTIVE => $query->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today),
            self::STATUS_UPCOMING => $query->whereDate('start_date', '>', $today),
            self::STATUS_ENDED => $query->whereDate('end_date', '<', $today),
            default => null,
        };

        if ($filters['kind'] === self::KIND_MANUAL) {
            $query->whereIn('type', ['manual', 'borrowed']);
        } elseif ($filters['kind'] === self::KIND_IMPORT) {
            $query->where('type', 'course');
        }

        $rows = $query->orderBy('id')->get();

        if ($filters['building']) {
            $rows = $rows->filter(fn (CourseSchedule $row) => $row->classroom
                && $this->courseScheduleService->extractBuildingCode((string) $row->classroom->code) === $filters['building']);
        }

        if ($filters['search']) {
            $needle = mb_strtolower($filters['search']);
            $rows = $rows->filter(fn (CourseSchedule $row) => str_contains(mb_strtolower(implode(' ', [
                $row->classroom?->code, $row->classroom?->name, $row->course_name, $row->class_name, $row->teacher_name,
            ])), $needle));
        }

        $records = $rows
            ->groupBy(fn (CourseSchedule $row) => $this->groupKey($row))
            ->map(fn (Collection $group) => $this->format($group))
            ->sortByDesc('created_at')
            ->values()
            ->all();

        return ['records' => $records];
    }

    /**
     * 修改整筆紀錄：教室、起訖日、老師、課程與各星期的佔用節次（欄位與手動新增相同）。
     *
     * @param  array<int, int>  $scheduleIds  同一筆紀錄的所有列
     * @param  array{classroom_id:int,teacher_name:?string,course_name:?string,start_date:string,end_date:string,slots_by_day:array<int|string,array<int,int>>}  $data
     * @return array{ok: bool, message: string, conflicts: array<int, string>}
     */
    public function update(array $scheduleIds, array $data): array
    {
        $group = $this->loadGroup($scheduleIds);
        if (! $group) {
            return ['ok' => false, 'message' => '找不到這筆紀錄，請重新整理後再試。', 'conflicts' => []];
        }

        /** @var CourseSchedule $base */
        $base = $group->first();

        if (! $this->isEditable($base)) {
            return ['ok' => false, 'message' => '此紀錄的期間已結束，無法修改。', 'conflicts' => []];
        }

        $slotsByDay = collect($data['slots_by_day'])
            ->mapWithKeys(fn ($ids, $day) => [(int) $day => collect($ids)->map(fn ($id) => (int) $id)->unique()->values()->all()])
            ->filter(fn (array $ids, int $day) => $day >= 1 && $day <= 7 && ! empty($ids))
            ->sortKeys();

        if ($slotsByDay->isEmpty()) {
            return ['ok' => false, 'message' => '請至少選擇一個節次。', 'conflicts' => []];
        }

        $today = now()->toDateString();
        $originalStart = $base->start_date?->format('Y-m-d') ?? $today;
        $started = $originalStart < $today;

        // 已過去的節次是使用紀錄：已開始的紀錄不能改開始日，結束日最早為今天
        $startDate = $started ? $originalStart : (string) $data['start_date'];
        $endDate = (string) $data['end_date'];

        if (! $started && $startDate < $today) {
            return $this->invalid('start_date', '開始日期不可早於今天。');
        }
        if ($started && $endDate < $today) {
            return $this->invalid('end_date', '結束日期不可早於今天；要提前結束請使用「撤回」。');
        }

        // 所選星期在生效期間內都要有實際的日子（否則該星期的節次使用次數為零）
        $effectiveFrom = $started ? $today : $startDate;
        $missing = Weekdays::missingBetween($slotsByDay->keys()->all(), $effectiveFrom, $endDate);
        if (! empty($missing)) {
            return $this->invalid('slots_by_day', Weekdays::labels($missing)." 不在 {$effectiveFrom}～{$endDate} 期間內，沒有實際使用的日子，請調整日期或節次。");
        }

        $periodToSlotId = $this->courseScheduleService->buildPeriodToSlotIdMap(true);
        $slotIdToPeriod = array_flip($periodToSlotId);
        $periodsByDay = $slotsByDay
            ->map(fn (array $ids) => collect($ids)->map(fn ($id) => $slotIdToPeriod[$id] ?? null)->filter()->sort()->values()->all())
            ->filter(fn (array $periods) => ! empty($periods));

        // 只檢查今天以後：修改只影響尚未發生的使用
        $checkFrom = max($startDate, $today);
        $conflicts = [];

        if ($checkFrom <= $endDate && $periodsByDay->isNotEmpty()) {
            $analysis = $this->conflictService->analyzeConflicts([
                'classroom_id' => (int) $data['classroom_id'],
                'day_of_week' => $periodsByDay->keys()->all(),
                'start_date' => $checkFrom,
                'end_date' => $endDate,
                'periods' => $periodsByDay->flatten()->unique()->values()->all(),
                'periods_by_day' => $periodsByDay->mapWithKeys(fn ($periods, $day) => [(string) $day => $periods])->all(),
            ], $periodToSlotId);

            $ownIds = $group->pluck('id')->map(fn ($id) => (int) $id)->all();
            $conflicts = collect($analysis['conflicts'])
                ->reject(fn (array $item) => $item['conflict_kind'] === 'schedule' && in_array((int) $item['id'], $ownIds, true))
                ->map(fn (array $item) => $this->describeConflict($item, $periodToSlotId))
                ->unique()
                ->values()
                ->all();
        }

        if (! empty($conflicts)) {
            return ['ok' => false, 'message' => '新的安排與現有借用衝突，未儲存。', 'conflicts' => $conflicts];
        }

        // 與匯入、手動新增一致，一律寫入起訖日；開課班級沿用原值（由匯入決定，不在此修改）
        $attributes = [
            'classroom_id' => (int) $data['classroom_id'],
            'teacher_name' => trim((string) ($data['teacher_name'] ?? '')) ?: null,
            'course_name' => trim((string) ($data['course_name'] ?? '')),
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];

        // 已開始的紀錄改了內容（教室、節次、老師、課程名稱）：今天以前保留原內容為紀錄（結束於昨天），
        // 新的內容自今天起另成一筆；只改結束日時直接更新（不影響過去）
        $currentSlotsByDay = $group
            ->groupBy(fn (CourseSchedule $row) => (int) $row->day_of_week)
            ->map(fn (Collection $rows) => $rows->flatMap(fn (CourseSchedule $row) => $row->timeSlots->pluck('id'))
                ->map(fn ($id) => (int) $id)->unique()->sort()->values()->all())
            ->sortKeys()
            ->all();
        $newSlotsByDay = $slotsByDay->map(fn (array $ids) => collect($ids)->sort()->values()->all())->all();
        $contentChanged = (int) $base->classroom_id !== (int) $data['classroom_id']
            || $currentSlotsByDay !== $newSlotsByDay
            || (trim((string) $base->teacher_name) ?: null) !== $attributes['teacher_name']
            || trim((string) $base->course_name) !== $attributes['course_name'];

        if ($started && $contentChanged) {
            DB::transaction(function () use ($group, $base, $slotsByDay, $attributes, $today) {
                $yesterday = now()->subDay()->toDateString();
                $group->each(fn (CourseSchedule $row) => $row->update(['end_date' => $yesterday]));

                foreach ($slotsByDay as $day => $slotIds) {
                    $row = $base->replicate(['created_at', 'updated_at']);
                    $row->fill(['start_date' => $today, 'day_of_week' => $day] + $attributes);
                    $row->save();
                    $row->timeSlots()->sync($slotIds);
                }
            });

            return ['ok' => true, 'message' => '已更新長期借用紀錄：今天以前的節次保留為紀錄，新的安排自今天起生效。', 'conflicts' => []];
        }

        DB::transaction(function () use ($group, $base, $slotsByDay, $attributes) {
            // 每個星期保留一列：優先沿用同星期的既有列，其次沿用多出來的列，不足時新增
            $byDay = $group->groupBy(fn (CourseSchedule $row) => (int) $row->day_of_week);
            $spare = collect();
            foreach ($byDay as $day => $rows) {
                $spare = $spare->concat($slotsByDay->has($day) ? $rows->slice(1) : $rows);
            }

            foreach ($slotsByDay as $day => $slotIds) {
                $row = $byDay->get($day)?->first() ?? $spare->shift();
                if (! $row) {
                    $row = $base->replicate(['created_at', 'updated_at']);
                }

                $row->fill($attributes + ['day_of_week' => $day]);
                $row->save();
                $row->timeSlots()->sync($slotIds);
            }

            $spare->each(fn (CourseSchedule $row) => $row->delete());
        });

        return ['ok' => true, 'message' => '已更新長期借用紀錄。', 'conflicts' => []];
    }

    /**
     * 撤回整筆紀錄：尚未開始的整筆刪除；已開始的只撤回今天起的節次（結束於昨天，之前的保留為紀錄）。
     * 期間已結束的紀錄是過去的使用紀錄，不可撤回。
     *
     * @param  array<int, int>  $scheduleIds
     * @return array{ok: bool, message: string}
     */
    public function delete(array $scheduleIds): array
    {
        $group = $this->loadGroup($scheduleIds);
        if (! $group) {
            return ['ok' => false, 'message' => '找不到這筆紀錄，請重新整理後再試。'];
        }

        /** @var CourseSchedule $base */
        $base = $group->first();
        if (! $this->isRevocable($base)) {
            return ['ok' => false, 'message' => '期間已結束的紀錄是過去的使用紀錄，無法撤回。'];
        }

        $what = $base->type === 'course' ? '匯入課程' : '手動長期借用記錄';

        if (self::retire($group)) {
            return ['ok' => true, 'message' => "已撤回{$what}今天起的節次，之前的節次保留為紀錄。"];
        }

        return ['ok' => true, 'message' => $base->type === 'course' ? '已刪除一門匯入課程。' : '已撤回一筆手動長期借用記錄。'];
    }

    /**
     * 撤回一組列（同一筆紀錄）：已開始的改為結束於昨天，尚未開始的直接刪除。
     *
     * @param  Collection<int, CourseSchedule>  $rows
     * @return bool 是否保留了過去的部分
     */
    public static function retire(Collection $rows): bool
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $kept = false;

        DB::transaction(function () use ($rows, $today, $yesterday, &$kept) {
            foreach ($rows as $row) {
                if ($row->start_date !== null && $row->start_date->toDateString() < $today) {
                    $row->update(['end_date' => $yesterday]);
                    $kept = true;
                } else {
                    $row->delete();
                }
            }
        });

        return $kept;
    }

    /**
     * @return array{ok: false, message: string, conflicts: array<int, string>, errors: array<string, array<int, string>>}
     */
    private function invalid(string $field, string $message): array
    {
        return ['ok' => false, 'message' => $message, 'conflicts' => [], 'errors' => [$field => [$message]]];
    }

    /**
     * 載入並驗證「同一筆紀錄」的所有列：必須全部存在且屬於同一組。
     *
     * @param  array<int, int>  $scheduleIds
     * @return Collection<int, CourseSchedule>|null
     */
    private function loadGroup(array $scheduleIds): ?Collection
    {
        $ids = collect($scheduleIds)->map(fn ($id) => (int) $id)->unique()->values();
        $rows = CourseSchedule::query()->whereIn('id', $ids)->orderBy('day_of_week')->get();

        if ($rows->isEmpty() || $rows->count() !== $ids->count()) {
            return null;
        }

        $key = $this->groupKey($rows->first());
        if (! $rows->every(fn (CourseSchedule $row) => $this->groupKey($row) === $key)) {
            return null;
        }

        // 只送出部分列（例如跨日紀錄的其中一天）會讓整筆被拆開修改，必須是整筆的所有列
        return $this->groupIdsOf($rows->first()) === $ids->sort()->values()->all() ? $rows : null;
    }

    /**
     * 與指定列屬於同一筆紀錄的所有列 id（依 groupKey 的欄位比對）。
     *
     * @return array<int, int>
     */
    public function groupIdsOf(CourseSchedule $row): array
    {
        $key = $this->groupKey($row);

        return CourseSchedule::query()
            ->where('type', $row->type)
            ->where('classroom_id', $row->classroom_id)
            ->whereDate('start_date', $row->start_date)
            ->whereDate('end_date', $row->end_date)
            ->get()
            ->filter(fn (CourseSchedule $candidate) => $this->groupKey($candidate) === $key)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();
    }

    private function groupKey(CourseSchedule $row): string
    {
        return implode('|', [
            $row->type,
            (int) $row->classroom_id,
            trim((string) $row->course_name),
            trim((string) $row->class_name),
            trim((string) $row->teacher_name),
            $row->start_date?->format('Y-m-d') ?? '',
            $row->end_date?->format('Y-m-d') ?? '',
        ]);
    }

    /**
     * @param  Collection<int, CourseSchedule>  $group
     * @return array<string, mixed>
     */
    private function format(Collection $group): array
    {
        /** @var CourseSchedule $base */
        $base = $group->first();
        $startDate = $base->start_date?->format('Y-m-d');
        $endDate = $base->end_date?->format('Y-m-d');

        // 同一星期可能有多列（不連續節次），合併為該星期的節次清單
        $days = $group
            ->groupBy(fn (CourseSchedule $row) => (int) $row->day_of_week)
            ->sortKeys()
            ->map(function (Collection $rows, int $day) {
                $slots = $rows->flatMap(fn (CourseSchedule $row) => $row->timeSlots)->unique('id')->sortBy('start_time')->values();

                return [
                    'day_of_week' => $day,
                    'slots' => $slots->pluck('name')->all(),
                    'slot_ids' => $slots->pluck('id')->map(fn ($id) => (int) $id)->all(),
                ];
            })
            ->values()
            ->all();

        $createdAt = $group->min('created_at');
        $updatedAt = $group->max('updated_at');

        return [
            'key' => 'record-'.$group->min('id'),
            'schedule_ids' => $group->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            'kind' => $base->type === 'course' ? self::KIND_IMPORT : self::KIND_MANUAL,
            'type' => $base->type,
            'classroom' => $base->classroom ? [
                'id' => (int) $base->classroom->id,
                'code' => $base->classroom->code,
                'name' => $base->classroom->name,
            ] : null,
            'course_name' => $base->course_name,
            'class_name' => $base->class_name,
            'teacher_name' => $base->teacher_name,
            'days' => $days,
            'slot_count' => collect($days)->sum(fn (array $day) => count($day['slot_ids'])),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => $this->periodStatus($startDate, $endDate),
            'created_at' => $createdAt?->format('Y-m-d H:i'),
            'updated_at' => $updatedAt && $createdAt && $updatedAt->gt($createdAt) ? $updatedAt->format('Y-m-d H:i') : null,
            'revocable' => $this->isRevocable($base),
            'editable' => $this->isEditable($base),
        ];
    }

    private function periodStatus(?string $startDate, ?string $endDate): ?string
    {
        if (! $startDate || ! $endDate) {
            return null;
        }

        $today = now()->toDateString();

        return match (true) {
            $endDate < $today => self::STATUS_ENDED,
            $startDate > $today => self::STATUS_UPCOMING,
            default => self::STATUS_ACTIVE,
        };
    }

    /** 期間尚未結束才可修改 */
    private function isEditable(CourseSchedule $row): bool
    {
        $endDate = $row->end_date?->format('Y-m-d');

        return $endDate !== null && $endDate >= now()->toDateString();
    }

    /** 期間尚未結束才可撤回（已結束的是過去的使用紀錄；已開始的只撤回今天起的部分） */
    private function isRevocable(CourseSchedule $row): bool
    {
        return $this->isEditable($row);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, int>  $periodToSlotId
     */
    private function describeConflict(array $item, array $periodToSlotId): string
    {
        // 節次以阿拉伯數字顯示（一 → 1、午休 → 午休），與後台表格一致
        $slotNames = TimeSlot::query()
            ->whereIn('id', collect($item['overlap_periods'] ?? [])->map(fn ($p) => $periodToSlotId[(int) $p] ?? 0)->all())
            ->orderBy('start_time')
            ->pluck('name')
            ->map(fn ($name) => PeriodLabel::arabic((string) $name))
            ->implode('、');

        if ($item['conflict_kind'] === 'schedule') {
            $weekday = ['一', '二', '三', '四', '五', '六', '日'][((int) $item['day_of_week']) - 1] ?? '';
            $who = trim(($item['course_name'] ?? '').(($item['teacher_name'] ?? '') !== '' ? "（{$item['teacher_name']}）" : ''));

            return "週{$weekday} 節次 {$slotNames} 與{$item['source_label']}「{$who}」衝突";
        }

        $dates = collect($item['conflict_dates'] ?? [])->take(3)->implode('、');
        $more = count($item['conflict_dates'] ?? []) > 3 ? ' 等' : '';
        $status = $item['conflict_kind'] === 'short_term_pending' ? '待審核' : '已通過';

        return "{$dates}{$more} 節次 {$slotNames} 與{$status}短期借用（{$item['applicant_name']}）衝突";
    }
}
