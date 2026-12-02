<template>
    <Head title="系統設定 | Admin" />
    <AdminLayout title="系統設定">
        <div class="admin-page-container">
            <p
                v-if="$page.props.flash?.error"
                class="rounded-[6px] border px-3 py-2 text-[0.8125rem]"
                :class="TONE_CLASSES.danger"
                role="alert"
            >
                {{ $page.props.flash.error }}
            </p>

            <div class="admin-panel overflow-clip">
                <!-- 分頁：依類別分組；錯誤數標在分頁上，切換分頁不會遺失未儲存的修改 -->
                <div
                    class="flex flex-wrap items-center gap-0.5 border-b border-a-border px-2 py-2"
                    role="tablist"
                    aria-label="設定分類"
                >
                    <button
                        v-for="tab in SETTINGS_TABS"
                        :id="`settings-tab-${tab.value}`"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.value"
                        :aria-controls="`settings-panel-${tab.value}`"
                        :title="tab.description"
                        class="inline-flex h-7 items-center gap-1.5 rounded-[4px] px-2.5 text-[0.8125rem] font-medium transition-colors"
                        :class="
                            activeTab === tab.value
                                ? 'bg-a-surface-active text-a-text'
                                : 'text-a-text-muted hover:bg-a-surface-hover hover:text-a-text-body'
                        "
                        @click="selectTab(tab.value)"
                    >
                        {{ tab.label }}
                        <span
                            v-if="tabErrorCount(tab.value)"
                            class="admin-num inline-flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[0.6875rem]"
                            :class="TONE_CLASSES.danger"
                            :aria-label="`${tabErrorCount(tab.value)} 個欄位需要修正`"
                            >{{ tabErrorCount(tab.value) }}</span
                        >
                    </button>
                </div>

                <!-- 所有分頁共用一個表單，以 v-show 切換，未儲存的修改都保留 -->
                <form
                    id="system-settings-form"
                    novalidate
                    @submit.prevent="submit"
                >
                    <div
                        v-show="activeTab === 'booking'"
                        id="settings-panel-booking"
                        role="tabpanel"
                        aria-labelledby="settings-tab-booking"
                        class="divide-y divide-a-divider"
                    >
                        <BookingRulesForm
                            v-model="form.booking_rules"
                            :errors="errors"
                        />
                        <BlacklistDefaultForm
                            v-model="form.blacklist_default"
                            :errors="errors"
                        />
                    </div>

                    <div
                        v-show="activeTab === 'notify'"
                        id="settings-panel-notify"
                        role="tabpanel"
                        aria-labelledby="settings-tab-notify"
                        class="divide-y divide-a-divider"
                    >
                        <NotificationEmailsForm
                            v-model="form.admin_emails"
                            :errors="errors"
                        />
                        <MailTemplatesForm
                            v-model:templates="form.mail_templates"
                            v-model:format="form.mail_format"
                            :meta="mailMeta"
                            :errors="errors"
                        />
                    </div>

                    <div
                        v-show="activeTab === 'basic'"
                        id="settings-panel-basic"
                        role="tabpanel"
                        aria-labelledby="settings-tab-basic"
                    >
                        <BuildingsForm
                            v-model="form.buildings"
                            :errors="errors"
                        />
                    </div>
                </form>

                <!-- 學期為「新增」動作，立即生效，不經由下方儲存 -->
                <div
                    v-show="activeTab === 'basic'"
                    class="border-t border-a-divider"
                >
                    <SemesterSettings
                        :current-semester="currentSemester"
                        :semesters="semesters"
                    />
                </div>

                <!-- 唯一的儲存列：置於面板底部、捲動時固定在畫面下緣，所有設定一次儲存 -->
                <div
                    class="sticky bottom-0 z-10 flex min-h-12 items-center gap-3 border-t border-a-border bg-a-bg px-5 py-2"
                >
                    <p
                        class="mr-auto text-xs"
                        role="status"
                        :class="statusTone"
                    >
                        {{ statusText }}
                    </p>
                    <button
                        v-if="form.isDirty"
                        type="button"
                        class="admin-btn"
                        :disabled="form.processing"
                        @click="discard"
                    >
                        放棄變更
                    </button>
                    <button
                        type="submit"
                        form="system-settings-form"
                        class="admin-btn admin-btn--primary"
                        :disabled="form.processing || !form.isDirty"
                    >
                        <LoaderCircle
                            v-if="form.processing"
                            class="h-3.5 w-3.5 animate-spin"
                            aria-hidden="true"
                        />
                        儲存
                    </button>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>

<script setup lang="ts">
import BlacklistDefaultForm from '@/components/admin/settings/BlacklistDefaultForm.vue';
import BookingRulesForm from '@/components/admin/settings/BookingRulesForm.vue';
import BuildingsForm from '@/components/admin/settings/BuildingsForm.vue';
import MailTemplatesForm from '@/components/admin/settings/MailTemplatesForm.vue';
import NotificationEmailsForm from '@/components/admin/settings/NotificationEmailsForm.vue';
import SemesterSettings from '@/components/admin/settings/SemesterSettings.vue';
import { useSystemSettingsForm } from '@/composables/useSystemSettingsForm';
import { TONE_CLASSES, TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import {
    DEFAULT_SETTINGS_TAB,
    SETTINGS_TABS,
    type SettingsTab,
} from '@/constants/settingsTabs';
import { AdminLayout } from '@/layouts';
import type { MailMeta, SemesterItem, SystemSettingsProps } from '@/types';
import { Head } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

/**
 * 系統設定：所有設定共用一個表單與一個儲存鈕（學期新增除外）。
 */
const props = defineProps<{
    systemSettings: SystemSettingsProps;
    /** 系統郵件編輯用：預設內容、可用代碼、日期格式 */
    mailMeta: MailMeta;
    currentSemester: string | null;
    semesters: SemesterItem[];
}>();

const { form, errors, errorCount, submit, discard } = useSystemSettingsForm(
    props.systemSettings,
);

// --- 分頁：記在網址（?tab=），重新整理或分享連結時停在同一頁 ---
const readTabFromUrl = (): SettingsTab => {
    if (typeof window === 'undefined') return DEFAULT_SETTINGS_TAB;
    const value = new URLSearchParams(window.location.search).get('tab');
    return SETTINGS_TABS.some((tab) => tab.value === value)
        ? (value as SettingsTab)
        : DEFAULT_SETTINGS_TAB;
};

const activeTab = ref<SettingsTab>(readTabFromUrl());

const selectTab = (tab: SettingsTab) => {
    activeTab.value = tab;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', tab);
    window.history.replaceState(window.history.state, '', url);
};

/** 各分頁的驗證錯誤數 */
const tabErrorCount = (tab: SettingsTab): number => {
    const keys =
        SETTINGS_TABS.find((item) => item.value === tab)?.errorKeys ?? [];
    return Object.entries(errors.value).filter(
        ([key, message]) =>
            message && keys.some((prefix) => key.startsWith(prefix)),
    ).length;
};

// 儲存失敗而目前分頁沒有錯誤時，切到第一個有錯誤的分頁
watch(errorCount, (count) => {
    if (!count || tabErrorCount(activeTab.value)) return;
    const target = SETTINGS_TABS.find((tab) => tabErrorCount(tab.value));
    if (target) selectTab(target.value);
});

const statusText = computed(() => {
    if (form.processing) return '儲存中…';
    if (errorCount.value) return `有 ${errorCount.value} 個欄位需要修正`;
    if (form.isDirty) return '有未儲存的變更';
    if (form.recentlySuccessful) return '已儲存';
    return '修改後按「儲存」一次套用所有設定';
});

const statusTone = computed(() => {
    if (errorCount.value) return TONE_TEXT_CLASSES.danger;
    if (form.recentlySuccessful && !form.isDirty)
        return TONE_TEXT_CLASSES.success;
    if (form.isDirty) return 'text-a-text-2';
    return 'text-a-text-dim';
});
</script>
