/**
 * 系統設定（管理端）資料層：集中各設定的送出網址與 JSON 請求。
 */

import type { MailFormatSetting, MailTemplate, MailType } from '@/types';
import { withBase } from '@/utils/appBase';

export const SETTINGS_ENDPOINTS = {
    /** 一次儲存所有系統設定 */
    update: () => withBase('/admin/settings'),
    semesters: () => withBase('/admin/settings/semesters'),
    semester: (id: number) => withBase(`/admin/settings/semesters/${id}`),
    mailPreview: () => withBase('/admin/settings/mail-preview'),
} as const;

/** 以範例申請預覽郵件（使用尚未儲存的內容與格式），回傳實際的主旨與 HTML */
export async function previewMail(
    type: MailType,
    template: MailTemplate,
    format: MailFormatSetting,
): Promise<{ subject: string; html: string }> {
    const response = await window.axios.post(SETTINGS_ENDPOINTS.mailPreview(), {
        type,
        template,
        format,
    });
    return response.data as { subject: string; html: string };
}
