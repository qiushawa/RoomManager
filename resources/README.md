# 前端架構說明
> RoomManager 前端（Vue 3 + Inertia + TypeScript + Tailwind CSS v4）
> 最後更新：2026-12-01

## 1. 目前分層

```
resources/
├── js/
│   ├── app.ts / bootstrap.ts
│   ├── Pages/                     # 頁面層：只負責把資料接到元件，不放業務邏輯
│   │   ├── Home.vue
│   │   ├── BookingCancellation.vue
│   │   └── Admin/*.vue
│   ├── components/                # 可重用 UI 區塊
│   │   ├── admin/
│   │   │   ├── workspace/           # 審核工作區（表格、詳情視窗、篩選列）
│   │   │   ├── long-term-borrowing/ # 長期借用（手動新增、課表匯入、借用紀錄）
│   │   │   ├── settings/            # 系統設定各區塊
│   │   │   ├── statistics/          # 數據統計圖表
│   │   │   ├── filters/             # 搜尋框、狀態頁籤
│   │   │   ├── table/               # 通用表格骨架、分頁
│   │   │   └── ui/                  # 後台通用元件（彈出視窗、確認視窗等）
│   │   ├── booking/ navigation/ schedule/ ui/   # 前台（ui/DetailSlotList 前後台共用）
│   │   └── index.ts
│   ├── api/                       # 資料層：所有對後端的請求集中於此
│   ├── composables/               # 狀態與流程（hooks）
│   ├── constants/                 # 設定與常數（欄位、標籤、色調、分頁）
│   ├── types/                     # 型別定義
│   ├── utils/                     # 純函式（無狀態、可單獨測試）
│   └── layouts/                   # 版面（AdminLayout、AppLayout）與側欄選單
└── css/
    ├── base/theme.css             # 色票（含後台 --color-a-* 與深色模式）
    └── components/admin.css       # 後台共用樣式（admin-panel、admin-btn、admin-control…）
```

### 分層原則（後台）

| 層 | 放什麼 | 不放什麼 |
|----|--------|----------|
| `constants/` | 表格欄位、狀態標籤與色調、分頁定義 | 邏輯 |
| `api/` | URL 組裝、axios / Inertia router 呼叫、回應轉型 | 畫面狀態 |
| `composables/` | 篩選、選取、審核動作、處理中狀態、表單 | DOM 與樣式 |
| `components/` | 畫面；透過 props / emits 溝通 | 直接呼叫 API |
| `Pages/` | 接 Inertia props、組合元件 | 業務邏輯 |

## 2. 後台模組對照

### Pages/Admin

| 頁面 | 說明 |
|------|------|
| `Dashboard` / `ReviewList` / `Bookings` | 審核工作區（共用 `BookingWorkspace`，差別在預設篩選與頁籤） |
| `BorrowingRecords` | 短期借用紀錄（同樣使用 `BookingWorkspace`） |
| `Statistics` | 數據統計（承接舊版圖表） |
| `LongTermBorrowing` | 長期借用：手動新增、課表匯入、借用紀錄三個分頁 |
| `Rooms` / `Blacklist` | 教室管理、黑名單管理 |
| `Settings` | 系統設定（分頁：借用規則／通知與郵件／基本資料，單一儲存鈕） |

### components/admin/workspace（審核工作區）
- `BookingWorkspace`：組合下列元件，本身不含業務邏輯
- `TodoStatusBar`：待審核、時段衝突、今日借用的快速篩選
- `BookingToolbar`：狀態頁籤、館別、日期、搜尋（含電話、Email）
- `BookingTable`：緊湊表格；跨日申請預設展開為逐日列，收合時日期顯示「共 N 天」、節次顯示「週一、週三 · 共 6 節」；待審核可單鍵通過
- `BookingReviewModal`：申請詳情彈出視窗（文字資訊與每日節次清單在上、節次表在下）
- `BookingScheduleTable`：整週（週一至週日）節次表，疊上教室其他佔用（課表、長期借用、其他申請、假日）
- `BookingConflictList`、`BookingRejectForm`、`BookingStatusBadge`

### components/admin/long-term-borrowing
- 手動新增：`LongTermFormFields`、`LongTermSlotPicker`、`ConflictActionModal`
- 課表匯入：`LongTermImportSection`、`ImportBuildingPanel`、`ImportPreviewTable`（同一門課跨日折疊為一列）
- 借用紀錄：`LongTermRecordsSection`（依期間狀態／來源／館別篩選）、`LongTermRecordModal`、`LongTermRecordEditor`（修改沿用手動新增版面）、`RecordScheduleTable`、`RecordKindBadge`、`RecordRevokeAction`

### components/admin/settings
- `SettingsSection`：一組設定的緊湊列（左側標題說明、右側控制項）
- `BookingRulesForm`、`BlacklistDefaultForm`、`NotificationEmailsForm`、`MailTemplatesForm`（含預覽）、`BuildingsForm`、`SemesterSettings`
- 除 `SemesterSettings`（新增即生效）外，皆以 `v-model` 編輯頁面表單的一部分，由頁面統一儲存

### components/admin/ui
- `AdminModal`：後台彈出視窗外殼（標題列、可捲動內容、底部操作列）
- `ConfirmDialog`：二次確認視窗（搭配 `useConfirm`；Esc 只關閉確認層）
- `DetailSlotList`：詳情視窗的每日節次清單，例如 `2026-11-30 (一)　1、2、午休`
- `ExpandToggle`：跨日資料的展開／收合按鈕
- `RecordLinkPicker`：節次表同一格有多筆紀錄時，選擇要開啟哪一筆

### api
- `adminBookings.ts`：審核列表、通過／不通過／批次通過、申請所在週的教室佔用
- `longTermBorrowing.ts`：長期借用紀錄查詢／修改／刪除、教室佔用查詢
- `adminSettings.ts`：系統設定儲存網址、郵件預覽

### composables（後台）
- 審核：`useBookingFilters`、`useBookingReview`、`useBookingDrawer`、`useBookingSelection`
- 長期借用：`useLongTermOccupancy`、`useLongTermRecords`、`useLongTermRecordEdit`
- 設定：`useSystemSettingsForm`（所有設定一個表單、一次儲存）
- 節次表跳轉：`useRecordLinks`（一筆直接開啟、多筆交給 `RecordLinkPicker`；同頁能開就開，否則前往紀錄所在頁面）
- 通用：`useConfirm`、`useExpandedRows`（預設展開）、`useAdminNotifications`、`useAdminTheme`、`useScheduleStatus`、`useConfirmDelete`、`useTableFilters`

### constants
- `bookingWorkspace.ts`：申請狀態、衝突類型、色調（`TONE_CLASSES`）、表格欄位
- `longTermRecords.ts`：紀錄來源、期間狀態、表格欄位、長期借用頁分頁
- `settingsTabs.ts`：系統設定分頁與各分頁負責的驗證錯誤
- `mailTemplates.ts`：各郵件名稱、收件對象與欄位說明
- `statistics.ts`、`admin.ts`、`longTermBorrowing.ts`、`index.ts`

### utils
- `recordLinks.ts`：紀錄網址（`/admin/bookings?booking=`、`/admin/long-term-borrowing?tab=records&record=`）與網址參數讀取
- `period.ts`：`toArabicPeriod`（第五節→5、中午午休→午休）
- `bookingFormat.ts`：星期、節次清單、日期區間、跨日摘要
- `bookingConfirm.ts`：通過／不通過確認視窗的內容
- `longTermGrid.ts`、`longTermBorrowing.ts`、`date.ts`、`room.ts`、`appBase.ts`（`withBase` 處理子路徑部署）

### types
- `admin.ts`：審核、統計、系統設定（含郵件）型別
- `longTermBorrowing.ts`：長期借用與紀錄（`status` 為期間狀態，與學期無關）
- `index.ts`、`home.ts`、`bookingCancellation.ts`、`inertia.d.ts`

## 2-1. 前台模組

前台版面沿用 develop（`AppLayout`＋`SidebarBase`／`PanelBase`），只修正申請流程：

- `composables/useBookingFlow`：須知 → 表單 → 送出；必填欄位與後端一致、欄位錯誤逐欄顯示、送出失敗不關閉表單、送出中停用按鈕；依後台借用規則即時檢查（`ruleViolations`）
- `Pages/Home`：未選教室時預設顯示教室總覽（已移除 `WelcomeGuide`）；`ClassroomNavigator` 底部有「使用導覽」（站內頁面 `Pages/Guide`，路由 `/guide`）「管理員登入」
- `components/booking/SelectionSummaryPanel`：已選時段一天一組；不符合借用規則時顯示提示並停用「填寫申請表單」
- `components/booking/BookingFormModal`：借用日期顯示完整起訖、欄位錯誤顯示在欄位下方、其他錯誤顯示在表單上方
- `utils/bookingRequest`：已選時段依日期分組、借用規則檢查、申請人欄位驗證（與後端 `StoreBookingRequest` 一致）

## 3. 顯示慣例

1. 表格與清單中的節次一律以阿拉伯數字顯示（`toArabicPeriod`）；節次表格子仍顯示「第一節」等完整名稱。
2. 跨日資料（短期申請、長期借用紀錄、課表匯入預覽）預設展開，可收合。
3. 通過、不通過、批次通過都需經 `ConfirmDialog` 確認。
4. 長期借用的期間只看紀錄自身的起訖日；畫面上不再顯示或篩選「學期」。
5. 後台詳情的節次表（短期申請、長期借用紀錄）中，其他佔用格可點選開啟該筆紀錄；短期借用的提示為「日期、申請人、事由」，課表／長期借用維持課程、指導老師。
6. 數字使用 `admin-num`（等寬數字）；狀態色只用於狀態與衝突。
7. 後台尺寸一律用 rem（字級寫 `text-[0.8125rem]` 而非 `text-[13px]`）：後台根元素標記 `data-admin-scale`，開啟時根字級為 18px（`admin.css`），整體等比例放大。

## 4. 匯入規範

```ts
import { BookingFormModal, ClassroomNavigator } from '@/components';
import { AdminLayout, AppLayout } from '@/layouts';
import { useBookingFlow } from '@/composables';
import type { AdminBookingItem } from '@/types';
import { formatPeriodLabel } from '@/utils';
```

1. 前台頁面優先透過 barrel（`index.ts`）匯入。
2. 後台的 workspace、settings、ui 等子模組可直接匯入 `.vue`。
3. 新增元件/邏輯後，同步更新對應 `index.ts`（若該資料夾有 barrel）。
4. 頁面內型別外移到 `types/`。

## 5. 變更驗證清單

1. `npx vue-tsc --noEmit` 無錯誤。
2. `npx eslint resources/js` 無錯誤。
3. `npm run build` 成功。
4. 主要流程手動回歸：
   - 前台：選教室、選時段、填單、取消申請頁
   - 後台：審核（單筆、批次、不通過、確認視窗）、詳情視窗節次表、長期借用手動新增／匯入／紀錄修改、系統設定各分頁儲存與郵件預覽

## 6. 文件維護

發生以下任一情況，請更新本文件：

1. 新增或調整模組資料夾。
2. 新增共用元件、composable 或 api 模組。
3. 調整顯示慣例或匯入規範。

## 7. 變更紀錄

- 2026-12-01：前台申請流程修正（`refactor/user-frontend`；版面維持 develop）
  - 申請表單的借用日期顯示完整起訖、逐欄顯示錯誤、送出失敗不關閉；必填欄位與後端一致（電話可含連字號）
  - 借用規則（提前天數、天數／節數上限）在選取時即提示
  - 移除「如何借用教室？」歡迎頁：未選教室時預設顯示教室總覽；「使用導覽」「管理員登入」移到左側邊欄底部；使用導覽改為站內頁面 `Pages/Guide`（`/guide`；版面同首頁、左側邊欄為目錄，含目前借用規則），不再連到外部網站
  - `DetailSlotList` 移至 `components/ui` 供前後台共用
  - 系統設定的學期資料可修改（`SemesterFields` 共用欄位）；課表匯入時若學期尚未建立，跳出 `SemesterCreateModal` 提示新增
- 2026-11-29：後台重構（`refactor/admin-dashboard`）
  - 新增 `api/` 資料層；審核改為 `components/admin/workspace`，移除舊的 `preview/`、`charts/`、`BookingTableRow`
  - 詳情改為彈出視窗；跨日資料可折疊；節次改為阿拉伯數字；通過／不通過加確認
  - 新增數據統計頁、長期借用紀錄（可修改）、系統設定分頁（借用規則、郵件、館別等）
  - 長期借用與學期脫鉤：紀錄以期間狀態篩選
- 2026-08-26：新增「取消通過」功能（Admin 借用預覽彈窗）
