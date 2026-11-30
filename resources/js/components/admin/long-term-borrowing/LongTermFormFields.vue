<template>
    <!-- 長期借用基本資訊：單列高密度欄位（手動新增與修改紀錄共用） -->
    <div
        class="grid grid-cols-1 gap-x-3 gap-y-3 px-4 py-4 sm:grid-cols-2 xl:grid-cols-[minmax(200px,1.2fr)_1fr_1fr_1fr_1.2fr]"
    >
        <div>
            <label
                :for="`${idPrefix}-classroom`"
                class="mb-1.5 block text-xs font-medium text-a-text-muted"
                >教室</label
            >
            <select
                :id="`${idPrefix}-classroom`"
                v-model="classroomId"
                class="admin-control w-full pr-7 pl-2"
            >
                <option value="">請選擇教室</option>
                <option
                    v-for="room in classrooms"
                    :key="room.id"
                    :value="room.id"
                >
                    {{ room.code }} - {{ room.name }}
                </option>
            </select>
            <p
                v-if="errors.classroom_id"
                class="mt-1 text-xs"
                :class="TONE_TEXT_CLASSES.danger"
            >
                {{ errors.classroom_id }}
            </p>
        </div>
        <div>
            <label
                :for="`${idPrefix}-start`"
                class="mb-1.5 block text-xs font-medium text-a-text-muted"
                >開始日期</label
            >
            <input
                :id="`${idPrefix}-start`"
                v-model="startDate"
                type="date"
                :min="minDate || undefined"
                :disabled="startDateLocked"
                :title="
                    startDateLocked ? '已開始的紀錄不能修改開始日期' : undefined
                "
                class="admin-control admin-num w-full px-2 disabled:cursor-not-allowed disabled:opacity-60"
            />
            <p
                v-if="errors.start_date"
                class="mt-1 text-xs"
                :class="TONE_TEXT_CLASSES.danger"
            >
                {{ errors.start_date }}
            </p>
        </div>
        <div>
            <div class="mb-1.5 flex items-center justify-between">
                <label
                    :for="`${idPrefix}-end`"
                    class="text-xs font-medium text-a-text-muted"
                    >結束日期</label
                >
                <button
                    v-if="quickRangeLabel"
                    type="button"
                    :disabled="quickRangeDisabled"
                    class="text-xs text-a-text-muted underline-offset-2 hover:text-a-text-body hover:underline disabled:cursor-not-allowed disabled:no-underline disabled:opacity-50"
                    @click="emit('quick-range')"
                >
                    {{ quickRangeLabel }}
                </button>
            </div>
            <input
                :id="`${idPrefix}-end`"
                v-model="endDate"
                type="date"
                :min="minDate || undefined"
                class="admin-control admin-num w-full px-2"
            />
            <p
                v-if="errors.end_date"
                class="mt-1 text-xs"
                :class="TONE_TEXT_CLASSES.danger"
            >
                {{ errors.end_date }}
            </p>
        </div>
        <div>
            <label
                :for="`${idPrefix}-teacher`"
                class="mb-1.5 block text-xs font-medium text-a-text-muted"
                >指導老師</label
            >
            <input
                :id="`${idPrefix}-teacher`"
                v-model.trim="teacherName"
                type="text"
                class="admin-control w-full px-2.5"
            />
            <p
                v-if="errors.teacher_name"
                class="mt-1 text-xs"
                :class="TONE_TEXT_CLASSES.danger"
            >
                {{ errors.teacher_name }}
            </p>
        </div>
        <div>
            <label
                :for="`${idPrefix}-course`"
                class="mb-1.5 block text-xs font-medium text-a-text-muted"
                >課程名稱</label
            >
            <input
                :id="`${idPrefix}-course`"
                v-model.trim="courseName"
                type="text"
                class="admin-control w-full px-2.5"
            />
            <p
                v-if="errors.course_name"
                class="mt-1 text-xs"
                :class="TONE_TEXT_CLASSES.danger"
            >
                {{ errors.course_name }}
            </p>
        </div>
    </div>
</template>

<script setup lang="ts">
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import type { ClassroomOption } from '@/types';

const classroomId = defineModel<number | ''>('classroomId', { required: true });
const startDate = defineModel<string>('startDate', { required: true });
const endDate = defineModel<string>('endDate', { required: true });
const teacherName = defineModel<string>('teacherName', { required: true });
const courseName = defineModel<string>('courseName', { required: true });

withDefaults(
    defineProps<{
        classrooms: ClassroomOption[];
        errors?: Partial<
            Record<
                | 'classroom_id'
                | 'start_date'
                | 'end_date'
                | 'teacher_name'
                | 'course_name',
                string
            >
        >;
        idPrefix?: string;
        /** 結束日期旁的快捷按鈕文字（例如「帶入至課表結束日」），留空則不顯示 */
        quickRangeLabel?: string;
        quickRangeDisabled?: boolean;
        /** 最早可選的日期（修改紀錄時為今天：過去的節次是紀錄） */
        minDate?: string;
        /** 開始日期不可修改（紀錄已開始） */
        startDateLocked?: boolean;
    }>(),
    {
        errors: () => ({}),
        idPrefix: 'lt',
        quickRangeLabel: '',
        quickRangeDisabled: false,
        minDate: '',
        startDateLocked: false,
    },
);

const emit = defineEmits<{ (e: 'quick-range'): void }>();
</script>
