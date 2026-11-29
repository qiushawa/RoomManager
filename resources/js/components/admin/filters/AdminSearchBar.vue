<template>
    <div :class="['relative min-w-[200px]', attrs.class ?? 'max-w-sm flex-1']">
        <Search
            class="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-a-text-dim"
            aria-hidden="true"
        />
        <input
            :value="modelValue"
            type="search"
            :placeholder="placeholder ?? '搜尋'"
            :aria-label="placeholder ?? '搜尋'"
            class="admin-control w-full pr-3 pl-8 placeholder:text-a-text-dim"
            @input="handleInput"
            @keydown.enter="emit('enter')"
        />
    </div>
</template>

<script setup lang="ts">
import { Search } from 'lucide-vue-next';
import { useAttrs } from 'vue';

defineOptions({ inheritAttrs: false });

defineProps<{
    modelValue: string;
    placeholder?: string;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
    (e: 'enter'): void;
}>();

const attrs = useAttrs();

const handleInput = (event: Event) => {
    emit('update:modelValue', (event.target as HTMLInputElement).value);
};
</script>
