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
                    v-if="loading"
                    class="flex items-center gap-1 text-a-text-dim"
                >
                    <LoaderCircle
                        class="h-3 w-3 animate-spin"
                        aria-hidden="true"
                    />載入其他佔用…
                </li>
                <li v-else-if="loadError" :class="TONE_TEXT_CLASSES.danger">
                    其他佔用載入失敗
                    <button
                        type="button"
                        class="ml-1 underline-offset-2 hover:underline"
                        @click="loadWeek(currentWeek, true)"
                    >
                        重試
                    </button>
                </li>
            </ul>

            <!-- 跨週申請：以週為單位分頁（只列出有申請日期的週） -->
            <div
                v-if="weeks.length > 1"
                class="ml-auto flex items-center gap-1 text-xs text-a-text-muted"
            >
                <button
                    type="button"
                    class="inline-flex h-6 w-6 items-center justify-center rounded-[4px] hover:bg-a-surface-hover disabled:opacity-40"
                    :disabled="page === 0"
                    @click="page--"
                >
                    <ChevronLeft class="h-3.5 w-3.5" aria-hidden="true" />
                    <span class="sr-only">上一週</span>
                </button>
                <span class="admin-num"
                    >{{ weekRangeLabel }}（{{ page + 1 }} /
                    {{ weeks.length }}）</span
                >
                <button
                    type="button"
                    class="inline-flex h-6 w-6 items-center justify-center rounded-[4px] hover:bg-a-surface-hover disabled:opacity-40"
                    :disabled="page >= weeks.length - 1"
                    @click="page++"
                >
                    <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                    <span class="sr-only">下一週</span>
                </button>
            </div>
        </div>

        <div class="overflow-visible rounded-[6px] border border-a-border">
            <ScheduleGrid
                :week-dates="weekDates"
                :periods="periods"
                :model-value="selectedSlots"
                :occupied-data="mergedData"
                :theme="isDark ? 'dark' : 'light'"
                readonly
                linkable
                @open-links="emit('open-links', $event)"
            />
        </div>
    </div>
</template>

<script setup lang="ts">
import { fetchBookingWeekOccupancy } from '@/api/adminBookings';
import { ScheduleGrid } from '@/components/schedule';
import { useAdminTheme } from '@/composables/useAdminTheme';
import { STATUS_COLORS } from '@/constants';
import {
    CONFLICT_TYPE_CONFIG,
    TONE_TEXT_CLASSES,
} from '@/constants/bookingWorkspace';
import type {
    AdminBookingItem,
    BookingConflictType,
    OccupiedData,
    OccupiedItem,
    OccupiedStatus,
    Period,
    RecordLink,
    SelectedSlot,
    WeekDate,
} from '@/types';
import { formatSlotLabel } from '@/utils';
import { ChevronLeft, ChevronRight, LoaderCircle } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

/**
 * 申請的節次表（唯讀）：以週一到週日顯示申請日期所在的整週，
 * 並疊上該教室的其他佔用（課表、長期借用、其他申請、假日），與主頁借用表格相同。
 * 申請的節次以「已選取」顯示；與其他安排重疊的節次改以衝突狀態顯示，滑鼠移上可看對象。
 */
const props = defineProps<{
    booking: AdminBookingItem;
    periods: Period[];
}>();

const emit = defineEmits<{
    /** 點選其他佔用格：開啟該筆紀錄 */
    (e: 'open-links', links: RecordLink[]): void;
}>();

const WEEKDAYS = ['日', '一', '二', '三', '四', '五', '六'];

/** 後端衝突類型 → 節次表狀態色 */
const CONFLICT_STATUS: Record<BookingConflictType, OccupiedStatus> = {
    course: 'conflict_schedule',
    booking: 'conflict_short_term_approved',
    holiday: 'holiday',
};

/** 申請節次上若有其他佔用（但不在後端衝突清單中），依佔用種類轉成對應的衝突狀態 */
const OVERLAP_STATUS: Partial<Record<OccupiedStatus, OccupiedStatus>> = {
    pending: 'conflict_short_term_pending',
    approved: 'conflict_short_term_approved',
    course: 'conflict_schedule',
    holiday: 'holiday',
};

const { isDark } = useAdminTheme();

// --- 日期工具（本地時區，避免 UTC 位移） ---
const parseDate = (value: string) => {
    const [y, m, d] = value.split('-').map(Number);
    return new Date(y, m - 1, d);
};
const toDateString = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const mondayOf = (value: string) => {
    const date = parseDate(value);
    date.setDate(date.getDate() - ((date.getDay() + 6) % 7));
    return toDateString(date);
};
const addDays = (value: string, days: number) => {
    const date = parseDate(value);
    date.setDate(date.getDate() + days);
    return toDateString(date);
};

const dateRows = computed(() =>
    props.booking.booking_dates.length
        ? props.booking.booking_dates
        : [{ date: props.booking.date, time_slots: props.booking.time_slots }],
);

/** 有申請日期的週（以週一表示），依時間排序 */
const weeks = computed(() =>
    [...new Set(dateRows.value.map((row) => mondayOf(row.date)))].sort(),
);

const page = ref(0);
const currentWeek = computed(
    () =>
        weeks.value[Math.min(page.value, weeks.value.length - 1)] ??
        mondayOf(props.booking.date),
);

const weekDates = computed<WeekDate[]>(() =>
    Array.from({ length: 7 }, (_, index) => {
        const fullDate = addDays(currentWeek.value, index);
        const date = parseDate(fullDate);
        return {
            date: String(date.getDate()).padStart(2, '0'),
            dayName: WEEKDAYS[date.getDay()],
            fullDate,
        };
    }),
);

const weekRangeLabel = computed(
    () =>
        `${currentWeek.value.slice(5)} – ${addDays(currentWeek.value, 6).slice(5)}`,
);

// --- 其他佔用：依週載入並快取（同一筆申請內切換週不重複請求） ---
const cache = ref(new Map<string, OccupiedData>());
const loading = ref(false);
const loadError = ref(false);
let controller: AbortController | null = null;
let requestSeq = 0;

const loadWeek = async (weekStart: string, force = false) => {
    if (!force && cache.value.has(weekStart)) return;
    controller?.abort();
    controller = new AbortController();
    const seq = ++requestSeq;
    loading.value = true;
    loadError.value = false;
    try {
        const data = await fetchBookingWeekOccupancy(
            props.booking.id,
            weekStart,
            controller.signal,
        );
        if (seq !== requestSeq) return;
        const next = new Map(cache.value);
        next.set(weekStart, data);
        cache.value = next;
    } catch {
        if (seq === requestSeq) loadError.value = true;
    } finally {
        if (seq === requestSeq) loading.value = false;
    }
};

watch(
    () => props.booking.id,
    () => {
        page.value = 0;
        cache.value = new Map();
    },
);

watch(
    [() => props.booking.id, currentWeek],
    () => loadWeek(currentWeek.value),
    { immediate: true },
);

onBeforeUnmount(() => controller?.abort());

// --- 申請節次 ---
const periodByName = computed(
    () => new Map(props.periods.map((period) => [period.code, period])),
);

const selectedSlots = computed<SelectedSlot[]>(() =>
    dateRows.value.flatMap(({ date, time_slots }) => {
        const dayName = WEEKDAYS[parseDate(date).getDay()];
        return time_slots
            .map((name) => periodByName.value.get(name))
            .filter((period): period is Period => Boolean(period))
            .map((period) => ({
                date,
                period: period.code,
                id: period.id,
                label: formatSlotLabel(date, dayName, period.label),
            }));
    }),
);

const toItem = (raw: OccupiedItem | OccupiedStatus): OccupiedItem =>
    typeof raw === 'string' ? { status: raw } : raw;

/**
 * 其他佔用加上可點選的紀錄連結；短期申請的提示改為「日期、申請人、事由」，
 * 課表／長期借用維持原本的課程、指導老師。
 */
const withLinks = (
    date: string,
    raw: OccupiedItem | OccupiedStatus,
): OccupiedItem | OccupiedStatus => {
    const item = toItem(raw);
    if (item.booking_id) {
        return {
            ...item,
            details: [
                { label: '日期', value: date },
                { label: '申請人', value: item.applicant ?? '' },
                { label: '事由', value: item.title ?? '' },
            ],
            links: [
                {
                    kind: 'booking',
                    id: item.booking_id,
                    label: [item.applicant, date, item.title]
                        .filter(Boolean)
                        .join(' · '),
                },
            ],
        };
    }
    if (item.schedule_id) {
        return {
            ...item,
            links: [
                {
                    kind: 'long_term',
                    scheduleId: item.schedule_id,
                    label: [item.title, item.instructor]
                        .filter(Boolean)
                        .join(' · '),
                },
            ],
        };
    }
    return raw;
};

/** 其他佔用＋申請節次：申請節次無重疊時維持「已選取」，有重疊則以衝突狀態顯示 */
const mergedData = computed<OccupiedData>(() => {
    const others = cache.value.get(currentWeek.value) ?? {};
    const data: OccupiedData = {};
    for (const [date, slots] of Object.entries(others)) {
        data[date] = {};
        for (const [slot, raw] of Object.entries(slots))
            data[date][slot] = withLinks(date, raw);
    }

    const conflicts = new Map(
        props.booking.conflicts.map((conflict) => [
            `${conflict.date}|${conflict.slot}`,
            conflict,
        ]),
    );

    for (const { date, time_slots } of dateRows.value) {
        for (const slot of time_slots) {
            const conflict = conflicts.get(`${date}|${slot}`);
            const other = data[date]?.[slot];
            if (conflict) {
                data[date] ??= {};
                data[date][slot] = {
                    status: CONFLICT_STATUS[conflict.type],
                    title: `${CONFLICT_TYPE_CONFIG[conflict.type].label}：${conflict.title}`,
                    instructor: conflict.detail ?? undefined,
                    // 衝突格仍可點選開啟對方的紀錄
                    links: other ? toItem(other).links : undefined,
                };
            } else if (other) {
                const item = toItem(other);
                const status = OVERLAP_STATUS[item.status];
                if (status) data[date][slot] = { ...item, status };
                else delete data[date][slot];
            }
        }
    }
    return data;
});

// --- 圖例：只列出本週出現的狀態 ---
const LEGEND: Array<{ status: OccupiedStatus | 'selected'; label: string }> = [
    { status: 'selected', label: '申請節次' },
    { status: 'approved', label: '已借出' },
    { status: 'pending', label: '其他申請中' },
    { status: 'course', label: '課程／長期借用' },
    { status: 'holiday', label: '假日' },
    { status: 'conflict_schedule', label: '與課表／長期借用衝突' },
    { status: 'conflict_short_term_approved', label: '與已借出衝突' },
    { status: 'conflict_short_term_pending', label: '與其他申請重疊' },
];

const legend = computed(() => {
    const present = new Set<string>(['selected']);
    for (const slots of Object.values(mergedData.value)) {
        for (const raw of Object.values(slots)) present.add(toItem(raw).status);
    }
    return LEGEND.filter((item) => present.has(item.status)).map((item) => ({
        label: item.label,
        color: STATUS_COLORS[item.status],
    }));
});
</script>
