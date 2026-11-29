# widget

瀏覽器端：右下角的浮動按鈕（loader）與擷圖、標註、表單的光箱（editor）。規格見根目錄 `SPEC.md` §4.1、§5、§7。

## 建置

```bash
npm install
npm run build            # 產生 dist/
npm run build -- --sync  # 另外把 dist/ 複製到 ../php/laravel/resources/widget/
npm run typecheck
```

產出：

| 檔案 | 說明 |
| --- | --- |
| `dist/widget.js` | loader，classic script（可加 `defer`），約 2.5 KB gzip |
| `dist/widget/editor.<hash>.js` | editor，ES module，按下按鈕時才由 loader 動態 `import()` |
| `dist/widget/THIRD-PARTY-LICENSES.txt` | 隨附套件的授權條款 |

loader 以自己的 `<script src>` 推算 editor 的網址，所以兩個檔案要維持相對位置：`{base}/widget.js` 與 `{base}/widget/editor.<hash>.js`。

## 本機試用

```bash
npm run build
node ../examples/mock-backend.mjs   # http://127.0.0.1:4000/
```

`examples/mock-backend.mjs` 不會真的開 issue，只把收到的圖片存到 `examples/.received/`。

## 原始碼

| 路徑 | 職責 |
| --- | --- |
| `src/loader/index.ts` | `window.FeedbackWidget`（`init`／`open`／`destroy`）、`<feedback-widget>` 元件、收集 console error、`data-auto-init` |
| `src/editor/index.ts` | 流程：取設定 → 擷圖 → 光箱 → 送出 |
| `src/editor/capture.ts` | snapdom 擷取可視區（失敗退回 html-to-image）、壓到大小上限內 |
| `src/editor/annotate.ts` | 標註工具列（marker.js 3 本身不附 UI） |
| `src/editor/api.ts` | `GET v1/config`、`POST v1/feedback`、401 時重取 token |
| `src/editor/env.ts` | 環境資料與自寫的小型 UA 解析 |
| `src/editor/i18n.ts` | `zh-TW`、`en` 文字 |

## 目前的限制

- mask 清單（`[data-feedback-mask]`、`input[type=password]` 等）與 ignore 清單目前都是「留白但保留版面」。SPEC §9 的實心色塊覆蓋排在 M4。
- marker.js 3 是 linkware 授權，標註區角落的 marker.js 連結必須保留。
