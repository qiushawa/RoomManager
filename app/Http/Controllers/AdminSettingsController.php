<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Services\Mail\MailPreview;
use App\Services\Mail\MailTemplates;
use App\Services\SystemSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdminSettingsController extends Controller
{
    public function settings(SystemSettings $settings)
    {
        return Inertia::render('Admin/Settings', [
            'systemSettings' => [
                'admin_emails' => $settings->adminNotificationEmails(),
                'booking_rules' => $settings->bookingRules(),
                'blacklist_default' => $settings->blacklistDefault(),
                'buildings' => $settings->buildings(),
                'mail_templates' => $settings->mailTemplates(),
                'mail_format' => $settings->mailFormat(),
            ],
            // 系統郵件編輯用：預設內容（還原用）、可用代碼與日期格式
            'mailMeta' => [
                'defaults' => MailTemplates::defaults(),
                'placeholders' => collect(MailTemplates::PLACEHOLDERS)
                    ->map(fn (string $label, string $code) => ['code' => $code, 'label' => $label])
                    ->values(),
                'date_formats' => collect(MailTemplates::DATE_FORMATS)
                    ->map(fn (string $example, string $value) => ['value' => $value, 'example' => $example])
                    ->values(),
            ],
            'currentSemester' => Semester::findByDate(now())?->display_name,
            'semesters' => Semester::query()
                ->orderByDesc('start_date')
                ->get()
                ->map(fn ($semester) => [
                    'id' => $semester->id,
                    'academic_year' => $semester->academic_year,
                    'semester' => $semester->semester,
                    'display_name' => $semester->display_name,
                    'start_date' => $semester->start_date?->format('Y-m-d'),
                    'end_date' => $semester->end_date?->format('Y-m-d'),
                ])
                ->values(),
        ]);
    }

    public function storeSemester(Request $request)
    {
        $errors = $this->saveSemester($this->validateSemester($request));

        if ($errors) {
            return back()->withErrors($errors);
        }

        return back()->with('success', '學期資料已新增。');
    }

    public function updateSemester(Request $request, Semester $semester)
    {
        $errors = $this->saveSemester($this->validateSemester($request), $semester);

        if ($errors) {
            return back()->withErrors($errors);
        }

        return back()->with('success', '學期資料已更新。');
    }

    private function validateSemester(Request $request): array
    {
        return $request->validate([
            'academic_year' => ['required', 'integer', 'min:1', 'max:999'],
            'semester' => ['required', 'integer', 'in:1,2'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ], [
            'academic_year.required' => '請填寫學年。',
            'start_date.required' => '請填寫開始日期。',
            'end_date.required' => '請填寫結束日期。',
            'end_date.after_or_equal' => '結束日期須為開始日期或之後。',
        ]);
    }

    /**
     * 新增或修改學期（修改時排除自己）。檢查與寫入需序列化：
     * 同時寫入日期重疊的學期時，後到的請求要能看到前一筆。
     *
     * @return array<string, string> 錯誤訊息；空陣列表示成功
     */
    private function saveSemester(array $validated, ?Semester $semester = null): array
    {
        return Cache::lock('admin:semesters:write', 10)->block(5, function () use ($validated, $semester): array {
            $others = fn () => Semester::query()
                ->when($semester, fn ($query) => $query->whereKeyNot($semester->getKey()));

            $existsSameTerm = $others()
                ->where('academic_year', $validated['academic_year'])
                ->where('semester', $validated['semester'])
                ->exists();
            if ($existsSameTerm) {
                return ['semester' => '相同學年與學期已存在。'];
            }

            $overlaps = $others()
                ->where('start_date', '<=', $validated['end_date'])
                ->where('end_date', '>=', $validated['start_date'])
                ->exists();
            if ($overlaps) {
                return ['start_date' => '日期區間與既有學期重疊，請調整起訖日期。'];
            }

            try {
                $semester ? $semester->update($validated) : Semester::create($validated);
            } catch (UniqueConstraintViolationException) {
                return ['semester' => '相同學年與學期已存在。'];
            }

            return [];
        });
    }

    /**
     * 一次儲存所有系統設定（頁面只有一個儲存鈕）。全部驗證通過才寫入，避免只存到一部分。
     */
    public function update(Request $request, SystemSettings $settings)
    {
        $semesterEnd = SystemSettings::BLACKLIST_MODE_SEMESTER_END;
        $days = SystemSettings::BLACKLIST_MODE_DAYS;

        $validated = $request->validate([
            // 管理員通知信箱
            'admin_emails' => ['present', 'array', 'max:10'],
            'admin_emails.*' => ['required', 'email', 'max:255', 'distinct:ignore_case'],

            // 短期借用規則（0 表示不限制）
            'booking_rules.min_advance_days' => ['required', 'integer', 'min:0', 'max:365'],
            'booking_rules.max_days' => ['required', 'integer', 'min:0', 'max:365'],
            'booking_rules.max_slots' => ['required', 'integer', 'min:0', 'max:500'],

            // 黑名單預設停權時間
            'blacklist_default.mode' => ['required', "in:{$semesterEnd},{$days}"],
            'blacklist_default.days' => ["required_if:blacklist_default.mode,{$days}", 'nullable', 'integer', 'min:1', 'max:3650'],

            // 館別清單：代號第 1 碼為校區（英文字母），其後為館別代碼，例如 BGC
            'buildings' => ['required', 'array', 'min:1', 'max:50'],
            'buildings.*.code' => ['required', 'string', 'min:2', 'max:10', 'regex:/^[A-Za-z][A-Za-z0-9]+$/', 'distinct:ignore_case'],
            'buildings.*.label' => ['required', 'string', 'max:50'],

            // 系統郵件（內容與格式）
            ...$this->mailRules('mail_templates.'),
            'mail_format.date_format' => ['required', 'string', 'in:'.implode(',', array_keys(MailTemplates::DATE_FORMATS))],
        ], [
            'mail_templates.*.subject.required' => '請填寫郵件主旨。',
            'mail_templates.*.heading.required' => '請填寫郵件標題。',
            'mail_templates.*.*.max' => '內容過長（最多 :max 字）。',
            'admin_emails.max' => '最多設定 10 個信箱。',
            'admin_emails.*.email' => '「:input」不是有效的 Email。',
            'admin_emails.*.distinct' => 'Email 重複了。',
            'booking_rules.*.integer' => '請填寫整數。',
            'booking_rules.*.min' => '不可小於 :min。',
            'booking_rules.*.max' => '不可大於 :max。',
            'blacklist_default.days.required_if' => '請填寫停權天數。',
            'blacklist_default.days.min' => '停權天數至少 1 天。',
            'buildings.required' => '至少需要一個館別。',
            'buildings.*.code.required' => '請填寫代號。',
            'buildings.*.code.min' => '代號至少 2 碼。',
            'buildings.*.code.distinct' => '代號重複了。',
            'buildings.*.code.regex' => '代號需以英文字母開頭，且只能是英文或數字。',
            'buildings.*.label.required' => '請填寫名稱。',
        ]);

        DB::transaction(function () use ($settings, $validated): void {
            $settings->setAdminNotificationEmails($validated['admin_emails']);
            $settings->setBookingRules($validated['booking_rules']);
            $settings->setBlacklistDefault([
                'mode' => $validated['blacklist_default']['mode'],
                'days' => (int) ($validated['blacklist_default']['days'] ?? $settings->blacklistDefault()['days']),
            ]);
            $settings->setBuildings(collect($validated['buildings'])
                ->map(fn (array $item) => ['code' => $item['code'], 'label' => $item['label']])
                ->all());
            $settings->setMailTemplates($validated['mail_templates']);
            $settings->setMailFormat($validated['mail_format']);
        });

        return back()->with('success', '系統設定已儲存。');
    }

    /**
     * 系統郵件預覽：以範例申請套用尚未儲存的內容與格式，回傳實際寄出的主旨與 HTML。
     */
    public function previewMail(Request $request, MailPreview $preview)
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', MailTemplates::TYPES)],
            ...$this->mailRules('template.', false),
            'format.date_format' => ['nullable', 'string', 'in:'.implode(',', array_keys(MailTemplates::DATE_FORMATS))],
        ]);

        return response()->json($preview->render(
            $validated['type'],
            $validated['template'] ?? [],
            $validated['format'] ?? [],
        ));
    }

    /**
     * 郵件欄位驗證規則。
     *
     * @return array<string, array<int, string>>
     */
    private function mailRules(string $prefix, bool $perType = true): array
    {
        $key = $perType ? $prefix.'*.' : $prefix;
        $rules = $perType ? [rtrim($prefix, '.') => ['required', 'array']] : [];

        return $rules + [
            $key.'subject' => ['required', 'string', 'max:150'],
            $key.'heading' => ['required', 'string', 'max:100'],
            $key.'intro' => ['nullable', 'string', 'max:2000'],
            $key.'outro' => ['nullable', 'string', 'max:2000'],
            $key.'button' => ['nullable', 'string', 'max:30'],
        ];
    }
}
