<?php

namespace Tests\Feature\Admin;

use App\Mail\AdminBookingSubmitted;
use App\Mail\BookingStatusUpdated;
use App\Mail\BookingSubmitted;
use App\Models\Booking;
use App\Services\Mail\MailTemplates;
use App\Models\Blacklist;
use App\Models\BlacklistReason;
use App\Models\Borrower;
use App\Models\Classroom;
use App\Models\Manager;
use App\Models\TimeSlot;
use App\Services\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Manager $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->admin = Manager::query()->forceCreate([
            'username' => 'settings_admin',
            'password' => Hash::make('secret123'),
            'name' => 'Settings Admin',
            'email' => 'settings-admin@example.com',
        ]);
    }

    public function test_settings_page_falls_back_to_env_and_config_until_saved(): void
    {
        config(['mail.admin_to' => 'office@example.com, second@example.com']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings')
                ->where('systemSettings.admin_emails', ['office@example.com', 'second@example.com'])
                ->where('systemSettings.booking_rules', ['min_advance_days' => 0, 'max_days' => 0, 'max_slots' => 0])
                ->where('systemSettings.blacklist_default.mode', 'semester_end')
                ->has('systemSettings.buildings', count(config('school.buildings'))));
    }

    public function test_admin_notification_emails_receive_new_booking_mail(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload(['admin_emails' => ['Room@Example.com', 'duty@example.com']]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(['room@example.com', 'duty@example.com'], app(SystemSettings::class)->adminNotificationEmails());

        [$classroom, $slots] = $this->classroomWithSlots(1);
        $this->postBooking($classroom, [[now()->addDays(3)->toDateString(), [$slots[0]->id]]])->assertSessionHasNoErrors();

        Mail::assertQueued(AdminBookingSubmitted::class, fn (AdminBookingSubmitted $mail) => $mail->hasTo('room@example.com') && $mail->hasTo('duty@example.com'));
    }

    public function test_clearing_admin_emails_stops_admin_mail(): void
    {
        config(['mail.admin_to' => 'office@example.com']);

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload(['admin_emails' => []]))
            ->assertSessionHasNoErrors();

        [$classroom, $slots] = $this->classroomWithSlots(1);
        $this->postBooking($classroom, [[now()->addDays(3)->toDateString(), [$slots[0]->id]]])->assertSessionHasNoErrors();

        Mail::assertNotQueued(AdminBookingSubmitted::class);
    }

    public function test_invalid_admin_email_is_rejected(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload(['admin_emails' => ['not-an-email']]))
            ->assertSessionHasErrors('admin_emails.0');
    }

    public function test_booking_rules_limit_advance_days_day_count_and_slot_count(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload(['booking_rules' => ['min_advance_days' => 2, 'max_days' => 2, 'max_slots' => 3]]))
            ->assertSessionHasNoErrors();

        [$classroom, $slots] = $this->classroomWithSlots(3);
        $day = fn (int $offset) => now()->addDays($offset)->toDateString();

        // 太晚申請：明天的日期，但需提前 2 天
        $this->postBooking($classroom, [[$day(1), [$slots[0]->id]]])->assertSessionHasErrors('selections');

        // 天數超過
        $this->postBooking($classroom, [
            [$day(3), [$slots[0]->id]],
            [$day(4), [$slots[0]->id]],
            [$day(5), [$slots[0]->id]],
        ])->assertSessionHasErrors('selections');

        // 節數超過（跨日累計 4 節）
        $this->postBooking($classroom, [
            [$day(3), [$slots[0]->id, $slots[1]->id]],
            [$day(4), [$slots[0]->id, $slots[1]->id]],
        ])->assertSessionHasErrors('selections');

        // 符合規則：2 天、3 節、提前 3 天
        $this->postBooking($classroom, [
            [$day(3), [$slots[0]->id, $slots[1]->id]],
            [$day(4), [$slots[2]->id]],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_blacklist_default_can_be_a_fixed_number_of_days(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload(['blacklist_default' => ['mode' => 'days', 'days' => 14]]))
            ->assertSessionHasNoErrors();

        $borrower = Borrower::factory()->create(['identity_code' => 'B1122334']);
        $reason = BlacklistReason::factory()->create(['reason' => '未依規定歸還']);

        $this->get(route('admin.users'))
            ->assertInertia(fn (Assert $page) => $page->where('defaultBannedUntil', now()->addDays(14)->toDateString()));

        $this->post(route('admin.users.blacklist.store'), [
            'identity_code' => $borrower->identity_code,
            'reason_ids' => [$reason->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            now()->addDays(14)->toDateString(),
            Blacklist::query()->where('borrower_id', $borrower->id)->first()->banned_until->toDateString(),
        );
    }

    public function test_blacklist_days_required_when_mode_is_days(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload(['blacklist_default' => ['mode' => 'days']]))
            ->assertSessionHasErrors('blacklist_default.days');
    }

    public function test_buildings_setting_only_takes_code_and_name_and_derives_the_rest(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload([
                'buildings' => [
                    // 多送的欄位會被忽略
                    ['code' => 'bnb', 'label' => '新大樓', 'match_prefixes' => ['ZZZ'], 'category' => 'Q'],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame([[
            'code' => 'BNB',
            'match_prefixes' => ['BNB', 'NB'],
            'category' => 'B',
            'building' => 'NB',
            'label' => '新大樓',
            'home_name' => '新大樓 BNB',
        ]], app(SystemSettings::class)->buildings());

        $this->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('buildings', 1)
                ->where('buildings.0.code', 'BNB'));
    }

    public function test_derived_fields_match_the_original_config(): void
    {
        // 預設館別經推導後應與 config/school.php 完全相同，部署後行為不變
        $this->assertEquals(config('school.buildings'), app(SystemSettings::class)->buildings());
    }

    public function test_building_code_must_start_with_a_letter_and_be_unique(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload([
                'buildings' => [
                    ['code' => 'BAA', 'label' => 'A'],
                    ['code' => 'baa', 'label' => 'B'],
                    ['code' => '1X', 'label' => 'C'],
                    ['code' => 'B', 'label' => 'D'],
                ],
            ]))
            ->assertSessionHasErrors(['buildings.1.code', 'buildings.2.code', 'buildings.3.code']);
    }

    public function test_invalid_field_saves_nothing(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload([
                'admin_emails' => ['ok@example.com'],
                'buildings' => [['code' => '', 'label' => '']],
            ]))
            ->assertSessionHasErrors('buildings.0.code');

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_mails_default_to_the_old_system_wording_in_a_single_plain_layout(): void
    {
        [$classroom, $slots] = $this->classroomWithSlots(2);
        $date = now()->addDays(3)->toDateString();
        $this->postBooking($classroom, [[$date, [$slots[0]->id, $slots[1]->id]]])->assertSessionHasNoErrors();
        $classroomLabel = trim($classroom->code.' '.$classroom->name);

        // 舊版「教室申請單」：寄給管理員
        $booking = Booking::query()->with(['borrower', 'classroom', 'bookingDates.timeSlots'])->sole();
        $admin = new AdminBookingSubmitted($booking);
        $html = $admin->render();
        $this->assertSame('教室申請單', $admin->envelope()->subject);
        $this->assertStringContainsString('已收到借用 <strong>'.e($classroomLabel).'</strong> 的申請單', $html);
        $this->assertHasRow($html, '學號', 'B7777777');
        $this->assertHasRow($html, '指導老師', '王老師');
        $this->assertHasRow($html, '日期', $date);   // 預設日期格式 Y-m-d
        $this->assertHasRow($html, '節次', '1、2');
        // 樸素版面：不使用 Laravel 郵件元件、不使用彩色
        $this->assertStringNotContainsString('x-mail', $html);
        $this->assertStringNotContainsString('color: red', $html);

        // 舊版「教室借用申請-審核結果」
        $booking->forceFill(['status_enum' => Booking::STATUS_REJECTED, 'rejection_reason' => '時段已有活動'])->save();
        $status = new BookingStatusUpdated($booking->fresh(['borrower', 'classroom', 'bookingDates.timeSlots']));
        $html = $status->render();
        $this->assertSame('教室借用申請-審核結果', $status->envelope()->subject);
        $this->assertStringContainsString('審核結果：<strong>不通過</strong>', $html);
        $this->assertHasRow($html, '原因', '時段已有活動');
        $this->assertStringContainsString('本信件由系統自動發送，請勿回覆！', $html);

        // 申請已送出（舊版沒有，依舊版風格）：含取消申請連結
        Mail::assertQueued(BookingSubmitted::class, function (BookingSubmitted $mail) {
            $html = $mail->render();

            return $mail->envelope()->subject === '教室借用申請-已送出'
                && str_contains($html, '已收到您的教室借用申請')
                && str_contains($html, '>取消申請</a>');
        });
    }

    public function test_cross_day_booking_lists_each_day_and_total(): void
    {
        [$classroom, $slots] = $this->classroomWithSlots(2);
        $first = now()->addDays(3)->toDateString();
        $second = now()->addDays(4)->toDateString();
        $this->postBooking($classroom, [
            [$first, [$slots[0]->id]],
            [$second, [$slots[0]->id, $slots[1]->id]],
        ])->assertSessionHasNoErrors();

        $html = (new AdminBookingSubmitted(Booking::query()->sole()))->render();
        $this->assertHasRow($html, '日期', "{$first}　1");
        $this->assertHasRow($html, '', "{$second}　1、2");
        $this->assertHasRow($html, '合計', '共 2 天、3 節');
    }

    public function test_edited_mail_content_placeholders_and_format_are_used_when_sending(): void
    {
        $templates = MailTemplates::defaults();
        $templates[MailTemplates::BOOKING_SUBMITTED] = [
            'subject' => '已收到 {申請人} 的 {教室} 申請',
            'heading' => '感謝申請',
            'intro' => "{申請人} 你好，共 {節數} 節。\n\n<script>alert(1)</script>",
            'outro' => "- 第一點\n- 第二點",
            'button' => '撤回申請',
        ];

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload([
                'mail_templates' => $templates,
                'mail_format' => ['date_format' => 'Y年m月d日'],
            ]))
            ->assertSessionHasNoErrors();

        [$classroom, $slots] = $this->classroomWithSlots(2);
        $date = now()->addDays(3);
        $this->postBooking($classroom, [[$date->toDateString(), [$slots[0]->id, $slots[1]->id]]])->assertSessionHasNoErrors();

        Mail::assertQueued(BookingSubmitted::class, function (BookingSubmitted $mail) use ($date) {
            $html = $mail->render();

            return $mail->envelope()->subject === '已收到 規則測試 的 '.trim($mail->booking->classroom->code.' '.$mail->booking->classroom->name).' 申請'
                && str_contains($html, '感謝申請')
                && str_contains($html, '規則測試 你好，共 2 節。')
                && str_contains($html, '撤回申請')
                && preg_match('#<li[^>]*>第一點</li>#', $html) === 1     // 條列
                && str_contains($html, $date->format('Y年m月d日'))         // 日期格式
                && ! str_contains($html, '<script>alert(1)</script>');    // 內文跳脫 HTML
        });
    }

    public function test_status_mail_subject_uses_result_placeholder(): void
    {
        $templates = MailTemplates::defaults();
        $templates[MailTemplates::BOOKING_STATUS]['subject'] = '審核{審核結果}：{教室}';

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload(['mail_templates' => $templates]))
            ->assertSessionHasNoErrors();

        [$classroom, $slots] = $this->classroomWithSlots(1);
        $this->postBooking($classroom, [[now()->addDays(3)->toDateString(), [$slots[0]->id]]]);
        $booking = Booking::query()->sole();

        $this->patch(route('admin.bookings.updateStatus', $booking), ['status' => 1]);

        Mail::assertQueued(BookingStatusUpdated::class, fn (BookingStatusUpdated $mail) => str_starts_with($mail->envelope()->subject, '審核已通過：BGC201'));
    }

    public function test_empty_subject_is_rejected(): void
    {
        $templates = MailTemplates::defaults();
        $templates[MailTemplates::ADMIN_SUBMITTED]['subject'] = '';

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.settings.update'), $this->settingsPayload(['mail_templates' => $templates]))
            ->assertSessionHasErrors('mail_templates.admin_submitted.subject');
    }

    public function test_mail_preview_renders_unsaved_content_with_sample_booking(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson(route('admin.settings.mailPreview'), [
                'type' => MailTemplates::BOOKING_STATUS,
                'template' => ['subject' => '結果：{審核結果}', 'heading' => '預覽標題', 'intro' => '哈囉 {申請人}', 'outro' => '', 'button' => ''],
                'format' => ['date_format' => 'Y/m/d'],
            ])
            ->assertOk()
            ->assertJsonPath('subject', '結果：已通過');

        $html = $response->json('html');
        $this->assertStringContainsString('預覽標題：<strong>通過</strong>', $html);
        $this->assertStringContainsString('哈囉 王小明', $html);
        $this->assertStringContainsString(now()->addWeek()->startOfWeek()->format('Y/m/d'), $html);
        $this->assertDatabaseCount('bookings', 0);
    }

    /**
     * 郵件資料列：左欄標籤、右欄內容。
     */
    private function assertHasRow(string $html, string $label, string $value): void
    {
        $pattern = '#>'.preg_quote(e($label), '#').'</td>\s*<td[^>]*>'.preg_quote(e($value), '#').'</td>#u';
        $this->assertMatchesRegularExpression($pattern, $html, "找不到資料列「{$label}：{$value}」");
    }

    /**
     * 一次儲存的完整設定內容（預設值），測試只覆寫需要的部分。
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function settingsPayload(array $overrides = []): array
    {
        return array_replace([
            'admin_emails' => [],
            'booking_rules' => ['min_advance_days' => 0, 'max_days' => 0, 'max_slots' => 0],
            'blacklist_default' => ['mode' => 'semester_end', 'days' => 30],
            'buildings' => collect(config('school.buildings'))
                ->map(fn (array $item) => ['code' => $item['code'], 'label' => $item['label']])
                ->all(),
            'mail_templates' => MailTemplates::defaults(),
            'mail_format' => MailTemplates::defaultFormat(),
        ], $overrides);
    }

    /**
     * @return array{0: Classroom, 1: array<int, TimeSlot>}
     */
    private function classroomWithSlots(int $count): array
    {
        $classroom = Classroom::factory()->create(['code' => 'BGC201']);
        $slots = [];
        for ($i = 1; $i <= $count; $i++) {
            $slots[] = TimeSlot::factory()->create([
                'name' => (string) $i,
                'start_time' => sprintf('%02d:10:00', 7 + $i),
                'end_time' => sprintf('%02d:00:00', 8 + $i),
            ]);
        }

        return [$classroom, $slots];
    }

    /**
     * @param array<int, array{0: string, 1: array<int, int>}> $selections
     */
    private function postBooking(Classroom $classroom, array $selections)
    {
        return $this->post(route('home.store'), [
            'classroom_id' => $classroom->id,
            'classroom_code' => $classroom->code,
            'selections' => array_map(fn ($row) => ['date' => $row[0], 'time_slot_ids' => $row[1]], $selections),
            'applicant' => [
                'name' => '規則測試',
                'identity_code' => 'B7777777',
                'email' => 'rules@example.com',
                'phone' => '0912345678',
                'department' => '資訊工程系',
                'teacher' => '王老師',
                'reason' => '社課',
            ],
        ]);
    }
}
