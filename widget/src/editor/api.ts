// 與後端溝通（SPEC §5）。中繼模式與內嵌模式打的是同一份 HTTP 規格，只差驗證方式。
import type { InitOptions, SiteConfig, SubmitResult } from '../shared/types'

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly code: string,
    message: string,
    readonly retryAfter?: number,
  ) {
    super(message)
  }
}

/** 連不上伺服器（不是伺服器回了錯誤）。 */
export class NetworkError extends Error {}

function baseUrl(options: InitOptions): string {
  return new URL(options.endpoint.replace(/\/+$/, '') + '/', location.href).href
}

function credentialsFor(options: InitOptions): RequestCredentials {
  if (options.credentials) return options.credentials
  return new URL(baseUrl(options)).origin === location.origin ? 'same-origin' : 'omit'
}

async function authHeaders(options: InitOptions, fresh: boolean): Promise<Record<string, string>> {
  const headers: Record<string, string> = { Accept: 'application/json', ...(options.headers ?? {}) }
  let token = options.token
  if (options.getToken && (fresh || !token)) token = await options.getToken()
  if (token) headers.Authorization = `Bearer ${token}`
  return headers
}

async function toError(res: Response): Promise<ApiError> {
  let code = `http_${res.status}`
  let message = res.statusText
  try {
    const body = (await res.json()) as { error?: { code?: string; message?: string }; message?: string }
    if (body.error?.code) code = body.error.code
    message = body.error?.message || body.message || message
  } catch {
    // 不是 JSON（例如反向代理的錯誤頁）
  }
  const retry = Number(res.headers.get('Retry-After'))
  return new ApiError(res.status, code, message, Number.isFinite(retry) && retry > 0 ? retry : undefined)
}

async function request(options: InitOptions, path: string, init: RequestInit): Promise<Response> {
  const url = new URL(path, baseUrl(options)).href
  const send = async (fresh: boolean) => {
    const headers = await authHeaders(options, fresh)
    try {
      return await fetch(url, { ...init, headers, credentials: credentialsFor(options) })
    } catch (err) {
      throw new NetworkError(err instanceof Error ? err.message : String(err))
    }
  }
  // 送出前一律拿最新 token；401 且有 getToken 時再重取一次重送（SPEC §5.3）
  let res = await send(true)
  if (res.status === 401 && options.getToken) res = await send(true)
  if (!res.ok) throw await toError(res)
  return res
}

export async function fetchConfig(options: InitOptions): Promise<SiteConfig> {
  const res = await request(options, 'v1/config', { method: 'GET' })
  const raw = (await res.json()) as Partial<SiteConfig>
  return {
    site: raw.site ?? options.site ?? '',
    types: Array.isArray(raw.types) ? raw.types : [],
    allowUpload: raw.allowUpload !== false,
    imageSource: raw.imageSource === 'ask' ? 'ask' : 'capture',
    maxImageBytes: raw.maxImageBytes || 5 * 1024 * 1024,
    maskSelectors: raw.maskSelectors ?? [],
    ignoreSelectors: raw.ignoreSelectors ?? [],
  }
}

export async function submitFeedback(options: InitOptions, image: Blob, payload: unknown): Promise<SubmitResult> {
  const ext = image.type === 'image/jpeg' ? 'jpg' : image.type === 'image/webp' ? 'webp' : 'png'
  // FormData 不能重複使用於重送，所以每次請求都重建
  const res = await request(options, 'v1/feedback', {
    method: 'POST',
    get body() {
      const form = new FormData()
      form.append('image', image, `screenshot.${ext}`)
      form.append('payload', JSON.stringify(payload))
      return form
    },
  })
  return (await res.json()) as SubmitResult
}
