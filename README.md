# feedback-widget

讓有管理權限的人在任何頁面「看到問題 → 截圖標註 → 一鍵開 GitHub issue」；也可以設定成只存在本站，不連 GitHub。規格與設計決策見 [`SPEC.md`](SPEC.md)。

## 目前做到哪裡

| 部分 | 狀態 |
| --- | --- |
| `widget/` 瀏覽器端（浮動按鈕、擷圖、標註、表單） | 可用 |
| `php/core/` 框架無關的 PHP 核心 | 可用 |
| `php/laravel/` Laravel adapter，**內嵌模式** | 可用 |
| 選單觸發（`trigger: none` + `data-feedback-open`）、先選擷圖或上傳（`image_source: ask`）、只存在本站（`destination: local`） | 可用；本站的檢視頁面由宿主自己做 |
| `php/laravel/` 中繼模式（簽 token、輸出 script） | 已寫好並有單元測試；中繼服務還沒做，無法端對端驗證 |
| `relay/` Rust 中繼服務 | 尚未開始 |
| 失敗重試、備份檔到期清除（M3），自動遮蔽、WordPress、Drupal（M4） | 尚未開始 |

還沒對真的 GitHub 送過：所有測試都是對 `examples/fake-github.mjs`。SPEC §17 關於附件端點的待查證事項（fine-grained PAT 需要的權限、私有 repo 附件的可見度）仍然要實測。

## 在 Laravel 專案使用

三個步驟：設定 `.env` 的 repo 與 PAT、定義 `feedback-widget.submit` 這個 Gate、在 layout 放 `@feedbackWidget`。
完整說明見 [`php/laravel/README.md`](php/laravel/README.md)。

## 目錄

```
widget/        TypeScript：loader 與 editor
php/core/      PHP 核心：驗證、圖片檢查、issue 格式、GitHub client、送出流程
php/laravel/   Laravel adapter；resources/widget/ 是 widget 的建置產物
spec/          conformance 測試資料（issue 格式），PHP 與之後的 Rust 共用
examples/      純 HTML 範例頁、不開 issue 的假後端、假 GitHub
```

`php/laravel/resources/widget/` 的檔案是建置產物，但有進版控：這樣用 composer 引用套件的專案不需要 Node。
改了 `widget/` 之後要執行 `npm run build:sync` 更新它。

## 開發

```bash
# widget
cd widget && npm install
npm run build:sync        # 建置並同步到 php/laravel/resources/widget/
npm run typecheck
npm run test:e2e          # 用真的瀏覽器對假後端跑完整流程

# PHP（本機沒有 PHP 時用 Docker）
docker run --rm -v "$PWD":/repo -w /repo/php/core    composer:2 sh -c 'composer install && vendor/bin/phpunit'
docker run --rm -v "$PWD":/repo -w /repo/php/laravel composer:2 sh -c 'composer install && vendor/bin/phpunit'
```

只想看操作流程：`node examples/mock-backend.mjs`，開 <http://127.0.0.1:4000/>。

對 Laravel 範例站跑端對端測試：依 `php/laravel/README.md` 啟動範例站，另外開 `node examples/fake-github.mjs`，
把 `FEEDBACK_GITHUB_API_BASE`、`FEEDBACK_GITHUB_UPLOADS_BASE` 指向它，然後：

```bash
cd widget
E2E_BASE=http://127.0.0.1:8000 E2E_LOGIN=/login-as-admin E2E_GITHUB=http://127.0.0.1:4010 npm run test:e2e
```
