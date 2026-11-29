import type { Locale } from '../shared/types'

const zh = {
  dialogTitle: '回報問題',
  close: '關閉',
  // 工具
  toolSelect: '選取／移動',
  toolFrame: '框線',
  toolArrow: '箭頭',
  toolLine: '直線',
  toolFreehand: '手繪',
  toolHighlighter: '螢光筆',
  toolText: '文字',
  toolCover: '塗黑',
  color: '顏色',
  undo: '復原',
  redo: '重做',
  deleteSelected: '刪除選取的標註',
  toolHint: '在圖上拖曳來標註；個資請用「塗黑」蓋掉。',
  // 圖片
  capturing: '正在擷取畫面…',
  captureFailed: '無法擷取這個頁面的畫面。',
  captureFailedUpload: '無法擷取這個頁面的畫面，請改用上傳圖片。',
  uploadInstead: '改用上傳圖片',
  uploadPick: '選擇圖片',
  recapture: '改回擷圖',
  uploadInvalid: '只接受 PNG、JPEG 或 WebP 圖片。',
  imageTooLarge: (mb: string) => `圖片壓縮後仍超過 ${mb} MB，請裁小一點或改用較小的圖片。`,
  // 表單
  fieldTitle: '標題',
  fieldTitlePlaceholder: '一句話說明問題',
  fieldDescription: '描述',
  fieldDescriptionPlaceholder: '怎麼操作會發生？預期應該是什麼結果？',
  optional: '選填',
  fieldType: '類型',
  consent: '我已確認圖片中沒有未遮蔽的個資',
  submit: '送出',
  submitting: '送出中…',
  cancel: '取消',
  errTitleRequired: '請填寫標題。',
  errConsentRequired: '送出前請確認圖片中沒有未遮蔽的個資。',
  errNoImage: '沒有可送出的圖片。',
  // 設定
  loadingConfig: '載入設定中…',
  configFailed: '無法載入回報設定。',
  retry: '重試',
  // 放棄
  discardQuestion: '要放棄這次回報嗎？標註和填寫的內容不會保留。',
  discardYes: '放棄',
  discardNo: '繼續編輯',
  // 結果
  doneTitle: '已建立 issue',
  doneLink: (n: number) => `在 GitHub 上查看 #${n}`,
  doneClose: '完成',
  // 錯誤
  errNetwork: '連不上伺服器，請確認網路後再試一次。你的標註和內容都還在。',
  errAuth: '登入狀態已失效，請重新整理頁面後再試。',
  errForbidden: '這個帳號沒有回報權限。',
  errRateLimited: (s: number) => `送出太頻繁，請在 ${s} 秒後再試。`,
  errUpstream: '伺服器已收到回報，但建立 issue 時失敗。可以直接再送一次。',
  errGeneric: (code: string) => `送出失敗（${code}）。`,
}

type Dict = typeof zh

const en: Dict = {
  dialogTitle: 'Report an issue',
  close: 'Close',
  toolSelect: 'Select / move',
  toolFrame: 'Frame',
  toolArrow: 'Arrow',
  toolLine: 'Line',
  toolFreehand: 'Freehand',
  toolHighlighter: 'Highlighter',
  toolText: 'Text',
  toolCover: 'Redact',
  color: 'Color',
  undo: 'Undo',
  redo: 'Redo',
  deleteSelected: 'Delete selected annotation',
  toolHint: 'Drag on the image to annotate. Use Redact to cover personal data.',
  capturing: 'Capturing the page…',
  captureFailed: 'Could not capture this page.',
  captureFailedUpload: 'Could not capture this page. Upload an image instead.',
  uploadInstead: 'Upload an image instead',
  uploadPick: 'Choose image',
  recapture: 'Back to capture',
  uploadInvalid: 'Only PNG, JPEG, or WebP images are accepted.',
  imageTooLarge: (mb) => `The image is still over ${mb} MB after compression. Use a smaller image.`,
  fieldTitle: 'Title',
  fieldTitlePlaceholder: 'Describe the problem in one line',
  fieldDescription: 'Description',
  fieldDescriptionPlaceholder: 'What did you do, and what did you expect to happen?',
  optional: 'optional',
  fieldType: 'Type',
  consent: 'I confirm the image shows no unmasked personal data',
  submit: 'Submit',
  submitting: 'Submitting…',
  cancel: 'Cancel',
  errTitleRequired: 'Enter a title.',
  errConsentRequired: 'Confirm the image shows no unmasked personal data before submitting.',
  errNoImage: 'There is no image to submit.',
  loadingConfig: 'Loading settings…',
  configFailed: 'Could not load the feedback settings.',
  retry: 'Retry',
  discardQuestion: 'Discard this report? Your annotations and text will be lost.',
  discardYes: 'Discard',
  discardNo: 'Keep editing',
  doneTitle: 'Issue created',
  doneLink: (n) => `View #${n} on GitHub`,
  doneClose: 'Done',
  errNetwork: 'Could not reach the server. Check your connection and try again. Your work is still here.',
  errAuth: 'Your session has expired. Reload the page and try again.',
  errForbidden: 'This account is not allowed to submit feedback.',
  errRateLimited: (s) => `Too many submissions. Try again in ${s} seconds.`,
  errUpstream: 'The server received the report but could not create the issue. You can submit again.',
  errGeneric: (code) => `Submission failed (${code}).`,
}

export type Messages = Dict

export function messages(locale: Locale): Messages {
  return locale === 'zh-TW' ? zh : en
}

export function typeLabel(label: Record<string, string>, locale: Locale, id: string): string {
  return label[locale] || label.en || label['zh-TW'] || id
}
