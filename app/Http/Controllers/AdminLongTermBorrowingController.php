<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\PreviewManualLongTermBorrowingConflictsRequest;
use App\Http\Requests\Admin\StoreManualLongTermBorrowingRequest;
use App\Models\Booking;
use App\Models\Classroom;
use App\Models\CourseSchedule;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Services\Admin\BookingRejectionService;
use App\Services\Admin\LongTermCourseScheduleService;
use App\Services\Admin\LongTermRecordService;
use App\Services\Admin\ManualLongTermBorrowingService;
use App\Services\Admin\ManualLongTermConflictService;
use App\Services\Admin\ScheduleRangeCutter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AdminLongTermBorrowingController extends Controller
{
    public function __construct(
        private readonly LongTermCourseScheduleService $longTermCourseScheduleService,
        private readonly ManualLongTermConflictService $manualLongTermConflictService,
        private readonly ManualLongTermBorrowingService $manualLongTermBorrowingService,
        private readonly BookingRejectionService $bookingRejectionService,
    ) {
    }

    public function longTermBorrowing(Request $request)
    {
        $today = now()->toDateString();

        // 已匯入課表的期間（依教室），用來標示「已匯入」與撤回；只看期間，與學期無關
        $importedCourseRanges = CourseSchedule::query()
            ->where('type', 'course')
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->distinct()
            ->get(['classroom_id', 'start_date', 'end_date'])
            ->map(fn ($row) => [
                'classroom_id' => (int) $row->classroom_id,
                'start_date' => $row->start_date->toDateString(),
                'end_date' => $row->end_date->toDateString(),
            ])
            ->values();

        // 手動新增「帶入至課表結束日」：目前（或即將開始）的匯入課表最晚結束日
        $teachingEndDate = $importedCourseRanges
            ->where('end_date', '>=', $today)
            ->max('end_date');

        $classrooms = Classroom::where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(function ($room) {
                $room->building_code = $this->longTermCourseScheduleService->extractBuildingCode((string) $room->code);

                return $room;
            });

        $timeSlots = TimeSlot::query()
            ->orderBy('start_time')
            ->get(['id', 'name', 'start_time', 'end_time']);

        $buildingOptions = collect(app(\App\Services\SystemSettings::class)->buildings())
            ->filter(fn ($item) => ! empty($item['code']) && ! empty($item['label']))
            ->map(fn ($item) => [
                'code' => strtoupper((string) $item['code']),
                'label' => (string) $item['label'],
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/LongTermBorrowing', [
            'classrooms' => $classrooms,
            'buildingOptions' => $buildingOptions,
            'timeSlots' => $timeSlots,
            'teachingEndDate' => $teachingEndDate,
            'importedCourseRanges' => $importedCourseRanges,
            // 已建立的學期：匯入的學年學期尚未建立時，前端會先請使用者新增
            'semesters' => Semester::query()
                ->orderByDesc('start_date')
                ->get(['academic_year', 'semester', 'start_date', 'end_date'])
                ->map(fn (Semester $semester) => [
                    'academic_year' => (int) $semester->academic_year,
                    'semester' => (int) $semester->semester,
                    'start_date' => $semester->start_date?->format('Y-m-d'),
                    'end_date' => $semester->end_date?->format('Y-m-d'),
                ])
                ->values(),
        ]);
    }

    /**
     * 長期借用紀錄（JSON）：手動新增＋課表匯入的歷史資料，可依期間狀態篩選。
     */
    public function records(Request $request, LongTermRecordService $recordService)
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:active,upcoming,ended'],
            'kind' => ['nullable', 'string', 'in:manual,import'],
            'building' => ['nullable', 'string', 'max:10'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json($recordService->list([
            'status' => $validated['status'] ?? null,
            'kind' => $validated['kind'] ?? null,
            'building' => isset($validated['building']) ? strtoupper($validated['building']) : null,
            'search' => trim((string) ($validated['search'] ?? '')) ?: null,
        ]));
    }

    /**
     * 修改一筆紀錄（可能跨多個星期、對應多列 course_schedule）：欄位與手動新增相同。
     */
    public function updateRecord(Request $request, LongTermRecordService $recordService)
    {
        $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1'],
            'schedule_ids.*' => ['integer', 'distinct', 'exists:course_schedules,id'],
        ]);

        $isImported = CourseSchedule::query()
            ->whereIn('id', $request->input('schedule_ids'))
            ->where('type', 'course')
            ->exists();

        $validated = $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1'],
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            // 手動新增必填老師（與新增規則一致）；匯入課程可能本來就沒有老師資料
            'teacher_name' => [$isImported ? 'nullable' : 'required', 'string', 'max:50'],
            'course_name' => ['nullable', 'string', 'max:100'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'slots_by_day' => ['required', 'array', 'min:1'],
            'slots_by_day.*' => ['array', 'min:1'],
            'slots_by_day.*.*' => ['integer', 'exists:time_slots,id'],
        ], [
            'teacher_name.required' => '請填寫指導老師。',
            'end_date.after_or_equal' => '結束日期須為開始日期或之後。',
            'slots_by_day.required' => '請至少選擇一個節次。',
            'slots_by_day.min' => '請至少選擇一個節次。',
        ]);

        $result = $recordService->update($validated['schedule_ids'], $validated);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * 刪除一筆紀錄（整組 course_schedule）。
     */
    public function destroyRecord(Request $request, LongTermRecordService $recordService)
    {
        $validated = $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1'],
            'schedule_ids.*' => ['integer', 'distinct'],
        ]);

        $result = $recordService->delete($validated['schedule_ids']);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function previewCourseSchedules(Request $request)
    {
        Log::info('previewCourseSchedules request payload', [
            'classroom_ids' => $request->input('classroom_ids'),
        ]);

        $validated = $this->validateCourseImport($request);

        $classroomIds = collect($validated['classroom_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $classrooms = Classroom::whereIn('id', $classroomIds)
            ->get(['id', 'code', 'name']);

        if ($classrooms->isEmpty()) {
            return back()->withErrors(['classroom_ids' => '找不到可預覽的教室。']);
        }


        $periodToSlotId = $this->longTermCourseScheduleService->buildPeriodToSlotIdMap();
        if (empty($periodToSlotId)) {
            return back()->withErrors(['import' => '時段資料不足，請先建立 time_slots。']);
        }

        try {
            $importedSchedules = $this->longTermCourseScheduleService->fetchImportedSchedulesForClassrooms(
                $validated['start_date'],
                $validated['end_date'],
                $classrooms,
                $periodToSlotId,
                $this->schoolTermFrom($validated)
            );
        } catch (\Throwable $e) {
            Log::error('previewCourseSchedules failed', [
                'message' => $e->getMessage(),
                'classroom_ids' => $classroomIds->all(),
            ]);

            if ($request->expectsJson()) {
                $safeMessage = '課表匯入失敗，請確認匯入指令與 Python 環境。';
                return response()->json([
                    'message' => $safeMessage,
                ], 422);
            }

            return back()->withErrors([
                'import' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'schedules' => collect($importedSchedules)->map(function ($item) {
                return [
                    'classroom_id' => $item['classroom_id'],
                    'time_slot_ids' => $item['time_slot_ids'],
                    'day_of_week' => $item['day_of_week'],
                    'course_name' => collect([$item['course_name'], $item['teacher_name']])->filter()->join(' - '),
                    'class_name' => $item['class_name'] ?? null,
                    'start_date' => $item['start_date'] ?? null,
                    'end_date' => $item['end_date'] ?? null,
                ];
            })->values(),
            'range' => [
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
            ],
        ]);
    }

    public function importCourseSchedules(Request $request)
    {
        $validated = $this->validateCourseImport($request);

        $classroomIds = collect($validated['classroom_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $classrooms = Classroom::whereIn('id', $classroomIds)
            ->get(['id', 'code', 'name']);

        if ($classrooms->isEmpty()) {
            return back()->withErrors(['classroom_ids' => '找不到可匯入的教室。']);
        }


        $periodToSlotId = $this->longTermCourseScheduleService->buildPeriodToSlotIdMap();
        if (empty($periodToSlotId)) {
            return back()->withErrors(['import' => '時段資料不足，請先建立 time_slots。']);
        }

        try {
            $rows = $this->longTermCourseScheduleService->fetchImportedSchedulesForClassrooms(
                $validated['start_date'],
                $validated['end_date'],
                $classrooms,
                $periodToSlotId,
                $this->schoolTermFrom($validated)
            );
        } catch (\Throwable $e) {
            return back()->withErrors([
                'import' => $e->getMessage(),
            ]);
        }

        $created = $this->longTermCourseScheduleService->replaceImportedSchedules($validated['start_date'], $validated['end_date'], $classroomIds, $rows);

        return back()->with('success', '課表匯入完成，共新增 ' . $created . ' 筆課程。');
    }

    public function previewManualLongTermBorrowingConflicts(PreviewManualLongTermBorrowingConflictsRequest $request)
    {
        $validated = $request->validated();

        $periodToSlotId = $this->longTermCourseScheduleService->buildPeriodToSlotIdMap(true);
        $analysis = $this->manualLongTermConflictService->analyzeConflicts(
            $validated,
            $periodToSlotId,
            (bool) ($validated['include_past'] ?? false),
        );

        return response()->json([
            'message' => '衝突分析完成。',
            'conflicts' => $analysis['conflicts'],
            'summary' => [
                'total' => count($analysis['conflicts']),
                'schedule' => $analysis['schedule_conflict_count'],
                'approved_short_term' => $analysis['approved_short_term_count'],
                'pending_short_term' => $analysis['pending_short_term_count'],
            ],
        ]);
    }

    public function resolveManualLongTermConflict(Request $request)
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:cancel_slot,review_pending,reject_and_override,defer_to_short_term,override_with_long_term'],
            'booking_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $action = (string) $validated['action'];

        if ($action === 'review_pending') {
            return response()->json([
                'message' => '請前往審核清單處理未審核短期借用。',
                'redirect' => '/admin/reviews?from=long-term-borrowing',
            ]);
        }

        if ($action === 'cancel_slot' || $action === 'defer_to_short_term') {
            return response()->json([
                'message' => '衝突處理已套用。',
            ]);
        }

        $bookingId = (int) ($validated['booking_id'] ?? 0);
        if ($bookingId <= 0) {
            return response()->json([
                'message' => '缺少短期借用識別資訊，請重新整理後再試。',
            ], 422);
        }

        $managerId = (int) (auth()->guard('admin')->id() ?? 0);

        $rejected = DB::transaction(
            fn (): int => $this->bookingRejectionService->rejectBookingsByIds([$bookingId], $managerId, Booking::activeStatusEnums())
        );

        // 申請不存在或已不是待審核／已通過（例如已不通過、已取消）時，沒有任何資料被更新
        if ($rejected === 0) {
            return response()->json([
                'message' => '找不到可設為不通過的短期借用（可能已被刪除或已處理），請重新整理後再試。',
            ], 422);
        }

        return response()->json([
            'message' => '衝突處理已執行，該短期借用已整筆設為不通過。',
        ]);
    }

    public function storeManualLongTermBorrowing(StoreManualLongTermBorrowingRequest $request)
    {
        $validated = $request->validated();

        try {
            $result = $this->manualLongTermBorrowingService->create(
                $validated,
                (int) (auth()->guard('admin')->id() ?? 0)
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $message = '長期借用記錄已新增，共 ' . $result['created_count'] . ' 筆。';
        if ($result['rejected_count'] > 0) {
            $message .= $result['has_slot_resolutions']
                ? ' 已同步將 ' . $result['rejected_count'] . ' 筆短期借用申請設為不通過。'
                : ' 已覆蓋並將 ' . $result['rejected_count'] . ' 筆未審核短期借用設為不通過。';
        }

        return back()->with('success', $message);
    }

    public function revokeClassroomImport(Request $request, Classroom $classroom)
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        // 指定期間時撤回與該期間重疊的匯入課表；未指定則撤回尚未結束的匯入課表
        $startDate = $validated['start_date'] ?? now()->toDateString();
        $endDate = $validated['end_date'] ?? ($validated['start_date'] ?? '9999-12-31');

        // 只撤回所選期間（且今天起）的節次：期間外與已過去的部分保留
        $deleted = DB::transaction(function () use ($classroom, $startDate, $endDate) {
            $rows = CourseSchedule::query()
                ->where('classroom_id', $classroom->id)
                ->where('type', 'course')
                ->overlapping($startDate, $endDate)
                ->lockForUpdate()
                ->get();

            return ScheduleRangeCutter::cut($rows, $startDate, $endDate);
        }, 3);

        $message = "已撤回 {$classroom->code} 在所選期間的課表匯入，共 {$deleted} 筆課程受影響（期間外與今天以前的節次保留）。";

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'deleted' => $deleted])
            : back()->with('success', $message);
    }

    public function revokeManualLongTermBorrowing(Request $request, CourseSchedule $schedule, LongTermRecordService $recordService)
    {
        $fail = fn (string $message) => $request->expectsJson()
            ? response()->json(['message' => $message], 422)
            : back()->withErrors(['revoke' => $message]);

        $isManual = in_array($this->manualLongTermConflictService->resolveScheduleType($schedule->type), ['manual', 'borrowed'], true);
        $notEnded = $schedule->end_date !== null && $schedule->end_date->toDateString() >= now()->toDateString();
        if (! $isManual || ! $notEnded) {
            return $fail('僅能撤回期間尚未結束的手動長期借用記錄。');
        }

        // 以整筆紀錄為單位撤回（跨日紀錄不會只撤回其中一天）；已開始的只撤回今天起的節次
        $result = $recordService->delete($recordService->groupIdsOf($schedule));
        if (! $result['ok']) {
            return $fail($result['message']);
        }
        $message = $result['message'];

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{year:int,seme:int}|null
     */
    private function schoolTermFrom(array $validated): ?array
    {
        return isset($validated['school_year'], $validated['school_seme'])
            ? ['year' => (int) $validated['school_year'], 'seme' => (int) $validated['school_seme']]
            : null;
    }

    private function validateCourseImport(Request $request): array
    {
        return $request->validate([
            'classroom_ids' => ['required', 'array', 'min:1'],
            'classroom_ids.*' => ['integer', 'exists:classrooms,id'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1912-08-01'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            // 選填：指定要匯入的校方學年學期（未填則由開始日推算）；只用於查詢校方課表，不建立學期資料
            'school_year' => ['nullable', 'integer', 'min:1', 'max:999', 'required_with:school_seme'],
            'school_seme' => ['nullable', 'integer', 'in:1,2', 'required_with:school_year'],
        ], [
            'school_year.required_with' => '請選擇學年。',
            'school_seme.required_with' => '請選擇學期。',
            'start_date.required' => '請填寫課表開始日期。',
            'start_date.date_format' => '請填寫有效的課表開始日期。',
            'start_date.after_or_equal' => '課表開始日期須為 1912 年 8 月 1 日或之後。',
            'end_date.required' => '請填寫課表結束日期。',
            'end_date.date_format' => '請填寫有效的課表結束日期。',
            'end_date.after_or_equal' => '課表結束日期須為開始日期或之後。',
        ]);
    }

}
