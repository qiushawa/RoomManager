<template>
    <!-- 節次選取：圖例＋佔用狀態＋週課表（手動新增與修改紀錄共用） -->
    <div class="border-t border-a-border px-4 pt-3 pb-4">
        <div class="mb-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5">
            <h3 class="text-xs font-medium text-a-text-muted">{{ title }}</h3>
            <ul
                class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-a-text-muted"
            >
                <li class="flex items-center gap-1.5">
                    <span class="h-2.5 w-2.5 rounded-[2px] bg-neutral/90"></span
                    >課表／長期借用
                </li>
                <li class="flex items-center gap-1.5">
                    <span
                        class="h-2.5 w-2.5 rounded-[2px] bg-info/90 opacity-35"
                    ></span
                    >短期待審（數字＝天數）
                </li>
                <li class="flex items-center gap-1.5">
                    <span
                        class="h-2.5 w-2.5 rounded-[2px] bg-warning/90 opacity-35"
                    ></span
                    >短期已核准
                </li>
                <li class="flex items-center gap-1.5">
                    <span class="h-2.5 w-2.5 rounded-[2px] bg-success"></span
                    >已選取
                </li>
            </ul>
            <span
                class="admin-num ml-auto text-xs"
                :class="
                    statusError ? TONE_TEXT_CLASSES.danger : 'text-a-text-dim'
                "
            >
                {{ statusText }}
            </span>
        </div>
        <p v-if="hint" class="mb-2 text-xs text-a-text-dim">{{ hint }}</p>
        <div class="overflow-visible rounded-[6px] border border-a-border">
            <ScheduleGrid
                :week-dates="weekDates"
                :periods="periods"
                :occupied-data="occupiedData"
                :hint-data="hintData"
                :model-value="modelValue"
                :show-header-date="false"
                :allow-cross-date-selection="allowCrossDateSelection"
                :allow-occupied-selection="true"
                :theme="isDark ? 'dark' : 'light'"
                @update:model-value="
                    (slots: SelectedSlot[]) => emit('update:modelValue', slots)
                "
                @occupied-click="(payload) => emit('occupied-click', payload)"
            />
        </div>
    </div>
</template>

<script setup lang="ts">
import { ScheduleGrid } from '@/components/schedule';
import { useAdminTheme } from '@/composables/useAdminTheme';
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import type { OccupiedData, Period, SelectedSlot, WeekDate } from '@/types';

withDefaults(
    defineProps<{
        weekDates: WeekDate[];
        periods: Period[];
        modelValue: SelectedSlot[];
        occupiedData?: OccupiedData;
        hintData?: OccupiedData;
        statusText?: string;
        statusError?: boolean;
        allowCrossDateSelection?: boolean;
        title?: string;
        hint?: string;
    }>(),
    {
        occupiedData: () => ({}),
        hintData: () => ({}),
        statusText: '',
        statusError: false,
        allowCrossDateSelection: true,
        title: '節次選取',
        hint: '',
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: SelectedSlot[]): void;
    (
        e: 'occupied-click',
        payload: { date: string; period: string; item: unknown },
    ): void;
}>();

const { isDark } = useAdminTheme();
</script>
