<template>
    <section class="admin-panel overflow-visible">
        <!-- 標題列 -->
        <header
            class="flex items-center gap-3 border-b border-a-border px-4 py-2.5"
        >
            <button
                type="button"
                class="inline-flex h-7 items-center gap-1 rounded-[4px] pr-2 pl-1 text-xs text-a-text-muted hover:bg-a-surface-hover hover:text-a-text-body"
                @click="emit('cancel')"
            >
                <ChevronLeft class="h-4 w-4" aria-hidden="true" />
                返回紀錄
            </button>
            <span class="h-4 w-px bg-a-border" aria-hidden="true"></span>
            <h2
                class="flex min-w-0 items-center gap-2 text-sm font-semibold text-a-text"
            >
                修改紀錄
                <span class="admin-num font-normal text-a-text-muted">{{
                    record.classroom?.code ?? '—'
                }}</span>
                <span class="truncate font-normal text-a-text-muted">
                    {{
                        [record.course_name, record.class_name]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </span>
            </h2>
            <RecordKindBadge :kind="record.kind" class="ml-auto" />
        </header>

        <form @submit.prevent="submit">
            <div
                v-if="result && !result.ok"
                class="border-b px-4 py-2 text-[0.8125rem]"
                :class="
                    TONE_CLASSES[
                        result.conflicts?.length ? 'warning' : 'danger'
                    ]
                "
                role="alert"
            >
                <p>{{ result.message }}</p>
                <ul
                    v-if="result.conflicts?.length"
                    class="mt-1 list-disc space-y-0.5 pl-4 text-xs"
                >
                    <li
                        v-for="(conflict, index) in result.conflicts"
                        :key="index"
                    >
                        {{ conflict }}
                    </li>
                </ul>
            </div>

            <LongTermFormFields
                v-model:classroom-id="form.classroom_id"
                v-model:start-date="form.start_date"
                v-model:end-date="form.end_date"
                v-model:teacher-name="form.teacher_name"
                v-model:course-name="form.course_name"
                :classrooms="classrooms"
                :errors="fieldErrors"
                :id-prefix="`lt-edit-${record.key}`"
                :min-date="today"
                :start-date-locked="started"
            />

            <p v-if="started" class="-mt-1 px-4 pb-3 text-xs text-a-text-muted">
                這筆紀錄已開始：今天以前的節次是使用紀錄，不會被修改。若變更教室、節次、老師或課程名稱，原內容會在昨天結束並保留為紀錄，新的內容自今天起生效；只改結束日期則直接更新。
            </p>

            <LongTermSlotPicker
                v-model="selectedSlots"
                :week-dates="weekDates"
                :periods="periods"
                :occupied-data="occupancy.lockedData.value"
                :hint-data="occupancy.hintData.value"
                :status-text="occupancyStatusText"
                :status-error="Boolean(occupancy.error.value)"
                hint="可跨多個星期選取（例如週一、週三上課的同一門課）。表格只顯示今天起的佔用，並已排除這筆紀錄原本佔用的節次。"
            />

            <!-- 底部操作列 -->
            <div
                class="flex items-center gap-3 border-t border-a-border bg-a-bg px-4 py-3"
            >
                <span class="text-xs text-a-text-muted">
                    <template v-if="selectedSlots.length">
                        {{
                            selectedDays
                                .map((day) => weekdayLabel(day))
                                .join('、')
                        }}，共
                        <span class="admin-num font-medium text-a-text-body">{{
                            selectedSlots.length
                        }}</span>
                        節
                    </template>
                    <template v-else>請選擇至少一個節次</template>
                    <span class="text-a-text-dim">，儲存時自動檢查衝突</span>
                </span>
                <button
                    type="button"
                    class="admin-btn admin-btn--lg ml-auto"
                    :disabled="saving"
                    @click="emit('cancel')"
                >
                    取消
                </button>
                <button
                    type="submit"
                    class="admin-btn admin-btn--lg admin-btn--primary"
                    :disabled="!canSave"
                >
                    <LoaderCircle
                        v-if="saving"
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    {{ saving ? '儲存中…' : '儲存變更' }}
                </button>
            </div>
        </form>
    </section>
</template>

<script setup lang="ts">
import { useLongTermRecordEdit } from '@/composables/useLongTermRecordEdit';
import { TONE_CLASSES } from '@/constants/bookingWorkspace';
import type { ClassroomOption, LongTermRecord, TimeSlotOption } from '@/types';
import { weekdayLabel } from '@/utils';
import { ChevronLeft, LoaderCircle } from 'lucide-vue-next';
import LongTermFormFields from './LongTermFormFields.vue';
import LongTermSlotPicker from './LongTermSlotPicker.vue';
import RecordKindBadge from './RecordKindBadge.vue';

const props = defineProps<{
    record: LongTermRecord;
    classrooms: ClassroomOption[];
    timeSlots: TimeSlotOption[];
}>();

const emit = defineEmits<{
    (e: 'saved', message: string): void;
    (e: 'cancel'): void;
}>();

const {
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
    canSave,
    save,
} = useLongTermRecordEdit(props.record, () => props.timeSlots);

const submit = async () => {
    const outcome = await save();
    if (outcome?.ok) emit('saved', outcome.message);
};
</script>
