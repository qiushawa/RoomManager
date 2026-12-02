<template>
    <div
        v-if="pagination.total > 0"
        class="flex items-center justify-between border-t border-a-border px-3 py-2 text-xs text-a-text-muted"
    >
        <p class="admin-num">
            <template v-if="pagination.from && pagination.to"
                >{{ pagination.from }}–{{ pagination.to }} / </template
            >共 {{ pagination.total }} 筆
        </p>
        <div v-if="pagination.last_page > 1" class="flex items-center gap-0.5">
            <template v-for="(link, index) in pagination.links" :key="index">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-state
                    preserve-scroll
                    :class="[
                        'admin-num inline-flex h-6 min-w-6 items-center justify-center rounded-[4px] px-1.5',
                        link.active
                            ? 'bg-a-surface-active font-medium text-a-text'
                            : 'hover:bg-a-surface-hover hover:text-a-text-body',
                    ]"
                >
                    <span v-html="link.label"></span>
                </Link>
                <span
                    v-else
                    class="admin-num inline-flex h-6 min-w-6 items-center justify-center px-1.5 text-a-text-dim"
                    v-html="link.label"
                ></span>
            </template>
        </div>
    </div>
</template>

<script setup lang="ts">
import type { PaginatedData } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{
    pagination: Pick<
        PaginatedData<unknown>,
        'current_page' | 'last_page' | 'total' | 'links' | 'from' | 'to'
    >;
}>();
</script>
