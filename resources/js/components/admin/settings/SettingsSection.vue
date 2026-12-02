<template>
    <!--
        系統設定的一組設定（緊湊列）：左側標題＋說明，右側控制項。
        儲存由頁面統一處理，這裡不含送出按鈕。
    -->
    <section
        class="grid grid-cols-1 gap-x-8 gap-y-2 px-5 py-4 md:grid-cols-[200px_minmax(0,1fr)]"
        :aria-labelledby="titleId"
    >
        <div class="min-w-0">
            <h2 :id="titleId" class="text-[0.8125rem] font-semibold text-a-text">
                {{ title }}
            </h2>
            <p
                v-if="description"
                class="mt-0.5 text-xs leading-relaxed text-a-text-muted"
            >
                {{ description }}
            </p>
            <slot name="aside" />
        </div>

        <div class="min-w-0">
            <slot />
        </div>
    </section>
</template>

<script setup lang="ts">
import { useId } from 'vue';

withDefaults(defineProps<{ title: string; description?: string }>(), {
    description: '',
});

const titleId = useId();
</script>
