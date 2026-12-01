import { ref } from 'vue';

export interface ConfirmRequest {
    title: string;
    /** 摘要欄位，例如申請人、教室、日期 */
    details?: Array<{ label: string; value: string }>;
    /** 需特別注意的事項（以警示色顯示），例如有衝突仍要通過 */
    warning?: string;
    /** 補充說明，例如「將寄信通知申請人」 */
    message?: string;
    confirmLabel: string;
    tone?: 'primary' | 'danger';
}

/**
 * 二次確認：confirm() 開啟 ConfirmDialog，使用者按下確認回傳 true，取消回傳 false。
 * 同時只會有一個確認視窗；開新的會把前一個視為取消。
 */
export function useConfirm() {
    const request = ref<ConfirmRequest | null>(null);
    let resolver: ((confirmed: boolean) => void) | null = null;

    const settle = (confirmed: boolean) => {
        const resolve = resolver;
        resolver = null;
        request.value = null;
        resolve?.(confirmed);
    };

    const confirm = (next: ConfirmRequest) => {
        if (resolver) settle(false);
        request.value = next;
        return new Promise<boolean>((resolve) => {
            resolver = resolve;
        });
    };

    return { request, confirm, settle };
}
