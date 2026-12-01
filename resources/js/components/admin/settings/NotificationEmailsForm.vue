<template>
    <SettingsSection
        title="管理員通知信箱"
        description="有新的短期申請時寄送通知；全部移除則不寄送。"
    >
        <ul class="space-y-1.5">
            <li v-for="(_, index) in emails" :key="index">
                <div class="flex items-center gap-1">
                    <label :for="`admin-email-${index}`" class="sr-only"
                        >信箱 {{ index + 1 }}</label
                    >
                    <input
                        :id="`admin-email-${index}`"
                        v-model.trim="emails[index]"
                        type="email"
                        autocomplete="off"
                        placeholder="name@example.com"
                        class="admin-control w-full max-w-xs px-2.5"
                        :aria-invalid="Boolean(errors[`admin_emails.${index}`])"
                    />
                    <button
                        type="button"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] text-a-text-dim hover:bg-a-surface-hover hover:text-a-text"
                        :aria-label="`移除信箱 ${emails[index] || index + 1}`"
                        @click="emails.splice(index, 1)"
                    >
                        <X class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                </div>
                <p
                    v-if="errors[`admin_emails.${index}`]"
                    class="mt-0.5 text-xs"
                    :class="TONE_TEXT_CLASSES.danger"
                >
                    {{ errors[`admin_emails.${index}`] }}
                </p>
            </li>
        </ul>

        <p v-if="emails.length === 0" class="text-[0.8125rem] text-a-text-dim">
            目前不寄送管理員通知
        </p>
        <p
            v-if="errors.admin_emails"
            class="mt-1 text-xs"
            :class="TONE_TEXT_CLASSES.danger"
        >
            {{ errors.admin_emails }}
        </p>

        <button
            v-if="emails.length < MAX_EMAILS"
            type="button"
            class="mt-1.5 inline-flex items-center gap-1 text-xs text-a-text-muted hover:text-a-text"
            @click="emails.push('')"
        >
            <Plus class="h-3.5 w-3.5" aria-hidden="true" />新增信箱
        </button>
    </SettingsSection>
</template>

<script setup lang="ts">
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import { Plus, X } from 'lucide-vue-next';
import SettingsSection from './SettingsSection.vue';

const MAX_EMAILS = 10;

/** 與頁面表單共用同一個陣列 */
const emails = defineModel<string[]>({ required: true });

defineProps<{ errors: Record<string, string | undefined> }>();
</script>
