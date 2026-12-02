<?php

namespace App\Services\Mail;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * 系統郵件的可設定內容（主旨、標題、內文、按鈕）與格式。
 *
 * 預設文字沿用舊版系統（CodeIgniter）的郵件；舊版沒有的「申請已送出」依同樣風格撰寫。
 * 版面只有一種（views/emails/layout.blade.php），簡單樸素的單欄排版。
 * 內文以純文字輸入，寄送時會跳脫 HTML，但保留 Markdown 的條列（- ）、粗體（**）與小標（##）。
 * 文字中可使用代碼（例如 {申請人}），寄送時替換為該筆申請的資料。
 */
class MailTemplates
{
    /** 申請已送出（寄給申請人） */
    public const BOOKING_SUBMITTED = 'booking_submitted';

    /** 審核結果（寄給申請人） */
    public const BOOKING_STATUS = 'booking_status';

    /** 新申請通知（寄給管理員） */
    public const ADMIN_SUBMITTED = 'admin_submitted';

    public const TYPES = [self::BOOKING_SUBMITTED, self::BOOKING_STATUS, self::ADMIN_SUBMITTED];

    /** 每種郵件可設定的欄位 */
    public const FIELDS = ['subject', 'heading', 'intro', 'outro', 'button'];

    /** 可用的日期格式（PHP date 格式 → 範例） */
    public const DATE_FORMATS = [
        'Y-m-d' => '2026-09-01',
        'Y年m月d日' => '2026年09月01日',
        'Y/m/d' => '2026/09/01',
    ];

    /** 代碼 → 說明（寄送時替換） */
    public const PLACEHOLDERS = [
        '{申請人}' => '申請人姓名',
        '{教室}' => '教室代號與名稱',
        '{借用日期}' => '借用日期（跨日顯示區間與天數）',
        '{節數}' => '總節數',
        '{審核結果}' => '已通過／未通過／已取消（僅審核結果郵件）',
    ];

    /**
     * @return array<string, array<string, string>>
     */
    public static function defaults(): array
    {
        return [
            // 舊版沒有寄給申請人的送出通知，依舊版風格撰寫
            self::BOOKING_SUBMITTED => [
                'subject' => '教室借用申請-已送出',
                'heading' => '已收到您的教室借用申請',
                'intro' => '',
                'outro' => "審核完成後將以 Email 通知結果；如需撤回申請，請點擊上方「取消申請」。\n\n本信件由系統自動發送，請勿回覆！",
                'button' => '取消申請',
            ],
            // 舊版 Email::replyMail
            self::BOOKING_STATUS => [
                'subject' => '教室借用申請-審核結果',
                'heading' => '審核結果',
                'intro' => '',
                'outro' => '本信件由系統自動發送，請勿回覆！',
                'button' => '',
            ],
            // 舊版 Email::sendMail
            self::ADMIN_SUBMITTED => [
                'subject' => '教室申請單',
                'heading' => '已收到借用 {教室} 的申請單',
                'intro' => '',
                'outro' => '',
                'button' => '',
            ],
        ];
    }

    /**
     * @return array{date_format:string}
     */
    public static function defaultFormat(): array
    {
        return ['date_format' => 'Y-m-d'];
    }

    /**
     * 合併預設值並清理（未知欄位捨棄、未填的必要欄位回到預設）。
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, array<string, string>>
     */
    public static function normalize(?array $stored): array
    {
        $defaults = self::defaults();
        $result = [];

        foreach (self::TYPES as $type) {
            $values = is_array($stored[$type] ?? null) ? $stored[$type] : [];
            foreach (self::FIELDS as $field) {
                $value = array_key_exists($field, $values) ? trim((string) $values[$field]) : $defaults[$type][$field];
                // 主旨與標題不可空白
                if ($value === '' && in_array($field, ['subject', 'heading'], true)) {
                    $value = $defaults[$type][$field];
                }
                $result[$type][$field] = str_replace("\r\n", "\n", $value);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $stored
     * @return array{date_format:string}
     */
    public static function normalizeFormat(?array $stored): array
    {
        $format = (string) ($stored['date_format'] ?? self::defaultFormat()['date_format']);

        return ['date_format' => array_key_exists($format, self::DATE_FORMATS) ? $format : self::defaultFormat()['date_format']];
    }

    /**
     * 郵件內文：管理員輸入的文字先跳脫 HTML，再轉換基本 Markdown（粗體、條列、小標、段落）。
     */
    public static function html(string $text): HtmlString
    {
        return new HtmlString(Str::markdown(e($text), ['html_input' => 'escape', 'allow_unsafe_links' => false]));
    }

    /**
     * 替換代碼。
     *
     * @param  array<string, string>  $template
     * @param  array<string, string>  $values  代碼 → 值，例如 ['{申請人}' => '王小明']
     * @return array<string, string>
     */
    public static function fill(array $template, array $values): array
    {
        return array_map(fn (string $text) => strtr($text, $values), $template);
    }
}
