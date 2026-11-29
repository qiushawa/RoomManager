<template>
    <Head title="管理員登入 | RoomManager" />

    <div class="flex min-h-screen items-center justify-center bg-a-bg px-6">
        <div
            class="w-full max-w-md rounded-xl border border-a-border-card bg-a-surface p-8 shadow-xl"
        >
            <!-- Header -->
            <div class="mb-8">
                <h1 class="text-2xl font-bold tracking-tight text-a-text">
                    管理員登入
                </h1>
            </div>

            <!-- Form -->
            <form class="space-y-5" @submit.prevent="submitForm">
                <!-- Username -->
                <div>
                    <label
                        class="mb-2 block text-sm font-medium text-a-text-body"
                    >
                        帳號
                    </label>
                    <input
                        v-model="form.username"
                        type="text"
                        required
                        class="w-full rounded-lg border border-a-border-2 bg-a-input px-3 py-2 text-a-text-body transition focus:border-primary focus:ring-2 focus:ring-primary/50 focus:outline-none"
                        placeholder="admin"
                    />
                    <div
                        v-if="form.errors.username"
                        class="mt-1 text-sm text-red-500"
                    >
                        {{ form.errors.username }}
                    </div>
                </div>

                <!-- Password -->
                <div>
                    <label
                        class="mb-2 block text-sm font-medium text-a-text-body"
                    >
                        密碼
                    </label>
                    <input
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        class="w-full rounded-lg border border-a-border-2 bg-a-input px-3 py-2 text-a-text-body transition focus:border-primary focus:ring-2 focus:ring-primary/50 focus:outline-none"
                        placeholder="••••••••"
                    />
                    <div
                        v-if="form.errors.password"
                        class="mt-1 text-sm text-red-500"
                    >
                        {{ form.errors.password }}
                    </div>
                </div>

                <!-- Remember
                <div class="flex items-center justify-between text-sm">
                    <label class="flex items-center text-gray-600">
                        <input type="checkbox" v-model="form.remember"
                            class="mr-2 text-primary focus:ring-primary border-gray-300 rounded" />
                        記住我
                    </label>
                </div> -->

                <!-- Button -->
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-primary py-2.5 font-medium text-white transition-colors hover:bg-primary-dark disabled:opacity-50"
                >
                    登入
                </button>

                <!-- Back -->
                <div class="pt-4 text-center">
                    <a
                        :href="withBase('/Home')"
                        class="text-sm font-medium text-a-text-muted transition-colors hover:text-a-text-body"
                    >
                        返回首頁
                    </a>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup lang="ts">
import { withBase } from '@/utils';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const showPassword = ref(false);

const form = useForm({
    username: '',
    password: '',
    remember: false,
});

const submitForm = () => {
    form.post(withBase('/admin/login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>
