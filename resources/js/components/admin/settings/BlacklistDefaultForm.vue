<template>
    <SettingsSection
        title="黑名單預設停權時間"
        description="新增停權時停權日期的預設值，新增時仍可個別修改。"
    >
        <fieldset
            class="flex flex-wrap items-center gap-x-5 gap-y-2 text-[0.8125rem] text-a-text-2"
        >
            <legend class="sr-only">預設停權方式</legend>
            <label class="inline-flex items-center gap-1.5">
                <input
                    v-model="value.mode"
                    type="radio"
                    value="semester_end"
                    class="accent-a-accent"
                />
                到目前學期結束日
            </label>
            <label class="inline-flex items-center gap-1.5">
                <input
                    v-model="value.mode"
                    type="radio"
                    value="days"
                    class="accent-a-accent"
                />
                固定
                <input
                    v-model.number="value.days"
                    type="number"
                    min="1"
                    max="3650"
                    inputmode="numeric"
                    aria-label="停權天數"
                    class="admin-control admin-num w-16 px-2"
                    :disabled="value.mode !== 'days'"
                    :aria-invalid="Boolean(error)"
                />
                天
            </label>
        </fieldset>
        <p v-if="error" class="mt-1 text-xs" :class="TONE_TEXT_CLASSES.danger">
            {{ error }}
        </p>
    </SettingsSection>
</template>

<script setup lang="ts">
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import type { BlacklistDefaultSetting } from '@/types';
import { computed } from 'vue';
import SettingsSection from './SettingsSection.vue';

/** 與頁面表單共用同一個物件 */
const value = defineModel<BlacklistDefaultSetting>({ required: true });

const props = defineProps<{ errors: Record<string, string | undefined> }>();

const error = computed(
    () =>
        props.errors['blacklist_default.days'] ??
        props.errors['blacklist_default.mode'],
);
</script>
