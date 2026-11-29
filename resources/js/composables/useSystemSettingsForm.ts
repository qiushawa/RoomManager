import { SETTINGS_ENDPOINTS } from '@/api/adminSettings';
import type {
    BlacklistDefaultSetting,
    BookingRulesSetting,
    MailFormatSetting,
    MailTemplate,
    MailType,
    SystemSettingsProps,
} from '@/types';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

/** 館別編輯列（uid 只用於 v-for key，不送出） */
export interface BuildingRow {
    uid: number;
    code: string;
    label: string;
}

export interface SystemSettingsFormData {
    admin_emails: string[];
    booking_rules: BookingRulesSetting;
    blacklist_default: BlacklistDefaultSetting;
    buildings: BuildingRow[];
    mail_templates: Record<MailType, MailTemplate>;
    mail_format: MailFormatSetting;
}

let nextUid = 0;
export const createBuildingRow = (code = '', label = ''): BuildingRow => ({
    uid: nextUid++,
    code,
    label,
});

/**
 * 系統設定頁的單一表單：所有設定一起編輯、一次儲存。
 * 驗證錯誤的 key 與後端一致，例如 admin_emails.0、booking_rules.max_days、buildings.1.code。
 */
export function useSystemSettingsForm(initial: SystemSettingsProps) {
    const form = useForm<SystemSettingsFormData>({
        admin_emails: [...initial.admin_emails],
        booking_rules: { ...initial.booking_rules },
        blacklist_default: { ...initial.blacklist_default },
        buildings: initial.buildings.map((building) =>
            createBuildingRow(building.code, building.label),
        ),
        // 深拷貝，避免編輯時改到 props
        mail_templates: JSON.parse(JSON.stringify(initial.mail_templates)),
        mail_format: { ...initial.mail_format },
    });

    const errors = computed(
        () => form.errors as Record<string, string | undefined>,
    );

    const errorCount = computed(
        () => Object.values(errors.value).filter(Boolean).length,
    );

    const submit = () => {
        // 先移除空白信箱列，讓驗證錯誤的索引（admin_emails.N）與畫面上的列一致
        form.admin_emails = form.admin_emails
            .map((email) => email.trim())
            .filter(Boolean);

        form.transform((data) => ({
            admin_emails: data.admin_emails,
            booking_rules: {
                min_advance_days:
                    Number(data.booking_rules.min_advance_days) || 0,
                max_days: Number(data.booking_rules.max_days) || 0,
                max_slots: Number(data.booking_rules.max_slots) || 0,
            },
            blacklist_default: data.blacklist_default,
            buildings: data.buildings.map((row) => ({
                code: row.code.trim().toUpperCase(),
                label: row.label.trim(),
            })),
            mail_templates: data.mail_templates,
            mail_format: data.mail_format,
        })).put(SETTINGS_ENDPOINTS.update(), {
            preserveScroll: true,
            onSuccess: () => form.defaults(),
        });
    };

    /** 放棄未儲存的變更 */
    const discard = () => {
        form.reset();
        form.clearErrors();
    };

    return { form, errors, errorCount, submit, discard };
}
