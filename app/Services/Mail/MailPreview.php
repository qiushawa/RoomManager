<?php

namespace App\Services\Mail;

use App\Mail\AdminBookingSubmitted;
use App\Mail\BookingStatusUpdated;
use App\Mail\BookingSubmitted;
use App\Models\Booking;
use App\Models\BookingDate;
use App\Models\Borrower;
use App\Models\Classroom;
use App\Models\TimeSlot;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Mail\Mailable;

/**
 * 後台「系統郵件」預覽：以範例申請（不寫入資料庫）套用尚未儲存的內容與格式，產生實際寄出的郵件。
 */
class MailPreview
{
    /**
     * @param  array<string, mixed>  $template
     * @param  array<string, mixed>  $format
     * @return array{subject: string, html: string}
     */
    public function render(string $type, array $template, array $format): array
    {
        $booking = $this->sampleBooking($type);

        /** @var Mailable&\App\Mail\Concerns\UsesMailTemplate $mail */
        $mail = match ($type) {
            MailTemplates::BOOKING_STATUS => new BookingStatusUpdated($booking),
            MailTemplates::ADMIN_SUBMITTED => new AdminBookingSubmitted($booking),
            default => new BookingSubmitted($booking),
        };

        $mail->useTemplate($template, $format);

        // 範例申請沒有實際的取消連結，預覽時以首頁代替，讓按鈕能顯示
        if ($mail instanceof BookingSubmitted) {
            $mail->cancelUrl = url('/');
        }

        return [
            'subject' => (string) $mail->envelope()->subject,
            'html' => (string) $mail->render(),
        ];
    }

    private function sampleBooking(string $type): Booking
    {
        $booking = new Booking([
            'reason' => '社團期初幹部會議',
            'teacher' => '王老師',
            'status_enum' => $type === MailTemplates::BOOKING_STATUS ? Booking::STATUS_APPROVED : Booking::STATUS_PENDING,
        ]);

        $booking->setRelation('borrower', new Borrower(['name' => '王小明', 'email' => 'student@example.com']));
        $booking->setRelation('classroom', new Classroom(['code' => 'BGC101', 'name' => '電腦教室']));

        // 使用實際的節次名稱與時間（沒有時段資料時以範例代替）
        $slots = TimeSlot::query()->orderBy('start_time')->limit(3)->get();
        if ($slots->isEmpty()) {
            $slots = new EloquentCollection([
                new TimeSlot(['name' => '1', 'start_time' => '08:10:00', 'end_time' => '09:00:00']),
                new TimeSlot(['name' => '2', 'start_time' => '09:10:00', 'end_time' => '10:00:00']),
            ]);
        }

        $start = now()->addWeek()->startOfWeek();
        $dates = new EloquentCollection(collect([0, 2])->map(function (int $offset) use ($start, $slots) {
            $date = new BookingDate(['date' => $start->copy()->addDays($offset)->toDateString()]);
            $date->setRelation('timeSlots', $offset === 0 ? $slots : $slots->take(1)->values());

            return $date;
        })->all());
        $booking->setRelation('bookingDates', $dates);

        return $booking;
    }
}
