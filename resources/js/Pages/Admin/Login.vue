<template>
    <Head title="管理員登入 | RoomManager" />

    <div
        :data-admin-theme="theme"
        data-admin-scale
        class="flex min-h-screen bg-a-bg font-sans text-a-text-body"
    >
        <!-- 登入表單（置中） -->
        <main
            class="relative flex flex-1 flex-col items-center justify-center overflow-hidden px-6 py-12"
        >
            <div
                class="pointer-events-none absolute inset-0 [background-image:radial-gradient(var(--color-a-border-2)_1px,transparent_1px)] [background-size:22px_22px] opacity-70"
                aria-hidden="true"
            ></div>
            <div
                class="relative w-full max-w-[400px] rounded-[10px] border border-a-border bg-a-surface px-8 py-9 shadow-xl shadow-slate-900/5"
            >
                <h1 class="text-2xl font-semibold tracking-tight text-a-text">
                    管理員登入
                </h1>

                <div
                    v-if="errorMessage"
                    class="mt-5 flex items-start gap-2 rounded-[6px] border px-3 py-2 text-[0.8125rem]"
                    :class="TONE_CLASSES.danger"
                    role="alert"
                >
                    <CircleAlert
                        class="mt-0.5 h-3.5 w-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    {{ errorMessage }}
                </div>

                <form
                    class="mt-6 space-y-4"
                    novalidate
                    @submit.prevent="submitForm"
                >
                    <div>
                        <label
                            for="login-username"
                            class="mb-1.5 block text-xs font-medium text-a-text-muted"
                        >
                            帳號
                        </label>
                        <div class="relative">
                            <User
                                class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-a-text-dim"
                                aria-hidden="true"
                            />
                            <input
                                id="login-username"
                                ref="usernameInput"
                                v-model="form.username"
                                type="text"
                                name="username"
                                autocomplete="username"
                                required
                                class="admin-control h-10 w-full pr-3 pl-8"
                                :aria-invalid="Boolean(form.errors.username)"
                                @input="clearErrors"
                            />
                        </div>
                    </div>

                    <div>
                        <label
                            for="login-password"
                            class="mb-1.5 block text-xs font-medium text-a-text-muted"
                        >
                            密碼
                        </label>
                        <div class="relative">
                            <Lock
                                class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-a-text-dim"
                                aria-hidden="true"
                            />
                            <input
                                id="login-password"
                                ref="passwordInput"
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                name="password"
                                autocomplete="current-password"
                                required
                                class="admin-control h-10 w-full pr-10 pl-8"
                                :aria-invalid="Boolean(form.errors.password)"
                                @input="clearErrors"
                            />
                            <button
                                type="button"
                                class="absolute top-1/2 right-1.5 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-[4px] text-a-text-dim transition-colors hover:bg-a-surface-hover hover:text-a-text"
                                :aria-label="
                                    showPassword ? '隱藏密碼' : '顯示密碼'
                                "
                                :aria-pressed="showPassword"
                                @click="showPassword = !showPassword"
                            >
                                <EyeOff
                                    v-if="showPassword"
                                    class="h-4 w-4"
                                    aria-hidden="true"
                                />
                                <Eye
                                    v-else
                                    class="h-4 w-4"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <p
                            v-if="capsLockOn"
                            class="mt-1 text-xs"
                            :class="TONE_TEXT_CLASSES.warning"
                        >
                            大寫鎖定已開啟
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="admin-btn admin-btn--lg admin-btn--primary h-10 w-full"
                    >
                        <LoaderCircle
                            v-if="form.processing"
                            class="h-4 w-4 animate-spin"
                            aria-hidden="true"
                        />
                        登入
                    </button>
                </form>

                <div class="mt-8 border-t border-a-border pt-5 text-center">
                    <a
                        :href="API_ENDPOINTS.home()"
                        class="inline-flex items-center gap-1.5 text-sm text-a-text-muted transition-colors hover:text-a-text"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        返回首頁
                    </a>
                </div>
            </div>
            <p class="relative mt-6 text-xs text-a-text-dim">
                © 2026 國立虎尾科技大學 / 資訊工程系 系辦公室
            </p>
        </main>
    </div>
</template>

<script setup lang="ts">
/**
 * 管理員登入：與後台相同的主題（依後台淺色／深色設定），置中的表單卡片。
 */
import { useAdminTheme } from '@/composables/useAdminTheme';
import { API_ENDPOINTS } from '@/constants';
import { TONE_CLASSES, TONE_TEXT_CLASSES } from '@/constants/bookingWorkspace';
import { Head, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CircleAlert,
    Eye,
    EyeOff,
    LoaderCircle,
    Lock,
    User,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const { theme } = useAdminTheme();

const usernameInput = ref<HTMLInputElement | null>(null);
const passwordInput = ref<HTMLInputElement | null>(null);
const showPassword = ref(false);
const capsLockOn = ref(false);

const form = useForm({
    username: '',
    password: '',
});

/** 前端先檢查空白欄位，其餘錯誤（帳密錯誤）由後端回傳 */
const localError = ref('');
const errorMessage = computed(
    () => localError.value || form.errors.username || form.errors.password,
);

const clearErrors = () => {
    localError.value = '';
    form.clearErrors();
};

const submitForm = () => {
    localError.value = '';
    if (!form.username.trim() || !form.password) {
        localError.value = '請輸入帳號與密碼。';
        (form.username.trim() ? passwordInput : usernameInput).value?.focus();
        return;
    }
    form.post(API_ENDPOINTS.adminLogin(), {
        onFinish: () => form.reset('password'),
        onError: () => passwordInput.value?.focus(),
    });
};

const updateCapsLock = (event: KeyboardEvent) => {
    if (typeof event.getModifierState === 'function')
        capsLockOn.value = event.getModifierState('CapsLock');
};

onMounted(() => {
    usernameInput.value?.focus();
    window.addEventListener('keydown', updateCapsLock);
    window.addEventListener('keyup', updateCapsLock);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', updateCapsLock);
    window.removeEventListener('keyup', updateCapsLock);
});
</script>
