/**
 * 長期借用紀錄的集中設定：來源與類型的標籤、色調，頁籤與表格欄位。
 */

import type {
    AdminDataTableHeader,
    LongTermRecordKind,
    LongTermRecordStatus,
    LongTermScheduleType,
} from '@/types';
import type { Tone } from './bookingWorkspace';

export const LONG_TERM_RECORD_KIND_CONFIG: Record<
    LongTermRecordKind,
    { label: string; tone: Tone }
> = {
    manual: { label: '手動新增', tone: 'info' },
    import: { label: '課表匯入', tone: 'neutral' },
};

export const LONG_TERM_SCHEDULE_TYPE_LABELS: Record<
    LongTermScheduleType,
    string
> = {
    course: '學校課表',
    manual: '課程使用',
    borrowed: '一般借用',
};

/** 期間狀態（只看紀錄自身的起訖日，與學期無關） */
export const LONG_TERM_RECORD_STATUS_CONFIG: Record<
    LongTermRecordStatus,
    { label: string; tone: Tone }
> = {
    active: { label: '進行中', tone: 'success' },
    upcoming: { label: '尚未開始', tone: 'info' },
    ended: { label: '已結束', tone: 'neutral' },
};

export const LONG_TERM_RECORD_STATUS_OPTIONS: Array<{
    label: string;
    value: LongTermRecordStatus | '';
}> = [
    { label: '全部期間', value: '' },
    { label: LONG_TERM_RECORD_STATUS_CONFIG.active.label, value: 'active' },
    { label: LONG_TERM_RECORD_STATUS_CONFIG.upcoming.label, value: 'upcoming' },
    { label: LONG_TERM_RECORD_STATUS_CONFIG.ended.label, value: 'ended' },
];

export const LONG_TERM_RECORD_KIND_TABS: Array<{
    label: string;
    value: LongTermRecordKind | '';
}> = [
    { label: '全部', value: '' },
    { label: LONG_TERM_RECORD_KIND_CONFIG.manual.label, value: 'manual' },
    { label: LONG_TERM_RECORD_KIND_CONFIG.import.label, value: 'import' },
];

export const LONG_TERM_RECORD_COLUMNS: AdminDataTableHeader[] = [
    { label: '來源' },
    { label: '教室' },
    { label: '課程／班級／老師' },
    { label: '每週時段' },
    { label: '期間' },
    { label: '建立時間' },
    { label: '', align: 'right' },
];

/** 長期借用頁的分頁 */
export const LONG_TERM_PAGE_TABS = [
    { label: '手動新增', value: 'manual' },
    { label: '課表匯入', value: 'import' },
    { label: '借用紀錄', value: 'records' },
] as const;

export type LongTermPageTab = (typeof LONG_TERM_PAGE_TABS)[number]['value'];
