<?php

namespace App\Mail;

use App\Mail\Concerns\UsesMailTemplate;
use App\Models\Booking;
use App\Services\Mail\MailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminBookingSubmitted extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, UsesMailTemplate;

    /** 對應「系統設定 → 系統郵件」的郵件類型 */
    public const TEMPLATE = MailTemplates::ADMIN_SUBMITTED;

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

    /**
     * Create a new message instance.
     */
    public function __construct(Booking $booking, array $timeSlots = [])
    {
        $booking->loadMissing(['borrower', 'classroom', 'bookingDates.timeSlots']);

        $this->booking = $booking;
        $this->timeSlots = $timeSlots;
        // 內容與日期格式依系統設定（未設定時與原本相同）
        $this->useTemplate();
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->tpl['subject'],
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.admin.booking-submitted',
            with: [
                'booking' => $this->booking,
                'timeSlots' => $this->timeSlots,
                'dateSummary' => $this->dateSummary,
                'dateSchedules' => $this->dateSchedules,
                'totalSlotCount' => $this->totalSlotCount,
                'tpl' => $this->tpl,
                'mailFormat' => $this->mailFormat,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
