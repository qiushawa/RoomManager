<?php

namespace Tests\Feature\Admin;

use App\Models\Blacklist;
use App\Models\BlacklistReason;
use App\Models\Booking;
use App\Models\Borrower;
use App\Models\Classroom;
use App\Models\CourseSchedule;
use App\Models\Manager;
use App\Models\TimeSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * pb.md 後台問題清單的回歸測試（編號對應清單）。
 * 「今天」固定為 2026-12-02（週三）。
 */
class AdminIssueRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Manager $admin;

    private TimeSlot $slot1;

    private TimeSlot $slot2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-02 09:00:00');
        $this->admin = Manager::query()->forceCreate([
            'username' => 'pb_admin',
            'password' => Hash::make('secret123'),
            'name' => 'PB Admin',
            'email' => 'pb-admin@example.com',
        ]);
        $this->actingAs($this->admin, 'admin');

        $this->slot1 = TimeSlot::factory()->create(['name' => '1', 'start_time' => '08:10:00', 'end_time' => '09:00:00']);
        $this->slot2 = TimeSlot::factory()->create(['name' => '2', 'start_time' => '09:10:00', 'end_time' => '10:00:00']);
    }

    /** #1 撤回只影響所選期間：期間前（含過去）與期間後的節次都保留 */
    public function test_1_revoking_one_future_week_keeps_the_rest_of_the_course(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $course = $this->schedule($room, 'course', 3, '2026-11-01', '2027-01-31');

        $this->deleteJson(route('admin.longTermBorrowing.revoke', [
            'classroom' => $room,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-20',
        ]))->assertOk();

        $this->assertSame(['2026-11-01', '2026-12-13'], $this->range($course->refresh()));
        $after = CourseSchedule::query()->whereKeyNot($course->id)->sole();
        $this->assertSame(['2026-12-21', '2027-01-31'], $this->range($after));
        $this->assertSame([$this->slot1->id], $after->timeSlots->pluck('id')->all());
    }

    /** #3 已開始的紀錄只改課程名稱，過去仍顯示原名稱 */
    public function test_3_renaming_a_started_record_keeps_the_old_name_in_history(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $row = $this->schedule($room, 'manual', 3, '2026-11-01', '2027-01-31', '舊名稱');

        $this->patchJson(route('admin.longTermBorrowing.records.update'), [
            'schedule_ids' => [$row->id],
            'classroom_id' => $room->id,
            'teacher_name' => '王老師',
            'course_name' => '新名稱',
            'start_date' => '2026-11-01',
            'end_date' => '2027-01-31',
            'slots_by_day' => ['3' => [$this->slot1->id]],
        ])->assertOk();

        $this->assertSame('舊名稱', $row->refresh()->course_name);
        $this->assertSame('2026-12-01', $row->end_date->toDateString());
        $this->assertSame('新名稱', CourseSchedule::query()->whereKeyNot($row->id)->sole()->course_name);
    }

    /** #4 教室仍有進行中的長期借用時不可刪除 */
    public function test_4_classroom_with_active_long_term_borrowing_cannot_be_deleted(): void
    {
        $active = Classroom::factory()->create(['code' => 'BGC101']);
        $this->schedule($active, 'manual', 3, '2026-11-01', '2027-01-31');
        $this->delete(route('admin.rooms.destroy', $active))->assertSessionHasErrors('classroom');
        $this->assertNotSoftDeleted($active);

        // 只有已結束的長期借用：可以刪除
        $ended = Classroom::factory()->create(['code' => 'BGC102']);
        $this->schedule($ended, 'manual', 3, '2026-09-01', '2026-11-30');
        $this->delete(route('admin.rooms.destroy', $ended))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($ended);
    }

    /** #5 跨日紀錄不能只送出部分資料列來修改或刪除 */
    public function test_5_cross_day_record_cannot_be_changed_partially(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $wed = $this->schedule($room, 'manual', 3, '2026-12-07', '2027-01-31');
        $fri = $this->schedule($room, 'manual', 5, '2026-12-07', '2027-01-31');

        $this->patchJson(route('admin.longTermBorrowing.records.update'), [
            'schedule_ids' => [$wed->id],
            'classroom_id' => $room->id,
            'teacher_name' => '王老師',
            'course_name' => '社團',
            'start_date' => '2026-12-07',
            'end_date' => '2027-01-31',
            'slots_by_day' => ['3' => [$this->slot2->id]],
        ])->assertStatus(422);
        $this->deleteJson(route('admin.longTermBorrowing.records.destroy'), ['schedule_ids' => [$wed->id]])->assertStatus(422);
        $this->assertModelExists($wed);
        $this->assertModelExists($fri);

        // 單列撤回端點也以整筆為單位
        $this->deleteJson(route('admin.longTermBorrowing.manual.revoke', $wed))->assertOk();
        $this->assertModelMissing($wed);
        $this->assertModelMissing($fri);
    }

    /** #7 篩選欄位收到陣列時不會 500 */
    public function test_7_array_filters_do_not_crash_list_pages(): void
    {
        $query = '?status[]=x&search[]=y&building[]=z&flag[]=a&date[]=b';
        foreach (['dashboard', 'bookings', 'reviews', 'borrowing-records', 'rooms', 'users'] as $page) {
            $this->get("/admin/{$page}{$query}")->assertOk();
        }
    }

    /** #8 停權日期只接受日期，存為當天結束；#14 重送相同內容不會重複新增 */
    public function test_8_and_14_blacklist_date_and_duplicate_submission(): void
    {
        $borrower = Borrower::factory()->create();
        $reason = BlacklistReason::factory()->create(['reason' => '逾時']);
        $payload = ['identity_code' => $borrower->identity_code, 'reason_ids' => [$reason->id]];

        $this->post(route('admin.users.blacklist.store'), $payload + ['banned_until' => '2027-01-01 10:00:00'])
            ->assertSessionHasErrors('banned_until');
        $this->assertDatabaseCount('blacklists', 0);

        $this->post(route('admin.users.blacklist.store'), $payload + ['banned_until' => '2027-01-01'])->assertSessionHasNoErrors();
        $this->post(route('admin.users.blacklist.store'), $payload + ['banned_until' => '2027-01-01'])->assertSessionHasNoErrors();

        $blacklist = Blacklist::query()->sole();
        $this->assertSame('2027-01-01 23:59:59', $blacklist->banned_until->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('blacklist_details', 1);
    }

    /** #10 日期區間有交集、但交集內沒有該星期時不算衝突 */
    public function test_10_overlap_without_shared_weekday_is_not_a_conflict(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        // 週三的課只到 12-08，期間內最後一個週三是 12-02
        $this->schedule($room, 'manual', 3, '2026-11-01', '2026-12-08');

        $query = [
            'classroom_id' => $room->id,
            'day_of_week' => [3],
            'start_date' => '2026-12-03',
            'end_date' => '2026-12-31',
            'periods' => [1],
        ];
        $this->postJson(route('admin.longTermBorrowing.manual.conflicts'), $query)
            ->assertOk()->assertJsonCount(0, 'conflicts');

        // 交集內有週三：仍為衝突
        $this->postJson(route('admin.longTermBorrowing.manual.conflicts'), ['start_date' => '2026-12-02'] + $query)
            ->assertOk()->assertJsonCount(1, 'conflicts');
    }

    /** #11 所選星期在期間內沒有任何一天時不可新增 */
    public function test_11_long_term_borrowing_without_any_occurrence_is_rejected(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);

        $this->post(route('admin.longTermBorrowing.manual'), [
            'classroom_id' => $room->id,
            'teacher_name' => '王老師',
            'day_of_week' => [3],
            'start_date' => '2026-12-08', // 週二
            'end_date' => '2026-12-08',
            'periods' => [1],
            'periods_by_day' => ['3' => [1]],
        ])->assertSessionHasErrors('periods');

        $this->assertDatabaseCount('course_schedules', 0);
    }

    /** #12 衝突處理指定不存在的申請時不回報成功 */
    public function test_12_resolving_a_missing_booking_reports_failure(): void
    {
        $this->postJson(route('admin.longTermBorrowing.manual.resolveConflict'), [
            'action' => 'override_with_long_term',
            'booking_id' => 999999,
        ])->assertStatus(422);
    }

    /** #13 重送核准不改寫原核准時間 */
    public function test_13_reapproving_keeps_the_original_approval_time(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $booking = Booking::query()->create([
            'borrower_id' => Borrower::factory()->create()->id,
            'classroom_id' => $room->id,
            'reason' => '社團',
            'teacher' => '李老師',
            'status_enum' => Booking::STATUS_PENDING,
            'level' => Booking::levelForStatus(Booking::STATUS_PENDING),
        ]);
        $booking->bookingDates()->create(['date' => '2026-12-10'])->timeSlots()->sync([$this->slot1->id]);

        $this->patch(route('admin.bookings.updateStatus', $booking), ['status' => 1])->assertSessionHasNoErrors();
        $approvedAt = (string) $booking->refresh()->approved_at;
        $this->assertNotSame('', $approvedAt);

        $this->travel(2)->hours();
        $this->patch(route('admin.bookings.updateStatus', $booking), ['status' => 1])->assertSessionHasNoErrors();

        $this->assertSame($approvedAt, (string) $booking->refresh()->approved_at);
        $this->assertSame(Booking::STATUS_APPROVED, $booking->status_enum);
    }

    private function schedule(Classroom $room, string $type, int $day, string $start, string $end, string $course = '社團'): CourseSchedule
    {
        $schedule = CourseSchedule::query()->create([
            'classroom_id' => $room->id,
            'course_name' => $course,
            'teacher_name' => '王老師',
            'day_of_week' => $day,
            'type' => $type,
            'start_date' => $start,
            'end_date' => $end,
        ]);
        $schedule->timeSlots()->sync([$this->slot1->id]);

        return $schedule;
    }

    /** @return array{0:string,1:string} */
    private function range(CourseSchedule $row): array
    {
        return [$row->start_date->toDateString(), $row->end_date->toDateString()];
    }
}
