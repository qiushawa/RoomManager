<template>
    <!-- 詳情視窗的文字節次清單：每天一行「2026-11-30 (一)　1、2、午休」 -->
    <ul
        class="grid grid-cols-1 gap-x-6 gap-y-1 text-[13px] sm:grid-cols-[repeat(auto-fill,minmax(240px,1fr))]"
    >
        <li
            v-for="item in items"
            :key="item.key"
            class="flex min-w-0 items-baseline gap-3"
        >
            <span class="admin-num shrink-0 text-a-text-2">
                {{ item.label }}
                <span v-if="item.sublabel" class="ml-1 text-a-text-2">{{
                    item.sublabel
                }}</span>
            </span>
            <span class="admin-num min-w-0 text-a-text-body">
                <template v-if="item.slots.length">
                    <template v-for="(slot, index) in item.slots" :key="slot">
                        <span v-if="index > 0" class="text-a-text-dim">、</span>
                        <span
                            :class="
                                item.conflicts?.has(slot)
                                    ? `font-medium ${TONE_TEXT_CLASSES.danger}`
                                    : ''
                            "
                            >{{ toArabicPeriod(slot) }}</span
                        >
                    </template>
                </template>
                <span v-else class="text-a-text-dim">—</span>
            </span>
        </li>
    </ul>
</template>

<script setup lang="ts">
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import { toArabicPeriod } from '@/utils/period';

export interface DetailSlotItem {
    key: string | number;
    label: string;
    sublabel?: string;
    /** 原始節次名稱（顯示時轉成阿拉伯數字） */
    slots: string[];
    /** 衝突的節次名稱，以警示色標示 */
    conflicts?: Set<string>;
}

defineProps<{ items: DetailSlotItem[] }>();
</script>
