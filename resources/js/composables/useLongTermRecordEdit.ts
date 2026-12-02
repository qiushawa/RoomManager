import { updateLongTermRecord } from '@/api/longTermBorrowing';
import type {
    LongTermRecord,
    LongTermRecordMutationResult,
    SelectedSlot,
    TimeSlotOption,
} from '@/types';
import { formatDateToYYYYMMDD } from '@/utils/date';
import {
    buildLongTermGridPeriods,
    buildLongTermWeekTemplate,
    daysToSelection,
    selectionToSlotsByDay,
} from '@/utils/longTermGrid';
import { computed, reactive, ref } from 'vue';
import { useLongTermOccupancy } from './useLongTermOccupancy';

type FieldErrors = Partial<
    Record<
        | 'classroom_id'
        | 'start_date'
        | 'end_date'
        | 'teacher_name'
        | 'course_name',
        string
    >
>;

const sameSlotsByDay = (
    a: Record<string, number[]>,
    b: Record<string, number[]>,
) => {
    const keysA = Object.keys(a).sort();
    const keysB = Object.keys(b).sort();
    if (keysA.join() !== keysB.join()) return false;
    return keysA.every(
        (day) => [...a[day]].sort().join() === [...b[day]].sort().join(),
    );
};

/**
 * 修改長期借用紀錄：欄位與手動新增相同（教室、起訖日、老師、課程、節次）。
 * 一筆紀錄可跨多個星期（例如週一、週三的同一門課），節次可跨星期選取。
 */
export function useLongTermRecordEdit(
    record: LongTermRecord,
    timeSlots: () => TimeSlotOption[],
) {
    const periods = computed(() => buildLongTermGridPeriods(timeSlots()));

    /**
     * 過去的節次是使用紀錄：日期最早只能選今天；已開始的紀錄不能改開始日，
     * 改了教室或節次時，今天以前保留為紀錄，新的安排自今天起生效（由後端拆分）。
     */
    const today = formatDateToYYYYMMDD(new Date());
    const started = !!record.start_date && record.start_date < today;
    const weekDates = buildLongTermWeekTemplate();

    const form = reactive({
        classroom_id: (record.classroom?.id ?? '') as number | '',
        start_date: record.start_date ?? '',
        end_date: record.end_date ?? '',
        teacher_name: record.teacher_name ?? '',
        course_name: record.course_name ?? '',
    });

    const selectedSlots = ref<SelectedSlot[]>(
        daysToSelection(record.days, periods.value, weekDates),
    );
    const initialSlotsByDay = Object.fromEntries(
        record.days.map((day) => [String(day.day_of_week), day.slot_ids]),
    );

    const saving = ref(false);
    const result = ref<LongTermRecordMutationResult | null>(null);
    const fieldErrors = computed<FieldErrors>(
        () => (result.value?.errors ?? {}) as FieldErrors,
    );

    const slotsByDay = computed(() =>
        selectionToSlotsByDay(selectedSlots.value, periods.value),
    );
    const selectedDays = computed(() =>
        Object.keys(slotsByDay.value)
            .map(Number)
            .sort((a, b) => a - b),
    );

    const occupancy = useLongTermOccupancy(
        () => ({
            classroomId: form.classroom_id,
            startDate: form.start_date,
            endDate: form.end_date,
            periods: periods.value.map((period) => Number(period.code)),
            excludeScheduleIds: record.schedule_ids,
        }),
        () => weekDates,
    );

    const changed = computed(
        () =>
            form.classroom_id !== (record.classroom?.id ?? '') ||
            form.start_date !== (record.start_date ?? '') ||
            form.end_date !== (record.end_date ?? '') ||
            form.teacher_name !== (record.teacher_name ?? '') ||
            form.course_name !== (record.course_name ?? '') ||
            !sameSlotsByDay(slotsByDay.value, initialSlotsByDay),
    );

    const canSave = computed(
        () =>
            changed.value &&
            !saving.value &&
            !!form.classroom_id &&
            selectedSlots.value.length > 0,
    );

    const save = async (): Promise<LongTermRecordMutationResult | null> => {
        if (!canSave.value) return null;
        saving.value = true;
        try {
            result.value = await updateLongTermRecord(record.schedule_ids, {
                classroom_id: Number(form.classroom_id),
                teacher_name: form.teacher_name,
                course_name: form.course_name,
                start_date: form.start_date,
                end_date: form.end_date,
                slots_by_day: slotsByDay.value,
            });
            return result.value;
        } finally {
            saving.value = false;
        }
    };

    const occupancyStatusText = computed(() => {
        if (!form.classroom_id) return '選擇教室後顯示已佔用節次';
        if (occupancy.loading.value) return '載入教室佔用狀況…';
        if (occupancy.error.value) return occupancy.error.value;
        if (!occupancy.hasQuery.value) return '請設定日期範圍以顯示佔用節次';
        const { lockedCells, hintCells } = occupancy.summary.value;
        if (lockedCells + hintCells === 0) return '所選期間每週皆無其他佔用';
        return `所選期間：${lockedCells} 格課表／長期借用、${hintCells} 格短期借用`;
    });

    return {
        today,
        started,
        form,
        periods,
        weekDates,
        selectedSlots,
        selectedDays,
        occupancy,
        occupancyStatusText,
        saving,
        result,
        fieldErrors,
        changed,
        canSave,
        save,
    };
}
