<template>
    <section class="admin-panel overflow-hidden">
        <div
            v-if="importErrorMessage || previewError"
            class="flex items-start gap-2 border-b px-4 py-2 text-[0.8125rem]"
            :class="TONE_CLASSES.danger"
            role="alert"
        >
            <TriangleAlert
                class="mt-0.5 h-3.5 w-3.5 shrink-0"
                aria-hidden="true"
            />
            {{ importErrorMessage || previewError }}
        </div>

        <!-- 匯入期間 -->
        <div
            class="grid grid-cols-1 gap-3 px-4 py-4 sm:grid-cols-[200px_200px_auto_1fr] sm:items-end"
        >
            <div>
                <label
                    for="import-start"
                    class="mb-1.5 block text-xs font-medium text-a-text-muted"
                    >課表開始日期</label
                >
                <input
                    id="import-start"
                    v-model="importForm.start_date"
                    type="date"
                    required
                    min="1912-08-01"
                    :disabled="
                        previewLoading ||
                        importForm.processing ||
                        revokingImports
                    "
                    class="admin-control admin-num w-full px-2"
                />
            </div>
            <div>
                <label
                    for="import-end"
                    class="mb-1.5 block text-xs font-medium text-a-text-muted"
                    >課表結束日期</label
                >
                <input
                    id="import-end"
                    v-model="importForm.end_date"
                    type="date"
                    required
                    :min="importForm.start_date || undefined"
                    :disabled="
                        previewLoading ||
                        importForm.processing ||
                        revokingImports
                    "
                    class="admin-control admin-num w-full px-2"
                />
            </div>
            <!-- 要匯入的校方學年學期：預設依開始日推算，可手動改選（只用於查詢校方課表） -->
            <fieldset
                :disabled="
                    previewLoading || importForm.processing || revokingImports
                "
            >
                <legend
                    class="mb-1.5 block text-xs font-medium text-a-text-muted"
                >
                    匯入學期
                </legend>
                <div class="flex items-center gap-1.5">
                    <label for="import-school-year" class="sr-only">學年</label>
                    <input
                        id="import-school-year"
                        v-model.number="importForm.school_year"
                        type="number"
                        min="1"
                        max="999"
                        placeholder="114"
                        inputmode="numeric"
                        class="admin-control admin-num w-16 px-2"
                        @input="termTouched = true"
                    />
                    <span class="text-[0.8125rem] text-a-text-muted">學年</span>
                    <label for="import-school-seme" class="sr-only">學期</label>
                    <select
                        id="import-school-seme"
                        v-model.number="importForm.school_seme"
                        class="admin-control pr-7 pl-2"
                        @change="termTouched = true"
                    >
                        <option :value="1">上學期</option>
                        <option :value="2">下學期</option>
                    </select>
                </div>
            </fieldset>
            <p class="pb-1.5 text-xs text-a-text-dim">
                <template
                    v-if="termTouched && suggestedTerm && !matchesSuggested"
                >
                    依開始日應為 {{ termLabel(suggestedTerm) }}，
                    <button
                        type="button"
                        class="underline-offset-2 hover:text-a-text hover:underline disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="
                            previewLoading ||
                            importForm.processing ||
                            revokingImports
                        "
                        @click="resetTerm"
                    >
                        改回
                    </button>
                </template>
                <template v-else>預設依開始日推算，可改選其他學期</template>
            </p>
        </div>

        <!-- 教室選擇（依館別） -->
        <div class="divide-y divide-a-border border-t border-a-border">
            <ImportBuildingPanel
                v-for="buildingCode in buildingOrder.filter(
                    (b) => (classroomsByBuilding[b]?.length ?? 0) > 0,
                )"
                :key="buildingCode"
                :building-code="buildingCode"
                :building-label="buildingLabels[buildingCode] ?? buildingCode"
                :rooms="classroomsByBuilding[buildingCode]"
                :selected-classroom-set="selectedClassroomSet"
                @select-all="selectAllInBuilding"
                @toggle-room="toggleClassroomSelection"
            />
        </div>

        <div
            v-if="isAwaitingImportConfirmation"
            class="flex items-center gap-2 border-t px-4 py-2 text-[0.8125rem]"
            :class="TONE_CLASSES.success"
            role="status"
        >
            <Check class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
            已完成預覽，可點「查看預覽」確認後匯入。
        </div>

        <!-- 底部操作列 -->
        <div
            class="flex flex-wrap items-center gap-2 border-t border-a-border bg-a-bg px-4 py-3"
        >
            <button
                type="button"
                class="admin-btn"
                :disabled="selectedClassroomIds.length === 0"
                @click="clearSelectedClassrooms"
            >
                清空選取
            </button>
            <button
                type="button"
                :disabled="
                    revokingImports ||
                    previewLoading ||
                    importForm.processing ||
                    selectedImportedClassrooms.length === 0
                "
                class="admin-btn admin-btn--danger"
                @click="revokeSelectedImports"
            >
                <LoaderCircle
                    v-if="revokingImports"
                    class="h-3.5 w-3.5 animate-spin"
                    aria-hidden="true"
                />
                {{
                    revokingImports
                        ? '撤回中…'
                        : `撤回已匯入（${selectedImportedClassrooms.length}）`
                }}
            </button>

            <span
                v-if="selectedClassroomIds.length > 0"
                class="ml-auto text-xs text-a-text-muted"
            >
                已選
                <span class="admin-num font-medium text-a-text-body">{{
                    selectedClassroomIds.length
                }}</span>
                間
            </span>
            <button
                type="button"
                :disabled="
                    previewLoading ||
                    importForm.processing ||
                    revokingImports ||
                    selectedClassroomIds.length === 0
                "
                class="admin-btn admin-btn--lg admin-btn--primary"
                :class="selectedClassroomIds.length > 0 ? '' : 'ml-auto'"
                @click="handleImportAction"
            >
                <LoaderCircle
                    v-if="previewLoading || importForm.processing"
                    class="h-3.5 w-3.5 animate-spin"
                    aria-hidden="true"
                />
                {{ importActionLabel }}
            </button>
        </div>

        <BaseModal
            :show="importPreviewModalOpen"
            size="xl"
            @close="closeImportPreviewModal"
        >
            <div class="border-b border-a-border px-5 py-3">
                <h3 class="text-sm font-semibold text-a-text">匯入課表預覽</h3>
                <p class="admin-num mt-0.5 text-xs text-a-text-muted">
                    共 {{ previewSchedules.length }} 筆 · 有效期間
                    {{ previewedParams?.start_date }} –
                    {{ previewedParams?.end_date }}
                    <template v-if="previewedParams?.school_year">
                        · 匯入
                        {{
                            termLabel({
                                year: previewedParams.school_year,
                                seme: previewedParams.school_seme ?? 1,
                            })
                        }}
                    </template>
                </p>
                <p
                    v-if="importErrorMessage"
                    role="alert"
                    class="mt-1.5 text-xs"
                    :class="TONE_TEXT_CLASSES.danger"
                >
                    {{ importErrorMessage }}
                </p>
            </div>

            <div class="max-h-[70vh] overflow-y-auto">
                <ImportPreviewTable
                    :classrooms="classrooms"
                    :preview-schedules="previewSchedules"
                    :time-slots="timeSlots"
                />
            </div>

            <div
                class="flex items-center justify-end gap-2 border-t border-a-border bg-a-surface px-5 py-3"
            >
                <button
                    type="button"
                    class="admin-btn admin-btn--lg"
                    @click="closeImportPreviewModal"
                >
                    關閉
                </button>
                <button
                    type="button"
                    :disabled="
                        importForm.processing || previewSchedules.length === 0
                    "
                    class="admin-btn admin-btn--lg admin-btn--primary"
                    @click="submitImport"
                >
                    <LoaderCircle
                        v-if="importForm.processing"
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    {{ importForm.processing ? '匯入中…' : '確認匯入' }}
                </button>
            </div>
        </BaseModal>

        <SemesterCreateModal
            v-if="promptTerm"
            :show="semesterModalOpen"
            :academic-year="promptTerm.year"
            :semester="promptTerm.seme"
            @created="onSemesterCreated"
            @skip="onSemesterSkipped"
            @cancel="semesterModalOpen = false"
        />
    </section>
</template>

<script setup lang="ts">
import { BaseModal } from '@/components';
import { ImportBuildingPanel, ImportPreviewTable } from '@/components/admin';
import { TONE_CLASSES, TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import type {
    BuildingCode,
    BuildingOption,
    ClassroomOption,
    ImportedCourseRange,
    PreviewSchedule,
    SemesterTerm,
    TimeSlotOption,
} from '@/types';
import { getRoomBuildingCode, withBase } from '@/utils';
import { router, useForm } from '@inertiajs/vue3';
import { Check, LoaderCircle, TriangleAlert } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import SemesterCreateModal from './SemesterCreateModal.vue';

const props = defineProps<{
    classrooms: ClassroomOption[];
    buildingOptions: BuildingOption[];
    /** 已匯入課表的期間（依教室） */
    importedCourseRanges: ImportedCourseRange[];
    /** 預覽表把時段 id 轉成節次顯示 */
    timeSlots?: TimeSlotOption[];
    /** 系統已建立的學期 */
    semesters?: SemesterTerm[];
}>();

const selectedClassroomIds = ref<number[]>([]);
const importErrorMessage = ref('');
const previewLoading = ref(false);
const previewError = ref('');
const previewSchedules = ref<PreviewSchedule[]>([]);
const isAwaitingImportConfirmation = ref(false);
const importPreviewModalOpen = ref(false);
const revokingImports = ref(false);

const buildingOrder = computed<BuildingCode[]>(() =>
    props.buildingOptions.map((item) => item.code),
);
const buildingLabels = computed<Record<string, string>>(() => {
    return props.buildingOptions.reduce<Record<string, string>>((acc, item) => {
        acc[item.code] = item.label;
        return acc;
    }, {});
});

const importForm = useForm({
    classroom_ids: [] as number[],
    start_date: '',
    end_date: '',
    /** 要匯入的校方學年學期（只用於查詢校方課表，與系統的學期資料無關） */
    school_year: null as number | null,
    school_seme: 1 as 1 | 2,
});

/** 依開始日推算的校方學年學期：8 月起為新學年上學期，2 月起為下學期 */
const suggestedTerm = computed<{ year: number; seme: 1 | 2 } | null>(() => {
    if (!importForm.start_date) return null;
    const [year, month] = importForm.start_date.split('-').map(Number);
    return {
        year: year - 1911 - Number(month < 8),
        seme: month >= 8 || month === 1 ? 1 : 2,
    };
});

/** 使用者是否手動改過學年學期（改過就不再跟著開始日自動帶入） */
const termTouched = ref(false);
const matchesSuggested = computed(
    () =>
        suggestedTerm.value !== null &&
        importForm.school_year === suggestedTerm.value.year &&
        importForm.school_seme === suggestedTerm.value.seme,
);
const termLabel = (term: { year: number; seme: 1 | 2 }) =>
    `${term.year} 學年${term.seme === 1 ? '上學期' : '下學期'}`;
const resetTerm = () => {
    termTouched.value = false;
    if (suggestedTerm.value) {
        importForm.school_year = suggestedTerm.value.year;
        importForm.school_seme = suggestedTerm.value.seme;
    }
};
watch(suggestedTerm, (term) => {
    if (term && !termTouched.value) {
        importForm.school_year = term.year;
        importForm.school_seme = term.seme;
    }
});

/** 送出用：有填學年才指定，否則由後端依開始日推算 */
const schoolTermPayload = () =>
    importForm.school_year
        ? {
              school_year: importForm.school_year,
              school_seme: importForm.school_seme,
          }
        : {};

interface ImportParams {
    classroom_ids: number[];
    start_date: string;
    end_date: string;
    school_year?: number;
    school_seme?: 1 | 2;
}

/** 目前表單的匯入參數（教室、期間、學期） */
const currentImportParams = (): ImportParams => ({
    classroom_ids: selectedClassroomIds.value
        .map((id) => Number(id))
        .sort((a, b) => a - b),
    start_date: importForm.start_date,
    end_date: importForm.end_date,
    ...schoolTermPayload(),
});

const paramsKey = (params: ImportParams) => JSON.stringify(params);

/**
 * 預覽時使用的參數。確認匯入一律送出這組參數，
 * 確保實際匯入的就是畫面上預覽的課表（不會因預覽期間改了學期而送出另一個學期）。
 */
const previewedParams = ref<ImportParams | null>(null);
let previewSeq = 0;
const importRangeLabel = computed(() =>
    importForm.start_date
        ? `${importForm.start_date} – ${importForm.end_date || importForm.start_date} 期間`
        : '尚未結束',
);
/** 「已匯入」：與目前填寫的課表期間重疊（未填期間時：尚未結束的匯入課表） */
const importRange = computed(() => {
    const today = new Date().toLocaleDateString('sv-SE');
    return {
        start: importForm.start_date || today,
        end: importForm.end_date || importForm.start_date || '9999-12-31',
    };
});
const classroomsWithImportStatus = computed(() => {
    const { start, end } = importRange.value;
    const importedIds = new Set(
        props.importedCourseRanges
            .filter(
                (range) => range.start_date <= end && range.end_date >= start,
            )
            .map((range) => range.classroom_id),
    );
    return props.classrooms.map((room) => ({
        ...room,
        has_imported: importedIds.has(room.id),
    }));
});

const selectedClassroomSet = computed(
    () => new Set(selectedClassroomIds.value.map((id) => Number(id))),
);
const selectedImportedClassrooms = computed(() => {
    return classroomsWithImportStatus.value.filter(
        (room) => selectedClassroomSet.value.has(room.id) && room.has_imported,
    );
});

const importActionLabel = computed(() => {
    if (previewLoading.value) return '預覽中...';
    if (importForm.processing) return '匯入中...';
    if (isAwaitingImportConfirmation.value) return '查看預覽';
    return `預覽匯入 ${selectedClassroomIds.value.length} 間教室`;
});

const classroomsByBuilding = computed<Record<string, ClassroomOption[]>>(() => {
    const grouped: Record<string, ClassroomOption[]> = {};

    for (const code of buildingOrder.value) {
        grouped[code] = classroomsWithImportStatus.value.filter(
            (room) => getRoomBuildingCode(room) === code,
        );
    }

    return grouped;
});

watch(
    [
        selectedClassroomIds,
        () => importForm.start_date,
        () => importForm.end_date,
        () => importForm.school_year,
        () => importForm.school_seme,
    ],
    () => {
        previewSchedules.value = [];
        previewedParams.value = null;
        previewError.value = '';
        importErrorMessage.value = '';
        isAwaitingImportConfirmation.value = false;
        importPreviewModalOpen.value = false;
    },
    { deep: true },
);

function toggleClassroomSelection(room: ClassroomOption) {
    importErrorMessage.value = '';
    const selected = new Set(selectedClassroomIds.value);
    if (selected.has(room.id)) {
        selected.delete(room.id);
        selectedClassroomIds.value = Array.from(selected);
        return;
    }
    selected.add(room.id);
    selectedClassroomIds.value = Array.from(selected);
}

function selectAllInBuilding(buildingCode: BuildingCode) {
    importErrorMessage.value = '';
    const ids = classroomsByBuilding.value[buildingCode].map((room) => room.id);
    selectedClassroomIds.value = Array.from(
        new Set([...selectedClassroomIds.value, ...ids]),
    );
}

function clearSelectedClassrooms() {
    selectedClassroomIds.value = [];
    importErrorMessage.value = '';
    previewSchedules.value = [];
    previewError.value = '';
    isAwaitingImportConfirmation.value = false;
    importPreviewModalOpen.value = false;
}

function closeImportPreviewModal() {
    importPreviewModalOpen.value = false;
}

async function previewImport() {
    importErrorMessage.value = '';
    previewError.value = '';
    if (selectedClassroomIds.value.length === 0) {
        previewError.value = '請至少選擇一間教室。';
        return;
    }
    if (!importForm.start_date || !importForm.end_date) {
        previewError.value = '請填寫課表的開始及結束日期。';
        return;
    }
    if (importForm.end_date < importForm.start_date) {
        previewError.value = '課表結束日期須為開始日期或之後。';
        return;
    }
    previewLoading.value = true;
    previewSchedules.value = [];
    previewedParams.value = null;
    isAwaitingImportConfirmation.value = false;
    const seq = ++previewSeq;
    const params = currentImportParams();
    try {
        const response = await window.axios.post(
            withBase('/admin/long-term-borrowing/preview'),
            params,
        );
        // 回應抵達前條件已改變（教室、期間或學期）或已有較新的預覽：捨棄這份結果
        if (
            seq !== previewSeq ||
            paramsKey(params) !== paramsKey(currentImportParams())
        )
            return;
        const schedules = (response?.data?.schedules ??
            []) as PreviewSchedule[];
        previewSchedules.value = schedules;
        previewedParams.value = params;
        if (schedules.length === 0) {
            previewError.value = '預覽成功，但未取得可匯入課表。';
            return;
        }
        isAwaitingImportConfirmation.value = true;
        importPreviewModalOpen.value = true;
    } catch (error: any) {
        if (seq !== previewSeq) return;
        const backendMessage =
            error?.response?.data?.errors?.import?.[0] ||
            error?.response?.data?.errors?.start_date?.[0] ||
            error?.response?.data?.errors?.end_date?.[0] ||
            error?.response?.data?.errors?.classroom_ids?.[0] ||
            error?.response?.data?.message;
        previewError.value =
            backendMessage || '預覽失敗，請確認匯入服務與參數設定。';
    } finally {
        if (seq === previewSeq) previewLoading.value = false;
    }
}

// ── 匯入的學年學期尚未建立：先提示新增學期 ──
const semesterModalOpen = ref(false);
/** 視窗開啟時要新增的學期（固定下來，新增成功後清單更新也不影響視窗） */
const promptTerm = ref<{ year: number; seme: 1 | 2 } | null>(null);
/** 本次已選擇略過新增的學期（同一學期不再重複詢問） */
const skippedTermKeys = new Set<string>();
/** 實際要匯入的學年學期：有填就用填的，否則與後端相同由開始日推算 */
const importTerm = computed(() =>
    importForm.school_year
        ? { year: importForm.school_year, seme: importForm.school_seme }
        : suggestedTerm.value,
);
const termKey = (term: { year: number; seme: 1 | 2 }) =>
    `${term.year}-${term.seme}`;
const missingTerm = computed(() => {
    const term = importTerm.value;
    if (!term) return null;
    const exists = (props.semesters ?? []).some(
        (item) =>
            item.academic_year === term.year && item.semester === term.seme,
    );
    return exists ? null : term;
});

function onSemesterCreated() {
    semesterModalOpen.value = false;
    void previewImport();
}

function onSemesterSkipped() {
    if (promptTerm.value) skippedTermKeys.add(termKey(promptTerm.value));
    semesterModalOpen.value = false;
    void previewImport();
}

async function handleImportAction() {
    importErrorMessage.value = '';

    if (selectedClassroomIds.value.length === 0) {
        importErrorMessage.value = '請至少選擇一間教室。';
        return;
    }

    if (
        isAwaitingImportConfirmation.value &&
        previewSchedules.value.length > 0
    ) {
        importPreviewModalOpen.value = true;
        return;
    }

    // 日期未填等問題交給預覽處理；條件齊全且學期尚未建立時，先詢問是否新增
    if (
        importForm.start_date &&
        importForm.end_date &&
        missingTerm.value &&
        !skippedTermKeys.has(termKey(missingTerm.value))
    ) {
        promptTerm.value = { ...missingTerm.value };
        semesterModalOpen.value = true;
        return;
    }

    await previewImport();
}

function submitImport() {
    importErrorMessage.value = '';
    if (selectedClassroomIds.value.length === 0) {
        importErrorMessage.value = '請至少選擇一間教室。';
        return;
    }
    const params = previewedParams.value;
    // 預覽後條件有變（理論上會清空預覽，這裡再保險一次）：要求重新預覽
    if (
        previewSchedules.value.length === 0 ||
        !params ||
        paramsKey(params) !== paramsKey(currentImportParams())
    ) {
        importErrorMessage.value = '請先完成課表預覽，再進行匯入。';
        importPreviewModalOpen.value = false;
        return;
    }
    importForm.classroom_ids = params.classroom_ids;
    importForm
        .transform(() => ({ ...params }))
        .post(withBase('/admin/long-term-borrowing/import'), {
            preserveScroll: true,
            onSuccess: () => {
                selectedClassroomIds.value = [];
                previewSchedules.value = [];
                previewError.value = '';
                isAwaitingImportConfirmation.value = false;
                importPreviewModalOpen.value = false;
            },
            onError: (errors) => {
                importErrorMessage.value =
                    Object.values(errors)[0] ||
                    '匯入失敗，請確認匯入服務與參數設定。';
                importPreviewModalOpen.value = true;
            },
        });
}

async function revokeSelectedImports() {
    const targetRooms = selectedImportedClassrooms.value;
    if (targetRooms.length === 0) {
        importErrorMessage.value = '請先勾選至少一間已匯入教室。';
        return;
    }

    const roomCodes = targetRooms.map((room) => room.code).join('、');
    if (
        !confirm(
            `確定要撤回以下教室的課表匯入嗎？\n${roomCodes}\n此操作將撤回這些教室在 ${importRangeLabel.value} 的匯入課表（已開始的課程保留今天以前的節次為紀錄，已結束的不受影響）。`,
        )
    ) {
        return;
    }

    revokingImports.value = true;
    importErrorMessage.value = '';

    const failedCodes: string[] = [];
    for (const room of targetRooms) {
        try {
            await window.axios.delete(
                withBase(`/admin/long-term-borrowing/import/${room.id}`),
                {
                    params: {
                        start_date: importForm.start_date || undefined,
                        end_date: importForm.end_date || undefined,
                    },
                },
            );
        } catch {
            failedCodes.push(room.code);
        }
    }

    revokingImports.value = false;

    if (failedCodes.length > 0) {
        importErrorMessage.value = `部分撤回失敗：${failedCodes.join('、')}`;
    }

    selectedClassroomIds.value = selectedClassroomIds.value.filter(
        (id) => !targetRooms.some((room) => room.id === id),
    );
    router.reload();
}
</script>
