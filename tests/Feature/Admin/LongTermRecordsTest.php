<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\Borrower;
use App\Models\Classroom;
use App\Models\CourseSchedule;
use App\Models\Manager;
use App\Models\TimeSlot;
use App\Services\BookingSlotLockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LongTermRecordsTest extends TestCase
{
    use RefreshDatabase;

    /** 進行中的期間（上課週）；長期借用只看自身起訖日，與學期無關 */
    private array $current;

    /** 已結束的期間 */
    private array $previous;

    private TimeSlot $slotA;

    private TimeSlot $slotB;

    private TimeSlot $slotC;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Manager::query()->forceCreate([
            'username' => 'records_admin',
            'password' => Hash::make('secret123'),
            'name' => 'Records Admin',
            'email' => 'records-admin@example.com',
        ]), 'admin');

        $this->current = ['start' => now()->subDays(20)->toDateString(), 'end' => now()->addMonths(3)->toDateString()];
        $this->previous = ['start' => now()->subMonths(8)->toDateString(), 'end' => now()->subMonths(3)->toDateString()];

        $this->slotA = TimeSlot::factory()->create(['name' => '1', 'start_time' => '08:10:00', 'end_time' => '09:00:00']);
        $this->slotB = TimeSlot::factory()->create(['name' => '2', 'start_time' => '09:10:00', 'end_time' => '10:00:00']);
        $this->slotC = TimeSlot::factory()->create(['name' => '3', 'start_time' => '10:10:00', 'end_time' => '11:00:00']);
    }

    public function test_cross_day_course_is_a_single_record(): void
    {
        $roomA = Classroom::factory()->create(['code' => 'BGC101']);
        $roomB = Classroom::factory()->create(['code' => 'AIA201']);

        // 同一門課週一、週三上課（匯入時拆成兩列）
        $mon = $this->schedule($roomA, $this->current, 'course', 1, [$this->slotA, $this->slotB], '資料結構');
        $wed = $this->schedule($roomA, $this->current, 'course', 3, [$this->slotC], '資料結構');
        // 同一天不連續節次拆成兩列，也屬於同一筆
        $this->schedule($roomA, $this->current, 'manual', 2, [$this->slotA], '社團練習');
        $this->schedule($roomA, $this->current, 'manual', 2, [$this->slotC], '社團練習');
        // 不同教室、不同期間各自一筆
        $this->schedule($roomB, $this->previous, 'course', 1, [$this->slotA], '計算機概論');

        $records = collect($this->getJson(route('admin.longTermBorrowing.records'))->assertOk()->json('records'));
        $this->assertCount(3, $records);

        $course = $records->firstWhere('course_name', '資料結構');
        $this->assertSame('import', $course['kind']);
        $this->assertSame([$mon->id, $wed->id], $course['schedule_ids']);
        $this->assertSame(3, $course['slot_count']);
        $this->assertSame([
            ['day_of_week' => 1, 'slots' => ['1', '2'], 'slot_ids' => [$this->slotA->id, $this->slotB->id]],
            ['day_of_week' => 3, 'slots' => ['3'], 'slot_ids' => [$this->slotC->id]],
        ], $course['days']);
        $this->assertTrue($course['editable']);

        $manual = $records->firstWhere('course_name', '社團練習');
        $this->assertCount(1, $manual['days']);
        $this->assertSame(['1', '3'], $manual['days'][0]['slots']);

        $this->assertFalse($records->firstWhere('course_name', '計算機概論')['editable']);
        $this->assertSame('ended', $records->firstWhere('course_name', '計算機概論')['status']);
        $this->assertSame('active', $course['status']);
        $this->assertSame($this->current['start'], $course['start_date']);
        $this->assertArrayNotHasKey('semester_id', $course);
    }

    public function test_imported_courses_are_grouped_by_class_from_schedule_cli(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        config([
            'services.nfu_schedule_import.command' => PHP_BINARY,
            'services.nfu_schedule_import.script' => './tests/Fixtures/course-schedule-cli-classes.php',
        ]);

        $this->post(route('admin.longTermBorrowing.import'), [
            'classroom_ids' => [$room->id],
            'start_date' => $this->current['start'],
            'end_date' => $this->current['end'],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['資工二甲', '資工二甲', '資工二乙'],
            CourseSchedule::query()->pluck('class_name')->all(),
        );

        $records = collect($this->getJson(route('admin.longTermBorrowing.records', ['kind' => 'import']))->json('records'));

        // 同名、同老師的課，依開課班級分成兩筆；甲班跨週一、週三仍為一筆
        $this->assertCount(2, $records);
        $classA = $records->firstWhere('class_name', '資工二甲');
        $this->assertSame([1, 3], array_column($classA['days'], 'day_of_week'));
        $this->assertSame(3, $classA['slot_count']);
        $this->assertSame([2], array_column($records->firstWhere('class_name', '資工二乙')['days'], 'day_of_week'));

        // 搜尋班級
        $this->getJson(route('admin.longTermBorrowing.records', ['search' => '二乙']))->assertJsonCount(1, 'records');

        // 修改後班級維持不變，仍為同一筆
        $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload($classA['schedule_ids'], $room, [
            '4' => [$this->slotA->id],
        ], ['course_name' => '資料結構']))->assertOk();

        $classA = collect($this->getJson(route('admin.longTermBorrowing.records'))->json('records'))
            ->firstWhere('class_name', '資工二甲');
        $this->assertSame([4], array_column($classA['days'], 'day_of_week'));
    }

    public function test_records_can_be_filtered_by_kind_period_status_building_and_search(): void
    {
        $roomA = Classroom::factory()->create(['code' => 'BGC101']);
        $roomB = Classroom::factory()->create(['code' => 'AIA201']);
        $this->schedule($roomA, $this->current, 'manual', 1, [$this->slotA], '社團練習');
        $this->schedule($roomB, $this->previous, 'course', 1, [$this->slotA], '計算機概論');

        $this->getJson(route('admin.longTermBorrowing.records', ['kind' => 'import']))
            ->assertJsonCount(1, 'records')->assertJsonPath('records.0.kind', 'import');
        $this->getJson(route('admin.longTermBorrowing.records', ['status' => 'active']))
            ->assertJsonCount(1, 'records')->assertJsonPath('records.0.kind', 'manual');
        $this->getJson(route('admin.longTermBorrowing.records', ['status' => 'ended']))
            ->assertJsonCount(1, 'records')->assertJsonPath('records.0.kind', 'import');
        $this->getJson(route('admin.longTermBorrowing.records', ['status' => 'upcoming']))
            ->assertJsonCount(0, 'records');
        $this->getJson(route('admin.longTermBorrowing.records', ['building' => 'AIA']))
            ->assertJsonCount(1, 'records')->assertJsonPath('records.0.classroom.code', 'AIA201');
        $this->getJson(route('admin.longTermBorrowing.records', ['search' => '計算機']))
            ->assertJsonCount(1, 'records')->assertJsonPath('records.0.classroom.code', 'AIA201');
    }

    public function test_cross_day_record_can_be_rescheduled_across_days(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $otherRoom = Classroom::factory()->create(['code' => 'BGC102']);
        $mon = $this->schedule($room, $this->current, 'course', 1, [$this->slotA], '資料結構');
        $wed = $this->schedule($room, $this->current, 'course', 3, [$this->slotA], '資料結構');

        // 週一保留並加一節、週三移到週五、換教室與老師
        $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload([$mon->id, $wed->id], $otherRoom, [
            '1' => [$this->slotA->id, $this->slotB->id],
            '5' => [$this->slotC->id],
        ], ['teacher_name' => '李老師']))->assertOk()->assertJsonPath('ok', true);

        $rows = CourseSchedule::query()->with('timeSlots')->orderBy('day_of_week')->get();
        $this->assertCount(2, $rows);
        $this->assertSame([1, 5], $rows->pluck('day_of_week')->map(fn ($d) => (int) $d)->all());
        $this->assertTrue($rows->every(fn ($row) => (int) $row->classroom_id === $otherRoom->id && $row->teacher_name === '李老師'));
        $this->assertSame((int) $mon->id, (int) $rows[0]->id, '同星期的列應沿用');
        $this->assertEqualsCanonicalizing([$this->slotA->id, $this->slotB->id], $rows[0]->timeSlots->pluck('id')->all());

        // 修改後仍是同一筆
        $this->getJson(route('admin.longTermBorrowing.records'))->assertJsonCount(1, 'records');
    }

    public function test_adding_a_day_creates_a_row_and_removing_a_day_deletes_it(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $mon = $this->schedule($room, $this->current, 'manual', 1, [$this->slotA], '社團練習');

        $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload([$mon->id], $room, [
            '2' => [$this->slotA->id],
            '4' => [$this->slotA->id],
        ]))->assertOk();

        $this->assertSame([2, 4], CourseSchedule::query()->orderBy('day_of_week')->pluck('day_of_week')->map(fn ($d) => (int) $d)->all());
        $this->assertTrue(CourseSchedule::query()->get()->every(fn ($row) => $row->type === 'manual' && $row->end_date->toDateString() === $this->current['end']));

        $ids = CourseSchedule::query()->pluck('id')->all();
        $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload($ids, $room, [
            '4' => [$this->slotB->id],
        ]))->assertOk();

        $this->assertSame(1, CourseSchedule::query()->count());
    }

    public function test_conflict_with_another_course_is_rejected_but_own_slots_are_not(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $mon = $this->schedule($room, $this->current, 'course', 1, [$this->slotA], '資料結構');
        $wed = $this->schedule($room, $this->current, 'course', 3, [$this->slotA], '資料結構');
        $this->schedule($room, $this->current, 'course', 2, [$this->slotB], '演算法');

        // 保留自己原本的節次再擴充 → 不算衝突
        $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload([$mon->id, $wed->id], $room, [
            '1' => [$this->slotA->id, $this->slotB->id],
            '3' => [$this->slotA->id],
        ]))->assertOk();

        // 撞到週二的演算法 → 拒絕並說明
        $response = $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload([$mon->id, $wed->id], $room, [
            '1' => [$this->slotA->id],
            '2' => [$this->slotB->id],
        ]))->assertStatus(422)->assertJsonPath('ok', false);

        $this->assertStringContainsString('週二', $response->json('conflicts.0'));
        $this->assertStringContainsString('演算法', $response->json('conflicts.0'));
        $this->assertStringContainsString('節次 2', $response->json('conflicts.0'));
        $this->assertSame(2, CourseSchedule::query()->where('course_name', '資料結構')->count());
    }

    public function test_conflict_with_upcoming_short_term_booking_is_rejected(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $course = $this->schedule($room, $this->current, 'course', 2, [$this->slotA], '資料結構');

        $date = now()->addDays(7)->startOfWeek()->addDays(4); // 下週五
        $booking = Booking::query()->create([
            'borrower_id' => Borrower::factory()->create(['name' => '陳同學'])->id,
            'classroom_id' => $room->id,
            'reason' => '社團',
            'teacher' => '李老師',
            'status_enum' => 'approved',
            'level' => Booking::levelForStatus('approved'),
        ]);
        $booking->bookingDates()->create(['date' => $date->toDateString()])->timeSlots()->sync([$this->slotC->id]);
        app(BookingSlotLockService::class)->syncForBooking($booking);

        $response = $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload([$course->id], $room, [
            (string) $date->dayOfWeekIso => [$this->slotC->id],
        ]))->assertStatus(422);

        $this->assertStringContainsString('陳同學', $response->json('conflicts.0'));
    }

    public function test_validation_matches_manual_form_and_rejects_mixed_groups(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $manual = $this->schedule($room, $this->current, 'manual', 1, [$this->slotA], '社團練習');
        $other = $this->schedule($room, $this->current, 'manual', 2, [$this->slotA], '別的借用');

        // 手動新增必填老師
        $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload([$manual->id], $room, [
            '1' => [$this->slotA->id],
        ], ['teacher_name' => '']))->assertStatus(422)->assertJsonValidationErrors('teacher_name');

        // 不同筆紀錄的列不能混在一起修改
        $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload([$manual->id, $other->id], $room, [
            '1' => [$this->slotA->id],
        ]))->assertStatus(422)->assertJsonPath('message', '找不到這筆紀錄，請重新整理後再試。');
    }

    public function test_records_whose_period_has_ended_cannot_be_modified(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $old = $this->schedule($room, $this->previous, 'course', 1, [$this->slotA], '舊課程');

        $this->patchJson(route('admin.longTermBorrowing.records.update'), $this->payload([$old->id], $room, [
            '2' => [$this->slotB->id],
        ], ['start_date' => $this->previous['start'], 'end_date' => $this->previous['end']]))
            ->assertStatus(422)->assertJsonPath('message', '此紀錄的期間已結束，無法修改。');
    }

    public function test_semesters_no_longer_affect_long_term_records(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $course = $this->schedule($room, $this->current, 'course', 1, [$this->slotA], '資料結構');

        // 學期比上課週短、或被刪除，都不影響課程（以前刪除學期會串聯刪除課表）
        $semester = \App\Models\Semester::query()->create([
            'academic_year' => 115,
            'semester' => 1,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
        ]);
        $semester->delete();

        $this->assertModelExists($course);
        $this->getJson(route('admin.longTermBorrowing.records'))
            ->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.end_date', $this->current['end'])
            ->assertJsonPath('records.0.status', 'active');
    }

    public function test_whole_record_is_deleted_together(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $mon = $this->schedule($room, $this->current, 'course', 1, [$this->slotA], '資料結構');
        $wed = $this->schedule($room, $this->current, 'course', 3, [$this->slotA], '資料結構');
        $keep = $this->schedule($room, $this->current, 'course', 2, [$this->slotA], '演算法');
        $oldManual = $this->schedule($room, $this->previous, 'manual', 1, [$this->slotA], '舊借用');

        $this->deleteJson(route('admin.longTermBorrowing.records.destroy'), ['schedule_ids' => [$mon->id, $wed->id]])->assertOk();
        $this->assertModelMissing($mon);
        $this->assertModelMissing($wed);
        $this->assertModelExists($keep);

        $this->deleteJson(route('admin.longTermBorrowing.records.destroy'), ['schedule_ids' => [$oldManual->id]])->assertStatus(422);
        $this->assertModelExists($oldManual);
    }

    /**
     * @param  array<int, int>  $scheduleIds
     * @param  array<string, array<int, int>>  $slotsByDay
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $scheduleIds, Classroom $room, array $slotsByDay, array $overrides = []): array
    {
        return array_replace([
            'schedule_ids' => $scheduleIds,
            'classroom_id' => $room->id,
            'teacher_name' => '王老師',
            'course_name' => CourseSchedule::query()->find($scheduleIds[0])?->course_name,
            'start_date' => $this->current['start'],
            'end_date' => $this->current['end'],
            'slots_by_day' => $slotsByDay,
        ], $overrides);
    }

    /**
     * @param  array{start:string,end:string}  $period
     * @param  array<int, TimeSlot>  $slots
     */
    private function schedule(Classroom $room, array $period, string $type, int $day, array $slots, string $course): CourseSchedule
    {
        $schedule = CourseSchedule::query()->create([
            'classroom_id' => $room->id,
            'course_name' => $course,
            'teacher_name' => '王老師',
            'day_of_week' => $day,
            'type' => $type,
            'start_date' => $period['start'],
            'end_date' => $period['end'],
        ]);
        $schedule->timeSlots()->sync(collect($slots)->pluck('id')->all());

        return $schedule;
    }
}
