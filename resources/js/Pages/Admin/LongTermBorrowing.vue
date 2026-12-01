<template>
    <Head title="長期借用管理 | Admin" />
    <AdminLayout title="長期借用管理">
        <div class="admin-page-container">
            <!-- 分頁 -->
            <div class="flex items-center gap-2">
                <AdminStatusTabs
                    :tabs="pageTabs"
                    :model-value="activeMode"
                    @select="
                        (value: string) =>
                            (activeMode = value as LongTermPageTab)
                    "
                />
            </div>

            <p
                v-if="$page.props.flash?.success"
                class="flex items-center gap-2 rounded-[6px] border px-3 py-2 text-[0.8125rem]"
                :class="TONE_CLASSES.success"
                role="status"
            >
                {{ $page.props.flash.success }}
            </p>

            <!-- ── 手動新增 ── -->
            <section
                v-if="activeMode === 'manual'"
                class="admin-panel overflow-visible"
            >
                <form @submit.prevent="handleManualSubmit">
                    <div
                        v-if="manualForm.errors.periods || manualConflictError"
                        class="flex items-start gap-2 border-b px-4 py-2 text-[0.8125rem]"
                        :class="
                            TONE_CLASSES[
                                manualForm.errors.periods ? 'danger' : 'warning'
                            ]
                        "
                        role="alert"
                    >
                        {{ manualForm.errors.periods || manualConflictError }}
                    </div>

                    <LongTermFormFields
                        v-model:classroom-id="manualForm.classroom_id"
                        v-model:start-date="manualForm.start_date"
                        v-model:end-date="manualForm.end_date"
                        v-model:teacher-name="manualForm.teacher_name"
                        v-model:course-name="manualForm.course_name"
                        :classrooms="classrooms"
                        :errors="manualForm.errors"
                        id-prefix="lt-manual"
                        quick-range-label="帶入至課表結束日"
                        :quick-range-disabled="!props.teachingEndDate"
                        @quick-range="applyQuickDateRange"
                    />

                    <!-- 選教室後即顯示該區間每週已佔用的節次 -->
                    <LongTermSlotPicker
                        :week-dates="manualWeekDates"
                        :periods="manualGridPeriods"
                        :occupied-data="manualGridOccupiedData"
                        :hint-data="occupancy.hintData.value"
                        :model-value="manualSelectedSlots"
                        :status-text="occupancyStatusText"
                        :status-error="Boolean(occupancy.error.value)"
                        @update:model-value="handleManualScheduleChange"
                        @occupied-click="handleManualOccupiedClick"
                    />

                    <!-- 底部操作列 -->
                    <div
                        class="flex items-center gap-3 border-t border-a-border bg-a-bg px-4 py-3"
                    >
                        <span
                            class="flex items-center gap-2 text-xs text-a-text-muted"
                        >
                            <LoaderCircle
                                v-if="manualConflictLoading"
                                class="h-3.5 w-3.5 animate-spin"
                                aria-hidden="true"
                            />
                            <template v-if="manualConflictLoading"
                                >衝突檢查中…</template
                            >
                            <template v-else>
                                已選
                                <span
                                    class="admin-num font-medium text-a-text-body"
                                    >{{ manualSelectedSlots.length }}</span
                                >
                                格，送出時自動檢查衝突
                            </template>
                        </span>
                        <button
                            type="submit"
                            :disabled="
                                !canSubmitManual || manualForm.processing
                            "
                            class="admin-btn admin-btn--lg admin-btn--primary ml-auto"
                        >
                            <LoaderCircle
                                v-if="manualForm.processing"
                                class="h-3.5 w-3.5 animate-spin"
                                aria-hidden="true"
                            />
                            {{ manualForm.processing ? '處理中…' : '確認新增' }}
                        </button>
                    </div>
                </form>

                <ConflictActionModal
                    :show="conflictActionModalOpen"
                    :loading="manualConflictLoading"
                    :active-conflict-slot="activeConflictSlot"
                    :weekday-name-map="WEEKDAY_NAME_MAP"
                    :period-label-text="periodLabelText"
                    @close="closeConflictActionModal"
                    @action="applyConflictAction"
                />
            </section>

            <!-- ── 課表匯入 ── -->
            <LongTermImportSection
                v-else-if="activeMode === 'import'"
                :classrooms="classrooms"
                :building-options="buildingOptions"
                :imported-course-ranges="importedCourseRanges"
                :time-slots="timeSlots"
                :semesters="semesters"
            />

            <!-- ── 借用紀錄（手動新增＋課表匯入） ── -->
            <LongTermRecordsSection
                v-else
                :building-options="buildingOptions"
                :classrooms="classrooms"
                :time-slots="timeSlots"
            />
        </div>
    </AdminLayout>
</template>

<script setup lang="ts">
import { AdminStatusTabs } from '@/components/admin/filters';
import {
    ConflictActionModal,
    LongTermFormFields,
    LongTermImportSection,
    LongTermRecordsSection,
    LongTermSlotPicker,
} from '@/components/admin/long-term-borrowing';
import { useLongTermOccupancy } from '@/composables/useLongTermOccupancy';
import { TONE_CLASSES } from '@/constants/bookingWorkspace';
import {
    LONG_TERM_PAGE_TABS,
    type LongTermPageTab,
} from '@/constants/longTermRecords';
import { AdminLayout } from '@/layouts';
import type {
    BuildingOption,
    ClassroomOption,
    ImportedCourseRange,
    ManualConflictItem,
    ManualConflictKind,
    ManualConflictSummary,
    ManualFormData,
    OccupiedData,
    Period,
    SelectedSlot,
    SemesterTerm,
    SlotResolutionAction,
    TimeSlotOption,
    WeekDate,
} from '@/types';
import { formatDateToYYYYMMDD, withBase } from '@/utils';
import { buildLongTermGridPeriods } from '@/utils/longTermGrid';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    classrooms: ClassroomOption[];
    buildingOptions: BuildingOption[];
    timeSlots: TimeSlotOption[];
    /** 目前（或即將開始）的匯入課表最晚結束日，供「帶入至課表結束日」使用；與學期無關 */
    teachingEndDate: string | null;
    importedCourseRanges: ImportedCourseRange[];
    /** 已建立的學期（匯入的學期尚未建立時提示新增） */
    semesters: SemesterTerm[];
}>();

// ── 常數 ──────────────────────────────────────────────
const WEEKDAY_NAME_MAP: Record<number, string> = {
    1: '一',
    2: '二',
    3: '三',
    4: '四',
    5: '五',
    6: '六',
    7: '日',
};

const FULL_WEEK_DAYS = [1, 2, 3, 4, 5, 6, 7] as const;
const MANUAL_LONG_TERM_DRAFT_KEY = 'admin-long-term-manual-draft-v1';

interface OccupiedClickPayload {
    date: string;
    period: string;
    item?: unknown;
}

interface ActiveConflictSlot {
    slotKey: string;
    dayOfWeek: number;
    period: number;
    kind: ManualConflictKind;
    conflictKey?: string;
    bookingId?: number;
}

interface ShortTermConflictEntry {
    date: string;
    conflictDate: string;
    period: number;
    dayOfWeek: number;
    slotKey: string;
    conflictKey: string;
    bookingId: number;
    kind: 'short_term_pending' | 'short_term_approved';
    typeText: string;
    counterpart: string;
}

interface ManualDraftPayload {
    manualForm: {
        classroom_id: number | '';
        teacher_name: string;
        course_name: string;
        day_of_week: number[];
        start_date: string;
        end_date: string;
        periods: number[];
    };
    manualSelectedSlots: SelectedSlot[];
    slotResolutionMap: Record<string, SlotResolutionAction>;
    manualConflicts: ManualConflictItem[];
    manualConflictSummary: ManualConflictSummary | null;
}

// ── 狀態 ──────────────────────────────────────────────
// 從其他頁面的節次表跳轉過來時（?tab=records&record=…）直接顯示借用紀錄
const initialTab = new URLSearchParams(window.location.search).get('tab');
const activeMode = ref<LongTermPageTab>(
    LONG_TERM_PAGE_TABS.some((tab) => tab.value === initialTab)
        ? (initialTab as LongTermPageTab)
        : 'manual',
);
const pageTabs = LONG_TERM_PAGE_TABS.map((tab) => ({
    label: tab.label,
    value: tab.value,
}));

// ── 手動表單 ──────────────────────────────────────────
const manualForm = useForm<ManualFormData>({
    classroom_id: '',
    teacher_name: '',
    course_name: '',
    day_of_week: [...FULL_WEEK_DAYS],
    start_date: '',
    end_date: '',
    periods: [],
    slot_resolutions: {},
});

const manualSelectedSlots = ref<SelectedSlot[]>([]);
const manualConflictLoading = ref(false);
const manualConflictError = ref('');
const manualConflicts = ref<ManualConflictItem[]>([]);
const manualConflictSummary = ref<ManualConflictSummary | null>(null);
const slotResolutionMap = ref<Record<string, SlotResolutionAction>>({});
const conflictActionModalOpen = ref(false);
const activeConflictSlot = ref<ActiveConflictSlot | null>(null);
const isRestoringDraft = ref(false);

// 節次代碼（code）維持 1..N 供後端對應；顯示名稱沿用時段名稱，與主頁借用表格相同（第一節、中午午休…）
const manualGridPeriods = computed<Period[]>(() =>
    buildLongTermGridPeriods(props.timeSlots),
);

const manualPeriodDisplayLabelByCode = computed<Record<number, string>>(() => {
    const map: Record<number, string> = {};

    manualGridPeriods.value.forEach((period) => {
        const periodCode = Number(period.code);
        if (Number.isFinite(periodCode)) {
            map[periodCode] = period.label;
        }
    });

    return map;
});

// 固定產生週一到週日，不再依賴 day_of_week
const manualWeekDates = computed<WeekDate[]>(() => {
    const today = new Date();
    const day = today.getDay();
    const mondayOffset = day === 0 ? -6 : 1 - day;
    const monday = new Date(today);
    monday.setDate(today.getDate() + mondayOffset);

    return [1, 2, 3, 4, 5, 6, 7].map((weekday) => {
        const target = new Date(monday);
        target.setDate(monday.getDate() + (weekday - 1));
        const fullDate = formatDateToYYYYMMDD(target);
        return {
            date: String(target.getDate()).padStart(2, '0'),
            dayName: WEEKDAY_NAME_MAP[weekday] ?? String(weekday),
            fullDate,
        };
    });
});

function applyQuickDateRange() {
    if (!props.teachingEndDate) return;
    const today = formatDateToYYYYMMDD(new Date());
    const end = props.teachingEndDate >= today ? props.teachingEndDate : today;
    manualForm.start_date = today;
    manualForm.end_date = end;
}

function isoWeekdayFromDateString(dateString: string): number | null {
    const [yearText, monthText, dayText] = dateString.split('-');
    const year = Number(yearText);
    const month = Number(monthText);
    const day = Number(dayText);

    if (
        !Number.isFinite(year) ||
        !Number.isFinite(month) ||
        !Number.isFinite(day)
    ) {
        return null;
    }

    const date = new Date(year, month - 1, day);
    if (Number.isNaN(date.getTime())) return null;

    const jsWeekday = date.getDay();
    return jsWeekday === 0 ? 7 : jsWeekday;
}

// manualDateToWeekdayMap 從 manualWeekDates 直接建立，不再依賴 day_of_week
const manualDateToWeekdayMap = computed<Record<string, number>>(() => {
    const mapping: Record<string, number> = {};

    manualWeekDates.value.forEach((day) => {
        const weekday = isoWeekdayFromDateString(day.fullDate);
        if (weekday) {
            mapping[day.fullDate] = weekday;
        }
    });

    return mapping;
});

const slotKindPriority: Record<ManualConflictKind, number> = {
    short_term_pending: 1,
    short_term_approved: 2,
    schedule: 3,
};

const validActionsByKind: Record<ManualConflictKind, SlotResolutionAction[]> = {
    schedule: ['cancel_slot'],
    short_term_pending: ['review_pending', 'reject_and_override'],
    short_term_approved: ['defer_to_short_term', 'override_with_long_term'],
};

function toSlotKey(dayOfWeek: number, period: number): string {
    return `${dayOfWeek}:${period}`;
}

function toCellKey(date: string, period: number): string {
    return `${date}|${period}`;
}

function buildShortTermConflictResolutionKey(
    slotKey: string,
    bookingDateId: number,
    timeSlotId: number,
): string {
    return `${slotKey}|bd:${bookingDateId}|ts:${timeSlotId}`;
}

function periodLabelText(period: number): string {
    return manualPeriodDisplayLabelByCode.value[period] ?? String(period);
}

function removeSelectedSlotByWeekdayPeriod(dayOfWeek: number, period: number) {
    manualSelectedSlots.value = manualSelectedSlots.value.filter((slot) => {
        const weekday = isoWeekdayFromDateString(slot.date);
        return !(weekday === dayOfWeek && Number(slot.period) === period);
    });
}

const conflictKindBySlot = computed<Record<string, ManualConflictKind>>(() => {
    const mapped: Record<string, ManualConflictKind> = {};

    manualConflicts.value.forEach((item) => {
        const weekdays =
            item.conflict_kind === 'schedule'
                ? [item.day_of_week]
                : Array.from(
                      new Set(
                          item.conflict_dates
                              .map((date) => isoWeekdayFromDateString(date))
                              .filter(
                                  (weekday): weekday is number => !!weekday,
                              ),
                      ),
                  );

        weekdays.forEach((weekday) => {
            item.overlap_periods.forEach((period) => {
                const key = toSlotKey(weekday, period);
                const currentKind = mapped[key];
                if (
                    !currentKind ||
                    slotKindPriority[item.conflict_kind] >
                        slotKindPriority[currentKind]
                ) {
                    mapped[key] = item.conflict_kind;
                }
            });
        });
    });

    return mapped;
});

const selectedSlotKeySet = computed<Set<string>>(
    () =>
        new Set(
            manualSelectedSlots.value
                .map((slot) => {
                    const weekday = isoWeekdayFromDateString(slot.date);
                    const period = Number(slot.period);
                    if (!weekday || !Number.isFinite(period) || period <= 0)
                        return null;
                    return toSlotKey(weekday, period);
                })
                .filter((slotKey): slotKey is string => !!slotKey),
        ),
);

const shortTermConflictEntries = computed<ShortTermConflictEntry[]>(() => {
    const entries: ShortTermConflictEntry[] = [];
    const dateToWeekday = manualDateToWeekdayMap.value;

    const datesByWeekday = new Map<number, string[]>();
    manualWeekDates.value.forEach((day) => {
        const weekday = dateToWeekday[day.fullDate];
        if (!weekday) return;
        if (!datesByWeekday.has(weekday)) datesByWeekday.set(weekday, []);
        datesByWeekday.get(weekday)?.push(day.fullDate);
    });

    manualConflicts.value.forEach((item) => {
        if (
            item.conflict_kind !== 'short_term_pending' &&
            item.conflict_kind !== 'short_term_approved'
        ) {
            return;
        }

        const typeText = conflictTypeText(item.conflict_kind);
        const counterpart = item.applicant_name || item.teacher_name || '—';

        const conflictSlots = Array.isArray(item.conflict_slots)
            ? item.conflict_slots
            : [];
        conflictSlots.forEach((slot) => {
            const period = Number(slot.period);
            const dayOfWeek = Number(slot.day_of_week);
            const conflictDate = typeof slot.date === 'string' ? slot.date : '';
            const bookingDateId = Number(slot.booking_date_id);
            const timeSlotId = Number(slot.time_slot_id);
            if (!Number.isFinite(period) || period <= 0) return;
            if (!Number.isFinite(dayOfWeek) || dayOfWeek < 1 || dayOfWeek > 7)
                return;
            if (!conflictDate) return;
            if (!Number.isFinite(bookingDateId) || bookingDateId <= 0) return;
            if (!Number.isFinite(timeSlotId) || timeSlotId <= 0) return;

            const displayDate = (datesByWeekday.get(dayOfWeek) ?? [])[0];
            if (!displayDate) return;

            const slotKey = toSlotKey(dayOfWeek, period);
            if (!selectedSlotKeySet.value.has(slotKey)) {
                return;
            }

            entries.push({
                date: displayDate,
                conflictDate,
                period,
                dayOfWeek,
                slotKey,
                conflictKey: buildShortTermConflictResolutionKey(
                    slotKey,
                    bookingDateId,
                    timeSlotId,
                ),
                bookingId: Number(item.booking_id ?? 0),
                kind: item.conflict_kind as
                    | 'short_term_pending'
                    | 'short_term_approved',
                typeText,
                counterpart,
            });
        });
    });

    return entries;
});

const shortTermQueueByCell = computed<Record<string, ShortTermConflictEntry[]>>(
    () => {
        const grouped: Record<string, ShortTermConflictEntry[]> = {};

        shortTermConflictEntries.value.forEach((entry) => {
            const action =
                slotResolutionMap.value[entry.conflictKey] ??
                slotResolutionMap.value[entry.slotKey];
            if (isResolvedActionForKind(entry.kind, action)) {
                return;
            }

            const cellKey = toCellKey(entry.date, entry.period);
            if (!grouped[cellKey]) grouped[cellKey] = [];
            grouped[cellKey].push(entry);
        });

        Object.values(grouped).forEach((queue) => {
            queue.sort((a, b) => {
                if (a.conflictDate === b.conflictDate) return 0;
                return a.conflictDate < b.conflictDate ? -1 : 1;
            });
        });

        return grouped;
    },
);

function isResolvedActionForKind(
    kind: ManualConflictKind,
    action: SlotResolutionAction | undefined,
): boolean {
    if (!action) return false;
    if (kind === 'schedule') return action === 'cancel_slot';
    if (kind === 'short_term_pending')
        return action === 'reject_and_override' || action === 'review_pending';
    return (
        action === 'defer_to_short_term' || action === 'override_with_long_term'
    );
}

const unresolvedConflictSlots = computed<string[]>(() => {
    const unresolvedSlotKeys = new Set<string>();

    Object.entries(conflictKindBySlot.value).forEach(([slotKey, kind]) => {
        if (!selectedSlotKeySet.value.has(slotKey)) return;

        if (kind === 'schedule') {
            const action = slotResolutionMap.value[slotKey];
            if (action !== 'cancel_slot') {
                unresolvedSlotKeys.add(slotKey);
            }
        }
    });

    shortTermConflictEntries.value.forEach((entry) => {
        const action =
            slotResolutionMap.value[entry.conflictKey] ??
            slotResolutionMap.value[entry.slotKey];
        if (!action || !isResolvedActionForKind(entry.kind, action)) {
            unresolvedSlotKeys.add(`${entry.slotKey}|${entry.conflictKey}`);
        }
    });

    return Array.from(unresolvedSlotKeys);
});

function restoreManualDraft() {
    if (typeof window === 'undefined') return;

    try {
        isRestoringDraft.value = true;
        const raw = window.localStorage.getItem(MANUAL_LONG_TERM_DRAFT_KEY);
        if (!raw) return;

        const draft = JSON.parse(raw) as ManualDraftPayload;
        manualForm.classroom_id = draft.manualForm.classroom_id;
        manualForm.teacher_name = draft.manualForm.teacher_name;
        manualForm.course_name = draft.manualForm.course_name;
        manualForm.day_of_week = Array.isArray(draft.manualForm.day_of_week)
            ? draft.manualForm.day_of_week
            : [...FULL_WEEK_DAYS];
        manualForm.start_date = draft.manualForm.start_date;
        manualForm.end_date = draft.manualForm.end_date;
        manualForm.periods = Array.isArray(draft.manualForm.periods)
            ? draft.manualForm.periods
            : [];
        manualSelectedSlots.value = Array.isArray(draft.manualSelectedSlots)
            ? draft.manualSelectedSlots
            : [];
        slotResolutionMap.value = draft.slotResolutionMap ?? {};
        manualConflicts.value = Array.isArray(draft.manualConflicts)
            ? draft.manualConflicts
            : [];
        manualConflictSummary.value = draft.manualConflictSummary ?? null;
        manualConflictError.value = '已還原未完成的申請草稿。';
    } catch {
        window.localStorage.removeItem(MANUAL_LONG_TERM_DRAFT_KEY);
    } finally {
        isRestoringDraft.value = false;
    }
}

function saveManualDraft() {
    if (typeof window === 'undefined') return;

    const payload: ManualDraftPayload = {
        manualForm: {
            classroom_id: manualForm.classroom_id,
            teacher_name: manualForm.teacher_name,
            course_name: manualForm.course_name,
            day_of_week: [...manualForm.day_of_week],
            start_date: manualForm.start_date,
            end_date: manualForm.end_date,
            periods: [...manualForm.periods],
        },
        manualSelectedSlots: [...manualSelectedSlots.value],
        slotResolutionMap: { ...slotResolutionMap.value },
        manualConflicts: [...manualConflicts.value],
        manualConflictSummary: manualConflictSummary.value,
    };

    window.localStorage.setItem(
        MANUAL_LONG_TERM_DRAFT_KEY,
        JSON.stringify(payload),
    );
}

function clearManualDraft() {
    if (typeof window === 'undefined') return;
    window.localStorage.removeItem(MANUAL_LONG_TERM_DRAFT_KEY);
}

function closeConflictActionModal() {
    conflictActionModalOpen.value = false;
    activeConflictSlot.value = null;
}

function handleManualOccupiedClick(payload: OccupiedClickPayload) {
    const dayOfWeek = manualDateToWeekdayMap.value[payload.date];
    const period = Number(payload.period);
    if (!dayOfWeek || !Number.isFinite(period) || period <= 0) return;

    const slotKey = toSlotKey(dayOfWeek, period);
    const item = payload.item as
        | { status?: string; conflict_key?: string }
        | string
        | null
        | undefined;
    const clickedStatus =
        typeof item === 'string'
            ? item
            : item && typeof item === 'object'
              ? (item.status ?? null)
              : null;
    const kind =
        conflictKindFromOccupiedStatus(clickedStatus) ??
        conflictKindBySlot.value[slotKey];
    if (!kind) return;

    const conflictKey =
        item && typeof item === 'object'
            ? (item.conflict_key ?? undefined)
            : undefined;
    const bookingId =
        item && typeof item === 'object'
            ? Number((item as { booking_id?: number }).booking_id ?? 0)
            : 0;

    activeConflictSlot.value = {
        slotKey,
        dayOfWeek,
        period,
        kind,
        conflictKey,
        bookingId: Number.isFinite(bookingId) ? bookingId : 0,
    };
    conflictActionModalOpen.value = true;
}

async function applyConflictAction(action: SlotResolutionAction) {
    const slot = activeConflictSlot.value;
    if (!slot) return;

    if (!validActionsByKind[slot.kind].includes(action)) {
        manualConflictError.value = '此衝突類型不支援該操作。';
        return;
    }

    if (action === 'review_pending') {
        if ((slot.bookingId ?? 0) > 0) {
            shortTermConflictEntries.value
                .filter(
                    (entry) =>
                        entry.kind === 'short_term_pending' &&
                        entry.bookingId === slot.bookingId,
                )
                .forEach((entry) => {
                    slotResolutionMap.value[entry.conflictKey] = action;
                });
        } else {
            const targetKey = slot.conflictKey ?? slot.slotKey;
            slotResolutionMap.value[targetKey] = action;
        }
        saveManualDraft();
        closeConflictActionModal();
        window.location.href = withBase(
            '/admin/reviews?from=long-term-borrowing',
        );
        return;
    }

    if (action === 'cancel_slot') {
        if (slot.conflictKey) {
            slotResolutionMap.value[slot.conflictKey] = action;
        } else {
            slotResolutionMap.value[slot.slotKey] = action;
        }
        removeSelectedSlotByWeekdayPeriod(slot.dayOfWeek, slot.period);
        closeConflictActionModal();
        return;
    }

    if (action === 'defer_to_short_term') {
        if (slot.conflictKey) {
            // 僅標記當前衝突為讓給短借，不移除整個節次選取。
            slotResolutionMap.value[slot.conflictKey] = action;
        } else {
            slotResolutionMap.value[slot.slotKey] = action;
        }
        closeConflictActionModal();
        return;
    }

    if (
        action === 'reject_and_override' ||
        action === 'override_with_long_term'
    ) {
        const bookingId = Number(slot.bookingId ?? 0);
        if (!Number.isFinite(bookingId) || bookingId <= 0) {
            manualConflictError.value =
                '缺少短期借用識別資訊，請重新整理後再試。';
            return;
        }

        const actionLabel =
            action === 'reject_and_override'
                ? '直接覆蓋並設為不通過'
                : '該節讓給長期借用';
        const firstConfirm = window.confirm(
            `【高風險操作】你選擇「${actionLabel}」。此動作會將整筆短期借用申請設為不通過（同申請內其他日期/節次也會失效），是否繼續？`,
        );
        if (!firstConfirm) {
            return;
        }

        const secondConfirm = window.confirm(
            '請再次確認：本次「不通過」無法自動復原，必須由借用人重新提出申請。確定要執行嗎？',
        );
        if (!secondConfirm) {
            return;
        }

        shortTermConflictEntries.value
            .filter((entry) => entry.bookingId === bookingId)
            .forEach((entry) => {
                slotResolutionMap.value[entry.conflictKey] = action;
            });

        manualConflictLoading.value = true;
        try {
            await window.axios.post(
                withBase('/admin/long-term-borrowing/manual/resolve-conflict'),
                {
                    action,
                    booking_id: bookingId,
                },
            );

            await previewManualConflicts();
            manualConflictError.value = '';
        } catch (error: any) {
            const backendMessage =
                error?.response?.data?.message ||
                error?.response?.data?.errors?.action?.[0] ||
                error?.response?.data?.errors?.booking_id?.[0];
            manualConflictError.value =
                backendMessage || '衝突處理執行失敗，請稍後再試。';
        } finally {
            manualConflictLoading.value = false;
        }

        closeConflictActionModal();
        return;
    }

    const targetKey = slot.conflictKey ?? slot.slotKey;
    slotResolutionMap.value[targetKey] = action;

    closeConflictActionModal();
}

const canPreviewManualConflicts = computed(
    () =>
        !!manualForm.classroom_id &&
        manualForm.periods.length > 0 &&
        !!manualForm.start_date &&
        !!manualForm.end_date,
);

const canSubmitManual = computed(
    () =>
        canPreviewManualConflicts.value &&
        !manualConflictLoading.value &&
        !manualForm.processing,
);

const conflictStatusPriority: Record<string, number> = {
    conflict_short_term_pending: 1,
    conflict_short_term_approved: 2,
    conflict_schedule: 3,
};

function conflictStatusForKind(
    item: ManualConflictItem,
):
    | 'conflict_short_term_pending'
    | 'conflict_short_term_approved'
    | 'conflict_schedule' {
    if (item.conflict_kind === 'short_term_pending')
        return 'conflict_short_term_pending';
    if (item.conflict_kind === 'short_term_approved')
        return 'conflict_short_term_approved';
    return 'conflict_schedule';
}

function conflictTypeText(kind: ManualConflictKind): string {
    if (kind === 'schedule') return '課表衝突';
    if (kind === 'short_term_pending') return '未審核短期借用衝突';
    return '已審核短期借用衝突';
}

function conflictKindFromOccupiedStatus(
    status: string | null,
): ManualConflictKind | null {
    if (status === 'conflict_schedule') return 'schedule';
    if (status === 'conflict_short_term_pending') return 'short_term_pending';
    if (status === 'conflict_short_term_approved') return 'short_term_approved';
    return null;
}

const manualConflictOccupiedData = computed<OccupiedData>(() => {
    const occupied: OccupiedData = {};
    const dateToWeekday = manualDateToWeekdayMap.value;

    const datesByWeekday = new Map<number, string[]>();
    manualWeekDates.value.forEach((day) => {
        const weekday = dateToWeekday[day.fullDate];
        if (!weekday) return;
        if (!datesByWeekday.has(weekday)) datesByWeekday.set(weekday, []);
        datesByWeekday.get(weekday)?.push(day.fullDate);
    });

    manualConflicts.value.forEach((item) => {
        if (!item.overlap_periods.length || item.conflict_kind !== 'schedule')
            return;

        const status = conflictStatusForKind(item);
        const typeText = conflictTypeText(item.conflict_kind);
        const detailText =
            item.conflict_kind === 'schedule' ? item.course_name || '—' : null;
        const counterpartText = item.applicant_name || item.teacher_name || '—';

        let targetDates: string[] = [];
        if (item.conflict_kind === 'schedule') {
            targetDates = datesByWeekday.get(item.day_of_week) ?? [];
        } else {
            const weekdays = Array.from(
                new Set(
                    item.conflict_dates
                        .map((date) => isoWeekdayFromDateString(date))
                        .filter((weekday): weekday is number => !!weekday),
                ),
            );
            targetDates = weekdays.flatMap(
                (weekday) => datesByWeekday.get(weekday) ?? [],
            );
        }

        const uniqueTargetDates = Array.from(new Set(targetDates));

        uniqueTargetDates.forEach((date) => {
            if (!occupied[date]) occupied[date] = {};

            const weekday = manualDateToWeekdayMap.value[date];
            if (!weekday) return;

            item.overlap_periods.forEach((period) => {
                const code = String(period);
                const slotKey = toSlotKey(weekday, period);

                if (!selectedSlotKeySet.value.has(slotKey)) {
                    return;
                }

                if (
                    isResolvedActionForKind(
                        item.conflict_kind,
                        slotResolutionMap.value[slotKey],
                    )
                ) {
                    return;
                }

                const existing = occupied[date][code];
                const existingStatus =
                    typeof existing === 'string' ? existing : existing?.status;
                if (
                    existingStatus &&
                    (conflictStatusPriority[existingStatus] ?? 0) >=
                        conflictStatusPriority[status]
                ) {
                    return;
                }

                occupied[date][code] = {
                    status,
                    title: typeText,
                    instructor: detailText ?? date,
                    applicant: counterpartText,
                    marker: '✗',
                };
            });
        });
    });

    Object.entries(shortTermQueueByCell.value).forEach(([cellKey, queue]) => {
        if (!queue.length) return;

        const [date, periodText] = cellKey.split('|');
        const period = Number(periodText);
        if (!date || !Number.isFinite(period)) return;

        const active = queue[0];
        if (!occupied[date]) occupied[date] = {};

        const code = String(period);
        const current = occupied[date][code];
        const currentStatus =
            typeof current === 'string' ? current : current?.status;
        if (currentStatus === 'conflict_schedule') {
            return;
        }

        const status =
            active.kind === 'short_term_pending'
                ? 'conflict_short_term_pending'
                : 'conflict_short_term_approved';

        occupied[date][code] = {
            status,
            title: active.typeText,
            instructor: active.conflictDate,
            applicant: active.counterpart,
            marker: active.kind === 'short_term_pending' ? '!' : '◆',
            remaining_count: queue.length,
            conflict_key: active.conflictKey,
            booking_id: active.bookingId > 0 ? active.bookingId : undefined,
        };
    });

    return occupied;
});

// ── 教室既有佔用（選教室後立即顯示）────────────────────────
// 未填日期時，以「今天～課表結束日」預覽，讓管理員選節次前就能看到已佔用的時段
const occupancy = useLongTermOccupancy(
    () => {
        const today = formatDateToYYYYMMDD(new Date());
        return {
            classroomId: manualForm.classroom_id,
            startDate: manualForm.start_date || today,
            endDate: manualForm.end_date || props.teachingEndDate || '',
            periods: manualGridPeriods.value.map((period) =>
                Number(period.code),
            ),
        };
    },
    () => manualWeekDates.value,
);

const occupancyStatusText = computed(() => {
    if (!manualForm.classroom_id) return '選擇教室後顯示已佔用節次';
    if (occupancy.loading.value) return '載入教室佔用狀況…';
    if (occupancy.error.value) return occupancy.error.value;
    if (!occupancy.hasQuery.value) return '請設定日期範圍以顯示佔用節次';
    const { lockedCells, hintCells } = occupancy.summary.value;
    const range =
        manualForm.start_date && manualForm.end_date
            ? '所選期間'
            : '今天至課表結束日';
    if (lockedCells + hintCells === 0) return `${range}每週皆無佔用`;
    return `${range}：${lockedCells} 格課表／長期借用、${hintCells} 格短期借用`;
});

/** 既有課表（鎖定）＋ 選取後的衝突標記（優先顯示） */
const manualGridOccupiedData = computed<OccupiedData>(() => {
    const merged: OccupiedData = {};
    for (const [date, cells] of Object.entries(occupancy.lockedData.value)) {
        merged[date] = { ...cells };
    }
    for (const [date, cells] of Object.entries(
        manualConflictOccupiedData.value,
    )) {
        merged[date] = { ...(merged[date] ?? {}), ...cells };
    }
    return merged;
});

function resetManualConflictResult() {
    manualConflictError.value = '';
    manualConflicts.value = [];
    manualConflictSummary.value = null;
    slotResolutionMap.value = {};
    closeConflictActionModal();
}

// periods_by_day 直接從 slot.date 反推 weekday，不再依賴 day_of_week
function buildManualPeriodsByDay(): Record<string, number[]> {
    const grouped: Record<number, Set<number>> = {};

    manualSelectedSlots.value.forEach((slot) => {
        const weekday = isoWeekdayFromDateString(slot.date);
        const period = Number(slot.period);
        if (!weekday || !Number.isFinite(period) || period <= 0) return;
        if (!grouped[weekday]) grouped[weekday] = new Set<number>();
        grouped[weekday].add(period);
    });

    const result: Record<string, number[]> = {};
    Object.entries(grouped).forEach(([weekday, periodSet]) => {
        result[weekday] = Array.from(periodSet).sort((a, b) => a - b);
    });

    return result;
}

async function previewManualConflicts(): Promise<boolean> {
    if (!canPreviewManualConflicts.value) {
        manualConflictError.value = '請先完成教室、節次與日期範圍設定。';
        return false;
    }

    manualConflictLoading.value = true;
    manualConflictError.value = '';

    try {
        const payload = {
            classroom_id: Number(manualForm.classroom_id),
            teacher_name: manualForm.teacher_name,
            course_name: manualForm.course_name,
            day_of_week: [...manualForm.day_of_week],
            start_date: manualForm.start_date,
            end_date: manualForm.end_date,
            periods: [...manualForm.periods],
            periods_by_day: buildManualPeriodsByDay(),
        };

        const response = await window.axios.post(
            withBase('/admin/long-term-borrowing/manual/conflicts'),
            payload,
        );
        manualConflicts.value = (response?.data?.conflicts ??
            []) as ManualConflictItem[];
        manualConflictSummary.value = (response?.data?.summary ??
            null) as ManualConflictSummary | null;
        return true;
    } catch (error: any) {
        const backendMessage =
            error?.response?.data?.message ||
            error?.response?.data?.errors?.periods?.[0] ||
            error?.response?.data?.errors?.classroom_id?.[0];
        manualConflictError.value =
            backendMessage || '衝突檢查失敗，請稍後再試。';
        manualConflicts.value = [];
        manualConflictSummary.value = null;
        return false;
    } finally {
        manualConflictLoading.value = false;
    }
}

function handleManualScheduleChange(slots: SelectedSlot[]) {
    manualSelectedSlots.value = slots;
}

onMounted(() => {
    restoreManualDraft();
});

watch(manualSelectedSlots, (slots) => {
    const periods = Array.from(
        new Set(
            slots
                .map((slot) => Number(slot.period))
                .filter((value) => Number.isFinite(value)),
        ),
    ).sort((a, b) => a - b);
    manualForm.periods = periods;
});

watch(
    () => [manualForm.classroom_id, manualForm.start_date, manualForm.end_date],
    () => {
        if (isRestoringDraft.value) return;
        resetManualConflictResult();
    },
);

watch(conflictKindBySlot, (kindMap) => {
    const nextMap: Record<string, SlotResolutionAction> = {};
    Object.entries(slotResolutionMap.value).forEach(
        ([resolutionKey, action]) => {
            const baseSlotKey = resolutionKey.split('|')[0] || resolutionKey;
            const kind = kindMap[baseSlotKey];
            if (kind && validActionsByKind[kind].includes(action)) {
                nextMap[resolutionKey] = action;
            }
        },
    );
    slotResolutionMap.value = nextMap;
});

function submitManual() {
    if (manualConflictLoading.value) {
        manualConflictError.value = '衝突自動檢查進行中，請稍候再送出。';
        return;
    }

    manualForm
        .transform((data) => ({
            ...data,
            periods_by_day: buildManualPeriodsByDay(),
            slot_resolutions: { ...slotResolutionMap.value },
        }))
        .post(withBase('/admin/long-term-borrowing/manual'), {
            preserveScroll: true,
            onSuccess: () => {
                manualForm.reset();
                manualForm.day_of_week = [...FULL_WEEK_DAYS];
                manualSelectedSlots.value = [];
                resetManualConflictResult();
                clearManualDraft();
            },
        });
}

async function handleManualSubmit() {
    if (!canSubmitManual.value) {
        manualConflictError.value = '請先完成教室、節次與日期設定。';
        return;
    }

    const checked = await previewManualConflicts();
    if (!checked || !manualConflictSummary.value) return;

    if (manualConflictSummary.value.total === 0) {
        submitManual();
        return;
    }

    if (unresolvedConflictSlots.value.length > 0) {
        manualConflictError.value = `仍有 ${unresolvedConflictSlots.value.length} 個衝突格尚未處理，請點擊 ! 選擇操作。`;
        return;
    }

    submitManual();
}
</script>
