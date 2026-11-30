<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 系統郵件預設改為舊版格式（文字與簡潔版型）。
 *
 * 儲存系統設定時，郵件內容會連同其他設定一起寫入；若管理員從未修改郵件，
 * 存下的就是上一版的預設文字，會擋住新的預設。這裡只刪除「與上一版預設完全相同」的郵件設定，
 * 讓它回到新的預設；管理員改過的內容一律保留。
 */
return new class extends Migration
{
    /** 上一版（卡片版型）的預設內容 */
    private const PREVIOUS_TEMPLATES = [
        'booking_submitted' => [
            'subject' => '【教室借用系統】您的借用申請已送出',
            'heading' => '教室借用申請已送出',
            'intro' => "親愛的 **{申請人}** 您好，\n\n我們已收到您的教室借用申請，以下為本次申請摘要。",
            'outro' => "如需撤回這筆借用申請，請點擊上方按鈕進入確認頁面。\n\n## 注意事項\n\n- 管理員完成審核後，系統會再寄送結果通知。\n- 若申請內容需要調整，請重新提出申請或聯繫系辦協助處理。\n- 如有任何問題，請直接聯繫系辦公室。\n\n感謝您的使用。",
            'button' => '取消申請',
        ],
        'booking_status' => [
            'subject' => '【教室借用系統】您的借用申請{審核結果}',
            'heading' => '教室借用審核結果通知',
            'intro' => "親愛的 **{申請人}** 您好，\n\n您的教室借用申請已完成審核，結果為：",
            'outro' => '如有疑問，請聯繫系辦公室協助處理。',
            'button' => '',
        ],
        'admin_submitted' => [
            'subject' => '【系統通知】有新的教室借用申請',
            'heading' => '新的教室借用申請',
            'intro' => '系統收到一筆新的教室借用申請，以下為申請摘要：',
            'outro' => '',
            'button' => '前往後台審核',
        ],
    ];

    private const PREVIOUS_FORMAT = ['date_format' => 'Y年m月d日', 'show_schedule_detail' => true];

    public function up(): void
    {
        $this->deleteIfUnchanged('mail_templates', self::PREVIOUS_TEMPLATES);
        $this->deleteIfUnchanged('mail_format', self::PREVIOUS_FORMAT);
    }

    public function down(): void
    {
        // 刪除的只是與舊預設相同的值，回滾時不需還原（未設定即使用程式預設）
    }

    private function deleteIfUnchanged(string $key, array $previous): void
    {
        $row = DB::table('settings')->where('group', 'system')->where('key', $key)->first();
        if (! $row) {
            return;
        }

        $stored = json_decode((string) $row->value, true);
        if (is_array($stored) && $this->sameValues($stored, $previous)) {
            DB::table('settings')->where('id', $row->id)->delete();
        }
    }

    private function sameValues(array $a, array $b): bool
    {
        $normalize = function (array $value) use (&$normalize): array {
            ksort($value);

            return array_map(fn ($item) => is_array($item) ? $normalize($item) : $item, $value);
        };

        return $normalize($a) == $normalize($b);
    }
};
