import type { Component } from 'vue';
import { Ban, Building2, CalendarRange, ChartColumn, History, Inbox, Settings } from 'lucide-vue-next';

export interface AdminNavItem {
    label: string;
    href: string;
    icon: Component;
    /** 顯示待審核數量徽章 */
    showPendingCount?: boolean;
}

/**
 * 後台側邊欄選單。新增頁面只需在此加一筆設定。
 * 「審核列表」已整併進審核工作區的「待審核」頁籤，路由保留但不再列於選單。
 */
export const ADMIN_NAV_ITEMS: AdminNavItem[] = [
    { label: '審核工作區', href: '/admin/dashboard', icon: Inbox, showPendingCount: true },
    { label: '數據統計', href: '/admin/statistics', icon: ChartColumn },
    { label: '短期借用紀錄', href: '/admin/borrowing-records', icon: History },
    { label: '長期借用管理', href: '/admin/long-term-borrowing', icon: CalendarRange },
    { label: '教室管理', href: '/admin/rooms', icon: Building2 },
    { label: '黑名單管理', href: '/admin/users', icon: Ban },
    { label: '系統設定', href: '/admin/settings', icon: Settings },
];
