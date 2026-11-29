// 假的 GitHub：只實作本專案會打的三個端點，給本機與端對端測試用。
//   GET  /repos/{owner}/{repo}                 → { id, private }
//   POST /user-attachments/assets?name=…        → 201 { url }
//   POST /repos/{owner}/{repo}/issues           → 201 { number, html_url }
// 另外提供檢查用的端點：
//   GET  /_inspect            → 目前收到的附件與 issue
//   GET  /_assets/{uuid}      → 取回上傳的圖片
//   POST /_fail?upload=N&issue=N → 讓接下來 N 次上傳／開單回 500（測試失敗流程）
//
// 用法：node examples/fake-github.mjs [port]（預設 4010）
// api_base 與 uploads_base 都指到這裡即可。
import { createServer } from 'node:http'
import { randomUUID } from 'node:crypto'

const port = Number(process.argv[2] || process.env.PORT || 4010)
const assets = new Map()
const issues = []
const fail = { upload: 0, issue: 0 }

function readBody(req) {
  return new Promise((resolve, reject) => {
    const chunks = []
    req.on('data', (c) => chunks.push(c))
    req.on('end', () => resolve(Buffer.concat(chunks)))
    req.on('error', reject)
  })
}

function json(res, status, body) {
  res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8' })
  res.end(JSON.stringify(body))
}

const server = createServer(async (req, res) => {
  const url = new URL(req.url, `http://${req.headers.host}`)
  const auth = req.headers.authorization || ''
  const body = await readBody(req)
  console.log(`${req.method} ${url.pathname}${url.search} (${body.length} bytes)`)

  if (url.pathname === '/_inspect') {
    return json(res, 200, {
      assets: [...assets.entries()].map(([id, a]) => ({ id, name: a.name, contentType: a.contentType, bytes: a.data.length, repositoryId: a.repositoryId })),
      issues,
    })
  }
  if (url.pathname === '/_fail' && req.method === 'POST') {
    fail.upload = Number(url.searchParams.get('upload') || 0)
    fail.issue = Number(url.searchParams.get('issue') || 0)
    return json(res, 200, fail)
  }
  const asset = url.pathname.match(/^\/_assets\/([\w-]+)$/)
  if (asset && assets.has(asset[1])) {
    const a = assets.get(asset[1])
    res.writeHead(200, { 'Content-Type': a.contentType })
    return res.end(a.data)
  }

  // 以下都要帶 token，和真的 GitHub 一樣：沒帶或權限不足回 404
  if (!/^(token|Bearer) \S+/.test(auth)) return json(res, 404, { message: 'Not Found' })

  const repo = url.pathname.match(/^\/repos\/([^/]+)\/([^/]+)$/)
  if (repo && req.method === 'GET') {
    return json(res, 200, { id: 123456789, full_name: `${repo[1]}/${repo[2]}`, private: true })
  }

  if (url.pathname === '/user-attachments/assets' && req.method === 'POST') {
    if (fail.upload > 0) {
      fail.upload--
      return json(res, 500, { message: 'simulated upload failure' })
    }
    const id = randomUUID()
    assets.set(id, {
      name: url.searchParams.get('name'),
      contentType: url.searchParams.get('content_type') || 'application/octet-stream',
      repositoryId: url.searchParams.get('repository_id'),
      data: body,
    })
    // 真的 GitHub 回 https://github.com/user-attachments/assets/{uuid}
    return json(res, 201, { url: `https://github.com/user-attachments/assets/${id}` })
  }

  const issue = url.pathname.match(/^\/repos\/([^/]+)\/([^/]+)\/issues$/)
  if (issue && req.method === 'POST') {
    if (fail.issue > 0) {
      fail.issue--
      return json(res, 500, { message: 'simulated issue failure' })
    }
    const data = JSON.parse(body.toString('utf8'))
    const number = 100 + issues.length + 1
    issues.push({ number, ...data })
    return json(res, 201, { number, html_url: `https://github.com/${issue[1]}/${issue[2]}/issues/${number}` })
  }

  json(res, 404, { message: 'Not Found' })
})

server.listen(port, () => console.log(`fake GitHub listening on http://127.0.0.1:${port}`))
