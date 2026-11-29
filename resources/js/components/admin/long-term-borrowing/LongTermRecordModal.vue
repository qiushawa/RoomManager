<template>
    <AdminModal
        :open="record !== null"
        :labelledby="titleId"
        :size="compact ? 'lg' : 'xl'"
        @close="emit('close')"
    >
        <template v-if="record" #header>
            <h2
                :id="titleId"
                class="flex items-center gap-2 text-sm font-semibold text-a-text"
            >
                <span class="admin-num">{{
                    record.classroom?.code ?? '已刪除的教室'
                }}</span>
                <span class="truncate font-normal text-a-text-muted">
                    {{
                        [
                            record.course_name ||
                                LONG_TERM_SCHEDULE_TYPE_LABELS[record.type],
                            record.class_name,
                        ]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </span>
            </h2>
            <p class="admin-num text-xs text-a-text-dim">
                {{ formatDateRange(record.start_date, record.end_date) }}
            </p>
        </template>

        <template v-if="record" #header-aside>
            <RecordKindBadge :kind="record.kind" />
        </template>

        <!-- 版面與短期申請視窗相同：文字資訊（含節次）在上、節次表在下 -->
        <div v-if="record" class="space-y-5">
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <section>
                    <h3 class="mb-2 text-xs font-medium text-a-text-muted">
                        內容
                    </h3>
                    <dl
                        class="grid grid-cols-[72px_1fr] gap-x-3 gap-y-1.5 text-[13px]"
                    >
                        <dt class="text-a-text-dim">類型</dt>
                        <dd>
                            {{ LONG_TERM_SCHEDULE_TYPE_LABELS[record.type] }}
                        </dd>
                        <dt class="text-a-text-dim">課程名稱</dt>
                        <dd>{{ record.course_name || '—' }}</dd>
                        <template v-if="record.class_name">
                            <dt class="text-a-text-dim">開課班級</dt>
                            <dd>{{ record.class_name }}</dd>
                        </template>
                        <dt class="text-a-text-dim">指導老師</dt>
                        <dd>{{ record.teacher_name || '—' }}</dd>
                        <dt class="text-a-text-dim">教室</dt>
                        <dd>
                            <span class="admin-num">{{
                                record.classroom?.code ?? '—'
                            }}</span>
                            <span
                                v-if="record.classroom?.name"
                                class="ml-1.5 text-a-text-muted"
                                >{{ record.classroom.name }}</span
                            >
                        </dd>
                        <dt class="text-a-text-dim">期間</dt>
                        <dd class="admin-num">
                            {{ record.start_date ?? '—' }} –
                            {{ record.end_date ?? '—' }}
                        </dd>
                    </dl>
                </section>

                <section>
                    <h3 class="mb-2 text-xs font-medium text-a-text-muted">
                        紀錄
                    </h3>
                    <dl
                        class="grid grid-cols-[72px_1fr] gap-x-3 gap-y-1.5 text-[13px]"
                    >
                        <dt class="text-a-text-dim">狀態</dt>
                        <dd>
                            {{
                                record.status
                                    ? LONG_TERM_RECORD_STATUS_CONFIG[
                                          record.status
                                      ].label
                                    : '—'
                            }}
                        </dd>
                        <dt class="text-a-text-dim">建立時間</dt>
                        <dd class="admin-num">
                            {{ record.created_at ?? '—' }}
                        </dd>
                        <template v-if="record.updated_at">
                            <dt class="text-a-text-dim">最後修改</dt>
                            <dd class="admin-num">{{ record.updated_at }}</dd>
                        </template>
                    </dl>
                </section>
            </div>

            <section>
                <h3
                    class="mb-2 flex items-baseline gap-3 text-xs font-medium text-a-text-muted"
                >
                    每週佔用節次
                    <span class="admin-num font-normal text-a-text-dim"
                        >{{ record.days.length }} 天 ·
                        {{ record.slot_count }} 節</span
                    >
                </h3>
                <DetailSlotList :items="slotItems" />
            </section>

            <!-- 節次表：天數少時依天數給固定寬度，避免單日時被撐得過寬 -->
            <section
                :style="
                    compact ? { maxWidth: `${scheduleWidth}px` } : undefined
                "
            >
                <h3 class="mb-2 text-xs font-medium text-a-text-muted">
                    節次表
                </h3>
                <RecordScheduleTable
                    :days="record.days"
                    :time-slots="timeSlots"
                />
            </section>
        </div>

        <template v-if="record" #footer>
            <RecordRevokeAction
                :key="record.key"
                :revocable="record.revocable"
                :processing="processing"
                :label="record.kind === 'import' ? '刪除課程' : '撤回'"
                :confirm-text="confirmText"
                disabled-hint="期間已結束的手動新增紀錄無法撤回"
                @confirm="emit('remove', record)"
            >
                <template #secondary>
                    <button
                        v-if="record.editable"
                        type="button"
                        class="admin-btn admin-btn--lg"
                        @click="emit('edit', record)"
                    >
                        修改
                    </button>
                    <span v-else class="text-xs text-a-text-dim"
                        >期間已結束，無法修改</span
                    >
                </template>
            </RecordRevokeAction>
        </template>
    </AdminModal>
</template>

<script setup lang="ts">
import AdminModal from '@/components/admin/ui/AdminModal.vue';
import DetailSlotList, {
    type DetailSlotItem,
} from '@/components/admin/ui/DetailSlotList.vue';
import {
    isCompactDetailLayout,
    scheduleTableWidth,
} from '@/constants/detailModal';
import {
    LONG_TERM_RECORD_STATUS_CONFIG,
    LONG_TERM_SCHEDULE_TYPE_LABELS,
} from '@/constants/longTermRecords';
import type { LongTermRecord, TimeSlotOption } from '@/types';
import { weekdayLabel } from '@/utils';
import { formatDateRange } from '@/utils/bookingFormat';
import { computed, useId } from 'vue';
import RecordKindBadge from './RecordKindBadge.vue';
import RecordRevokeAction from './RecordRevokeAction.vue';
import RecordScheduleTable from './RecordScheduleTable.vue';

const props = withDefaults(
    defineProps<{
        record: LongTermRecord | null;
        timeSlots: TimeSlotOption[];
        processing?: boolean;
    }>(),
    { processing: false },
);

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'edit', record: LongTermRecord): void;
    (e: 'remove', record: LongTermRecord): void;
}>();

const titleId = useId();

/** 欄數＝這筆紀錄佔用的星期數 */
const columns = computed(() => props.record?.days.length ?? 1);
const compact = computed(() => isCompactDetailLayout(columns.value));
const scheduleWidth = computed(() => scheduleTableWidth(columns.value));

/** 文字節次清單：每個星期一行 */
const slotItems = computed<DetailSlotItem[]>(() =>
    (props.record?.days ?? []).map((day) => ({
        key: day.day_of_week,
        label: weekdayLabel(day.day_of_week),
        slots: day.slots,
    })),
);

const confirmText = computed(() => {
    const record = props.record;
    if (!record) return '';
    const room = record.classroom?.code ?? '此教室';
    const days = record.days
        .map((day) => weekdayLabel(day.day_of_week))
        .join('、');
    const what = `${room}「${record.course_name || '長期借用'}」（${days}，共 ${record.slot_count} 節）`;
    return record.kind === 'import'
        ? `將刪除匯入課程 ${what}（期間 ${formatDateRange(record.start_date, record.end_date)}），確定嗎？`
        : `將刪除 ${what} 這筆紀錄，確定要撤回嗎？`;
});
</script>
