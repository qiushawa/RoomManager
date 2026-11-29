import { withBase } from '@/utils/appBase';
import { onMounted, onUnmounted, ref } from 'vue';

export interface AdminNotificationItem {
    id: number;
    date: string;
    date_summary?: string;
    is_multi_day?: boolean;
    created_at: string;
    borrower_name: string;
    classroom_code: string;
    time_slots: string[];
}

const POLL_INTERVAL_MS = 30_000;

/**
 * 待審核通知：定期輪詢待審核數量與最新申請。
 */
export function useAdminNotifications() {
    const count = ref(0);
    const items = ref<AdminNotificationItem[]>([]);

    async function refresh() {
        try {
            const res = await window.axios.get(
                withBase('/admin/notifications'),
            );
            count.value = res.data.count;
            items.value = res.data.items;
        } catch {
            // 靜默失敗：通知為輔助資訊，不影響主要操作
        }
    }

    let timer: ReturnType<typeof setInterval> | undefined;

    onMounted(() => {
        refresh();
        timer = setInterval(refresh, POLL_INTERVAL_MS);
    });

    onUnmounted(() => clearInterval(timer));

    return { count, items, refresh };
}
