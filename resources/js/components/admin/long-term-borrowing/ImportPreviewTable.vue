<template>
    <table v-if="groups.length > 0" class="w-full text-[0.8125rem]">
        <thead class="sticky top-0 bg-a-surface">
            <tr class="border-b border-a-border text-xs text-a-text-muted">
                <th scope="col" class="h-8 px-5 text-left font-medium">教室</th>
                <th scope="col" class="h-8 px-3 text-left font-medium">星期</th>
                <th scope="col" class="h-8 px-3 text-left font-medium">節次</th>
                <th scope="col" class="h-8 px-5 text-left font-medium">課程</th>
                <th scope="col" class="h-8 px-3 text-left font-medium">
                    開課班級
                </th>
            </tr>
        </thead>
        <tbody class="divide-y divide-a-divider">
            <template v-for="group in groups" :key="group.key">
                <!-- 一門課一列；跨日上課時可展開每個星期 -->
                <tr class="h-9">
                    <td class="px-5 whitespace-nowrap">
                        <div class="flex items-center gap-1.5">
                            <ExpandToggle
                                v-if="group.days.length > 1"
                                :expanded="isExpanded(group.key)"
                                @toggle="toggleExpanded(group.key)"
                            />
                            <span
                                class="admin-num font-medium text-a-text-body"
                                >{{
                                    getClassroomLabel(group.classroom_id)
                                }}</span
                            >
                        </div>
                    </td>
                    <td class="px-3 whitespace-nowrap text-a-text-muted">
                        {{
                            group.days
                                .map((day) => weekdayLabel(day.day_of_week))
                                .join('、')
                        }}
                    </td>
                    <td class="admin-num px-3 text-a-text-muted">
                        <template v-if="group.days.length > 1"
                            >共 {{ group.slotCount }} 節</template
                        >
                        <template v-else>{{
                            formatSlots(group.days[0].time_slot_ids)
                        }}</template>
                    </td>
                    <td class="px-5 text-a-text-2">
                        {{ group.course_name || '—' }}
                    </td>
                    <td class="px-3 text-a-text-muted">
                        {{ group.class_name || '—' }}
                    </td>
                </tr>

                <template v-if="group.days.length > 1 && isExpanded(group.key)">
                    <tr
                        v-for="day in group.days"
                        :key="`${group.key}-${day.day_of_week}`"
                        class="h-8 bg-a-bg text-xs"
                    >
                        <td class="px-5 pl-11 text-a-text-dim">
                            {{ getClassroomLabel(group.classroom_id) }}
                        </td>
                        <td class="px-3 text-a-text-2">
                            {{ weekdayLabel(day.day_of_week) }}
                        </td>
                        <td class="admin-num px-3 text-a-text-2">
                            {{ formatSlots(day.time_slot_ids) }}
                        </td>
                        <td colspan="2"></td>
                    </tr>
                </template>
            </template>
        </tbody>
    </table>

    <p v-else class="px-5 py-10 text-center text-[0.8125rem] text-a-text-dim">
        請先選擇教室後點擊預覽。
    </p>
</template>

<script setup lang="ts">
import ExpandToggle from '@/components/admin/ui/ExpandToggle.vue';
import { useExpandedRows } from '@/composables/useExpandedRows';
import type { ClassroomOption, PreviewSchedule, TimeSlotOption } from '@/types';
import { weekdayLabel } from '@/utils';
import { formatSlotList } from '@/utils/bookingFormat';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        classrooms: ClassroomOption[];
        previewSchedules: PreviewSchedule[];
        /** 時段清單：把時段 id 轉成節次（阿拉伯數字顯示） */
        timeSlots?: TimeSlotOption[];
    }>(),
    { timeSlots: () => [] },
);

const { isExpanded, toggleExpanded } = useExpandedRows<string>();

const classroomLabelMap = computed(() => {
    const map = new Map<number, string>();
    props.classrooms.forEach((room) => map.set(room.id, room.code));
    return map;
});

const getClassroomLabel = (classroomId: number): string => {
    return classroomLabelMap.value.get(classroomId) ?? `教室 #${classroomId}`;
};

interface PreviewGroup {
    key: string;
    classroom_id: number;
    course_name: string;
    class_name: string | null;
    days: Array<{ day_of_week: number; time_slot_ids: number[] }>;
    slotCount: number;
}

/** 同教室、同課程、同開課班級視為同一門課（與借用紀錄的分組一致） */
const groups = computed<PreviewGroup[]>(() => {
    const map = new Map<string, PreviewGroup>();
    for (const row of props.previewSchedules) {
        const key = [
            row.classroom_id,
            row.course_name ?? '',
            row.class_name ?? '',
        ].join('|');
        let group = map.get(key);
        if (!group) {
            group = {
                key,
                classroom_id: row.classroom_id,
                course_name: row.course_name,
                class_name: row.class_name ?? null,
                days: [],
                slotCount: 0,
            };
            map.set(key, group);
        }
        const day = group.days.find(
            (item) => item.day_of_week === row.day_of_week,
        );
        if (day)
            day.time_slot_ids = [
                ...new Set([...day.time_slot_ids, ...row.time_slot_ids]),
            ];
        else
            group.days.push({
                day_of_week: row.day_of_week,
                time_slot_ids: [...row.time_slot_ids],
            });
    }
    for (const group of map.values()) {
        // 週一排最前、週日排最後
        group.days.sort(
            (a, b) => ((a.day_of_week + 6) % 7) - ((b.day_of_week + 6) % 7),
        );
        group.slotCount = group.days.reduce(
            (sum, day) => sum + day.time_slot_ids.length,
            0,
        );
    }
    return [...map.values()];
});

const slotOrder = computed(
    () =>
        new Map(
            props.timeSlots.map((slot, index) => [
                slot.id,
                { name: slot.name, index },
            ]),
        ),
);

/** time_slot_ids 是資料庫的時段 id，需轉成節次名稱再以阿拉伯數字顯示 */
const formatSlots = (ids: number[]): string => {
    if (!ids?.length) return '—';
    const names = ids
        .map((id) => slotOrder.value.get(id))
        .filter((slot): slot is { name: string; index: number } =>
            Boolean(slot),
        )
        .sort((a, b) => a.index - b.index)
        .map((slot) => slot.name);
    return names.length ? formatSlotList(names, Infinity) : '—';
};
</script>
