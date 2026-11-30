import type { RecordLink } from '@/types';
import { recordLinkUrl } from '@/utils/recordLinks';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/**
 * 從節次表點選佔用格開啟紀錄：
 * - 只有一筆 → 直接開啟；多筆 → 由 RecordLinkPicker 讓管理員選
 * - openInPage 回傳 true 表示已在本頁開啟（例如同頁的詳情視窗），否則前往紀錄所在頁面
 */
export function useRecordLinks(
    openInPage: (link: RecordLink) => boolean | Promise<boolean>,
) {
    const choices = ref<RecordLink[]>([]);

    const go = async (link: RecordLink) => {
        choices.value = [];
        if (await openInPage(link)) return;
        router.visit(recordLinkUrl(link));
    };

    const open = (links: RecordLink[]) => {
        if (links.length === 1) void go(links[0]);
        else if (links.length > 1) choices.value = links;
    };

    return {
        choices,
        open,
        choose: go,
        close: () => (choices.value = []),
    };
}
