/**
 * 審核動作的二次確認內容（純函式）：依申請狀態與衝突決定標題、按鈕文字與提醒。
 */

import type { ConfirmRequest } from '@/composables/useConfirm';
import type { AdminBookingItem } from '@/types';
import {
    bookingDateRange,
    bookingMultiDaySummary,
    formatSlotList,
    weekdayOf,
} from './bookingFormat';

const NOTIFY_MESSAGE = '送出後將寄信通知申請人。';

const bookingDetails = (booking: AdminBookingItem) => {
    const multiDay = booking.booking_dates.length > 1;
    return [
        {
            label: '申請人',
            value:
                [booking.borrower?.name, booking.borrower?.identity_code]
                    .filter(Boolean)
                    .join(' ') || '—',
        },
        { label: '教室', value: booking.classroom?.code ?? '—' },
        {
            label: '日期',
            value: multiDay
                ? `${bookingDateRange(booking)}（共 ${booking.booking_dates.length} 天）`
                : `${booking.date} ${weekdayOf(booking.date)}`,
        },
        {
            label: '節次',
            value: multiDay
                ? bookingMultiDaySummary(booking)
                : formatSlotList(booking.time_slots, Infinity) || '—',
        },
    ];
};

export const approveConfirmRequest = (
    booking: AdminBookingItem,
): ConfirmRequest => {
    const action = booking.status_enum === 'rejected' ? '改為通過' : '通過';
    const conflictCount = booking.conflicts.length;
    return {
        title: `確定${action}這筆申請？`,
        details: bookingDetails(booking),
        warning: conflictCount
            ? `有 ${conflictCount} 個時段與現有安排衝突，請確認衝突已處理再通過。`
            : undefined,
        message: NOTIFY_MESSAGE,
        confirmLabel: conflictCount ? `仍要${action}` : `確定${action}`,
        tone: conflictCount ? 'danger' : 'primary',
    };
};

export const rejectConfirmRequest = (
    booking: AdminBookingItem,
    reason: string,
): ConfirmRequest => {
    const action =
        booking.status_enum === 'approved' ? '取消通過並改為不通過' : '不通過';
    return {
        title: `確定${action}這筆申請？`,
        details: [
            ...bookingDetails(booking),
            { label: '不通過原因', value: reason || '（未填寫）' },
        ],
        warning:
            booking.status_enum === 'approved'
                ? '已通過的時段會被釋出，申請人將無法使用。'
                : undefined,
        message: NOTIFY_MESSAGE,
        confirmLabel: `確定${action}`,
        tone: 'danger',
    };
};

export const batchApproveConfirmRequest = (count: number): ConfirmRequest => ({
    title: `確定通過所選的 ${count} 筆申請？`,
    message: NOTIFY_MESSAGE,
    confirmLabel: `確定通過 ${count} 筆`,
    tone: 'primary',
});
