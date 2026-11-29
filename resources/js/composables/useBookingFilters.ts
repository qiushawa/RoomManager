import { fetchBookings } from '@/api/adminBookings';
import type {
    BookingQuickFlag,
    BookingStatusFilter,
    BookingWorkspaceFilters,
} from '@/types';
import { useDebounceFn } from '@vueuse/core';
import { computed, reactive, watch } from 'vue';

/**
 * 審核工作區的篩選狀態：狀態頁籤、關鍵字、館別、使用日期與待辦快速篩選。
 * 任一條件變動即重新載入列表；關鍵字輸入以 debounce 避免每個字都送出請求。
 */
export function useBookingFilters(
    listRoute: string,
    source: () => BookingWorkspaceFilters,
) {
    const filters = reactive<BookingWorkspaceFilters>({ ...source() });

    // 以伺服器回傳的篩選為準；關鍵字除外，避免請求回來時覆蓋使用者仍在輸入的內容
    watch(source, ({ status, building, flag, date }) =>
        Object.assign(filters, { status, building, flag, date }),
    );

    const reload = () => fetchBookings(listRoute, filters);
    const debouncedReload = useDebounceFn(reload, 300);

    const setStatus = (status: BookingStatusFilter) => {
        filters.status = status;
        filters.flag = '';
        reload();
    };

    const setBuilding = (building: string) => {
        filters.building = building;
        reload();
    };

    const setDate = (date: string) => {
        filters.date = date;
        reload();
    };

    const setSearch = (search: string) => {
        filters.search = search;
        debouncedReload();
    };

    const applyQuickFilter = (next: {
        status: BookingStatusFilter;
        flag: BookingQuickFlag;
    }) => {
        const isSame =
            filters.status === next.status && filters.flag === next.flag;
        filters.status = next.status;
        // 再點一次同一個快速篩選即取消旗標，回到該狀態的完整列表
        filters.flag = isSame ? '' : next.flag;
        reload();
    };

    const clearFlag = () => {
        filters.flag = '';
        reload();
    };

    const hasNarrowingFilters = computed(() =>
        Boolean(
            filters.search || filters.building || filters.flag || filters.date,
        ),
    );

    const resetNarrowingFilters = () => {
        filters.search = '';
        filters.building = '';
        filters.flag = '';
        filters.date = '';
        reload();
    };

    return {
        filters,
        setStatus,
        setBuilding,
        setDate,
        setSearch,
        applyQuickFilter,
        clearFlag,
        hasNarrowingFilters,
        resetNarrowingFilters,
    };
}
