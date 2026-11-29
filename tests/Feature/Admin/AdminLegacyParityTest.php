<?php

namespace Tests\Feature\Admin;

use App\Models\Blacklist;
use App\Models\BlacklistReason;
use App\Models\Booking;
use App\Models\Borrower;
use App\Models\Classroom;
use App\Models\CourseSchedule;
use App\Models\Manager;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Services\BookingSlotLockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 舊版管理後台功能在新版的對應：數據統計、黑名單教室、批次核准、申請單查詢條件。
 */
class AdminLegacyParityTest extends TestCase
{
    use RefreshDatabase;

    private Manager $admin;

    private TimeSlot $slot;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->admin = Manager::query()->forceCreate([
            'username' => 'parity_admin',
            'password' => Hash::make('secret123'),
            'name' => 'Parity Admin',
            'email' => 'parity-admin@example.com',
        ]);
        $this->slot = TimeSlot::factory()->create(['name' => '3', 'start_time' => '10:10:00', 'end_time' => '11:00:00']);
    }

    public function test_statistics_page_reports_borrow_problem_and_perfect_rate_per_room(): void
    {
        $semester = Semester::query()->create([
            'academic_year' => 115,
            'semester' => 1,
            'start_date' => now()->subDays(20)->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
        ]);

        $roomA = Classroom::factory()->create(['code' => 'BGC101']);
        $roomB = Classroom::factory()->create(['code' => 'BGC102']);

        $this->createBooking($roomA, 'approved', now()->addDay()->toDateString());
        $this->createBooking($roomA, 'pending', now()->addDays(2)->toDateString());
        $this->createBooking($roomA, 'rejected', now()->addDays(3)->toDateString());
        $this->createBooking($roomB, 'approved', now()->addDay()->toDateString());

        $reasonDoor = BlacklistReason::factory()->create(['reason' => '大門未鎖']);
        $reasonLight = BlacklistReason::factory()->create(['reason' => '電燈未關']);

        $this->createBlacklist($roomA, [$reasonDoor->id, $reasonLight->id]);
        $this->createBlacklist(null, [$reasonDoor->id]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.statistics'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Statistics')
                ->where('stats.semester.id', $semester->id)
                ->where('stats.rooms.0.code', 'BGC101')
                ->where('stats.rooms.0.borrow_count', 2)
                ->where('stats.rooms.0.problem_count', 1)
                ->where('stats.rooms.0.perfect_rate', 50)
                ->where('stats.rooms.0.problems_by_reason', [1, 1])
                ->where('stats.rooms.1.borrow_count', 1)
                ->where('stats.rooms.1.perfect_rate', 100)
                ->where('stats.reasons.0.count', 2)
                ->where('stats.reasons.1.count', 1)
                ->where('stats.unassigned_problem_count', 1)
                ->where('stats.slots.0.count', 3));
    }

    public function test_statistics_page_works_without_any_semester(): void
    {
        Classroom::factory()->create(['code' => 'BGC101']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.statistics'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.semester', null)
                ->where('stats.rooms.0.perfect_rate', null));
    }

    public function test_blacklist_can_record_the_classroom_where_the_problem_happened(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC305']);
        $borrower = Borrower::factory()->create(['identity_code' => 'B7654321']);
        $reason = BlacklistReason::factory()->create(['reason' => '設備損壞']);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.users.blacklist.store'), [
                'identity_code' => $borrower->identity_code,
                'classroom_id' => $room->id,
                'reason_ids' => [$reason->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('blacklists', ['borrower_id' => $borrower->id, 'classroom_id' => $room->id]);

        $this->get(route('admin.users'))
            ->assertInertia(fn (Assert $page) => $page->where('blacklists.data.0.classroom_code', 'BGC305'));
    }

    public function test_batch_approve_only_touches_pending_bookings(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $pendingA = $this->createBooking($room, 'pending', now()->addDays(2)->toDateString());
        $pendingB = $this->createBooking($room, 'pending', now()->addDays(3)->toDateString());
        $rejected = $this->createBooking($room, 'rejected', now()->addDays(4)->toDateString());

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.bookings.batchStatus'), [
                'ids' => [$pendingA->id, $pendingB->id, $rejected->id],
                'status' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Booking::STATUS_APPROVED, $pendingA->fresh()->status_enum);
        $this->assertSame(Booking::STATUS_APPROVED, $pendingB->fresh()->status_enum);
        $this->assertSame(Booking::STATUS_REJECTED, $rejected->fresh()->status_enum);
    }

    public function test_batch_status_only_supports_approval(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $pending = $this->createBooking($room, 'pending', now()->addDays(2)->toDateString());

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.bookings.batchStatus'), ['ids' => [$pending->id], 'status' => 2])
            ->assertSessionHasErrors('status');

        $this->assertSame(Booking::STATUS_PENDING, $pending->fresh()->status_enum);
    }

    public function test_booking_list_filters_by_usage_date_and_phone(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $target = $this->createBooking($room, 'approved', '2026-12-10', ['phone' => '0911222333']);
        $this->createBooking($room, 'approved', '2026-12-11', ['phone' => '0999888777']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.bookings', ['status' => 'all', 'date' => '2026-12-10']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.date', '2026-12-10')
                ->has('bookings.data', 1)
                ->where('bookings.data.0.id', $target->id));

        $this->get(route('admin.bookings', ['status' => 'all', 'search' => '0911222']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('bookings.data', 1)
                ->where('bookings.data.0.id', $target->id));
    }

    public function test_long_term_occupancy_query_returns_courses_and_short_term_bookings_for_whole_week(): void
    {
        $room = Classroom::factory()->create(['code' => 'BGC101']);
        $courseEnd = now()->addMonths(3)->toDateString();
        $bookingDate = now()->addDays(3);
        $this->createBooking($room, 'pending', $bookingDate->toDateString());

        $course = CourseSchedule::query()->create([
            'classroom_id' => $room->id,
            'course_name' => '資料結構',
            'teacher_name' => '王老師',
            'day_of_week' => 1,
            'type' => 'course',
            'start_date' => now()->subDays(20)->toDateString(),
            'end_date' => $courseEnd,
        ]);
        $course->timeSlots()->sync([$this->slot->id]);

        // 與前端 useLongTermOccupancy 相同的查詢方式：整週、所有節次
        $allDays = [1, 2, 3, 4, 5, 6, 7];
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson(route('admin.longTermBorrowing.manual.conflicts'), [
                'classroom_id' => $room->id,
                'day_of_week' => $allDays,
                'start_date' => now()->toDateString(),
                'end_date' => $courseEnd,
                'periods' => [1],
                'periods_by_day' => array_fill_keys(array_map('strval', $allDays), [1]),
            ])
            ->assertOk();

        $kinds = collect($response->json('conflicts'))->pluck('conflict_kind')->all();
        $this->assertContains('schedule', $kinds);
        $this->assertContains('short_term_pending', $kinds);

        $shortTerm = collect($response->json('conflicts'))->firstWhere('conflict_kind', 'short_term_pending');
        $this->assertSame($bookingDate->dayOfWeekIso, $shortTerm['conflict_slots'][0]['day_of_week']);
        $this->assertSame(1, $shortTerm['conflict_slots'][0]['period']);
    }

    /**
     * @param  array<string, mixed>  $borrowerAttributes
     */
    private function createBooking(Classroom $classroom, string $status, string $date, array $borrowerAttributes = []): Booking
    {
        $booking = Booking::query()->create([
            'borrower_id' => Borrower::factory()->create($borrowerAttributes + ['email' => fake()->unique()->safeEmail()])->id,
            'classroom_id' => $classroom->id,
            'reason' => '社團活動',
            'teacher' => '李老師',
            'status_enum' => $status,
            'level' => Booking::levelForStatus($status),
        ]);

        $bookingDate = $booking->bookingDates()->create(['date' => $date]);
        $bookingDate->timeSlots()->sync([$this->slot->id]);

        app(BookingSlotLockService::class)->syncForBooking($booking);

        return $booking->fresh();
    }

    /**
     * @param  array<int, int>  $reasonIds
     */
    private function createBlacklist(?Classroom $classroom, array $reasonIds): Blacklist
    {
        $blacklist = Blacklist::query()->create([
            'borrower_id' => Borrower::factory()->create()->id,
            'classroom_id' => $classroom?->id,
            'banned_until' => now()->addMonth(),
        ]);
        $blacklist->blacklistDetails()->createMany(array_map(fn ($id) => ['reason_id' => $id], $reasonIds));

        return $blacklist;
    }
}
