<template>
    <PanelBase width="narrow" visibility="lg" background="gradient">
        <!-- 選取摘要區 (default slot) -->
        <h4 class="mb-3 flex items-center gap-2 border-b border-gray-200 pb-2 text-sm font-bold text-gray-700">
            已選取時段
        </h4>

        <p class="mb-3 text-xs text-gray-500">目前教室：{{ roomLabel }}</p>

        <div v-if="selectedSlots.length === 0" class="py-8 text-center">
            <p class="text-sm text-gray-400">尚未選取任何時段</p>
            <p class="mt-1 text-xs text-gray-300">點擊左側表格選取</p>
        </div>

        <!-- 一天一組：日期標題＋當天的節次 -->
        <div v-else class="space-y-2">
            <div
                v-for="day in days"
                :key="day.date"
                class="animate-fade-in rounded-lg border border-blue-100 bg-blue-50/50 px-3 py-2 text-sm"
            >
                <div class="flex items-center gap-2">
                    <span class="font-semibold text-gray-700">{{ day.dateText }}</span>
                    <span class="text-xs text-gray-500">({{ day.weekday }})</span>
                    <span class="ml-auto text-xs text-blue-600">{{ day.periods.length }} 節</span>
                </div>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <span
                        v-for="period in day.periods"
                        :key="period.key"
                        class="rounded-md border border-blue-200 bg-white px-2 py-0.5 text-xs font-medium text-blue-700"
                    >
                        {{ period.text }}
                    </span>
                </div>
            </div>
        </div>

        <!-- 不符合借用規則（提前天數、天數或節數上限）時提示，不能繼續 -->
        <ul
            v-if="violations.length"
            class="mt-3 space-y-1 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700"
            role="status"
        >
            <li v-for="message in violations" :key="message">{{ message }}</li>
        </ul>

        <!-- Footer -->
        <template #footer>
            <div v-if="selectedSlots.length === 0" class="flex h-full items-center justify-center">
                <p class="text-sm text-gray-400">選取時段後可進行下一步</p>
            </div>

            <div v-else class="flex h-full flex-col justify-center gap-2">
                <div class="flex items-center justify-between text-sm">
                    <span class="text-gray-500">已選取</span>
                    <span class="font-bold text-blue-600">{{ selectedSlots.length }} 節課</span>
                </div>
                <button
                    :disabled="violations.length > 0"
                    @click="$emit('next-step')"
                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-blue-500 px-4 py-2 text-sm font-semibold text-white shadow-md transition-all hover:bg-blue-600 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50 disabled:shadow-none"
                >
                    填寫申請表單
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </button>
            </div>
        </template>
    </PanelBase>
</template>

<script setup lang="ts">
/**
 * SelectionSummaryPanel - 選取摘要面板
 *
 * 右側邊欄元件，顯示使用者已選取的時段清單與摘要資訊。
 * 提供「下一步」按鈕以進入表單填寫階段。
 *
 * @emits next-step - 當使用者點擊「填寫申請表單」時觸發
 */
import { PanelBase } from '@/layouts';
import type { Period, Room, SelectedSlot } from '@/types';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        /** 目前選中的教室資料（總覽初始可為空） */
        room: Room | null;
        /** 已選取的時段清單 */
        selectedSlots: SelectedSlot[];
        /** 不符合的借用規則（有值時不能繼續） */
        violations?: string[];
        /** 節次表（同一天的節次依此排序） */
        periods?: Period[];
    }>(),
    { violations: () => [], periods: () => [] },
);

/** slot.label 例：「12/08 (一) 第3節」、「12/08 (一) 午休」 */
const LABEL_PATTERN = /^(\S+)\s*\((.+?)\)\s*(.+)$/;

/** 已選時段依日期分組（日期排序；同一天依節次表的順序，沒有節次表時依時段 id） */
const days = computed(() => {
    const byDate = new Map<string, SelectedSlot[]>();
    for (const slot of props.selectedSlots) {
        byDate.set(slot.date, [...(byDate.get(slot.date) ?? []), slot]);
    }
    return [...byDate.entries()]
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([date, slots]) => {
            const order = new Map(props.periods.map((period, i) => [period.code, i]));
            const rank = (slot: SelectedSlot) => order.get(slot.period) ?? Number(slot.id);
            const sorted = [...slots].sort((a, b) => rank(a) - rank(b));
            const first = LABEL_PATTERN.exec(sorted[0].label);
            return {
                date,
                dateText: first?.[1] ?? date,
                weekday: first?.[2] ?? '',
                periods: sorted.map((slot) => ({
                    key: slot.period,
                    text: LABEL_PATTERN.exec(slot.label)?.[3] ?? slot.period,
                })),
            };
        });
});

const roomLabel = computed(() => props.room?.name ?? props.room?.code ?? '未選擇教室');

defineEmits<{
    (e: 'next-step'): void;
}>();
</script>
