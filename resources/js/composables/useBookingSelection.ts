import type { AdminBookingItem } from '@/types';
import { computed, ref, watch, type Ref } from 'vue';

/**
 * 列表多選狀態（批次核准用）。
 * 只有「待審核且無衝突」的申請可被選取；有衝突的仍須在抽屜中逐筆確認。
 * 列表重新載入後，自動移除已不在列表或不再可選的項目。
 */
export function useBookingSelection(items: Ref<AdminBookingItem[]>) {
    const selectedIds = ref<Set<number>>(new Set());

    const isSelectable = (booking: AdminBookingItem) =>
        booking.status_enum === 'pending' && booking.conflicts.length === 0;

    const selectableIds = computed(() =>
        items.value.filter(isSelectable).map((booking) => booking.id),
    );

    watch(selectableIds, (ids) => {
        const allowed = new Set(ids);
        const next = new Set(
            [...selectedIds.value].filter((id) => allowed.has(id)),
        );
        if (next.size !== selectedIds.value.size) selectedIds.value = next;
    });

    const isSelected = (id: number) => selectedIds.value.has(id);

    const toggle = (id: number) => {
        const next = new Set(selectedIds.value);
        if (next.has(id)) next.delete(id);
        else next.add(id);
        selectedIds.value = next;
    };

    const allSelected = computed(
        () =>
            selectableIds.value.length > 0 &&
            selectableIds.value.every((id) => selectedIds.value.has(id)),
    );

    const toggleAll = () => {
        selectedIds.value = allSelected.value
            ? new Set()
            : new Set(selectableIds.value);
    };

    const clear = () => {
        selectedIds.value = new Set();
    };

    return {
        selectedIds: computed(() => [...selectedIds.value]),
        count: computed(() => selectedIds.value.size),
        hasSelectable: computed(() => selectableIds.value.length > 0),
        allSelected,
        isSelectable,
        isSelected,
        toggle,
        toggleAll,
        clear,
    };
}
