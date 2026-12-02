<template>
    <BaseModal :show="show" size="sm" @close="$emit('close')">
        <div class="border-b border-a-border px-5 py-3">
            <h4 class="text-sm font-semibold text-a-text">處理時段衝突</h4>
            <p
                v-if="activeConflictSlot"
                class="mt-0.5 text-xs text-a-text-muted"
            >
                {{
                    `週${weekdayNameMap[activeConflictSlot.dayOfWeek]} ${formatPeriodLabel(periodLabelText(activeConflictSlot.period))}`
                }}
            </p>
        </div>

        <div class="space-y-2 px-5 py-4">
            <button
                v-for="option in options"
                :key="option.action"
                type="button"
                :disabled="loading"
                class="flex w-full flex-col items-start rounded-[6px] border px-3 py-2.5 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-50"
                :class="
                    option.danger
                        ? 'border-a-tone-danger-border hover:bg-a-tone-danger-bg'
                        : 'border-a-border hover:border-a-border-2 hover:bg-a-surface-hover'
                "
                @click="$emit('action', option.action)"
            >
                <span
                    class="text-[0.8125rem] font-medium"
                    :class="
                        option.danger ? 'text-a-tone-danger-fg' : 'text-a-text'
                    "
                >
                    {{ option.label }}
                </span>
                <span class="mt-0.5 text-xs text-a-text-muted">{{
                    option.description
                }}</span>
            </button>
        </div>

        <div
            class="flex justify-end border-t border-a-border bg-a-surface px-5 py-3"
        >
            <button
                type="button"
                class="admin-btn admin-btn--lg"
                @click="$emit('close')"
            >
                關閉
            </button>
        </div>
    </BaseModal>
</template>

<script setup lang="ts">
import { BaseModal } from '@/components';
import type { ManualConflictKind, SlotResolutionAction } from '@/types';
import { formatPeriodLabel } from '@/utils';
import { computed } from 'vue';

interface ActiveConflictSlot {
    slotKey: string;
    dayOfWeek: number;
    period: number;
    kind: ManualConflictKind;
    conflictKey?: string;
    bookingId?: number;
}

const props = defineProps<{
    show: boolean;
    loading: boolean;
    activeConflictSlot: ActiveConflictSlot | null;
    weekdayNameMap: Record<number, string>;
    periodLabelText: (period: number) => string;
}>();

defineEmits<{
    close: [];
    action: [action: SlotResolutionAction];
}>();

interface ConflictOption {
    action: SlotResolutionAction;
    label: string;
    description: string;
    danger?: boolean;
}

/** 各衝突類型可選的處理方式（文案與原版相同） */
const OPTIONS_BY_KIND: Record<ManualConflictKind, ConflictOption[]> = {
    schedule: [
        {
            action: 'cancel_slot',
            label: '取消該節',
            description: '移除此時段的長期借用安排',
            danger: true,
        },
    ],
    short_term_pending: [
        {
            action: 'review_pending',
            label: '跳轉審核',
            description: '保留目前進度為草稿並前往查看',
        },
        {
            action: 'reject_and_override',
            label: '直接覆蓋並設為不通過',
            description: '將強制佔用，且整筆短期申請（含其他節次）會被設為不通過',
            danger: true,
        },
    ],
    short_term_approved: [
        {
            action: 'defer_to_short_term',
            label: '該節讓給短期借用',
            description: '僅限當日當節，其他週同節仍由長期借用使用',
        },
        {
            action: 'override_with_long_term',
            label: '讓給長期借用（覆蓋）',
            description: '會將整筆短期借用申請（含其他節次）設為不通過，請謹慎操作',
            danger: true,
        },
    ],
};

const options = computed(() =>
    props.activeConflictSlot
        ? OPTIONS_BY_KIND[props.activeConflictSlot.kind]
        : [],
);
</script>
