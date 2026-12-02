import type { Building, HighlightInfo, OccupiedData, Period } from './index';

export interface HomePageFilters {
    date: string;
    room_code?: string;
    highlight?: HighlightInfo | null;
}

/** 短期申請規則（後台「系統設定」；0 表示不限制） */
export interface BookingRules {
    min_advance_days: number;
    max_days: number;
    max_slots: number;
}

export interface HomePageProps {
    buildings: Building[];
    periods: Period[];
    allOccupiedData: Record<string, OccupiedData>;
    filters: HomePageFilters;
    bookingRules: BookingRules;
}
