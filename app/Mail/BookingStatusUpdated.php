<?php

namespace App\Mail;

use App\Mail\Concerns\UsesMailTemplate;
use App\Models\Booking;
use App\Services\Mail\MailTemplates;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingStatusUpdated extends Mailable
{
    use SerializesModels, UsesMailTemplate;

    /** 對應「系統設定 → 系統郵件」的郵件類型 */
    public const TEMPLATE = MailTemplates::BOOKING_STATUS;

    public Booking $booking;

    /**
     * @var array<string, mixed>
     */
    public array $dateSummary;

    /**
     * @var array<int, array{date:string,slot_summary:string,slots:array<int,array{name:string,start_time:string,end_time:string}>}>
     */
    public array $dateSchedules;

    public int $totalSlotCount;

    public string $statusLabel;

    public string $statusColor;

    public function __construct(Booking $booking)
    {
        $booking->loadMissing(['borrower', 'classroom', 'bookingDates.timeSlots']);

        $this->booking = $booking;
        $this->statusLabel = $this->resolveStatusLabel($booking->status_enum);
        $this->statusColor = $this->resolveStatusColor($booking->status_enum);
        // 內容與日期格式依系統設定（未設定時與原本相同）
        $this->useTemplate();
    }

    protected function resolveStatusLabel(?string $statusEnum): string
    {
        return match ($statusEnum) {
            Booking::STATUS_APPROVED => '已通過',
            Booking::STATUS_REJECTED => '未通過',
            Booking::STATUS_CANCELLED => '已取消',
            default => '狀態更新',
        };
    }

    protected function resolveStatusColor(?string $statusEnum): string
    {
        return match ($statusEnum) {
            Booking::STATUS_APPROVED => '#047857',
            Booking::STATUS_REJECTED => '#B91C1C',
            Booking::STATUS_CANCELLED => '#6B7280',
            default => '#1F2937',
        };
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
            markdown: 'emails.booking.status-updated',
            with: [
                'booking' => $this->booking,
                'statusLabel' => $this->statusLabel,
                'statusColor' => $this->statusColor,
                'dateSummary' => $this->dateSummary,
                'dateSchedules' => $this->dateSchedules,
                'totalSlotCount' => $this->totalSlotCount,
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
