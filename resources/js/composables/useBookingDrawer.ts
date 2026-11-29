import type { AdminBookingItem } from '@/types';
import { computed, ref, type Ref } from 'vue';

/**
 * 申請詳情視窗的開關狀態。
 * 只記錄選取的 id，實際資料由目前列表取得，列表重新載入後抽屜內容也會同步更新；
 * 若該筆已不在列表中（例如核准後離開「待審核」頁籤），則保留最後一次的快照。
 */
export function useBookingDrawer(items: Ref<AdminBookingItem[]>) {
    const selectedId = ref<number | null>(null);
    const snapshot = ref<AdminBookingItem | null>(null);

    const selected = computed<AdminBookingItem | null>(() => {
        if (selectedId.value === null) return null;
        return (
            items.value.find((item) => item.id === selectedId.value) ??
            snapshot.value
        );
    });

    const open = (item: AdminBookingItem) => {
        selectedId.value = item.id;
        snapshot.value = item;
    };

    const close = () => {
        selectedId.value = null;
    };

    return {
        selectedId,
        selected,
        isOpen: computed(() => selectedId.value !== null),
        open,
        close,
    };
}
