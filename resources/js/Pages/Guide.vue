<template>
    <Head title="使用導覽 | 教室借用系統" />

    <AppLayout>
        <!-- 左側邊欄：與首頁相同的外觀，內容改為目錄 -->
        <template #left-sidebar>
            <SidebarBase
                width="narrow"
                visibility="md"
                :background-image="buildingBg"
                background-overlay="bg-gradient-to-b from-slate-900/80 via-slate-800/75 to-slate-900/90"
            >
                <template #header>
                    <div class="flex items-center gap-3 px-1">
                        <div class="relative">
                            <img
                                :src="logoImg"
                                alt="Logo"
                                class="h-9 w-9 rounded-xl object-cover shadow-lg ring-1 ring-white/25"
                            />
                            <span
                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full border border-slate-900 bg-emerald-400"
                            ></span>
                        </div>
                        <div class="min-w-0">
                            <h2
                                class="truncate text-lg font-bold tracking-wide text-white"
                            >
                                教室借用系統
                            </h2>
                            <p class="text-xs tracking-wider text-white/45">
                                v{{ appVersion }}
                            </p>
                        </div>
                    </div>
                </template>

                <div
                    class="flex h-full min-h-0 flex-1 flex-col overflow-hidden"
                >
                    <a
                        :href="API_ENDPOINTS.home()"
                        class="mb-4 flex w-full items-center gap-2.5 rounded-xl bg-white/8 px-4 py-2.5 text-sm font-semibold text-white/80 transition-all duration-200 hover:bg-white/14 hover:text-white"
                    >
                        <svg
                            class="h-3.5 w-3.5 shrink-0 text-white/60"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="2"
                            aria-hidden="true"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M15 19l-7-7 7-7"
                            />
                        </svg>
                        返回借用首頁
                    </a>

                    <div class="mb-4 flex items-center gap-2">
                        <div class="h-px flex-1 bg-white/10"></div>
                        <span
                            class="text-[10px] font-medium tracking-[0.15em] text-white/30 uppercase"
                            >Contents</span
                        >
                        <div class="h-px flex-1 bg-white/10"></div>
                    </div>

                    <nav
                        class="-mr-1 flex-1 overflow-y-auto overscroll-contain pr-1"
                        aria-label="目錄"
                    >
                        <ul class="flex flex-col gap-1">
                            <li v-for="section in SECTIONS" :key="section.id">
                                <a
                                    :href="`#${section.id}`"
                                    class="group relative flex w-full items-center gap-2 overflow-hidden rounded-lg px-3.5 py-2 text-sm font-medium transition-all duration-150"
                                    :class="
                                        activeId === section.id
                                            ? 'bg-white text-slate-800 shadow-md shadow-black/15'
                                            : 'text-white/70 hover:bg-white/10 hover:text-white'
                                    "
                                    :aria-current="
                                        activeId === section.id
                                            ? 'location'
                                            : undefined
                                    "
                                    @click.prevent="scrollToSection(section.id)"
                                >
                                    <span
                                        class="h-1.5 w-1.5 shrink-0 rounded-full transition-all duration-150"
                                        :class="
                                            activeId === section.id
                                                ? 'bg-slate-500'
                                                : 'bg-white/20 group-hover:bg-white/50'
                                        "
                                    ></span>
                                    <span class="truncate">{{
                                        section.title
                                    }}</span>
                                </a>
                            </li>
                        </ul>
                    </nav>
                </div>

                <template #footer>
                    <p
                        class="text-center text-[10px] leading-relaxed tracking-wide text-white/30"
                    >
                        © 2026 國立虎尾科技大學<br />資訊工程系 系辦公室
                    </p>
                </template>
            </SidebarBase>
        </template>

        <!-- 主內容區：標題列與首頁相同 -->
        <template #main>
            <div class="relative flex h-full flex-1 flex-col">
                <header
                    class="z-10 flex h-[88px] shrink-0 items-center justify-between border-b border-gray-200 bg-white px-6 shadow-sm"
                >
                    <div>
                        <span
                            class="text-xs tracking-wider text-gray-400 uppercase"
                            >Guide</span
                        >
                        <h2 class="text-2xl font-bold text-primary">
                            使用導覽
                        </h2>
                    </div>
                    <a
                        :href="API_ENDPOINTS.home()"
                        class="flex items-center gap-1 text-sm text-gray-400 transition-colors hover:text-red-500"
                    >
                        <span class="text-lg">×</span> 關閉
                    </a>
                </header>

                <div
                    ref="scrollRoot"
                    class="flex-1 overflow-y-auto bg-gradient-to-br from-white to-slate-50"
                >
                    <article
                        class="mx-auto max-w-3xl px-10 py-10 leading-relaxed text-gray-600"
                    >
                        <section id="flow" class="guide-section">
                            <h3 class="guide-heading">使用者借用流程</h3>
                            <p>
                                本系統提供一般使用者進行教室借用申請，流程採用線性三步驟：
                            </p>
                            <ol
                                class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2"
                            >
                                <template
                                    v-for="(step, index) in STEPS"
                                    :key="step"
                                >
                                    <li class="flex items-center gap-2">
                                        <span
                                            class="flex h-6 w-6 items-center justify-center rounded-full bg-blue-500 text-xs font-bold text-white"
                                            >{{ index + 1 }}</span
                                        >
                                        <span
                                            class="font-semibold text-gray-700"
                                            >{{ step }}</span
                                        >
                                    </li>
                                    <li
                                        v-if="index < STEPS.length - 1"
                                        class="text-gray-300"
                                        aria-hidden="true"
                                    >
                                        →
                                    </li>
                                </template>
                            </ol>
                        </section>

                        <section id="permissions" class="guide-section">
                            <h3 class="guide-heading">適用對象與權限</h3>
                            <ul class="guide-list">
                                <li>
                                    一般使用者可提出借用申請與取消自己的申請
                                </li>
                                <li>審核、核准或駁回屬於管理員權限</li>
                                <li>
                                    若使用者被列入黑名單或停權中，將無法提出新申請
                                </li>
                            </ul>
                        </section>

                        <section id="enter" class="guide-section">
                            <h3 class="guide-heading">1. 進入系統</h3>
                            <p>
                                開啟系統首頁後，畫面會顯示教室總覽；左側選單可切換要借用的教室。
                            </p>
                            <a
                                :href="selectRoomImg"
                                target="_blank"
                                rel="noopener"
                                class="guide-image"
                            >
                                <img
                                    :src="selectRoomImg"
                                    alt="選擇教室"
                                    loading="lazy"
                                />
                            </a>
                        </section>

                        <section id="room-date" class="guide-section">
                            <h3 class="guide-heading">2. 選擇教室與日期</h3>
                            <ul class="guide-list">
                                <li>先選擇欲借用的教室</li>
                                <li>再選擇借用日期</li>
                                <li>
                                    系統會依照課表、既有借用與可借用規則顯示可選時段
                                </li>
                            </ul>
                            <p class="mt-3">
                                若日期為不可借用日或時段已被占用，對應時段將無法勾選。
                            </p>
                        </section>

                        <section id="slots" class="guide-section">
                            <h3 class="guide-heading">3. 選擇借用節數</h3>
                            <ul class="guide-list">
                                <li>
                                    於時段區塊勾選要借用的節數，按住拖曳可連續選取
                                </li>
                                <li>
                                    可一次選擇多個連續或不連續節數，也可跨日選取
                                </li>
                                <li>
                                    右側「已選取時段」會依日期列出所選節次，選好後按「填寫申請表單」；若不符合借用規則，會直接顯示提示且無法繼續
                                </li>
                            </ul>
                            <a
                                :href="selectSlotsImg"
                                target="_blank"
                                rel="noopener"
                                class="guide-image"
                            >
                                <img
                                    :src="selectSlotsImg"
                                    alt="選擇借用節數"
                                    loading="lazy"
                                />
                            </a>
                        </section>

                        <section id="form" class="guide-section">
                            <h3 class="guide-heading">4. 填寫申請表單</h3>
                            <p>
                                先閱讀「借用須知」並按「確認並繼續」，再填寫以下資訊後送出（標
                                <span class="text-red-500">*</span> 為必填）：
                            </p>
                            <dl
                                class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 text-sm"
                            >
                                <template
                                    v-for="field in FORM_FIELDS"
                                    :key="field.label"
                                >
                                    <dt class="font-semibold text-gray-700">
                                        {{ field.label }}
                                        <span
                                            v-if="field.required"
                                            class="text-red-500"
                                            >*</span
                                        >
                                    </dt>
                                    <dd class="text-gray-500">
                                        {{ field.note || '—' }}
                                    </dd>
                                </template>
                            </dl>
                            <p class="mt-3">
                                表單上方會列出所有借用日期與節數。欄位有誤時會直接標示在該欄位下方；送出失敗（例如時段剛被他人申請）時表單不會關閉，修正後可再次送出。
                            </p>
                            <a
                                :href="bookingFormImg"
                                target="_blank"
                                rel="noopener"
                                class="guide-image"
                            >
                                <img
                                    :src="bookingFormImg"
                                    alt="填寫申請表單"
                                    loading="lazy"
                                />
                            </a>
                        </section>

                        <section id="status" class="guide-section">
                            <h3 class="guide-heading">5. 送出後狀態</h3>
                            <ul class="guide-list">
                                <li>
                                    送出後，申請狀態為「待審核」，並會收到「申請已送出」的通知信
                                </li>
                                <li>
                                    審核完成後，會依結果更新為「已核准」或「已駁回」，並收到審核結果通知信（駁回時會附上原因）
                                </li>
                                <li>
                                    若申請者主動取消，狀態會更新為「已取消」
                                </li>
                            </ul>
                        </section>

                        <section id="cancel" class="guide-section">
                            <h3 class="guide-heading">6. 取消申請</h3>
                            <ul class="guide-list">
                                <li>
                                    點「申請已送出」通知信中的「取消申請」按鈕（簽章安全連結，7
                                    天內有效）
                                </li>
                                <li>
                                    僅能取消仍在「待審核」的申請；已審核的申請請聯繫管理員
                                </li>
                                <li>取消後將釋放原先占用的時段</li>
                            </ul>
                        </section>

                        <section id="notes" class="guide-section">
                            <h3 class="guide-heading">常見注意事項</h3>
                            <ul class="guide-list">
                                <li>
                                    請確認填寫的聯絡資訊正確，避免通知無法送達
                                </li>
                                <li>
                                    同一時段若已被他人借用，系統會阻擋重複申請
                                </li>
                                <li>
                                    若系統顯示無可借用時段，請改選日期或其他教室
                                </li>
                                <li>停權中的學號無法送出新的申請</li>
                            </ul>

                            <!-- 目前的借用規則（後台「系統設定」） -->
                            <div
                                class="mt-5 border-l-4 border-amber-400 bg-amber-50 px-4 py-3"
                            >
                                <p
                                    class="mb-1 text-sm font-bold text-amber-800"
                                >
                                    目前的借用規則
                                </p>
                                <ul class="space-y-0.5 text-sm text-amber-700">
                                    <li v-for="rule in ruleLines" :key="rule">
                                        {{ rule }}
                                    </li>
                                </ul>
                            </div>
                        </section>
                    </article>
                </div>
            </div>
        </template>
    </AppLayout>
</template>

<script setup lang="ts">
/**
 * Guide - 使用導覽（站內頁面）
 *
 * 版面與首頁相同（AppLayout＋深色左側邊欄＋標題列）；左側邊欄為目錄，
 * 會標示目前閱讀到的段落。內容同 docs/user-guide.md，並顯示後台設定的借用規則。
 */
import { API_ENDPOINTS } from '@/constants';
import { AppLayout, SidebarBase } from '@/layouts';
import type { BookingRules } from '@/types';
import logoImg from '@img/2339815.jpg';
import buildingBg from '@img/building-g3.png';
import bookingFormImg from '@img/guide/booking-form.png';
import selectRoomImg from '@img/guide/select-room.png';
import selectSlotsImg from '@img/guide/select-slots.png';
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    bookingRules: BookingRules;
}>();

const appVersion = __APP_VERSION__;

const STEPS = ['教室選擇', '節數選擇', '填寫表單'];

const SECTIONS = [
    { id: 'flow', title: '借用流程' },
    { id: 'permissions', title: '適用對象與權限' },
    { id: 'enter', title: '1. 進入系統' },
    { id: 'room-date', title: '2. 選擇教室與日期' },
    { id: 'slots', title: '3. 選擇借用節數' },
    { id: 'form', title: '4. 填寫申請表單' },
    { id: 'status', title: '5. 送出後狀態' },
    { id: 'cancel', title: '6. 取消申請' },
    { id: 'notes', title: '常見注意事項' },
];

const FORM_FIELDS = [
    { label: '姓名', required: true, note: '' },
    { label: '學號/員工編號', required: true, note: '英文與數字，最多 8 碼' },
    { label: 'Email', required: true, note: '審核結果會寄到這裡' },
    { label: '電話', required: true, note: '可含連字號，最多 10 碼數字' },
    { label: '科系', required: false, note: '' },
    { label: '指導老師', required: true, note: '' },
    { label: '借用事由', required: true, note: '' },
];

/** 借用規則（0 表示不限制） */
const ruleLines = computed(() => {
    const rules = props.bookingRules;
    return [
        rules.min_advance_days > 0
            ? `需於使用日前 ${rules.min_advance_days} 天提出申請`
            : '當天也可申請',
        rules.max_days === 1
            ? '一筆申請只能選同一天（不可跨日）'
            : rules.max_days > 0
              ? `一筆申請最多 ${rules.max_days} 天`
              : '一筆申請不限天數',
        rules.max_slots > 0
            ? `一筆申請最多 ${rules.max_slots} 節（跨日合計）`
            : '一筆申請不限節數',
    ];
});

// ── 目錄：點擊捲動到段落，並標示目前閱讀到的段落 ──
const scrollRoot = ref<HTMLElement | null>(null);
const activeId = ref(SECTIONS[0].id);

const scrollToSection = (id: string) => {
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
    activeId.value = id;
};

let observer: IntersectionObserver | null = null;
onMounted(() => {
    observer = new IntersectionObserver(
        (entries) => {
            const visible = entries
                .filter((entry) => entry.isIntersecting)
                .sort(
                    (a, b) =>
                        a.boundingClientRect.top - b.boundingClientRect.top,
                );
            if (visible[0]) activeId.value = visible[0].target.id;
        },
        { root: scrollRoot.value, rootMargin: '0px 0px -65% 0px' },
    );
    for (const section of SECTIONS) {
        const element = document.getElementById(section.id);
        if (element) observer.observe(element);
    }
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<style scoped>
/* 段落之間以分隔線區隔，不用卡片 */
.guide-section {
    scroll-margin-top: 1.5rem;
}

.guide-section + .guide-section {
    margin-top: 2.5rem;
    border-top: 1px solid var(--color-gray-200, #e5e7eb);
    padding-top: 2.5rem;
}

.guide-heading {
    margin-bottom: 0.875rem;
    font-size: 1.125rem;
    font-weight: 700;
    color: var(--color-gray-800, #1f2937);
}

.guide-list {
    list-style: disc;
    padding-left: 1.25rem;
}

.guide-list > li + li {
    margin-top: 0.375rem;
}

.guide-image {
    display: block;
    margin-top: 1.25rem;
    overflow: hidden;
    border: 1px solid var(--color-gray-200, #e5e7eb);
    border-radius: 0.75rem;
}

.guide-image img {
    width: 100%;
}
</style>
