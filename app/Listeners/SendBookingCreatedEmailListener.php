<?php

namespace App\Listeners;

use App\Events\BookingCreatedEvent;
use App\Mail\BookingSubmitted;
use App\Mail\AdminBookingSubmitted;
use App\Models\Booking;
use App\Services\SystemSettings;
use Illuminate\Support\Facades\Mail;

class SendBookingCreatedEmailListener
{
    public function handle(BookingCreatedEvent $event): void
    {
        $booking = Booking::with(['borrower', 'classroom', 'bookingDates.timeSlots'])
            ->find($event->bookingId);

        if (! $booking) {
            return;
        }

        $timeSlotNames = $event->timeSlotNames;
        if (empty($timeSlotNames)) {
            $timeSlotNames = $booking->bookingDates
                ->flatMap(fn ($bookingDate) => $bookingDate->timeSlots)
                ->unique('id')
                ->sortBy('start_time')
                ->pluck('name')
                ->values()
                ->all();
        }

        if (! empty($booking->borrower?->email)) {
            Mail::to($booking->borrower->email)
                ->queue(new BookingSubmitted($booking, $timeSlotNames));
        }

        // 收件人由後台「系統設定」管理（未設定時沿用 .env 的 MAIL_TO）
        $adminEmails = app(SystemSettings::class)->adminNotificationEmails();
        if (! empty($adminEmails)) {
            Mail::to($adminEmails)
                ->queue(new AdminBookingSubmitted($booking, $timeSlotNames));
        }
    }
}
