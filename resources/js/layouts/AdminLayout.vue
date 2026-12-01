<template>
    <div :data-admin-theme="theme" data-admin-scale class="flex h-screen overflow-hidden bg-a-bg font-sans text-a-text-body">
        <!-- 側邊欄：固定深色底＋背景圖（不隨淺色／深色主題切換），文字一律使用淺色 -->
        <aside class="relative flex w-56 shrink-0 flex-col overflow-hidden border-r border-slate-900 bg-slate-900 text-slate-300">
            <div
                class="pointer-events-none absolute inset-0 bg-cover bg-center opacity-30 mix-blend-luminosity"
                :style="{ backgroundImage: `url(${sidebarBg})` }"
                aria-hidden="true"
            ></div>
            <div class="pointer-events-none absolute inset-0 bg-slate-900/80" aria-hidden="true"></div>

            <div class="relative flex h-14 shrink-0 items-center border-b border-white/10 px-4">
                <span class="text-sm font-semibold tracking-tight text-white">RoomManager</span>
            </div>

            <nav class="relative flex-1 space-y-0.5 overflow-y-auto p-2" aria-label="後台選單">
                <Link
                    v-for="item in ADMIN_NAV_ITEMS"
                    :key="item.href"
                    :href="withBase(item.href)"
                    :aria-current="isActive(item.href) ? 'page' : undefined"
                    :class="[
                        'flex h-8 items-center gap-2.5 rounded-[4px] px-2.5 text-[0.8125rem] transition-colors',
                        isActive(item.href)
                            ? 'bg-white/15 font-medium text-white'
                            : 'text-slate-300 hover:bg-white/10 hover:text-white',
                    ]"
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="flex-1 truncate">{{ item.label }}</span>
                    <span
                        v-if="item.showPendingCount && notifCount > 0"
                        class="admin-num rounded-[4px] bg-amber-400/15 px-1.5 text-xs font-medium text-amber-300"
                    >
                        {{ notifCount }}
                    </span>
                </Link>
            </nav>

            <div class="relative border-t border-white/10 p-2">
                <Link
                    :href="withBase('/admin/logout')"
                    method="post"
                    as="button"
                    type="button"
                    class="flex h-8 w-full items-center gap-2.5 rounded-[4px] px-2.5 text-[0.8125rem] text-slate-300 transition-colors hover:bg-white/10 hover:text-white"
                >
                    <LogOut class="h-4 w-4" aria-hidden="true" />
                    登出
                </Link>
            </div>
        </aside>

        <main class="flex min-w-0 flex-1 flex-col overflow-hidden">
            <header class="flex h-14 shrink-0 items-center justify-between border-b border-a-border bg-a-surface px-6">
                <h1 class="text-sm font-semibold text-a-text">{{ title }}</h1>

                <div class="flex items-center gap-1">
                    <button
                        type="button"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-[4px] text-a-text-muted transition-colors hover:bg-a-surface-hover hover:text-a-text-body"
                        :title="isDark ? '切換為淺色模式' : '切換為深色模式'"
                        @click="toggleTheme"
                    >
                        <Sun v-if="isDark" class="h-4 w-4" aria-hidden="true" />
                        <Moon v-else class="h-4 w-4" aria-hidden="true" />
                        <span class="sr-only">{{ isDark ? '切換為淺色模式' : '切換為深色模式' }}</span>
                    </button>

                    <!-- 待審核通知 -->
                    <div ref="notifRef" class="relative">
                        <button
                            type="button"
                            class="relative inline-flex h-8 w-8 items-center justify-center rounded-[4px] text-a-text-muted transition-colors hover:bg-a-surface-hover hover:text-a-text-body"
                            :aria-expanded="showNotif"
                            @click="toggleNotifications"
                        >
                            <Bell class="h-4 w-4" aria-hidden="true" />
                            <span
                                v-if="notifCount > 0"
                                class="absolute right-1.5 top-1.5 h-1.5 w-1.5 rounded-full bg-a-tone-danger-fg"
                            ></span>
                            <span class="sr-only">待審核通知 {{ notifCount }} 筆</span>
                        </button>

                        <div
                            v-if="showNotif"
                            class="absolute right-0 top-full z-50 mt-1 w-80 overflow-hidden rounded-[6px] border border-a-border bg-a-surface"
                        >
                            <div class="flex h-9 items-center justify-between border-b border-a-border px-3">
                                <span class="text-[0.8125rem] font-medium text-a-text">待審核申請</span>
                                <span class="admin-num text-xs text-a-text-muted">{{ notifCount }} 筆</span>
                            </div>
                            <div class="max-h-80 overflow-y-auto">
                                <p v-if="notifItems.length === 0" class="px-3 py-8 text-center text-[0.8125rem] text-a-text-dim">
                                    目前沒有待審核的申請
                                </p>
                                <Link
                                    v-for="item in notifItems"
                                    :key="item.id"
                                    :href="withBase('/admin/dashboard')"
                                    class="block border-b border-a-divider px-3 py-2 last:border-b-0 hover:bg-a-surface-hover"
                                    @click="showNotif = false"
                                >
                                    <p class="truncate text-[0.8125rem] text-a-text-body">
                                        <span class="font-medium text-a-text">{{ item.borrower_name }}</span>
                                        申請
                                        <span class="admin-num font-medium text-a-text">{{ item.classroom_code }}</span>
                                    </p>
                                    <p class="admin-num mt-0.5 flex justify-between text-xs text-a-text-dim">
                                        <span>{{ item.date_summary || item.date }}</span>
                                        <span>{{ item.created_at }}</span>
                                    </p>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <div class="flex-1 overflow-auto p-6">
                <slot />
            </div>
        </main>
    </div>
</template>

<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { Bell, LogOut, Moon, Sun } from 'lucide-vue-next';
import { ref } from 'vue';
import { useAdminNotifications } from '@/composables/useAdminNotifications';
import { useAdminTheme } from '@/composables/useAdminTheme';
import { withBase } from '@/utils';
import { ADMIN_NAV_ITEMS } from './adminNavigation';
import sidebarBg from '../../img/2339815.jpg';

defineProps<{
    title?: string;
}>();

const page = usePage();
const { theme, isDark, toggleTheme } = useAdminTheme();
const { count: notifCount, items: notifItems, refresh: refreshNotifications } = useAdminNotifications();

const isActive = (path: string) => page.url.startsWith(withBase(path));

const showNotif = ref(false);
const notifRef = ref<HTMLElement | null>(null);

function toggleNotifications() {
    showNotif.value = !showNotif.value;
    if (showNotif.value) refreshNotifications();
}

onClickOutside(notifRef, () => {
    showNotif.value = false;
});
</script>
