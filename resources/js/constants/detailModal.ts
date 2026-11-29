/**
 * 詳情視窗（短期申請、長期借用紀錄）的版面設定。
 *
 * 版面一律為：文字資訊（含節次清單）在上、節次表在下。
 * 天數少時視窗較窄，節次表依天數給固定寬度，避免單日時表格被撐得過寬；天數多時節次表滿寬。
 */

/** 天數（欄數）不超過此值時使用窄版視窗與固定寬度的節次表 */
export const DETAIL_MODAL_COMPACT_MAX_COLUMNS = 3;

/** 節次欄寬（ScheduleGrid 預設 w-24 = 96px） */
const PERIOD_COLUMN_WIDTH = 96;

/** 每天（每欄）固定寬度 */
const DAY_COLUMN_WIDTH = 120;

export const isCompactDetailLayout = (columns: number): boolean =>
    columns <= DETAIL_MODAL_COMPACT_MAX_COLUMNS;

/** 窄版時節次表的寬度（含 2px 外框） */
export const scheduleTableWidth = (columns: number): number =>
    PERIOD_COLUMN_WIDTH + Math.max(1, columns) * DAY_COLUMN_WIDTH + 2;
