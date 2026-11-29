<?php

namespace App\Services;

use App\Models\Setting;
use App\Services\Mail\MailTemplates;

/**
 * 系統設定（後台「系統設定」頁可修改的值）。
 *
 * 值存於 settings 資料表（group = system）；尚未設定時沿用原本的來源
 * （.env 的 MAIL_TO、config/school.php 的館別、預設不限制），
 * 因此部署後在管理員儲存設定前，系統行為與原本相同。
 */
class SystemSettings
{
    public const KEY_ADMIN_EMAILS = 'admin_notification_emails';

    public const KEY_MIN_ADVANCE_DAYS = 'booking_min_advance_days';

    public const KEY_MAX_DAYS = 'booking_max_days';

    public const KEY_MAX_SLOTS = 'booking_max_slots';

    public const KEY_BLACKLIST_MODE = 'blacklist_default_mode';

    public const KEY_BLACKLIST_DAYS = 'blacklist_default_days';

    public const KEY_BUILDINGS = 'buildings';

    public const KEY_MAIL_TEMPLATES = 'mail_templates';

    public const KEY_MAIL_FORMAT = 'mail_format';

    /** 停權預設：到本學期結束 */
    public const BLACKLIST_MODE_SEMESTER_END = 'semester_end';

    /** 停權預設：固定天數 */
    public const BLACKLIST_MODE_DAYS = 'days';

    // --- 管理員通知信箱 ---

    /**
     * 有新申請時通知的管理員信箱。
     *
     * @return array<int, string>
     */
    public function adminNotificationEmails(): array
    {
        $stored = $this->getJson(self::KEY_ADMIN_EMAILS);
        if (is_array($stored)) {
            return $this->normalizeEmails($stored);
        }

        // 尚未設定時沿用 .env 的 MAIL_TO（可用逗號分隔多個）
        return $this->normalizeEmails(explode(',', (string) config('mail.admin_to', '')));
    }

    /**
     * @param array<int, string> $emails
     */
    public function setAdminNotificationEmails(array $emails): void
    {
        $this->put(self::KEY_ADMIN_EMAILS, json_encode($this->normalizeEmails($emails), JSON_UNESCAPED_UNICODE), '新申請通知的管理員信箱');
    }

    // --- 短期借用規則（0 表示不限制） ---

    /** 最晚需提前幾天申請（0＝當天也可申請） */
    public function bookingMinAdvanceDays(): int
    {
        return $this->getInt(self::KEY_MIN_ADVANCE_DAYS);
    }

    /** 單筆申請最多幾天（0＝不限制） */
    public function bookingMaxDays(): int
    {
        return $this->getInt(self::KEY_MAX_DAYS);
    }

    /** 單筆申請最多幾節，跨日累計（0＝不限制） */
    public function bookingMaxSlots(): int
    {
        return $this->getInt(self::KEY_MAX_SLOTS);
    }

    /**
     * @return array{min_advance_days:int,max_days:int,max_slots:int}
     */
    public function bookingRules(): array
    {
        return [
            'min_advance_days' => $this->bookingMinAdvanceDays(),
            'max_days' => $this->bookingMaxDays(),
            'max_slots' => $this->bookingMaxSlots(),
        ];
    }

    /**
     * @param array{min_advance_days:int,max_days:int,max_slots:int} $rules
     */
    public function setBookingRules(array $rules): void
    {
        $this->put(self::KEY_MIN_ADVANCE_DAYS, (string) (int) $rules['min_advance_days'], '短期申請最晚需提前幾天');
        $this->put(self::KEY_MAX_DAYS, (string) (int) $rules['max_days'], '短期申請單筆最多天數（0 不限）');
        $this->put(self::KEY_MAX_SLOTS, (string) (int) $rules['max_slots'], '短期申請單筆最多節數（0 不限）');
    }

    // --- 黑名單預設停權時間 ---

    /**
     * @return array{mode:string,days:int}
     */
    public function blacklistDefault(): array
    {
        $mode = (string) $this->get(self::KEY_BLACKLIST_MODE, self::BLACKLIST_MODE_SEMESTER_END);
        if (! in_array($mode, [self::BLACKLIST_MODE_SEMESTER_END, self::BLACKLIST_MODE_DAYS], true)) {
            $mode = self::BLACKLIST_MODE_SEMESTER_END;
        }

        return [
            'mode' => $mode,
            'days' => max(1, $this->getInt(self::KEY_BLACKLIST_DAYS, 30)),
        ];
    }

    /**
     * @param array{mode:string,days:int} $value
     */
    public function setBlacklistDefault(array $value): void
    {
        $this->put(self::KEY_BLACKLIST_MODE, $value['mode'], '黑名單預設停權方式');
        $this->put(self::KEY_BLACKLIST_DAYS, (string) max(1, (int) $value['days']), '黑名單預設停權天數');
    }

    // --- 系統郵件 ---

    /**
     * 各郵件的主旨、標題、內文與按鈕文字（未設定時為原本的文字）。
     *
     * @return array<string, array<string, string>>
     */
    public function mailTemplates(): array
    {
        $stored = $this->getJson(self::KEY_MAIL_TEMPLATES);

        return MailTemplates::normalize(is_array($stored) ? $stored : null);
    }

    /**
     * @param  array<string, array<string, mixed>>  $templates
     */
    public function setMailTemplates(array $templates): void
    {
        $this->put(self::KEY_MAIL_TEMPLATES, json_encode(MailTemplates::normalize($templates), JSON_UNESCAPED_UNICODE), '系統郵件內容');
    }

    /**
     * @return array{date_format:string,show_schedule_detail:bool}
     */
    public function mailFormat(): array
    {
        $stored = $this->getJson(self::KEY_MAIL_FORMAT);

        return MailTemplates::normalizeFormat(is_array($stored) ? $stored : null);
    }

    /**
     * @param  array<string, mixed>  $format
     */
    public function setMailFormat(array $format): void
    {
        $this->put(self::KEY_MAIL_FORMAT, json_encode(MailTemplates::normalizeFormat($format), JSON_UNESCAPED_UNICODE), '系統郵件格式');
    }

    // --- 館別清單 ---

    /**
     * 館別清單，格式與 config/school.php 的 buildings 相同。
     * 管理員只設定「代號」與「名稱」，其餘欄位由代號推導（見 expandBuilding）。
     *
     * @return array<int, array{code:string,match_prefixes:array<int,string>,category:string,building:string,label:string,home_name:string}>
     */
    public function buildings(): array
    {
        $stored = $this->getJson(self::KEY_BUILDINGS);
        $raw = is_array($stored) ? $stored : config('school.buildings', []);

        return collect($this->normalizeBuildings(is_array($raw) ? $raw : []))
            ->map(fn (array $item) => self::expandBuilding($item['code'], $item['label']))
            ->all();
    }

    /**
     * 只儲存代號與名稱。
     *
     * @param array<int, array{code:string,label:string}> $buildings
     */
    public function setBuildings(array $buildings): void
    {
        $this->put(self::KEY_BUILDINGS, json_encode($this->normalizeBuildings($buildings), JSON_UNESCAPED_UNICODE), '館別清單（代號、名稱）');
    }

    /**
     * 由代號推導其餘欄位。代號規則：第 1 碼為校區，其後為館別代碼，
     * 例如 BGC → B 校區、館別 GC；教室代碼以 BGC 或 GC 開頭都歸到此館。
     * （校區存於 category 欄位，課表匯入以此查詢校方課表）
     *
     * @return array{code:string,match_prefixes:array<int,string>,category:string,building:string,label:string,home_name:string}
     */
    public static function expandBuilding(string $code, string $label): array
    {
        $code = strtoupper(trim($code));
        $label = trim($label) !== '' ? trim($label) : $code;
        $building = substr($code, 1);

        return [
            'code' => $code,
            'match_prefixes' => array_values(array_unique(array_filter([$code, $building], fn ($prefix) => $prefix !== ''))),
            'category' => substr($code, 0, 1),
            'building' => $building,
            'label' => $label,
            'home_name' => "{$label} {$code}",
        ];
    }

    /**
     * @param array<int, mixed> $buildings
     * @return array<int, array{code:string,label:string}>
     */
    private function normalizeBuildings(array $buildings): array
    {
        return collect($buildings)
            ->filter(fn ($item) => is_array($item) && trim((string) ($item['code'] ?? '')) !== '')
            ->map(fn (array $item) => [
                'code' => strtoupper(trim((string) $item['code'])),
                'label' => trim((string) ($item['label'] ?? '')),
            ])
            ->unique('code')
            ->values()
            ->all();
    }

    // --- 存取 ---

    private function get(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, $default, 'system');
    }

    private function getInt(string $key, int $default = 0): int
    {
        $value = $this->get($key);

        return is_numeric($value) ? max(0, (int) $value) : $default;
    }

    private function getJson(string $key): mixed
    {
        $value = $this->get($key);

        return is_string($value) && $value !== '' ? json_decode($value, true) : null;
    }

    private function put(string $key, string $value, string $description): void
    {
        Setting::set($key, $value, $description, 'system');
    }

    /**
     * @param array<int, mixed> $emails
     * @return array<int, string>
     */
    private function normalizeEmails(array $emails): array
    {
        return collect($emails)
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn ($email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();
    }
}
