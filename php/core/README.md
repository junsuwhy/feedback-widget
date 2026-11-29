# feedback-widget/core

feedback-widget 的框架無關 PHP 核心，只依賴 PSR-7／PSR-17／PSR-18。Laravel adapter（`php/laravel`）
以及之後的 WordPress plugin、Drupal module 都以它為基礎。

| 類別 | 職責 |
| --- | --- |
| `PayloadValidator` | 驗證並正規化 `POST /v1/feedback` 的 payload（SPEC §5.3） |
| `ImageInspector` | 以 magic bytes 判斷 PNG／JPEG／WebP，檢查大小與尺寸（SPEC §15） |
| `IssueFormatter` | 組 issue 標題、本文、label（SPEC §8；以 `spec/conformance/` 為準） |
| `GitHub\GitHubClient` | 查 repo id、上傳圖片附件（SPEC §11）、開 issue |
| `Submission\SubmissionProcessor` | 依送出紀錄的狀態續做到開單完成（SPEC §10），第一次送出與重試共用 |
| `Submission\SubmissionStore` | 送出紀錄與圖片備份檔的儲存介面，由宿主實作 |
| `TokenSigner` | 中繼模式的短效 token（SPEC §6） |
| `FeedbackException` | 帶有錯誤碼與 HTTP status，可直接轉成錯誤回應 |

測試（在 repo 根目錄，需掛載整個 repo 才讀得到 conformance 測試資料）：

```bash
docker run --rm -v "$PWD":/repo -w /repo/php/core composer:2 sh -c 'composer install && vendor/bin/phpunit'
```
