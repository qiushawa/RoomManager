<template>
    <!-- 修改：沿用手動新增的欄位與版面 -->
    <LongTermRecordEditor
        v-if="editing"
        :key="editing.key"
        :record="editing"
        :classrooms="classrooms"
        :time-slots="timeSlots"
        @saved="handleSaved"
        @cancel="editing = null"
    />

    <div v-else>
        <div class="flex flex-col gap-3">
            <p
                v-if="notice.text"
                class="flex items-center gap-2 rounded-[6px] border px-3 py-2 text-[0.8125rem]"
                :class="TONE_CLASSES[notice.ok ? 'success' : 'danger']"
                role="status"
            >
                <span class="flex-1">{{ notice.text }}</span>
                <button
                    type="button"
                    class="text-xs underline-offset-2 hover:underline"
                    @click="notice.text = ''"
                >
                    關閉
                </button>
            </p>

            <section class="admin-panel overflow-hidden">
                <!-- 控制列：來源頁籤＋期間狀態／館別／關鍵字 -->
                <div
                    class="flex flex-wrap items-center gap-2 border-b border-a-border px-2 py-2"
                >
                    <AdminStatusTabs
                        :tabs="kindTabs"
                        :model-value="filters.kind"
                        @select="
                            (value: string) =>
                                (filters.kind = value as
                                    | LongTermRecordKind
                                    | '')
                        "
                    />

                    <div class="ml-auto flex flex-wrap items-center gap-2">
                        <label class="sr-only" for="lt-record-status"
                            >期間狀態</label
                        >
                        <select
                            id="lt-record-status"
                            v-model="filters.status"
                            class="admin-control pr-7 pl-2"
                        >
                            <option
                                v-for="option in LONG_TERM_RECORD_STATUS_OPTIONS"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>

                        <label class="sr-only" for="lt-record-building"
                            >館別</label
                        >
                        <select
                            id="lt-record-building"
                            v-model="filters.building"
                            class="admin-control pr-7 pl-2"
                        >
                            <option value="">全部館別</option>
                            <option
                                v-for="building in buildingOptions"
                                :key="building.code"
                                :value="building.code"
                            >
                                {{ building.label }}
                            </option>
                        </select>

                        <AdminSearchBar
                            v-model="filters.search"
                            placeholder="搜尋教室、課程、班級、老師"
                            class="w-56"
                        />
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-[0.8125rem]">
                        <thead>
                            <tr class="border-b border-a-border">
                                <th
                                    v-for="(
                                        column, index
                                    ) in LONG_TERM_RECORD_COLUMNS"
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
                            <tr v-if="error">
                                <td
                                    :colspan="LONG_TERM_RECORD_COLUMNS.length"
                                    class="px-3 py-12 text-center"
                                >
                                    <p
                                        class="mb-3"
                                        :class="TONE_TEXT_CLASSES.danger"
                                    >
                                        {{ error }}
                                    </p>
                                    <button
                                        type="button"
                                        class="admin-btn"
                                        @click="load"
                                    >
                                        重新載入
                                    </button>
                                </td>
                            </tr>
                            <tr v-else-if="!loaded">
                                <td
                                    :colspan="LONG_TERM_RECORD_COLUMNS.length"
                                    class="px-3 py-12 text-center text-a-text-dim"
                                >
                                    載入中…
                                </td>
                            </tr>
                            <tr v-else-if="records.length === 0">
                                <td
                                    :colspan="LONG_TERM_RECORD_COLUMNS.length"
                                    class="px-3 py-12 text-center text-a-text-dim"
                                >
                                    <template v-if="hasNarrowingFilters">
                                        <p class="mb-3">
                                            沒有符合篩選條件的紀錄
                                        </p>
                                        <button
                                            type="button"
                                            class="admin-btn"
                                            @click="resetFilters"
                                        >
                                            清除篩選
                                        </button>
                                    </template>
                                    <template v-else>尚無長期借用紀錄</template>
                                </td>
                            </tr>

                            <template
                                v-for="record in records"
                                v-else
                                :key="record.key"
                            >
                                <tr
                                    tabindex="0"
                                    class="group h-11 cursor-pointer transition-colors outline-none focus-visible:bg-a-selected"
                                    :class="[
                                        record.key === selectedKey
                                            ? 'bg-a-selected'
                                            : 'hover:bg-a-surface-hover',
                                        loading ? 'opacity-60' : '',
                                    ]"
                                    @click="selectedKey = record.key"
                                    @keydown.enter.self="
                                        selectedKey = record.key
                                    "
                                >
                                    <!-- 跨日課程：可展開每個星期的節次 -->
                                    <td class="px-3 whitespace-nowrap">
                                        <div class="flex items-center gap-1.5">
                                            <ExpandToggle
                                                v-if="isMultiDay(record)"
                                                :expanded="
                                                    isExpanded(record.key)
                                                "
                                                @toggle="
                                                    toggleExpanded(record.key)
                                                "
                                            />
                                            <RecordKindBadge
                                                :kind="record.kind"
                                            />
                                        </div>
                                    </td>

                                    <td class="px-3 whitespace-nowrap">
                                        <span
                                            class="admin-num font-medium text-a-text-body"
                                            >{{
                                                record.classroom?.code ?? '—'
                                            }}</span
                                        >
                                    </td>

                                    <td class="max-w-[260px] px-3">
                                        <span
                                            class="block truncate text-a-text-body"
                                            :title="record.course_name ?? ''"
                                        >
                                            {{
                                                record.course_name ||
                                                LONG_TERM_SCHEDULE_TYPE_LABELS[
                                                    record.type
                                                ]
                                            }}
                                            <span
                                                v-if="record.class_name"
                                                class="text-a-text-muted"
                                                >· {{ record.class_name }}</span
                                            >
                                            <span
                                                v-if="record.teacher_name"
                                                class="text-a-text-dim"
                                                >·
                                                {{ record.teacher_name }}</span
                                            >
                                        </span>
                                    </td>

                                    <!-- 每週時段：單日直接列出；跨日收合時顯示星期與總節數 -->
                                    <td class="max-w-[280px] px-3">
                                        <span
                                            v-if="isMultiDay(record)"
                                            class="admin-num block truncate text-a-text-muted"
                                            :title="daysSummary(record)"
                                        >
                                            {{ multiDaySummary(record) }}
                                        </span>
                                        <span
                                            v-else-if="record.days.length"
                                            class="block truncate"
                                            :title="daysSummary(record)"
                                        >
                                            <span class="text-a-text-body">{{
                                                weekdayLabel(
                                                    record.days[0].day_of_week,
                                                )
                                            }}</span>
                                            <span
                                                class="admin-num ml-1 text-a-text-muted"
                                                >{{
                                                    formatSlotList(
                                                        record.days[0].slots,
                                                        6,
                                                    ) || '—'
                                                }}</span
                                            >
                                        </span>
                                        <span v-else class="text-a-text-dim"
                                            >—</span
                                        >
                                    </td>

                                    <!-- 期間：紀錄自身的起訖日（上課週），與學期無關 -->
                                    <td class="px-3 whitespace-nowrap">
                                        <span class="admin-num text-a-text-2">{{
                                            formatDateRange(
                                                record.start_date,
                                                record.end_date,
                                            )
                                        }}</span>
                                        <span
                                            v-if="record.status"
                                            class="ml-1.5 inline-flex h-5 items-center rounded-[4px] border px-1.5 text-xs"
                                            :class="
                                                TONE_CLASSES[
                                                    LONG_TERM_RECORD_STATUS_CONFIG[
                                                        record.status
                                                    ].tone
                                                ]
                                            "
                                            >{{
                                                LONG_TERM_RECORD_STATUS_CONFIG[
                                                    record.status
                                                ].label
                                            }}</span
                                        >
                                    </td>

                                    <td
                                        class="admin-num px-3 whitespace-nowrap text-a-text-muted"
                                    >
                                        {{ record.created_at ?? '—' }}
                                    </td>

                                    <td class="px-3 text-right">
                                        <ChevronRight
                                            class="ml-auto h-4 w-4 text-a-text-dim opacity-0 transition-opacity group-hover:opacity-100"
                                            aria-hidden="true"
                                        />
                                    </td>
                                </tr>

                                <!-- 展開：同一筆紀錄的每個星期（點任一列皆開啟同一筆紀錄） -->
                                <template
                                    v-if="
                                        isMultiDay(record) &&
                                        isExpanded(record.key)
                                    "
                                >
                                    <tr
                                        v-for="day in record.days"
                                        :key="`${record.key}-${day.day_of_week}`"
                                        class="h-9 cursor-pointer bg-a-bg text-xs transition-colors hover:bg-a-surface-hover"
                                        @click="selectedKey = record.key"
                                    >
                                        <td></td>
                                        <td class="px-3 text-a-text-dim">
                                            {{ record.classroom?.code ?? '' }}
                                        </td>
                                        <td></td>
                                        <td class="px-3">
                                            <span class="text-a-text-2">{{
                                                weekdayLabel(day.day_of_week)
                                            }}</span>
                                            <span
                                                class="admin-num ml-1.5 text-a-text-2"
                                                >{{
                                                    formatSlotList(
                                                        day.slots,
                                                        Infinity,
                                                    ) || '—'
                                                }}</span
                                            >
                                        </td>
                                        <td
                                            :colspan="
                                                LONG_TERM_RECORD_COLUMNS.length -
                                                4
                                            "
                                        ></td>
                                    </tr>
                                </template>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="loaded && records.length"
                    class="admin-num flex items-center gap-3 border-t border-a-border px-3 py-2 text-xs text-a-text-muted"
                >
                    <span>共 {{ records.length }} 筆</span>
                    <span class="text-a-text-dim"
                        >手動新增 {{ counts.manual }} · 課表匯入
                        {{ counts.import }}</span
                    >
                </div>
            </section>
        </div>

        <LongTermRecordModal
            :record="selected"
            :time-slots="timeSlots"
            :processing="selected !== null && busyKey === selected.key"
            @close="selectedKey = null"
            @open-links="recordLinks.open"
            @edit="startEdit"
            @remove="handleRemove"
        />

        <!-- 節次表同一格有多筆紀錄時選擇要開啟哪一筆 -->
        <RecordLinkPicker
            :links="recordLinks.choices.value"
            @choose="recordLinks.choose"
            @close="recordLinks.close"
        />
    </div>
</template>

<script setup lang="ts">
import { AdminSearchBar, AdminStatusTabs } from '@/components/admin/filters';
import ExpandToggle from '@/components/admin/ui/ExpandToggle.vue';
import RecordLinkPicker from '@/components/admin/ui/RecordLinkPicker.vue';
import { useExpandedRows } from '@/composables/useExpandedRows';
import { useLongTermRecords } from '@/composables/useLongTermRecords';
import { useRecordLinks } from '@/composables/useRecordLinks';
import { TONE_CLASSES, TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import {
    LONG_TERM_RECORD_COLUMNS,
    LONG_TERM_RECORD_KIND_TABS,
    LONG_TERM_RECORD_STATUS_CONFIG,
    LONG_TERM_RECORD_STATUS_OPTIONS,
    LONG_TERM_SCHEDULE_TYPE_LABELS,
} from '@/constants/longTermRecords';
import type {
    BuildingOption,
    ClassroomOption,
    LongTermRecord,
    LongTermRecordKind,
    TimeSlotOption,
} from '@/types';
import { weekdayLabel } from '@/utils';
import {
    formatDateRange,
    formatMultiDaySummary,
    formatSlotList,
} from '@/utils/bookingFormat';
import {
    LONG_TERM_LINK_PARAM,
    clearLinkParam,
    readLinkParam,
} from '@/utils/recordLinks';
import { ChevronRight } from 'lucide-vue-next';
import { computed, onMounted, reactive, ref } from 'vue';
import LongTermRecordEditor from './LongTermRecordEditor.vue';
import LongTermRecordModal from './LongTermRecordModal.vue';
import RecordKindBadge from './RecordKindBadge.vue';

defineProps<{
    buildingOptions: BuildingOption[];
    classrooms: ClassroomOption[];
    timeSlots: TimeSlotOption[];
}>();

const {
    filters,
    records,
    loading,
    loaded,
    error,
    busyKey,
    counts,
    hasNarrowingFilters,
    load,
    remove,
    resetFilters,
} = useLongTermRecords();

// AdminStatusTabs 以字串比對，'全部' 對應空字串
const kindTabs = LONG_TERM_RECORD_KIND_TABS.map((tab) => ({
    label: tab.label,
    value: tab.value,
}));

const selectedKey = ref<string | null>(null);
const selected = computed<LongTermRecord | null>(
    () =>
        records.value.find((record) => record.key === selectedKey.value) ??
        null,
);

const notice = reactive({ text: '', ok: true });

/** 修改中的紀錄（非 null 時以修改面板取代列表） */
const editing = ref<LongTermRecord | null>(null);

const startEdit = (record: LongTermRecord) => {
    selectedKey.value = null;
    editing.value = record;
};

const handleSaved = async (message: string) => {
    const record = editing.value;
    editing.value = null;
    notice.text =
        [record?.classroom?.code, record?.course_name]
            .filter(Boolean)
            .join(' ') + `：${message}`;
    notice.ok = true;
    await load();
};

const handleRemove = async (record: LongTermRecord) => {
    const result = await remove(record);
    if (!result.message) return;
    notice.text = result.message;
    notice.ok = result.ok;
    if (result.ok) selectedKey.value = null;
};

const { isExpanded, toggleExpanded } = useExpandedRows<string>();

const isMultiDay = (record: LongTermRecord) => record.days.length > 1;

const multiDaySummary = (record: LongTermRecord) =>
    formatMultiDaySummary(
        record.days.map((day) => weekdayLabel(day.day_of_week)),
        record.days.reduce((sum, day) => sum + day.slots.length, 0),
    );

const daysSummary = (record: LongTermRecord) =>
    record.days
        .map(
            (day) =>
                `${weekdayLabel(day.day_of_week)} ${formatSlotList(day.slots, Infinity)}`,
        )
        .join('；');

/** 依 course_schedule id 開啟所屬的紀錄；被目前篩選排除時清除篩選後再找 */
const openRecordBySchedule = async (scheduleId: number): Promise<boolean> => {
    const find = () =>
        records.value.find((record) =>
            record.schedule_ids.includes(scheduleId),
        );
    let record = find();
    if (!record && hasNarrowingFilters.value) {
        resetFilters();
        await load();
        record = find();
    }
    editing.value = null;
    if (record) {
        selectedKey.value = record.key;
    } else {
        notice.text = '找不到這筆長期借用紀錄，可能已被刪除。';
        notice.ok = false;
    }
    return true;
};

// 長期借用在本頁開啟；短期申請前往審核工作區
const recordLinks = useRecordLinks((link) =>
    link.kind === 'long_term' ? openRecordBySchedule(link.scheduleId) : false,
);

onMounted(async () => {
    await load();
    const scheduleId = readLinkParam(LONG_TERM_LINK_PARAM);
    if (!scheduleId) return;
    clearLinkParam(LONG_TERM_LINK_PARAM, 'tab');
    await openRecordBySchedule(scheduleId);
});

defineExpose({ reload: load });
</script>
