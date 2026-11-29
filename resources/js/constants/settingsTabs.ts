/**
 * 系統設定頁的分頁與分類。
 * errorKeys：此分頁負責的驗證錯誤 key 前綴，用來在分頁上標示錯誤數、儲存失敗時切到有錯的分頁。
 */

export const SETTINGS_TABS = [
    {
        value: 'booking',
        label: '借用規則',
        description: '短期申請的限制與黑名單停權',
        errorKeys: ['booking_rules.', 'blacklist_default.'],
    },
    {
        value: 'notify',
        label: '通知與郵件',
        description: '管理員通知信箱與系統郵件內容',
        errorKeys: ['admin_emails', 'mail_templates.', 'mail_format.'],
    },
    {
        value: 'basic',
        label: '基本資料',
        description: '館別清單與學期資料',
        errorKeys: ['buildings'],
    },
] as const;

export type SettingsTab = (typeof SETTINGS_TABS)[number]['value'];

export const DEFAULT_SETTINGS_TAB: SettingsTab = 'booking';
