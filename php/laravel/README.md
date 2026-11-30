# feedback-widget/laravel

feedback-widget 的 Laravel adapter（Laravel 11／12／13，PHP ≥ 8.2）。

> 測試實際跑過的組合是 Laravel 12 與 13（PHP 8.5）。Laravel 11 寫在相依範圍內但沒有測過：
> 它已停止維護，composer 目前會因為安全公告而拒絕安裝。

- **內嵌模式**（預設）：本站自己收件、把擷圖上傳成 GitHub 附件並開 issue。
- **中繼模式**：本站只負責判斷權限與簽短效 token，由中繼服務收件。

規格見 repo 根目錄的 `SPEC.md`。

## 安裝

套件尚未發佈到 Packagist，先以 path repository 引用（把本 repo 放在宿主專案旁邊，或以 git submodule 引入）：

```json
{
    "repositories": [
        { "type": "path", "url": "../feedback-widget/php/core" },
        { "type": "path", "url": "../feedback-widget/php/laravel" }
    ],
    "require": {
        "feedback-widget/laravel": "^0.1"
    }
}
```

```bash
composer update feedback-widget/laravel
php artisan migrate                                             # 建立 feedback_submissions
php artisan vendor:publish --tag=feedback-widget-config         # 選用：發佈 config/feedback-widget.php
```

widget 的 JS 由套件的 route 直接提供（`/_feedback/widget.js`），不需要 publish 靜態檔。
檔案來自 `resources/widget/`，由 repo 的 widget build 產生。

## 內嵌模式：三個步驟

**1. `.env`**

```dotenv
FEEDBACK_GITHUB_REPO=owner/repo
FEEDBACK_GITHUB_TOKEN=github_pat_xxx    # 專用機器帳號的 PAT，需要該 repo 的 write 權限
FEEDBACK_SITE=my-site                   # 選填，站台代號
FEEDBACK_RELEASE=v2026.11.0             # 選填，會寫進 issue 的環境資料
```

GitHub App 的 installation token 無法上傳附件（SPEC §11），必須用使用者 token。
目標 repo 建議設為私有：擷圖會跟著 repo 的可見度。

**2. 定義誰能回報**（`AppServiceProvider::boot()`）

```php
Gate::define('feedback-widget.submit', fn (User $user) => $user->is_admin);
```

沒有定義這個 Gate 時一律拒絕。不想用 Gate 的話：

```php
use FeedbackWidget\Laravel\Facades\FeedbackWidget;

FeedbackWidget::authorizeUsing(fn ($user, $request) => $user->hasRole('admin'));
```

**3. 在 layout 的 `</body>` 前放一行**

```blade
@feedbackWidget
```

沒有權限的人這一行不會輸出任何東西；API 端每個請求也會再判斷一次。

### 按鈕放在選單裡

不想要右下角的浮動按鈕時，把 `config/feedback-widget.php` 的 `trigger` 設為 `none`，
然後在自己的選單項目加上 `data-feedback-open`。`@feedbackWidget` 仍然要放在 layout 裡（它負責載入 widget）。

```blade
@if (FeedbackWidget::canSubmit())
    <a href="#" data-feedback-open>回報問題</a>
@endif
```

沒有回報權限的人頁面上不會有 widget，這個連結按了沒有作用，所以要用 `FeedbackWidget::canSubmit()` 包起來。

### 先選擷圖或上傳

`image_source` 預設是 `capture`：按下去直接擷取目前畫面，進光箱後仍可改用上傳。
設為 `ask` 會先顯示選擇畫面，讓使用者選「擷取目前畫面」或「上傳圖片」。

### 只存在本站

`destination` 預設是 `github`。設為 `local`（或 `.env` 的 `FEEDBACK_DESTINATION=local`）後不連 GitHub，
不需要 `FEEDBACK_GITHUB_REPO` 與 `FEEDBACK_GITHUB_TOKEN`：回報寫進 `feedback_submissions`（`status = stored`），
圖片長期存在 `backup_disk` 的 `image_dir`（預設 `feedback-widget/images`）。

套件不提供檢視頁面，請在本站自己做，用 `FeedbackWidget\Laravel\Models\Submission` 讀資料：

```php
use FeedbackWidget\Laravel\Models\Submission;

$submissions = Submission::query()->where('status', Submission::STATUS_STORED)->latest()->paginate(20);

// 圖片在不對外的磁碟上，要經過本站自己的權限檢查再輸出：
Route::get('/admin/feedback/{submission}/image', function (Submission $submission) {
    abort_unless($submission->hasImage(), 404);

    return response($submission->imageContents(), 200, ['Content-Type' => $submission->imageMimeType()]);
})->middleware(['auth', 'can:view-feedback']);
```

`title`、`type`、`page_url`、`reporter_name` 是獨立欄位；描述、瀏覽器環境、console error 在 `payload_json`（已轉成陣列）。

### 回報人資料

預設取 `$user->getAuthIdentifier()`、`$user->name`、`$user->email`。欄位不同時：

```php
FeedbackWidget::reporterUsing(fn ($user) => [
    'id' => (string) $user->id,
    'name' => $user->display_name,
    'email' => $user->work_email,
]);
```

email 只存進送出紀錄，不會寫進 issue，除非把 `show_reporter_email` 設為 true。

### 路由

| 路由 | 說明 |
| --- | --- |
| `GET /_feedback/widget.js`、`GET /_feedback/widget/{file}.js` | widget 靜態檔，不需登入 |
| `GET /_feedback/v1/config` | 站台設定（SPEC §5.2） |
| `POST /_feedback/v1/feedback` | 送出回報（SPEC §5.3） |

後兩條掛 `web` middleware（session＋CSRF）加上權限檢查。prefix 與 middleware 可在 config 的
`route_prefix`、`middleware` 修改；要完全自己註冊的話把 `register_routes` 設為 false，再呼叫
`Route::feedbackWidget($prefix, $middleware)`。

錯誤回應一律是 `{ "error": { "code": "...", "message": "..." } }`，CSRF 過期為 419 `csrf_mismatch`。

### 注意事項

- **php.ini 上傳上限**：`upload_max_filesize` 預設只有 2M。`/v1/config` 回報的 `maxImageBytes` 會自動取
  `max_image_bytes` 與 php.ini 上限中較小的那個，widget 會在瀏覽器端把圖壓到這個範圍內（先 PNG，太大改 JPEG、
  再縮小），所以不調也能用；想保留較清楚的擷圖，就把 `upload_max_filesize` 與 `post_max_size` 調到 5 MB 以上。
- **備份檔**：還沒成功開單的圖片放在 `local` 磁碟的 `feedback-widget/pending/`，開單成功就刪除。
  不要把 `backup_disk` 指到 `public`。
- **失敗的送出**：上傳或開單失敗時回 502，紀錄留在 `feedback_submissions`（`status = failed`），備份檔保留。
  背景重試與到期清除是 M3 的工作，尚未實作；`SubmissionProcessor::process()` 已經是「依紀錄狀態續做」，
  之後的重試指令只要對 `failed` 的紀錄再呼叫一次即可。
- **CSP**：有用 `Vite::useCspNonce()` 的話，輸出的 `<script>` 會自動帶上 nonce。
- **route cache**：`php artisan route:cache` 可正常使用。

## 中繼模式

```dotenv
FEEDBACK_WIDGET_MODE=relay
FEEDBACK_RELAY_URL=https://feedback.example-studio.tw
FEEDBACK_RELAY_SECRET=（與中繼服務共用，至少 32 bytes）
FEEDBACK_SITE=example-studio
```

`@feedbackWidget` 會改成載入 `{relay}/widget.js`，並帶上以 `FeedbackWidget::token($user)` 簽的 token
（JWT、HS256、`kid` = 站台代號、效期 `relay.token_ttl` 秒，上限 900；SPEC §6）。
此模式下本站的 `/_feedback/v1/*` 一律回 403，也不需要 GitHub 設定與 migration。

頁面會開很久、想在送出前才取 token 的話，自己做一個 API 回傳 `FeedbackWidget::token()`，
再用 widget 的 `getToken` 選項。

## 開發

本機沒有 PHP 時用 Docker（在 repo 根目錄執行）：

```bash
# 安裝相依套件
docker run --rm -v "$PWD":/repo -w /repo/php/core composer:2 composer install
docker run --rm -v "$PWD":/repo -w /repo/php/laravel composer:2 composer install

# 測試
docker run --rm -v "$PWD":/repo -w /repo/php/core composer:2 vendor/bin/phpunit
docker run --rm -v "$PWD":/repo -w /repo/php/laravel composer:2 vendor/bin/phpunit
```

`php/core` 的測試會讀 `spec/conformance/issue-format/*.json` 逐字比對 issue 格式，所以要掛載整個 repo。

### 範例站（workbench）

`workbench/` 是一個可以實際啟動的小站：`/login-as-admin` 直接登入假管理員，`/` 與 `/orders`
放了表單、表格與標了遮蔽屬性的元素，layout 裡有 `@feedbackWidget`。

```bash
docker run --rm -it -p 8000:8000 \
  -v "$PWD":/repo -w /repo/php/laravel \
  -e FEEDBACK_GITHUB_REPO=owner/repo \
  -e FEEDBACK_GITHUB_TOKEN=github_pat_xxx \
  composer:2 sh -c 'printf "upload_max_filesize=20M\npost_max_size=25M\n" > /usr/local/etc/php/conf.d/uploads.ini \
    && vendor/bin/testbench workbench:build \
    && PHP_CLI_SERVER_WORKERS=4 vendor/bin/testbench serve --no-reload --host=0.0.0.0 --port=8000'
```

開 <http://localhost:8000/login-as-admin>。

- `workbench:build` 會建立 SQLite 資料庫並重跑 migration（每次啟動資料都會清空）。
- 要放到背景執行時，`serve` 後面要加 `< /dev/null`，否則它會卡住不啟動。
- `--no-reload` 是必要的：少了它，`serve` 不會把上面 `-e` 給的環境變數傳給實際處理請求的 PHP 行程。
- 要指向假的 GitHub（端對端測試）時再加：
  `-e FEEDBACK_GITHUB_API_BASE=http://host.docker.internal:9090 -e FEEDBACK_GITHUB_UPLOADS_BASE=http://host.docker.internal:9090`
  （Linux 上另加 `--add-host=host.docker.internal:host-gateway`）。假 GitHub 要實作三個端點：
  `GET /repos/{owner}/{repo}` → `{"id": 1}`、
  `POST /user-attachments/assets` → 201 `{"url": "https://…"}`（必須是 `https://` 網址，否則會被拒絕）、
  `POST /repos/{owner}/{repo}/issues` → 201 `{"number": 1, "html_url": "…"}`。
- 假 GitHub 與真 GitHub 的 repo id 快取是分開的（快取 key 含 `api_base`）。
