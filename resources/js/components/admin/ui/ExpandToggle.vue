<template>
    <!-- 跨日資料的展開／收合按鈕（後台表格共用） -->
    <button
        type="button"
        class="-ml-1 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-[4px] text-a-text-muted hover:bg-a-surface-active hover:text-a-text"
        :aria-expanded="expanded"
        :aria-label="expanded ? '收合每日明細' : '展開每日明細'"
        @click.stop="emit('toggle')"
    >
        <ChevronRight
            class="h-3.5 w-3.5 transition-transform"
            :class="expanded ? 'rotate-90' : ''"
            aria-hidden="true"
        />
    </button>
</template>

<script setup lang="ts">
import { ChevronRight } from 'lucide-vue-next';

defineProps<{ expanded: boolean }>();

const emit = defineEmits<{ (e: 'toggle'): void }>();
</script>
