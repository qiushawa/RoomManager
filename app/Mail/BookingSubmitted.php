<?php

namespace App\Mail;

use App\Mail\Concerns\UsesMailTemplate;
use App\Models\Booking;
use App\Services\Mail\MailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class BookingSubmitted extends Mailable
{
    use SerializesModels, UsesMailTemplate;

    /** 對應「系統設定 → 系統郵件」的郵件類型 */
    public const TEMPLATE = MailTemplates::BOOKING_SUBMITTED;

    public Booking $booking;

    /**
     * @var array<int, string>
     */
    public array $timeSlots;

    /**
     * @var array<string, mixed>
     */
    public array $dateSummary;

    /**
     * @var array<int, array{date:string,slot_summary:string,slots:array<int,array{name:string,start_time:string,end_time:string}>}>
     */
    public array $dateSchedules;

    public int $totalSlotCount;

    public ?string $cancelUrl;

    public function __construct(Booking $booking, array $timeSlots = [])
    {
        $booking->loadMissing(['borrower', 'classroom', 'bookingDates.timeSlots']);

        $this->booking = $booking;
        $this->timeSlots = $timeSlots;
        // 內容與日期格式依系統設定（未設定時與原本相同）
        $this->useTemplate();
        $this->cancelUrl = $booking->exists
            ? URL::temporarySignedRoute('bookings.cancel.confirm', now()->addDays(7), ['booking' => $booking->getKey()])
            : null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->tpl['subject'],
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.booking.submitted',
            with: [
                'booking' => $this->booking,
                'timeSlots' => $this->timeSlots,
                'dateSummary' => $this->dateSummary,
                'dateSchedules' => $this->dateSchedules,
                'totalSlotCount' => $this->totalSlotCount,
                'cancelUrl' => $this->cancelUrl,
                'tpl' => $this->tpl,
                'mailFormat' => $this->mailFormat,
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
