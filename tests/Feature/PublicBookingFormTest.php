<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Classroom;
use App\Models\TimeSlot;
use App\Services\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * 前台借用頁：頁面資料與申請表單的欄位規則（與前端表單一致）。
 */
class PublicBookingFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_provides_booking_rules(): void
    {
        app(SystemSettings::class)->setBookingRules(['min_advance_days' => 3, 'max_days' => 5, 'max_slots' => 20]);

        $this->get(route('home.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Home')
                ->where('bookingRules', ['min_advance_days' => 3, 'max_days' => 5, 'max_slots' => 20]));
    }

    public function test_guide_page_is_served_with_booking_rules(): void
    {
        app(SystemSettings::class)->setBookingRules(['min_advance_days' => 2, 'max_days' => 1, 'max_slots' => 0]);

        $this->get(route('home.guide'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Guide')
                ->where('bookingRules.min_advance_days', 2)
                ->where('bookingRules.max_days', 1));
    }

    public function test_required_fields_match_the_form(): void
    {
        Mail::fake();
        $payload = $this->payload();

        // 電話、事由、指導老師皆為必填
        foreach (['phone', 'reason', 'teacher'] as $field) {
            $this->post(route('home.store'), array_replace_recursive($payload, ['applicant' => [$field => '']]))
                ->assertSessionHasErrors("applicant.{$field}");
        }

        // 電話允許連字號，但不能有其他文字
        $this->post(route('home.store'), array_replace_recursive($payload, ['applicant' => ['phone' => '0912-abc']]))
            ->assertSessionHasErrors('applicant.phone');
        $this->assertDatabaseCount('bookings', 0);

        // 超過 10 碼數字
        $this->post(route('home.store'), array_replace_recursive($payload, ['applicant' => ['phone' => '0912-345-6789']]))
            ->assertSessionHasErrors('applicant.phone');

        // 連字號會被去除，只存數字（電話欄位長度 10）
        $this->post(route('home.store'), array_replace_recursive($payload, ['applicant' => ['phone' => '0912-345-678']]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::query()->count());
        $this->assertDatabaseHas('borrowers', ['identity_code' => 'A1234567', 'phone' => '0912345678']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $classroom = Classroom::factory()->create(['code' => 'BGC101']);
        $slot = TimeSlot::factory()->create(['name' => '1', 'start_time' => '08:10:00', 'end_time' => '09:00:00']);

        return [
            'classroom_id' => $classroom->id,
            'classroom_code' => $classroom->code,
            'selections' => [
                ['date' => now()->addDays(10)->toDateString(), 'time_slot_ids' => [$slot->id]],
            ],
            'applicant' => [
                'name' => '王小明',
                'identity_code' => 'A1234567',
                'email' => 'student@example.com',
                'phone' => '0912345678',
                'department' => '資訊工程系',
                'teacher' => '王老師',
                'reason' => '專題討論',
            ],
        ];
    }
}
