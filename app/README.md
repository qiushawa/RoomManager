# 後端專案架構說明

> 教室借用系統後端專案文件
> 最後更新：2026-11-29

## 目錄結構總覽

```
app/
├── Events/
│   ├── BookingCreatedEvent.php            # 申請建立（交易提交後觸發）
│   └── BookingStatusUpdatedEvent.php      # 審核狀態變更
├── Listeners/
│   ├── SendBookingCreatedEmailListener.php        # 寄「申請已送出」與「新申請通知（管理員）」
│   └── SendBookingStatusUpdatedEmailListener.php  # 寄「審核結果」
├── Http/
│   ├── Controllers/
│   │   ├── HomeController.php                    # 前台：首頁、借用申請、取消申請
│   │   ├── AdminAuthController.php               # 後台：登入/登出
│   │   ├── AdminDashboardController.php          # 後台：審核工作區（待辦摘要）
│   │   ├── AdminBookingController.php            # 後台：審核列表、通過/不通過/批次、申請週佔用、通知
│   │   ├── AdminStatisticsController.php         # 後台：數據統計
│   │   ├── AdminLongTermBorrowingController.php  # 後台：長期借用（手動新增、課表匯入、借用紀錄）
│   │   ├── AdminClassroomController.php          # 後台：教室管理
│   │   ├── AdminBlacklistController.php          # 後台：黑名單管理
│   │   └── AdminSettingsController.php           # 後台：系統設定、郵件預覽、學期資料
│   ├── Requests/
│   │   ├── Admin/ (PreviewManualLongTermBorrowingConflictsRequest, StoreManualLongTermBorrowingRequest)
│   │   └── Booking/ (StoreBookingRequest, CancelBookingRequest)
│   └── Middleware/HandleInertiaRequests.php
├── Mail/
│   ├── BookingSubmitted.php               # 申請已送出（申請人）
│   ├── BookingStatusUpdated.php           # 審核結果（申請人）
│   ├── AdminBookingSubmitted.php          # 新申請通知（管理員）
│   └── Concerns/UsesMailTemplate.php      # 套用「系統設定 → 系統郵件」的內容與格式
├── Models/                                # Eloquent 模型（見下方）
└── Services/
    ├── SystemSettings.php                 # 系統設定讀寫（settings 資料表）
    ├── RoomAvailabilityService.php        # 教室佔用計算（首頁節次表、審核節次表）
    ├── BookingSlotLockService.php         # 短期借用時段鎖同步（booking_slot_locks）
    ├── Mail/
    │   ├── MailTemplates.php              # 郵件預設內容、代碼、日期格式
    │   └── MailPreview.php                # 以範例申請預覽郵件（不寫入資料庫）
    ├── Booking/
    │   ├── BookingCreationService.php     # 建立申請：黑名單、借用規則、衝突、交易寫入、鎖同步
    │   ├── BookingConflictService.php     # 送出時的時段衝突
    │   └── BookingCancellationService.php # 申請人取消申請
    └── Admin/
        ├── AdminBookingQueryService.php   # 審核列表：篩選、搜尋、分頁、待辦摘要、館別選項
        ├── BookingConflictService.php     # 審核列表的衝突標示（其他申請、課表、假日）
        ├── BookingRejectionService.php    # 長期借用覆蓋時批次不通過衝突的短期申請
        ├── AdminStatisticsService.php     # 數據統計（依學期期間）
        ├── LongTermCourseScheduleService.php  # 課表匯入（呼叫 scheduleCLI.py）、正規化、取代
        ├── LongTermRecordService.php      # 長期借用紀錄：分組、篩選、修改、刪除
        ├── ManualLongTermConflictService.php  # 長期借用衝突分析
        └── ManualLongTermBorrowingService.php # 手動新增長期借用
```

---

## 設計原則

- 控制器只處理輸入驗證、輸出（Inertia props / JSON）、Redirect 與 Flash。
- 業務流程放在 `Services/`；查詢與格式化集中在對應的 Service，控制器不直接組裝複雜資料。
- 寄信透過 Event → Listener，並以 `DB::afterCommit` 確保交易成功才寄出。
- 可由管理員調整的值一律透過 `SystemSettings` 讀取；未設定時沿用原本來源，部署後行為不變。

---

## 核心概念

### 長期借用與學期脫鉤（2026-11-29）

- 課表匯入（`type=course`）與手動新增（`type=manual/borrowed`）都存在 `course_schedules`。
- **生效期間只看每筆的 `start_date` / `end_date`（上課週）**，不再關聯學期；`course_schedules.semester_id` 已移除。
- 學期（`semesters`）只用於：黑名單「停權到學期結束」的預設值、數據統計的期間。
- 匯入時的校方「學年／學期代碼」由課表開始日推算（`LongTermCourseScheduleService::schoolTermForDate`），只用於查詢校方系統；若該學期尚未建立，前端會在預覽前請使用者新增（呼叫 `POST /admin/settings/semesters`，可略過），匯入本身不會自動建立學期。
- 重新匯入會取代「同教室、期間重疊」的匯入課表，手動新增不受影響。

### 長期借用紀錄的分組

資料表中一門課會依星期（與同日不連續節次）拆成多列。`LongTermRecordService` 以
「類型＋教室＋課程名稱＋開課班級＋老師＋起訖日」合併為一筆紀錄，跨日課程仍是同一筆；
修改與刪除都以整筆為單位。開課班級（`class_name`）來自 `scheduleCLI.py` 回傳的 `c`。

### 系統設定（`SystemSettings`）

存於 `settings` 資料表（`group=system`），未設定時使用括號內的預設：

| 設定 | 鍵 | 預設 |
|------|----|------|
| 管理員通知信箱 | `admin_notification_emails` | `.env` 的 `MAIL_TO`（逗號分隔） |
| 最晚需提前幾天申請 | `booking_min_advance_days` | 0（不限制） |
| 借用天數限制（單筆最多天數）／單筆最多節數 | `booking_max_days` / `booking_max_slots` | 0（不限制） |
| 黑名單預設停權 | `blacklist_default_mode` / `blacklist_default_days` | 到目前學期結束 |
| 館別清單（代號、名稱） | `buildings` | `config/school.php` |
| 系統郵件內容／日期格式 | `mail_templates` / `mail_format` | 舊版（CodeIgniter）郵件的文字、日期 `Y-m-d` |

館別只儲存代號與名稱，其餘由代號推導（`SystemSettings::expandBuilding`）：
第 1 碼為校區、其後為館別代碼，例如 `BGC` → 校區 `B`、館別 `GC`、教室前綴 `BGC`/`GC`、首頁名稱「名稱 代號」。

---

## 資料模型與關聯

```
Manager（管理員，獨立認證）

Classroom ──1:N──→ Booking
Classroom ──1:N──→ CourseSchedule
Borrower  ──1:N──→ Booking
Borrower  ──1:N──→ Blacklist ──1:N──→ BlacklistDetail ──N:1──→ BlacklistReason
Blacklist ──N:1──→ Classroom（選填：問題發生的教室）
Booking   ──1:N──→ BookingDate ──N:M──→ TimeSlot
CourseSchedule ──N:M──→ TimeSlot（course_schedule_time_slots）
Semester（獨立，只用於黑名單預設與統計）
```

### 主要欄位

#### Booking（借用紀錄）

| 欄位 | 說明 |
|------|------|
| `borrower_id` / `classroom_id` | 借用人、教室 FK |
| `reason` / `teacher` | 申請事由、指導老師 |
| `status_enum` | `pending` / `approved` / `rejected` / `cancelled` |
| `rejection_reason` | 不通過原因（通過時清空） |
| `approved_by` / `rejected_by` / `approved_at` / `rejected_at` | 審核紀錄 |

#### CourseSchedule（課表與長期借用）

| 欄位 | 說明 |
|------|------|
| `classroom_id` | 教室 FK |
| `type` | `course`（課表匯入）/ `manual` / `borrowed`（手動新增） |
| `course_name` / `teacher_name` | 課程名稱、老師 |
| `class_name` | 開課班級（課表匯入才有） |
| `day_of_week` | 星期（1=週一） |
| `start_date` / `end_date` | **生效期間**（上課週） |

| 方法 | 說明 |
|------|------|
| `scopeOverlapping($start, $end)` | 期間與指定區間重疊 |
| `isActiveOn($date)` | 指定日期是否在生效期間內 |

#### Blacklist

| 欄位 | 說明 |
|------|------|
| `borrower_id` | 借用人 FK |
| `classroom_id` | 問題發生的教室（選填，供統計） |
| `banned_until` | 停權到期日 |

#### Semester

| 欄位 / 方法 | 說明 |
|------|------|
| `academic_year` / `semester` / `start_date` / `end_date` | 學年、學期、起訖日 |
| `findByDate($date)` / `overlapping($start, $end)` | 依日期查詢學期 |
| `display_name` | 「114學年 上學期」 |

其他：`Borrower`、`Classroom`、`BookingDate`、`TimeSlot`、`Holiday`（`is_release_slot=false` 的日期整天不可借）、`BlacklistDetail`、`BlacklistReason`、`Setting`（`get` / `set`）。

---

## 主要流程

### 1. 前台借用申請

```
POST /bookings → StoreBookingRequest 驗證 →
BookingCreationService::create
  ├─ 黑名單檢查（停權中則拒絕）
  ├─ 借用規則（最晚提前天數、單筆天數／節數上限）
  ├─ 時段衝突檢查（交易內再檢查一次）
  └─ 寫入 bookings / booking_dates / booking_date_time_slot → 同步 booking_slot_locks
→ afterCommit 觸發 BookingCreatedEvent → 寄「申請已送出」與「新申請通知」
```

### 2. 後台審核

```
GET /admin/dashboard（或 reviews / bookings / borrowing-records）
  → AdminBookingQueryService：篩選、搜尋、分頁、衝突標示、待辦摘要
PATCH /admin/bookings/{booking}/status       單筆通過／不通過／取消（不通過可附原因）
PATCH /admin/bookings/batch-status           批次通過（只處理待審核，逐筆獨立交易）
GET   /admin/bookings/{booking}/occupancy     申請所在週的教室其他佔用（詳情節次表）
→ 狀態變更後同步 slot locks，觸發 BookingStatusUpdatedEvent 寄「審核結果」
```

把不通過／已取消的申請重新改為通過時，若時段已被佔用（唯一鍵衝突）會回傳錯誤訊息而非例外。

### 3. 教室佔用計算（`RoomAvailabilityService`）

逐日計算：假日 → 課表與長期借用（依星期與自身起訖日）→ 短期申請（pending / approved），
同一節以優先度較高者顯示。`getOccupiedData` 可排除指定申請（審核詳情不把自己算成佔用）；
後台傳 `withRefs: true` 時每格附上 `booking_id`／`schedule_id` 供節次表點選跳轉（前台不提供）。
單筆申請：`GET /admin/bookings/{booking}`（與列表相同格式，不受篩選影響）。

### 4. 長期借用

- 過去的節次是紀錄：`ManualLongTermConflictService::analyzeConflicts` 只檢查今天起的日期（`include_past` 只供檢視歷史），
  因此長期借用可以覆蓋或更新到過去曾被佔用的節次。
- 手動新增：`POST /admin/long-term-borrowing/manual`，先以 `.../manual/conflicts` 分析與課表、短期申請的衝突。
- 課表匯入：`POST .../preview` 預覽 → `POST .../import` 匯入（以 `scheduleCLI.py` 查詢校方課表）。
- 撤回匯入：`DELETE .../import/{classroom}?start_date=&end_date=`（撤回期間重疊、尚未結束的匯入課表；已開始的改為結束於昨天）。
- 借用紀錄：`GET|PATCH|DELETE .../records`（篩選 `status=active|upcoming|ended`、`kind`、`building`、`search`）。
  - 修改：期間尚未結束才可修改，衝突只檢查今天以後。已開始的紀錄開始日固定、結束日不得早於今天；
    變更教室或節次時，原列改為結束於昨天，新的安排自今天起建立新列（只改文字欄位或結束日則就地更新）。
  - 撤回：`LongTermRecordService::retire`，尚未開始的刪除、已開始的改為結束於昨天；已結束的不可撤回。

### 5. 系統設定與郵件

- `PUT /admin/settings`：一次驗證並儲存所有設定（交易內寫入，全有或全無）。
- `POST /admin/settings/mail-preview`：以範例申請套用未儲存的內容，回傳主旨與 HTML。
- `POST /admin/settings/semesters`：新增學期（立即生效）。
- `PUT /admin/settings/semesters/{semester}`：修改學期（排除自己後檢查重複與日期重疊）。
- 郵件版面只有一種：`views/emails/layout.blade.php`（單欄、資料列以細線分隔，不使用彩色區塊）；各郵件在 `views/emails/*.blade.php`，資料列共用 `views/emails/partials/rows.blade.php`。
- 郵件文字可使用代碼 `{申請人}`、`{教室}`、`{借用日期}`、`{節數}`、`{審核結果}`；
  寄送時跳脫 HTML，但保留 Markdown 的條列、粗體與小標。

---

## 路由

### 前台

| 方法 | 路徑 | 名稱 | 說明 |
|------|------|------|------|
| `GET` | `/` | — | 重導至 `/Home` |
| `GET` | `/Home` | `home.index` | 首頁 |
| `GET` | `/guide` | `home.guide` | 使用導覽（站內頁面，含目前借用規則） |
| `POST` | `/bookings` | `home.store` | 送出借用申請 |
| `GET` / `POST` | `/bookings/{booking}/cancel`（簽章連結） | `bookings.cancel.confirm` / `.destroy` | 申請人取消申請 |

### 後台（前綴 `/admin`，除登入外需 `auth:admin`）

| 方法 | 路徑 | 說明 |
|------|------|------|
| `GET` / `POST` | `/login`、`POST /logout` | 登入／登出 |
| `GET` | `/dashboard`、`/reviews`、`/bookings`、`/borrowing-records` | 審核工作區與紀錄 |
| `PATCH` | `/bookings/{booking}/status`、`/bookings/batch-status` | 審核、批次通過 |
| `GET` | `/bookings/{booking}/occupancy` | 申請週的教室佔用（JSON） |
| `GET` | `/notifications` | 待審核通知（JSON） |
| `GET` | `/statistics` | 數據統計 |
| `GET` | `/long-term-borrowing` | 長期借用頁 |
| `POST` | `/long-term-borrowing/manual`、`/manual/conflicts`、`/manual/resolve-conflict` | 手動新增與衝突 |
| `DELETE` | `/long-term-borrowing/manual/{schedule}` | 撤回手動新增 |
| `POST` | `/long-term-borrowing/preview`、`/import` | 課表預覽與匯入 |
| `DELETE` | `/long-term-borrowing/import/{classroom}` | 撤回匯入 |
| `GET` / `PATCH` / `DELETE` | `/long-term-borrowing/records` | 長期借用紀錄 |
| `GET` / `POST` / `PATCH` / `DELETE` | `/rooms…` | 教室管理 |
| `GET` / `POST` | `/users`、`/users/blacklist` | 黑名單 |
| `GET` / `PUT` | `/settings` | 系統設定 |
| `POST` | `/settings/mail-preview`、`/settings/semesters` | 郵件預覽、新增學期 |
| `PUT` | `/settings/semesters/{semester}` | 修改學期 |

---

## 設定檔與環境變數

| 項目 | 位置 |
|------|------|
| 館別預設清單 | `config/school.php`（後台儲存後以系統設定為準） |
| 管理員通知信箱預設 | `.env` 的 `MAIL_TO` → `config('mail.admin_to')` |
| 課表匯入指令 | `.env` 的 `NFU_SCHEDULE_IMPORT_COMMAND`、`NFU_SCHEDULE_IMPORT_SCRIPT` → `config('services.nfu_schedule_import')` |
| 管理員認證 | `config/auth.php`（admin guard） |

---

## 資料庫

- 採 migration-first：以 `database/migrations` 為唯一結構來源。
- 重建資料庫：`php artisan migrate:fresh --seed`。
- 2026-11 新增的 migration：
  - `2026_11_27_000001`：`bookings.rejection_reason`
  - `2026_11_27_000002`：`blacklists.classroom_id`
  - `2026_11_27_000003`：`course_schedules.class_name`
  - `2026_11_29_000001`：長期借用與學期脫鉤（以學期起訖補齊課程日期後移除 `semester_id`；可回滾）
  - `2026_11_30_000001`：郵件預設改為舊版格式；刪除「與上一版預設完全相同」的已存郵件設定，改過的內容保留

### Seeder 執行順序

```
ManagerSeeder → SettingSeeder → SemesterSeeder → TimeSlotSeeder →
ClassroomSeeder → BorrowerSeeder → BlacklistReasonSeeder →
BlacklistSeeder → CourseScheduleSeeder → BookingSeeder
```

---

## 測試

```bash
php artisan test
```

- `.env` 的 `APP_URL` 若含子路徑（例如 `/RoomManager/public/`），測試請求會 404，請以 `APP_URL=http://localhost php artisan test` 執行，或使用 `.env.testing`。
- 主要測試：`tests/Feature/Admin/`（審核工作區、舊版功能、長期借用紀錄、系統設定與郵件）、`tests/Unit/Admin/`。
- 課表匯入以 `tests/Fixtures/*.php` 模擬 `scheduleCLI.py` 的輸出。

---

## 維護注意事項

| 項目 | 維護位置 |
|------|----------|
| 可調整的系統值 | `Services/SystemSettings.php`（新增設定時一併更新設定頁與測試） |
| 郵件預設文字與代碼 | `Services/Mail/MailTemplates.php`、`resources/views/emails/**` |
| 佔用計算 | `Services/RoomAvailabilityService.php` |
| 審核列表與衝突 | `Services/Admin/AdminBookingQueryService.php`、`Services/Admin/BookingConflictService.php` |
| 長期借用分組與規則 | `Services/Admin/LongTermRecordService.php` |
| 課表匯入 | `Services/Admin/LongTermCourseScheduleService.php`、根目錄 `scheduleCLI.py` |

## 變更紀錄

- 2026-12-01：學期資料可修改（`PUT /admin/settings/semesters/{semester}`）；長期借用頁提供已建立的學期（`semesters`），匯入未建立的學期時提示新增
- 2026-11-29：後台重構（`refactor/admin-dashboard`）
  - 新增審核查詢／衝突、數據統計、長期借用紀錄、系統設定、郵件範本服務
  - 長期借用與學期脫鉤；移除「沒有學期即鎖住後台」的中介層
  - 新增借用規則、館別與郵件內容設定；修正管理員通知信的申請事由
- 2026-08-26：「取消通過」使用既有的 `PATCH /admin/bookings/{booking}/status`（status=3）
