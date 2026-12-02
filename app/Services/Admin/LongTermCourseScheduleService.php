<?php

namespace App\Services\Admin;

use App\Models\Classroom;
use App\Models\CourseSchedule;
use App\Models\TimeSlot;
use App\Support\Weekdays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class LongTermCourseScheduleService
{
    private function resolveCliPath(string $value, bool $mustExist = false): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        $hasSeparator = str_contains($trimmed, '/') || str_contains($trimmed, '\\') || str_starts_with($trimmed, '.');
        if (! $hasSeparator) {
            return $trimmed;
        }

        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $trimmed);
        $isAbsolute = (bool) preg_match('/^[A-Za-z]:\\\\/', $normalized) || str_starts_with($normalized, DIRECTORY_SEPARATOR);
        $resolved = $isAbsolute ? $normalized : base_path($normalized);

        if ($mustExist && ! file_exists($resolved)) {
            return '';
        }

        return $resolved;
    }

    /**
     * @return array<int, array{code:string,match_prefixes:array<int,string>,category:string,building:string,label:string}>
     */
    private function importMappings(): array
    {
        $rawMappings = app(\App\Services\SystemSettings::class)->buildings();
        if (! is_array($rawMappings)) {
            return [];
        }

        return collect($rawMappings)
            ->filter(fn ($item) => is_array($item) && ! empty($item['code']) && ! empty($item['category']) && ! empty($item['building']))
            ->map(function ($item) {
                $prefixes = collect($item['match_prefixes'] ?? [])
                    ->filter(fn ($prefix) => is_string($prefix) && $prefix !== '')
                    ->map(fn ($prefix) => strtoupper($prefix))
                    ->values()
                    ->all();

                return [
                    'code' => strtoupper((string) $item['code']),
                    'match_prefixes' => $prefixes,
                    'category' => strtoupper((string) $item['category']),
                    'building' => strtoupper((string) $item['building']),
                    'label' => (string) ($item['label'] ?? ''),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{code:string,match_prefixes:array<int,string>,category:string,building:string,label:string}|null
     */
    private function findImportMappingByBuildingCode(string $buildingCode): ?array
    {
        $normalized = strtoupper($buildingCode);

        return collect($this->importMappings())
            ->first(fn ($mapping) => $mapping['code'] === $normalized);
    }

    /**
     * 校方課表系統的查詢參數（學年、學期代碼），由課表開始日推算：8 月起為新學年上學期，2 月起為下學期。
     * 只用於向校方查詢，不會建立或修改系統的學期資料。
     *
     * @return array{year:int,seme:int}
     */
    public function schoolTermForDate(string $startDate): array
    {
        $start = CarbonImmutable::parse($startDate);

        return [
            'year' => $start->year - 1911 - (int) ($start->month < 8),
            'seme' => $start->month >= 8 || $start->month === 1 ? 1 : 2,
        ];
    }

    /**
     * @return array<int, int>
     */
    public function buildPeriodToSlotIdMap(bool $includeLunchBreak = false): array
    {
        $query = TimeSlot::query()->orderBy('start_time');
        if (! $includeLunchBreak) {
            $query->where('name', '!=', '午休');
        }

        $slots = $query->get(['id']);

        $map = [];
        foreach ($slots->values() as $index => $slot) {
            $map[$index + 1] = (int) $slot->id;
        }

        return $map;
    }

    public function extractBuildingCode(string $roomCode): ?string
    {
        $upper = strtoupper($roomCode);
        foreach ($this->importMappings() as $mapping) {
            foreach ($mapping['match_prefixes'] as $prefix) {
                if (str_starts_with($upper, $prefix)) {
                    return $mapping['code'];
                }
            }
        }

        return null;
    }

    /**
     * @param Collection<int, Classroom> $classrooms
     * @param array<int, int> $periodToSlotId
     * @return array<int, array<string, mixed>>
     */
    /**
     * @param  array{year:int,seme:int}|null  $schoolTerm  指定校方學年學期；未指定時由開始日推算
     */
    public function fetchImportedSchedulesForClassrooms(string $startDate, string $endDate, Collection $classrooms, array $periodToSlotId, ?array $schoolTerm = null): array
    {
        $groupedClassrooms = $classrooms
            ->groupBy(fn ($room) => $this->extractBuildingCode((string) $room->code) ?? '__UNKNOWN_BUILDING__');

        if ($groupedClassrooms->has('__UNKNOWN_BUILDING__')) {
            $supported = collect($this->importMappings())
                ->pluck('code')
                ->implode('、');
            throw new \RuntimeException("教室代碼無法判斷大樓，目前支援：{$supported}。");
        }

        ['year' => $year, 'seme' => $seme] = $schoolTerm ?? $this->schoolTermForDate($startDate);
        $importCommand = (string) config('services.nfu_schedule_import.command');
        $importScript = (string) config('services.nfu_schedule_import.script');

        $allRows = [];

        foreach ($groupedClassrooms as $buildingCode => $roomsInBuilding) {
            $roomsInBuilding = $roomsInBuilding->values();
            $mapping = $this->findImportMappingByBuildingCode((string) $buildingCode);
            if (! $mapping) {
                throw new \RuntimeException('找不到匯入大樓映射設定：' . (string) $buildingCode);
            }

            $payload = [
                'year' => $year,
                'seme' => $seme,
                'category' => $mapping['category'],
                'building' => $mapping['building'],
                'classrooms' => $roomsInBuilding
                    ->map(fn ($room) => "{$room->code},{$room->code}-{$room->name}")
                    ->values()
                    ->all(),
            ];

            $resolvedCommand = $this->resolveCliPath($importCommand);
            $resolvedScript = $this->resolveCliPath($importScript, true);

            if ($resolvedCommand === '' || $resolvedScript === '') {
                throw new \RuntimeException('課表匯入指令尚未設定，請確認 services.nfu_schedule_import.command 與 services.nfu_schedule_import.script。');
            }

            $process = new Process([$resolvedCommand, $resolvedScript, '--input-json']);
            $process->setTimeout(45);
            $process->setWorkingDirectory(base_path());
            $process->setEnv(array_merge($_ENV, [
                'PYTHONIOENCODING' => 'utf-8',
                'PYTHONUTF8' => '1',
            ]));
            $process->setInput(json_encode($payload, JSON_UNESCAPED_UNICODE));
            $process->run();

            if (! $process->isSuccessful()) {
                $errorOutput = trim($process->getErrorOutput());
                $message = $errorOutput !== '' ? $errorOutput : '課表匯入指令執行失敗。';
                throw new \RuntimeException(
                    sprintf('課表匯入失敗（%s 棟）：%s', strtoupper((string) $buildingCode), $message)
                );
            }

            $decoded = json_decode($process->getOutput(), true);
            if (! is_array($decoded)) {
                throw new \RuntimeException(
                    sprintf('課表匯入回應解析失敗（%s 棟）。', strtoupper((string) $buildingCode))
                );
            }

            $rows = $this->normalizeImportedSchedules(
                $decoded,
                $startDate,
                $endDate,
                $roomsInBuilding,
                $periodToSlotId
            );

            $allRows = array_merge($allRows, $rows);
        }

        return $allRows;
    }

    /**
     * 以新匯入的課表取代這些教室在「所選期間內」的既有匯入課表（手動新增的長期借用不受影響）。
     * 期間外的部分保留（跨越期間的舊課表會被拆成前後兩段）；今天以前的部分是使用紀錄，不會被取代。
     * 生效期間即匯入時指定的課表起訖日（上課週），與學期無關。
     *
     * @param Collection<int, int> $classroomIds
     * @param array<int, array<string, mixed>> $rows
     * @return int 實際建立的課程列數
     */
    public function replaceImportedSchedules(string $startDate, string $endDate, Collection $classroomIds, array $rows): int
    {
        if ($rows === []) {
            throw ValidationException::withMessages(['import' => '未取得可匯入的課表，既有課表已保留。']);
        }

        $importedClassroomIds = array_unique(array_column($rows, 'classroom_id'));

        return DB::transaction(function () use ($startDate, $endDate, $classroomIds, $importedClassroomIds, $rows): int {
            $today = now()->toDateString();
            $existing = CourseSchedule::query()
                ->where('type', 'course')
                ->whereIn('classroom_id', $classroomIds->intersect($importedClassroomIds)->all())
                ->overlapping($startDate, $endDate)
                ->lockForUpdate()
                ->get();

            // 這段期間在今天以前已有匯入課表的教室：過去的部分保留為紀錄，新課表自今天起生效；
            // 沒有過去資料的教室（第一次匯入）照填寫的起日建立
            $classroomsWithHistory = $existing
                ->filter(fn (CourseSchedule $row) => $row->start_date->toDateString() < $today)
                ->pluck('classroom_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->all();

            // 只取代所選期間：期間外（之前、之後）的既有課表保留
            ScheduleRangeCutter::cut($existing, $startDate, $endDate);

            $created = 0;
            foreach ($rows as $row) {
                $timeSlotIds = $row['time_slot_ids'] ?? [];
                unset($row['time_slot_ids']);

                if (in_array((int) $row['classroom_id'], $classroomsWithHistory, true)) {
                    $row['start_date'] = max((string) $row['start_date'], $today);
                }
                // 期間內沒有這個星期的任何一天：使用次數為零，不建立
                if (! Weekdays::occursBetween((int) $row['day_of_week'], (string) $row['start_date'], (string) $row['end_date'])) {
                    continue;
                }

                $schedule = CourseSchedule::create($row);
                $schedule->timeSlots()->sync($timeSlotIds);
                $created++;
            }

            return $created;
        }, 3);
    }

    /**
     * @param mixed $raw
     * @param EloquentCollection<int, Classroom> $classrooms
     * @param array<int, int> $periodToSlotId
     * @return array<int, array<string, mixed>>
     */
    private function normalizeImportedSchedules($raw, string $startDate, string $endDate, EloquentCollection $classrooms, array $periodToSlotId): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $now = now();
        $result = [];
        $dedup = [];

        foreach ($raw as $classroomSchedule) {
            if (! is_array($classroomSchedule)) {
                continue;
            }

            $cid = strtoupper(trim((string) ($classroomSchedule['cid'] ?? '')));
            if ($cid === '') {
                continue;
            }

            $classroom = $classrooms->first(fn ($room) => strtoupper((string) $room->code) === $cid);
            if (! $classroom) {
                continue;
            }

            $records = $classroomSchedule['r'] ?? [];
            if (! is_array($records)) {
                continue;
            }

            foreach ($records as $record) {
                if (! is_array($record)) {
                    continue;
                }

                $dayOfWeek = (int) ($record['d'] ?? 0);
                if ($dayOfWeek < 1 || $dayOfWeek > 7) {
                    continue;
                }

                $periods = collect($record['p'] ?? [])
                    ->map(fn ($n) => (int) $n)
                    ->filter(fn ($n) => $n > 0)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();

                if (empty($periods)) {
                    continue;
                }

                $timeSlotIds = collect($periods)
                    ->map(fn ($period) => $periodToSlotId[(int) $period] ?? null)
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                if (empty($timeSlotIds)) {
                    continue;
                }

                $courseName = Str::limit(trim((string) ($record['n'] ?? '未命名課程')), 100, '');
                $teacherName = trim((string) ($record['i'] ?? ''));
                $teacherName = $teacherName === '' ? null : Str::limit($teacherName, 50, '');
                // 開課班級（scheduleCLI.py 的 `c`）：用來辨識同一班跨日上課的同一門課
                $className = trim((string) ($record['c'] ?? ''));
                $className = $className === '' ? null : Str::limit($className, 50, '');

                $hash = implode('|', [
                    (int) $classroom->id,
                    $courseName,
                    $className,
                    $teacherName,
                    $dayOfWeek,
                    implode(',', $timeSlotIds),
                ]);

                if (isset($dedup[$hash])) {
                    continue;
                }
                $dedup[$hash] = true;

                $result[] = [
                    'classroom_id' => (int) $classroom->id,
                    'course_name' => $courseName,
                    'class_name' => $className,
                    'teacher_name' => $teacherName,
                    'day_of_week' => $dayOfWeek,
                    'type' => 'course',
                    'time_slot_ids' => $timeSlotIds,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        return $result;
    }

}
