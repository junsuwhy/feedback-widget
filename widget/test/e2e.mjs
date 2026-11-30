// 端對端測試：用真的瀏覽器按按鈕、標註、送出，再檢查後端收到的東西。
//
//   npm run build && npm run test:e2e
//
// 預設自己啟動 examples/mock-backend.mjs。要測 Laravel 內嵌模式時，先把範例站與假 GitHub 開起來，再：
//
//   E2E_BASE=http://127.0.0.1:8000 E2E_LOGIN=/login-as-admin E2E_GITHUB=http://127.0.0.1:4010 npm run test:e2e
//
// 其他環境變數：E2E_CHROME（瀏覽器執行檔）、E2E_SHOTS（截圖輸出目錄）。
import { spawn } from 'node:child_process'
import { existsSync, mkdirSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright-core'

const here = dirname(fileURLToPath(import.meta.url))
const shots = process.env.E2E_SHOTS || join(here, '.shots')
const github = process.env.E2E_GITHUB
const login = process.env.E2E_LOGIN
let base = process.env.E2E_BASE
let backend = null

const results = []
function check(name, ok, detail = '') {
  results.push({ name, ok })
  console.log(`${ok ? '  ok  ' : ' FAIL '} ${name}${detail ? ` — ${detail}` : ''}`)
}

async function waitFor(url, ms = 60000) {
  const until = Date.now() + ms
  for (;;) {
    try {
      await fetch(url)
      return
    } catch {
      if (Date.now() > until) throw new Error(`等不到 ${url}`)
      await new Promise((r) => setTimeout(r, 300))
    }
  }
}

if (!base) {
  const port = 4100 + Math.floor(Math.random() * 400)
  backend = spawn(process.execPath, [join(here, '../../examples/mock-backend.mjs'), String(port)], { stdio: 'ignore' })
  base = `http://127.0.0.1:${port}`
}
await waitFor(base + '/')
mkdirSync(shots, { recursive: true })

const executablePath = [process.env.E2E_CHROME, '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser'].find((p) => p && existsSync(p))
const browser = await chromium.launch({ executablePath, args: ['--no-sandbox'], timeout: 180000 })
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'zh-TW' })
const page = await context.newPage()
page.setDefaultTimeout(60000)
const pageErrors = []
page.on('pageerror', (e) => pageErrors.push(String(e)))

/** 後端目前收到幾筆、最後一筆長什麼樣（mock 後端與假 GitHub 的格式不同）。 */
async function received() {
  if (github) {
    const data = await (await fetch(github + '/_inspect')).json()
    return { count: data.issues.length, last: data.issues.at(-1), assets: data.assets }
  }
  const data = await (await fetch(base + '/_received')).json()
  return { count: data.length, last: data.at(-1) }
}

async function failNext() {
  if (github) await fetch(github + '/_fail?issue=1', { method: 'POST' })
  else await fetch(base + '/_mode?status=502', { method: 'POST' })
}

try {
  if (login) await page.goto(base + login)
  await page.goto(base + '/')

  // ---- loader
  const fab = page.locator('feedback-widget button.fab')
  await fab.waitFor()
  check('浮動按鈕出現', await fab.isVisible())
  check('editor 尚未載入', (await page.evaluate(() => performance.getEntriesByType('resource').filter((r) => r.name.includes('/widget/editor.')).length)) === 0)

  // 製造一筆 console error，並把頁面往下捲一點
  await page.evaluate(() => console.error(new Error('e2e 測試用的錯誤')))
  await page.evaluate(() => window.scrollTo(0, 120))
  const before = await received()

  // ---- 開啟光箱
  await fab.click()
  const dialog = page.locator('feedback-widget .dialog')
  await dialog.waitFor()
  check('光箱開啟', await dialog.isVisible())
  const area = page.locator('feedback-widget mjs-marker-area')
  await area.waitFor()
  await page.waitForTimeout(800)
  await page.screenshot({ path: join(shots, '1-opened.png') })

  const types = await page.locator('feedback-widget .types input').count()
  check('類型選項來自 /v1/config', types >= 1, `${types} 個`)

  // ---- 驗證：空白送出
  await page.locator('feedback-widget button[type=submit]').click()
  check('未填標題顯示錯誤', await page.locator('feedback-widget #fw-title-msg').isVisible())
  check('未勾確認顯示錯誤', await page.locator('feedback-widget #fw-consent-msg').isVisible())
  check('空白送出沒有打到後端', (await received()).count === before.count)

  // ---- 標註：框線、塗黑
  const box = await area.boundingBox()
  const drag = async (x1, y1, x2, y2) => {
    await page.mouse.move(box.x + x1, box.y + y1)
    await page.mouse.down()
    await page.mouse.move(box.x + (x1 + x2) / 2, box.y + (y1 + y2) / 2, { steps: 6 })
    await page.mouse.move(box.x + x2, box.y + y2, { steps: 6 })
    await page.mouse.up()
    await page.waitForTimeout(250)
  }
  await drag(box.width * 0.25, box.height * 0.3, box.width * 0.5, box.height * 0.5)
  await page.locator('feedback-widget button[data-tool=cover]').click()
  await drag(box.width * 0.6, box.height * 0.55, box.width * 0.8, box.height * 0.75)
  await page.locator('feedback-widget button[data-tool=arrow]').click()
  await drag(box.width * 0.15, box.height * 0.8, box.width * 0.35, box.height * 0.65)
  const markers = await page.evaluate(() => document.querySelector('feedback-widget').shadowRoot.querySelector('mjs-marker-area').getState().markers.map((x) => x.typeName))
  check('三種標註都畫上去了', markers.join() === 'FrameMarker,CoverMarker,ArrowMarker', markers.join())
  const undoEnabled = await page.locator('feedback-widget .toolbar .group:last-child button').first().isEnabled()
  check('畫了標註之後可以復原', undoEnabled)
  await page.screenshot({ path: join(shots, '2-annotated.png') })

  // ---- 填表
  await page.locator('feedback-widget input[name=title]').fill('報名表的日期欄位跑版 @someone')
  await page.locator('feedback-widget textarea[name=description]').fill('手機寬度下日期欄位擠在一起。\n| 這行有直線 | 和 <b>標籤</b>')
  await page.locator('feedback-widget input[name=consent]').check()

  // ---- 失敗後保留內容
  await failNext()
  await page.locator('feedback-widget button[type=submit]').click()
  const alert = page.locator('feedback-widget .alert')
  await alert.waitFor()
  check('後端 502 時顯示錯誤訊息', (await alert.textContent()).length > 0, await alert.textContent())
  check('失敗後標題還在', (await page.locator('feedback-widget input[name=title]').inputValue()).startsWith('報名表'))
  check('失敗後送出按鈕恢復可按', await page.locator('feedback-widget button[type=submit]').isEnabled())
  await page.screenshot({ path: join(shots, '3-error.png') })

  // ---- 重送成功
  const afterFail = await received()
  await page.locator('feedback-widget button[type=submit]').click()
  const done = page.locator('feedback-widget .done')
  await done.waitFor()
  const href = await done.locator('a').getAttribute('href')
  check('成功畫面有 issue 連結', /\/issues\/\d+$/.test(href || ''), href)
  await page.screenshot({ path: join(shots, '4-done.png') })

  const after = await received()
  check('後端多了一筆', after.count === afterFail.count + 1, `${afterFail.count} → ${after.count}`)

  if (github) {
    const issue = after.last
    check('issue 標題帶類型前綴', /^\[.+\] 報名表的日期欄位跑版/.test(issue.title), issue.title)
    check('issue 本文引用 GitHub 附件網址', /!\[screenshot\]\(https:\/\/github\.com\/user-attachments\/assets\/[\w-]+\)/.test(issue.body))
    check('issue 本文的 @mention 已跳脫', !/@someone/.test(issue.body) || /@​someone/.test(issue.body))
    check('issue 本文含 console error', issue.body.includes('e2e 測試用的錯誤'))
    check('issue 本文含頁面網址', issue.body.includes(base + '/'))
    check('附件已上傳', after.assets.length >= 1, `${after.assets.at(-1)?.bytes} bytes`)
    console.log('\n----- issue body -----\n' + issue.body + '\n----------------------')
  } else {
    const { payload, image } = after.last
    check('payload.title', payload.title === '報名表的日期欄位跑版 @someone')
    check('payload.source = capture', payload.source === 'capture')
    check('payload.consent = true', payload.consent === true)
    check('payload.page.url', payload.page.url === base + '/', payload.page.url)
    check('payload.env.viewport', payload.env.viewport.width === 1440 && payload.env.viewport.height === 900)
    check('payload.env.browser', payload.env.browser.name !== 'Unknown', `${payload.env.browser.name} ${payload.env.browser.version} / ${payload.env.os.name} ${payload.env.os.version}`)
    check('payload.release', payload.release === 'v2026.11.0')
    check('payload.consoleErrors 有收到', payload.consoleErrors.some((e) => e.message.includes('e2e 測試用的錯誤')))
    check('payload.widgetVersion', /^\d+\.\d+\.\d+$/.test(payload.widgetVersion))
    check('圖片是 PNG 或 JPEG', /image\/(png|jpeg)/.test(image.contentType), `${image.contentType}, ${image.bytes} bytes`)
    check('圖片未超過 5 MB', image.bytes <= 5 * 1024 * 1024)
  }

  // ---- 關閉後可以再開
  await done.locator('button').click()
  await dialog.waitFor({ state: 'detached' })
  check('完成後光箱關閉、按鈕回來', await fab.isVisible())
  check('頁面可以再捲動', (await page.evaluate(() => document.documentElement.style.overflow)) !== 'hidden')

  // ---- 放棄確認
  await fab.click()
  await dialog.waitFor()
  await page.locator('feedback-widget input[name=title]').fill('打到一半')
  await page.keyboard.press('Escape')
  check('有內容時按 Esc 會先問要不要放棄', await page.locator('feedback-widget .confirm').isVisible())
  await page.locator('feedback-widget .confirm .btn.danger').click()
  await dialog.waitFor({ state: 'detached' })
  check('放棄後光箱關閉', (await dialog.count()) === 0)

  // ---- 窄螢幕
  await page.setViewportSize({ width: 390, height: 780 })
  await fab.click()
  await dialog.waitFor()
  await page.waitForTimeout(600)
  await page.screenshot({ path: join(shots, '5-mobile.png') })
  const overflowX = await page.evaluate(() => {
    const d = document.querySelector('feedback-widget').shadowRoot.querySelector('.dialog')
    return d.scrollWidth - d.clientWidth
  })
  check('窄螢幕沒有水平捲動', overflowX <= 1, `溢出 ${overflowX}px`)

  // ---- 上傳圖片備援、getToken 與 401 重取（只有 mock 後端能模擬）
  if (!github) {
    await page.setViewportSize({ width: 1440, height: 900 })
    await page.evaluate(() => {
      window.__tokens = 0
      FeedbackWidget.init({ endpoint: '/', getToken: async () => 'tok-' + ++window.__tokens })
    })
    // 上一段的光箱還開著就重新 init：舊的光箱移除，頁面捲動鎖要解開
    check('光箱開著時重新 init 會解除捲動鎖', (await dialog.count()) === 0 && (await page.evaluate(() => document.documentElement.style.overflow)) !== 'hidden')
    await fab.click()
    await dialog.waitFor()
    const lastImage = (await received()).last.image.file
    await page.locator('feedback-widget input[type=file]').setInputFiles(lastImage)
    await page.locator('feedback-widget .imgbar .link', { hasText: '改回擷圖' }).waitFor()
    check('上傳圖片後可以改回擷圖', true)
    await page.locator('feedback-widget input[name=title]').fill('用上傳的圖')
    await page.locator('feedback-widget input[name=consent]').check()
    await fetch(base + '/_mode?status=401', { method: 'POST' })
    await page.locator('feedback-widget button[type=submit]').click()
    await page.locator('feedback-widget .done').waitFor()
    const last = (await received()).last
    check('上傳圖片時 payload.source = upload', last.payload.source === 'upload')
    const tokens = await page.evaluate(() => window.__tokens)
    check('401 之後重取 token 並重送成功', last.headers.authorization === `Bearer tok-${tokens}` && tokens >= 3, `getToken 呼叫 ${tokens} 次，最後帶 ${last.headers.authorization}`)
    await page.locator('feedback-widget .done button').click()
    await dialog.waitFor({ state: 'detached' })

    // ---- 不顯示浮動按鈕，由宿主的選單項目開啟；先選圖片來源；只存在本站（沒有 issue）
    const post = (path, body) => fetch(base + path, { method: 'POST', body: body ? JSON.stringify(body) : undefined })
    await post('/_config', { imageSource: 'ask' })
    await post('/_mode?local=1')
    await page.evaluate(() => FeedbackWidget.init({ endpoint: '/', trigger: 'none' }))
    check('trigger = none 時沒有浮動按鈕', !(await fab.isVisible()))
    const menu = page.locator('header [data-feedback-open]')
    const choices = page.locator('feedback-widget .choices')

    await menu.click()
    await choices.waitFor()
    check('選單項目開啟後先問圖片來源', (await choices.locator('.choice').count()) === 2)
    check('還沒選來源前不顯示標註光箱', (await dialog.count()) === 0)
    check('光箱出現後「準備中」提示就收掉', !(await page.locator('feedback-widget .tip').isVisible()))
    await page.waitForTimeout(300)
    await page.screenshot({ path: join(shots, '6-choose-source.png') })
    await page.keyboard.press('Escape')
    await choices.waitFor({ state: 'detached' })
    check('選來源時按 Esc 會關閉', (await page.evaluate(() => document.documentElement.style.overflow)) !== 'hidden')
    check('關閉後焦點回到選單項目', await menu.evaluate((el) => document.activeElement === el))

    // 選「擷取目前畫面」
    await menu.click()
    await choices.locator('[data-source=capture]').click()
    await dialog.waitFor()
    await area.waitFor()
    await page.locator('feedback-widget input[name=title]').fill('從選單回報')
    await page.locator('feedback-widget input[name=consent]').check()
    await page.locator('feedback-widget button[type=submit]').click()
    await page.locator('feedback-widget .done').waitFor()
    check('選擷圖時 payload.source = capture', (await received()).last.payload.source === 'capture')
    check('沒有 issue 時成功畫面不顯示連結', (await page.locator('feedback-widget .done a').count()) === 0)
    check('沒有 issue 時顯示「已送出回報」', (await page.locator('feedback-widget .done h3').textContent()).includes('已送出回報'))
    await page.screenshot({ path: join(shots, '7-done-local.png') })
    await page.locator('feedback-widget .done button').click()
    await dialog.waitFor({ state: 'detached' })

    // 選「上傳圖片」：格式不對要留在原畫面，選對了進光箱
    await menu.click()
    const picker = page.locator('feedback-widget .box input[type=file]')
    await picker.setInputFiles({ name: 'fake.png', mimeType: 'image/png', buffer: Buffer.from('這不是圖片') })
    await page.locator('feedback-widget .box .alert').waitFor()
    check('上傳的不是圖片時留在選擇畫面並提示', (await dialog.count()) === 0)
    await picker.setInputFiles(lastImage)
    await dialog.waitFor()
    await area.waitFor()
    const recapture = page.locator('feedback-widget .imgbar .link', { hasText: '改回擷圖' })
    check('選上傳後可以改用擷圖', await recapture.isVisible())
    await page.locator('feedback-widget input[name=title]').fill('從選單上傳')
    await page.locator('feedback-widget input[name=consent]').check()
    await page.locator('feedback-widget button[type=submit]').click()
    await page.locator('feedback-widget .done').waitFor()
    check('選上傳時 payload.source = upload', (await received()).last.payload.source === 'upload')
    await page.locator('feedback-widget .done button').click()
    await dialog.waitFor({ state: 'detached' })

    // 先上傳、進光箱後才改用擷圖：這時才擷取頁面
    await menu.click()
    await page.locator('feedback-widget .box input[type=file]').setInputFiles(lastImage)
    await dialog.waitFor()
    await recapture.click()
    // 擷圖期間光箱會先收起來，擷完再回來
    await page.locator('feedback-widget input[name=title]').waitFor()
    check('改用擷圖後光箱回來、連結換成「改用上傳圖片」', !(await recapture.isVisible()) && (await page.locator('feedback-widget .imgbar .link', { hasText: '改用上傳圖片' }).isVisible()))
    await page.locator('feedback-widget input[name=title]').fill('上傳後改擷圖')
    await page.locator('feedback-widget input[name=consent]').check()
    await page.locator('feedback-widget button[type=submit]').click()
    await page.locator('feedback-widget .done').waitFor()
    check('上傳後改擷圖時 payload.source = capture', (await received()).last.payload.source === 'capture')

    await post('/_config', {})
    await post('/_mode?local=0')
  }

  check('頁面沒有未捕捉的例外', pageErrors.length === 0, pageErrors.join(' | '))
} catch (err) {
  check('測試流程中斷', false, String(err))
  await page.screenshot({ path: join(shots, 'failure.png') }).catch(() => {})
} finally {
  await browser.close()
  backend?.kill()
}

const failed = results.filter((r) => !r.ok)
console.log(`\n${results.length - failed.length}/${results.length} 通過。截圖在 ${shots}`)
process.exit(failed.length ? 1 : 0)
