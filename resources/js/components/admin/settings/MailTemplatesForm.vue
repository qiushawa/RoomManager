<template>
    <SettingsSection
        title="系統郵件"
        description="各封郵件的主旨與內文、以及三封共用的格式。修改後可先預覽，再按下方「儲存」套用。"
    >
        <template #aside>
            <p class="mt-2 text-xs leading-relaxed text-a-text-dim">
                內文支援 <code class="admin-num">**粗體**</code>、<code
                    class="admin-num"
                    >- 條列</code
                >、<code class="admin-num">## 小標</code>；HTML
                會被視為一般文字。
            </p>
        </template>

        <!-- 郵件類型切換 -->
        <div
            class="flex flex-wrap items-center gap-1"
            role="tablist"
            aria-label="郵件類型"
        >
            <button
                v-for="type in MAIL_TYPES"
                :key="type"
                type="button"
                role="tab"
                class="inline-flex h-7 items-center gap-1.5 rounded-[4px] border px-2.5 text-xs transition-colors"
                :class="
                    active === type
                        ? 'border-a-border-2 bg-a-surface-active font-medium text-a-text'
                        : 'border-transparent text-a-text-muted hover:bg-a-surface-hover hover:text-a-text'
                "
                :aria-selected="active === type"
                @click="active = type"
            >
                {{ MAIL_TYPE_CONFIG[type].label }}
                <span
                    v-if="errorCountOf(type)"
                    class="admin-num"
                    :class="TONE_TEXT_CLASSES.danger"
                    >{{ errorCountOf(type) }}</span
                >
            </button>
        </div>
        <p class="mt-1.5 text-xs text-a-text-dim">
            寄給{{ MAIL_TYPE_CONFIG[active].recipient }} ·
            {{ MAIL_TYPE_CONFIG[active].trigger }}寄出
        </p>

        <!-- 欄位 -->
        <div
            class="mt-3 grid max-w-2xl grid-cols-1 gap-x-3 gap-y-2.5 sm:grid-cols-[88px_minmax(0,1fr)]"
        >
            <template
                v-for="field in visibleFields"
                :key="`${active}-${field}`"
            >
                <label
                    :for="fieldId(field)"
                    class="pt-1.5 text-[13px] text-a-text-2"
                    >{{ MAIL_FIELD_CONFIG[field].label }}</label
                >
                <div class="min-w-0">
                    <textarea
                        v-if="MAIL_FIELD_CONFIG[field].multiline"
                        :id="fieldId(field)"
                        v-model="templates[active][field]"
                        :rows="field === 'outro' ? 5 : 3"
                        :maxlength="MAIL_FIELD_CONFIG[field].max"
                        class="admin-control block h-auto w-full resize-y px-2.5 py-1.5 leading-relaxed"
                        :aria-invalid="Boolean(errorOf(field))"
                        @focus="rememberFocus($event, field)"
                    ></textarea>
                    <input
                        v-else
                        :id="fieldId(field)"
                        v-model="templates[active][field]"
                        type="text"
                        :maxlength="MAIL_FIELD_CONFIG[field].max"
                        class="admin-control w-full px-2.5"
                        :aria-invalid="Boolean(errorOf(field))"
                        @focus="rememberFocus($event, field)"
                    />
                    <p
                        v-if="errorOf(field)"
                        class="mt-0.5 text-xs"
                        :class="TONE_TEXT_CLASSES.danger"
                    >
                        {{ errorOf(field) }}
                    </p>
                    <p
                        v-else-if="hintOf(field)"
                        class="mt-0.5 text-xs text-a-text-dim"
                    >
                        {{ hintOf(field) }}
                    </p>
                </div>
            </template>

            <!-- 代碼：點一下插入到游標所在的欄位 -->
            <span class="pt-1 text-[13px] text-a-text-2">可用代碼</span>
            <div class="flex flex-wrap items-center gap-1">
                <button
                    v-for="item in availablePlaceholders"
                    :key="item.code"
                    type="button"
                    class="admin-num inline-flex h-6 items-center rounded-[4px] border border-a-border bg-a-surface-2 px-1.5 text-xs text-a-text-2 hover:border-a-border-2 hover:text-a-text"
                    :title="`${item.label}（插入到${focused ? MAIL_FIELD_CONFIG[focused.field].label : '開頭內文'}）`"
                    @mousedown.prevent
                    @click="insertPlaceholder(item.code)"
                >
                    {{ item.code }}
                </button>
            </div>
        </div>

        <!-- 共用格式 -->
        <div
            class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-a-divider pt-3 text-[13px] text-a-text-2"
        >
            <span class="text-xs font-medium text-a-text-muted"
                >三封共用格式</span
            >
            <label class="inline-flex items-center gap-1.5">
                日期格式
                <select
                    v-model="format.date_format"
                    class="admin-control pr-7 pl-2"
                >
                    <option
                        v-for="item in meta.date_formats"
                        :key="item.value"
                        :value="item.value"
                    >
                        {{ item.example }}
                    </option>
                </select>
            </label>
            <label class="inline-flex items-center gap-1.5">
                <input
                    v-model="format.show_schedule_detail"
                    type="checkbox"
                    class="accent-a-accent"
                />
                列出每日借用節次
            </label>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <button
                type="button"
                class="admin-btn"
                :disabled="previewing"
                @click="openPreview"
            >
                <LoaderCircle
                    v-if="previewing"
                    class="h-3.5 w-3.5 animate-spin"
                    aria-hidden="true"
                />
                <Eye v-else class="h-3.5 w-3.5" aria-hidden="true" />
                預覽「{{ MAIL_TYPE_CONFIG[active].label }}」
            </button>
            <button
                type="button"
                class="text-xs text-a-text-muted hover:text-a-text disabled:opacity-40"
                :disabled="isDefault"
                @click="restoreDefault"
            >
                還原這封的預設內容
            </button>
            <p
                v-if="previewError"
                class="text-xs"
                :class="TONE_TEXT_CLASSES.danger"
            >
                {{ previewError }}
            </p>
        </div>
    </SettingsSection>

    <!-- 預覽：以範例申請產生實際寄出的郵件 -->
    <AdminModal
        :open="preview !== null"
        :labelledby="previewTitleId"
        size="lg"
        @close="preview = null"
    >
        <template #header>
            <h2
                :id="previewTitleId"
                class="truncate text-sm font-semibold text-a-text"
            >
                {{ preview?.subject }}
            </h2>
            <p class="text-xs text-a-text-dim">
                預覽 · 以範例申請顯示，尚未儲存的修改也會套用
            </p>
        </template>
        <iframe
            v-if="preview"
            :srcdoc="preview.html"
            title="郵件預覽"
            sandbox=""
            class="block h-[65vh] w-full rounded-[4px] border border-a-border bg-white"
        ></iframe>
    </AdminModal>
</template>

<script setup lang="ts">
import { previewMail } from '@/api/adminSettings';
import AdminModal from '@/components/admin/ui/AdminModal.vue';
import { TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import {
    MAIL_FIELD_CONFIG,
    MAIL_TYPE_CONFIG,
    MAIL_TYPES,
} from '@/constants/mailTemplates';
import type {
    MailFormatSetting,
    MailMeta,
    MailTemplate,
    MailTemplateField,
    MailType,
} from '@/types';
import { Eye, LoaderCircle } from 'lucide-vue-next';
import { computed, nextTick, ref, useId } from 'vue';
import SettingsSection from './SettingsSection.vue';

/** 與頁面表單共用同一個物件 */
const templates = defineModel<Record<MailType, MailTemplate>>('templates', {
    required: true,
});
const format = defineModel<MailFormatSetting>('format', { required: true });

const props = defineProps<{
    meta: MailMeta;
    errors: Record<string, string | undefined>;
}>();

const active = ref<MailType>('booking_submitted');

const visibleFields = computed<MailTemplateField[]>(() =>
    (Object.keys(MAIL_FIELD_CONFIG) as MailTemplateField[]).filter(
        (field) =>
            field !== 'button' || MAIL_TYPE_CONFIG[active.value].hasButton,
    ),
);

// {審核結果} 只在審核結果郵件有值
const availablePlaceholders = computed(() =>
    props.meta.placeholders.filter(
        (item) =>
            item.code !== '{審核結果}' || active.value === 'booking_status',
    ),
);

const fieldId = (field: MailTemplateField) => `mail-${active.value}-${field}`;
const errorOf = (field: MailTemplateField) =>
    props.errors[`mail_templates.${active.value}.${field}`];
const errorCountOf = (type: MailType) =>
    Object.keys(props.errors).filter(
        (key) => key.startsWith(`mail_templates.${type}.`) && props.errors[key],
    ).length;
const hintOf = (field: MailTemplateField) =>
    field === 'button'
        ? [
              MAIL_TYPE_CONFIG[active.value].buttonHint,
              MAIL_FIELD_CONFIG.button.hint,
          ]
              .filter(Boolean)
              .join('；')
        : MAIL_FIELD_CONFIG[field].hint;

// --- 插入代碼 ---
const focused = ref<{
    field: MailTemplateField;
    el: HTMLInputElement | HTMLTextAreaElement;
} | null>(null);

const rememberFocus = (event: FocusEvent, field: MailTemplateField) => {
    focused.value = {
        field,
        el: event.target as HTMLInputElement | HTMLTextAreaElement,
    };
};

const insertPlaceholder = async (code: string) => {
    const target =
        focused.value && document.body.contains(focused.value.el)
            ? focused.value
            : null;
    const field = target?.field ?? 'intro';
    const current = templates.value[active.value][field] ?? '';
    const start = target?.el.selectionStart ?? current.length;
    const end = target?.el.selectionEnd ?? current.length;

    templates.value[active.value][field] =
        current.slice(0, start) + code + current.slice(end);

    await nextTick();
    const el =
        target?.el ??
        (document.getElementById(fieldId(field)) as
            | HTMLInputElement
            | HTMLTextAreaElement
            | null);
    el?.focus();
    el?.setSelectionRange(start + code.length, start + code.length);
};

// --- 還原預設 ---
const isDefault = computed(() =>
    (Object.keys(MAIL_FIELD_CONFIG) as MailTemplateField[]).every(
        (field) =>
            templates.value[active.value][field] ===
            props.meta.defaults[active.value][field],
    ),
);

const restoreDefault = () => {
    Object.assign(
        templates.value[active.value],
        props.meta.defaults[active.value],
    );
};

// --- 預覽 ---
const previewTitleId = useId();
const preview = ref<{ subject: string; html: string } | null>(null);
const previewing = ref(false);
const previewError = ref('');

const openPreview = async () => {
    previewing.value = true;
    previewError.value = '';
    try {
        preview.value = await previewMail(
            active.value,
            templates.value[active.value],
            format.value,
        );
    } catch {
        previewError.value = '預覽失敗：請確認主旨與標題已填寫。';
    } finally {
        previewing.value = false;
    }
};
</script>
