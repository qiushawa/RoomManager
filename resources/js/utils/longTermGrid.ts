/**
 * 長期借用週課表的共用工具（與手動新增表格規則相同）。
 *
 * - 節次代碼：依時段順序 1..N（含午休），對應後端 buildPeriodToSlotIdMap(true)
 * - 週模板：本週一到週日，只用來表示「星期幾」，表頭不顯示日期
 */

import type { Period, SelectedSlot, TimeSlotOption, WeekDate } from '@/types';
import { formatDateToYYYYMMDD } from './date';
import { formatSlotLabel } from './period';

const WEEKDAY_NAMES: Record<number, string> = {
    1: '一',
    2: '二',
    3: '三',
    4: '四',
    5: '五',
    6: '六',
    7: '日',
};

/**
 * 節次：code 為 1..N（含午休）供後端對應；label 沿用時段名稱（一、二…午休），
 * 表格會格式化為「第一節」「中午午休」並顯示上課時間，與主頁借用表格一致。
 */
export function buildLongTermGridPeriods(
    timeSlots: TimeSlotOption[],
): Period[] {
    return timeSlots.map((slot, index) => ({
        id: slot.id,
        code: String(index + 1),
        label: slot.name,
        start_time: slot.start_time,
        end_time: slot.end_time,
    }));
}

export function buildLongTermWeekTemplate(
    today: Date = new Date(),
): WeekDate[] {
    const day = today.getDay();
    const monday = new Date(today);
    monday.setDate(today.getDate() + (day === 0 ? -6 : 1 - day));

    return [1, 2, 3, 4, 5, 6, 7].map((weekday) => {
        const target = new Date(monday);
        target.setDate(monday.getDate() + (weekday - 1));
        return {
            date: String(target.getDate()).padStart(2, '0'),
            dayName: WEEKDAY_NAMES[weekday],
            fullDate: formatDateToYYYYMMDD(target),
        };
    });
}

/** 'YYYY-MM-DD' → ISO 星期（1=一 … 7=日） */
export function isoWeekdayOf(date: string): number | null {
    const [y, m, d] = date.split('-').map(Number);
    if (!y || !m || !d) return null;
    const jsDay = new Date(y, m - 1, d).getDay();
    return jsDay === 0 ? 7 : jsDay;
}

/** 把各星期的「時段 id」轉成週模板上的選取格（可跨多個星期） */
export function daysToSelection(
    days: Array<{ day_of_week: number; slot_ids: number[] }>,
    periods: Period[],
    weekDates: WeekDate[],
): SelectedSlot[] {
    return days.flatMap(({ day_of_week, slot_ids }) => {
        const day = weekDates.find(
            (item) => isoWeekdayOf(item.fullDate) === day_of_week,
        );
        if (!day) return [];
        const ids = new Set(slot_ids);
        return periods
            .filter((period) => ids.has(period.id))
            .map((period) => ({
                date: day.fullDate,
                period: period.code,
                id: period.id,
                label: formatSlotLabel(day.fullDate, day.dayName, period.label),
            }));
    });
}

/** 週模板選取格 → { 星期: [時段 id] }（依時段順序） */
export function selectionToSlotsByDay(
    selection: SelectedSlot[],
    periods: Period[],
): Record<string, number[]> {
    const order = new Map(periods.map((period, index) => [period.id, index]));
    const grouped: Record<string, number[]> = {};
    for (const slot of selection) {
        const weekday = isoWeekdayOf(slot.date);
        if (!weekday) continue;
        (grouped[String(weekday)] ??= []).push(slot.id);
    }
    for (const ids of Object.values(grouped)) {
        ids.sort((a, b) => (order.get(a) ?? 0) - (order.get(b) ?? 0));
    }
    return grouped;
}
