export type TrafficPlatform =
  | 'tiktok'
  | 'google'
  | 'snapchat'
  | 'facebook'
  | 'meta'
  | 'instagram'
  | 'whatsapp'
  | 'youtube'
  | 'x'
  | 'unknown'

const SOURCE_ALIASES: Record<string, Exclude<TrafficPlatform, 'unknown'>> = {
  tiktok: 'tiktok',
  tik_tok: 'tiktok',
  tt: 'tiktok',
  bytedance: 'tiktok',
  google: 'google',
  googleads: 'google',
  google_ads: 'google',
  adwords: 'google',
  snapchat: 'snapchat',
  snap: 'snapchat',
  facebook: 'facebook',
  fb: 'facebook',
  meta: 'meta',
  instagram: 'instagram',
  ig: 'instagram',
  whatsapp: 'whatsapp',
  wa: 'whatsapp',
  youtube: 'youtube',
  yt: 'youtube',
  twitter: 'x',
  x: 'x',
}

export const TRAFFIC_PLATFORM_LABELS: Record<Exclude<TrafficPlatform, 'unknown'>, string> = {
  tiktok: 'TikTok',
  google: 'Google',
  snapchat: 'Snapchat',
  facebook: 'Facebook',
  meta: 'Meta',
  instagram: 'Instagram',
  whatsapp: 'WhatsApp',
  youtube: 'YouTube',
  x: 'X',
}

export function resolveTrafficPlatform(url?: string | null): TrafficPlatform {
  if (!url) return 'unknown'

  let parsed: URL
  try {
    parsed = new URL(url)
  } catch {
    return 'unknown'
  }

  const params = parsed.searchParams
  const utm = params.get('utm_source')?.trim() ?? ''
  if (utm) {
    return SOURCE_ALIASES[normalizeToken(utm)] ?? 'unknown'
  }

  if (params.has('gclid') || params.has('gbraid') || params.has('wbraid') || params.has('gad_source')) {
    return 'google'
  }
  if (params.has('fbclid')) return 'facebook'
  if (params.has('ttclid')) return 'tiktok'
  if (params.has('ScCid') || params.has('sccid') || params.has('sc_cid')) return 'snapchat'
  if (params.has('twclid')) return 'x'

  return platformFromHost(parsed.hostname)
}

function normalizeToken(value: string) {
  return value.toLowerCase().replace(/[\s-]+/g, '_')
}

const CLICK_ID_PARAMS = ['gclid', 'gbraid', 'wbraid', 'gad_source', 'fbclid', 'ttclid', 'twclid', 'msclkid', 'sccid', 'sc_cid', 'yclid']

const PAID_MEDIUMS = new Set([
  'cpc',
  'ppc',
  'paid',
  'paidsocial',
  'paid_social',
  'cpm',
  'cpv',
  'cpa',
  'display',
  'banner',
  'retargeting',
  'ads',
  'ad',
  'paidsearch',
  'paid_search',
  'social_paid',
  'sem',
])

export type VisitKind = 'ad' | 'organic' | 'unspecified'

export function resolveVisitKind(url?: string | null): VisitKind {
  if (!url) return 'unspecified'

  let parsed: URL
  try {
    parsed = new URL(url)
  } catch {
    return 'unspecified'
  }

  const medium = normalizeToken(readParam(parsed.searchParams, 'utm_medium'))
  const paidMedium =
    medium !== '' && (PAID_MEDIUMS.has(medium) || medium.includes('cpc') || medium.includes('paid') || medium.includes('ppc'))
  const paidClick = CLICK_ID_PARAMS.some((name) => hasNamedParam(parsed.searchParams, name))
  if (paidMedium || paidClick) return 'ad'
  if (resolveTrafficPlatform(url) !== 'unknown') return 'organic'
  return 'unspecified'
}

function hasNamedParam(params: URLSearchParams, name: string) {
  const target = name.toLowerCase()
  for (const key of params.keys()) {
    if (key.toLowerCase() === target) return true
  }
  return false
}

function readParam(params: URLSearchParams, name: string) {
  const target = name.toLowerCase()
  for (const [key, value] of params.entries()) {
    if (key.toLowerCase() === target) return value
  }
  return ''
}

function platformFromHost(hostname: string): TrafficPlatform {
  const host = hostname.replace(/^www\./, '').toLowerCase()
  if (host === 'tiktok.com' || host.endsWith('.tiktok.com')) return 'tiktok'
  if (
    host === 'google.com' ||
    host.endsWith('.google.com') ||
    /(^|\.)google\.[a-z.]+$/.test(host) ||
    host.includes('googleadservices') ||
    host.includes('doubleclick.net')
  ) {
    return 'google'
  }
  if (host === 'snapchat.com' || host.endsWith('.snapchat.com')) return 'snapchat'
  if (host === 'facebook.com' || host.endsWith('.facebook.com') || host === 'fb.com' || host.endsWith('.fb.com') || host === 'fb.me') {
    return 'facebook'
  }
  if (host === 'instagram.com' || host.endsWith('.instagram.com')) return 'instagram'
  if (host === 'whatsapp.com' || host.endsWith('.whatsapp.com') || host === 'wa.me') return 'whatsapp'
  if (host === 'youtube.com' || host.endsWith('.youtube.com') || host === 'youtu.be') return 'youtube'
  if (host === 'x.com' || host.endsWith('.x.com') || host === 'twitter.com' || host.endsWith('.twitter.com') || host === 't.co') {
    return 'x'
  }
  return 'unknown'
}
