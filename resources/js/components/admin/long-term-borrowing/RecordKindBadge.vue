<template>
    <span
        class="inline-flex h-5 items-center rounded-[4px] border px-1.5 text-xs font-medium whitespace-nowrap"
        :class="TONE_CLASSES[LONG_TERM_RECORD_KIND_CONFIG[kind].tone]"
    >
        {{ LONG_TERM_RECORD_KIND_CONFIG[kind].label }}
    </span>
</template>

<script setup lang="ts">
import { TONE_CLASSES } from '@/constants/bookingWorkspace';
import { LONG_TERM_RECORD_KIND_CONFIG } from '@/constants/longTermRecords';
import type { LongTermRecordKind } from '@/types';

defineProps<{ kind: LongTermRecordKind }>();
</script>
