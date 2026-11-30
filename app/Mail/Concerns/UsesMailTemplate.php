<?php

namespace App\Mail\Concerns;

use App\Services\Mail\MailTemplates;
use Illuminate\Mail\Mailables\Content;
use App\Services\SystemSettings;

/**
 * 郵件套用後台「系統設定 → 系統郵件」的內容與格式。
 *
 * 使用的類別需定義 TEMPLATE 常數（MailTemplates 的類型），並具有
 * $booking、$dateSummary、$dateSchedules、$totalSlotCount 屬性。
 */
trait UsesMailTemplate
{
    /** @var array<string, string> 已替換代碼的主旨、標題、內文與按鈕文字 */
    public array $tpl = [];

    /** @var array{date_format:string} */
    public array $mailFormat = [];

    /**
     * 套用郵件內容與格式。預覽時可傳入尚未儲存的內容與格式。
     *
     * @param  array<string, mixed>|null  $template
     * @param  array<string, mixed>|null  $format
     */
    public function useTemplate(?array $template = null, ?array $format = null): static
    {
        $settings = app(SystemSettings::class);

        $this->mailFormat = $format !== null ? MailTemplates::normalizeFormat($format) : $settings->mailFormat();
        $templates = $template !== null
            ? MailTemplates::normalize([static::TEMPLATE => $template])
            : $settings->mailTemplates();

        $dateFormat = $this->mailFormat['date_format'];
        $this->dateSummary = $this->booking->getDateSummaryData($dateFormat, true);
        $this->dateSchedules = $this->booking->getDateSlotSchedules($dateFormat);
        $this->totalSlotCount = collect($this->dateSchedules)->sum(fn (array $schedule) => count($schedule['slots']));

        $this->tpl = MailTemplates::fill($templates[static::TEMPLATE], $this->placeholderValues());

        return $this;
    }

    /**
     * 郵件內容（唯一版面 views/emails/layout.blade.php）。
     *
     * @param  array<string, mixed>  $with
     */
    protected function mailContent(string $view, array $with): Content
    {
        return new Content(html: $view, with: $with + ['tpl' => $this->tpl, 'mailFormat' => $this->mailFormat]);
    }

    /**
     * @return array<string, string>
     */
    protected function placeholderValues(): array
    {
        $classroom = trim(($this->booking->classroom->code ?? '').' '.($this->booking->classroom->name ?? ''));

        return [
            '{申請人}' => (string) ($this->booking->borrower->name ?? '申請人'),
            '{教室}' => $classroom !== '' ? $classroom : '教室',
            '{借用日期}' => ($this->dateSummary['summary'] ?? '') ?: '-',
            '{節數}' => (string) $this->totalSlotCount,
            '{審核結果}' => property_exists($this, 'statusLabel') ? (string) $this->statusLabel : '',
        ];
    }
}
