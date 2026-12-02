<template>
    <AdminModal
        :open="booking !== null"
        :labelledby="titleId"
        size="xl"
        :close-on-esc="false"
        :autofocus="initialMode !== 'reject'"
        @close="emit('close')"
    >
        <template v-if="booking" #header>
            <h2
                :id="titleId"
                class="flex items-center gap-2 text-sm font-semibold text-a-text"
            >
                <span class="admin-num">{{
                    booking.classroom?.code ?? '—'
                }}</span>
                <span class="truncate font-normal text-a-text-muted">
                    {{
                        [booking.classroom?.building, booking.classroom?.name]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </span>
            </h2>
            <p class="admin-num text-xs text-a-text-dim">
                #{{ booking.id }} · 申請於 {{ booking.created_at }}
            </p>
        </template>

        <template v-if="booking" #header-aside>
            <BookingStatusBadge :status="booking.status_enum" />
        </template>

        <!-- 版面：衝突 → 文字資訊（含節次）→ 節次表 -->
        <div v-if="booking" class="space-y-5">
            <BookingConflictList
                v-if="booking.conflicts.length"
                :conflicts="booking.conflicts"
            />

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <section>
                    <h3 class="mb-2 text-xs font-medium text-a-text-muted">
                        申請人
                    </h3>
                    <dl
                        class="grid grid-cols-[72px_1fr] gap-x-3 gap-y-1.5 text-[0.8125rem]"
                    >
                        <template
                            v-for="field in borrowerFields"
                            :key="field.label"
                        >
                            <dt class="text-a-text-dim">{{ field.label }}</dt>
                            <dd
                                class="min-w-0 truncate"
                                :class="field.mono ? 'admin-num' : ''"
                            >
                                {{ field.value || '—' }}
                            </dd>
                        </template>
                    </dl>
                </section>

                <div class="space-y-5">
                    <section>
                        <h3 class="mb-2 text-xs font-medium text-a-text-muted">
                            申請事由
                        </h3>
                        <p
                            class="text-[0.8125rem] leading-relaxed whitespace-pre-wrap text-a-text-body"
                        >
                            {{ booking.reason || '未填寫' }}
                        </p>
                        <p
                            v-if="booking.teacher"
                            class="mt-2 text-[0.8125rem] text-a-text-muted"
                        >
                            指導老師：<span class="text-a-text-body">{{
                                booking.teacher
                            }}</span>
                        </p>
                    </section>

                    <section
                        v-if="booking.reviewed_at || booking.rejection_reason"
                    >
                        <h3 class="mb-2 text-xs font-medium text-a-text-muted">
                            審核紀錄
                        </h3>
                        <dl
                            class="grid grid-cols-[72px_1fr] gap-x-3 gap-y-1.5 text-[0.8125rem]"
                        >
                            <template v-if="booking.reviewed_at">
                                <dt class="text-a-text-dim">審核時間</dt>
                                <dd class="admin-num">
                                    {{ booking.reviewed_at }}
                                </dd>
                            </template>
                            <template v-if="booking.rejection_reason">
                                <dt class="text-a-text-dim">不通過原因</dt>
                                <dd class="whitespace-pre-wrap">
                                    {{ booking.rejection_reason }}
                                </dd>
                            </template>
                        </dl>
                    </section>
                </div>
            </div>

            <section>
                <h3
                    class="mb-2 flex items-baseline gap-3 text-xs font-medium text-a-text-muted"
                >
                    借用節次
                    <span class="admin-num font-normal text-a-text-dim">
                        {{ dateCount }} 天 · {{ countBookingSlots(booking) }} 節
                    </span>
                </h3>
                <DetailSlotList :items="slotItems" />
            </section>

            <!-- 節次表：申請日期所在的整週（週一至週日），含該教室的其他佔用 -->
            <section>
                <h3 class="mb-2 text-xs font-medium text-a-text-muted">
                    節次表
                </h3>
                <BookingScheduleTable
                    :booking="booking"
                    :periods="periods"
                    @open-links="emit('open-links', $event)"
                />
            </section>
        </div>

        <!-- 底部：審核操作 -->
        <template v-if="booking && action" #footer>
            <BookingRejectForm
                v-if="mode === 'reject'"
                :key="booking.id"
                :processing="processing"
                :submit-label="action.rejectLabel ?? '確認不通過'"
                @submit="
                    (reason: string) => emit('reject', booking!.id, reason)
                "
                @cancel="mode = 'review'"
            />

            <div v-else class="flex items-center gap-2">
                <p
                    class="mr-auto text-xs"
                    :class="
                        booking.conflicts.length && action.approve
                            ? TONE_TEXT_CLASSES.danger
                            : 'text-a-text-dim'
                    "
                >
                    {{
                        booking.conflicts.length && action.approve
                            ? '通過前請確認上方衝突'
                            : action.hint
                    }}
                </p>
                <button
                    v-if="action.rejectLabel"
                    type="button"
                    class="admin-btn admin-btn--lg"
                    :disabled="processing"
                    @click="mode = 'reject'"
                >
                    {{ action.rejectLabel }}
                </button>
                <button
                    v-if="action.approve"
                    type="button"
                    class="admin-btn admin-btn--lg admin-btn--primary"
                    :disabled="processing"
                    @click="emit('approve', booking.id)"
                >
                    <LoaderCircle
                        v-if="processing"
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    {{
                        booking.conflicts.length
                            ? `仍要${action.approve}`
                            : action.approve
                    }}
                </button>
            </div>
        </template>
    </AdminModal>
</template>

<script setup lang="ts">
import AdminModal from '@/components/admin/ui/AdminModal.vue';
import DetailSlotList from '@/components/ui/DetailSlotList.vue';
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import type {
    AdminBookingItem,
    BookingStatusEnum,
    DetailSlotItem,
    Period,
    RecordLink,
} from '@/types';
import { countBookingSlots, weekdayOf } from '@/utils/bookingFormat';
import { useEventListener } from '@vueuse/core';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, ref, useId, watch } from 'vue';
import BookingConflictList from './BookingConflictList.vue';
import BookingRejectForm from './BookingRejectForm.vue';
import BookingScheduleTable from './BookingScheduleTable.vue';
import BookingStatusBadge from './BookingStatusBadge.vue';

type ModalMode = 'review' | 'reject';

const props = withDefaults(
    defineProps<{
        booking: AdminBookingItem | null;
        periods: Period[];
        processing?: boolean;
        /** 開啟時直接進入不通過模式（由列表「不通過」按鈕觸發） */
        initialMode?: ModalMode;
    }>(),
    { processing: false, initialMode: 'review' },
);

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'approve', id: number): void;
    (e: 'reject', id: number, reason: string): void;
    (e: 'open-links', links: RecordLink[]): void;
}>();

/** 各狀態在底部可執行的動作 */
const ACTIONS: Record<
    BookingStatusEnum,
    { approve?: string; rejectLabel?: string; hint: string } | null
> = {
    pending: {
        approve: '通過',
        rejectLabel: '不通過',
        hint: '審核結果將以 Email 通知申請人',
    },
    approved: { rejectLabel: '取消通過並改為不通過', hint: '變更後將通知申請人' },
    rejected: { approve: '改為通過', hint: '變更後將通知申請人' },
    cancelled: null,
};

const titleId = useId();
const mode = ref<ModalMode>('review');

const action = computed(() =>
    props.booking ? ACTIONS[props.booking.status_enum] : null,
);

const dateCount = computed(() =>
    Math.max(1, props.booking?.booking_dates.length ?? 0),
);

/** 文字節次清單：每天一行，衝突的節次以警示色標示 */
const slotItems = computed<DetailSlotItem[]>(() => {
    const booking = props.booking;
    if (!booking) return [];
    const days = booking.booking_dates.length
        ? booking.booking_dates
        : [{ date: booking.date, time_slots: booking.time_slots }];
    return days.map((day) => ({
        key: day.date,
        label: day.date,
        sublabel: `(${weekdayOf(day.date).replace(/^週/, '')})`,
        slots: day.time_slots,
        conflicts: new Set(
            booking.conflicts
                .filter((conflict) => conflict.date === day.date)
                .map((conflict) => conflict.slot),
        ),
    }));
});

const borrowerFields = computed(() => {
    const borrower = props.booking?.borrower;
    return [
        { label: '姓名', value: borrower?.name },
        { label: '學號／職號', value: borrower?.identity_code, mono: true },
        { label: '系所', value: borrower?.department },
        { label: 'Email', value: borrower?.email },
        { label: '電話', value: borrower?.phone, mono: true },
    ];
});

// Esc：不通過模式下先退回審核模式，避免誤關遺失輸入
useEventListener(document, 'keydown', (event: KeyboardEvent) => {
    if (event.key !== 'Escape' || !props.booking) return;
    if (mode.value === 'reject') {
        mode.value = 'review';
    } else {
        emit('close');
    }
});

// 開啟另一筆申請時重設模式
watch(
    () => [props.booking?.id, props.initialMode] as const,
    ([id, initialMode]) => {
        if (id) mode.value = initialMode;
    },
    { immediate: true },
);
</script>
