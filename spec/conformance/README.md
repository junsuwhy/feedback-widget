# conformance 測試資料

各語言實作（`php/core`、之後的 `relay/core`）共用的測試資料。實作的輸出必須與這裡的期望值**逐字一致**。
規則有疑義時以測試資料為準；要改規則，先改這裡的資料與說明，再改實作。

## issue-format/

每個 `*.json` 是一筆案例：

```json
{
  "name": "案例說明",
  "input": {
    "id": "送出紀錄的 ULID",
    "site": { "site": "站台代號", "labels": [], "titlePrefix": true, "showReporterEmail": false, "issueLocale": "zh-TW", "types": [] },
    "reporter": { "id": "42", "name": "王小明", "email": null },
    "imageUrl": "https://github.com/user-attachments/assets/…",
    "payload": { "…": "POST /v1/feedback 的 payload（SPEC §5.3）" }
  },
  "expected": { "title": "…", "labels": ["…"], "body": "…" }
}
```

- `site.types[]` 為 `{ id, label: { 語系: 名稱 }, githubLabel? }`。
- 檔案中的 `​` 是零寬空白（ZWSP，U+200B）。
- 測試只涵蓋「組 issue」這一步；`input.payload` 刻意包含未正規化的值（多餘空白、換行、缺欄位），
  因為組 issue 的程式不能假設 payload 一定先經過驗證。

### 標題

1. `title` 單行化（見下）後做 mention 跳脫。
2. `titlePrefix` 為 true 時前面加 `[{類型名稱}] `。類型名稱依序取：`label[issueLocale]` → `label` 中第一個非空的值 → 類型 `id`。

### label

`site.labels` 之後接該類型的 `githubLabel`（有才接），去除重複並保留第一次出現的順序。

### 本文

由下列區塊組成，區塊之間以一個空行（`\n\n`）相隔，結尾沒有換行：

| 順序 | 區塊 | 何時省略 |
| --- | --- | --- |
| 1 | 描述 | 去掉頭尾空白後是空字串 |
| 2 | `![screenshot]({imageUrl})` | 不省略 |
| 3 | 回報人與頁面（兩行，中間只有一個 `\n`） | 不省略 |
| 4 | 環境資料（`<details>` 表格） | 不省略（至少有「來源」一列） |
| 5 | Console errors（`<details>` code fence） | 沒有任何有效的 error |
| 6 | `<!-- feedback-widget: {"id":"…","site":"…"} -->` | 不省略 |

`imageUrl` 必須符合 `^https://[^\s()<>"\\]+$`，否則不得產生 issue（實作應回報錯誤）。

#### 共用的文字處理

- **單行化**：把連續的空白字元（含換行、tab）換成一個半形空白，再去掉頭尾空白。
- **mention 跳脫**：每個「後面緊接 `[A-Za-z0-9]` 的 `@`」之後插入一個 ZWSP。email 裡的 `@` 也會被處理；單獨的 `@` 與後面接中文的 `@` 不動。
- **行內文字** = 單行化 → mention 跳脫 → `<` 換成 `&lt;`、`>` 換成 `&gt;`。
- **表格儲存格** = 行內文字 → `\` 換成 `\\`、`|` 換成 `\|`。
- **code span 內容** = 單行化 → 反引號換成單引號 `'`（不做 mention 跳脫，也不做 HTML 實體化）。

#### 描述

換行統一成 `\n`、去掉頭尾空白，只做 mention 跳脫，其餘 Markdown／HTML 原樣保留（回報人是管理員，允許在描述中使用 Markdown）。

#### 回報人與頁面

```
**回報人**：{name}（id: {id}）
**頁面**：[{text}]({href})
```

- `name`、`id` 用「行內文字」規則；`name` 為空時改用 `id`。
- `showReporterEmail` 為 true 且有 email 時，括號內變成 `id: {id}，email: \`{email}\``（email 用「code span 內容」規則）。
- `text`：`page.title` 單行化後若為空則改用 `page.url`；套用「行內文字」規則，再把 `\`、`[`、`]` 前面加上 `\`。
- `href`：`page.url` 中的空白、`(`、`)`、`<`、`>`、`"`、`\` 分別換成 `%20`、`%28`、`%29`、`%3C`、`%3E`、`%22`、`%5C`，其餘不動。

#### 環境資料

```
<details>
<summary>環境資料</summary>

| 項目 | 值 |
| --- | --- |
| … | … |

</details>
```

列的順序固定，資料缺少時**省略該列**（不輸出空值）：

| 項目 | 值 | 省略條件 |
| --- | --- | --- |
| 瀏覽器 | `{browser.name} {browser.version}`（去尾端空白），儲存格規則 | 沒有 `browser.name` |
| 作業系統 | `{os.name} {os.version}`，同上 | 沒有 `os.name` |
| Viewport | `{width}×{height}`，有 `devicePixelRatio` 時後面加 ` @{dpr}x` | 沒有 `viewport` 的寬或高 |
| 螢幕 | `{width}×{height}` | 沒有 `screen` 的寬或高 |
| 語言／時區 | `{language}／{timezone}`，其中一個缺少時以 `-` 代替，儲存格規則 | 兩個都沒有 |
| 回報時間 | 見下 | `clientTime` 不符合格式 |
| 版本 | `release`，儲存格規則 | 沒有 `release` |
| User-Agent | `` `{userAgent}` ``：code span 內容規則，再把每個直線符號前面加上 `\` | 沒有 `userAgent` |
| 來源 | `source` 為 `upload` 時是 `上傳圖片`，否則 `擷圖`；有 `widgetVersion` 時後面加 `（widget {版本}）` | 不省略 |

- `×` 是 U+00D7；寬高以整數輸出。
- **dpr**：計算 `floor(dpr × 100 + 0.5) / 100`，以最多兩位小數輸出並去掉尾端的 `0` 與小數點（`2` → `2`、`1.5` → `1.5`、`1.3333` → `1.33`）。
- **回報時間**：`clientTime` 必須符合 `YYYY-MM-DDTHH:MM[:SS[.fff]](Z|±HH:MM)`，輸出 `YYYY-MM-DD HH:MM (±HH:MM)`；`Z` 輸出成 `+00:00`。**保留原本的時區位移，不做換算**。

#### Console errors

```
<details>
<summary>Console errors（{有效筆數}）</summary>

{fence}text
{內容}
{fence}

</details>
```

- 每筆 error：`message` 換行統一成 `\n` 並去掉頭尾空白；`stack` 換行統一成 `\n`、去掉尾端空白與開頭的空行（**保留第一行的縮排**）。
  - 兩者都空 → 略過這筆（不計入筆數）。
  - 沒有 `stack` → 只輸出 `message`。
  - 沒有 `message`，或 `stack` 以 `message` 開頭（多數瀏覽器如此）→ 只輸出 `stack`。
  - 其餘 → `message`、換行、`stack`。
  - 有 `time`（單行化後非空）時，最前面加 `[{time}] `。
- 各筆之間以一個空行相隔。
- `fence` 是 N 個反引號，N = max(3, 內容中最長的連續反引號數 + 1)。
- 內容不做 mention 跳脫（code block 內不會觸發通知）。

#### 尾端註解

`<!-- feedback-widget: {"id":"{id}","site":"{site}"} -->`，JSON 不含空白，鍵的順序固定為 `id`、`site`。

## 正規化（驗證階段，不在測試資料內）

收件時 payload 先經過驗證與正規化，之後才存進送出紀錄並組 issue。各實作應採用相同的上限：

| 欄位 | 規則 |
| --- | --- |
| `title` | 必填；單行化；最長 200 字；否則 `invalid_payload` |
| `description` | 選填；最長 10000 字；否則 `invalid_payload` |
| `type` | 必須在站台設定的類型清單內；否則 `invalid_payload` |
| `consent` | 必須是 JSON 的 `true`；否則 `consent_required`（422） |
| `source` | `capture`（預設）或 `upload`；站台 `allow_upload = false` 時 `upload` 回 `forbidden`（403） |
| `page.url` | 必填；`http://` 或 `https://` 開頭、不含空白、最長 2000 字；否則 `invalid_payload` |
| `page.title`／`page.referrer` | 單行化；最長 300／2000 字，超過截斷 |
| `env.*`、`release`、`widgetVersion` | 型別不符就丟棄該欄位；過長截斷 |
| `consoleErrors` | 只留最後 20 筆；`message` 最長 500 字、`stack` 最長 1500 字，超過截斷；沒有 `message` 的丟棄 |
| 其他未知欄位 | 丟棄（包含前端自稱的回報人資訊） |
