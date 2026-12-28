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
  first_source_name?: string | null
  last_source_name?: string | null
  first_visit_type?: 'ad' | 'organic' | 'unspecified' | null
  last_visit_type?: 'ad' | 'organic' | 'unspecified' | null
  first_tracking_link_name?: string | null
  last_tracking_link_name?: string | null
  sessions_count: number
  orders_count?: number
  ordered_at?: string
  status?: string
  first_visit_at?: string
  last_visit_at?: string
  journey_duration_seconds?: number | null
}

export type JourneyPurchase = {
  id: number
  display_order_id?: string
  total: string | number
  ordered_at?: string | null
  tracking_session_id?: number | null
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
  source_name?: string | null
  source_method?: string | null
  tracking_link_name?: string | null
  visit_type?: 'ad' | 'organic' | 'unspecified' | null
  page_title?: string | null
  product_image_url?: string | null
  is_product?: boolean
  started_at: string
  ended_at?: string
  duration_seconds: number
  page_views_count: number
  is_purchase_session: boolean
  page_views: PageView[]
  events: SessionEvent[]
}

export type FunnelMetrics = {
  unique_visitors: number
  whatsapp_clicks: number
  add_to_cart: number
  checkout_reached: number
  buyers_same_session: number
  buyers_later: number
}

export type VisitSourceType = {
  visit_type: 'ad' | 'organic' | 'unspecified'
  unique_visitors: number
  buyers: number
  sales: number
  conversion_rate: number
}

export type VisitSourceLink = {
  entry_url: string
  name?: string | null
  visit_type: 'ad' | 'organic' | 'unspecified'
  unique_visitors: number
  buyers: number
  sales: number
  visits: number
  stayed_10s?: number
  scroll_50?: number
  whatsapp_clicks?: number
  add_to_cart?: number
  checkout_reached?: number
  orders_same_session?: number
  orders_30_days?: number
  engaged_count?: number
  funnel?: FunnelMetrics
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
  funnel?: FunnelMetrics
  types?: VisitSourceType[]
  links?: VisitSourceLink[]
}

export type TrackingLinksSummary = {
  link_count: number
  unique_visitors: number
  buyers: number
  sales: number
}

export type TrackingLinkRow = {
  id: number
  code: string
  name: string
  destination_url: string
  url: string
  status: 'active' | 'archived'
  created_at?: string | null
  unique_visitors?: number
  buyers?: number
  sales?: number
  conversion_rate?: number | null
}

export type EntryLinkSuggestion = {
  entry_url: string
  visits: number
  page_title?: string | null
  product_name?: string | null
}

export type CampaignRow = {
  entry_url: string
  page_title?: string | null
  product_name?: string | null
  image_url?: string | null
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
  last_purchase_at?: string | null
  badge?: 'best_seller' | 'top_conversion' | null
  stayed_10s_unique_visitors?: number
  scroll_50_unique_visitors?: number
  funnel?: FunnelMetrics
}

export type TikTokMetrics = {
  spend: number | null
  cpm: number | null
  impressions: number | null
  clicks: number | null
  landing_page_views?: number | null
  landing_page_view_rate?: number | null
  cost_per_landing_page_view?: number | null
  cpc: number | null
  ctr: number | null
  add_to_cart: number | null
  initiate_checkout: number | null
  complete_payment: number | null
  purchase_value?: number | null
  conversion_rate?: number | null
  tiktok_conversion_rate?: number | null
  complete_payment_roas?: number | null
  cost_per_complete_payment?: number | null
  roas?: number | null
  matched?: boolean
}

export type TikTokCampaignRow = {
  id: string
  name: string
  level: 'campaign' | 'adgroup' | 'ad'
  campaign_id?: string | null
  adgroup_id?: string | null
  ad_id?: string | null
  status?: string | null
  status_key?: 'on' | 'off' | 'unknown'
  status_label?: string | null
  landing_page_url?: string | null
  unique_visitors: number | null
  visits: number | null
  engaged_count: number | null
  engaged_rate: number | null
  bounce_rate: number | null
  stayed_10s: number | null
  scroll_50: number | null
  stayed_10s_unique_visitors?: number | null
  scroll_50_unique_visitors?: number | null
  whatsapp_clicks: number | null
  add_to_cart: number | null
  checkout_reached: number | null
  buyers: number | null
  orders: number | null
  conversion_rate: number | null
  sales: number | null
  cpa: number | null
  roas: number | null
  spend: number | null
  impressions: number | null
  clicks: number | null
  landing_page_views?: number | null
  tiktok: TikTokMetrics
}

export type TikTokCampaignSummary = {
  spend: number | null
  impressions: number | null
  clicks: number | null
  landing_page_views?: number | null
  cpm: number | null
  cpc: number | null
  ctr: number | null
  landing_page_view_rate?: number | null
  cost_per_landing_page_view?: number | null
  purchase_value: number | null
  complete_payment: number | null
  tiktok_add_to_cart?: number | null
  tiktok_initiate_checkout?: number | null
  tiktok_conversion_rate?: number | null
  tiktok_cpa?: number | null
  tiktok_roas: number | null
  unique_visitors: number | null
  visits?: number | null
  engaged_count?: number | null
  engaged_rate?: number | null
  bounce_rate?: number | null
  stayed_10s_unique_visitors?: number | null
  scroll_50_unique_visitors?: number | null
  whatsapp_clicks?: number | null
  add_to_cart?: number | null
  checkout_reached?: number | null
  buyers: number | null
  orders: number | null
  sales: number | null
  conversion_rate: number | null
  cpa: number | null
  roas: number | null
}

export type TikTokSyncState = {
  status?: string | null
  catalog_status?: string | null
  report_status?: string | null
  last_success_at?: string | null
  error?: string | null
  incomplete?: boolean
}

export type TikTokCoverage = {
  tiktok_from?: string | null
  tracking_from?: string | null
  tracking_unavailable?: boolean
  overlap_from?: string | null
  timezone_mismatch?: boolean
}

export type TikTokCurrency = {
  advertiser?: string | null
  store?: string | null
  compatible?: boolean
  timezone?: string | null
}

export type TikTokCampaignProduct = {
  name?: string | null
  image_url?: string | null
  quantity: number
}

export type TikTokCampaignCustomer = {
  identity_id: number
  name?: string | null
  sales: number
  positions: string[]
  first_touch_at?: string | null
  order_id?: number
}

export type TikTokStatus = {
  configured: boolean
  connected: boolean
  store_bound?: boolean
  needs_store_binding?: boolean
  status?: string | null
  advertiser_id?: string | null
  advertiser_name?: string | null
  advertisers: { id: string; name: string; currency?: string | null; timezone?: string | null }[]
  currency?: string | null
  timezone?: string | null
  store_currency?: string | null
  binding_version?: number | null
  last_success_at?: string | null
  sync_status?: string | null
  catalog_sync_status?: string | null
  report_sync_status?: string | null
  sync_error?: string | null
}

export type ProductInsightRules = {
  interest: number
  interestDays: number
  low: number
  dead: number
  noview: number
  changeDays: number
  growth: number
  decline: number
  minQty: number
  minVisits: number
  visitGrowth: number
  visitDecline: number
  behaviorDays: number
  noSales: number
  noCart: number
  cart: number
  highConv: number
  highMin: number
  smallMin: number
  smallMax: number
  lowConv: number
  lowMin: number
  cartRate: number
  cartConv: number
  bounce: number
  bounceMin: number
}

export type ProductPerformanceRow = {
  id: number
  external_product_id: string
  name: string | null
  sku: string | null
  price: number
  currency: string | null
  image_url: string | null
  url: string | null
  status: string
  published: boolean
  category_name: string | null
  category_names?: string[]
  category_ids?: number[]
  inventory_quantity: number | null
  inventory_infinite: boolean
  cost: number | null
  has_description: boolean
  has_image: boolean
  has_title: boolean
  unique_visitors: number
  visits: number
  add_to_cart: number
  add_to_cart_rate: number | null
  buyers: number
  quantity_sold: number
  sales: number
  conversion_rate: number | null
  revenue_per_visitor: number | null
  bounce_rate: number | null
  engaged_rate: number | null
  last_view_at: string | null
  last_purchase_at: string | null
  sold_window: number
  trend: number | null
  prior_quantity: number
  recent_quantity: number
  cost_value: number | null
  retail_value: number | null
  cover_days: number | null
  matches: string[]
}

export type ProductChartPoint = {
  date: string
  quantity_sold: number
  sales: number
  unique_visitors: number
  add_to_cart: number
  buyers: number
  conversion_rate: number | null
  bounce_rate: number | null
}

export type ProductSourceRow = {
  source: string | null
  unique_visitors: number
  visits: number
  buyers: number
  conversion_rate: number | null
  sales: number
  children: Array<{
    name: string
    unique_visitors: number
    visits: number
    buyers: number
    conversion_rate: number | null
    sales: number
  }>
  links?: Array<{
    id?: string
    entry_url: string
    name: string
    visit_type?: string
    unique_visitors: number
    visits: number
    buyers: number
    conversion_rate: number | null
    sales: number
  }>
}

export type ProductBehavior = {
  bounce_rate: number | null
  engaged_rate: number | null
  engaged_count?: number
  bounce_count?: number
  visits?: number
  steps: Array<{ key: string; count: number | null; rate: number | null; ready?: boolean }>
  funnel?: {
    unique_visitors: number
    steps: Array<{ key: string; count: number | null; rate: number | null; ready?: boolean }>
  }
}

export type CardAvailability = Record<string, { ready: boolean; reason: string | null }>

export type ProductCategoryRow = {
  id: number
  name: string
  products_count: number
  unique_visitors: number
  buyers: number
  conversion_rate: number | null
  sales: number
}

export type ProductReport = {
  product: ProductPerformanceRow
  chart: ProductChartPoint[]
  sources: ProductSourceRow[]
  behavior: ProductBehavior
}

export type ProductListResponse = {
  data: ProductPerformanceRow[]
  categories?: ProductCategoryRow[]
  rules: ProductInsightRules
  card_availability?: CardAvailability
  from: string
  to: string
  sold_days: number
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
  tracking_code?: string | null
  tracking_name?: string | null
  utm_source: string | null
  utm_medium: string | null
  referrer_host: string | null
  source_method: string | null
  source_name: string | null
  original_source_name?: string | null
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

export type BillingAccountStatus = 'active' | 'pending' | 'suspended'
export type BillingSubscriptionStatus = 'active' | 'trial' | 'expired' | 'pending_link' | 'none'
export type BillingConnection = 'connected' | 'disconnected' | 'review'
export type BillingPlatform = 'salla' | 'zid'

export type AdminPlan = {
  id: number
  slug: string
  name: string
  price: number
  duration_days: number
  store_limit: number | null
  features: string
  enabled: boolean
  subscribers_count: number
}

export type AdminSubscriber = {
  id: number
  name: string
  email: string
  phone: string | null
  store_name: string | null
  platforms: BillingPlatform[]
  plan_id: number | null
  plan_name: string | null
  plan_slug: string | null
  plan_duration_days: number | null
  price: number
  account_status: BillingAccountStatus
  subscription_status: BillingSubscriptionStatus
  created_at: string | null
  starts_on: string | null
  ends_on: string | null
  days_remaining: number | null
  last_login_at: string | null
  last_tracking_at: string | null
  stores_count: number
  store_limit: number | null
  has_subscription: boolean
  ads: string[]
  connection: BillingConnection
  pending_trial: boolean
  admin_note: string
}

export type AdminPayment = {
  id: number
  user_id: number
  user_name: string
  amount: number
  paid_on: string
  method: 'bank' | 'card' | 'other'
  reference: string | null
}

export type AdminAuditEntry = {
  id: number
  created_at: string | null
  actor_name: string
  subject_id: number | null
  subject_name: string | null
  action: string
}

export type AdminSubscriberStore = {
  id: number
  name: string | null
  platform: BillingPlatform
  status: 'connected' | 'disconnected'
}

export type AdminSubscriberDetail = AdminSubscriber & {
  stores: AdminSubscriberStore[]
  ad_accounts: { name: string; status: 'connected' | 'disconnected' }[]
  payments: AdminPayment[]
  audit: AdminAuditEntry[]
}

export type SubscriberStats = {
  total: number
  active: number
  trial: number
  expired: number
  ending_soon: number
  estimated_monthly: number
}

export type SubscriberInput = {
  name: string
  email: string
  phone: string | null
  plan_id: number | null
  price: number
  starts_on: string | null
  ends_on: string | null
  store_limit: number | null
  pending_trial: boolean
  account_status: BillingAccountStatus
  note: string
  invite?: boolean
}

export type PlanInput = {
  name: string
  price: number
  duration_days: number
  store_limit: number | null
  features: string
  enabled: boolean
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
  total_stayed_10s_unique_visitors?: number
  total_scroll_50_unique_visitors?: number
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
    return request<{ order: Order; orders?: JourneyPurchase[]; sessions: JourneySession[]; store_logo_url?: string | null }>(`/orders/${orderId}/journey`)
  },

  identityJourney(identityId: number) {
    return request<{ order: Order; orders?: JourneyPurchase[]; sessions: JourneySession[]; store_logo_url?: string | null }>(`/identities/${identityId}/journey`)
  },

  campaigns(params: Record<string, string | number>) {
    const query = new URLSearchParams(
      Object.entries(params).map(([k, v]) => [k, String(v)])
    )
    return request<{ data: CampaignRow[]; total: number; has_more: boolean }>(
      `/campaigns?${query}`
    )
  },

  trackingLinks(params: Record<string, string | number>) {
    const query = new URLSearchParams(
      Object.entries(params).map(([k, v]) => [k, String(v)])
    )
    return request<{ summary: TrackingLinksSummary; data: TrackingLinkRow[] }>(`/tracking-links?${query}`)
  },

  createTrackingLink(body: { name: string; destination_url: string }) {
    return request<{ data: TrackingLinkRow }>('/tracking-links', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    })
  },

  updateTrackingLink(id: number, name: string) {
    return request<{ data: TrackingLinkRow }>(`/tracking-links/${id}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name }),
    })
  },

  archiveTrackingLink(id: number) {
    return request<{ data: TrackingLinkRow }>(`/tracking-links/${id}/archive`, { method: 'POST' })
  },

  restoreTrackingLink(id: number) {
    return request<{ data: TrackingLinkRow }>(`/tracking-links/${id}/restore`, { method: 'POST' })
  },

  trackingLinkBehavior(id: number, params: { from: string; to: string }) {
    const query = new URLSearchParams(params)
    return request<{ data: CampaignRow }>(`/tracking-links/${id}/behavior?${query}`)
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
    return request<Pick<TikTokStatus, 'connected' | 'store_bound' | 'advertiser_id' | 'advertiser_name' | 'advertisers' | 'currency' | 'timezone' | 'binding_version'>>(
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
      summary?: TikTokCampaignSummary
      level?: string
      from?: string
      to?: string
      sync?: TikTokSyncState
      coverage?: TikTokCoverage
      currency?: TikTokCurrency
    }>(`/tiktok/campaigns?${query}`)
  },

  tiktokCampaignReport(params: Record<string, string | number>) {
    const query = new URLSearchParams(
      Object.entries(params).map(([k, v]) => [k, String(v)])
    )
    return request<{
      data: TikTokCampaignRow | null
      products: TikTokCampaignProduct[]
      customers: TikTokCampaignCustomer[]
      connected: boolean
      warning?: string | null
      sync?: TikTokSyncState
      coverage?: TikTokCoverage
      currency?: TikTokCurrency
    }>(`/tiktok/campaigns/report?${query}`)
  },

  tiktokCampaignResync(params: Record<string, string | number>) {
    const query = new URLSearchParams(
      Object.entries(params).map(([k, v]) => [k, String(v)])
    )
    return request<{ ok: boolean; sync_status?: string; message?: string }>(`/tiktok/campaigns/resync?${query}`, {
      method: 'POST',
    })
  },

  async tiktokCampaignExport(params: Record<string, string | number>) {
    const query = new URLSearchParams(
      Object.entries(params).map(([k, v]) => [k, String(v)])
    )
    const headers: Record<string, string> = { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }
    const token = getToken()
    if (token) headers.Authorization = `Bearer ${token}`
    const storeId = getStoreId()
    if (storeId) headers['X-Store-Id'] = storeId
    const response = await fetch(`${API_URL}/tiktok/campaigns/export?${query}`, { headers })
    if (!response.ok) {
      throw new Error('export failed')
    }
    return response.blob()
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

  products(params: { from: string; to: string; sold_days?: number }) {
    const query = new URLSearchParams(
      Object.entries(params).filter((entry) => entry[1] != null).map(([key, value]) => [key, String(value)])
    )
    return request<ProductListResponse>(`/products?${query}`)
  },

  productReport(id: number, params: { from: string; to: string }) {
    const query = new URLSearchParams({ from: params.from, to: params.to })
    return request<{ data: ProductReport }>(`/products/${id}?${query}`)
  },

  updateProductInsightRules(rules: ProductInsightRules) {
    return request<{ rules: ProductInsightRules }>('/product-insight-rules', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(rules),
    })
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

  adminSubscribers(params: {
    q?: string
    status?: string
    platform?: string
    account?: string
    sort?: string
    page?: number
    per_page?: number
  } = {}) {
    const query = new URLSearchParams()
    if (params.q) query.set('q', params.q)
    if (params.status) query.set('status', params.status)
    if (params.platform) query.set('platform', params.platform)
    if (params.account) query.set('account', params.account)
    if (params.sort) query.set('sort', params.sort)
    query.set('page', String(params.page ?? 1))
    query.set('per_page', String(params.per_page ?? 10))
    return request<{
      stats: SubscriberStats
      data: AdminSubscriber[]
      current_page: number
      last_page: number
      total: number
      per_page: number
    }>(`/admin/subscribers?${query}`)
  },

  adminSubscriber(id: number) {
    return request<{ data: AdminSubscriberDetail }>(`/admin/subscribers/${id}`)
  },

  createAdminSubscriber(payload: SubscriberInput) {
    return request<{ data: AdminSubscriberDetail }>('/admin/subscribers', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  updateAdminSubscriber(id: number, payload: SubscriberInput) {
    return request<{ data: AdminSubscriberDetail }>(`/admin/subscribers/${id}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  suspendAdminSubscriber(id: number) {
    return request<{ data: AdminSubscriberDetail }>(`/admin/subscribers/${id}/suspend`, { method: 'POST' })
  },

  extendAdminSubscriber(id: number, days: number) {
    return request<{ data: AdminSubscriberDetail }>(`/admin/subscribers/${id}/extend`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ days }),
    })
  },

  setAdminSubscriberPrice(id: number, price: number) {
    return request<{ data: AdminSubscriberDetail }>(`/admin/subscribers/${id}/price`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ price }),
    })
  },

  saveAdminSubscriberNote(id: number, note: string) {
    return request<{ data: AdminSubscriberDetail }>(`/admin/subscribers/${id}/note`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ note }),
    })
  },

  inviteAdminSubscriber(id: number) {
    return request<{ ok: boolean }>(`/admin/subscribers/${id}/invite`, { method: 'POST' })
  },

  noteAdminSubscriberLink(id: number, payload: { kind: 'store' | 'ad'; name: string }) {
    return request<{ ok: boolean }>(`/admin/subscribers/${id}/link-note`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  adminPlans() {
    return request<{ data: AdminPlan[] }>('/admin/plans')
  },

  createAdminPlan(payload: PlanInput) {
    return request<{ data: AdminPlan }>('/admin/plans', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  updateAdminPlan(id: number, payload: PlanInput) {
    return request<{ data: AdminPlan }>(`/admin/plans/${id}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  adminPayments() {
    return request<{
      stats: { total_amount: number; count: number; ending_soon: number }
      subscriptions: AdminSubscriber[]
      payments: AdminPayment[]
    }>('/admin/payments')
  },

  createAdminPayment(payload: {
    user_id: number
    amount: number
    paid_on: string
    method: 'bank' | 'card' | 'other'
    reference?: string | null
  }) {
    return request<{ data: AdminPayment }>('/admin/payments', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
  },

  adminAudit(userId?: number) {
    const query = userId ? `?user_id=${userId}` : ''
    return request<{ data: AdminAuditEntry[] }>(`/admin/audit${query}`)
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
