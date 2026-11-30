export type BuildingCode = 'BCB' | 'BGC' | 'BRA' | 'AIA' | string;
export type LongTermScheduleType = 'course' | 'manual' | 'borrowed';
export type ManualConflictKind =
    | 'schedule'
    | 'short_term_approved'
    | 'short_term_pending';
export type ShortTermResolution = 'review_pending' | 'reject_and_override';
export type ApprovedShortTermResolution = 'keep_short_term';
export type SlotResolutionAction =
    | 'cancel_slot'
    | 'review_pending'
    | 'reject_and_override'
    | 'defer_to_short_term'
    | 'override_with_long_term';

export interface ClassroomOption {
    id: number;
    code: string;
    name: string;
    has_imported?: boolean;
    building_code?: BuildingCode | null;
}

export interface BuildingOption {
    code: BuildingCode;
    label: string;
}

export interface TimeSlotOption {
    id: number;
    name: string;
    start_time?: string;
    end_time?: string;
}

export interface PreviewSchedule {
    classroom_id: number;
    time_slot_ids: number[];
    day_of_week: number;
    course_name: string;
    /** 開課班級（校方課表提供） */
    class_name?: string | null;
}

export interface WeekdayOption {
    value: number;
    label: string;
}

export interface ManualFormData {
    classroom_id: number | '';
    teacher_name: string;
    course_name: string;
    day_of_week: number[];
    start_date: string;
    end_date: string;
    periods: number[];
    slot_resolutions?: Record<string, SlotResolutionAction>;
}

export interface ManualConflictItem {
    id: number;
    conflict_kind: ManualConflictKind;
    day_of_week: number;
    start_slot: string;
    end_slot: string;
    start_date: string | null;
    end_date: string | null;
    type: LongTermScheduleType;
    source_label: string;
    course_name: string;
    teacher_name: string;
    is_protected: boolean;
    overlap_periods: number[];
    conflict_dates: string[];
    booking_id: number | null;
    booking_status: 'pending' | 'approved' | 'rejected' | 'cancelled' | null;
    applicant_name: string;
    /** 短期借用的事由 */
    reason?: string;
    conflict_slots?: ManualConflictSlot[];
}

export interface ManualConflictSlot {
    slot_key: string;
    day_of_week: number;
    period: number;
    date: string | null;
    booking_date_id: number | null;
    time_slot_id: number | null;
}

export interface ManualConflictSummary {
    total: number;
    schedule: number;
    approved_short_term: number;
    pending_short_term: number;
}

export interface ManualConflictResolution {
    approved_short_term?: ApprovedShortTermResolution;
    pending_short_term?: ShortTermResolution;
}

export interface SlotResolutionState {
    slotKey: string;
    dayOfWeek: number;
    period: number;
    conflictKind: ManualConflictKind;
    action: SlotResolutionAction | null;
}

/* ------------------------------------------------------------------
 * 長期借用紀錄（手動新增＋課表匯入，所有學期；一門課程／一筆手動借用為一筆）
 * ------------------------------------------------------------------ */

export type LongTermRecordKind = 'manual' | 'import';

export interface LongTermRecordClassroom {
    id: number;
    code: string;
    name: string | null;
}

/** 一筆紀錄在某個星期佔用的節次 */
export interface LongTermRecordDay {
    day_of_week: number;
    slots: string[];
    slot_ids: number[];
}

/**
 * 一筆長期借用紀錄。跨日的課程（例如週一、週三上課）仍為同一筆，
 * 後端對應多列 course_schedule（schedule_ids），修改與刪除皆以整筆為單位。
 */
export interface LongTermRecord {
    key: string;
    schedule_ids: number[];
    kind: LongTermRecordKind;
    type: LongTermScheduleType;
    classroom: LongTermRecordClassroom | null;
    course_name: string | null;
    /** 開課班級（課表匯入才有；用來辨識跨日上課的同一門課） */
    class_name: string | null;
    teacher_name: string | null;
    days: LongTermRecordDay[];
    /** 每週總節數 */
    slot_count: number;
    /** 生效期間（上課週）；與學期無關 */
    start_date: string | null;
    end_date: string | null;
    /** 依今天判斷的期間狀態 */
    status: LongTermRecordStatus | null;
    created_at: string | null;
    updated_at: string | null;
    /** 可刪除（匯入課程一律可；手動新增限期間尚未結束） */
    revocable: boolean;
    /** 可修改（期間尚未結束） */
    editable: boolean;
}

/** 長期借用的期間狀態：進行中／尚未開始／已結束 */
export type LongTermRecordStatus = 'active' | 'upcoming' | 'ended';

/** 已匯入課表的期間（依教室），用於標示「已匯入」與撤回 */
export interface ImportedCourseRange {
    classroom_id: number;
    start_date: string;
    end_date: string;
}

export interface LongTermRecordFilters {
    status: LongTermRecordStatus | '';
    kind: LongTermRecordKind | '';
    building: string;
    search: string;
}

export interface LongTermRecordsResponse {
    records: LongTermRecord[];
}

export interface LongTermRecordMutationResult {
    ok: boolean;
    message: string;
    conflicts?: string[];
    /** 欄位驗證錯誤（欄位 => 第一則訊息） */
    errors?: Record<string, string>;
}
