<template>
    <div class="px-4 py-3">
        <div class="mb-2 flex items-center gap-2">
            <span class="admin-num text-xs font-semibold text-a-text">{{
                buildingCode
            }}</span>
            <span class="text-xs text-a-text-muted">{{ buildingLabel }}</span>
            <span class="admin-num text-xs text-a-text-dim">{{
                rooms.length
            }}</span>
            <button
                type="button"
                class="ml-auto text-xs text-a-text-muted underline-offset-2 hover:text-a-text-body hover:underline"
                @click="emit('select-all', buildingCode)"
            >
                全選
            </button>
        </div>

        <div
            class="grid grid-cols-2 gap-1.5 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-8"
        >
            <label
                v-for="room in rooms"
                :key="room.id"
                class="flex min-w-0 cursor-pointer items-center gap-2 rounded-[4px] border px-2 py-1.5 transition-colors"
                :class="
                    selectedClassroomSet.has(room.id)
                        ? 'border-a-border-2 bg-a-selected'
                        : 'border-a-border hover:border-a-border-2 hover:bg-a-surface-hover'
                "
                :title="room.name"
            >
                <input
                    type="checkbox"
                    class="h-3.5 w-3.5 shrink-0 accent-a-accent"
                    :checked="selectedClassroomSet.has(room.id)"
                    @change="emit('toggle-room', room)"
                />
                <span class="min-w-0 flex-1">
                    <span
                        class="admin-num block truncate text-xs font-medium text-a-text-body"
                        >{{ room.code }}</span
                    >
                    <span class="block truncate text-[0.6875rem] text-a-text-dim">{{
                        room.name
                    }}</span>
                </span>
                <span
                    v-if="room.has_imported"
                    class="shrink-0 rounded-[4px] border px-1 text-[0.625rem] leading-4"
                    :class="TONE_CLASSES.neutral"
                >
                    已匯入
                </span>
            </label>
        </div>
    </div>
</template>

<script setup lang="ts">
import { TONE_CLASSES } from '@/constants/bookingWorkspace';
import type { BuildingCode, ClassroomOption } from '@/types';

defineProps<{
    buildingCode: BuildingCode;
    buildingLabel: string;
    rooms: ClassroomOption[];
    selectedClassroomSet: Set<number>;
}>();

const emit = defineEmits<{
    (e: 'select-all', code: BuildingCode): void;
    (e: 'toggle-room', room: ClassroomOption): void;
}>();
</script>
