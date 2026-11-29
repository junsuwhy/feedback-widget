// 環境資料（SPEC §7.3）。不讀 cookie、storage、表單內容。
// UA 解析自己寫一個小的：只要瀏覽器與 OS 的名稱、主版本，不引入 ua-parser-js（v2 是 AGPL）。
import { isoWithOffset } from '../shared/time'

export interface EnvData {
  userAgent: string
  browser: { name: string; version: string }
  os: { name: string; version: string }
  viewport: { width: number; height: number }
  screen: { width: number; height: number }
  devicePixelRatio: number
  language: string
  timezone: string
  clientTime: string
}

interface UADataBrand {
  brand: string
  version: string
}
interface UAData {
  brands?: UADataBrand[]
  platform?: string
  getHighEntropyValues?: (hints: string[]) => Promise<{ platformVersion?: string; fullVersionList?: UADataBrand[] }>
}

export function parseBrowser(ua: string): { name: string; version: string } {
  const rules: Array<[string, RegExp]> = [
    ['Edge', /Edg(?:e|A|iOS)?\/([\d.]+)/],
    ['Opera', /OPR\/([\d.]+)/],
    ['Samsung Internet', /SamsungBrowser\/([\d.]+)/],
    ['Firefox', /(?:Firefox|FxiOS)\/([\d.]+)/],
    ['Chrome', /(?:Chrome|CriOS)\/([\d.]+)/],
    ['Safari', /Version\/([\d.]+).*Safari\//],
  ]
  for (const [name, re] of rules) {
    const m = ua.match(re)
    if (m) return { name, version: m[1].split('.')[0] }
  }
  return { name: 'Unknown', version: '' }
}

export function parseOS(ua: string): { name: string; version: string } {
  let m: RegExpMatchArray | null
  if ((m = ua.match(/Windows NT ([\d.]+)/))) {
    // UA 凍結後 Windows 11 也回報 10.0，這裡只能寫 10/11
    const map: Record<string, string> = { '10.0': '10/11', '6.3': '8.1', '6.2': '8', '6.1': '7' }
    return { name: 'Windows', version: map[m[1]] ?? m[1] }
  }
  if ((m = ua.match(/Android ([\d.]+)/))) return { name: 'Android', version: m[1] }
  if ((m = ua.match(/(?:iPhone|CPU) OS ([\d_]+)/))) return { name: 'iOS', version: m[1].replace(/_/g, '.') }
  if ((m = ua.match(/Mac OS X ([\d_.]+)/))) return { name: 'macOS', version: m[1].replace(/_/g, '.') }
  if (/CrOS/.test(ua)) return { name: 'ChromeOS', version: '' }
  if (/Linux/.test(ua)) return { name: 'Linux', version: '' }
  return { name: 'Unknown', version: '' }
}

export async function collectEnv(): Promise<EnvData> {
  const ua = navigator.userAgent
  const browser = parseBrowser(ua)
  const os = parseOS(ua)

  // Chromium 的 UA 字串已凍結 OS 版本；有 userAgentData 就用它補上真實版本
  const uaData = (navigator as unknown as { userAgentData?: UAData }).userAgentData
  if (uaData?.getHighEntropyValues) {
    try {
      const high = await Promise.race([
        uaData.getHighEntropyValues(['platformVersion']),
        new Promise<never>((_, reject) => setTimeout(reject, 500)),
      ])
      const v = high.platformVersion
      if (v) {
        if (uaData.platform === 'Windows') os.version = Number(v.split('.')[0]) >= 13 ? '11' : '10'
        else if (uaData.platform === 'macOS') os.version = v.replace(/\.0$/, '')
      }
    } catch {
      // 沒有就用 UA 字串解析出來的
    }
  }

  let timezone = ''
  try {
    timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''
  } catch {
    // 舊瀏覽器
  }

  return {
    userAgent: ua,
    browser,
    os,
    viewport: { width: window.innerWidth, height: window.innerHeight },
    screen: { width: screen.width, height: screen.height },
    devicePixelRatio: window.devicePixelRatio || 1,
    language: navigator.language || '',
    timezone,
    clientTime: isoWithOffset(),
  }
}
