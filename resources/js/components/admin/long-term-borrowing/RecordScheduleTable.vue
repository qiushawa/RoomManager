<template>
    <div>
        <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1">
            <ul
                class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-a-text-muted"
            >
                <li
                    v-for="item in legend"
                    :key="item.label"
                    class="flex items-center gap-1.5"
                >
                    <span
                        class="h-2.5 w-2.5 rounded-[2px]"
                        :class="item.color"
                    ></span
                    >{{ item.label }}
                </li>
                <li
                    v-if="occupancy.loading.value"
                    class="flex items-center gap-1 text-a-text-dim"
                >
                    <LoaderCircle
                        class="h-3 w-3 animate-spin"
                        aria-hidden="true"
                    />載入其他佔用…
                </li>
                <li
                    v-else-if="occupancy.error.value"
                    :class="TONE_TEXT_CLASSES.danger"
                >
                    {{ occupancy.error.value }}
                    <button
                        type="button"
                        class="ml-1 underline-offset-2 hover:underline"
                        @click="occupancy.reload"
                    >
                        重試
                    </button>
                </li>
            </ul>
            <span class="ml-auto text-xs text-a-text-dim">{{ scopeText }}</span>
        </div>

        <div class="overflow-visible rounded-[6px] border border-a-border">
            <ScheduleGrid
                :week-dates="weekDates"
                :periods="periods"
                :model-value="selection"
                :occupied-data="occupiedData"
                :hint-data="occupancy.hintData.value"
                :show-header-date="false"
                :theme="isDark ? 'dark' : 'light'"
                readonly
                linkable
                @open-links="emit('open-links', $event)"
            />
        </div>
    </div>
</template>

<script setup lang="ts">
import { ScheduleGrid } from '@/components/schedule';
import { useAdminTheme } from '@/composables/useAdminTheme';
import { useLongTermOccupancy } from '@/composables/useLongTermOccupancy';
import { STATUS_COLORS } from '@/constants';
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import type {
    LongTermRecord,
    OccupiedData,
    OccupiedItem,
    OccupiedStatus,
    RecordLink,
    TimeSlotOption,
} from '@/types';
import {
    buildLongTermGridPeriods,
    buildLongTermWeekTemplate,
    daysToSelection,
} from '@/utils/longTermGrid';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * 長期借用紀錄的節次表（唯讀），與短期申請詳情相同的呈現：
 * 欄為週一至週日、列為節次；這筆紀錄的節次以「已選取」顯示，
 * 並疊上紀錄期間內該教室的其他佔用（課表／長期借用、短期借用）。
 * 與其他安排重疊的節次改以衝突狀態顯示。
 */
const props = defineProps<{
    record: LongTermRecord;
    timeSlots: TimeSlotOption[];
}>();

const emit = defineEmits<{
    /** 點選其他佔用格：開啟該筆紀錄 */
    (e: 'open-links', links: RecordLink[]): void;
}>();

const { isDark } = useAdminTheme();

const periods = computed(() => buildLongTermGridPeriods(props.timeSlots));
const weekDates = computed(() => buildLongTermWeekTemplate());
const selection = computed(() =>
    daysToSelection(props.record.days, periods.value, weekDates.value),
);

// 紀錄期間內的其他佔用（排除這筆紀錄自己的列）
const occupancy = useLongTermOccupancy(
    () => ({
        classroomId: props.record.classroom?.id ?? '',
        startDate: props.record.start_date ?? '',
        endDate: props.record.end_date ?? '',
        periods: periods.value.map((period) => Number(period.code)),
        excludeScheduleIds: props.record.schedule_ids,
        // 已結束的紀錄檢視當時的佔用；其餘只看今天起（過去的節次是紀錄，不算衝突）
        includePast: props.record.status === 'ended',
    }),
    () => weekDates.value,
);

const scopeText = computed(() =>
    props.record.status === 'ended'
        ? '紀錄期間內每週的佔用；短期借用格內數字為天數'
        : '今天起每週的佔用（過去的節次為紀錄，不計入）；短期借用格內數字為天數',
);

const ownKeys = computed(
    () => new Set(selection.value.map((slot) => `${slot.date}|${slot.period}`)),
);

const toItem = (raw: OccupiedItem | OccupiedStatus): OccupiedItem =>
    typeof raw === 'string' ? { status: raw } : raw;

/**
 * 課表／長期借用顯示為佔用；這筆紀錄的節次若與其他安排重疊，改以衝突狀態顯示
 * （短期借用的重疊由 hintData 以淡色＋天數呈現，選取的 ✓ 仍可見）。
 */
const occupiedData = computed<OccupiedData>(() => {
    const data: OccupiedData = {};
    for (const [date, slots] of Object.entries(occupancy.lockedData.value)) {
        for (const [period, raw] of Object.entries(slots)) {
            const item = toItem(raw);
            data[date] ??= {};
            data[date][period] = ownKeys.value.has(`${date}|${period}`)
                ? { ...item, status: 'conflict_schedule', locked: false }
                : item;
        }
    }
    return data;
});

const legend = computed(() => {
    const items: Array<{ label: string; color: string }> = [
        { label: '這筆紀錄', color: STATUS_COLORS.selected },
    ];
    const locked = Object.values(occupiedData.value).flatMap((slots) =>
        Object.values(slots).map((raw) => toItem(raw).status),
    );
    if (locked.includes('course'))
        items.push({ label: '課表／長期借用', color: STATUS_COLORS.course });
    if (Object.keys(occupancy.hintData.value).length)
        items.push({ label: '短期借用', color: STATUS_COLORS.pending });
    if (locked.includes('conflict_schedule'))
        items.push({
            label: '與課表／長期借用重疊',
            color: STATUS_COLORS.conflict_schedule,
        });
    return items;
});
</script>
