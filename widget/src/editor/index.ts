// editor：擷圖 → 光箱（標註＋表單）→ 送出。由 loader 在按下按鈕時動態載入。
import type { EditorContext, SiteConfig, SubmitResult } from '../shared/types'
import { ApiError, NetworkError, fetchConfig, submitFeedback } from './api'
import { createAnnotator, type Annotator } from './annotate'
import { captureViewport, encodeWithinLimit, loadImage, sniffImageType } from './capture'
import { collectEnv, type EnvData } from './env'
import { messages, typeLabel, type Messages } from './i18n'
import { EDITOR_CSS } from './styles'

// SPEC §9 的預設清單。目前 mask 與 ignore 都是「留白但保留版面」，自動色塊覆蓋在 M4。
const DEFAULT_MASK = [
  '[data-feedback-mask]',
  '.rr-mask',
  '[data-private]',
  '[data-sentry-mask]',
  '.sentry-mask',
  '[data-clarity-mask="true"]',
  '[data-hj-suppress]',
  'input[type=password]',
]
const DEFAULT_IGNORE = ['[data-feedback-ignore]', '.rr-block', '[data-sentry-block]', '.ph-no-capture', 'feedback-widget']

const ICON_X =
  '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>'
const ICON_CHECK =
  '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/></svg>'

type Attrs = Record<string, string | boolean | undefined>

function h<K extends keyof HTMLElementTagNameMap>(tag: K, attrs: Attrs = {}, ...children: Array<Node | string>): HTMLElementTagNameMap[K] {
  const el = document.createElement(tag)
  for (const [key, value] of Object.entries(attrs)) {
    if (value === undefined || value === false) continue
    if (key === 'class') el.className = String(value)
    else el.setAttribute(key, value === true ? '' : value)
  }
  el.append(...children)
  return el
}

interface PageInfo {
  url: string
  title: string
  referrer: string
}

export async function open(ctx: EditorContext): Promise<void> {
  const m = messages(ctx.locale)
  const style = h('style')
  style.textContent = EDITOR_CSS
  const overlay = h('div', { class: 'overlay', role: 'dialog', 'aria-modal': 'true', 'aria-label': m.dialogTitle })
  overlay.hidden = true
  ctx.root.append(style, overlay)

  const previousOverflow = document.documentElement.style.overflow
  const close = () => {
    document.documentElement.style.overflow = previousOverflow
    style.remove()
    overlay.remove()
    ctx.onClose()
  }
  const show = () => {
    overlay.hidden = false
    document.documentElement.style.overflow = 'hidden'
  }

  // 這些要在光箱蓋上去之前記下來
  const page: PageInfo = { url: location.href, title: document.title, referrer: document.referrer }
  const consoleErrors = ctx.consoleErrors()
  const envPromise = collectEnv()

  // ---- 1. 站台設定（擷圖要用它的 selector）
  let config: SiteConfig
  for (;;) {
    try {
      config = await fetchConfig(ctx.options)
      break
    } catch (err) {
      const retry = await messageBox(overlay, show, describeError(err, m, m.configFailed), m)
      if (!retry) return close()
      overlay.hidden = true
      overlay.replaceChildren()
      document.documentElement.style.overflow = previousOverflow
    }
  }

  // ---- 2. 擷圖（光箱還沒顯示，畫面上只有被排除的浮動按鈕）
  const hideSelectors = [...DEFAULT_MASK, ...DEFAULT_IGNORE, ...config.maskSelectors, ...config.ignoreSelectors, ...(ctx.options.maskSelectors ?? []), ...(ctx.options.ignoreSelectors ?? [])]
  let captured: HTMLImageElement | null = null
  try {
    const canvas = await captureViewport({ hideSelectors: [...new Set(hideSelectors)] })
    captured = await loadImage(canvas.toDataURL('image/png'))
  } catch (err) {
    console.warn('[feedback-widget] capture failed', err)
  }

  if (!captured && !config.allowUpload) {
    await messageBox(overlay, show, m.captureFailed, m, false)
    return close()
  }

  // ---- 3. 光箱
  buildDialog({ ctx, m, config, overlay, captured, page, consoleErrors, env: await envPromise, close })
  show()
  ;(overlay.querySelector('input[name=title]') as HTMLInputElement | null)?.focus()
}

/** 只有訊息與按鈕的小框。回傳 true 代表使用者按了重試。 */
function messageBox(overlay: HTMLElement, show: () => void, text: string, m: Messages, canRetry = true): Promise<boolean> {
  return new Promise((resolve) => {
    const retry = h('button', { type: 'button', class: 'btn primary' }, m.retry)
    const cancel = h('button', { type: 'button', class: 'btn' }, m.close)
    retry.addEventListener('click', () => resolve(true))
    cancel.addEventListener('click', () => resolve(false))
    overlay.replaceChildren(h('div', { class: 'box', role: 'alert' }, h('p', {}, text), h('div', { class: 'row' }, cancel, ...(canRetry ? [retry] : []))))
    show()
    ;(canRetry ? retry : cancel).focus()
  })
}

function describeError(err: unknown, m: Messages, fallback?: string): string {
  if (err instanceof NetworkError) return m.errNetwork
  if (err instanceof ApiError) {
    if (err.status === 401 || err.status === 419) return m.errAuth
    if (err.status === 403) return m.errForbidden
    if (err.status === 429) return m.errRateLimited(err.retryAfter ?? 60)
    if (err.status === 502) return m.errUpstream
    if (fallback) return `${fallback}（${err.code}）`
    return err.message && err.message !== err.code ? `${m.errGeneric(err.code)} ${err.message}` : m.errGeneric(err.code)
  }
  return fallback ?? m.errGeneric('unknown')
}

interface DialogInput {
  ctx: EditorContext
  m: Messages
  config: SiteConfig
  overlay: HTMLElement
  captured: HTMLImageElement | null
  page: PageInfo
  consoleErrors: unknown[]
  env: EnvData
  close: () => void
}

function buildDialog(input: DialogInput): void {
  const { ctx, m, config, overlay, captured, page, consoleErrors, env, close } = input
  let source: 'capture' | 'upload' = 'capture'
  let hasImage = false
  let submitting = false
  let finished = false
  let objectUrl: string | null = null

  // ---------------------------------------------------------------- 左側
  const annotator: Annotator = createAnnotator(m)
  const empty = h('div', { class: 'empty' })
  const fileInput = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp', hidden: true })
  const uploadLink = h('button', { type: 'button', class: 'link' }, m.uploadInstead)
  const recaptureLink = h('button', { type: 'button', class: 'link' }, m.recapture)
  const imgbar = h('div', { class: 'imgbar' }, h('span', { class: 'hint' }, m.toolHint), recaptureLink, uploadLink)
  const left = h('div', { class: 'left' }, annotator.element, empty, imgbar, fileInput)

  const showImage = (img: HTMLImageElement, from: 'capture' | 'upload') => {
    source = from
    hasImage = true
    annotator.setImage(img)
    annotator.element.hidden = false
    empty.hidden = true
    uploadLink.hidden = !config.allowUpload
    recaptureLink.hidden = !(from === 'upload' && captured)
  }

  if (captured) {
    showImage(captured, 'capture')
  } else {
    // 擷圖失敗但允許上傳：左側只剩一顆選圖按鈕
    annotator.element.hidden = true
    imgbar.hidden = true
    const pick = h('button', { type: 'button', class: 'btn primary' }, m.uploadPick)
    pick.addEventListener('click', () => fileInput.click())
    empty.append(h('div', {}, h('p', {}, m.captureFailedUpload), pick))
  }

  uploadLink.addEventListener('click', () => fileInput.click())
  recaptureLink.addEventListener('click', () => captured && showImage(captured, 'capture'))
  fileInput.addEventListener('change', async () => {
    const file = fileInput.files?.[0]
    fileInput.value = ''
    if (!file) return
    if (!(await sniffImageType(file))) return showAlert(m.uploadInvalid)
    try {
      const url = URL.createObjectURL(file)
      const img = await loadImage(url)
      if (objectUrl) URL.revokeObjectURL(objectUrl)
      objectUrl = url
      imgbar.hidden = false
      showImage(img, 'upload')
      showAlert('')
    } catch {
      showAlert(m.uploadInvalid)
    }
  })

  // ---------------------------------------------------------------- 右側表單
  const title = h('input', { type: 'text', name: 'title', id: 'fw-title', maxlength: '200', placeholder: m.fieldTitlePlaceholder, autocomplete: 'off', required: true })
  const titleMsg = h('p', { class: 'msg', id: 'fw-title-msg', hidden: true }, m.errTitleRequired)
  const description = h('textarea', { name: 'description', id: 'fw-desc', maxlength: '10000', placeholder: m.fieldDescriptionPlaceholder })

  const types = h('div', { class: 'types', role: 'radiogroup', 'aria-labelledby': 'fw-type-lab' })
  config.types.forEach((t, i) => {
    types.append(h('label', {}, h('input', { type: 'radio', name: 'type', value: t.id, checked: i === 0 }), h('span', {}, typeLabel(t.label, ctx.locale, t.id))))
  })

  const consent = h('input', { type: 'checkbox', name: 'consent', 'aria-describedby': 'fw-consent-msg' })
  const consentBox = h('label', { class: 'consent' }, consent, h('span', {}, m.consent))
  const consentMsg = h('p', { class: 'msg', id: 'fw-consent-msg', hidden: true }, m.errConsentRequired)

  const alert = h('p', { class: 'alert', role: 'alert', hidden: true })
  const cancel = h('button', { type: 'button', class: 'btn' }, m.cancel)
  const submit = h('button', { type: 'submit', class: 'btn primary' }, m.submit)

  const form = h(
    'form',
    { novalidate: true },
    h('div', { class: 'field' }, h('label', { class: 'lab', for: 'fw-title' }, m.fieldTitle), title, titleMsg),
    h('div', { class: 'field' }, h('label', { class: 'lab', for: 'fw-desc' }, m.fieldDescription, h('span', { class: 'opt' }, m.optional)), description),
    ...(config.types.length ? [h('div', { class: 'field' }, h('span', { class: 'lab', id: 'fw-type-lab' }, m.fieldType), types)] : []),
    h('div', { class: 'field' }, consentBox, consentMsg),
    alert,
    h('div', { class: 'actions' }, cancel, submit),
  )
  const side = h('div', { class: 'side' }, form)

  function showAlert(text: string): void {
    alert.textContent = text
    alert.hidden = !text
  }

  title.addEventListener('input', () => {
    if (title.value.trim()) {
      titleMsg.hidden = true
      title.removeAttribute('aria-invalid')
    }
  })
  consent.addEventListener('change', () => {
    if (consent.checked) {
      consentMsg.hidden = true
      consentBox.classList.remove('bad')
    }
  })

  function validate(): boolean {
    const okTitle = title.value.trim() !== ''
    titleMsg.hidden = okTitle
    title.toggleAttribute('aria-invalid', !okTitle)
    if (!okTitle) title.setAttribute('aria-invalid', 'true')
    const okConsent = consent.checked
    consentMsg.hidden = okConsent
    consentBox.classList.toggle('bad', !okConsent)
    if (!okTitle) title.focus()
    else if (!okConsent) consent.focus()
    if (okTitle && okConsent && !hasImage) {
      showAlert(m.errNoImage)
      return false
    }
    return okTitle && okConsent
  }

  function setSubmitting(value: boolean): void {
    submitting = value
    submit.disabled = value
    submit.textContent = value ? m.submitting : m.submit
    cancel.disabled = value
    annotator.setDisabled(value)
    for (const el of [title, description, consent, ...types.querySelectorAll('input')]) (el as HTMLInputElement).disabled = value
  }

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault()
    if (submitting || !validate()) return
    showAlert('')
    setSubmitting(true)
    try {
      const canvas = await annotator.render()
      const image = await encodeWithinLimit(canvas, config.maxImageBytes)
      if (!image) throw new ApiError(413, 'image_too_large', '')
      const payload = {
        title: title.value.trim(),
        description: description.value.trim(),
        type: (form.querySelector('input[name=type]:checked') as HTMLInputElement | null)?.value ?? '',
        consent: true,
        source,
        page,
        env,
        ...(ctx.options.release ? { release: ctx.options.release } : {}),
        consoleErrors,
        widgetVersion: ctx.version,
      }
      const result = await submitFeedback(ctx.options, image, payload)
      showDone(result)
    } catch (err) {
      // 失敗時保留表單與標註，可直接重試
      setSubmitting(false)
      if (err instanceof ApiError && err.status === 413) showAlert(m.imageTooLarge((config.maxImageBytes / 1048576).toFixed(0)))
      else showAlert(describeError(err, m))
      if (!(err instanceof ApiError) && !(err instanceof NetworkError)) console.warn('[feedback-widget] submit failed', err)
    }
  })

  function showDone(result: SubmitResult): void {
    finished = true
    const link = h('a', { href: result.issue.url, target: '_blank', rel: 'noopener noreferrer' }, m.doneLink(result.issue.number))
    const ok = h('button', { type: 'button', class: 'btn primary' }, m.doneClose)
    ok.addEventListener('click', teardown)
    const heading = h('h3', {})
    heading.innerHTML = ICON_CHECK
    heading.append(m.doneTitle)
    side.replaceChildren(h('div', { class: 'done', role: 'status' }, heading, link, ok))
    annotator.setDisabled(true)
    imgbar.hidden = true
    ok.focus()
    try {
      ctx.options.onSubmitted?.(result)
    } catch (err) {
      console.warn('[feedback-widget] onSubmitted threw', err)
    }
  }

  // ---------------------------------------------------------------- 外框、關閉
  const closeBtn = h('button', { type: 'button', class: 'x', 'aria-label': m.close, title: m.close })
  closeBtn.innerHTML = ICON_X
  const head = h('div', { class: 'head' }, h('h2', {}, m.dialogTitle), closeBtn)

  const discardYes = h('button', { type: 'button', class: 'btn danger' }, m.discardYes)
  const discardNo = h('button', { type: 'button', class: 'btn' }, m.discardNo)
  const confirm = h('div', { class: 'confirm', role: 'alertdialog', hidden: true }, h('p', {}, m.discardQuestion), discardNo, discardYes)

  const dialog = h('div', { class: 'dialog' }, head, confirm, left, side)
  overlay.replaceChildren(dialog)

  function teardown(): void {
    overlay.removeEventListener('keydown', onKeydown)
    annotator.destroy()
    if (objectUrl) URL.revokeObjectURL(objectUrl)
    close()
  }

  function requestClose(): void {
    if (submitting) return
    const dirty = !finished && (title.value.trim() !== '' || description.value.trim() !== '' || (hasImage && annotator.hasMarkers()))
    if (!dirty) return teardown()
    confirm.hidden = false
    discardNo.focus()
  }

  function onKeydown(ev: KeyboardEvent): void {
    if (ev.key === 'Escape') {
      // 正在打字（含標註的文字框）時 Esc 交給該元件處理
      const path = ev.composedPath()
      const typing = path.some((n) => n instanceof HTMLElement && (n.isContentEditable || n.tagName === 'TEXTAREA') && n !== description)
      if (typing) return
      ev.preventDefault()
      if (!confirm.hidden) confirm.hidden = true
      else requestClose()
    }
    // 不讓快捷鍵漏到宿主頁面
    ev.stopPropagation()
  }

  closeBtn.addEventListener('click', requestClose)
  cancel.addEventListener('click', requestClose)
  discardYes.addEventListener('click', teardown)
  discardNo.addEventListener('click', () => {
    confirm.hidden = true
    title.focus()
  })
  overlay.addEventListener('keydown', onKeydown)
}
