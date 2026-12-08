const API_URL = import.meta.env.VITE_API_URL || 'http://localhost:8000/api'

export type Store = {
  id: number
  salla_store_id: number | null
  external_store_id?: string | null
  platform?: 'salla' | 'zid'
  name: string
  domain?: string
}

export type User = {
  id: number
  name: string
  email: string
  is_admin?: boolean
  stores: Store[]
}

export type Order = {
  id: number
  salla_order_id: number | null
  external_order_id?: string | null
  display_order_id?: string
  customer_name?: string
  phone?: string
  total: string
  first_entry_url?: string
  last_entry_url?: string
  sessions_count: number
  ordered_at?: string
  status?: string
  first_visit_at?: string
  last_visit_at?: string
  journey_duration_seconds?: number | null
}

export type PageView = {
  url: string
  viewed_at: string
  duration_seconds?: number
  is_thank_you?: boolean
}

export type SessionEvent = {
  type: string
  meta?: Record<string, unknown>
  occurred_at: string
}

export type JourneySession = {
  id: number
  session_id: string
  session_number?: number
  entry_url: string
  started_at: string
  ended_at?: string
  duration_seconds: number
  page_views_count: number
  is_purchase_session: boolean
  page_views: PageView[]
  events: SessionEvent[]
}

export type VisitSourceType = {
  visit_type: 'ad' | 'organic' | 'unspecified'
  unique_visitors: number
  buyers: number
  sales: number
  conversion_rate: number
}

export type VisitSource = {
  name: string | null
  logo?: string | null
  visits: number
  unique_visitors?: number
  buyers?: number
  ad_visits: number
  organic_visits: number
  unspecified_visits: number
  orders: number
  sales: number
  conversion_rate: number
  stayed_10s?: number
  scroll_50?: number
  whatsapp_clicks?: number
  add_to_cart?: number
  checkout_reached?: number
  orders_same_session?: number
  engaged_count?: number
  orders_30_days?: number
  types?: VisitSourceType[]
}

export type EntryLinkSuggestion = {
  entry_url: string
  visits: number
  page_title?: string | null
}

export type CampaignRow = {
  entry_url: string
  page_title?: string | null
  sales?: number
  sources?: VisitSource[]
  unique_visitors?: number
  buyers?: number
  visits: number
  lcp_p75: number | null
  lcp_rating: 'good' | 'needs_improvement' | 'poor' | null
  bounce_count?: number
  bounce_rate: number
  stayed_10s?: number
  stayed_10s_rate?: number
  scroll_50?: number
  scroll_50_rate?: number
  engaged_count?: number
  engaged_rate: number
  whatsapp_clicks: number
  whatsapp_rate?: number
  add_to_cart: number
  add_to_cart_rate?: number
  checkout_reached: number
  checkout_rate?: number
  orders_same_session: number
  orders_same_session_rate?: number
  orders_30_days: number
  orders_30_days_rate?: number
  orders: number
  conversion_rate: number
  last_visit_at?: string
  badge?: 'best_seller' | 'top_conversion' | null
}

export type TikTokMetrics = {
  spend: number
  cpm: number
  impressions: number
  clicks: number
  cpc: number
  ctr: number
  add_to_cart: number
  initiate_checkout: number
  complete_payment: number
  complete_payment_roas: number
  cost_per_complete_payment: number
  matched: boolean
}

export type TikTokCampaignRow = CampaignRow & {
  campaign_name?: string | null
  campaign_id?: string | null
  tiktok: TikTokMetrics
}

export type TikTokStatus = {
  configured: boolean
  connected: boolean
  status?: string | null
  advertiser_id?: string | null
  advertiser_name?: string | null
  advertisers: { id: string; name: string }[]
}

export type ProductPerformanceRow = {
  id: number
  external_product_id: string
  name?: string | null
  sku?: string | null
  price: string
  currency?: string | null
  image_url?: string | null
  url?: string | null
  status: string
  views: number
  interactions: number
  add_to_cart: number
  purchases: number
  top_source?: { entry_url: string; count: number } | null
}

export type TrafficSource = {
  id: number
  name: string
  logo: string | null
}

export type TrafficRule = {
  id: number
  kind: 'source' | 'type'
  method: 'click_id' | 'utm' | 'referrer'
  match_value: string
  result: string
  priority: number
  enabled: boolean
}

export type TrafficVisit = {
  id: number
  store_name: string | null
  url: string
  click_ids: string[]
  utm_source: string | null
  utm_medium: string | null
  referrer_host: string | null
  source_method: string | null
  source_name: string | null
  visit_type_method: string | null
  visit_type: 'ad' | 'organic' | 'unspecified'
  started_at: string | null
}

export type TrafficVisitStats = {
  total: number
  known: number
  unknown: number
  ad: number
  organic: number
  unspecified: number
}

export type EntryLinksSummary = {
  link_count: number
  total_visits: number
  total_unique_visitors?: number
  total_buyers?: number
  total_add_to_cart: number
  total_orders: number
  total_bounce: number
  total_stayed_10s: number
  total_scroll_50: number
  total_engaged: number
  total_whatsapp: number
  total_checkout: number
  total_orders_same_session: number
  total_orders_30_days: number
  bounce_rate: number
  stayed_10s_rate: number
  scroll_50_rate: number
  engaged_rate: number
  whatsapp_rate: number
  add_to_cart_rate: number
  checkout_rate: number
  orders_same_session_rate: number
  conversion_rate: number
  avg_engagement_rate: number
  total_sales?: number
}

function getToken() {
  return localStorage.getItem('tatabu_token')
}

export function hasAuthToken() {
  return Boolean(getToken())
}

const SALLA_STORE_KEY = 'tatabu_store_id'
const ZID_STORE_KEY = 'tatabu_zid_store_id'

export function isZidAnalyticsPath(pathname: string) {
  return pathname === '/zid' || pathname.startsWith('/zid/')
}

export function analyticsPrefix(pathname = typeof window !== 'undefined' ? window.location.pathname : '') {
  return isZidAnalyticsPath(pathname) ? '/zid' : ''
}

function getStoreId() {
  const path = typeof window !== 'undefined' ? window.location.pathname : ''
  if (isZidAnalyticsPath(path)) return localStorage.getItem(ZID_STORE_KEY)
  if (path.startsWith('/tiktok') || path.startsWith('/settings/tiktok')) {
    return localStorage.getItem(SALLA_STORE_KEY) || localStorage.getItem(ZID_STORE_KEY)
  }
  return localStorage.getItem(SALLA_STORE_KEY)
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(options.headers as Record<string, string>),
  }

  const token = getToken()
  if (token) headers.Authorization = `Bearer ${token}`

  const storeId = getStoreId()
  if (storeId) headers['X-Store-Id'] = storeId

  const response = await fetch(`${API_URL}${path}`, { ...options, headers })
  const body = await response.json().catch(() => ({}))

  if (!response.ok) {
    const firstFieldError = body.errors
      ? Object.values(body.errors as Record<string, string[]>)[0]?.[0]
      : undefined
    const fallback =
      localStorage.getItem('tatabu_public_lang_v2') === 'ar' ? 'حدث خطأ في الطلب' : 'Request failed'
    throw new Error(firstFieldError || body.message || fallback)
  }

  return body as T
}

export const api = {
  login(email: string, password: string) {
    return request<{ token: string; user: User }>('/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password }),
    })
  },

  logout() {
    return request<{ ok: boolean }>('/logout', { method: 'POST' })
  },

  me() {
    return request<{ user: User }>('/me')
  },

  orders(params: { page?: number; perPage?: number; q?: string; from?: string; to?: string } = {}) {
    const query = new URLSearchParams()
    query.set('page', String(params.page ?? 1))
    query.set('per_page', String(params.perPage ?? 10))
    if (params.q) query.set('q', params.q)
    if (params.from) query.set('from', params.from)
    if (params.to) query.set('to', params.to)
    return request<{ data: Order[]; current_page: number; last_page: number; total: number }>(
      `/orders?${query}`
    )
  },

  orderJourney(orderId: number) {
    return request<{ order: Order; sessions: JourneySession[] }>(`/orders/${orderId}/journey`)
  },

  campaigns(params: Record<string, string | number>) {
    const query = new URLSearchParams(
      Object.entries(params).map(([k, v]) => [k, String(v)])
    )
    return request<{ data: CampaignRow[]; total: number; has_more: boolean }>(
      `/campaigns?${query}`
    )
  },

  entryLinks(params: Record<string, string | number>) {
    const query = new URLSearchParams(
      Object.entries(params).map(([k, v]) => [k, String(v)])
    )
    return request<{
      summary: EntryLinksSummary
      data: CampaignRow[]
      total: number
      current_page: number
      last_page: number
      per_page: number
      suggestions: EntryLinkSuggestion[]
    }>(`/entry-links?${query}`)
  },

  entryUrls() {
    return request<{ data: string[] }>('/entry-urls')
  },

  tiktokStatus() {
    return request<TikTokStatus>('/integrations/tiktok')
  },

  tiktokConnect() {
    return request<{ url: string }>('/integrations/tiktok/connect')
  },

  tiktokSelectAdvertiser(advertiserId: string) {
    return request<Pick<TikTokStatus, 'connected' | 'advertiser_id' | 'advertiser_name' | 'advertisers'>>(
      '/integrations/tiktok',
      {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ advertiser_id: advertiserId }),
      }
    )
  },

  tiktokDisconnect() {
    return request<{ ok: boolean; connected: boolean }>('/integrations/tiktok', { method: 'DELETE' })
  },

  tiktokCampaigns(params: Record<string, string | number>) {
    const query = new URLSearchParams(
      Object.entries(params).map(([k, v]) => [k, String(v)])
    )
    return request<{
      data: TikTokCampaignRow[]
      total: number
      has_more: boolean
      connected: boolean
      warning?: string | null
    }>(`/tiktok/campaigns?${query}`)
  },

  forgotPassword(email: string) {
    return request<{ message: string }>('/password/forgot', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email }),
    })
  },

  validatePasswordReset(email: string, token: string) {
    const query = new URLSearchParams({ email, token })
    return request<{ ok: boolean }>(`/password/reset/validate?${query}`)
  },

  resetPassword(payload: {
    email: string
    token: string
    password: string
    password_confirmation: string
  }) {
    return request<{ token: string; user: User }>('/password/reset', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  register(payload: {
    email: string
    password: string
  }) {
    return request<{ token: string; user: User }>('/register', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  sallaStatus() {
    return request<{
      install_url: string | null
      connected: Store[]
    }>('/integrations/salla')
  },

  sallaClaim(code: string) {
    return request<{ ok: boolean; user: User }>('/integrations/salla/claim', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ code }),
    })
  },

  sallaSendClaimCode(sallaStoreId: number) {
    return request<{ message: string }>('/integrations/salla/send-claim-code', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ salla_store_id: sallaStoreId }),
    })
  },

  zidStatus() {
    return request<{
      configured: boolean
      install_url: string | null
      connected: Store[]
    }>('/integrations/zid')
  },

  zidConnect() {
    return request<{ url: string }>('/integrations/zid/connect')
  },

  zidClaim(code: string) {
    return request<{ ok: boolean; user: User }>('/integrations/zid/claim', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ code }),
    })
  },

  zidSendClaimCode(externalStoreId: string) {
    return request<{ message: string }>('/integrations/zid/send-claim-code', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ external_store_id: externalStoreId }),
    })
  },

  products() {
    return request<{ data: ProductPerformanceRow[] }>('/products')
  },

  adminSources() {
    return request<{ data: TrafficSource[] }>('/admin/traffic/sources')
  },

  createAdminSource(payload: { name: string; logo?: string | null }) {
    return request<{ data: TrafficSource }>('/admin/traffic/sources', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  adminRules() {
    return request<{ data: TrafficRule[] }>('/admin/traffic/rules')
  },

  createAdminRule(payload: { kind: 'source' | 'type'; method: string; match_value: string; result: string }) {
    return request<{ data: TrafficRule }>('/admin/traffic/rules', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  updateAdminRule(id: number, payload: { match_value?: string; result?: string; enabled?: boolean }) {
    return request<{ data: TrafficRule }>(`/admin/traffic/rules/${id}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  adminVisits(params: { kind: 'source' | 'type'; result?: string; page?: number }) {
    const query = new URLSearchParams()
    query.set('kind', params.kind)
    query.set('page', String(params.page ?? 1))
    if (params.result) query.set('result', params.result)
    return request<{
      stats: TrafficVisitStats
      data: TrafficVisit[]
      current_page: number
      last_page: number
      total: number
    }>(`/admin/traffic/visits?${query}`)
  },
}

export function saveAuth(token: string, storeId?: number) {
  localStorage.setItem('tatabu_token', token)
  if (storeId) {
    localStorage.setItem(SALLA_STORE_KEY, String(storeId))
  } else {
    localStorage.removeItem(SALLA_STORE_KEY)
  }
}

export function completeAuth(token: string, user: User) {
  const salla = pickSallaStore(user.stores)
  const zid = pickZidStore(user.stores)
  localStorage.setItem('tatabu_token', token)
  if (salla) localStorage.setItem(SALLA_STORE_KEY, String(salla.id))
  else localStorage.removeItem(SALLA_STORE_KEY)
  if (zid) localStorage.setItem(ZID_STORE_KEY, String(zid.id))
  else localStorage.removeItem(ZID_STORE_KEY)
  if (salla) return '/orders'
  if (zid) return '/zid/orders'
  return '/settings/store'
}

export function setStoreId(storeId: number) {
  localStorage.setItem(SALLA_STORE_KEY, String(storeId))
}

export function setZidStoreId(storeId: number) {
  localStorage.setItem(ZID_STORE_KEY, String(storeId))
}

export function getSallaStoreId() {
  return localStorage.getItem(SALLA_STORE_KEY)
}

export function getZidStoreId() {
  return localStorage.getItem(ZID_STORE_KEY)
}

export function getSelectedStoreId() {
  return getStoreId()
}

export function pickSallaStore(stores: Store[]) {
  return stores.find((store) => store.platform !== 'zid' && (store.salla_store_id ?? 0) > 0) ?? stores.find((store) => store.platform !== 'zid')
}

export function pickZidStore(stores: Store[]) {
  return stores.find((store) => store.platform === 'zid')
}

export function pickDefaultStore(stores: Store[]) {
  return pickSallaStore(stores) ?? stores[0]
}

export function clearAuth() {
  localStorage.removeItem('tatabu_token')
  localStorage.removeItem(SALLA_STORE_KEY)
  localStorage.removeItem(ZID_STORE_KEY)
}
