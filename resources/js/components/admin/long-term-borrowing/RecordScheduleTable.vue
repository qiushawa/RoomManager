<template>
    <div>
        <ul
            class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-a-text-muted"
        >
            <li class="flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-[2px] bg-success"></span
                >每週佔用節次
            </li>
        </ul>
        <div class="overflow-visible rounded-[6px] border border-a-border">
            <ScheduleGrid
                :week-dates="weekDates"
                :periods="periods"
                :model-value="selection"
                :show-header-date="false"
                :theme="isDark ? 'dark' : 'light'"
                readonly
            />
        </div>
    </div>
</template>

<script setup lang="ts">
import { ScheduleGrid } from '@/components/schedule';
import { useAdminTheme } from '@/composables/useAdminTheme';
import type { LongTermRecordDay, TimeSlotOption } from '@/types';
import {
    buildLongTermGridPeriods,
    buildLongTermWeekTemplate,
    daysToSelection,
    isoWeekdayOf,
} from '@/utils/longTermGrid';
import { computed } from 'vue';

/**
 * 長期借用紀錄的節次表（唯讀）：欄為這筆紀錄佔用的星期、列為節次，
 * 與手動新增／主頁借用表格相同的節次顯示（第一節、中午午休…）。
 */
const props = defineProps<{
    days: LongTermRecordDay[];
    timeSlots: TimeSlotOption[];
}>();

const { isDark } = useAdminTheme();

const periods = computed(() => buildLongTermGridPeriods(props.timeSlots));

const weekDates = computed(() => {
    const occupied = new Set(props.days.map((day) => day.day_of_week));
    return buildLongTermWeekTemplate().filter((day) =>
        occupied.has(isoWeekdayOf(day.fullDate) ?? 0),
    );
});

const selection = computed(() =>
    daysToSelection(props.days, periods.value, weekDates.value),
);
</script>
