// loader：浮動按鈕（或宿主自己的觸發元素）與公開 API。editor 在按下按鈕時才動態載入。
// 這支檔案要保持很小（目標 < 5 KB gzip），不要引入擷圖或標註相關的東西。
import type { ConsoleErrorEntry, EditorModule, InitOptions, Locale } from '../shared/types'
import { isoWithOffset } from '../shared/time'

declare const __WIDGET_VERSION__: string
declare const __EDITOR_FILE__: string

const TAG = 'feedback-widget'
const MAX_CONSOLE_ERRORS = 20

// classic script 執行當下才拿得到 currentScript，之後用它推算 editor 的網址。
const script = document.currentScript as HTMLScriptElement | null
const scriptSrc = script?.src || ''

// ---------------------------------------------------------------- console error 收集

const consoleErrors: ConsoleErrorEntry[] = []

function record(message: string, stack?: string): void {
  consoleErrors.push({
    time: isoWithOffset(),
    message: message.slice(0, 2000),
    ...(stack ? { stack: stack.slice(0, 4000) } : {}),
  })
  if (consoleErrors.length > MAX_CONSOLE_ERRORS) consoleErrors.shift()
}

function describe(value: unknown): string {
  if (value instanceof Error) return `${value.name}: ${value.message}`
  if (typeof value === 'string') return value
  try {
    return JSON.stringify(value) ?? String(value)
  } catch {
    return String(value)
  }
}

const originalConsoleError = console.error
console.error = function (...args: unknown[]) {
  try {
    const err = args.find((a) => a instanceof Error) as Error | undefined
    record(args.map(describe).join(' '), err?.stack)
  } catch {
    // 收集失敗不可以影響宿主
  }
  return originalConsoleError.apply(console, args)
}
addEventListener('error', (ev) => {
  // 資源載入失敗（img、script）沒有 message，略過
  if (ev.message) record(ev.message, ev.error instanceof Error ? ev.error.stack : undefined)
})
addEventListener('unhandledrejection', (ev) => {
  const reason = ev.reason as unknown
  record('Unhandled rejection: ' + describe(reason), reason instanceof Error ? reason.stack : undefined)
})

// ---------------------------------------------------------------- 浮動按鈕

const LABELS: Record<Locale, { open: string; loading: string; failed: string }> = {
  'zh-TW': { open: '回報問題', loading: '準備中…', failed: '回報工具載入失敗，請再試一次' },
  en: { open: 'Report an issue', loading: 'Preparing…', failed: 'Could not load the feedback tool. Try again.' },
}

const OPEN_ATTR = 'data-feedback-open'

const BUTTON_CSS = `
:host{all:initial;position:fixed;inset:0;pointer-events:none;font-family:system-ui,-apple-system,"Segoe UI","Noto Sans TC","PingFang TC","Microsoft JhengHei",sans-serif}
.fab{pointer-events:auto;position:absolute;bottom:20px;width:48px;height:48px;border-radius:50%;border:0;padding:0;cursor:pointer;background:#1f2430;color:#fff;display:grid;place-items:center;box-shadow:0 2px 6px rgba(0,0,0,.25),0 8px 24px rgba(0,0,0,.18);transition:transform .15s ease,background .15s ease}
.fab.right{right:20px}.fab.left{left:20px}
.fab:hover{background:#343b4d;transform:translateY(-1px)}
.fab:focus-visible{outline:3px solid #7aa2ff;outline-offset:2px}
.fab[disabled]{cursor:progress}
.fab svg{width:22px;height:22px}
.fab[disabled] svg{animation:spin 1s linear infinite}
.tip{pointer-events:none;position:absolute;bottom:30px;white-space:nowrap;background:#1f2430;color:#fff;font-size:13px;line-height:1;padding:8px 10px;border-radius:6px;opacity:0;transition:opacity .15s}
.tip.right{right:78px}.tip.left{left:78px}
.tip.solo.right{right:20px}.tip.solo.left{left:20px}
[hidden]{display:none!important}
.fab:hover+.tip,.fab:focus-visible+.tip,.tip.show{opacity:1}
.tip.error{background:#b3261e}
@keyframes spin{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){.fab,.tip{transition:none}.fab[disabled] svg{animation:none}}
@media print{:host{display:none}}
`

const ICON_FLAG =
  '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 21V4"/><path d="M5 4h11l-2 4 2 4H5"/></svg>'
const ICON_SPIN =
  '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg>'

function resolveLocale(value?: string): Locale {
  const lang = (value || document.documentElement.lang || navigator.language || 'en').toLowerCase()
  return lang.startsWith('zh') ? 'zh-TW' : 'en'
}

interface State {
  options: InitOptions
  locale: Locale
  host: HTMLElement
  root: ShadowRoot
  fab: HTMLButtonElement
  tip: HTMLElement
  /** trigger = none 時沒有浮動按鈕，fab 一直是隱藏的。 */
  showFab: boolean
  /** 這次是從哪個元素開啟的（宿主的選單項目等），關閉後把焦點還給它。 */
  opener: HTMLElement | null
  /** 開啟光箱前頁面的 overflow；光箱還開著就被 destroy 時用來解除捲動鎖。 */
  pageOverflow: string
  busy: boolean
  editorOpen: boolean
}

let state: State | null = null
let editorPromise: Promise<EditorModule> | null = null

function loadEditor(): Promise<EditorModule> {
  if (!editorPromise) {
    const url = new URL(__EDITOR_FILE__, scriptSrc || location.href).href
    editorPromise = import(/* @vite-ignore */ url) as Promise<EditorModule>
    editorPromise.catch(() => {
      editorPromise = null
    })
  }
  return editorPromise
}

function setBusy(s: State, busy: boolean): void {
  s.busy = busy
  s.fab.disabled = busy
  s.fab.innerHTML = busy ? ICON_SPIN : ICON_FLAG
  const label = busy ? LABELS[s.locale].loading : LABELS[s.locale].open
  s.fab.setAttribute('aria-label', label)
  s.tip.textContent = label
  s.tip.classList.remove('error')
  s.tip.classList.toggle('show', busy)
  if (busy) s.opener?.setAttribute('aria-busy', 'true')
  else s.opener?.removeAttribute('aria-busy')
}

async function open(opener?: unknown): Promise<void> {
  const s = state
  if (!s || s.busy || s.editorOpen) return
  s.opener = opener instanceof HTMLElement ? opener : null
  setBusy(s, true)
  try {
    const editor = await loadEditor()
    if (state !== s) return
    s.editorOpen = true
    s.pageOverflow = document.documentElement.style.overflow
    await editor.open({
      options: s.options,
      locale: s.locale,
      root: s.root,
      host: s.host,
      consoleErrors: () => consoleErrors.slice(),
      version: __WIDGET_VERSION__,
      // 光箱一出現就收掉「準備中」並藏起按鈕（選圖片來源時 editor.open 還沒 resolve）
      onShown: () => {
        setBusy(s, false)
        s.fab.hidden = true
        s.tip.hidden = true
      },
      onClose: () => {
        s.editorOpen = false
        s.fab.hidden = !s.showFab
        s.tip.hidden = false
        if (s.opener?.isConnected) s.opener.focus()
        else if (s.showFab) s.fab.focus()
        s.opener = null
      },
    })
    // 擷圖失敗又不能上傳等情況下，光箱可能沒出現過就結束了
    setBusy(s, false)
  } catch (err) {
    originalConsoleError.call(console, '[feedback-widget]', err)
    s.editorOpen = false
    setBusy(s, false)
    s.tip.textContent = LABELS[s.locale].failed
    s.tip.classList.add('show', 'error')
    setTimeout(() => s.tip.classList.remove('show', 'error'), 4000)
  }
}

function init(options: InitOptions): void {
  if (!options || !options.endpoint) throw new Error('[feedback-widget] init() 需要 endpoint')
  destroy()

  const host = document.createElement(TAG)
  // 擷圖時要排除自己
  host.setAttribute('data-feedback-ignore', '')
  host.style.zIndex = String(options.zIndex ?? 2147483000)
  const root = host.attachShadow({ mode: 'open' })
  const side = options.position === 'bottom-left' ? 'left' : 'right'
  const showFab = options.trigger !== 'none'

  const style = document.createElement('style')
  style.textContent = BUTTON_CSS
  const fab = document.createElement('button')
  fab.type = 'button'
  fab.className = `fab ${side}`
  fab.part.add('button')
  const tip = document.createElement('div')
  tip.className = `tip ${side}${showFab ? '' : ' solo'}`
  fab.hidden = !showFab
  tip.setAttribute('role', 'status')
  root.append(style, fab, tip)

  state = { options, locale: resolveLocale(options.locale), host, root, fab, tip, showFab, opener: null, pageOverflow: '', busy: false, editorOpen: false }
  setBusy(state, false)
  fab.addEventListener('click', () => void open())
  document.body.appendChild(host)
}

function destroy(): void {
  if (!state) return
  // 光箱跟著 host 一起移除，它鎖住的頁面捲動要在這裡還原
  if (state.editorOpen) document.documentElement.style.overflow = state.pageOverflow
  state.host.remove()
  state = null
}

if (!customElements.get(TAG)) {
  customElements.define(TAG, class extends HTMLElement {})
}

// 宿主自己的觸發元素：任何帶 data-feedback-open 的元素（選單項目、頁尾連結…）。
// 掛在 document 上，所以之後才插入或被前端框架換掉的元素也有效；widget 沒有 init 時不攔截。
document.addEventListener('click', (ev) => {
  if (!state || !(ev.target instanceof Element)) return
  const el = ev.target.closest(`[${OPEN_ATTR}]`)
  if (!el) return
  ev.preventDefault()
  void open(el)
})

const api = { init, destroy, open: (opener?: unknown) => open(opener), version: __WIDGET_VERSION__ }
;(window as unknown as { FeedbackWidget: typeof api }).FeedbackWidget = api

// ---------------------------------------------------------------- script 標籤簡寫（SPEC §7.2）

if (script && script.dataset.autoInit !== undefined && script.dataset.endpoint) {
  const d = script.dataset
  const list = (v?: string) => (v ? v.split(',').map((x) => x.trim()).filter(Boolean) : undefined)
  const start = () =>
    init({
      endpoint: d.endpoint!,
      token: d.token,
      site: d.site,
      release: d.release,
      locale: d.locale,
      credentials: d.credentials as RequestCredentials | undefined,
      position: d.position as InitOptions['position'],
      trigger: d.trigger as InitOptions['trigger'],
      zIndex: d.zIndex ? Number(d.zIndex) : undefined,
      maskSelectors: list(d.maskSelectors),
      ignoreSelectors: list(d.ignoreSelectors),
    })
  if (document.body) start()
  else addEventListener('DOMContentLoaded', start, { once: true })
}
