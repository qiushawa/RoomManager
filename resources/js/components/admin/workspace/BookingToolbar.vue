<template>
    <div
        class="flex flex-wrap items-center gap-2 border-b border-a-border px-2 py-2"
    >
        <AdminStatusTabs
            v-if="tabs.length"
            :tabs="tabs"
            :model-value="filters.status"
            @select="onStatusSelect"
        />

        <button
            v-if="filters.flag"
            type="button"
            class="inline-flex h-6 items-center gap-1 rounded-[4px] border border-a-border bg-a-surface-2 pr-1 pl-2 text-xs text-a-text-2 hover:border-a-border-2"
            @click="emit('clear-flag')"
        >
            {{ QUICK_FLAG_LABELS[filters.flag] }}
            <X class="h-3.5 w-3.5 text-a-text-dim" aria-hidden="true" />
            <span class="sr-only">清除快速篩選</span>
        </button>

        <div class="ml-auto flex flex-wrap items-center gap-2">
            <label class="sr-only" for="booking-date-filter">使用日期</label>
            <div class="relative">
                <input
                    id="booking-date-filter"
                    type="date"
                    class="admin-control admin-num w-[150px] px-2"
                    :class="filters.date ? 'pr-7' : ''"
                    :value="filters.date"
                    title="篩選使用日期"
                    @change="onDateChange"
                />
                <button
                    v-if="filters.date"
                    type="button"
                    class="absolute top-1/2 right-1 inline-flex h-5 w-5 -translate-y-1/2 items-center justify-center rounded-[4px] text-a-text-dim hover:text-a-text-body"
                    @click="emit('update:date', '')"
                >
                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                    <span class="sr-only">清除日期</span>
                </button>
            </div>

            <label class="sr-only" for="booking-building-filter">館別</label>
            <select
                id="booking-building-filter"
                class="admin-control pr-7 pl-2"
                :value="filters.building"
                @change="onBuildingChange"
            >
                <option value="">全部館別</option>
                <option
                    v-for="building in buildings"
                    :key="building.code"
                    :value="building.code"
                >
                    {{ building.label }}
                </option>
            </select>

            <AdminSearchBar
                :model-value="filters.search"
                placeholder="搜尋申請人、學號、電話、教室、事由"
                class="w-64"
                @update:model-value="
                    (value: string) => emit('update:search', value)
                "
            />
        </div>
    </div>
</template>

<script setup lang="ts">
import { AdminSearchBar, AdminStatusTabs } from '@/components/admin/filters';
import {
    QUICK_FLAG_LABELS,
    type StatusTab,
} from '@/constants/bookingWorkspace';
import type {
    BookingStatusFilter,
    BookingWorkspaceFilters,
    BuildingOption,
} from '@/types';
import { X } from 'lucide-vue-next';

defineProps<{
    filters: BookingWorkspaceFilters;
    tabs: StatusTab[];
    buildings: BuildingOption[];
}>();

const emit = defineEmits<{
    (e: 'update:status', value: BookingStatusFilter): void;
    (e: 'update:building', value: string): void;
    (e: 'update:date', value: string): void;
    (e: 'update:search', value: string): void;
    (e: 'clear-flag'): void;
}>();

const onStatusSelect = (value: string) =>
    emit('update:status', value as BookingStatusFilter);

const onDateChange = (event: Event) =>
    emit('update:date', (event.target as HTMLInputElement).value);

const onBuildingChange = (event: Event) =>
    emit('update:building', (event.target as HTMLSelectElement).value);
</script>
