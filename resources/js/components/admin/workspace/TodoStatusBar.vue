<template>
    <nav
        aria-label="待辦事項"
        class="flex flex-wrap items-center gap-1 text-[0.8125rem]"
    >
        <button
            v-for="item in TODO_ITEMS"
            :key="item.key"
            type="button"
            class="inline-flex h-8 items-center gap-2 rounded-[4px] border px-3 transition-colors"
            :class="
                isActive(item)
                    ? 'border-a-border-2 bg-a-surface text-a-text'
                    : 'border-transparent text-a-text-muted hover:border-a-border hover:bg-a-surface hover:text-a-text-body'
            "
            :aria-pressed="isActive(item)"
            @click="emit('select', item.filter)"
        >
            <span>{{ item.label }}</span>
            <span
                class="admin-num font-semibold"
                :class="
                    summary[item.key] > 0
                        ? TONE_TEXT_CLASSES[item.tone]
                        : 'text-a-text-dim'
                "
            >
                {{ summary[item.key] }}
            </span>
        </button>
    </nav>
</template>

<script setup lang="ts">
import {
    TODO_ITEMS,
    TONE_TEXT_CLASSES,
    type TodoItemConfig,
} from '@/constants/bookingWorkspace';
import type { BookingWorkspaceFilters, BookingWorkspaceSummary } from '@/types';

const props = defineProps<{
    summary: BookingWorkspaceSummary;
    filters: Pick<BookingWorkspaceFilters, 'status' | 'flag'>;
}>();

const emit = defineEmits<{
    (e: 'select', filter: TodoItemConfig['filter']): void;
}>();

const isActive = (item: TodoItemConfig) =>
    props.filters.status === item.filter.status &&
    props.filters.flag === item.filter.flag;
</script>
