<template>
    <form class="space-y-2" @submit.prevent="submit">
        <div class="flex items-baseline justify-between">
            <label :for="inputId" class="text-xs font-medium text-a-text-2"
                >不通過原因</label
            >
            <span class="admin-num text-xs text-a-text-dim"
                >{{ reason.length }}/{{ REJECTION_REASON_MAX_LENGTH }}</span
            >
        </div>

        <textarea
            :id="inputId"
            ref="inputRef"
            v-model="reason"
            rows="3"
            :maxlength="REJECTION_REASON_MAX_LENGTH"
            placeholder="將隨通知信寄給申請人（選填）"
            class="admin-control block h-auto w-full resize-none px-2.5 py-2 leading-relaxed placeholder:text-a-text-dim"
            @keydown.meta.enter.prevent="submit"
            @keydown.ctrl.enter.prevent="submit"
        ></textarea>

        <div class="flex flex-wrap gap-1">
            <button
                v-for="preset in REJECTION_REASON_PRESETS"
                :key="preset"
                type="button"
                class="h-6 rounded-[4px] border border-a-border px-2 text-xs text-a-text-muted transition-colors hover:border-a-border-2 hover:text-a-text-body"
                @click="reason = preset"
            >
                {{ preset }}
            </button>
        </div>

        <div class="flex items-center justify-end gap-2 pt-1">
            <button
                type="button"
                class="admin-btn admin-btn--lg"
                :disabled="processing"
                @click="emit('cancel')"
            >
                取消
            </button>
            <button
                type="submit"
                class="admin-btn admin-btn--lg admin-btn--danger"
                :disabled="processing"
            >
                <LoaderCircle
                    v-if="processing"
                    class="h-3.5 w-3.5 animate-spin"
                    aria-hidden="true"
                />
                {{ submitLabel }}
            </button>
        </div>
    </form>
</template>

<script setup lang="ts">
import {
    REJECTION_REASON_MAX_LENGTH,
    REJECTION_REASON_PRESETS,
} from '@/constants/bookingWorkspace';
import { LoaderCircle } from 'lucide-vue-next';
import { onMounted, ref, useId } from 'vue';

/**
 * 不通過表單：原因輸入狀態完全封裝在此元件內，
 * 父層只在送出時收到最終字串，不需管理草稿狀態。
 */
withDefaults(
    defineProps<{
        processing?: boolean;
        submitLabel?: string;
    }>(),
    { processing: false, submitLabel: '確認不通過' },
);

const emit = defineEmits<{
    (e: 'submit', reason: string): void;
    (e: 'cancel'): void;
}>();

const inputId = useId();
const inputRef = ref<HTMLTextAreaElement | null>(null);
const reason = ref('');

const submit = () => emit('submit', reason.value.trim());

onMounted(() => inputRef.value?.focus());
</script>
