<template>
    <Teleport to="body">
        <div :data-admin-theme="theme">
            <Transition
                enter-active-class="transition-opacity duration-150"
                enter-from-class="opacity-0"
                leave-active-class="transition-opacity duration-100"
                leave-to-class="opacity-0"
                @after-enter="firstRef?.[0]?.focus()"
            >
                <!-- 同一格有多筆紀錄時，疊在詳情視窗之上讓管理員選擇 -->
                <div
                    v-if="links.length"
                    class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/30 p-4"
                    @mousedown.self="emit('close')"
                >
                    <div
                        role="dialog"
                        aria-modal="true"
                        :aria-labelledby="titleId"
                        class="w-full max-w-md overflow-hidden rounded-[6px] border border-a-border bg-a-surface text-a-text-body"
                    >
                        <h2
                            :id="titleId"
                            class="border-b border-a-border px-5 py-3 text-[0.9375rem] font-semibold text-a-text"
                        >
                            選擇要開啟的紀錄
                            <span
                                class="admin-num ml-1 text-xs font-normal text-a-text-muted"
                                >{{ links.length }} 筆</span
                            >
                        </h2>
                        <ul class="max-h-80 overflow-y-auto py-1">
                            <li v-for="link in links" :key="linkKey(link)">
                                <button
                                    ref="firstRef"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-5 py-2 text-left text-[0.8125rem] hover:bg-a-surface-hover focus-visible:bg-a-surface-hover focus-visible:outline-none"
                                    @click="emit('choose', link)"
                                >
                                    <span
                                        class="shrink-0 rounded-[3px] border border-a-border px-1.5 text-[0.6875rem] text-a-text-muted"
                                        >{{
                                            link.kind === 'booking'
                                                ? '短期'
                                                : '長期'
                                        }}</span
                                    >
                                    <span class="admin-num min-w-0 truncate">{{
                                        link.label
                                    }}</span>
                                </button>
                            </li>
                        </ul>
                        <footer
                            class="flex justify-end border-t border-a-border bg-a-bg px-5 py-3"
                        >
                            <button
                                type="button"
                                class="admin-btn admin-btn--lg"
                                @click="emit('close')"
                            >
                                取消
                            </button>
                        </footer>
                    </div>
                </div>
            </Transition>
        </div>
    </Teleport>
</template>

<script setup lang="ts">
import { useAdminTheme } from '@/composables/useAdminTheme';
import type { RecordLink } from '@/types';
import { recordLinkKey as linkKey } from '@/utils/recordLinks';
import { useEventListener } from '@vueuse/core';
import { ref, useId } from 'vue';

/**
 * 節次表同一格有多筆紀錄（例如不同日期的短期借用）時的選單。
 * Esc／點背景＝取消，且只關閉這一層。
 */
const props = defineProps<{ links: RecordLink[] }>();

const emit = defineEmits<{
    (e: 'choose', link: RecordLink): void;
    (e: 'close'): void;
}>();

const { theme } = useAdminTheme();
const titleId = useId();
const firstRef = ref<HTMLButtonElement[] | null>(null);

useEventListener(
    window,
    'keydown',
    (event: KeyboardEvent) => {
        if (event.key !== 'Escape' || !props.links.length) return;
        event.stopImmediatePropagation();
        event.preventDefault();
        emit('close');
    },
    { capture: true },
);
</script>
