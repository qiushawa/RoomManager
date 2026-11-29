<?php

namespace App\Services\Mail;

/**
 * 系統郵件的可設定內容（主旨、標題、內文、按鈕）與格式。
 *
 * 預設值即原本寫死在郵件樣板中的文字，因此在管理員修改前寄出的內容與原本相同。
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
        'Y年m月d日' => '2026年09月01日',
        'Y-m-d' => '2026-09-01',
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
            self::BOOKING_SUBMITTED => [
                'subject' => '【教室借用系統】您的借用申請已送出',
                'heading' => '教室借用申請已送出',
                'intro' => "親愛的 **{申請人}** 您好，\n\n我們已收到您的教室借用申請，以下為本次申請摘要。",
                'outro' => "如需撤回這筆借用申請，請點擊上方按鈕進入確認頁面。\n\n## 注意事項\n\n- 管理員完成審核後，系統會再寄送結果通知。\n- 若申請內容需要調整，請重新提出申請或聯繫系辦協助處理。\n- 如有任何問題，請直接聯繫系辦公室。\n\n感謝您的使用。",
                'button' => '取消申請',
            ],
            self::BOOKING_STATUS => [
                'subject' => '【教室借用系統】您的借用申請{審核結果}',
                'heading' => '教室借用審核結果通知',
                'intro' => "親愛的 **{申請人}** 您好，\n\n您的教室借用申請已完成審核，結果為：",
                'outro' => '如有疑問，請聯繫系辦公室協助處理。',
                'button' => '',
            ],
            self::ADMIN_SUBMITTED => [
                'subject' => '【系統通知】有新的教室借用申請',
                'heading' => '新的教室借用申請',
                'intro' => '系統收到一筆新的教室借用申請，以下為申請摘要：',
                'outro' => '',
                'button' => '前往後台審核',
            ],
        ];
    }

    /**
     * @return array{date_format:string,show_schedule_detail:bool}
     */
    public static function defaultFormat(): array
    {
        return [
            'date_format' => 'Y年m月d日',
            'show_schedule_detail' => true,
        ];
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
     * @return array{date_format:string,show_schedule_detail:bool}
     */
    public static function normalizeFormat(?array $stored): array
    {
        $defaults = self::defaultFormat();
        $format = (string) ($stored['date_format'] ?? $defaults['date_format']);

        return [
            'date_format' => array_key_exists($format, self::DATE_FORMATS) ? $format : $defaults['date_format'],
            'show_schedule_detail' => (bool) ($stored['show_schedule_detail'] ?? $defaults['show_schedule_detail']),
        ];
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
