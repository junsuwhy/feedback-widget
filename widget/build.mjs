// 建置 widget：
//   dist/widget.js                 loader（IIFE，classic script，可加 defer）
//   dist/widget/editor.<hash>.js   editor（ESM，由 loader 動態 import）
// 加 --sync 會把 dist 複製到 php/laravel/resources/widget/（內嵌模式由 Laravel 提供這些檔案）。
import { build } from 'esbuild'
import { createHash } from 'node:crypto'
import { gzipSync } from 'node:zlib'
import { cpSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = dirname(fileURLToPath(import.meta.url))
const dist = join(root, 'dist')
const pkg = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8'))
const watch = process.argv.includes('--dev')

rmSync(dist, { recursive: true, force: true })
mkdirSync(join(dist, 'widget'), { recursive: true })

const common = {
  bundle: true,
  minify: !watch,
  target: ['es2020'],
  legalComments: 'none',
  logLevel: 'warning',
  define: { __WIDGET_VERSION__: JSON.stringify(pkg.version) },
}

const editor = await build({
  ...common,
  entryPoints: [join(root, 'src/editor/index.ts')],
  format: 'esm',
  write: false,
})
const editorCode = editor.outputFiles[0].contents
const hash = createHash('sha256').update(editorCode).digest('hex').slice(0, 10)
const editorFile = `widget/editor.${hash}.js`
writeFileSync(join(dist, editorFile), editorCode)

const loader = await build({
  ...common,
  entryPoints: [join(root, 'src/loader/index.ts')],
  format: 'iife',
  write: false,
  define: { ...common.define, __EDITOR_FILE__: JSON.stringify(editorFile) },
})
const loaderCode = loader.outputFiles[0].contents
writeFileSync(join(dist, 'widget.js'), loaderCode)

// marker.js 3 是 linkware 授權，散佈時附上授權條款。
writeFileSync(
  join(dist, 'widget/THIRD-PARTY-LICENSES.txt'),
  ['@markerjs/markerjs3', '@zumer/snapdom', 'html-to-image']
    .map((name) => {
      const dir = join(root, 'node_modules', name)
      const file = ['LICENSE', 'LICENSE.md', 'LICENSE.txt'].map((f) => join(dir, f)).find(existsSync)
      return `===== ${name} =====\n${file ? readFileSync(file, 'utf8') : '(見套件原始碼)'}\n`
    })
    .join('\n'),
)

const kb = (buf) => (buf.length / 1024).toFixed(1) + ' KB'
console.log(`widget.js            ${kb(loaderCode)}（gzip ${kb(gzipSync(loaderCode))}）`)
console.log(`${editorFile}  ${kb(editorCode)}（gzip ${kb(gzipSync(editorCode))}）`)

if (process.argv.includes('--sync')) {
  const target = join(root, '../php/laravel/resources/widget')
  // 只清掉上一次的產出（舊 hash 的 editor），保留目錄裡的其他檔案
  rmSync(join(target, 'widget.js'), { force: true })
  rmSync(join(target, 'widget'), { recursive: true, force: true })
  mkdirSync(target, { recursive: true })
  cpSync(dist, target, { recursive: true })
  console.log(`已同步到 ${target}`)
}
