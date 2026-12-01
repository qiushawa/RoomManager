import {
    approveBooking,
    batchApproveBookings,
    rejectBooking,
} from '@/api/adminBookings';
import { ref } from 'vue';

/**
 * 審核動作（通過 / 不通過）與處理中狀態。
 * 以 bookingId 記錄處理中的列，讓表格與抽屜都能顯示對應的 loading 狀態並防止重複送出。
 */
export function useBookingReview() {
    const processingId = ref<number | null>(null);

    const run = (
        bookingId: number,
        action: (callbacks: {
            onSuccess: () => void;
            onFinish: () => void;
        }) => void,
    ) =>
        new Promise<boolean>((resolve) => {
            if (processingId.value !== null) {
                resolve(false);
                return;
            }
            processingId.value = bookingId;
            let succeeded = false;
            action({
                onSuccess: () => {
                    succeeded = true;
                },
                onFinish: () => {
                    processingId.value = null;
                    resolve(succeeded);
                },
            });
        });

    const approve = (bookingId: number) =>
        run(bookingId, (cb) => approveBooking(bookingId, cb));

    const reject = (bookingId: number, reason: string) =>
        run(bookingId, (cb) => rejectBooking(bookingId, reason, cb));

    const isProcessing = (bookingId: number) =>
        processingId.value === bookingId;

    const batchProcessing = ref(false);

    const approveMany = (bookingIds: number[]) =>
        new Promise<boolean>((resolve) => {
            if (batchProcessing.value || bookingIds.length === 0) {
                resolve(false);
                return;
            }
            batchProcessing.value = true;
            let succeeded = false;
            batchApproveBookings(bookingIds, {
                onSuccess: () => {
                    succeeded = true;
                },
                onFinish: () => {
                    batchProcessing.value = false;
                    resolve(succeeded);
                },
            });
        });

    return {
        processingId,
        batchProcessing,
        approve,
        approveMany,
        reject,
        isProcessing,
    };
}
