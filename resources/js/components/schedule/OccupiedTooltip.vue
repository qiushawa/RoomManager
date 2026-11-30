<template>
    <!-- 定位用的錨點：滑鼠移到所在格子時顯示提示 -->
    <span ref="anchor" class="hidden" aria-hidden="true"></span>

    <!--
        提示框移到 body 以 fixed 定位，不會被表格標頭蓋住，
        也不會被可捲動的表格內容（overflow）或外層視窗裁切。
    -->
    <Teleport to="body">
    <div
        v-if="position"
        class="pointer-events-none fixed z-[9999] flex w-44 -translate-x-1/2 flex-col rounded-md bg-gray-800/95 p-2.5 text-white shadow-xl backdrop-blur-sm box-border"
        :class="placeBelow ? '' : '-translate-y-full'"
        :style="{ left: `${position.left}px`, top: `${position.top}px` }"
    >
        <div class="shrink-0 border-b border-gray-600/70 pb-1.5 text-center text-xs font-bold text-gray-100 tracking-wider">
            {{ statusLabel }}
        </div>

        <div class="flex flex-1 flex-col justify-start gap-2 pt-2 text-left overflow-hidden">
            <!-- 後台指定的欄位（例如短期借用：日期、申請人、事由） -->
            <template v-if="itemData?.details?.length">
                <div v-for="detail in itemData.details" :key="detail.label" class="flex flex-col">
                    <span class="text-[10px] font-medium leading-tight text-gray-400">{{ detail.label }}</span>
                    <span class="line-clamp-2 text-xs break-words text-gray-100">{{ detail.value || '-' }}</span>
                </div>
            </template>

            <template v-else-if="isObject">
                <div v-if="displayTitle" class="flex flex-col">
                    <span class="text-[10px] font-medium leading-tight text-gray-400">{{ titleLabel }}</span>
                    <span class="truncate text-xs text-gray-100" :title="displayTitle">
                        {{ displayTitle }}
                    </span>
                </div>

                <div class="flex flex-col">
                    <span class="text-[10px] font-medium leading-tight text-gray-400">{{ instructorLabel }}</span>
                    <span class="truncate text-xs text-gray-100" :title="itemData?.instructor">
                        {{ itemData?.instructor || '-' }}
                    </span>
                </div>

                <div v-if="itemData?.applicant" class="flex flex-col">
                    <span class="text-[10px] font-medium leading-tight text-gray-400">{{ applicantLabel }}</span>
                    <span class="truncate text-xs text-gray-100" :title="itemData?.applicant">
                        {{ itemData.applicant || '-' }}
                    </span>
                </div>
            </template>

            <template v-else>
                <div class="flex py-2 items-center justify-center text-xs text-gray-400 italic">
                    (無詳細資訊)
                </div>
            </template>
        </div>

        <div
            v-if="linkable && itemData?.links?.length"
            class="mt-2 border-t border-gray-600/70 pt-1.5 text-center text-[10px] text-gray-400"
        >
            {{ itemData.links.length > 1 ? `點選選擇紀錄（${itemData.links.length} 筆）` : '點選開啟紀錄' }}
        </div>

        <div
            class="absolute left-1/2 -ml-1.5 border-[6px] border-transparent"
            :class="placeBelow ? 'bottom-full border-b-gray-800/95' : 'top-full border-t-gray-800/95'"
        ></div>
    </div>
    </Teleport>
</template>

<script setup lang="ts">
import { useEventListener } from '@vueuse/core';
import { computed, onMounted, ref } from 'vue';
import { STATUS_LABELS } from '@/constants';
import type { OccupiedStatus, OccupiedItem } from '@/types';

const props = defineProps<{
    item: string | OccupiedItem | null;
    showBelow?: boolean;
    /** 後台：此格可點選開啟紀錄時顯示提示 */
    linkable?: boolean;
}>();

// ── 顯示與定位：以所在格子（錨點的父元素）的位置計算，空間不足時自動上下翻轉 ──
const GAP = 6;
/** 提示框的估計高度，用來判斷上方是否放得下 */
const ESTIMATED_HEIGHT = 170;

const anchor = ref<HTMLElement | null>(null);
const cell = ref<HTMLElement | null>(null);
const position = ref<{ left: number; top: number } | null>(null);
const placeBelow = ref(Boolean(props.showBelow));

const show = () => {
    const rect = cell.value?.getBoundingClientRect();
    if (!rect) return;
    const roomAbove = rect.top >= ESTIMATED_HEIGHT + GAP;
    const roomBelow = window.innerHeight - rect.bottom >= ESTIMATED_HEIGHT + GAP;
    // 預設依 showBelow，放不下時改放另一側
    placeBelow.value = props.showBelow ? roomBelow || !roomAbove : !roomAbove && roomBelow;
    // 水平方向保持在視窗內（提示框寬 176px）
    const half = 88 + 4;
    position.value = {
        left: Math.min(Math.max(rect.left + rect.width / 2, half), window.innerWidth - half),
        top: placeBelow.value ? rect.bottom + GAP : rect.top - GAP,
    };
};

const hide = () => {
    position.value = null;
};

onMounted(() => {
    cell.value = anchor.value?.parentElement ?? null;
});

useEventListener(cell, 'mouseenter', show);
useEventListener(cell, 'mouseleave', hide);
// 捲動或縮放時位置會失準，直接收起
useEventListener(window, 'scroll', hide, { capture: true, passive: true });
useEventListener(window, 'resize', hide, { passive: true });

const isObject = computed(() => typeof props.item === 'object' && props.item !== null);

const itemData = computed(() => {
    return isObject.value ? (props.item as OccupiedItem) : null;
});

const status = computed<OccupiedStatus | null>(() => {
    if (!props.item) return null;
    if (typeof props.item === 'string') return props.item as OccupiedStatus;
    return (props.item as OccupiedItem).status;
});

const statusLabel = computed(() => {
    if (!status.value) return '';
    return STATUS_LABELS[status.value] || '已佔用';
});

const isConflictStatus = computed(() => (
    status.value === 'conflict_short_term_pending'
    || status.value === 'conflict_short_term_approved'
    || status.value === 'conflict_schedule'
));

const isScheduleConflict = computed(() => status.value === 'conflict_schedule');

const titleLabel = computed(() => (isConflictStatus.value ? '衝突類型' : '課程'));
const instructorLabel = computed(() => {
    if (!isConflictStatus.value) return '指導老師';
    return isScheduleConflict.value ? '課程名稱' : '日期';
});
const applicantLabel = computed(() => (isConflictStatus.value ? '對方借用人/指導老師' : '申請人'));

const displayTitle = computed(() => {
    if (!itemData.value) return '-';
    if (isConflictStatus.value) return itemData.value.title || '-';
    // 若是「已借出(approved)」，則隱藏事由 (這會涉及隱私所以不公開顯示)
    if (status.value !== 'course') return '';
    return itemData.value.title || '-';
});
</script>
