/**
 * 審核工作區的純顯示格式化函式（無狀態、可單獨測試）。
 */

import type { AdminBookingItem, BookingConflict } from '@/types';
import { toArabicPeriod } from './period';

const WEEKDAYS = ['日', '一', '二', '三', '四', '五', '六'];

/** 'YYYY-MM-DD' → '週一'（以本地時區解析，避免 UTC 位移） */
export const weekdayOf = (date: string): string => {
    const [y, m, d] = date.split('-').map(Number);
    if (!y || !m || !d) return '';
    return `週${WEEKDAYS[new Date(y, m - 1, d).getDay()]}`;
};

/** 節次清單 → 精簡字串（阿拉伯數字），例如「1、2、3 +2」「午休、5」 */
export const formatSlotList = (slots: string[], max = 4): string => {
    const labels = slots.map(toArabicPeriod);
    if (labels.length <= max) return labels.join('、');
    return `${labels.slice(0, max).join('、')} +${labels.length - max}`;
};

/** 該筆申請的節次總數（跨日累加） */
export const countBookingSlots = (booking: AdminBookingItem): number =>
    booking.booking_dates.length
        ? booking.booking_dates.reduce(
              (sum, item) => sum + item.time_slots.length,
              0,
          )
        : booking.time_slots.length;

/** 跨日收合時的節次摘要，例如「週一、週三 · 共 6 節」（星期去重、保留順序） */
export const formatMultiDaySummary = (
    weekdays: string[],
    slotCount: number,
): string => {
    const unique = [...new Set(weekdays.filter(Boolean))];
    return `${unique.join('、')} · 共 ${slotCount} 節`;
};

/** 跨日申請的日期區間「首日 – 末日」；同年時末日省略年份 */
export const bookingDateRange = (booking: AdminBookingItem): string => {
    const dates = booking.booking_dates.map((item) => item.date).sort();
    if (dates.length < 2) return booking.date;
    return formatDateRange(dates[0], dates[dates.length - 1]);
};

/** 'YYYY-MM-DD' 起訖 → 「2026-09-01 – 12-31」；同年時末日省略年份，跨年則完整顯示 */
export const formatDateRange = (
    start: string | null,
    end: string | null,
): string => {
    if (!start || !end) return start || end || '—';
    if (start === end) return start;
    const sameYear = start.slice(0, 4) === end.slice(0, 4);
    return `${start} – ${sameYear ? end.slice(5) : end}`;
};

/** 跨日申請收合時的節次摘要 */
export const bookingMultiDaySummary = (booking: AdminBookingItem): string =>
    formatMultiDaySummary(
        booking.booking_dates.map((item) => weekdayOf(item.date)),
        countBookingSlots(booking),
    );

/** 用於快速判斷某日某節是否衝突的 key 集合 */
export const conflictSlotKeys = (conflicts: BookingConflict[]): Set<string> =>
    new Set(conflicts.map((conflict) => `${conflict.date}|${conflict.slot}`));

/** 依日期分組衝突，保留原始順序 */
export const groupConflictsByDate = (
    conflicts: BookingConflict[],
): Array<{ date: string; items: BookingConflict[] }> => {
    const groups = new Map<string, BookingConflict[]>();
    for (const conflict of conflicts) {
        const list = groups.get(conflict.date) ?? [];
        list.push(conflict);
        groups.set(conflict.date, list);
    }
    return [...groups.entries()].map(([date, items]) => ({ date, items }));
};
