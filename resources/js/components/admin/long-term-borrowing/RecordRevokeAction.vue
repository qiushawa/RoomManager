<template>
    <div v-if="!confirming" class="flex items-center gap-2">
        <slot name="secondary" />
        <p v-if="!revocable" class="ml-auto text-xs text-a-text-dim">
            {{ disabledHint }}
        </p>
        <button
            v-else
            type="button"
            class="admin-btn admin-btn--lg admin-btn--danger ml-auto"
            @click="confirming = true"
        >
            {{ label }}
        </button>
    </div>

    <div
        v-else
        class="space-y-2"
        role="alertdialog"
        :aria-label="`確認${label}`"
    >
        <p class="text-[0.8125rem] text-a-text-body">{{ confirmText }}</p>
        <div class="flex items-center justify-end gap-2">
            <button
                type="button"
                class="admin-btn admin-btn--lg"
                :disabled="processing"
                @click="confirming = false"
            >
                取消
            </button>
            <button
                ref="confirmRef"
                type="button"
                class="admin-btn admin-btn--lg admin-btn--danger"
                :disabled="processing"
                @click="emit('confirm')"
            >
                <LoaderCircle
                    v-if="processing"
                    class="h-3.5 w-3.5 animate-spin"
                    aria-hidden="true"
                />
                確認{{ label }}
            </button>
        </div>
    </div>
</template>

<script setup lang="ts">
import { LoaderCircle } from 'lucide-vue-next';
import { nextTick, ref, watch } from 'vue';

/**
 * 兩段式刪除確認：取代 window.confirm，確認狀態封裝在元件內部。
 * secondary 插槽可放同一列的其他操作（例如「修改節次」）。
 */
withDefaults(
    defineProps<{
        revocable: boolean;
        processing?: boolean;
        label?: string;
        confirmText: string;
        disabledHint?: string;
    }>(),
    { processing: false, label: '刪除', disabledHint: '此紀錄無法刪除' },
);

const emit = defineEmits<{ (e: 'confirm'): void }>();

const confirming = ref(false);
const confirmRef = ref<HTMLButtonElement | null>(null);

watch(confirming, async (value) => {
    if (!value) return;
    await nextTick();
    confirmRef.value?.focus();
});
</script>
