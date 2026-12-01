<template>
    <section class="admin-panel flex flex-col">
        <header
            class="flex min-h-11 items-center gap-2 border-b border-a-border px-4 py-2"
        >
            <h2 class="text-[0.8125rem] font-medium text-a-text">{{ title }}</h2>
            <span v-if="hint" class="text-xs text-a-text-dim">{{ hint }}</span>
            <div class="ml-auto flex items-center gap-1">
                <slot name="actions" />
            </div>
        </header>
        <div class="flex-1 px-3 py-3">
            <slot />
        </div>
        <p
            v-if="$slots.footnote"
            class="border-t border-a-divider px-4 py-2 text-xs text-a-text-dim"
        >
            <slot name="footnote" />
        </p>
    </section>
</template>

<script setup lang="ts">
defineProps<{
    title: string;
    hint?: string;
}>();
</script>
