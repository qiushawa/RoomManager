<?php

namespace Tests\Feature\Admin;

use App\Mail\BookingStatusUpdated;
use App\Models\Booking;
use App\Models\Borrower;
use App\Models\Classroom;
use App\Models\CourseSchedule;
use App\Models\Manager;
use App\Models\TimeSlot;
use App\Services\BookingSlotLockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminBookingWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private Manager $admin;

    private TimeSlot $slot;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->admin = Manager::query()->forceCreate([
            'username' => 'workspace_admin',
            'password' => Hash::make('secret123'),
            'name' => 'Workspace Admin',
            'email' => 'workspace-admin@example.com',
        ]);
        $this->slot = TimeSlot::factory()->create(['name' => '3', 'start_time' => '10:10:00', 'end_time' => '11:00:00']);
    }

    public function test_dashboard_defaults_to_pending_and_reports_summary(): void
    {
        $this->createBooking('BGC201', 'pending');
        $this->createBooking('BGC202', 'approved', now()->toDateString());
        $this->createBooking('BGC203', 'rejected');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('filters.status', 'pending')
                ->has('bookings.data', 1)
                ->where('bookings.data.0.status_enum', 'pending')
                ->where('bookings.data.0.classroom.building', '綜三館')
                ->where('summary.pending', 1)
                ->where('summary.today', 1)
                ->where('summary.conflict', 0)
                ->has('buildings', count(config('school.buildings')))
                ->has('periods', 1)
                ->where('periods.0.code', '3')
                ->has('periods.0.start_time'));
    }

    public function test_pending_booking_overlapping_course_is_flagged_as_conflict(): void
    {
        $date = now()->addDays(3);
        $conflicting = $this->createBooking('BGC201', 'pending', $date->toDateString());
        $this->createBooking('BGC202', 'pending', $date->toDateString());

        $course = CourseSchedule::query()->create([
            'classroom_id' => $conflicting->classroom_id,
            'course_name' => '資料結構',
            'teacher_name' => '王老師',
            'day_of_week' => $date->dayOfWeekIso,
            'type' => 'course',
            // 課程生效期間只看自身起訖日（不需要學期）
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
        ]);
        $course->timeSlots()->sync([$this->slot->id]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.dashboard', ['flag' => 'conflict']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.conflict', 1)
                ->where('filters.flag', 'conflict')
                ->has('bookings.data', 1)
                ->where('bookings.data.0.id', $conflicting->id)
                ->where('bookings.data.0.conflicts.0.type', 'course')
                ->where('bookings.data.0.conflicts.0.title', '資料結構'));
    }

    public function test_building_and_status_filters_narrow_the_list(): void
    {
        $this->createBooking('BGC201', 'approved');
        $aia = $this->createBooking('AIA301', 'approved');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.dashboard', ['status' => 'approved', 'building' => 'AIA']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.building', 'AIA')
                ->has('bookings.data', 1)
                ->where('bookings.data.0.id', $aia->id));
    }

    public function test_reject_stores_reason_and_approve_clears_it(): void
    {
        $booking = $this->createBooking('BGC201', 'pending');

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.bookings.updateStatus', $booking), ['status' => 2, 'reason' => '  時段已有其他安排 '])
            ->assertRedirect();

        $booking->refresh();
        $this->assertSame(Booking::STATUS_REJECTED, $booking->status_enum);
        $this->assertSame('時段已有其他安排', $booking->rejection_reason);
        Mail::assertQueued(BookingStatusUpdated::class);

        $this->patch(route('admin.bookings.updateStatus', $booking), ['status' => 1])->assertRedirect();

        $booking->refresh();
        $this->assertSame(Booking::STATUS_APPROVED, $booking->status_enum);
        $this->assertNull($booking->rejection_reason);
    }

    public function test_reapproving_booking_whose_slot_was_taken_returns_error_instead_of_crashing(): void
    {
        $date = now()->addDays(2)->toDateString();
        $rejected = $this->createBooking('BGC201', 'rejected', $date);
        $this->createBooking('BGC201', 'approved', $date, $rejected->classroom);

        $this->actingAs($this->admin, 'admin')
            ->from(route('admin.dashboard'))
            ->patch(route('admin.bookings.updateStatus', $rejected), ['status' => 1])
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('error');

        $this->assertSame(Booking::STATUS_REJECTED, $rejected->fresh()->status_enum);
    }

    public function test_rejection_reason_is_length_limited(): void
    {
        $booking = $this->createBooking('BGC201', 'pending');

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.bookings.updateStatus', $booking), ['status' => 2, 'reason' => str_repeat('長', 501)])
            ->assertSessionHasErrors('reason');

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status_enum);
    }

    public function test_occupancy_returns_whole_week_of_other_bookings_excluding_itself(): void
    {
        // 2026-12-02 為週三，所在週為 11-30（一）至 12-06（日）
        $viewed = $this->createBooking('E301', Booking::STATUS_PENDING, '2026-12-02');
        $classroom = $viewed->classroom;
        $other = $this->createBooking('E301', Booking::STATUS_APPROVED, '2026-12-04', $classroom);
        $this->createBooking('E301', Booking::STATUS_APPROVED, '2026-12-09', $classroom); // 下一週，不應出現

        $response = $this->actingAs($this->admin, 'admin')
            ->getJson("/admin/bookings/{$viewed->id}/occupancy?week_start=2026-12-02")
            ->assertOk()
            ->assertJsonPath('week_start', '2026-11-30')
            ->assertJsonPath('occupied.2026-12-04.3.status', 'approved')
            // 後台附上來源紀錄 id，供節次表點選跳轉
            ->assertJsonPath('occupied.2026-12-04.3.booking_id', $other->id);

        $occupied = $response->json('occupied');
        $this->assertArrayNotHasKey('2026-12-02', $occupied, '檢視的申請本身不應被算成佔用');
        $this->assertArrayNotHasKey('2026-12-09', $occupied);
    }

    public function test_single_booking_can_be_fetched_regardless_of_list_filters(): void
    {
        $booking = $this->createBooking('E303', Booking::STATUS_APPROVED, '2026-12-04');

        $this->actingAs($this->admin, 'admin')
            ->getJson("/admin/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('booking.id', $booking->id)
            ->assertJsonPath('booking.status_enum', Booking::STATUS_APPROVED)
            ->assertJsonPath('booking.classroom.code', 'E303');

        $this->actingAs($this->admin, 'admin')->getJson('/admin/bookings/999999')->assertNotFound();
    }

    public function test_public_occupancy_does_not_expose_record_ids(): void
    {
        $booking = $this->createBooking('E304', Booking::STATUS_APPROVED, '2026-12-04');

        $occupied = app(\App\Services\RoomAvailabilityService::class)->getOccupiedData(
            $booking->classroom_id,
            \Illuminate\Support\Carbon::parse('2026-11-30'),
            \Illuminate\Support\Carbon::parse('2026-12-06'),
        );

        $this->assertSame('approved', $occupied['2026-12-04']['3']['status']);
        $this->assertArrayNotHasKey('booking_id', $occupied['2026-12-04']['3']);
    }

    public function test_occupancy_requires_valid_week_start(): void
    {
        $booking = $this->createBooking('E302', Booking::STATUS_PENDING);

        $this->actingAs($this->admin, 'admin')
            ->getJson("/admin/bookings/{$booking->id}/occupancy?week_start=not-a-date")
            ->assertStatus(422);
    }

    private function createBooking(string $classroomCode, string $status, ?string $date = null, ?Classroom $classroom = null): Booking
    {
        $classroom ??= Classroom::factory()->create(['code' => $classroomCode]);

        $booking = Booking::query()->create([
            'borrower_id' => Borrower::factory()->create(['email' => fake()->unique()->safeEmail()])->id,
            'classroom_id' => $classroom->id,
            'reason' => '社團活動',
            'teacher' => '李老師',
            'status_enum' => $status,
            'level' => Booking::levelForStatus($status),
        ]);

        $bookingDate = $booking->bookingDates()->create(['date' => $date ?? now()->addDays(2)->toDateString()]);
        $bookingDate->timeSlots()->sync([$this->slot->id]);

        app(BookingSlotLockService::class)->syncForBooking($booking);

        return $booking->fresh(['bookingDates.timeSlots']);
    }
}
