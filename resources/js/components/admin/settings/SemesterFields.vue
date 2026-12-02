<template>
    <!-- 學年｜學期｜起訖日期（新增、修改學期與匯入時新增學期共用） -->
    <div class="flex flex-wrap items-center gap-1.5">
        <label :for="`${idPrefix}-year`" class="sr-only">學年</label>
        <input
            :id="`${idPrefix}-year`"
            v-model.number="academicYear"
            type="number"
            min="1"
            max="999"
            inputmode="numeric"
            class="admin-control admin-num w-16 px-2"
            :disabled="disabled || lockTerm"
            :aria-invalid="Boolean(errors.academic_year)"
        />
        <span class="text-[0.8125rem] text-a-text-muted">學年</span>
        <label :for="`${idPrefix}-term`" class="sr-only">學期</label>
        <select
            :id="`${idPrefix}-term`"
            v-model.number="semester"
            class="admin-control pr-7 pl-2"
            :disabled="disabled || lockTerm"
            :aria-invalid="Boolean(errors.semester)"
        >
            <option :value="1">上學期</option>
            <option :value="2">下學期</option>
        </select>
        <label :for="`${idPrefix}-start`" class="sr-only">開始日期</label>
        <input
            :id="`${idPrefix}-start`"
            v-model="startDate"
            type="date"
            class="admin-control admin-num px-2"
            :disabled="disabled"
            :aria-invalid="Boolean(errors.start_date)"
        />
        <span class="text-a-text-dim">–</span>
        <label :for="`${idPrefix}-end`" class="sr-only">結束日期</label>
        <input
            :id="`${idPrefix}-end`"
            v-model="endDate"
            type="date"
            :min="startDate || undefined"
            class="admin-control admin-num px-2"
            :disabled="disabled"
            :aria-invalid="Boolean(errors.end_date)"
        />
        <slot />
    </div>
</template>

<script setup lang="ts">
withDefaults(
    defineProps<{
        idPrefix: string;
        errors?: Partial<
            Record<
                'academic_year' | 'semester' | 'start_date' | 'end_date',
                string
            >
        >;
        disabled?: boolean;
        /** 學年學期固定（匯入時新增：學期由匯入條件決定） */
        lockTerm?: boolean;
    }>(),
    { errors: () => ({}), disabled: false, lockTerm: false },
);

const academicYear = defineModel<number | null>('academicYear', {
    required: true,
});
const semester = defineModel<1 | 2>('semester', { required: true });
const startDate = defineModel<string>('startDate', { required: true });
const endDate = defineModel<string>('endDate', { required: true });
</script>
