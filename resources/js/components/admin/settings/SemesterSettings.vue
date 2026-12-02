<template>
    <SettingsSection
        title="學期資料"
        description="只用於黑名單預設停權（到學期結束）與數據統計；課表與長期借用依各自的起訖日生效，不受學期影響。新增或修改後立即生效，不需按儲存。匯入課表時若該學期尚未建立，也會提示新增。"
    >
        <template #aside>
            <p class="mt-1.5 text-xs text-a-text-2">
                目前學期：<span class="font-medium text-a-text">{{
                    currentSemester ?? '尚未設定'
                }}</span>
            </p>
        </template>

        <!-- 新增列：學年｜學期｜起訖日期｜新增 -->
        <form novalidate @submit.prevent="submitCreate">
            <SemesterFields
                v-model:academic-year="createForm.academic_year"
                v-model:semester="createForm.semester"
                v-model:start-date="createForm.start_date"
                v-model:end-date="createForm.end_date"
                id-prefix="semester-new"
                :errors="createForm.errors"
                :disabled="createForm.processing"
            >
                <button
                    type="submit"
                    class="admin-btn"
                    :disabled="
                        createForm.processing ||
                        !createForm.academic_year ||
                        !createForm.start_date ||
                        !createForm.end_date
                    "
                >
                    新增學期
                </button>
                <span
                    v-if="createForm.recentlySuccessful"
                    class="text-xs"
                    :class="TONE_TEXT_CLASSES.success"
                    role="status"
                    >已新增</span
                >
            </SemesterFields>
        </form>
        <p
            v-if="firstError(createForm.errors)"
            class="mt-1 text-xs"
            :class="TONE_TEXT_CLASSES.danger"
            role="alert"
        >
            {{ firstError(createForm.errors) }}
        </p>

        <div
            class="mt-3 max-w-2xl overflow-hidden rounded-[6px] border border-a-border"
        >
            <table class="w-full text-[0.8125rem]">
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
                        <th scope="col" class="h-7 w-16 px-2.5">
                            <span class="sr-only">操作</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-a-divider">
                    <tr v-if="semesters.length === 0">
                        <td
                            colspan="3"
                            class="px-2.5 py-6 text-center text-a-text-dim"
                        >
                            尚無學期資料
                        </td>
                    </tr>
                    <template v-for="item in semesters" :key="item.id">
                        <!-- 修改中：整列換成編輯欄位 -->
                        <tr v-if="editingId === item.id" class="bg-a-bg">
                            <td colspan="3" class="px-2.5 py-2">
                                <form
                                    novalidate
                                    @submit.prevent="submitEdit(item.id)"
                                    @keydown.esc.prevent="cancelEdit"
                                >
                                    <SemesterFields
                                        v-model:academic-year="
                                            editForm.academic_year
                                        "
                                        v-model:semester="editForm.semester"
                                        v-model:start-date="editForm.start_date"
                                        v-model:end-date="editForm.end_date"
                                        :id-prefix="`semester-${item.id}`"
                                        :errors="editForm.errors"
                                        :disabled="editForm.processing"
                                    >
                                        <button
                                            type="submit"
                                            class="admin-btn admin-btn--primary"
                                            :disabled="
                                                editForm.processing ||
                                                !editForm.academic_year ||
                                                !editForm.start_date ||
                                                !editForm.end_date
                                            "
                                        >
                                            儲存
                                        </button>
                                        <button
                                            type="button"
                                            class="admin-btn"
                                            :disabled="editForm.processing"
                                            @click="cancelEdit"
                                        >
                                            取消
                                        </button>
                                    </SemesterFields>
                                </form>
                                <p
                                    v-if="firstError(editForm.errors)"
                                    class="mt-1 text-xs"
                                    :class="TONE_TEXT_CLASSES.danger"
                                    role="alert"
                                >
                                    {{ firstError(editForm.errors) }}
                                </p>
                            </td>
                        </tr>
                        <tr v-else class="h-8">
                            <td class="px-2.5 text-a-text-body">
                                {{ item.display_name }}
                                <span
                                    v-if="item.id === updatedId"
                                    class="ml-1.5 text-xs"
                                    :class="TONE_TEXT_CLASSES.success"
                                    role="status"
                                    >已更新</span
                                >
                            </td>
                            <td class="admin-num px-2.5 text-a-text-muted">
                                {{ item.start_date }} – {{ item.end_date }}
                            </td>
                            <td class="px-2.5 text-right">
                                <button
                                    type="button"
                                    class="admin-btn h-6 px-2 text-xs"
                                    :aria-label="`修改 ${item.display_name}`"
                                    @click="startEdit(item)"
                                >
                                    修改
                                </button>
                            </td>
                        </tr>
                    </template>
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
import { ref } from 'vue';
import SemesterFields from './SemesterFields.vue';
import SettingsSection from './SettingsSection.vue';

defineProps<{
    currentSemester: string | null;
    semesters: SemesterItem[];
}>();

interface SemesterFormData {
    academic_year: number | null;
    semester: 1 | 2;
    start_date: string;
    end_date: string;
}

type SemesterErrors = Partial<Record<keyof SemesterFormData, string>>;

const firstError = (errors: SemesterErrors) =>
    errors.academic_year ??
    errors.semester ??
    errors.start_date ??
    errors.end_date;

// 民國年
const currentYear = new Date().getFullYear() - 1911;

const createForm = useForm<SemesterFormData>({
    academic_year: currentYear,
    semester: 1,
    start_date: '',
    end_date: '',
});

const submitCreate = () => {
    createForm.post(SETTINGS_ENDPOINTS.semesters(), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => createForm.reset('start_date', 'end_date'),
    });
};

// ── 修改（一次只改一筆） ──
const editingId = ref<number | null>(null);
const updatedId = ref<number | null>(null);
const editForm = useForm<SemesterFormData>({
    academic_year: null,
    semester: 1,
    start_date: '',
    end_date: '',
});

const startEdit = (item: SemesterItem) => {
    editForm.clearErrors();
    editForm.academic_year = item.academic_year;
    editForm.semester = item.semester;
    editForm.start_date = item.start_date;
    editForm.end_date = item.end_date;
    editingId.value = item.id;
    updatedId.value = null;
};

const cancelEdit = () => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (id: number) => {
    editForm.put(SETTINGS_ENDPOINTS.semester(id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            editingId.value = null;
            updatedId.value = id;
        },
    });
};
</script>
