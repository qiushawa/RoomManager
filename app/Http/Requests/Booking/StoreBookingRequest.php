<?php

namespace App\Http\Requests\Booking;

use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 電話允許輸入空白、連字號與括號（例如 0912-345-678），儲存前只留數字（欄位長度 10）。
     */
    protected function prepareForValidation(): void
    {
        $phone = $this->input('applicant.phone');
        if (is_string($phone)) {
            $applicant = $this->input('applicant');
            $applicant['phone'] = preg_replace('/[\s\-()]/', '', $phone);
            $this->merge(['applicant' => $applicant]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'classroom_id' => 'required|exists:classrooms,id',
            'classroom_code' => 'required|string',
            'date' => 'nullable|date|required_without:selections',
            'time_slot_ids' => 'nullable|array|min:1|required_with:date',
            'time_slot_ids.*' => 'exists:time_slots,id',
            'selections' => 'nullable|array|min:1|required_without:date',
            'selections.*.date' => 'required|date',
            'selections.*.time_slot_ids' => 'required|array|min:1',
            'selections.*.time_slot_ids.*' => 'exists:time_slots,id',
            'applicant.name' => 'required|string|max:50',
            'applicant.identity_code' => ['required', 'string', 'max:8', 'regex:/^[A-Za-z0-9]+$/'],
            'applicant.email' => 'required|email|max:255',
            // 與前台表單一致：電話、事由必填（已去除分隔符號，只剩數字）
            'applicant.phone' => ['required', 'string', 'regex:/^[0-9]{1,10}$/'],
            'applicant.department' => 'nullable|string|max:50',
            'applicant.teacher' => 'required|string|max:50',
            'applicant.reason' => 'required|string|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'applicant.name.required' => '請填寫姓名。',
            'applicant.identity_code.required' => '請填寫學號/員工編號。',
            'applicant.identity_code.max' => '學號/員工編號最多 8 碼。',
            'applicant.email.required' => '請填寫 Email。',
            'applicant.email.email' => 'Email 格式不正確。',
            'applicant.phone.required' => '請填寫聯絡電話。',
            'applicant.phone.regex' => '電話請填數字（可含連字號），最多 10 碼。',
            'applicant.reason.required' => '請填寫借用事由。',
            'applicant.teacher.required' => '請填寫指導老師。',
            'applicant.identity_code.regex' => '學號/員工編號僅可輸入英文與數字。',
        ];
    }
}
