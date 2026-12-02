export interface Room {
    id: number;
    code: string;
    name: string;
}

export interface Building {
    name: string;
    rooms: Room[];
}

export interface Period {
    id: number;
    code: string;
    label: string;
    start_time?: string;
    end_time?: string;
}

export interface WeekDate {
    date: string;
    dayName: string;
    fullDate: string;
}

export type OccupiedStatus =
    | 'approved'
    | 'pending'
    | 'course'
    | 'holiday'
    | 'conflict_short_term_pending'
    | 'conflict_short_term_approved'
    | 'conflict_schedule';

export interface OccupiedItem {
    status: OccupiedStatus;
    title?: string;
    instructor?: string;
    applicant?: string;
    marker?: string;
    remaining_count?: number;
    conflict_key?: string;
    booking_id?: number;
    /** 後台：來源的課表／長期借用列 id */
    schedule_id?: number;
    /** 即使表格允許點選佔用格，此格仍不可選（例如長期借用表格中的既有課表） */
    locked?: boolean;
    /** 後台：滑鼠提示要顯示的欄位（有值時取代預設的課程／指導老師／申請人） */
    details?: OccupiedDetail[];
    /** 後台：點選此格可開啟的紀錄（同一格可能有多筆） */
    links?: RecordLink[];
}

export interface OccupiedDetail {
    label: string;
    value: string;
}

/** 可從節次表開啟的紀錄：短期申請或長期借用（以其中一列 course_schedule 指向整筆紀錄） */
export type RecordLink =
    | { kind: 'booking'; id: number; label: string }
    | { kind: 'long_term'; scheduleId: number; label: string };

export type OccupiedData = Record<
    string,
    Record<string, OccupiedItem | OccupiedStatus>
>;

export interface HighlightInfo {
    date: string;
    slots: string[];
}

export interface SelectedSlot {
    date: string;
    period: string;
    id: number;
    label: string;
}

export type Step = 1 | 2;

/** 每日節次清單的一行（DetailSlotList）：「2026-11-30 (一)　1、2、午休」 */
export interface DetailSlotItem {
    key: string | number;
    label: string;
    sublabel?: string;
    /** 原始節次名稱（顯示時轉成阿拉伯數字） */
    slots: string[];
    /** 衝突的節次名稱，以警示色標示 */
    conflicts?: Set<string>;
}

export interface ApplicantForm {
    name: string;
    identity_code: string;
    email: string;
    phone: string;
    department: string;
    teacher: string;
    reason: string;
}

export interface Booking {
    id: number;
    user_name: string;
    classroom_name: string;
    date: string;
    status: 0 | 1 | 2 | 3; // 0: pending, 1: approved, 2: rejected, 3: cancelled
}

export * from './admin';
export * from './bookingCancellation';
export * from './home';
export * from './longTermBorrowing';
