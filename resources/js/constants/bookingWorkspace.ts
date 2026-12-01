/**
 * 短期借用審核工作區的集中設定。
 *
 * 所有「狀態 → 標籤 / 色調」、「衝突類型 → 標籤」、頁籤與待辦項目定義都放在這裡，
 * 元件只透過查表取得顯示資訊，不在模板中寫死判斷。
 */

import type {
    AdminDataTableHeader,
    BookingConflictType,
    BookingQuickFlag,
    BookingStatusCode,
    BookingStatusEnum,
    BookingStatusFilter,
    BookingWorkspaceSummary,
} from '@/types';

/* ------------------------------------------------------------------
 * 語意色調（低飽和），實際色值定義於 resources/css/base/theme.css
 * ------------------------------------------------------------------ */

export type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

export const TONE_CLASSES: Record<Tone, string> = {
    neutral:
        'bg-a-tone-neutral-bg text-a-tone-neutral-fg border-a-tone-neutral-border',
    info: 'bg-a-tone-info-bg text-a-tone-info-fg border-a-tone-info-border',
    success:
        'bg-a-tone-success-bg text-a-tone-success-fg border-a-tone-success-border',
    warning:
        'bg-a-tone-warning-bg text-a-tone-warning-fg border-a-tone-warning-border',
    danger: 'bg-a-tone-danger-bg text-a-tone-danger-fg border-a-tone-danger-border',
};

/** 只取文字色，用於數字、圖示等不需要底色的地方 */
export const TONE_TEXT_CLASSES: Record<Tone, string> = {
    neutral: 'text-a-text-muted',
    info: 'text-a-tone-info-fg',
    success: 'text-a-tone-success-fg',
    warning: 'text-a-tone-warning-fg',
    danger: 'text-a-tone-danger-fg',
};

/* ------------------------------------------------------------------
 * 借用狀態
 * ------------------------------------------------------------------ */

export interface BookingStatusMeta {
    label: string;
    code: BookingStatusCode;
    tone: Tone;
}

export const BOOKING_STATUS_CONFIG: Record<
    BookingStatusEnum,
    BookingStatusMeta
> = {
    pending: { label: '待審核', code: 0, tone: 'warning' },
    approved: { label: '已通過', code: 1, tone: 'success' },
    rejected: { label: '不通過', code: 2, tone: 'danger' },
    cancelled: { label: '已取消', code: 3, tone: 'neutral' },
};

export const getBookingStatusMeta = (
    status: BookingStatusEnum,
): BookingStatusMeta =>
    BOOKING_STATUS_CONFIG[status] ?? BOOKING_STATUS_CONFIG.pending;

/* ------------------------------------------------------------------
 * 衝突類型
 * ------------------------------------------------------------------ */

export const CONFLICT_TYPE_CONFIG: Record<
    BookingConflictType,
    { label: string }
> = {
    booking: { label: '短期借用' },
    course: { label: '課表／長期借用' },
    holiday: { label: '假日' },
};

/* ------------------------------------------------------------------
 * 狀態頁籤組合（依頁面而定）
 * ------------------------------------------------------------------ */

export interface StatusTab {
    label: string;
    value: BookingStatusFilter;
}

const tab = (status: BookingStatusEnum): StatusTab => ({
    label: BOOKING_STATUS_CONFIG[status].label,
    value: status,
});

export const WORKSPACE_STATUS_TABS = {
    /** 審核工作區（總覽） */
    review: [
        tab('pending'),
        tab('approved'),
        tab('rejected'),
        tab('cancelled'),
        { label: '全部', value: 'all' },
    ],
    /** 僅待審核，不顯示頁籤 */
    pendingOnly: [],
    /** 借用紀錄：已處理過的申請 */
    records: [
        { label: '全部', value: 'all' },
        tab('approved'),
        tab('rejected'),
        tab('cancelled'),
    ],
} satisfies Record<string, StatusTab[]>;

/* ------------------------------------------------------------------
 * 頂部待辦狀態列
 * ------------------------------------------------------------------ */

export interface TodoItemConfig {
    key: keyof BookingWorkspaceSummary;
    label: string;
    tone: Tone;
    /** 點擊後套用的篩選 */
    filter: { status: BookingStatusFilter; flag: BookingQuickFlag };
}

export const TODO_ITEMS: TodoItemConfig[] = [
    {
        key: 'pending',
        label: '待審核',
        tone: 'warning',
        filter: { status: 'pending', flag: '' },
    },
    {
        key: 'conflict',
        label: '時段衝突',
        tone: 'danger',
        filter: { status: 'pending', flag: 'conflict' },
    },
    {
        key: 'today',
        label: '今日借用',
        tone: 'info',
        filter: { status: 'approved', flag: 'today' },
    },
];

export const QUICK_FLAG_LABELS: Record<
    Exclude<BookingQuickFlag, ''>,
    string
> = {
    conflict: '僅顯示有衝突',
    today: '僅顯示今日',
};

/* ------------------------------------------------------------------
 * 表格欄位
 * ------------------------------------------------------------------ */

/** 審核區表格欄位（與舊版審核列表相同） */
export const BOOKING_TABLE_COLUMNS: AdminDataTableHeader[] = [
    { label: '申請日期' },
    { label: '教室代號' },
    { label: '節次' },
    { label: '申請人' },
    { label: '學號' },
    { label: '申請事由' },
    { label: '指導老師' },
    { label: '審核結果', align: 'right' },
];

/** 不通過原因上限（需與後端驗證一致） */
export const REJECTION_REASON_MAX_LENGTH = 500;

/** 常用不通過原因，點選後帶入輸入框 */
export const REJECTION_REASON_PRESETS = [
    '時段已有其他安排',
    '申請資料不完整',
    '借用事由不符規定',
];
