// loader 與 editor 共用的型別。HTTP 規格見 SPEC.md §5。

export type Locale = 'zh-TW' | 'en'

export interface InitOptions {
  /** 必填。中繼模式為 relay 網址；內嵌模式為宿主的 route prefix，例如 `/_feedback`。 */
  endpoint: string
  /** 中繼模式：每次送出前呼叫，取得最新 token。優先於 `token`。 */
  getToken?: () => string | Promise<string>
  /** 中繼模式：固定 token。 */
  token?: string
  /** 內嵌模式：附加的請求 header，例如 `X-CSRF-TOKEN`。 */
  headers?: Record<string, string>
  /** 預設：endpoint 與頁面同源時 `same-origin`，否則 `omit`。 */
  credentials?: RequestCredentials
  site?: string
  release?: string
  locale?: string
  position?: 'bottom-right' | 'bottom-left'
  /**
   * `button`（預設）：顯示浮動按鈕。
   * `none`：不顯示按鈕，由宿主自己的元素開啟——加上 `data-feedback-open` 屬性，或呼叫 `FeedbackWidget.open()`。
   */
  trigger?: 'button' | 'none'
  zIndex?: number
  /** 附加到站台預設清單。 */
  maskSelectors?: string[]
  ignoreSelectors?: string[]
  onSubmitted?: (result: SubmitResult) => void
}

export interface SiteConfig {
  site: string
  types: Array<{ id: string; label: Record<string, string> }>
  allowUpload: boolean
  /** `capture`：按下去直接擷圖。`ask`：先讓使用者選「擷取畫面」或「上傳圖片」（需要 allowUpload）。 */
  imageSource: 'capture' | 'ask'
  maxImageBytes: number
  maskSelectors: string[]
  ignoreSelectors: string[]
}

export interface SubmitResult {
  id: string
  /** 站台設定為只存在本站（destination = local）時沒有 issue，值為 null。 */
  issue: { number: number; url: string } | null
}

export interface ConsoleErrorEntry {
  time: string
  message: string
  stack?: string
}

/** loader 交給 editor 的東西。 */
export interface EditorContext {
  options: InitOptions
  locale: Locale
  /** `<feedback-widget>` 的 shadow root，光箱掛在這裡。 */
  root: ShadowRoot
  host: HTMLElement
  consoleErrors: () => ConsoleErrorEntry[]
  version: string
  /** 光箱（含設定載入失敗的訊息、圖片來源選擇）第一次顯示時呼叫，loader 用它收掉「準備中」。 */
  onShown: () => void
  onClose: () => void
}

export interface EditorModule {
  open(ctx: EditorContext): Promise<void>
}
