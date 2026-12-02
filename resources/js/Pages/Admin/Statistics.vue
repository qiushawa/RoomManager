<template>
    <Head title="數據統計 | Admin" />
    <AdminLayout title="數據統計">
        <div class="admin-page-container">
            <!-- 篩選列：學期 -->
            <div class="flex flex-wrap items-center gap-3">
                <label
                    for="stats-semester"
                    class="text-[0.8125rem] text-a-text-muted"
                    >學期</label
                >
                <select
                    id="stats-semester"
                    class="admin-control pr-7 pl-2"
                    :value="stats.semester?.id ?? ''"
                    :disabled="stats.semesters.length === 0"
                    @change="changeSemester"
                >
                    <option v-if="stats.semesters.length === 0" value="">
                        尚未設定學期
                    </option>
                    <option
                        v-for="semester in stats.semesters"
                        :key="semester.id"
                        :value="semester.id"
                    >
                        {{ semester.label }}
                    </option>
                </select>
                <span
                    v-if="stats.semester"
                    class="admin-num text-xs text-a-text-dim"
                >
                    {{ stats.semester.start_date }} –
                    {{ stats.semester.end_date }}
                </span>
            </div>

            <p
                v-if="!stats.semester"
                class="rounded-[6px] border px-3 py-2 text-[0.8125rem]"
                :class="TONE_CLASSES.warning"
            >
                尚未建立學期資料，請先至「系統設定」新增學期。
            </p>

            <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                <StatCard title="各教室借用次數" hint="待審核＋已通過">
                    <StatBarChart
                        :labels="roomLabels"
                        :values="stats.rooms.map((room) => room.borrow_count)"
                        series="borrow"
                        description="本學期各教室借用次數長條圖"
                    />
                </StatCard>

                <StatCard title="各教室問題發生次數">
                    <StatBarChart
                        :labels="roomLabels"
                        :values="stats.rooms.map((room) => room.problem_count)"
                        series="problem"
                        description="本學期各教室問題發生次數長條圖"
                    />
                    <template v-if="stats.unassigned_problem_count" #footnote>
                        另有
                        <span class="admin-num">{{
                            stats.unassigned_problem_count
                        }}</span>
                        筆黑名單未指定教室，未列入此圖。
                    </template>
                </StatCard>

                <StatCard title="各問題發生次數">
                    <StatBarChart
                        :labels="stats.reasons.map((reason) => reason.reason)"
                        :values="stats.reasons.map((reason) => reason.count)"
                        series="problem"
                        horizontal
                        description="本學期各問題發生次數長條圖"
                    />
                </StatCard>

                <StatCard title="各教室完善率" hint="1 − 問題次數 ÷ 借用次數">
                    <StatBarChart
                        :labels="roomLabels"
                        :values="stats.rooms.map((room) => room.perfect_rate)"
                        series="borrow"
                        unit="%"
                        :max="100"
                        :tooltip-detail="perfectRateDetail"
                        empty-text="本學期尚無借用紀錄"
                        description="本學期各教室完善率長條圖"
                    />
                </StatCard>

                <StatCard title="單一教室各問題發生次數">
                    <template #actions>
                        <button
                            type="button"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-[4px] text-a-text-muted hover:bg-a-surface-hover hover:text-a-text disabled:opacity-40"
                            :disabled="roomIndex <= 0"
                            @click="roomIndex--"
                        >
                            <ChevronLeft class="h-4 w-4" aria-hidden="true" />
                            <span class="sr-only">上一間教室</span>
                        </button>
                        <select
                            v-model.number="roomIndex"
                            class="admin-control admin-num h-7 pr-7 pl-2 text-xs"
                            aria-label="選擇教室"
                        >
                            <option
                                v-for="(room, index) in stats.rooms"
                                :key="room.id"
                                :value="index"
                            >
                                {{ room.code }}
                            </option>
                        </select>
                        <button
                            type="button"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-[4px] text-a-text-muted hover:bg-a-surface-hover hover:text-a-text disabled:opacity-40"
                            :disabled="roomIndex >= stats.rooms.length - 1"
                            @click="roomIndex++"
                        >
                            <ChevronRight class="h-4 w-4" aria-hidden="true" />
                            <span class="sr-only">下一間教室</span>
                        </button>
                    </template>
                    <StatBarChart
                        :labels="stats.reasons.map((reason) => reason.reason)"
                        :values="currentRoom?.problems_by_reason ?? []"
                        series="problem"
                        horizontal
                        :empty-text="
                            currentRoom
                                ? `${currentRoom.code} 本學期無問題紀錄`
                                : '尚無教室資料'
                        "
                        :description="`${currentRoom?.code ?? ''} 各問題發生次數長條圖`"
                    />
                </StatCard>

                <StatCard title="各時段借用熱度">
                    <StatBarChart
                        :labels="stats.slots.map((slot) => slot.name)"
                        :values="stats.slots.map((slot) => slot.count)"
                        series="borrow"
                        unit="節"
                        description="本學期各時段借用節數長條圖"
                    />
                </StatCard>
            </div>

            <!-- 資料表：圖表的完整數值，也取代舊版「各教室借用次數紀錄」表 -->
            <section class="admin-panel overflow-hidden">
                <header
                    class="flex h-11 items-center border-b border-a-border px-4"
                >
                    <h2 class="text-[0.8125rem] font-medium text-a-text">
                        各教室統計資料
                    </h2>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full text-[0.8125rem]">
                        <thead>
                            <tr
                                class="border-b border-a-border text-xs text-a-text-muted"
                            >
                                <th
                                    scope="col"
                                    class="h-8 px-4 text-left font-medium"
                                >
                                    教室代碼
                                </th>
                                <th
                                    scope="col"
                                    class="h-8 px-4 text-left font-medium"
                                >
                                    教室名稱
                                </th>
                                <th
                                    scope="col"
                                    class="h-8 px-4 text-left font-medium"
                                >
                                    啟用狀況
                                </th>
                                <th
                                    scope="col"
                                    class="h-8 px-4 text-right font-medium"
                                >
                                    借用次數
                                </th>
                                <th
                                    scope="col"
                                    class="h-8 px-4 text-right font-medium"
                                >
                                    問題次數
                                </th>
                                <th
                                    scope="col"
                                    class="h-8 px-4 text-right font-medium"
                                >
                                    完善率
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-a-divider">
                            <tr v-if="stats.rooms.length === 0">
                                <td
                                    colspan="6"
                                    class="px-4 py-10 text-center text-a-text-dim"
                                >
                                    尚無教室資料
                                </td>
                            </tr>
                            <tr
                                v-for="room in stats.rooms"
                                :key="room.id"
                                class="h-9"
                            >
                                <td
                                    class="admin-num px-4 font-medium text-a-text-body"
                                >
                                    {{ room.code }}
                                </td>
                                <td class="px-4 text-a-text-2">
                                    {{ room.name || '—' }}
                                </td>
                                <td class="px-4">
                                    <span
                                        class="inline-flex h-5 items-center rounded-[4px] border px-1.5 text-xs"
                                        :class="
                                            room.is_active
                                                ? TONE_CLASSES.success
                                                : TONE_CLASSES.neutral
                                        "
                                    >
                                        {{
                                            room.is_active ? '啟用中' : '未啟用'
                                        }}
                                    </span>
                                </td>
                                <td
                                    class="admin-num px-4 text-right text-a-text-body"
                                >
                                    {{ room.borrow_count }}
                                </td>
                                <td
                                    class="admin-num px-4 text-right text-a-text-body"
                                >
                                    {{ room.problem_count }}
                                </td>
                                <td
                                    class="admin-num px-4 text-right text-a-text-body"
                                >
                                    {{
                                        room.perfect_rate === null
                                            ? '—'
                                            : `${room.perfect_rate.toFixed(1)}%`
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>

<script setup lang="ts">
import { StatBarChart, StatCard } from '@/components/admin/statistics';
import { TONE_CLASSES } from '@/constants/bookingWorkspace';
import { AdminLayout } from '@/layouts';
import type { StatisticsPayload } from '@/types';
import { withBase } from '@/utils';
import { Head, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{ stats: StatisticsPayload }>();

const roomLabels = computed(() => props.stats.rooms.map((room) => room.code));

const roomIndex = ref(0);
const currentRoom = computed(() => props.stats.rooms[roomIndex.value] ?? null);

// 換學期後教室清單可能不同，索引超出範圍時回到第一間
watch(
    () => props.stats.rooms.length,
    (length) => {
        if (roomIndex.value >= length) roomIndex.value = 0;
    },
);

const perfectRateDetail = (index: number) => {
    const room = props.stats.rooms[index];
    if (!room) return null;
    return [`借用 ${room.borrow_count} 次`, `問題 ${room.problem_count} 次`];
};

const changeSemester = (event: Event) => {
    const semester = (event.target as HTMLSelectElement).value;
    router.get(withBase('/admin/statistics'), semester ? { semester } : {}, {
        preserveScroll: true,
        replace: true,
    });
};
</script>
