// 不需要任何後端框架的範例：提供範例頁、widget 檔案，以及 SPEC §5 的兩個端點（不會真的開 issue）。
// 用來開發 widget，或先看看操作流程。
//
// 用法：
//   (cd widget && npm install && npm run build)
//   node examples/mock-backend.mjs [port]     # 預設 4000，開 http://127.0.0.1:4000/
//
// 收到的圖片存在 examples/.received/，可用 GET /_received 查看收到的 payload。
// POST /_mode?status=502 可以讓下一次送出回指定的錯誤，用來看 widget 的錯誤處理。
// POST /_mode?local=1 之後的送出回 `issue: null`（模擬 destination = local），local=0 還原。
// POST /_config（JSON body）覆寫 /v1/config 的欄位，例如 {"imageSource":"ask"}；送 {} 還原。
import { createServer } from 'node:http'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, extname, join, normalize } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const dist = join(here, '../widget/dist')
const received = join(here, '.received')
const port = Number(process.argv[2] || process.env.PORT || 4000)
const submissions = []
let nextError = null
let localMode = false
let configOverrides = {}

const CONFIG = {
  site: 'example',
  types: [
    { id: 'bug', label: { 'zh-TW': '錯誤', en: 'Bug' } },
    { id: 'change', label: { 'zh-TW': '修改需求', en: 'Change request' } },
    { id: 'other', label: { 'zh-TW': '其他', en: 'Other' } },
  ],
  allowUpload: true,
  imageSource: 'capture',
  maxImageBytes: 5 * 1024 * 1024,
  maskSelectors: [],
  ignoreSelectors: [],
}

const ERRORS = {
  400: 'invalid_payload',
  401: 'token_expired',
  403: 'forbidden',
  413: 'image_too_large',
  422: 'consent_required',
  429: 'rate_limited',
  502: 'github_failed',
}

const MIME = { '.js': 'text/javascript; charset=utf-8', '.html': 'text/html; charset=utf-8', '.txt': 'text/plain; charset=utf-8' }

function json(res, status, body, headers = {}) {
  res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', ...headers })
  res.end(JSON.stringify(body))
}

function readBody(req) {
  return new Promise((resolve, reject) => {
    const chunks = []
    req.on('data', (c) => chunks.push(c))
    req.on('end', () => resolve(Buffer.concat(chunks)))
    req.on('error', reject)
  })
}

/** 夠範例用的 multipart 解析：回傳 { 欄位名: { filename, contentType, data } }。 */
function parseMultipart(buffer, contentType) {
  const boundary = /boundary=(?:"([^"]+)"|([^;]+))/.exec(contentType)
  if (!boundary) return {}
  const delimiter = Buffer.from('--' + (boundary[1] || boundary[2]))
  const parts = {}
  let start = buffer.indexOf(delimiter)
  while (start !== -1) {
    const next = buffer.indexOf(delimiter, start + delimiter.length)
    if (next === -1) break
    const part = buffer.subarray(start + delimiter.length + 2, next - 2)
    const split = part.indexOf('\r\n\r\n')
    if (split !== -1) {
      const head = part.subarray(0, split).toString('utf8')
      const name = /name="([^"]+)"/.exec(head)?.[1]
      if (name) {
        parts[name] = {
          filename: /filename="([^"]*)"/.exec(head)?.[1],
          contentType: /content-type:\s*([^\r\n]+)/i.exec(head)?.[1],
          data: part.subarray(split + 4),
        }
      }
    }
    start = next
  }
  return parts
}

const server = createServer(async (req, res) => {
  const url = new URL(req.url, `http://${req.headers.host}`)

  if (url.pathname === '/v1/config') return json(res, 200, { ...CONFIG, ...configOverrides })
  if (url.pathname === '/_config' && req.method === 'POST') {
    configOverrides = JSON.parse((await readBody(req)).toString('utf8') || '{}')
    return json(res, 200, { ...CONFIG, ...configOverrides })
  }

  if (url.pathname === '/v1/feedback' && req.method === 'POST') {
    const parts = parseMultipart(await readBody(req), req.headers['content-type'] || '')
    if (nextError) {
      const status = nextError
      nextError = null
      return json(res, status, { error: { code: ERRORS[status] || 'error', message: `mock ${status}` } }, status === 429 ? { 'Retry-After': '30' } : {})
    }
    if (!parts.image || !parts.payload) return json(res, 400, { error: { code: 'invalid_payload', message: '缺少 image 或 payload' } })
    const payload = JSON.parse(parts.payload.data.toString('utf8'))
    const number = 300 + submissions.length + 1
    mkdirSync(received, { recursive: true })
    const ext = (parts.image.contentType || 'image/png').split('/')[1].replace('jpeg', 'jpg')
    const file = join(received, `${number}.${ext}`)
    writeFileSync(file, parts.image.data)
    submissions.push({ number, payload, image: { file, contentType: parts.image.contentType, bytes: parts.image.data.length }, headers: { authorization: req.headers.authorization, csrf: req.headers['x-csrf-token'] } })
    console.log(`收到回報 #${number}：${payload.title}（${parts.image.data.length} bytes → ${file}）`)
    return json(res, 201, { id: `MOCK${number}`, issue: localMode ? null : { number, url: `https://github.com/owner/repo/issues/${number}` } })
  }

  if (url.pathname === '/_received') return json(res, 200, submissions)
  if (url.pathname === '/_mode' && req.method === 'POST') {
    nextError = Number(url.searchParams.get('status')) || null
    if (url.searchParams.has('local')) localMode = url.searchParams.get('local') === '1'
    return json(res, 200, { nextError, localMode })
  }

  // 靜態檔：/widget.js、/widget/* 來自 widget/dist，其餘來自 examples/plain-html
  const isWidget = url.pathname === '/widget.js' || url.pathname.startsWith('/widget/')
  const base = isWidget ? dist : join(here, 'plain-html')
  const rel = normalize(url.pathname === '/' ? '/index.html' : url.pathname)
  const file = join(base, rel)
  if (!file.startsWith(base) || !existsSync(file) || !MIME[extname(file)]) {
    res.writeHead(404, { 'Content-Type': 'text/plain; charset=utf-8' })
    return res.end(isWidget ? '找不到 widget 檔案，請先在 widget/ 執行 npm run build' : 'Not found')
  }
  res.writeHead(200, { 'Content-Type': MIME[extname(file)], 'Cache-Control': 'no-store' })
  res.end(readFileSync(file))
})

server.listen(port, () => console.log(`範例頁：http://127.0.0.1:${port}/`))
