import { fetchRoomOccupancy } from '@/api/longTermBorrowing';
import type {
    ManualConflictItem,
    OccupiedData,
    OccupiedItem,
    RecordLink,
    WeekDate,
} from '@/types';
import { formatDateRange } from '@/utils/bookingFormat';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';

interface OccupancySource {
    classroomId: number | '';
    startDate: string;
    endDate: string;
    periods: number[];
    /** 排除的列（修改紀錄時排除整筆紀錄自己的所有列，避免自己原本的節次被鎖住） */
    excludeScheduleIds?: number[];
    /** 包含今天以前的佔用；預設只看今天起（過去的節次是紀錄，不算佔用） */
    includePast?: boolean;
}

const MAX_LISTED_DATES = 4;

/**
 * 長期借用手動新增：在選取節次「之前」就顯示教室已被佔用的節次（承接舊版長期申請課表）。
 *
 * - 課表／長期借用 → lockedData：灰色、不可選取（後端也只允許取消該節）
 * - 短期借用      → hintData：淡色提示＋天數，仍可選取，送出時走既有的衝突處理流程
 *
 * 表格顯示的是「週模板」，因此以星期幾對應到 weekDates 中該星期的日期。
 */
export function useLongTermOccupancy(
    source: () => OccupancySource,
    weekDates: () => WeekDate[],
) {
    const items = ref<ManualConflictItem[]>([]);
    const loading = ref(false);
    const error = ref('');
    const loadedKey = ref('');

    const query = computed(() => {
        const { classroomId, startDate, endDate, periods, includePast } =
            source();
        if (
            !classroomId ||
            !startDate ||
            !endDate ||
            startDate > endDate ||
            periods.length === 0
        )
            return null;
        return {
            classroomId: Number(classroomId),
            startDate,
            endDate,
            periods,
            includePast: includePast ?? false,
        };
    });

    /** 排除自己後的佔用項目 */
    const visibleItems = computed(() => {
        const excluded = new Set(source().excludeScheduleIds ?? []);
        if (excluded.size === 0) return items.value;
        return items.value.filter(
            (item) =>
                !(item.conflict_kind === 'schedule' && excluded.has(item.id)),
        );
    });

    let controller: AbortController | null = null;

    const load = async () => {
        const current = query.value;
        controller?.abort();
        if (!current) {
            items.value = [];
            loadedKey.value = '';
            error.value = '';
            return;
        }

        controller = new AbortController();
        loading.value = true;
        error.value = '';
        try {
            items.value = await fetchRoomOccupancy(current, controller.signal);
            loadedKey.value = JSON.stringify(current);
        } catch (e: unknown) {
            const err = e as {
                name?: string;
                code?: string;
                response?: { data?: { message?: string } };
            };
            if (err?.name === 'CanceledError' || err?.code === 'ERR_CANCELED')
                return;
            items.value = [];
            error.value =
                err?.response?.data?.message || '無法載入教室佔用狀況。';
        } finally {
            loading.value = false;
        }
    };

    const debouncedLoad = useDebounceFn(load, 250);
    watch(query, () => debouncedLoad(), { immediate: true, deep: true });

    const dateByWeekday = computed(() => {
        const map: Record<number, string> = {};
        for (const day of weekDates()) {
            const [y, m, d] = day.fullDate.split('-').map(Number);
            const jsDay = new Date(y, m - 1, d).getDay();
            map[jsDay === 0 ? 7 : jsDay] = day.fullDate;
        }
        return map;
    });

    const setCell = (
        target: OccupiedData,
        weekday: number,
        period: number,
        item: OccupiedItem,
    ) => {
        const date = dateByWeekday.value[weekday];
        if (!date) return;
        target[date] ??= {};
        target[date][String(period)] = item;
    };

    /** 課表與長期借用：不可選取 */
    const lockedData = computed<OccupiedData>(() => {
        const cells = new Map<
            string,
            {
                weekday: number;
                period: number;
                titles: string[];
                teachers: string[];
                sources: string[];
                links: RecordLink[];
            }
        >();

        for (const item of visibleItems.value) {
            if (item.conflict_kind !== 'schedule') continue;
            for (const period of item.overlap_periods) {
                const key = `${item.day_of_week}|${period}`;
                const cell = cells.get(key) ?? {
                    weekday: item.day_of_week,
                    period,
                    titles: [],
                    teachers: [],
                    sources: [],
                    links: [],
                };
                if (item.course_name) cell.titles.push(item.course_name);
                if (item.teacher_name) cell.teachers.push(item.teacher_name);
                const range =
                    item.start_date && item.end_date
                        ? `${item.start_date}～${item.end_date}`
                        : '';
                cell.sources.push(
                    [item.source_label, range].filter(Boolean).join(' '),
                );
                cell.links.push({
                    kind: 'long_term',
                    scheduleId: item.id,
                    label: [item.course_name || item.source_label, range]
                        .filter(Boolean)
                        .join(' · '),
                });
                cells.set(key, cell);
            }
        }

        const data: OccupiedData = {};
        for (const cell of cells.values()) {
            setCell(data, cell.weekday, cell.period, {
                status: 'course',
                title: [...new Set(cell.titles)].join('、') || '課程',
                instructor: [...new Set(cell.teachers)].join('、') || undefined,
                applicant: [...new Set(cell.sources)].join('；') || undefined,
                locked: true,
                links: cell.links,
            });
        }
        return data;
    });

    /** 短期借用：提示但可選取 */
    const hintData = computed<OccupiedData>(() => {
        const cells = new Map<
            string,
            {
                weekday: number;
                period: number;
                dates: Set<string>;
                approved: boolean;
                names: Set<string>;
                reasons: Set<string>;
                links: Map<number, RecordLink>;
            }
        >();

        for (const item of visibleItems.value) {
            if (item.conflict_kind === 'schedule') continue;
            for (const slot of item.conflict_slots ?? []) {
                const key = `${slot.day_of_week}|${slot.period}`;
                const cell = cells.get(key) ?? {
                    weekday: slot.day_of_week,
                    period: slot.period,
                    dates: new Set<string>(),
                    approved: false,
                    names: new Set<string>(),
                    reasons: new Set<string>(),
                    links: new Map<number, RecordLink>(),
                };
                if (slot.date) cell.dates.add(slot.date);
                if (item.conflict_kind === 'short_term_approved')
                    cell.approved = true;
                if (item.applicant_name) cell.names.add(item.applicant_name);
                if (item.reason) cell.reasons.add(item.reason);
                if (item.booking_id && !cell.links.has(item.booking_id))
                    cell.links.set(item.booking_id, {
                        kind: 'booking',
                        id: item.booking_id,
                        label: [
                            item.applicant_name,
                            formatDateRange(item.start_date, item.end_date),
                            item.reason,
                        ]
                            .filter(Boolean)
                            .join(' · '),
                    });
                cells.set(key, cell);
            }
        }

        const data: OccupiedData = {};
        for (const cell of cells.values()) {
            const dates = [...cell.dates].sort();
            const listed = dates.slice(0, MAX_LISTED_DATES).join('、');
            setCell(data, cell.weekday, cell.period, {
                status: cell.approved ? 'approved' : 'pending',
                title: `短期借用 ${dates.length} 天`,
                applicant: [...cell.names].join('、') || undefined,
                remaining_count: dates.length,
                // 提示只顯示日期、申請人、事由
                details: [
                    {
                        label: `日期（${dates.length} 天）`,
                        value:
                            dates.length > MAX_LISTED_DATES
                                ? `${listed} 等`
                                : listed,
                    },
                    { label: '申請人', value: [...cell.names].join('、') },
                    { label: '事由', value: [...cell.reasons].join('；') },
                ],
                links: [...cell.links.values()],
            });
        }
        return data;
    });

    const summary = computed(() => ({
        lockedCells: Object.values(lockedData.value).reduce(
            (sum, day) => sum + Object.keys(day).length,
            0,
        ),
        hintCells: Object.values(hintData.value).reduce(
            (sum, day) => sum + Object.keys(day).length,
            0,
        ),
    }));

    return {
        loading,
        error,
        isReady: computed(
            () =>
                query.value !== null &&
                loadedKey.value === JSON.stringify(query.value),
        ),
        hasQuery: computed(() => query.value !== null),
        lockedData,
        hintData,
        summary,
        reload: load,
    };
}
