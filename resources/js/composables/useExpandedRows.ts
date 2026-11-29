import { ref } from 'vue';

/**
 * 表格列的展開／收合狀態（純畫面狀態，不影響資料）。
 * 跨日借用以一列主列呈現，展開時列出每日明細。
 * 預設全部展開；只記錄被使用者切換過的列，新載入的資料也會維持預設。
 */
export function useExpandedRows<K extends string | number>(
    defaultExpanded = true,
) {
    const toggled = ref(new Set<K>()) as { value: Set<K> };

    const isExpanded = (key: K) => toggled.value.has(key) !== defaultExpanded;

    const toggleExpanded = (key: K) => {
        const next = new Set(toggled.value);
        if (next.has(key)) next.delete(key);
        else next.add(key);
        toggled.value = next;
    };

    return { isExpanded, toggleExpanded };
}
