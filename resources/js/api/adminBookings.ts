/**
 * 短期借用（管理端）資料層。
 *
 * 畫面與 composable 只呼叫這裡的函式，不直接拼接 URL 或呼叫 router，
 * 之後若改為 JSON API、或在測試中替換為假資料，只需修改這個檔案。
 */

import { BOOKING_STATUS_CONFIG } from '@/constants/bookingWorkspace';
import type {
    AdminBookingItem,
    BookingStatusEnum,
    BookingWorkspaceFilters,
    OccupiedData,
} from '@/types';
import { withBase } from '@/utils/appBase';
import { router } from '@inertiajs/vue3';

export interface RequestCallbacks {
    onSuccess?: () => void;
    onError?: () => void;
    onFinish?: () => void;
}

/** 把篩選條件轉成 query string（空值與預設值不帶） */
const toQuery = (filters: BookingWorkspaceFilters): Record<string, string> => {
    const query: Record<string, string> = { status: filters.status };
    if (filters.search.trim()) query.search = filters.search.trim();
    if (filters.building) query.building = filters.building;
    if (filters.flag) query.flag = filters.flag;
    if (filters.date) query.date = filters.date;
    return query;
};

/** 重新載入列表（保留捲動位置與元件狀態） */
export function fetchBookings(
    listRoute: string,
    filters: BookingWorkspaceFilters,
    callbacks: RequestCallbacks = {},
) {
    router.get(withBase(listRoute), toQuery(filters), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['bookings', 'filters', 'summary'],
        ...callbacks,
    });
}

function updateStatus(
    bookingId: number,
    status: BookingStatusEnum,
    payload: Record<string, unknown>,
    callbacks: RequestCallbacks,
) {
    router.patch(
        withBase(`/admin/bookings/${bookingId}/status`),
        { status: BOOKING_STATUS_CONFIG[status].code, ...payload },
        { preserveScroll: true, preserveState: true, ...callbacks },
    );
}

export const approveBooking = (
    bookingId: number,
    callbacks: RequestCallbacks = {},
) => updateStatus(bookingId, 'approved', {}, callbacks);

export const rejectBooking = (
    bookingId: number,
    reason: string,
    callbacks: RequestCallbacks = {},
) =>
    updateStatus(
        bookingId,
        'rejected',
        { reason: reason.trim() || null },
        callbacks,
    );

/** 批次核准多筆待審核申請（承接舊版「自動審核」） */
export function batchApproveBookings(
    bookingIds: number[],
    callbacks: RequestCallbacks = {},
) {
    router.patch(
        withBase('/admin/bookings/batch-status'),
        { ids: bookingIds, status: BOOKING_STATUS_CONFIG.approved.code },
        { preserveScroll: true, preserveState: true, ...callbacks },
    );
}

/** 申請節次表用：該教室某一週（週一起算）的其他佔用，不含這筆申請本身 */
export async function fetchBookingWeekOccupancy(
    bookingId: number,
    weekStart: string,
    signal?: AbortSignal,
): Promise<OccupiedData> {
    const response = await window.axios.get(
        withBase(`/admin/bookings/${bookingId}/occupancy`),
        {
            params: { week_start: weekStart },
            signal,
        },
    );
    return (response.data?.occupied ?? {}) as OccupiedData;
}

/** 單筆申請（與列表相同格式，不受目前篩選影響）：從節次表點選其他申請時使用 */
export async function fetchAdminBooking(
    bookingId: number,
): Promise<AdminBookingItem> {
    const response = await window.axios.get(
        withBase(`/admin/bookings/${bookingId}`),
    );
    return response.data.booking as AdminBookingItem;
}
