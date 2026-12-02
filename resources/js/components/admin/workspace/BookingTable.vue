<template>
    <div class="overflow-x-auto">
        <table class="w-full text-[0.8125rem]">
            <thead>
                <tr class="border-b border-a-border">
                    <th v-if="selectable" scope="col" class="h-8 w-9 pl-3">
                        <input
                            type="checkbox"
                            class="h-3.5 w-3.5 align-middle accent-a-accent"
                            :checked="allSelected"
                            aria-label="全選可通過的申請"
                            @change="emit('toggle-select-all')"
                        />
                    </th>
                    <th
                        v-for="(column, index) in BOOKING_TABLE_COLUMNS"
                        :key="index"
                        scope="col"
                        :class="[
                            'h-8 px-3 text-xs font-medium whitespace-nowrap text-a-text-muted',
                            column.align === 'right'
                                ? 'text-right'
                                : 'text-left',
                        ]"
                    >
                        {{ column.label }}
                    </th>
                </tr>
            </thead>

            <tbody class="divide-y divide-a-divider">
                <tr v-if="items.length === 0">
                    <td
                        :colspan="columnCount"
                        class="px-3 py-14 text-center text-a-text-dim"
                    >
                        <slot name="empty">{{ emptyText }}</slot>
                    </td>
                </tr>

                <template v-for="booking in items" :key="booking.id">
                    <!-- 主列：一筆申請 -->
                    <tr
                        tabindex="0"
                        class="group h-11 cursor-pointer transition-colors outline-none focus-visible:bg-a-selected"
                        :class="
                            booking.id === selectedId
                                ? 'bg-a-selected'
                                : 'hover:bg-a-surface-hover'
                        "
                        :aria-selected="booking.id === selectedId"
                        @click="emit('open', booking)"
                        @keydown.enter.self="emit('open', booking)"
                    >
                        <td v-if="selectable" class="w-9 pl-3" @click.stop>
                            <input
                                v-if="
                                    booking.status_enum === 'pending' &&
                                    booking.conflicts.length === 0
                                "
                                type="checkbox"
                                class="h-3.5 w-3.5 align-middle accent-a-accent"
                                :checked="selectedIds.includes(booking.id)"
                                :aria-label="`選取 ${booking.borrower?.name ?? ''} 的申請`"
                                @change="emit('toggle-select', booking.id)"
                            />
                        </td>

                        <!-- 申請日期：單日顯示日期；跨日展開時顯示區間（下方逐日列出），收合時顯示共幾天 -->
                        <td class="px-3 whitespace-nowrap">
                            <div class="flex items-center gap-1.5">
                                <template v-if="isMultiDay(booking)">
                                    <ExpandToggle
                                        :expanded="isExpanded(booking.id)"
                                        @toggle="toggleExpanded(booking.id)"
                                    />
                                    <span
                                        v-if="isExpanded(booking.id)"
                                        class="admin-num text-a-text-body"
                                        >{{ formatDateRange(booking) }}</span
                                    >
                                    <span
                                        v-else
                                        class="admin-num text-a-text-body"
                                        :title="formatDateRange(booking)"
                                        >共
                                        {{ booking.booking_dates.length }}
                                        天</span
                                    >
                                </template>
                                <template v-else>
                                    <span class="admin-num text-a-text-body">{{
                                        booking.date
                                    }}</span>
                                    <span class="text-xs text-a-text-dim">{{
                                        weekdayOf(booking.date)
                                    }}</span>
                                </template>
                            </div>
                        </td>

                        <td class="px-3 whitespace-nowrap">
                            <span
                                class="admin-num font-medium text-a-text-body"
                                >{{ booking.classroom?.code ?? '—' }}</span
                            >
                        </td>

                        <!-- 節次：單日直接列出；跨日收合時顯示星期與總節數，展開後看每日 -->
                        <td class="max-w-[180px] px-3">
                            <span
                                v-if="isMultiDay(booking)"
                                class="admin-num block truncate text-a-text-muted"
                                :title="bookingMultiDaySummary(booking)"
                            >
                                {{ bookingMultiDaySummary(booking) }}
                            </span>
                            <SlotNames
                                v-else
                                :slots="booking.time_slots"
                                :date="booking.date"
                                :conflict-keys="conflictKeysOf(booking)"
                            />
                        </td>

                        <td class="max-w-[120px] px-3">
                            <span
                                class="block truncate font-medium text-a-text"
                                >{{ booking.borrower?.name ?? '—' }}</span
                            >
                        </td>

                        <td
                            class="admin-num px-3 whitespace-nowrap text-a-text-2"
                        >
                            {{ booking.borrower?.identity_code ?? '—' }}
                        </td>

                        <td class="max-w-[220px] px-3">
                            <span
                                class="block truncate text-a-text-2"
                                :title="booking.reason ?? ''"
                                >{{ booking.reason || '—' }}</span
                            >
                        </td>

                        <td class="max-w-[100px] px-3">
                            <span class="block truncate text-a-text-2">{{
                                booking.teacher || '—'
                            }}</span>
                        </td>

                        <!-- 審核結果：待審核直接操作；其他狀態顯示結果 -->
                        <td
                            class="px-3 text-right whitespace-nowrap"
                            @click.stop
                        >
                            <div class="inline-flex items-center gap-1.5">
                                <span
                                    v-if="booking.conflicts.length"
                                    class="inline-flex h-5 items-center gap-1 rounded-[4px] border px-1.5 text-xs font-medium"
                                    :class="TONE_CLASSES.danger"
                                    :title="`${booking.conflicts.length} 個時段衝突`"
                                >
                                    <TriangleAlert
                                        class="h-3 w-3"
                                        aria-hidden="true"
                                    />
                                    <span class="admin-num">{{
                                        booking.conflicts.length
                                    }}</span>
                                    <span class="sr-only">個時段衝突</span>
                                </span>

                                <template
                                    v-if="booking.status_enum === 'pending'"
                                >
                                    <button
                                        type="button"
                                        class="admin-btn opacity-70 group-focus-within:opacity-100 group-hover:opacity-100"
                                        :disabled="processingId !== null"
                                        @click="emit('reject', booking)"
                                    >
                                        不通過
                                    </button>
                                    <button
                                        v-if="booking.conflicts.length === 0"
                                        type="button"
                                        class="admin-btn admin-btn--primary w-14"
                                        :disabled="processingId !== null"
                                        @click="emit('approve', booking)"
                                    >
                                        <LoaderCircle
                                            v-if="processingId === booking.id"
                                            class="h-3.5 w-3.5 animate-spin"
                                            aria-hidden="true"
                                        />
                                        <span v-else>通過</span>
                                    </button>
                                    <!-- 有衝突的申請不允許單鍵通過，需在視窗中確認衝突後再處理 -->
                                    <button
                                        v-else
                                        type="button"
                                        class="admin-btn w-14"
                                        @click="emit('open', booking)"
                                    >
                                        檢視
                                    </button>
                                </template>
                                <BookingStatusBadge
                                    v-else
                                    :status="booking.status_enum"
                                />
                            </div>
                        </td>
                    </tr>

                    <!-- 展開：同一筆申請的逐日明細（點任一列皆開啟同一筆申請） -->
                    <template
                        v-if="isMultiDay(booking) && isExpanded(booking.id)"
                    >
                        <tr
                            v-for="day in booking.booking_dates"
                            :key="`${booking.id}-${day.date}`"
                            class="h-9 cursor-pointer bg-a-bg text-xs transition-colors hover:bg-a-surface-hover"
                            @click="emit('open', booking)"
                        >
                            <td v-if="selectable"></td>
                            <td class="px-3 pl-9 whitespace-nowrap">
                                <span class="admin-num text-a-text-2">{{
                                    day.date
                                }}</span>
                                <span class="ml-1.5 text-a-text-dim">{{
                                    weekdayOf(day.date)
                                }}</span>
                            </td>
                            <td class="px-3 text-a-text-dim">
                                {{ booking.classroom?.code ?? '' }}
                            </td>
                            <td class="px-3">
                                <SlotNames
                                    :slots="day.time_slots"
                                    :date="day.date"
                                    :conflict-keys="conflictKeysOf(booking)"
                                />
                            </td>
                            <td
                                :colspan="columnCount - (selectable ? 4 : 3)"
                            ></td>
                        </tr>
                    </template>
                </template>
            </tbody>
        </table>
    </div>
</template>

<script setup lang="ts">
import ExpandToggle from '@/components/admin/ui/ExpandToggle.vue';
import { useExpandedRows } from '@/composables/useExpandedRows';
import {
    BOOKING_TABLE_COLUMNS,
    TONE_CLASSES,
    TONE_TEXT_CLASSES,
} from '@/constants/bookingWorkspace';
import type { AdminBookingItem } from '@/types';
import {
    bookingMultiDaySummary,
    conflictSlotKeys,
    bookingDateRange as formatDateRange,
    weekdayOf,
} from '@/utils/bookingFormat';
import { toArabicPeriod } from '@/utils/period';
import { LoaderCircle, TriangleAlert } from 'lucide-vue-next';
import { computed, defineComponent, h, type PropType } from 'vue';
import BookingStatusBadge from './BookingStatusBadge.vue';

const props = withDefaults(
    defineProps<{
        items: AdminBookingItem[];
        selectedId: number | null;
        processingId: number | null;
        emptyText: string;
        /** 顯示批次選取欄 */
        selectable?: boolean;
        selectedIds?: number[];
        allSelected?: boolean;
    }>(),
    { selectable: false, selectedIds: () => [], allSelected: false },
);

const emit = defineEmits<{
    (e: 'open', booking: AdminBookingItem): void;
    (e: 'approve', booking: AdminBookingItem): void;
    (e: 'reject', booking: AdminBookingItem): void;
    (e: 'toggle-select', id: number): void;
    (e: 'toggle-select-all'): void;
}>();

const columnCount = computed(
    () => BOOKING_TABLE_COLUMNS.length + (props.selectable ? 1 : 0),
);

const isMultiDay = (booking: AdminBookingItem) =>
    booking.booking_dates.length > 1;

/** 展開狀態只屬於這張表格的畫面狀態 */
const { isExpanded, toggleExpanded } = useExpandedRows<number>();

const conflictKeyCache = computed(
    () =>
        new Map(
            props.items.map((booking) => [
                booking.id,
                conflictSlotKeys(booking.conflicts),
            ]),
        ),
);
const conflictKeysOf = (booking: AdminBookingItem) =>
    conflictKeyCache.value.get(booking.id) ?? new Set<string>();

/** 節次清單（阿拉伯數字顯示，例如 1、2、午休）：衝突的節次以警示色標示 */
const SlotNames = defineComponent({
    props: {
        slots: { type: Array as PropType<string[]>, required: true },
        date: { type: String, required: true },
        conflictKeys: { type: Object as PropType<Set<string>>, required: true },
    },
    setup(p) {
        return () =>
            h(
                'span',
                {
                    class: 'admin-num block truncate text-a-text-2',
                    title: p.slots.map(toArabicPeriod).join('、'),
                },
                p.slots.length
                    ? p.slots.flatMap((slot, index) => [
                          index > 0
                              ? h('span', { class: 'text-a-text-dim' }, '、')
                              : null,
                          h(
                              'span',
                              // 衝突比對使用原始節次名稱
                              {
                                  class: p.conflictKeys.has(`${p.date}|${slot}`)
                                      ? `font-medium ${TONE_TEXT_CLASSES.danger}`
                                      : '',
                              },
                              toArabicPeriod(slot),
                          ),
                      ])
                    : '—',
            );
    },
});
</script>
