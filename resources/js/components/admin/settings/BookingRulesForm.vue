<template>
    <SettingsSection
        title="短期借用規則"
        description="套用於首頁送出的申請，填 0 表示不限制；已送出的申請不受影響。"
    >
        <!-- 每條規則一行：標籤｜數值＋單位｜效果說明 -->
        <div
            class="grid grid-cols-[auto_auto] items-center gap-x-3 gap-y-1.5 text-[0.8125rem] sm:grid-cols-[auto_auto_minmax(0,1fr)]"
        >
            <template v-for="field in FIELDS" :key="field.key">
                <label :for="`rule-${field.key}`" class="text-a-text-2">{{
                    field.label
                }}</label>
                <div class="flex items-center gap-1.5">
                    <input
                        :id="`rule-${field.key}`"
                        v-model.number="rules[field.key]"
                        type="number"
                        min="0"
                        :max="field.max"
                        inputmode="numeric"
                        class="admin-control admin-num w-16 px-2"
                        :aria-describedby="`rule-${field.key}-hint`"
                        :aria-invalid="Boolean(errorOf(field.key))"
                    />
                    <span class="text-a-text-muted">{{ field.unit }}</span>
                </div>
                <p
                    :id="`rule-${field.key}-hint`"
                    class="col-span-2 -mt-1 text-xs sm:col-span-1 sm:mt-0"
                    :class="
                        errorOf(field.key)
                            ? TONE_TEXT_CLASSES.danger
                            : 'text-a-text-dim'
                    "
                >
                    {{ errorOf(field.key) ?? describe(field.key) }}
                </p>
            </template>
        </div>
    </SettingsSection>
</template>

<script setup lang="ts">
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import type { BookingRulesSetting } from '@/types';
import SettingsSection from './SettingsSection.vue';

const FIELDS: Array<{
    key: keyof BookingRulesSetting;
    label: string;
    unit: string;
    max: number;
}> = [
    { key: 'min_advance_days', label: '最晚需提前', unit: '天申請', max: 365 },
    { key: 'max_days', label: '借用天數限制', unit: '天', max: 365 },
    { key: 'max_slots', label: '單筆最多', unit: '節', max: 500 },
];

/** 與頁面表單共用同一個物件 */
const rules = defineModel<BookingRulesSetting>({ required: true });

const props = defineProps<{ errors: Record<string, string | undefined> }>();

const errorOf = (key: keyof BookingRulesSetting) =>
    props.errors[`booking_rules.${key}`];

/** 依目前輸入即時說明規則效果 */
const describe = (key: keyof BookingRulesSetting): string => {
    const value = Number(rules.value[key]) || 0;
    if (key === 'min_advance_days')
        return value > 0
            ? `今天只能申請 ${value} 天後（含）的日期`
            : '不限制，當天也可申請';
    if (key === 'max_days')
        return value === 1
            ? '一筆申請只能選同一天（不可跨日）'
            : value > 0
              ? `一筆申請最多選 ${value} 個日期`
              : '不限制天數，可跨日申請';
    return value > 0 ? `所有日期合計最多 ${value} 節` : '不限制節數';
};
</script>
