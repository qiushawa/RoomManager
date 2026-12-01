/**
 * 工具函式統一匯出
 */

// App URL base helpers
export { getAppBasePath, getAppUrl, withBase } from './appBase';

// 日期相關
export {
    DAYS_LOOKUP,
    formatDateForDisplay,
    formatDateStringForDisplay,
    formatDateToYYYYMMDD,
    formatHeaderDate,
    formatTime,
    getWeekDates,
} from './date';
export type { WeekDateInfo } from './date';

// 時段相關
export {
    checkSlotsConsecutive,
    formatPeriodLabel,
    formatSlotLabel,
    toArabicPeriod,
} from './period';

// 教室相關
export { findRoomByCode } from './room';

// 長期借用相關
export {
    getRoomBuildingCode,
    inferBuildingCode,
    weekdayLabel,
} from './longTermBorrowing';

// 學期相關
export { defaultSemesterRange, semesterLabel } from './semester';
