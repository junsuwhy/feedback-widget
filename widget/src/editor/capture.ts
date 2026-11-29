// 擷取目前可視區。snapdom 為主，失敗退回 html-to-image。
import { snapdom } from '@zumer/snapdom'

export const MAX_DIMENSION = 8192

export interface CaptureOptions {
  /** mask 與 ignore 清單合併後的 selector；目前兩者都以「留白但保留版面」處理（SPEC §9）。 */
  hideSelectors: string[]
}

/** 過濾掉寫錯的 selector，避免一個壞的 selector 讓整次擷圖失敗。 */
export function validSelectors(selectors: string[]): string[] {
  const probe = document.createDocumentFragment()
  return selectors.filter((s) => {
    try {
      probe.querySelector(s)
      return true
    } catch {
      return false
    }
  })
}

function pageBackground(): string {
  for (const el of [document.body, document.documentElement]) {
    const bg = el ? getComputedStyle(el).backgroundColor : ''
    if (bg && bg !== 'transparent' && !/^rgba\(.*,\s*0\)$/.test(bg)) return bg
  }
  return '#ffffff'
}

/** 讓輸出不超過尺寸上限，也不要比螢幕實際像素更大。 */
function outputScale(): number {
  const dpr = Math.min(window.devicePixelRatio || 1, 2)
  const longest = Math.max(window.innerWidth, window.innerHeight)
  return Math.min(dpr, MAX_DIMENSION / longest)
}

async function withSnapdom(selectors: string[]): Promise<HTMLCanvasElement> {
  const result = await snapdom(document.documentElement, {
    clip: 'viewport',
    exclude: selectors,
    excludeMode: 'hide',
    dpr: outputScale(),
    backgroundColor: pageBackground(),
    // 擷圖期間讓頁面保持可互動
    fast: false,
  })
  return result.toCanvas()
}

async function withHtmlToImage(selectors: string[]): Promise<HTMLCanvasElement> {
  const { toCanvas } = await import('html-to-image')
  const joined = selectors.join(',')
  const width = window.innerWidth
  const height = window.innerHeight
  return toCanvas(document.documentElement, {
    width,
    height,
    pixelRatio: outputScale(),
    backgroundColor: pageBackground(),
    cacheBust: false,
    filter: (node) => !(joined && node instanceof Element && node.matches(joined)),
    style: {
      // 把目前捲動位置平移到左上角，只留可視區
      transform: `translate(${-window.scrollX}px, ${-window.scrollY}px)`,
      transformOrigin: 'top left',
      width: `${document.documentElement.scrollWidth}px`,
      height: `${document.documentElement.scrollHeight}px`,
    },
  })
}

function isBlank(canvas: HTMLCanvasElement): boolean {
  return canvas.width < 2 || canvas.height < 2
}

export async function captureViewport(options: CaptureOptions): Promise<HTMLCanvasElement> {
  const selectors = validSelectors(options.hideSelectors)
  try {
    const canvas = await withSnapdom(selectors)
    if (isBlank(canvas)) throw new Error('snapdom 回傳空白畫布')
    return canvas
  } catch (primary) {
    try {
      const canvas = await withHtmlToImage(selectors)
      if (isBlank(canvas)) throw new Error('html-to-image 回傳空白畫布')
      return canvas
    } catch (fallback) {
      throw new AggregateError([primary, fallback], '擷圖失敗')
    }
  }
}

// ---------------------------------------------------------------- 影像編碼

export function canvasToBlob(canvas: HTMLCanvasElement, type: string, quality?: number): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('canvas.toBlob 失敗'))), type, quality)
  })
}

function scaled(source: HTMLCanvasElement, factor: number): HTMLCanvasElement {
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(source.width * factor))
  canvas.height = Math.max(1, Math.round(source.height * factor))
  const ctx = canvas.getContext('2d')!
  ctx.imageSmoothingQuality = 'high'
  ctx.drawImage(source, 0, 0, canvas.width, canvas.height)
  return canvas
}

/**
 * 編成不超過 maxBytes 的圖檔：先 PNG（文字最清楚），太大就改 JPEG，再不行就逐步縮小。
 * 全部試過仍超過時回傳 null。
 */
export async function encodeWithinLimit(source: HTMLCanvasElement, maxBytes: number): Promise<Blob | null> {
  let canvas = source
  const longest = Math.max(canvas.width, canvas.height)
  if (longest > MAX_DIMENSION) canvas = scaled(canvas, MAX_DIMENSION / longest)

  const png = await canvasToBlob(canvas, 'image/png')
  if (png.size <= maxBytes) return png

  for (const factor of [1, 0.75, 0.5, 0.35]) {
    const target = factor === 1 ? canvas : scaled(canvas, factor)
    for (const quality of [0.9, 0.8]) {
      const jpeg = await canvasToBlob(target, 'image/jpeg', quality)
      if (jpeg.size <= maxBytes) return jpeg
    }
  }
  return null
}

export function loadImage(src: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const img = new Image()
    img.onload = () => resolve(img)
    img.onerror = () => reject(new Error('圖片載入失敗'))
    img.src = src
  })
}

/** 以檔頭判斷是不是 PNG／JPEG／WebP，和後端的檢查一致。 */
export async function sniffImageType(file: Blob): Promise<'image/png' | 'image/jpeg' | 'image/webp' | null> {
  const b = new Uint8Array(await file.slice(0, 12).arrayBuffer())
  if (b[0] === 0x89 && b[1] === 0x50 && b[2] === 0x4e && b[3] === 0x47) return 'image/png'
  if (b[0] === 0xff && b[1] === 0xd8 && b[2] === 0xff) return 'image/jpeg'
  if (b[0] === 0x52 && b[1] === 0x49 && b[2] === 0x46 && b[3] === 0x46 && b[8] === 0x57 && b[9] === 0x45 && b[10] === 0x42 && b[11] === 0x50)
    return 'image/webp'
  return null
}
