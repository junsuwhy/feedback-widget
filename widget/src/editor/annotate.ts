// 標註區：marker.js 3 是 headless（不附工具列），工具列由這裡提供。
// marker.js 3 是 linkware 授權，畫面上的 marker.js 連結必須保留，不要用 CSS 蓋掉。
import { MarkerArea, Renderer, type MarkerBaseEditor } from '@markerjs/markerjs3'
import type { Messages } from './i18n'

type ToolId = 'select' | 'frame' | 'arrow' | 'line' | 'freehand' | 'highlighter' | 'text' | 'cover'

interface Tool {
  id: ToolId
  marker?: string
  label: (m: Messages) => string
  icon: string
}

const svg = (body: string) =>
  `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${body}</svg>`

const TOOLS: Tool[] = [
  { id: 'select', label: (m) => m.toolSelect, icon: svg('<path d="M5 3l14 7-6 2-2 6z"/>') },
  { id: 'frame', marker: 'FrameMarker', label: (m) => m.toolFrame, icon: svg('<rect x="4" y="6" width="16" height="12" rx="1"/>') },
  { id: 'arrow', marker: 'ArrowMarker', label: (m) => m.toolArrow, icon: svg('<path d="M5 19L19 5"/><path d="M10 5h9v9"/>') },
  { id: 'line', marker: 'LineMarker', label: (m) => m.toolLine, icon: svg('<path d="M5 19L19 5"/>') },
  { id: 'freehand', marker: 'FreehandMarker', label: (m) => m.toolFreehand, icon: svg('<path d="M3 17c3-8 6-8 8-3s5 3 10-6"/>') },
  {
    id: 'highlighter',
    marker: 'HighlighterMarker',
    label: (m) => m.toolHighlighter,
    icon: svg('<path d="M14 4l6 6-9 9H5v-6z"/><path d="M4 21h16" stroke-width="3" opacity=".55"/>'),
  },
  { id: 'text', marker: 'TextMarker', label: (m) => m.toolText, icon: svg('<path d="M5 6V4h14v2"/><path d="M12 4v16"/><path d="M9 20h6"/>') },
  {
    id: 'cover',
    marker: 'CoverMarker',
    label: (m) => m.toolCover,
    icon: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="7" width="18" height="10" rx="1" fill="currentColor"/></svg>',
  },
]

const COLORS = ['#e5484d', '#f5a524', '#30a46c', '#3b82f6', '#111111', '#ffffff']
const HIGHLIGHT = '#ffe01a'

const ICON_UNDO = svg('<path d="M9 7L4 12l5 5"/><path d="M4 12h10a6 6 0 0 1 0 12h-2" transform="translate(0 -4)"/>')
const ICON_REDO = svg('<path d="M15 7l5 5-5 5"/><path d="M20 12H10a6 6 0 0 0 0 12h2" transform="translate(0 -4)"/>')
const ICON_TRASH = svg('<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13h10l1-13"/>')

export interface Annotator {
  /** 工具列＋畫布，放進光箱左側。 */
  element: HTMLElement
  setImage(image: HTMLImageElement): void
  /** 把標註燒進圖片，輸出原圖尺寸的畫布。 */
  render(): Promise<HTMLCanvasElement>
  hasMarkers(): boolean
  setDisabled(disabled: boolean): void
  destroy(): void
}

export function createAnnotator(m: Messages): Annotator {
  const element = document.createElement('div')
  element.className = 'annot'

  const toolbar = document.createElement('div')
  toolbar.className = 'toolbar'
  toolbar.setAttribute('role', 'toolbar')
  toolbar.setAttribute('aria-label', m.dialogTitle)

  const stage = document.createElement('div')
  stage.className = 'stage'

  const area = new MarkerArea()
  // 放大小圖會糊；只縮小讓整張圖放得進畫面
  area.autoZoomIn = false
  area.autoZoomOut = true
  stage.appendChild(area)

  let image: HTMLImageElement | null = null
  let tool: ToolId = 'frame'
  let color = COLORS[0]
  let disabled = false

  // ---- 工具按鈕
  const toolButtons = new Map<ToolId, HTMLButtonElement>()
  const toolGroup = document.createElement('div')
  toolGroup.className = 'group'
  for (const t of TOOLS) {
    const btn = iconButton(t.icon, t.label(m))
    btn.dataset.tool = t.id
    btn.addEventListener('click', () => selectTool(t.id))
    toolButtons.set(t.id, btn)
    toolGroup.appendChild(btn)
  }

  // ---- 顏色
  const colorGroup = document.createElement('div')
  colorGroup.className = 'group colors'
  colorGroup.setAttribute('role', 'radiogroup')
  colorGroup.setAttribute('aria-label', m.color)
  const swatches: HTMLButtonElement[] = []
  for (const c of COLORS) {
    const sw = document.createElement('button')
    sw.type = 'button'
    sw.className = 'swatch'
    sw.style.setProperty('--c', c)
    sw.setAttribute('role', 'radio')
    sw.setAttribute('aria-label', `${m.color} ${c}`)
    sw.addEventListener('click', () => {
      color = c
      syncSwatches()
      // 有選取的標註就直接改它的顏色
      for (const ed of area.selectedMarkerEditors) applyColor(ed, toolOf(ed))
      armTool()
    })
    swatches.push(sw)
    colorGroup.appendChild(sw)
  }

  // ---- 復原、刪除
  const editGroup = document.createElement('div')
  editGroup.className = 'group'
  const undoBtn = iconButton(ICON_UNDO, m.undo)
  const redoBtn = iconButton(ICON_REDO, m.redo)
  const deleteBtn = iconButton(ICON_TRASH, m.deleteSelected)
  undoBtn.addEventListener('click', () => {
    area.undo()
    syncEditButtons()
  })
  redoBtn.addEventListener('click', () => {
    area.redo()
    syncEditButtons()
  })
  deleteBtn.addEventListener('click', () => {
    area.deleteSelectedMarkers()
    syncEditButtons()
  })
  editGroup.append(undoBtn, redoBtn, deleteBtn)

  toolbar.append(toolGroup, colorGroup, editGroup)
  element.append(toolbar, stage)

  // ---- 行為
  function toolOf(editor: MarkerBaseEditor): ToolId {
    const name = editor.marker.typeName
    return TOOLS.find((t) => t.marker === name)?.id ?? 'frame'
  }

  function applyColor(editor: MarkerBaseEditor, id: ToolId): void {
    const strokeWidth = Math.max(3, Math.round((image?.naturalWidth ?? 1200) / 400))
    switch (id) {
      case 'cover':
        // 塗黑一律不透明黑色，不跟著色票走，避免選到淺色蓋不住
        editor.fillColor = '#000000'
        editor.strokeColor = '#000000'
        editor.opacity = 1
        break
      case 'highlighter':
        editor.strokeColor = HIGHLIGHT
        editor.strokeWidth = strokeWidth * 6
        break
      case 'text':
        ;(editor as unknown as { color: string }).color = color
        break
      default:
        editor.strokeColor = color
        editor.strokeWidth = strokeWidth
    }
  }

  /** 讓下一次在圖上拖曳時建立目前工具的標註。 */
  function armTool(): void {
    if (disabled || !image) return
    const def = TOOLS.find((t) => t.id === tool)
    if (!def?.marker) {
      area.switchToSelectMode()
      return
    }
    const editor = area.createMarker(def.marker)
    if (editor) applyColor(editor, tool)
  }

  function selectTool(id: ToolId): void {
    tool = id
    for (const [tid, btn] of toolButtons) btn.setAttribute('aria-pressed', String(tid === id))
    armTool()
  }

  function syncSwatches(): void {
    swatches.forEach((sw, i) => sw.setAttribute('aria-checked', String(COLORS[i] === color)))
  }

  function syncEditButtons(): void {
    undoBtn.disabled = disabled || !area.isUndoPossible
    redoBtn.disabled = disabled || !area.isRedoPossible
    deleteBtn.disabled = disabled || area.selectedMarkerEditors.length === 0
  }

  // 畫完一個就繼續同一種工具，不必每次回工具列再點：在圖上按下去時才補上「準備建立」的狀態。
  // 按在剛畫好（仍選取中）的標註上則不補，讓使用者可以直接拖曳調整它。
  stage.addEventListener(
    'pointerdown',
    (ev) => {
      if (disabled || !image || tool === 'select') return
      const current = area.currentMarkerEditor
      if (current && (current.state === 'new' || current.state === 'creating')) return
      const target = ev.composedPath()[0] ?? null
      if (area.selectedMarkerEditors.some((ed) => ed.ownsTarget(target))) return
      armTool()
    },
    true,
  )
  area.addEventListener('areashow', () => armTool())
  area.addEventListener('markercreate', syncEditButtons)
  for (const name of ['markerselect', 'markerdeselect', 'markerdelete', 'markerchange', 'areastatechange'] as const) {
    area.addEventListener(name, syncEditButtons)
  }

  syncSwatches()
  syncEditButtons()
  toolButtons.get(tool)!.setAttribute('aria-pressed', 'true')

  return {
    element,
    setImage(img) {
      // 換圖後舊標註的座標沒有意義
      if (image) area.restoreState({ version: 3, width: img.naturalWidth, height: img.naturalHeight, markers: [] }, false)
      image = img
      area.targetImage = img
      setTimeout(armTool, 0)
    },
    async render() {
      if (!image) throw new Error('no image')
      // 結束進行中的文字輸入與選取，確保狀態完整
      area.switchToSelectMode()
      const canvas = document.createElement('canvas')
      const renderer = new Renderer()
      renderer.targetImage = image
      renderer.naturalSize = true
      renderer.imageType = 'image/png'
      await renderer.rasterize(area.getState(), canvas)
      return canvas
    },
    hasMarkers: () => area.getState().markers.length > 0,
    setDisabled(value) {
      disabled = value
      element.toggleAttribute('inert', value)
      syncEditButtons()
    },
    destroy() {
      area.remove()
    },
  }
}

function iconButton(icon: string, label: string): HTMLButtonElement {
  const btn = document.createElement('button')
  btn.type = 'button'
  btn.className = 'tool'
  btn.innerHTML = icon
  btn.title = label
  btn.setAttribute('aria-label', label)
  return btn
}
