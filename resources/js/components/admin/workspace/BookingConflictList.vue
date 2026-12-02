<template>
    <div class="rounded-[6px] border" :class="TONE_CLASSES.danger" role="alert">
        <p
            class="flex items-center gap-1.5 border-b border-inherit px-3 py-2 text-[0.8125rem] font-medium"
        >
            <TriangleAlert class="h-3.5 w-3.5" aria-hidden="true" />
            <span class="admin-num">{{ conflicts.length }}</span>
            個時段與現有安排衝突
        </p>
        <ul class="divide-y divide-a-tone-danger-border text-[0.8125rem]">
            <li v-for="group in groups" :key="group.date" class="px-3 py-2">
                <p class="admin-num mb-1 text-xs opacity-80">
                    {{ group.date }} {{ weekdayOf(group.date) }}
                </p>
                <ul class="space-y-0.5">
                    <li
                        v-for="(conflict, index) in group.items"
                        :key="index"
                        class="flex gap-2"
                    >
                        <span class="admin-num w-10 shrink-0 font-medium">{{
                            toArabicPeriod(conflict.slot)
                        }}</span>
                        <span class="shrink-0 opacity-80">{{
                            CONFLICT_TYPE_CONFIG[conflict.type].label
                        }}</span>
                        <span
                            class="min-w-0 truncate text-a-text-body"
                            :title="conflict.title"
                        >
                            {{ conflict.title
                            }}<template v-if="conflict.detail"
                                >（{{ conflict.detail }}）</template
                            >
                        </span>
                    </li>
                </ul>
            </li>
        </ul>
    </div>
</template>

<script setup lang="ts">
import {
    CONFLICT_TYPE_CONFIG,
    TONE_CLASSES,
} from '@/constants/bookingWorkspace';
import type { BookingConflict } from '@/types';
import { groupConflictsByDate, weekdayOf } from '@/utils/bookingFormat';
import { toArabicPeriod } from '@/utils/period';
import { TriangleAlert } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ conflicts: BookingConflict[] }>();

const groups = computed(() => groupConflictsByDate(props.conflicts));
</script>
