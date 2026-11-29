<template>
    <SettingsSection
        title="學期資料"
        description="只用於黑名單預設停權（到學期結束）與數據統計；課表與長期借用依各自的起訖日生效，不受學期影響。新增後立即生效，不需按儲存。"
    >
        <template #aside>
            <p class="mt-1.5 text-xs text-a-text-2">
                目前學期：<span class="font-medium text-a-text">{{
                    currentSemester ?? '尚未設定'
                }}</span>
            </p>
        </template>

        <!-- 新增列：學年｜學期｜起訖日期｜新增 -->
        <form
            class="flex flex-wrap items-center gap-1.5"
            novalidate
            @submit.prevent="submit"
        >
            <label for="semester-year" class="sr-only">學年</label>
            <input
                id="semester-year"
                v-model.number="form.academic_year"
                type="number"
                min="1"
                class="admin-control admin-num w-16 px-2"
                :aria-invalid="Boolean(form.errors.academic_year)"
            />
            <span class="text-[13px] text-a-text-muted">學年</span>
            <label for="semester-term" class="sr-only">學期</label>
            <select
                id="semester-term"
                v-model.number="form.semester"
                class="admin-control pr-7 pl-2"
            >
                <option :value="1">上學期</option>
                <option :value="2">下學期</option>
            </select>
            <label for="semester-start" class="sr-only">開始日期</label>
            <input
                id="semester-start"
                v-model="form.start_date"
                type="date"
                class="admin-control admin-num px-2"
                :aria-invalid="Boolean(form.errors.start_date)"
            />
            <span class="text-a-text-dim">–</span>
            <label for="semester-end" class="sr-only">結束日期</label>
            <input
                id="semester-end"
                v-model="form.end_date"
                type="date"
                class="admin-control admin-num px-2"
                :aria-invalid="Boolean(form.errors.end_date)"
            />
            <button
                type="submit"
                class="admin-btn"
                :disabled="
                    form.processing || !form.start_date || !form.end_date
                "
            >
                新增學期
            </button>
            <span
                v-if="form.recentlySuccessful"
                class="text-xs"
                :class="TONE_TEXT_CLASSES.success"
                role="status"
                >已新增</span
            >
        </form>
        <p
            v-if="firstError"
            class="mt-1 text-xs"
            :class="TONE_TEXT_CLASSES.danger"
        >
            {{ firstError }}
        </p>

        <div
            class="mt-3 max-w-md overflow-hidden rounded-[6px] border border-a-border"
        >
            <table class="w-full text-[13px]">
                <thead class="bg-a-bg">
                    <tr
                        class="border-b border-a-border text-xs text-a-text-muted"
                    >
                        <th
                            scope="col"
                            class="h-7 px-2.5 text-left font-medium"
                        >
                            學期
                        </th>
                        <th
                            scope="col"
                            class="h-7 px-2.5 text-left font-medium"
                        >
                            期間
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-a-divider">
                    <tr v-if="semesters.length === 0">
                        <td
                            colspan="2"
                            class="px-2.5 py-6 text-center text-a-text-dim"
                        >
                            尚無學期資料
                        </td>
                    </tr>
                    <tr
                        v-for="semester in semesters"
                        :key="semester.id"
                        class="h-8"
                    >
                        <td class="px-2.5 text-a-text-body">
                            {{ semester.display_name }}
                        </td>
                        <td class="admin-num px-2.5 text-a-text-muted">
                            {{ semester.start_date }} – {{ semester.end_date }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </SettingsSection>
</template>

<script setup lang="ts">
import { SETTINGS_ENDPOINTS } from '@/api/adminSettings';
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import type { SemesterItem } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import SettingsSection from './SettingsSection.vue';

defineProps<{
    currentSemester: string | null;
    semesters: SemesterItem[];
}>();

// 民國年
const currentYear = new Date().getFullYear() - 1911;

const form = useForm<{
    academic_year: number;
    semester: 1 | 2;
    start_date: string;
    end_date: string;
}>({
    academic_year: currentYear,
    semester: 1,
    start_date: '',
    end_date: '',
});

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
        onSuccess: () => form.reset('start_date', 'end_date'),
    });
};
</script>
