<template>
    <div role="tablist" class="flex items-center gap-0.5">
        <button
            v-for="tab in tabs"
            :key="tab.value"
            type="button"
            role="tab"
            :aria-selected="modelValue === tab.value"
            :class="[
                'h-7 rounded-[4px] px-2.5 text-[0.8125rem] font-medium transition-colors',
                modelValue === tab.value
                    ? 'bg-a-surface-active text-a-text'
                    : 'text-a-text-muted hover:bg-a-surface-hover hover:text-a-text-body',
            ]"
            @click="selectTab(tab.value)"
        >
            {{ tab.label }}
        </button>
    </div>
</template>

<script setup lang="ts">
import type { StatusTabOption } from '@/constants';

defineProps<{
    tabs: StatusTabOption[];
    modelValue: string;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
    (e: 'select', value: string): void;
}>();

const selectTab = (value: string) => {
    emit('update:modelValue', value);
    emit('select', value);
};
</script>
