<template>
    <Teleport to="body">
        <div :data-admin-theme="theme">
            <Transition
                enter-active-class="transition-opacity duration-150"
                enter-from-class="opacity-0"
                leave-active-class="transition-opacity duration-100"
                leave-to-class="opacity-0"
                @after-enter="confirmRef?.focus()"
            >
                <!-- 疊在其他視窗之上的確認層 -->
                <div
                    v-if="request"
                    class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/30 p-4"
                    @mousedown.self="settle(false)"
                >
                    <div
                        role="alertdialog"
                        aria-modal="true"
                        :aria-labelledby="titleId"
                        :aria-describedby="bodyId"
                        class="w-full max-w-md overflow-hidden rounded-[6px] border border-a-border bg-a-surface text-a-text-body"
                    >
                        <div class="px-5 pt-4 pb-3">
                            <h2
                                :id="titleId"
                                class="text-[0.9375rem] font-semibold text-a-text"
                            >
                                {{ request.title }}
                            </h2>
                            <div
                                :id="bodyId"
                                class="mt-2 space-y-2 text-[0.8125rem] text-a-text-2"
                            >
                                <dl
                                    v-if="request.details?.length"
                                    class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1"
                                >
                                    <template
                                        v-for="item in request.details"
                                        :key="item.label"
                                    >
                                        <dt class="text-a-text-muted">
                                            {{ item.label }}
                                        </dt>
                                        <dd
                                            class="admin-num min-w-0 break-words text-a-text-body"
                                        >
                                            {{ item.value }}
                                        </dd>
                                    </template>
                                </dl>
                                <p
                                    v-if="request.warning"
                                    class="rounded-[4px] border px-2.5 py-1.5"
                                    :class="TONE_CLASSES.danger"
                                >
                                    {{ request.warning }}
                                </p>
                                <p
                                    v-if="request.message"
                                    class="text-a-text-muted"
                                >
                                    {{ request.message }}
                                </p>
                            </div>
                        </div>
                        <footer
                            class="flex justify-end gap-2 border-t border-a-border bg-a-bg px-5 py-3"
                        >
                            <button
                                type="button"
                                class="admin-btn admin-btn--lg"
                                @click="settle(false)"
                            >
                                取消
                            </button>
                            <button
                                ref="confirmRef"
                                type="button"
                                class="admin-btn admin-btn--lg"
                                :class="
                                    request.tone === 'danger'
                                        ? 'admin-btn--danger'
                                        : 'admin-btn--primary'
                                "
                                @click="settle(true)"
                            >
                                {{ request.confirmLabel }}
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
import type { ConfirmRequest } from '@/composables/useConfirm';
import { TONE_CLASSES } from '@/constants/bookingWorkspace';
import { useEventListener } from '@vueuse/core';
import { ref, useId } from 'vue';

/**
 * 二次確認視窗：由 useConfirm 控制開關，結果以 Promise 回傳。
 * Esc／點背景＝取消；開啟時焦點在確認鈕上，Enter 即確認。
 */
const props = defineProps<{ request: ConfirmRequest | null }>();

const emit = defineEmits<{ (e: 'settle', confirmed: boolean): void }>();

const { theme } = useAdminTheme();
const titleId = useId();
const bodyId = useId();
const confirmRef = ref<HTMLButtonElement | null>(null);

const settle = (confirmed: boolean) => emit('settle', confirmed);

// 以 capture 階段攔截 Esc，避免同時關掉下層的審核視窗
useEventListener(
    window,
    'keydown',
    (event: KeyboardEvent) => {
        if (event.key !== 'Escape' || !props.request) return;
        event.stopImmediatePropagation();
        event.preventDefault();
        settle(false);
    },
    { capture: true },
);
</script>
