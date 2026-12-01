export interface AdminDataTableHeader {
    label: string;
    align?: 'left' | 'center' | 'right';
}

/* ------------------------------------------------------------------
 * 短期借用（審核工作區）
 * ------------------------------------------------------------------ */

export type BookingStatusEnum =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'cancelled';

/** 後端 PATCH /admin/bookings/{id}/status 接受的狀態值 */
export type BookingStatusCode = 0 | 1 | 2 | 3;

export type BookingConflictType = 'booking' | 'course' | 'holiday';

export interface BookingConflict {
    type: BookingConflictType;
    date: string;
    slot: string;
    title: string;
    detail: string | null;
    booking_id: number | null;
}

export interface AdminBookingBorrower {
    name: string;
    identity_code: string;
    department: string | null;
    email: string | null;
    phone: string | null;
}

export interface AdminBookingClassroom {
    code: string;
    name: string;
    building: string | null;
}

export interface AdminBookingDateItem {
    date: string;
    time_slots: string[];
}

export interface AdminBookingItem {
    id: number;
    date: string;
    date_summary?: string;
    is_multi_day?: boolean;
    status: BookingStatusCode;
    status_enum: BookingStatusEnum;
    reason: string | null;
    teacher: string | null;
    rejection_reason: string | null;
    created_at: string;
    reviewed_at: string | null;
    borrower: AdminBookingBorrower | null;
    classroom: AdminBookingClassroom | null;
    time_slots: string[];
    booking_dates: AdminBookingDateItem[];
    conflicts: BookingConflict[];
}

/** 狀態篩選：'all' 代表不限狀態 */
export type BookingStatusFilter = BookingStatusEnum | 'all';

/** 待辦狀態列的快速篩選旗標 */
export type BookingQuickFlag = '' | 'conflict' | 'today';

export interface BookingWorkspaceFilters {
    status: BookingStatusFilter;
    search: string;
    building: string;
    flag: BookingQuickFlag;
    /** 使用日期（YYYY-MM-DD），空字串代表不限 */
    date: string;
}

export interface BookingWorkspaceSummary {
    pending: number;
    conflict: number;
    today: number;
}

/* ------------------------------------------------------------------
 * 其他管理頁
 * ------------------------------------------------------------------ */

export interface AdminClassroomItem {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    bookings_count: number;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from?: number | null;
    to?: number | null;
    links: PaginationLink[];
}

export interface BlacklistReasonOption {
    id: number;
    reason: string;
}

export interface BlacklistListItem {
    id: number;
    borrower_identity_code: string;
    borrower_name: string | null;
    borrower_department: string | null;
    classroom_code: string | null;
    banned_until: string | null;
    reasons: string[];
}

/** 系統的學期資料（學年為民國年，1 = 上學期、2 = 下學期） */
export interface SemesterTerm {
    academic_year: number;
    semester: 1 | 2;
    start_date: string;
    end_date: string;
}

export interface SemesterItem extends SemesterTerm {
    id: number;
    display_name: string;
}

/* ------------------------------------------------------------------
 * 系統設定（後端 App\Services\SystemSettings）
 * ------------------------------------------------------------------ */

/** 短期申請規則，0 表示不限制 */
export interface BookingRulesSetting {
    min_advance_days: number;
    max_days: number;
    max_slots: number;
}

export type BlacklistDefaultMode = 'semester_end' | 'days';

export interface BlacklistDefaultSetting {
    mode: BlacklistDefaultMode;
    days: number;
}

/** 館別設定（格式同 config/school.php） */
export interface BuildingSetting {
    code: string;
    label: string;
    home_name: string;
    /** 教室代碼前綴，例如 ['BGC', 'GC'] */
    match_prefixes: string[];
    /** 校區（代號第 1 碼）與館別代碼，校方課表查詢時使用 */
    category: string;
    building: string;
}

export interface SystemSettingsProps {
    admin_emails: string[];
    booking_rules: BookingRulesSetting;
    blacklist_default: BlacklistDefaultSetting;
    buildings: BuildingSetting[];
    mail_templates: Record<MailType, MailTemplate>;
    mail_format: MailFormatSetting;
}

/** 系統郵件類型（後端 App\Services\Mail\MailTemplates） */
export type MailType =
    | 'booking_submitted'
    | 'booking_status'
    | 'admin_submitted';

/** 一封郵件可設定的文字；可使用 {申請人} 等代碼 */
export interface MailTemplate {
    subject: string;
    heading: string;
    intro: string;
    outro: string;
    button: string;
}

export type MailTemplateField = keyof MailTemplate;

/** 三封郵件共用的格式 */
export interface MailFormatSetting {
    date_format: string;
}

/** 編輯郵件用的輔助資料：預設內容（還原用）、可用代碼、日期格式 */
export interface MailMeta {
    defaults: Record<MailType, MailTemplate>;
    placeholders: Array<{ code: string; label: string }>;
    date_formats: Array<{ value: string; example: string }>;
}

/* ------------------------------------------------------------------
 * 數據統計（承接舊版「教室數據統計」）
 * ------------------------------------------------------------------ */

export interface StatisticsRoomRow {
    id: number;
    code: string;
    name: string | null;
    is_active: boolean;
    borrow_count: number;
    problem_count: number;
    /** 完善率 0–100；本學期無借用時為 null */
    perfect_rate: number | null;
    /** 依 reasons 順序排列的各問題次數 */
    problems_by_reason: number[];
}

export interface StatisticsReason {
    id: number;
    reason: string;
    count: number;
}

export interface StatisticsSlot {
    name: string;
    count: number;
}

export interface StatisticsSemesterOption {
    id: number;
    label: string;
}

export interface StatisticsPayload {
    semester: {
        id: number;
        label: string;
        start_date: string;
        end_date: string;
    } | null;
    semesters: StatisticsSemesterOption[];
    rooms: StatisticsRoomRow[];
    reasons: StatisticsReason[];
    slots: StatisticsSlot[];
    /** 未指定教室的問題次數（舊資料） */
    unassigned_problem_count: number;
}
