<template>
    <span
        class="inline-flex h-5 items-center rounded-[4px] border px-1.5 text-xs font-medium whitespace-nowrap"
        :class="TONE_CLASSES[meta.tone]"
    >
        {{ meta.label }}
    </span>
</template>

<script setup lang="ts">
import {
    TONE_CLASSES,
    getBookingStatusMeta,
} from '@/constants/bookingWorkspace';
import type { BookingStatusEnum } from '@/types';
import { computed } from 'vue';

const props = defineProps<{ status: BookingStatusEnum }>();

const meta = computed(() => getBookingStatusMeta(props.status));
</script>
