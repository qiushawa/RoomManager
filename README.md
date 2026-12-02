# RoomManager 教室借用系統

## 功能概覽

### 前台功能
- 教室借用申請與時段選擇（可跨日）
- 借用申請取消（郵件內的簽章連結）
- 借用紀錄查詢

### 後台管理
- 審核工作區：待辦摘要、篩選與搜尋、單鍵與批次通過（皆有確認）、不通過附原因、衝突標示
- 申請詳情：每日節次清單與整週節次表（含教室其他佔用）
- 數據統計：各教室借用次數、問題次數、完善率、各時段熱度
- 長期借用：手動新增（可直接看到已佔用節次）、校方課表匯入、借用紀錄（可修改）
- 教室管理、黑名單管理（可記錄問題發生的教室）
- 系統設定：借用規則、黑名單預設停權、管理員通知信箱、系統郵件內容與格式、館別清單、學期資料

> 長期借用（課表、手動新增）只依各自的起訖日生效；學期資料只用於黑名單預設停權與數據統計。

## 架設方式

### 環境需求

| 項目 | 版本 | 用途 |
|------|------|------|
| PHP | 8.2 以上 | 後端 |
| Composer | 2.x | PHP 套件 |
| Node.js | 18 以上（含 npm） | 建置前端 |
| MySQL | 8.0 以上 | 資料庫 |
| Python | 3.x | 校方課表匯入 |

### 開發環境

**1. 安裝套件**

```bash
composer install
npm install
```

**2. 建立 `.env`**

```bash
cp .env.example .env
php artisan key:generate
```

至少需設定：

- `DB_*`：先建立空的資料庫（例如 `room_manager`），再填入連線資訊
- `ADMIN_USERNAME`、`ADMIN_PASSWORD`：初始管理員帳號密碼（見[管理員帳號](#管理員帳號)）
- `MAIL_MAILER=log`：開發時信件內容會寫進 `storage/logs/laravel.log`，不會真的寄出

**3. 建立資料表與初始資料**

```bash
php artisan migrate --seed
```

會建立系統設定、節次、教室、黑名單原因，以及初始管理員。完成後可把 `ADMIN_*` 從 `.env` 移除。

**4. 啟動**

一個指令同時啟動後端、佇列（寄信）與前端：

```bash
composer run dev
```

或開三個終端機，分別執行（每個指令都會持續佔用該終端機）：

```bash
php artisan serve      # 終端機 1：後端
npm run dev            # 終端機 2：前端（Vite）
php artisan queue:work # 終端機 3：寄信走佇列，需執行才會寄出
```


### 正式環境部署（第一次安裝）

在本機準備好專案後上傳到伺服器。建議另外 clone 一份專門用來部署的資料夾，避免影響開發中的專案。之後的程式更新請看[更新既有部署](#更新既有部署)。

> [!WARNING]
> **請勿隨意使用伺服器的管理員帳號。**
> 上傳、設定權限、建立資料庫、測試都使用一般帳號完成。**只有第 6 步「啟用寄信」**，以及第 3 步檔案擁有者不正確而需要修正時，才需要管理員帳號，完成後請立即登出。
> 以管理員帳號上傳或建立的檔案，擁有者會變成管理員，網站可能因此無法讀寫檔案；誤下指令也可能影響同一台伺服器上的其他系統。

**1. `.env` 設定**

> ⚠️ 上線前務必修改以下設定。

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://正式網址
```

- `APP_URL`：郵件內的連結（例如取消申請）使用此網址。部署在子路徑時（例如 `https://example.com/RoomManager/public`），`APP_URL` 與 `ASSET_URL` 都要填完整路徑。
- 資料庫：`DB_DATABASE`、`DB_USERNAME`、`DB_PASSWORD` 依伺服器設定填寫。**資料庫名稱需與伺服器上的資料庫完全一致**（注意不要有多餘的空白）。
- 初始管理員：`ADMIN_USERNAME`、`ADMIN_PASSWORD`，第 4 步建立資料庫時會用到，建立完成後請移除。
- 郵件：

  ```
  MAIL_MAILER=smtp
  MAIL_HOST=smtp.gmail.com
  MAIL_PORT=587
  MAIL_ENCRYPTION=tls
  MAIL_USERNAME="系統自動寄信的信箱"
  MAIL_PASSWORD="應用程式密碼"
  MAIL_FROM_ADDRESS="系統自動寄信的信箱"
  MAIL_FROM_NAME="系統寄信時顯示的名稱"
  ```

  使用個人 Gmail 寄信時，`MAIL_PASSWORD` 要填「應用程式密碼」，不是 Gmail 登入密碼：到 Google 帳戶的「安全性」頁面建立應用程式密碼（名稱可自訂），把產生的密碼填入。
- 管理員通知信箱：建議在後台「系統設定 → 通知與郵件」設定（第 7 步）。`.env` 的 `MAIL_TO` 只在後台**尚未儲存過**通知信箱時作為預設收件人；若只想寄給後台設定的信箱，請不要設定 `MAIL_TO`。

**2. 在本機建置**

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan config:clear   # 避免把本機的設定快取一起上傳
```

建置完成後可刪除 `node_modules/`，伺服器上不需要。

**3. 上傳到伺服器並設定權限**

以**一般帳號**透過 SFTP 連線伺服器，**不要使用管理員帳號上傳**。

```
put -r /本地端要上傳的資料夾位址 /遠端主機要存放檔案的位址
```

上傳完成後，在專案的上一層目錄設定權限：程式碼只讓網頁伺服器（`www-data` 群組）讀取，只有 `storage/` 與 `bootstrap/cache/` 可寫入，其他帳號不能讀取（包含含有密碼的 `.env`）。

```bash
chgrp -R www-data RoomManager
chmod -R u=rwX,g=rX,o= RoomManager
chmod -R g+w RoomManager/storage RoomManager/bootstrap/cache
```

- `chgrp` 需要部署帳號屬於 `www-data` 群組；若出現權限錯誤，請伺服器管理員協助。
- 執行 `ll` 確認擁有者為 `csieweb`。若不是（例如曾用其他帳號上傳），一般帳號無法修改擁有者，需以管理員帳號執行一次 `sudo chown -R csieweb:www-data RoomManager`，再重新執行上面三行。

最後在伺服器的專案目錄清除設定快取，確保使用剛上傳的 `.env`：

```bash
php artisan config:clear
```

**4. 建立資料庫（只在第一次安裝時）**

到伺服器的 phpMyAdmin 建立空的資料庫（名稱需與 `.env` 的 `DB_DATABASE` 相同），在伺服器的專案目錄執行：

```bash
php artisan migrate --force
php artisan db:seed --force
```

會建立資料表、系統設定、節次、教室、黑名單原因，以及 `ADMIN_USERNAME`／`ADMIN_PASSWORD` 指定的管理員。完成後請把 `ADMIN_*` 從伺服器的 `.env` 移除。若中途失敗，修正原因後可直接重新執行，已建立的資料不會重複。

> 若要沿用本機資料，也可以改為從本機的 phpMyAdmin（或 HeidiSQL）匯出 `.sql`，再匯入伺服器上**空的**資料庫，匯入後執行 `php artisan migrate --force`。**匯入會覆蓋伺服器資料庫的所有資料，只能在第一次安裝時使用；上線後絕對不要再匯入本機資料庫。**

**5. 測試**

- 前台：開啟 `https://csieoffice3.nfu.edu.tw/RoomManager/Home`，能看到教室列表與節次表即成功
- 後台：開啟 `https://csieoffice3.nfu.edu.tw/RoomManager/admin/login`，能以第 4 步建立的管理員帳號登入即成功

出現錯誤時，查看伺服器上的 `storage/logs/laravel.log`。

**6. 啟用寄信**

申請通知、審核結果等郵件都透過佇列寄送，必須有程式在背景持續執行。

> [!IMPORTANT]
> 這是**唯一需要管理員帳號的步驟**（需要 `sudo`）。只執行以下指令，完成後立即登出，不要用管理員帳號做其他操作。

以伺服器的管理員帳號登入，先確認目前沒有正在執行的佇列程式（沒有任何輸出代表沒有）：

```bash
pgrep -af "RoomManager/artisan queue:work"
```

沒有正在執行時才啟動（`/path/to/RoomManager` 請換成專案的完整路徑）：

```bash
nohup sudo -u www-data php /path/to/RoomManager/artisan queue:work --sleep=3 --tries=3 --timeout=60 > /dev/null 2>&1 &
```

再執行一次上面的 `pgrep` 指令，有輸出一行 `queue:work` 即代表已在執行。

注意事項：

- **同時只執行一個**：已在執行時不要再啟動一次，否則會多出一個佇列程式。
- 停止：`sudo pkill -f "RoomManager/artisan queue:work"`（只停止本系統的佇列程式，不影響伺服器上的其他系統）
- **主機重開機或程式異常結束後不會自動重新啟動**，需要依上面步驟重新啟動。
- `--timeout` 需小於佇列設定的 `retry_after`（預設 90 秒），否則寄信較慢時可能重複寄出。
- 寄送失敗的工作會記錄在資料庫，可用 `php artisan queue:failed` 查看、`php artisan queue:retry all` 重送。

**7. 上線後在後台完成設定**

登入後台，到「系統設定」設定：

- **通知與郵件 → 管理員通知信箱**：儲存後只寄給這裡設定的信箱。尚未儲存過時，會寄給 `.env` 的 `MAIL_TO`（若有設定），兩者都沒有則不寄送新申請通知
- 學期資料、借用規則、館別清單


### 更新既有部署

已上線的系統更新程式時：

1. **在本機建置**：同第一次安裝的第 2 步。
2. **上傳程式**：同第 3 步，但**不要上傳 `.env`**（上傳前先從部署資料夾移除），以免覆蓋伺服器的設定。上傳後重新執行第 3 步的權限設定。
3. **更新資料庫結構**：在伺服器的專案目錄執行：

   ```bash
   php artisan config:clear
   php artisan migrate --force
   ```

   - 每次更新都要執行 `migrate --force`（正式環境需要加 `--force` 才會執行），新版本的資料表變更才會套用；已套用過的不會重複執行。
   - **不要**匯入本機資料庫，也**不需要**執行 `db:seed`，否則會覆蓋或補回上線後的資料。
4. **重新啟動佇列程式**（管理員帳號）：執行中的佇列程式仍使用舊版程式碼，需先停止再啟動：

   ```bash
   sudo pkill -f "RoomManager/artisan queue:work"
   nohup sudo -u www-data php /path/to/RoomManager/artisan queue:work --sleep=3 --tries=3 --timeout=60 > /dev/null 2>&1 &
   pgrep -af "RoomManager/artisan queue:work"
   ```


### 管理員帳號

系統沒有新增管理員的頁面，請在伺服器上操作。第一次安裝時會在第 4 步依 `.env` 建立；若當時是從本機匯入資料庫，本機的管理員帳號會一起帶過去。

**之後要新增管理員**：在 `.env` 設定 `ADMIN_USERNAME`、`ADMIN_PASSWORD` 後執行：

```bash
php artisan config:clear   # 有設定快取時讀不到 .env，必須先清除
php artisan db:seed --class=ManagerSeeder --force
```

帳號已存在時不會有任何變更（不會更新密碼）。完成後請把 `ADMIN_*` 從 `.env` 移除。

### 課表匯入

後台「長期借用 → 課表匯入」需要 Python 環境。在專案目錄建立虛擬環境並安裝套件：

```bash
python3 -m venv venv
./venv/bin/pip install -r requirements.txt            # Linux／macOS
# .\venv\Scripts\pip install -r requirements.txt      # Windows
```

並在 `.env` 設定：

| 變數 | Linux／macOS | Windows |
|------|--------------|---------|
| `NFU_SCHEDULE_IMPORT_COMMAND` | `./venv/bin/python` | `./venv/Scripts/python.exe` |
| `NFU_SCHEDULE_IMPORT_SCRIPT` | `./scheduleCLI.py`（預設） | `./scheduleCLI.py`（預設） |

### 執行測試

測試會清空並重建資料庫，請使用獨立的測試資料庫（名稱需包含 `test`，例如 `room_test`）：

```bash
cp .env.testing.example .env.testing
php artisan key:generate --env=testing --force
php artisan config:clear   # 必要：有設定快取時，測試會連到快取中的正式資料庫
php artisan test
```

- 資料庫連線設定以 `phpunit.xml` 為準；本機 MySQL 密碼不同時，可用 `DB_PASSWORD=你的密碼 php artisan test` 覆寫。
- 若 `.env` 的 `APP_URL` 含子路徑（例如 `http://localhost/RoomManager/public/`），測試請求會 404，請以 `APP_URL=http://localhost php artisan test` 執行。


## 專案文件

- 後端架構：[app/README.md](./app/README.md)
- 前端架構：[resources/README.md](./resources/README.md)
