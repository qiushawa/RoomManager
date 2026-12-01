/**
 * 預約流程相關 Composable
 * 管理步驟、模態框顯示、表單驗證等
 */

import { API_ENDPOINTS } from '@/constants';
import type {
    ApplicantForm,
    BookingRules,
    Period,
    Room,
    SelectedSlot,
    Step,
} from '@/types';
import type { ApplicantErrors, ApplicantField } from '@/utils/bookingRequest';
import {
    bookingRuleViolations,
    groupSlotsByDate,
    validateApplicant,
} from '@/utils/bookingRequest';
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

/** 預設表單值 */
const DEFAULT_FORM: ApplicantForm = {
    name: '',
    identity_code: '',
    email: '',
    phone: '',
    department: '資訊工程系',
    teacher: '',
    reason: '',
};

export interface UseBookingFlowOptions {
    getTargetRoom: () => Room | null;
    getSelectedSlots: () => SelectedSlot[];
    /** 節次（已選時段依節次排序用） */
    getPeriods?: () => Period[];
    /** 後台設定的借用規則（選取時即提示） */
    getRules?: () => BookingRules | undefined;
    onReset?: () => void;
    onSubmitSuccess?: () => void;
}

export function useBookingFlow(options: UseBookingFlowOptions) {
    const { getTargetRoom, getSelectedSlots, onReset, onSubmitSuccess } =
        options;

    // 當前步驟
    const currentStep = ref<Step>(1);

    // 模態框狀態
    const showGuidelinesModal = ref(false);
    const showBookingFormModal = ref(false);
    const showFeedbackModal = ref(false);
    const feedbackTitle = ref('');
    const feedbackMessage = ref('');
    const feedbackType = ref<'success' | 'error' | 'warning'>('success');

    const openFeedbackModal = (
        title: string,
        message: string,
        type: 'success' | 'error' | 'warning' = 'success',
    ) => {
        feedbackTitle.value = title;
        feedbackMessage.value = message;
        feedbackType.value = type;
        showFeedbackModal.value = true;
    };

    const closeFeedbackModal = () => {
        showFeedbackModal.value = false;
    };

    // 申請表單
    const applicantForm = reactive<ApplicantForm>({ ...DEFAULT_FORM });

    /** 各欄位的錯誤（前端檢查或後端回傳），顯示在欄位下方 */
    const fieldErrors = reactive<ApplicantErrors>({});
    /** 與欄位無關的送出錯誤（例如時段已被借走），顯示在表單上方 */
    const formError = ref('');
    /** 送出中：避免重複送出 */
    const processing = ref(false);

    const clearErrors = () => {
        for (const key of Object.keys(fieldErrors) as ApplicantField[]) {
            delete fieldErrors[key];
        }
        formError.value = '';
    };

    const clearFieldError = (field: ApplicantField) => {
        delete fieldErrors[field];
    };

    // 已選時段依日期分組、借用規則檢查（不符合時不能繼續）
    const slotGroups = computed(() =>
        groupSlotsByDate(getSelectedSlots(), options.getPeriods?.() ?? []),
    );
    const ruleViolations = computed(() => {
        const rules = options.getRules?.();
        return rules ? bookingRuleViolations(slotGroups.value, rules) : [];
    });

    // 重設表單
    const resetForm = () => {
        Object.assign(applicantForm, DEFAULT_FORM);
        clearErrors();
    };

    // 重設整個流程
    const resetFlow = () => {
        currentStep.value = 1;
        resetForm();
        onReset?.();
        // url
        router.visit(API_ENDPOINTS.home(), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    // 進入下一步
    const nextStep = () => {
        const slots = getSelectedSlots();

        if (slots.length === 0 || ruleViolations.value.length > 0) return;

        // 顯示借用須知
        showGuidelinesModal.value = true;
    };

    // 須知確認後
    const onGuidelinesConfirmed = () => {
        showGuidelinesModal.value = false;
        clearErrors();
        showBookingFormModal.value = true;
    };

    // 返回上一步
    const prevStep = () => {
        currentStep.value = 1;
    };

    // 提交表單：有錯誤時表單保持開啟，錯誤顯示在欄位下方或表單上方
    const submitForm = () => {
        if (processing.value) return;
        const targetRoom = getTargetRoom();
        const slots = getSelectedSlots();
        clearErrors();

        if (!targetRoom) {
            formError.value = '請先選擇教室後再送出。';
            return;
        }

        if (slots.length === 0) {
            formError.value = '請先選擇至少一個時段。';
            return;
        }

        if (ruleViolations.value.length > 0) {
            formError.value = ruleViolations.value[0];
            return;
        }

        // 驗證欄位（必填欄位與格式皆與後端一致）
        const errors = validateApplicant(applicantForm);
        if (Object.keys(errors).length > 0) {
            Object.assign(fieldErrors, errors);
            return;
        }

        const slotsByDate = new Map<string, Set<number>>();
        slots.forEach((slot) => {
            const date = slot.date;
            const slotId = Number(slot.id);
            if (!date || !Number.isFinite(slotId) || slotId <= 0) {
                return;
            }

            if (!slotsByDate.has(date)) {
                slotsByDate.set(date, new Set<number>());
            }

            slotsByDate.get(date)?.add(slotId);
        });

        const selections = Array.from(slotsByDate.entries())
            .map(([date, idSet]) => ({
                date,
                time_slot_ids: Array.from(idSet).sort((a, b) => a - b),
            }))
            .sort((a, b) => a.date.localeCompare(b.date));

        if (selections.length === 0) {
            formError.value = '請先選擇有效的借用時段。';
            return;
        }

        const firstSelection = selections[0];

        const payload = {
            classroom_id: targetRoom.id,
            classroom_code: targetRoom.code,
            // Backward compatible fields
            date: firstSelection.date,
            time_slot_ids: firstSelection.time_slot_ids,
            // New multi-date payload
            selections,
            applicant: { ...applicantForm },
        };

        router.post(API_ENDPOINTS.bookings(), payload, {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                processing.value = true;
            },
            onFinish: () => {
                processing.value = false;
            },
            onSuccess: () => {
                showBookingFormModal.value = false;
                // 保留聯絡資料方便再次申請，只清掉事由
                applicantForm.reason = '';
                onSubmitSuccess?.();
            },
            onError: (errors) => {
                // applicant.* 對應到欄位，其餘顯示在表單上方
                const others: string[] = [];
                for (const [key, message] of Object.entries(errors)) {
                    const field = key.startsWith('applicant.')
                        ? (key.slice('applicant.'.length) as ApplicantField)
                        : null;
                    if (field && field in applicantForm) {
                        fieldErrors[field] = message;
                    } else {
                        others.push(message);
                    }
                }
                formError.value =
                    others[0] ??
                    (Object.keys(fieldErrors).length
                        ? '請修正標示的欄位後再送出。'
                        : '送出失敗，請稍後再試');
            },
        });
    };

    return {
        currentStep,
        showGuidelinesModal,
        showBookingFormModal,
        showFeedbackModal,
        feedbackTitle,
        feedbackMessage,
        feedbackType,
        applicantForm,
        fieldErrors,
        formError,
        processing,
        slotGroups,
        ruleViolations,
        clearFieldError,
        resetForm,
        resetFlow,
        closeFeedbackModal,
        openFeedbackModal,
        nextStep,
        prevStep,
        onGuidelinesConfirmed,
        submitForm,
    };
}
