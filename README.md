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

```bash
php artisan serve      # 後端
npm run dev            # 前端（Vite）
php artisan queue:work # 寄信走佇列，需另外執行才會寄出
```



### 正式環境部署

在本機準備好專案與資料庫後，上傳到伺服器。建議另外 clone 一份專門用來部署的資料夾，避免影響開發中的專案。

> [!WARNING]
> **請勿隨意使用伺服器的管理員帳號。**
> 整個架設過程（上傳、設定權限、測試）都使用一般帳號完成，**只有第 6 步「啟用寄信」需要管理員帳號**，完成後請立即登出。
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

- 管理員通知信箱**不在 `.env` 設定**，上線後到後台「系統設定 → 通知與郵件」設定（見第 6 步）。

**2. 在本機建置**

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan config:clear   # 避免把本機的設定快取一起上傳
```

建置完成後可刪除 `node_modules/`，伺服器上不需要。

**3. 資料庫**

從本機的 phpMyAdmin（或 HeidiSQL）匯出資料庫為 `.sql` 檔，再到伺服器的 phpMyAdmin 建立資料庫並匯入。**資料庫名稱需與 `.env` 的 `DB_DATABASE` 相同。**

若要以全新的資料庫上線，可改為建立空的資料庫，上傳專案後在伺服器執行：

```bash
php artisan migrate --force
php artisan db:seed --force   # 只在全新安裝時執行一次（重複執行會產生重複的節次、教室資料）
```
> 只在第一次使用這指令，其他情況不要使用--force

**4. 上傳到伺服器**

以**一般帳號**透過 SFTP 連線伺服器，**不要使用管理員帳號上傳**。

```
put -r /本地端要上傳的資料夾位址 /遠端主機要存放檔案的位址
```

上傳完成後，在專案的上一層目錄執行 `ll`，確認 `RoomManager` 資料夾的擁有者為 `csieweb www-data`。若不是，執行：

```bash
chown -R csieweb:www-data RoomManager
chmod -R 775 RoomManager
```

`storage/` 與 `bootstrap/cache/` 必須可由網頁伺服器（`www-data`）寫入。

**5. 測試**

- 前台：開啟 `https://csieoffice3.nfu.edu.tw/RoomManager/Home`，能看到教室列表與節次表即成功
- 後台：開啟 `https://csieoffice3.nfu.edu.tw/RoomManager/admin/login`，能以管理員帳號登入即成功

出現錯誤時，查看伺服器上的 `storage/logs/laravel.log`。

**6. 啟用寄信**

申請通知、審核結果等郵件都透過佇列寄送，必須有程式在背景持續執行。

> [!IMPORTANT]
> 這是**唯一需要管理員帳號的步驟**（需要 `sudo`）。只執行以下指令，完成後立即登出，不要用管理員帳號做其他操作。

以伺服器的管理員帳號登入，在專案目錄下執行：

```bash
nohup sudo -u www-data php artisan queue:work --sleep=3 --tries=3 --timeout=90 > /dev/null 2>&1 &
```

確認是否已在執行：

```bash
ps aux | grep "queue:work"
```

注意事項：

- **主機重開機、程式異常結束或更新程式後，需要再執行一次上面的指令**（不會自動重新啟動）。
- 停止：`sudo pkill -f "artisan queue:work"`
- 寄送失敗的工作會記錄在資料庫，可用 `php artisan queue:failed` 查看、`php artisan queue:retry all` 重送。

**7. 上線後在後台完成設定**

登入後台，到「系統設定」設定：

- **通知與郵件 → 管理員通知信箱**：未設定時不會寄送新申請通知
- 學期資料、借用規則、館別清單


### 管理員帳號

系統沒有新增管理員的頁面，請在伺服器上操作。若第 3 步是從本機匯入資料庫，本機的管理員帳號會一起帶過去。

**建立第一個管理員**：在 `.env` 設定 `ADMIN_USERNAME`、`ADMIN_PASSWORD` 後執行：

```bash
php artisan db:seed --class=ManagerSeeder --force
```

帳號已存在時不會有任何變更（不會更新密碼）。

### 課表匯入

後台「長期借用 → 課表匯入」需要 Python 環境：

```bash
python -m venv venv
./venv/Scripts/pip install -r requirements.txt
```

並在 `.env` 設定 `NFU_SCHEDULE_IMPORT_COMMAND`（Python 執行檔，例如 `./venv/Scripts/python.exe`）與 `NFU_SCHEDULE_IMPORT_SCRIPT`（預設 `./scheduleCLI.py`）。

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
