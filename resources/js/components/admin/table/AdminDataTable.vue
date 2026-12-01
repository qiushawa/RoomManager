<template>
    <div class="admin-panel overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-[0.8125rem]">
                <thead>
                    <tr class="border-b border-a-border">
                        <th
                            v-for="(header, index) in headers"
                            :key="`${header.label}-${index}`"
                            :class="[
                                'h-8 px-3 text-xs font-medium text-a-text-muted',
                                header.align === 'center'
                                    ? 'text-center'
                                    : header.align === 'right'
                                      ? 'text-right'
                                      : 'text-left',
                            ]"
                        >
                            {{ header.label }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-a-divider">
                    <tr v-if="isEmpty">
                        <td
                            :colspan="colSpan"
                            class="px-3 py-12 text-center text-a-text-dim"
                        >
                            {{ emptyText }}
                        </td>
                    </tr>
                    <slot v-else name="rows" />
                </tbody>
            </table>
        </div>

        <slot name="footer" />
    </div>
</template>

<script setup lang="ts">
import type { AdminDataTableHeader } from '@/types';

defineProps<{
    headers: AdminDataTableHeader[];
    isEmpty: boolean;
    colSpan: number;
    emptyText: string;
}>();
</script>
