<template>
    <SettingsSection
        title="館別清單"
        description="首頁館別分頁、審核館別篩選、課表匯入共用。代號第 1 碼為校區，其後為館別代碼（例如 BGC＝B 校區、館別 GC）。"
    >
        <div
            class="max-w-md overflow-hidden rounded-[6px] border border-a-border"
        >
            <table class="w-full text-[13px]">
                <thead class="bg-a-bg">
                    <tr
                        class="border-b border-a-border text-xs text-a-text-muted"
                    >
                        <th
                            scope="col"
                            class="h-7 w-28 px-2.5 text-left font-medium"
                        >
                            代號
                        </th>
                        <th
                            scope="col"
                            class="h-7 px-2.5 text-left font-medium"
                        >
                            名稱
                        </th>
                        <th scope="col" class="h-7 w-9">
                            <span class="sr-only">操作</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-a-divider">
                    <tr v-for="(row, index) in rows" :key="row.uid">
                        <td class="px-1.5 py-1">
                            <input
                                v-model.trim="row.code"
                                aria-label="代號"
                                placeholder="BGC"
                                maxlength="10"
                                autocomplete="off"
                                class="admin-control admin-num h-7 w-full border-transparent bg-transparent px-1.5 uppercase hover:border-a-border focus:border-a-accent"
                                :class="
                                    errorOf(index, 'code')
                                        ? 'border-a-tone-danger-border'
                                        : ''
                                "
                                :aria-invalid="Boolean(errorOf(index, 'code'))"
                            />
                        </td>
                        <td class="px-1.5 py-1">
                            <input
                                v-model.trim="row.label"
                                aria-label="名稱"
                                placeholder="綜三館"
                                maxlength="50"
                                autocomplete="off"
                                class="admin-control h-7 w-full border-transparent bg-transparent px-1.5 hover:border-a-border focus:border-a-accent"
                                :class="
                                    errorOf(index, 'label')
                                        ? 'border-a-tone-danger-border'
                                        : ''
                                "
                                :aria-invalid="Boolean(errorOf(index, 'label'))"
                            />
                        </td>
                        <td class="pr-1 text-right">
                            <button
                                type="button"
                                class="inline-flex h-7 w-7 items-center justify-center rounded-[4px] text-a-text-dim hover:bg-a-surface-hover hover:text-a-text disabled:opacity-40"
                                :disabled="rows.length <= 1"
                                :aria-label="`移除館別 ${row.label || row.code || index + 1}`"
                                @click="rows.splice(index, 1)"
                            >
                                <X class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ul
            v-if="rowErrors.length || errors.buildings"
            class="mt-1.5 space-y-0.5 text-xs"
            :class="TONE_TEXT_CLASSES.danger"
        >
            <li v-if="errors.buildings">{{ errors.buildings }}</li>
            <li v-for="error in rowErrors" :key="error">{{ error }}</li>
        </ul>

        <button
            type="button"
            class="mt-1.5 inline-flex items-center gap-1 text-xs text-a-text-muted hover:text-a-text"
            @click="rows.push(createBuildingRow())"
        >
            <Plus class="h-3.5 w-3.5" aria-hidden="true" />新增館別
        </button>
    </SettingsSection>
</template>

<script setup lang="ts">
import {
    createBuildingRow,
    type BuildingRow,
} from '@/composables/useSystemSettingsForm';
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import { Plus, X } from 'lucide-vue-next';
import { computed } from 'vue';
import SettingsSection from './SettingsSection.vue';

/** 與頁面表單共用同一個陣列 */
const rows = defineModel<BuildingRow[]>({ required: true });

const props = defineProps<{ errors: Record<string, string | undefined> }>();

const errorOf = (index: number, field: 'code' | 'label') =>
    props.errors[`buildings.${index}.${field}`];

/** 錯誤訊息依列整理，例如「第 2 列：代號重複了。」 */
const rowErrors = computed(() =>
    rows.value.flatMap((_, index) =>
        (['code', 'label'] as const)
            .map((field) => errorOf(index, field))
            .filter((message): message is string => Boolean(message))
            .map((message) => `第 ${index + 1} 列：${message}`),
    ),
);
</script>
