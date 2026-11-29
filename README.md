# RoomManager 教室借用系統

RoomManager 是一套以 Laravel + Inertia + Vue 3 建置的教室借用管理系統，提供前台借用申請與後台審核管理流程。

- 後端：Laravel 12（PHP 8.2+）
- 前端：Vue 3 + Inertia.js + Vite
- 樣式：Tailwind CSS v4
- 課表匯入：Python（`scheduleCLI.py`，查詢校方課表系統）
- 測試：PHPUnit / Pest
- 資料庫：MySQL（或其他 Laravel 支援）


## 功能概覽

### 前台功能
- 教室借用申請與時段選擇（可跨日）
- 借用申請取消（郵件內的簽章連結）
- 借用紀錄查詢

### 後台管理
- 審核工作區：待辦摘要、篩選與搜尋、單鍵與批次核准（皆有確認）、駁回附原因、衝突標示
- 申請詳情：每日節次清單與整週節次表（含教室其他佔用）
- 數據統計：各教室借用次數、問題次數、完善率、各時段熱度
- 長期借用：手動新增（可直接看到已佔用節次）、校方課表匯入、借用紀錄（可修改）
- 教室管理、黑名單管理（可記錄問題發生的教室）
- 系統設定：借用規則、黑名單預設停權、管理員通知信箱、系統郵件內容與格式、館別清單、學期資料

> 長期借用（課表、手動新增）只依各自的起訖日生效；學期資料只用於黑名單預設停權與數據統計。

## 安裝與執行

### 環境需求

- PHP 8.2 以上
- Composer
- Node.js 18 以上（含 npm）
- MySQL 或其他資料庫


### 1. 取得專案

```bash
git clone https://github.com/qiushawa/RoomManager.git
cd RoomManager
````


### 2. 安裝相依套件

```bash id="clean002"
composer install
npm install
```


### 3. 環境設定

```bash id="clean003"
cp .env.example .env
```

需設定：

* 資料庫（DB_*）
* 郵件（MAIL_*）；`MAIL_TO` 為管理員通知信箱的預設值（可逗號分隔），之後可在後台「系統設定 → 通知與郵件」修改
* 課表匯入（選用）：`NFU_SCHEDULE_IMPORT_COMMAND`（Python 執行檔）、`NFU_SCHEDULE_IMPORT_SCRIPT`（預設 `./scheduleCLI.py`）

課表匯入需要 Python 環境：

```bash
python -m venv venv
./venv/Scripts/pip install -r requirements.txt   # macOS / Linux：./venv/bin/pip
```


### 4. 初始化 Laravel

```bash id="clean004"
php artisan key:generate
php artisan migrate --seed
```

### 測試環境隔離（建議）

為避免測試資料影響主環境資料庫，請使用獨立 testing 設定：

```bash
cp .env.testing.example .env.testing
php artisan key:generate --env=testing --force
php artisan config:clear
php artisan test
```

若 `.env` 的 `APP_URL` 含子路徑（例如 `http://localhost/RoomManager/public/`），測試請求會 404，請改用 `.env.testing` 或以 `APP_URL=http://localhost php artisan test` 執行。

### 升級既有環境

更新程式後請執行 migration（2026-11 起的版本包含長期借用與學期脫鉤的資料轉換）：

```bash
php artisan migrate
```


### 5. 啟動服務

```bash id="clean005"
php artisan serve
npm run dev
```


## 專案文件

- 後端架構：[app/README.md](./app/README.md)
- 前端架構：[resources/README.md](./resources/README.md)

## 操作教學

<p>
  <a href="./docs/user-guide.md">
    <img src="https://img.shields.io/badge/使用者操作-借用流程-green?style=for-the-badge&logo=bookstack" />
  </a>
  <a href="./docs/admin-guide.md">
    <img src="https://img.shields.io/badge/管理員操作-後台管理-blue?style=for-the-badge&logo=readthedocs" />
  </a>  

</p>
