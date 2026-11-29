<template>
    <Teleport to="body">
        <div :data-admin-theme="theme">
            <Transition
                enter-active-class="transition-opacity duration-150"
                enter-from-class="opacity-0"
                leave-active-class="transition-opacity duration-100"
                leave-to-class="opacity-0"
                @after-enter="focusPanel"
            >
                <div
                    v-if="open"
                    class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/30 p-4 sm:items-center sm:p-6"
                    @mousedown.self="emit('close')"
                >
                    <div
                        ref="panelRef"
                        role="dialog"
                        aria-modal="true"
                        :aria-labelledby="labelledby"
                        tabindex="-1"
                        class="flex max-h-[calc(100vh-2rem)] w-full flex-col overflow-hidden rounded-[6px] border border-a-border bg-a-surface text-a-text-body outline-none sm:max-h-[calc(100vh-3rem)]"
                        :class="widthClass"
                    >
                        <header
                            class="flex min-h-14 shrink-0 items-center gap-3 border-b border-a-border px-5 py-2.5"
                        >
                            <div class="min-w-0 flex-1">
                                <slot name="header" />
                            </div>
                            <slot name="header-aside" />
                            <button
                                type="button"
                                class="inline-flex h-7 w-7 items-center justify-center rounded-[4px] text-a-text-muted hover:bg-a-surface-hover hover:text-a-text"
                                @click="emit('close')"
                            >
                                <X class="h-4 w-4" aria-hidden="true" />
                                <span class="sr-only">關閉</span>
                            </button>
                        </header>

                        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                            <slot />
                        </div>

                        <footer
                            v-if="$slots.footer"
                            class="shrink-0 border-t border-a-border bg-a-bg px-5 py-3"
                        >
                            <slot name="footer" />
                        </footer>
                    </div>
                </div>
            </Transition>
        </div>
    </Teleport>
</template>

<script setup lang="ts">
import { useAdminTheme } from '@/composables/useAdminTheme';
import { useEventListener } from '@vueuse/core';
import { X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

/**
 * 後台彈出視窗外殼：標題列、可捲動內容、固定底部操作列；點背景或 Esc 關閉。
 * 需要自訂 Esc 行為（例如先退出編輯狀態）時設 closeOnEsc=false 並自行處理。
 */
const props = withDefaults(
    defineProps<{
        open: boolean;
        labelledby?: string;
        size?: 'md' | 'lg' | 'xl';
        closeOnEsc?: boolean;
        /** 開啟後將焦點移入視窗；內容自行聚焦（例如輸入框）時設為 false */
        autofocus?: boolean;
    }>(),
    { labelledby: undefined, size: 'lg', closeOnEsc: true, autofocus: true },
);

const emit = defineEmits<{ (e: 'close'): void }>();

const { theme } = useAdminTheme();
const panelRef = ref<HTMLElement | null>(null);

const widthClass = computed(
    () => ({ md: 'max-w-xl', lg: 'max-w-3xl', xl: 'max-w-5xl' })[props.size],
);

const focusPanel = () => {
    if (props.autofocus) panelRef.value?.focus();
};

// 開啟時鎖住背景捲動，關閉後還原，保留列表原本的瀏覽位置
watch(
    () => props.open,
    (open) => {
        if (typeof document === 'undefined') return;
        document.body.style.overflow = open ? 'hidden' : '';
    },
);

onBeforeUnmount(() => {
    if (typeof document !== 'undefined') document.body.style.overflow = '';
});

useEventListener(document, 'keydown', (event: KeyboardEvent) => {
    if (props.open && props.closeOnEsc && event.key === 'Escape') emit('close');
});
</script>
