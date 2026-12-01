<?php

namespace Tests\Feature\Admin;

use App\Models\Blacklist;
use App\Models\BlacklistReason;
use App\Models\Borrower;
use App\Models\Classroom;
use App\Models\CourseSchedule;
use App\Models\Manager;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Services\RoomAvailabilityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminManagementFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_store_semester_from_settings_page(): void
    {
        $admin = $this->createAdmin();

        $response = $this
            ->actingAs($admin, 'admin')
            ->post(route('admin.settings.semesters.store'), [
                'academic_year' => 115,
                'semester' => 1,
                'start_date' => now()->addMonth()->startOfMonth()->toDateString(),
                'end_date' => now()->addMonths(4)->endOfMonth()->toDateString(),
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('semesters', [
            'academic_year' => 115,
            'semester' => 1,
        ]);
    }

    public function test_admin_can_update_semester_without_clashing_with_itself(): void
    {
        $this->actingAs($this->createAdmin(), 'admin');
        $first = Semester::query()->create([
            'academic_year' => 115, 'semester' => 1,
            'start_date' => '2026-08-01', 'end_date' => '2027-01-31',
        ]);
        Semester::query()->create([
            'academic_year' => 115, 'semester' => 2,
            'start_date' => '2027-02-01', 'end_date' => '2027-07-31',
        ]);

        // 只改自己的日期：不算與自己重疊或重複
        $this->put(route('admin.settings.semesters.update', $first), [
            'academic_year' => 115, 'semester' => 1,
            'start_date' => '2026-09-01', 'end_date' => '2027-01-20',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-09-01', $first->refresh()->start_date->toDateString());
        $this->assertSame('2027-01-20', $first->end_date->toDateString());

        // 與其他學期重疊、或改成已存在的學年學期：拒絕且不修改
        $this->put(route('admin.settings.semesters.update', $first), [
            'academic_year' => 115, 'semester' => 1,
            'start_date' => '2026-09-01', 'end_date' => '2027-02-10',
        ])->assertSessionHasErrors('start_date');
        $this->put(route('admin.settings.semesters.update', $first), [
            'academic_year' => 115, 'semester' => 2,
            'start_date' => '2026-09-01', 'end_date' => '2027-01-20',
        ])->assertSessionHasErrors('semester');
        $this->assertSame(1, (int) $first->refresh()->semester);
        $this->assertSame('2027-01-20', $first->end_date->toDateString());
    }

    public function test_long_term_page_lists_existing_semesters_for_import_prompt(): void
    {
        $this->actingAs($this->createAdmin(), 'admin');
        Semester::query()->create([
            'academic_year' => 115, 'semester' => 1,
            'start_date' => '2026-08-01', 'end_date' => '2027-01-31',
        ]);

        $this->get(route('admin.longTermBorrowing'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('semesters', 1)
                ->where('semesters.0.academic_year', 115)
                ->where('semesters.0.semester', 1)
                ->where('semesters.0.start_date', '2026-08-01'));
    }

    public function test_course_import_uses_entered_dates_and_preserves_manual_bookings(): void
    {
        // 匯入期間尚未開始，撤回時整筆刪除
        $this->travelTo('2026-08-01 09:00:00');
        $this->actingAs($this->createAdmin(), 'admin');
        $classroom = Classroom::factory()->create(['code' => 'BGC101']);
        TimeSlot::factory()->create(['name' => '1']);
        $payload = [
            'classroom_ids' => [$classroom->id],
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-30',
        ];

        config([
            'services.nfu_schedule_import.command' => PHP_BINARY,
            'services.nfu_schedule_import.script' => './tests/Fixtures/course-schedule-cli.php',
        ]);

        $this->postJson(route('admin.longTermBorrowing.preview'), array_replace($payload, ['end_date' => '2026-08-31']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->postJson(route('admin.longTermBorrowing.preview'), $payload)
            ->assertOk()
            ->assertJsonCount(1, 'schedules')
            ->assertJsonPath('schedules.0.course_name', '匯入課程 - 教師')
            ->assertJsonPath('schedules.0.start_date', $payload['start_date'])
            ->assertJsonPath('schedules.0.end_date', $payload['end_date']);
        $this->assertDatabaseCount('semesters', 0);

        $this->post(route('admin.longTermBorrowing.import'), $payload)->assertSessionHasNoErrors();
        // 匯入不建立、也不修改學期：課程的生效期間就是輸入的上課週起訖日
        $this->assertDatabaseCount('semesters', 0);
        $imported = CourseSchedule::query()->where('type', 'course')->sole();
        $this->assertSame($payload['start_date'], $imported->start_date->toDateString());
        $this->assertSame($payload['end_date'], $imported->end_date->toDateString());

        $manual = CourseSchedule::factory()->create([
            'classroom_id' => $classroom->id,
            'type' => 'manual',
            'day_of_week' => 1,
            'start_date' => '2026-09-01',
            'end_date' => '2026-12-31',
        ]);

        // 重新匯入：只取代所選期間內的匯入課表（期間之後的部分保留），手動新增不受影響
        $payload['start_date'] = '2026-08-31';
        $payload['end_date'] = '2026-09-23';
        $this->post(route('admin.longTermBorrowing.import'), $payload)->assertSessionHasNoErrors();
        $this->assertModelExists($manual);
        $this->assertSame('2026-09-01', $manual->refresh()->start_date->toDateString());
        $this->assertDatabaseCount('semesters', 0);
        $this->assertSame('2026-09-24', $imported->refresh()->start_date->toDateString(), '期間之後的舊課表保留');
        $this->assertSame('2026-09-30', $imported->end_date->toDateString());
        $course = CourseSchedule::query()->where('type', 'course')->whereKeyNot($imported->id)->sole();
        $this->assertSame($payload['start_date'], $course->start_date->toDateString());
        $this->assertSame($payload['end_date'], $course->end_date->toDateString());

        $availability = app(RoomAvailabilityService::class);
        $occupied = $availability->getOccupiedData(
            $classroom->id,
            Carbon::parse('2026-09-23 12:00'),
            Carbon::parse('2026-09-30 12:00'),
        );
        $this->assertSame('course', $occupied['2026-09-23']['1']['status']);
        $this->assertSame('course', $occupied['2026-09-30']['1']['status'], '期間之後保留的舊課表');

        $this->delete(route('admin.longTermBorrowing.revoke', [
            'classroom' => $classroom,
            'start_date' => $payload['start_date'],
            'end_date' => $payload['end_date'],
        ]))->assertSessionHasNoErrors();
        // 只撤回所選期間：期間之後的舊課表與手動新增都保留
        $this->assertModelMissing($course);
        $this->assertModelExists($imported);
        $this->assertModelExists($manual);
    }

    public function test_course_import_can_choose_the_school_term(): void
    {
        $this->actingAs($this->createAdmin(), 'admin');
        $classroom = Classroom::factory()->create(['code' => 'BGC101']);
        TimeSlot::factory()->create(['name' => '1']);
        config([
            'services.nfu_schedule_import.command' => PHP_BINARY,
            // 測試用指令只回應 115 學年上學期的查詢
            'services.nfu_schedule_import.script' => './tests/Fixtures/course-schedule-cli.php',
        ]);

        // 開始日 2027-03-01 預設推算為 115 學年下學期 → 查不到
        $payload = ['classroom_ids' => [$classroom->id], 'start_date' => '2027-03-01', 'end_date' => '2027-06-30'];
        $this->postJson(route('admin.longTermBorrowing.preview'), $payload)->assertStatus(422);

        // 手動指定 115 學年上學期 → 以指定學期查詢，課程期間仍是填寫的起訖日
        $payload += ['school_year' => 115, 'school_seme' => 1];
        $this->postJson(route('admin.longTermBorrowing.preview'), $payload)
            ->assertOk()
            ->assertJsonPath('schedules.0.start_date', '2027-03-01');

        $this->post(route('admin.longTermBorrowing.import'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('2027-06-30', CourseSchedule::query()->where('type', 'course')->sole()->end_date->toDateString());
        $this->assertDatabaseCount('semesters', 0);

        // 學年與學期需一起指定
        $this->postJson(route('admin.longTermBorrowing.preview'), ['school_seme' => 2, 'school_year' => null] + $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('school_year');
    }

    public function test_admin_can_create_and_toggle_classroom(): void
    {
        $admin = $this->createAdmin();
        $this->createCurrentSemester();

        $createResponse = $this
            ->actingAs($admin, 'admin')
            ->post(route('admin.rooms.store'), [
                'code' => 'GC101',
                'name' => 'Room 101',
            ]);

        $createResponse->assertRedirect();
        $this->assertDatabaseHas('classrooms', [
            'code' => 'GC101',
            'name' => 'Room 101',
            'is_active' => 1,
        ]);

        $classroom = Classroom::query()->where('code', 'GC101')->firstOrFail();

        $toggleResponse = $this
            ->actingAs($admin, 'admin')
            ->patch(route('admin.rooms.toggle', ['classroom' => $classroom->id]));

        $toggleResponse->assertRedirect();
        $this->assertDatabaseHas('classrooms', [
            'id' => $classroom->id,
            'is_active' => 0,
        ]);
    }

    public function test_admin_can_batch_update_classrooms_and_rename_single_room(): void
    {
        $admin = $this->createAdmin();
        $this->createCurrentSemester();

        $roomA = Classroom::factory()->create([
            'code' => 'GC201',
            'name' => 'Room A',
            'is_active' => false,
        ]);
        $roomB = Classroom::factory()->create([
            'code' => 'GC202',
            'name' => 'Room B',
            'is_active' => true,
        ]);

        $enableResponse = $this
            ->actingAs($admin, 'admin')
            ->patch(route('admin.rooms.batch'), [
                'action' => 'enable',
                'selected_ids' => [$roomA->id, $roomB->id],
            ]);

        $enableResponse->assertRedirect();
        $this->assertDatabaseHas('classrooms', ['id' => $roomA->id, 'is_active' => 1]);
        $this->assertDatabaseHas('classrooms', ['id' => $roomB->id, 'is_active' => 1]);

        $disableResponse = $this
            ->actingAs($admin, 'admin')
            ->patch(route('admin.rooms.batch'), [
                'action' => 'disable',
                'selected_ids' => [$roomA->id, $roomB->id],
            ]);

        $disableResponse->assertRedirect();
        $this->assertDatabaseHas('classrooms', ['id' => $roomA->id, 'is_active' => 0]);
        $this->assertDatabaseHas('classrooms', ['id' => $roomB->id, 'is_active' => 0]);

        $renameResponse = $this
            ->actingAs($admin, 'admin')
            ->patch(route('admin.rooms.batch'), [
                'action' => 'rename',
                'selected_ids' => [$roomA->id],
                'name' => 'Room A Updated',
            ]);

        $renameResponse->assertRedirect();
        $this->assertDatabaseHas('classrooms', [
            'id' => $roomA->id,
            'name' => 'Room A Updated',
        ]);

        $invalidRenameResponse = $this
            ->actingAs($admin, 'admin')
            ->from(route('admin.rooms'))
            ->patch(route('admin.rooms.batch'), [
                'action' => 'rename',
                'selected_ids' => [$roomA->id, $roomB->id],
                'name' => 'Should Fail',
            ]);

        $invalidRenameResponse->assertRedirect(route('admin.rooms'));
        $invalidRenameResponse->assertSessionHasErrors('operation');
    }

    public function test_admin_can_filter_classrooms_by_status_and_search(): void
    {
        $admin = $this->createAdmin();
        $this->createCurrentSemester();

        Classroom::factory()->create([
            'code' => 'GC301',
            'name' => 'Enabled Room',
            'is_active' => true,
        ]);
        Classroom::factory()->create([
            'code' => 'GC302',
            'name' => 'Disabled Room',
            'is_active' => false,
        ]);

        $statusResponse = $this
            ->actingAs($admin, 'admin')
            ->get(route('admin.rooms', ['status' => 'enabled']));

        $statusResponse->assertOk();
        $statusResponse->assertSee('GC301');
        $statusResponse->assertDontSee('GC302');

        $searchResponse = $this
            ->actingAs($admin, 'admin')
            ->get(route('admin.rooms', ['search' => 'Disabled Room']));

        $searchResponse->assertOk();
        $searchResponse->assertSee('Disabled Room');
        $searchResponse->assertDontSee('Enabled Room');
    }

    public function test_admin_can_add_borrower_to_blacklist_with_reasons(): void
    {
        $admin = $this->createAdmin();
        $this->createCurrentSemester();

        $borrower = Borrower::factory()->create();
        $reasonA = BlacklistReason::factory()->create(['reason' => 'late return']);
        $reasonB = BlacklistReason::factory()->create(['reason' => 'damage']);

        $response = $this
            ->actingAs($admin, 'admin')
            ->post(route('admin.users.blacklist.store'), [
                'identity_code' => $borrower->identity_code,
                'reason_ids' => [$reasonA->id, $reasonB->id],
                'banned_until' => now()->addMonths(2)->toDateString(),
            ]);

        $response->assertRedirect();

        $blacklist = Blacklist::query()
            ->where('borrower_id', $borrower->id)
            ->first();

        $this->assertNotNull($blacklist);
        $this->assertDatabaseCount('blacklist_details', 2);
    }

    private function createAdmin(): Manager
    {
        return Manager::query()->forceCreate([
            'username' => 'admin_manage',
            'password' => Hash::make('secret123'),
            'name' => 'Admin Manage',
            'email' => 'admin-manage@example.com',
        ]);
    }

    private function createCurrentSemester(): Semester
    {
        return Semester::query()->create([
            'academic_year' => 114,
            'semester' => 2,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
        ]);
    }
}
