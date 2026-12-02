<template>
    <div>
        <div class="admin-page-container">
            <TodoStatusBar
                v-if="summary"
                :summary="summary"
                :filters="filters"
                @select="applyQuickFilter"
            />

            <div
                v-if="errorMessage"
                class="flex items-center gap-2 rounded-[6px] border px-3 py-2 text-[0.8125rem]"
                :class="TONE_CLASSES.danger"
                role="alert"
            >
                <TriangleAlert
                    class="h-3.5 w-3.5 shrink-0"
                    aria-hidden="true"
                />
                <span class="flex-1">{{ errorMessage }}</span>
                <button
                    type="button"
                    class="text-xs underline-offset-2 hover:underline"
                    @click="dismissedError = errorMessage"
                >
                    關閉
                </button>
            </div>

            <p
                v-if="notice"
                class="flex items-center gap-2 rounded-[6px] border px-3 py-2 text-[0.8125rem]"
                :class="TONE_CLASSES.success"
                role="status"
            >
                <Check class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span class="flex-1">{{ notice }}</span>
                <button
                    type="button"
                    class="text-xs underline-offset-2 hover:underline"
                    @click="notice = ''"
                >
                    關閉
                </button>
            </p>

            <section class="admin-panel overflow-hidden">
                <BookingToolbar
                    :filters="filters"
                    :tabs="tabs"
                    :buildings="buildings"
                    @update:status="setStatus"
                    @update:building="setBuilding"
                    @update:date="setDate"
                    @update:search="setSearch"
                    @clear-flag="clearFlag"
                />

                <!-- 批次操作列：選取後出現，取代舊版「自動審核」 -->
                <div
                    v-if="selection.count.value > 0"
                    class="flex items-center gap-3 border-b border-a-border bg-a-surface-2 px-3 py-1.5 text-[0.8125rem]"
                >
                    <span class="text-a-text-2"
                        >已選
                        <span class="admin-num font-medium text-a-text">{{
                            selection.count.value
                        }}</span>
                        筆</span
                    >
                    <button
                        type="button"
                        class="text-xs text-a-text-muted hover:text-a-text-body"
                        @click="selection.clear"
                    >
                        取消選取
                    </button>
                    <button
                        type="button"
                        class="admin-btn admin-btn--primary ml-auto"
                        :disabled="review.batchProcessing.value"
                        @click="approveSelected"
                    >
                        <LoaderCircle
                            v-if="review.batchProcessing.value"
                            class="h-3.5 w-3.5 animate-spin"
                            aria-hidden="true"
                        />
                        通過所選
                    </button>
                </div>

                <BookingTable
                    :items="bookings.data"
                    :selected-id="drawer.selectedId.value"
                    :processing-id="review.processingId.value"
                    :selectable="selection.hasSelectable.value"
                    :selected-ids="selection.selectedIds.value"
                    :all-selected="selection.allSelected.value"
                    :empty-text="emptyText"
                    @toggle-select="selection.toggle"
                    @toggle-select-all="selection.toggleAll"
                    @open="openDrawer"
                    @approve="(booking) => approve(booking.id)"
                    @reject="(booking) => openDrawer(booking, 'reject')"
                >
                    <template v-if="hasNarrowingFilters" #empty>
                        <p class="mb-3">沒有符合篩選條件的申請</p>
                        <button
                            type="button"
                            class="admin-btn"
                            @click="resetNarrowingFilters"
                        >
                            清除篩選
                        </button>
                    </template>
                </BookingTable>

                <AdminPagination :pagination="bookings" />
            </section>
        </div>

        <BookingReviewModal
            :booking="drawer.selected.value"
            :periods="periods"
            :initial-mode="drawerMode"
            :processing="
                drawer.selected.value !== null &&
                review.isProcessing(drawer.selected.value.id)
            "
            @close="drawer.close"
            @approve="approve"
            @reject="reject"
            @open-links="recordLinks.open"
        />

        <!-- 節次表同一格有多筆紀錄時選擇要開啟哪一筆 -->
        <RecordLinkPicker
            :links="recordLinks.choices.value"
            @choose="recordLinks.choose"
            @close="recordLinks.close"
        />

        <!-- 通過／不通過前的二次確認 -->
        <ConfirmDialog
            :request="confirmDialog.request.value"
            @settle="confirmDialog.settle"
        />
    </div>
</template>

<script setup lang="ts">
import { fetchAdminBooking } from '@/api/adminBookings';
import { AdminPagination } from '@/components/admin/table';
import ConfirmDialog from '@/components/admin/ui/ConfirmDialog.vue';
import RecordLinkPicker from '@/components/admin/ui/RecordLinkPicker.vue';
import { useBookingDrawer } from '@/composables/useBookingDrawer';
import { useBookingFilters } from '@/composables/useBookingFilters';
import { useBookingReview } from '@/composables/useBookingReview';
import { useBookingSelection } from '@/composables/useBookingSelection';
import { useConfirm, type ConfirmRequest } from '@/composables/useConfirm';
import { useRecordLinks } from '@/composables/useRecordLinks';
import { TONE_CLASSES, type StatusTab } from '@/constants/bookingWorkspace';
import type {
    AdminBookingItem,
    BookingWorkspaceFilters,
    BookingWorkspaceSummary,
    BuildingOption,
    PaginatedData,
    Period,
} from '@/types';
import {
    approveConfirmRequest,
    batchApproveConfirmRequest,
    rejectConfirmRequest,
} from '@/utils/bookingConfirm';
import {
    BOOKING_LINK_PARAM,
    clearLinkParam,
    readLinkParam,
} from '@/utils/recordLinks';
import { usePage } from '@inertiajs/vue3';
import { Check, LoaderCircle, TriangleAlert } from 'lucide-vue-next';
import { computed, onMounted, ref, toRef } from 'vue';
import BookingReviewModal from './BookingReviewModal.vue';
import BookingTable from './BookingTable.vue';
import BookingToolbar from './BookingToolbar.vue';
import TodoStatusBar from './TodoStatusBar.vue';

/**
 * 審核工作區：只負責把資料與 composable 接到子元件，本身不含業務邏輯。
 */
const props = withDefaults(
    defineProps<{
        /** 列表路由，例如 '/admin/dashboard' */
        listRoute: string;
        bookings: PaginatedData<AdminBookingItem>;
        filters: BookingWorkspaceFilters;
        buildings: BuildingOption[];
        /** 節次表用的時段（含上課時間） */
        periods: Period[];
        tabs: StatusTab[];
        summary?: BookingWorkspaceSummary | null;
        emptyText?: string;
    }>(),
    { summary: null, emptyText: '目前沒有申請' },
);

const {
    filters,
    setStatus,
    setBuilding,
    setDate,
    setSearch,
    applyQuickFilter,
    clearFlag,
    hasNarrowingFilters,
    resetNarrowingFilters,
} = useBookingFilters(props.listRoute, () => props.filters);

const review = useBookingReview();
const items = computed(() => props.bookings.data);
const drawer = useBookingDrawer(items);
const selection = useBookingSelection(items);
const notice = ref('');
const drawerMode = ref<'review' | 'reject'>('review');

const openDrawer = (
    booking: AdminBookingItem,
    mode: 'review' | 'reject' = 'review',
) => {
    drawerMode.value = mode;
    drawer.open(booking);
};

const closeDrawerIfShowing = (bookingId: number) => {
    if (drawer.selectedId.value === bookingId) drawer.close();
};

const confirmDialog = useConfirm();

/** 從列表或伺服器取得單筆申請並開啟詳情（不在目前列表中的申請也能開） */
const openBookingById = async (bookingId: number): Promise<boolean> => {
    const listed = props.bookings.data.find((item) => item.id === bookingId);
    try {
        openDrawer(listed ?? (await fetchAdminBooking(bookingId)));
    } catch {
        notice.value = '找不到這筆申請，可能已被刪除。';
    }
    return true;
};

// 短期申請在本頁開啟；長期借用前往長期借用紀錄
const recordLinks = useRecordLinks((link) =>
    link.kind === 'booking' ? openBookingById(link.id) : false,
);

onMounted(() => {
    const bookingId = readLinkParam(BOOKING_LINK_PARAM);
    if (!bookingId) return;
    clearLinkParam(BOOKING_LINK_PARAM);
    void openBookingById(bookingId);
});

const findBooking = (bookingId: number): AdminBookingItem | null =>
    props.bookings.data.find((item) => item.id === bookingId) ??
    (drawer.selected.value?.id === bookingId ? drawer.selected.value : null);

/** 所有通過／不通過都先經過確認；找不到資料時不送出 */
const confirmFor = async (
    bookingId: number,
    build: (booking: AdminBookingItem) => ConfirmRequest,
) => {
    const booking = findBooking(bookingId);
    return booking ? confirmDialog.confirm(build(booking)) : false;
};

const approve = async (bookingId: number) => {
    if (!(await confirmFor(bookingId, approveConfirmRequest))) return;
    if (await review.approve(bookingId)) closeDrawerIfShowing(bookingId);
};

const approveSelected = async () => {
    const ids = [...selection.selectedIds.value];
    if (!ids.length) return;
    if (!(await confirmDialog.confirm(batchApproveConfirmRequest(ids.length))))
        return;
    notice.value = '';
    dismissedError.value = '';
    if (await review.approveMany(ids)) {
        selection.clear();
        // 部分失敗時後端以 flash error 說明，這裡只在全部成功時顯示
        if (!flashError.value)
            notice.value = `已通過 ${ids.length} 筆申請，通知信將寄給申請人。`;
    }
};

const reject = async (bookingId: number, reason: string) => {
    if (
        !(await confirmFor(bookingId, (booking) =>
            rejectConfirmRequest(booking, reason),
        ))
    )
        return;
    if (await review.reject(bookingId, reason)) closeDrawerIfShowing(bookingId);
};

// 後端錯誤（例如重新通過時時段已被佔用）以單行提示顯示
const page = usePage();
const flashError = toRef(
    () => (page.props.flash?.error as string | undefined) ?? '',
);
const dismissedError = ref('');
const errorMessage = computed(() =>
    flashError.value && flashError.value !== dismissedError.value
        ? flashError.value
        : '',
);
</script>
