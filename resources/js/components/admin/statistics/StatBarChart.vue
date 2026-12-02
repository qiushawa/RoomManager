<template>
    <div class="relative" :style="{ height: `${height / 16}rem` }">
        <p
            v-if="isEmpty"
            class="absolute inset-0 flex items-center justify-center text-[0.8125rem] text-a-text-dim"
        >
            {{ emptyText }}
        </p>
        <Bar
            v-else
            :data="chartData"
            :options="chartOptions"
            :aria-label="description"
            role="img"
        />
    </div>
</template>

<script setup lang="ts">
import { useAdminTheme } from '@/composables/useAdminTheme';
import {
    BAR_MARK,
    CHART_INK,
    CHART_SERIES_COLORS,
    type ChartSeries,
} from '@/constants/statistics';
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    LinearScale,
    Tooltip,
    type ChartData,
    type ChartOptions,
    type TooltipItem,
} from 'chart.js';
import { computed } from 'vue';
import { Bar } from 'vue-chartjs';

ChartJS.register(BarElement, CategoryScale, LinearScale, Tooltip);

/**
 * 單一系列長條圖（無圖例：標題即說明系列）。
 * 懸停顯示數值；額外說明可透過 tooltipDetail 補充（例如完善率的借用／問題次數）。
 */
const props = withDefaults(
    defineProps<{
        labels: string[];
        values: Array<number | null>;
        series: ChartSeries;
        /** 數值單位，例如「次」、「%」 */
        unit?: string;
        horizontal?: boolean;
        height?: number;
        /** y 軸上限（例如百分比固定 100） */
        max?: number;
        emptyText?: string;
        /** 圖表的無障礙描述 */
        description: string;
        tooltipDetail?: (index: number) => string | string[] | null;
    }>(),
    {
        unit: '次',
        horizontal: false,
        height: 240,
        max: undefined,
        emptyText: '本學期尚無資料',
        tooltipDetail: undefined,
    },
);

const { isDark } = useAdminTheme();
const mode = computed(() => (isDark.value ? 'dark' : 'light'));

const isEmpty = computed(() => props.values.every((value) => !value));

const chartData = computed<ChartData<'bar', Array<number | null>>>(() => ({
    labels: props.labels,
    datasets: [
        {
            data: props.values,
            backgroundColor: CHART_SERIES_COLORS[mode.value][props.series],
            hoverBackgroundColor: CHART_SERIES_COLORS[mode.value][props.series],
            maxBarThickness: BAR_MARK.maxBarThickness,
            borderRadius: BAR_MARK.borderRadius,
            // 只圓角資料端，基線端保持方角
            borderSkipped: 'start',
        },
    ],
}));

const formatValue = (value: number | null) =>
    value === null
        ? '—'
        : `${props.unit === '%' ? value.toFixed(1) : value}${props.unit === '%' ? '%' : ` ${props.unit}`}`;

const chartOptions = computed<ChartOptions<'bar'>>(() => {
    const ink = CHART_INK[mode.value];
    const valueAxis = {
        beginAtZero: true,
        max: props.max,
        border: { display: false },
        grid: { color: ink.grid, drawTicks: false },
        ticks: {
            color: ink.text,
            padding: 6,
            precision: 0,
            font: { size: 12.5, family: 'inherit' },
            callback: (value: string | number) =>
                props.unit === '%' ? `${value}%` : value,
        },
    };
    const categoryAxis = {
        border: { color: ink.grid },
        grid: { display: false },
        ticks: {
            color: ink.text,
            font: { size: 12.5, family: 'inherit' },
            autoSkip: false,
            maxRotation: 45,
        },
    };

    return {
        indexAxis: props.horizontal ? 'y' : 'x',
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 200 },
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: ink.tooltipBg,
                titleColor: ink.tooltipText,
                bodyColor: ink.tooltipText,
                footerColor: ink.tooltipText,
                displayColors: false,
                padding: 8,
                cornerRadius: 4,
                callbacks: {
                    label: (item: TooltipItem<'bar'>) =>
                        formatValue(item.raw as number | null),
                    footer: (items: TooltipItem<'bar'>[]) =>
                        (items[0] &&
                            props.tooltipDetail?.(items[0].dataIndex)) ??
                        '',
                },
            },
        },
        scales: props.horizontal
            ? { x: valueAxis, y: categoryAxis }
            : { x: categoryAxis, y: valueAxis },
    } as ChartOptions<'bar'>;
});
</script>
