/**
 * 長期借用（管理端）資料層。
 */

import type {
    LongTermRecordFilters,
    LongTermRecordMutationResult,
    LongTermRecordsResponse,
    ManualConflictItem,
} from '@/types';
import { withBase } from '@/utils/appBase';

/** 長期借用紀錄（手動新增＋課表匯入），可依期間狀態篩選 */
export async function fetchLongTermRecords(
    filters: LongTermRecordFilters,
    signal?: AbortSignal,
): Promise<LongTermRecordsResponse> {
    const params: Record<string, string | number> = {};
    if (filters.status) params.status = filters.status;
    if (filters.kind) params.kind = filters.kind;
    if (filters.building) params.building = filters.building;
    if (filters.search.trim()) params.search = filters.search.trim();

    const response = await window.axios.get(
        withBase('/admin/long-term-borrowing/records'),
        { params, signal },
    );
    return response.data as LongTermRecordsResponse;
}

/** 後端以 422 回傳業務錯誤（例如節次衝突），統一轉成結果物件 */
async function mutation(
    request: () => Promise<{ data: LongTermRecordMutationResult }>,
): Promise<LongTermRecordMutationResult> {
    try {
        return (await request()).data;
    } catch (e: unknown) {
        const err = e as {
            response?: {
                data?: {
                    message?: string;
                    conflicts?: string[];
                    errors?: Record<string, string[]>;
                };
            };
        };
        const data = err?.response?.data;
        const fieldErrors = Object.fromEntries(
            Object.entries(data?.errors ?? {}).map(([field, messages]) => [
                field,
                messages[0] ?? '',
            ]),
        );
        const firstValidationError = Object.values(fieldErrors)[0];
        return {
            ok: false,
            message:
                firstValidationError ||
                data?.message ||
                '操作失敗，請稍後再試。',
            conflicts: data?.conflicts ?? [],
            errors: fieldErrors,
        };
    }
}

export interface LongTermRecordUpdatePayload {
    classroom_id: number;
    teacher_name: string;
    course_name: string;
    start_date: string;
    end_date: string;
    /** 星期（1–7）→ 該日佔用的時段 id；可跨多個星期 */
    slots_by_day: Record<string, number[]>;
}

/** 修改一筆紀錄（欄位與手動新增相同；scheduleIds 為該筆紀錄的所有列） */
export const updateLongTermRecord = (
    scheduleIds: number[],
    payload: LongTermRecordUpdatePayload,
) =>
    mutation(() =>
        window.axios.patch(withBase('/admin/long-term-borrowing/records'), {
            schedule_ids: scheduleIds,
            ...payload,
        }),
    );

/** 刪除一筆紀錄（手動新增限期間尚未結束） */
export const deleteLongTermRecord = (scheduleIds: number[]) =>
    mutation(() =>
        window.axios.delete(withBase('/admin/long-term-borrowing/records'), {
            data: { schedule_ids: scheduleIds },
        }),
    );

export interface RoomOccupancyQuery {
    classroomId: number;
    startDate: string;
    endDate: string;
    /** 節次代碼（與手動新增表格相同，依時段順序 1..N，含午休） */
    periods: number[];
    /** 包含今天以前的佔用（只供檢視歷史；預設只回傳今天起的佔用） */
    includePast?: boolean;
}

const ALL_WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

/**
 * 查詢教室在日期區間內每週各節次的佔用狀況。
 *
 * 沿用衝突分析端點，但一次「選取」整週所有節次，
 * 回傳的衝突清單即為該區間內所有課表／長期借用與短期借用。
 */
export async function fetchRoomOccupancy(
    query: RoomOccupancyQuery,
    signal?: AbortSignal,
): Promise<ManualConflictItem[]> {
    const periodsByDay = Object.fromEntries(
        ALL_WEEKDAYS.map((day) => [String(day), query.periods]),
    );

    const response = await window.axios.post(
        withBase('/admin/long-term-borrowing/manual/conflicts'),
        {
            classroom_id: query.classroomId,
            day_of_week: ALL_WEEKDAYS,
            start_date: query.startDate,
            end_date: query.endDate,
            periods: query.periods,
            periods_by_day: periodsByDay,
            include_past: query.includePast ?? false,
        },
        { signal },
    );

    return (response?.data?.conflicts ?? []) as ManualConflictItem[];
}
