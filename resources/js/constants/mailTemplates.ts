/**
 * 系統郵件編輯的集中設定：各郵件的名稱、收件對象與欄位說明。
 */

import type { MailTemplateField, MailType } from '@/types';

export const MAIL_TYPE_CONFIG: Record<
    MailType,
    {
        label: string;
        recipient: string;
        trigger: string;
        hasButton: boolean;
        buttonHint?: string;
    }
> = {
    booking_submitted: {
        label: '申請已送出',
        recipient: '申請人',
        trigger: '申請人送出申請時',
        hasButton: true,
        buttonHint: '連到取消申請的確認頁',
    },
    booking_status: {
        label: '審核結果',
        recipient: '申請人',
        trigger: '通過、不通過或取消時',
        hasButton: false,
    },
    admin_submitted: {
        label: '新申請通知',
        recipient: '管理員通知信箱',
        trigger: '有新申請時',
        hasButton: true,
        buttonHint: '連到後台登入頁',
    },
};

export const MAIL_TYPES = Object.keys(MAIL_TYPE_CONFIG) as MailType[];

export const MAIL_FIELD_CONFIG: Record<
    MailTemplateField,
    { label: string; multiline: boolean; max: number; hint?: string }
> = {
    subject: { label: '主旨', multiline: false, max: 150 },
    heading: { label: '標題', multiline: false, max: 100 },
    intro: {
        label: '開頭內文',
        multiline: true,
        max: 2000,
        hint: '顯示在申請摘要之前',
    },
    outro: {
        label: '結尾內文',
        multiline: true,
        max: 2000,
        hint: '顯示在郵件最後',
    },
    button: {
        label: '按鈕文字',
        multiline: false,
        max: 30,
        hint: '留空則不顯示按鈕',
    },
};
