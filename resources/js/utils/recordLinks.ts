import type { RecordLink } from '@/types';
import { withBase } from './appBase';

/** 開啟紀錄用的網址參數：短期申請 ?booking=id、長期借用 ?tab=records&record=scheduleId */
export const BOOKING_LINK_PARAM = 'booking';
export const LONG_TERM_LINK_PARAM = 'record';

export const recordLinkKey = (link: RecordLink): string =>
    link.kind === 'booking'
        ? `booking-${link.id}`
        : `long-term-${link.scheduleId}`;

/** 紀錄所在頁面的網址（跨頁跳轉用；頁面載入後依參數開啟該筆詳情） */
export const recordLinkUrl = (link: RecordLink): string =>
    link.kind === 'booking'
        ? withBase(`/admin/bookings?${BOOKING_LINK_PARAM}=${link.id}`)
        : withBase(
              `/admin/long-term-borrowing?tab=records&${LONG_TERM_LINK_PARAM}=${link.scheduleId}`,
          );

/** 讀取目前網址上的數字參數 */
export const readLinkParam = (name: string): number | null => {
    const value = Number(new URLSearchParams(window.location.search).get(name));
    return Number.isInteger(value) && value > 0 ? value : null;
};

/** 開啟後移除網址參數，避免重新整理或返回時再次開啟 */
export const clearLinkParam = (...names: string[]) => {
    const url = new URL(window.location.href);
    names.forEach((name) => url.searchParams.delete(name));
    window.history.replaceState(window.history.state, '', url.toString());
};
