import {
    deleteLongTermRecord,
    fetchLongTermRecords,
} from '@/api/longTermBorrowing';
import type {
    LongTermRecord,
    LongTermRecordFilters,
    LongTermRecordMutationResult,
} from '@/types';
import { useDebounceFn } from '@vueuse/core';
import { computed, reactive, ref, watch } from 'vue';

/**
 * 長期借用紀錄：篩選、載入與刪除（修改由 useLongTermRecordEdit 負責）。
 * 以 JSON 端點載入，切換篩選不會重新整理整頁，因此不影響「手動新增」頁籤的草稿狀態。
 */
export function useLongTermRecords() {
    const filters = reactive<LongTermRecordFilters>({
        status: '',
        kind: '',
        building: '',
        search: '',
    });
    const records = ref<LongTermRecord[]>([]);
    const loading = ref(false);
    const loaded = ref(false);
    const error = ref('');
    /** 正在儲存或刪除的紀錄 key */
    const busyKey = ref<string | null>(null);

    let controller: AbortController | null = null;

    const load = async () => {
        controller?.abort();
        controller = new AbortController();
        loading.value = true;
        error.value = '';
        try {
            const data = await fetchLongTermRecords(filters, controller.signal);
            records.value = data.records;
            loaded.value = true;
        } catch (e: unknown) {
            const err = e as {
                name?: string;
                code?: string;
                response?: { data?: { message?: string } };
            };
            if (err?.name === 'CanceledError' || err?.code === 'ERR_CANCELED')
                return;
            error.value =
                err?.response?.data?.message || '無法載入長期借用紀錄。';
        } finally {
            loading.value = false;
        }
    };

    const debouncedLoad = useDebounceFn(load, 300);

    watch(
        () => [filters.status, filters.kind, filters.building],
        () => load(),
    );
    watch(
        () => filters.search,
        () => debouncedLoad(),
    );

    const mutate = async (
        record: LongTermRecord,
        action: () => Promise<LongTermRecordMutationResult>,
    ) => {
        if (busyKey.value)
            return { ok: false, message: '' } as LongTermRecordMutationResult;
        busyKey.value = record.key;
        try {
            const result = await action();
            if (result.ok) await load();
            return result;
        } finally {
            busyKey.value = null;
        }
    };

    const remove = (record: LongTermRecord) =>
        mutate(record, () => deleteLongTermRecord(record.schedule_ids));

    const counts = computed(() => ({
        manual: records.value.filter((record) => record.kind === 'manual')
            .length,
        import: records.value.filter((record) => record.kind === 'import')
            .length,
    }));

    const hasNarrowingFilters = computed(() =>
        Boolean(
            filters.status ||
            filters.kind ||
            filters.building ||
            filters.search,
        ),
    );

    const resetFilters = () => {
        Object.assign(filters, {
            status: '',
            kind: '',
            building: '',
            search: '',
        });
    };

    return {
        filters,
        records,
        loading,
        loaded,
        error,
        busyKey,
        counts,
        hasNarrowingFilters,
        load,
        remove,
        resetFilters,
    };
}
