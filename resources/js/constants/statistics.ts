/**
 * 數據統計圖表設定。
 *
 * 色彩取自 dataviz 參考色票（已通過 CVD／對比驗證），淺色與深色各自選定，非自動反轉。
 * 每張圖皆為單一系列：借用相關 = 系列 1（藍），問題相關 = 系列 2（橘）。
 * 橘色在白底對比低於 3:1，因此頁面提供完整資料表作為替代閱讀方式。
 */

export type ChartSeries = 'borrow' | 'problem';

export const CHART_SERIES_COLORS: Record<
    'light' | 'dark',
    Record<ChartSeries, string>
> = {
    light: { borrow: '#257de0', problem: '#f47230' },
    dark: { borrow: '#338ced', problem: '#e76624' },
};

export const CHART_INK: Record<
    'light' | 'dark',
    { text: string; grid: string; tooltipBg: string; tooltipText: string }
> = {
    light: {
        text: '#64748b',
        grid: '#eef2f6',
        tooltipBg: '#0f172a',
        tooltipText: '#f8fafc',
    },
    dark: {
        text: '#94a3b8',
        grid: '#1e293b',
        tooltipBg: '#f8fafc',
        tooltipText: '#0f172a',
    },
};

/** 長條圖標記規格：最粗 24px、資料端 4px 圓角、從基線長出 */
export const BAR_MARK = {
    maxBarThickness: 24,
    borderRadius: 4,
} as const;
