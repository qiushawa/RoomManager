/**
 * 前台借用申請：已選時段整理、借用規則檢查、申請人欄位驗證（純函式）。
 * 規則與驗證與後端（StoreBookingRequest、BookingCreationService）一致，
 * 讓使用者在送出前就知道問題；後端仍會再檢查一次。
 */

import type {
    ApplicantForm,
    BookingRules,
    Period,
    SelectedSlot,
} from '@/types';
import { formatDateToYYYYMMDD } from './date';

/** 已選時段依日期分組（日期與節次皆依時間排序），送出與摘要共用 */
export const groupSlotsByDate = (
    slots: SelectedSlot[],
    periods: Period[],
): Array<{ date: string; slots: SelectedSlot[] }> => {
    const order = new Map(periods.map((period, index) => [period.code, index]));
    const byDate = new Map<string, SelectedSlot[]>();
    for (const slot of slots) {
        const list = byDate.get(slot.date) ?? [];
        if (!list.some((item) => item.period === slot.period)) list.push(slot);
        byDate.set(slot.date, list);
    }
    return [...byDate.entries()]
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([date, list]) => ({
            date,
            slots: list.sort(
                (a, b) =>
                    (order.get(a.period) ?? 0) - (order.get(b.period) ?? 0),
            ),
        }));
};

/**
 * 借用規則檢查（0 表示不限制）：最晚提前天數、單筆最多天數、單筆最多節數。
 * 回傳違反的規則說明；空陣列代表可以送出。
 */
export const bookingRuleViolations = (
    groups: Array<{ date: string; slots: SelectedSlot[] }>,
    rules: BookingRules,
    today: Date = new Date(),
): string[] => {
    if (groups.length === 0) return [];
    const messages: string[] = [];

    if (rules.min_advance_days > 0) {
        const earliest = new Date(
            today.getFullYear(),
            today.getMonth(),
            today.getDate() + rules.min_advance_days,
        );
        const earliestText = formatDateToYYYYMMDD(earliest);
        if (groups[0].date < earliestText) {
            messages.push(
                `需於使用日前 ${rules.min_advance_days} 天提出申請，最早可申請 ${earliestText}。`,
            );
        }
    }

    if (rules.max_days > 0 && groups.length > rules.max_days) {
        messages.push(
            `單筆申請最多 ${rules.max_days} 天，目前選了 ${groups.length} 天。`,
        );
    }

    const slotCount = groups.reduce(
        (sum, group) => sum + group.slots.length,
        0,
    );
    if (rules.max_slots > 0 && slotCount > rules.max_slots) {
        messages.push(
            `單筆申請最多 ${rules.max_slots} 節，目前選了 ${slotCount} 節。`,
        );
    }

    return messages;
};

export type ApplicantField = keyof ApplicantForm;
export type ApplicantErrors = Partial<Record<ApplicantField, string>>;

/** 必填欄位（與後端 StoreBookingRequest 一致） */
export const REQUIRED_APPLICANT_FIELDS: ApplicantField[] = [
    'name',
    'identity_code',
    'email',
    'phone',
    'teacher',
    'reason',
];

const REQUIRED_MESSAGES: Record<ApplicantField, string> = {
    name: '請填寫姓名。',
    identity_code: '請填寫學號/員工編號。',
    email: '請填寫 Email。',
    phone: '請填寫聯絡電話。',
    department: '請填寫科系。',
    teacher: '請填寫指導老師。',
    reason: '請填寫借用事由。',
};

const MAX_LENGTH: Record<ApplicantField, number> = {
    name: 50,
    identity_code: 8,
    email: 255,
    phone: 20,
    department: 50,
    teacher: 50,
    reason: 255,
};

/** 申請人欄位驗證：回傳每個欄位的第一個錯誤 */
export const validateApplicant = (form: ApplicantForm): ApplicantErrors => {
    const errors: ApplicantErrors = {};
    const value = (field: ApplicantField) => String(form[field] ?? '').trim();

    for (const field of REQUIRED_APPLICANT_FIELDS) {
        if (!value(field)) errors[field] = REQUIRED_MESSAGES[field];
    }
    for (const field of Object.keys(MAX_LENGTH) as ApplicantField[]) {
        if (!errors[field] && value(field).length > MAX_LENGTH[field])
            errors[field] = `最多 ${MAX_LENGTH[field]} 個字。`;
    }

    // 與上一版相同：英文與數字，最多 8 碼
    if (
        /^.+$/.test(value('identity_code')) &&
        !/^[A-Za-z0-9]{1,8}$/.test(value('identity_code'))
    )
        errors.identity_code = '學號/員工編號僅可輸入英文與數字，且最多 8 碼';
    if (!errors.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value('email')))
        errors.email = 'Email 格式不正確。';
    // 與後端相同：去掉空白、連字號與括號後須為最多 10 碼數字
    if (
        !errors.phone &&
        !/^[0-9]{1,10}$/.test(value('phone').replace(/[\s\-()]/g, ''))
    )
        errors.phone = '電話請填數字（可含連字號），最多 10 碼。';

    return errors;
};
