<template>
    <BaseModal :show="show" size="md" @close="emit('cancel')">
        <form
            role="dialog"
            aria-labelledby="semester-create-title"
            novalidate
            @submit.prevent="submit"
        >
            <div class="border-b border-a-border px-5 py-3">
                <h3
                    id="semester-create-title"
                    class="text-sm font-semibold text-a-text"
                >
                    新增學期
                </h3>
                <p class="mt-0.5 text-xs text-a-text-muted">
                    要匯入的
                    <span class="font-medium text-a-text-body">{{
                        semesterLabel(academicYear, semester)
                    }}</span>
                    尚未新增到系統，請確認起訖日期後新增。
                </p>
            </div>

            <div class="px-5 py-4">
                <SemesterFields
                    v-model:academic-year="form.academic_year"
                    v-model:semester="form.semester"
                    v-model:start-date="form.start_date"
                    v-model:end-date="form.end_date"
                    id-prefix="import-semester"
                    :errors="form.errors"
                    :disabled="form.processing"
                    lock-term
                />
                <p
                    v-if="firstError"
                    class="mt-1.5 text-xs"
                    :class="TONE_TEXT_CLASSES.danger"
                    role="alert"
                >
                    {{ firstError }}
                </p>
                <p class="mt-3 text-xs text-a-text-dim">
                    學期只用於黑名單預設停權與數據統計，課表仍依上方填寫的起訖日生效；之後可到「系統設定」修改。
                </p>
            </div>

            <div
                class="flex items-center justify-end gap-2 border-t border-a-border bg-a-surface px-5 py-3"
            >
                <button
                    type="button"
                    class="admin-btn admin-btn--lg"
                    :disabled="form.processing"
                    @click="emit('skip')"
                >
                    略過，直接匯入
                </button>
                <button
                    type="submit"
                    class="admin-btn admin-btn--lg admin-btn--primary"
                    :disabled="
                        form.processing || !form.start_date || !form.end_date
                    "
                >
                    <LoaderCircle
                        v-if="form.processing"
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    {{ form.processing ? '新增中…' : '新增學期並繼續' }}
                </button>
            </div>
        </form>
    </BaseModal>
</template>

<script setup lang="ts">
/**
 * 匯入課表時，指定的學年學期尚未建立：先請使用者新增學期（預填預設起訖日）。
 * 新增成功後由父層繼續匯入；也可略過，直接匯入。
 */
import { SETTINGS_ENDPOINTS } from '@/api/adminSettings';
import { BaseModal } from '@/components';
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import { defaultSemesterRange, semesterLabel } from '@/utils';
import { useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, watch } from 'vue';
import SemesterFields from '../settings/SemesterFields.vue';

const props = defineProps<{
    show: boolean;
    academicYear: number;
    semester: 1 | 2;
}>();

const emit = defineEmits<{
    (e: 'created'): void;
    (e: 'skip'): void;
    (e: 'cancel'): void;
}>();

const form = useForm<{
    academic_year: number | null;
    semester: 1 | 2;
    start_date: string;
    end_date: string;
}>({
    academic_year: props.academicYear,
    semester: props.semester,
    start_date: '',
    end_date: '',
});

// 每次打開都依要匯入的學期重新預填
watch(
    () => props.show,
    (show) => {
        if (!show) return;
        const range = defaultSemesterRange(props.academicYear, props.semester);
        form.clearErrors();
        form.academic_year = props.academicYear;
        form.semester = props.semester;
        form.start_date = range.start_date;
        form.end_date = range.end_date;
    },
    { immediate: true },
);

const firstError = computed(
    () =>
        form.errors.academic_year ??
        form.errors.semester ??
        form.errors.start_date ??
        form.errors.end_date,
);

const submit = () => {
    form.post(SETTINGS_ENDPOINTS.semesters(), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('created'),
    });
};
</script>
