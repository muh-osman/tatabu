import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { ArrowLeft, CalendarDays, Check, CircleHelp, Clock3, Copy, ExternalLink, Layers, Link2, Phone, SaudiRiyal, Search, ShoppingBag, ShoppingCart, User, X } from 'lucide-react'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom'
import { analyticsPrefix, api, getSelectedStoreId, type JourneyPurchase, type JourneySession, type Order } from '@/lib/api'
import { Input, Label, Select } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { getJourneyCopy, type JourneyCopy } from '@/lib/i18n/dashboardCopy'
import { usePublicLang, type PublicLang } from '@/lib/publicLang'
import { Card, CardContent } from '@/components/ui/card'
import { SourceLogo } from '@/components/admin/SourceLogo'
import { type VisitKind } from '@/lib/trafficSource'
import {
  cn,
  formatGapLength,
  formatJourneyLength,
  formatMoneyAmount,
  formatDateYmd,
  formatNumber,
  formatVisitAgo,
  formatVisitClock,
  formatVisitSpan,
} from '@/lib/utils'

const PAGE_SIZE = 10

function periodPresets(t: JourneyCopy) {
  return [
    { value: '7days', label: t.preset7 },
    { value: '30days', label: t.preset30 },
    { value: 'month', label: t.presetMonth },
    { value: 'last_month', label: t.presetLastMonth },
    { value: 'all', label: t.presetAll },
    { value: 'custom', label: t.presetCustom },
  ]
}

function getRange(preset: string, from: string, to: string) {
  const now = new Date()
  if (preset === '7days') {
    return { from: format(subDays(now, 7), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  }
  if (preset === '30days') {
    return { from: format(subDays(now, 30), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  }
  if (preset === 'month') {
    return { from: format(startOfMonth(now), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  }
  if (preset === 'last_month') {
    const last = subMonths(now, 1)
    return { from: format(startOfMonth(last), 'yyyy-MM-dd'), to: format(endOfMonth(last), 'yyyy-MM-dd') }
  }
  if (preset === 'all') return {}
  return { from, to }
}

function showingOrdersLabel(count: number, t: JourneyCopy) {
  const text = formatNumber(count)
  if (count === 1) return t.showingOne
  if (count === 2) return t.showingTwo
  if (count === 0 || (count >= 3 && count <= 10)) return t.showingFew.replace('{count}', text)
  return t.showingMany.replace('{count}', text)
}

export function CustomerJourneyPage() {
  const { lang } = usePublicLang()
  const t = getJourneyCopy(lang)
  const [page, setPage] = useState(1)
  const [preset, setPreset] = useState('all')
  const [from, setFrom] = useState(() => format(subDays(new Date(), 30), 'yyyy-MM-dd'))
  const [to, setTo] = useState(() => format(new Date(), 'yyyy-MM-dd'))
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const searchRef = useRef('')

  const storeId = getSelectedStoreId()
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])
  const rangeInvalid = preset === 'custom' && Boolean(range.from && range.to && range.from > range.to)

  useEffect(() => {
    setPage(1)
  }, [storeId])

  useEffect(() => {
    const id = window.setTimeout(() => {
      const next = searchInput.trim()
      if (searchRef.current === next) return
      searchRef.current = next
      setSearch(next)
      setPage(1)
    }, 300)
    return () => window.clearTimeout(id)
  }, [searchInput])

  const ordersQuery = useQuery({
    queryKey: ['orders', storeId, page, search, range.from ?? '', range.to ?? ''],
    queryFn: () =>
      api.orders({
        page,
        perPage: PAGE_SIZE,
        q: search || undefined,
        from: range.from,
        to: range.to,
      }),
    enabled: !rangeInvalid,
  })

  const orders = ordersQuery.data?.data ?? []
  const total = ordersQuery.data?.total ?? 0
  const filtered = Boolean(search) || preset !== 'all'

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{t.title}</h1>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
          {t.listSubtitle}
        </p>
      </div>

      <section className="space-y-4">
        <div className="rounded-2xl border bg-white p-2 shadow-sm">
          <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
            <div className="relative min-w-0 flex-1">
              <Search className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
              <Input
                value={searchInput}
                onChange={(event) => setSearchInput(event.target.value)}
                placeholder={t.searchPlaceholder}
                aria-label={t.searchPlaceholder}
                className="border-0 bg-transparent ps-9 shadow-none focus-visible:ring-0"
              />
            </div>
            <div className="hidden h-6 w-px bg-[var(--color-border)] sm:block" />
            <div className="relative sm:w-56">
              <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
              <Select
                className="border-0 bg-transparent ps-9 shadow-none focus-visible:ring-0"
                value={preset}
                onChange={(event) => {
                  setPreset(event.target.value)
                  setPage(1)
                }}
              >
                {periodPresets(t).map((item) => (
                  <option key={item.value} value={item.value}>{item.label}</option>
                ))}
              </Select>
            </div>
          </div>
          {preset === 'custom' && (
            <div className="mt-2 grid grid-cols-1 gap-2 border-t border-[var(--color-border)] pt-2 sm:grid-cols-2">
              <div className="space-y-1">
                <Label htmlFor="journey-from">{t.from}</Label>
                <Input
                  id="journey-from"
                  type="date"
                  value={from}
                  onChange={(event) => {
                    setFrom(event.target.value)
                    setPage(1)
                  }}
                />
              </div>
              <div className="space-y-1">
                <Label htmlFor="journey-to">{t.to}</Label>
                <Input
                  id="journey-to"
                  type="date"
                  value={to}
                  onChange={(event) => {
                    setTo(event.target.value)
                    setPage(1)
                  }}
                />
              </div>
            </div>
          )}
        </div>

        {!rangeInvalid && (
          <h2 className="text-base font-semibold">
            {ordersQuery.data ? showingOrdersLabel(total, t) : t.loading}
          </h2>
        )}

        {rangeInvalid ? (
          <Card>
            <CardContent className="pt-6 text-sm text-red-600">{t.invalidRange}</CardContent>
          </Card>
        ) : ordersQuery.isLoading ? (
          <p>{t.loading}</p>
        ) : ordersQuery.isError ? (
          <Card>
            <CardContent className="pt-6 text-sm text-red-600">
              {ordersQuery.error instanceof Error ? ordersQuery.error.message : t.loadFailed}
            </CardContent>
          </Card>
        ) : orders.length === 0 ? (
          <Card>
            <CardContent className="pt-6 text-sm text-[var(--color-muted-foreground)]">
              {filtered ? t.emptyFiltered : t.emptyOrders}
            </CardContent>
          </Card>
        ) : (
          <>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
              {orders.map((order) => (
                <OrderCard key={order.id} order={order} t={t} lang={lang} />
              ))}
            </div>

            <div className="flex flex-wrap items-center justify-center gap-2">
              <Button variant="outline" className="flex-1 sm:flex-none" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                {t.previous}
              </Button>
              <span className="text-sm">
                {t.page} {formatNumber(ordersQuery.data?.current_page ?? 1)} {t.of} {formatNumber(ordersQuery.data?.last_page ?? 1)}
              </span>
              <Button
                variant="outline"
                className="flex-1 sm:flex-none"
                disabled={(ordersQuery.data?.current_page ?? 1) >= (ordersQuery.data?.last_page ?? 1)}
                onClick={() => setPage((p) => p + 1)}
              >
                {t.next}
              </Button>
            </div>
          </>
        )}
      </section>
    </div>
  )
}

export function CustomerJourneyIdentityPage() {
  const { lang } = usePublicLang()
  const t = getJourneyCopy(lang)
  const { identityId } = useParams()
  const navigate = useNavigate()
  const id = Number(identityId)

  const listPath = `${analyticsPrefix()}/orders`
  const storeId = getSelectedStoreId()
  const journeyQuery = useQuery({
    queryKey: ['journey-identity', storeId, id],
    queryFn: () => api.identityJourney(id),
    enabled: Number.isFinite(id) && id > 0,
  })

  if (!Number.isFinite(id) || id <= 0) {
    return <Navigate to={listPath} replace />
  }

  return (
    <JourneyDetail
      t={t}
      lang={lang}
      isLoading={journeyQuery.isLoading}
      isError={journeyQuery.isError}
      error={journeyQuery.error}
      order={journeyQuery.data?.order}
      purchases={journeyQuery.data?.orders ?? []}
      sessions={journeyQuery.data?.sessions ?? []}
      storeLogo={journeyQuery.data?.store_logo_url}
      onBack={() => navigate(listPath)}
    />
  )
}

export function CustomerJourneyDetailPage() {
  const { lang } = usePublicLang()
  const t = getJourneyCopy(lang)
  const { orderId } = useParams()
  const navigate = useNavigate()
  const id = Number(orderId)

  const listPath = `${analyticsPrefix()}/orders`
  const storeId = getSelectedStoreId()
  const journeyQuery = useQuery({
    queryKey: ['journey', storeId, id],
    queryFn: () => api.orderJourney(id),
    enabled: Number.isFinite(id) && id > 0,
  })

  if (!Number.isFinite(id) || id <= 0) {
    return <Navigate to={listPath} replace />
  }

  return (
    <JourneyDetail
      t={t}
      lang={lang}
      isLoading={journeyQuery.isLoading}
      isError={journeyQuery.isError}
      error={journeyQuery.error}
      order={journeyQuery.data?.order}
      purchases={journeyQuery.data?.orders ?? []}
      sessions={journeyQuery.data?.sessions ?? []}
      storeLogo={journeyQuery.data?.store_logo_url}
      onBack={() => navigate(listPath)}
    />
  )
}

function OrderCard({ order, t, lang }: { order: Order; t: JourneyCopy; lang: PublicLang }) {
  return (
    <article className="flex min-w-0 flex-col rounded-2xl border bg-white p-4 shadow-sm sm:p-5">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0 space-y-2">
          <p className="text-base font-bold break-words sm:text-lg">{order.customer_name || t.unknownCustomer}</p>
          {order.phone ? (
            <span dir="ltr" className="inline-flex max-w-full items-center gap-1 text-sm font-semibold text-green-600">
              <Phone className="size-3.5 shrink-0" />
              {order.phone}
            </span>
          ) : (
            <span className="text-xs text-[var(--color-muted-foreground)]">{t.noPhone}</span>
          )}
        </div>
        <div className="flex shrink-0 flex-col items-end gap-2">
          <span dir="ltr" className="inline-flex items-center gap-1 rounded-full bg-[var(--color-primary)] px-3 py-1 text-sm font-bold whitespace-nowrap text-white">
            <SaudiRiyal className="size-4 shrink-0" aria-hidden="true" />
            {formatMoneyAmount(order.total)}
          </span>
          <p className="inline-flex items-center gap-1 text-xs text-[var(--color-muted-foreground)]">
            <CalendarDays className="size-3.5 shrink-0" />
            {t.lastPurchase} {formatDateYmd(order.ordered_at)}
          </p>
        </div>
      </div>

      <div className="mt-4 space-y-2.5">
        <SourceRow
          label={t.firstVisitSource}
          name={order.first_source_name}
          visitType={order.first_visit_type}
          trackingLinkName={order.first_tracking_link_name}
          unknownLabel={t.unknownSource}
          t={t}
        />
        <SourceRow
          label={t.lastVisitSource}
          name={order.last_source_name}
          visitType={order.last_visit_type}
          trackingLinkName={order.last_tracking_link_name}
          unknownLabel={t.unknownSource}
          t={t}
        />
      </div>

      <div className="mt-auto pt-4">
        <div className="rounded-xl bg-[var(--color-muted)] p-3">
          <div className="grid grid-cols-2 gap-3">
            <CardMetric icon={ShoppingBag} label={t.ordersCount} value={formatNumber(order.orders_count ?? 1)} />
            <CardMetric icon={Layers} label={t.sessionsCount} value={formatNumber(order.sessions_count)} />
          </div>
          <div className="mt-3 flex items-center justify-between gap-3 border-t border-black/5 pt-3">
            <span className="inline-flex min-w-0 items-center gap-1.5 text-xs text-[var(--color-muted-foreground)]">
              <Clock3 className="size-3.5 shrink-0" />
              <span>{t.journeyDate}</span>
            </span>
            <span className="shrink-0 text-sm font-bold">{formatJourneyLength(order.journey_duration_seconds, lang)}</span>
          </div>
        </div>

        <Button className="mt-3 w-full" asChild>
          <Link to={`${analyticsPrefix()}/orders/${order.id}`}>
            {t.viewFullJourney}
            <Link2 className="size-4" />
          </Link>
        </Button>
      </div>
    </article>
  )
}

function isTrackingLinkSource(name?: string | null, method?: string | null) {
  return method === 'tracking_link' || name?.trim() === 'رابط تتبع' || name?.trim() === 'Tracking link'
}

function SourceRow({
  label,
  name,
  visitType,
  trackingLinkName,
  unknownLabel,
  t,
}: {
  label: string
  name?: string | null
  visitType?: string | null
  trackingLinkName?: string | null
  unknownLabel: string
  t: JourneyCopy
}) {
  const source = name?.trim() || ''
  const showAd = visitType === 'ad'
  const linkName = isTrackingLinkSource(source) ? trackingLinkName?.trim() || '' : ''
  return (
    <div className="space-y-1">
      <div className="flex items-center justify-between gap-3">
        <p className="text-xs text-[var(--color-muted-foreground)]">{label}</p>
        {source === '' ? (
          <span className="inline-flex items-center gap-1.5 text-sm font-semibold">
            <span className="flex size-5 items-center justify-center rounded-full bg-slate-200 text-slate-500">
              <CircleHelp className="size-3.5" />
            </span>
            {unknownLabel}
          </span>
        ) : (
          <span className="inline-flex items-center gap-1.5 text-sm font-semibold">
            {showAd ? <VisitTypeBadge kind="ad" t={t} /> : null}
            <SourceLogo name={source} />
            {source}
          </span>
        )}
      </div>
      {linkName ? (
        <p className="text-end text-xs font-medium text-[var(--color-primary)]">{linkName}</p>
      ) : null}
    </div>
  )
}

function visitKind(value?: string | null): VisitKind {
  return value === 'ad' || value === 'organic' ? value : 'unspecified'
}

function CardMetric({
  icon: Icon,
  label,
  value,
}: {
  icon: typeof Layers
  label: string
  value: string
}) {
  return (
    <div className="min-w-0">
      <p className="flex items-center gap-1.5 text-xs text-[var(--color-muted-foreground)]">
        <Icon className="size-3.5 shrink-0" />
        <span className="truncate">{label}</span>
      </p>
      <p className="mt-1 text-lg font-bold leading-none">{value}</p>
    </div>
  )
}

function JourneyDetail({
  t,
  lang,
  isLoading,
  isError,
  error,
  order,
  purchases,
  sessions,
  storeLogo,
  onBack,
}: {
  t: JourneyCopy
  lang: PublicLang
  isLoading: boolean
  isError: boolean
  error: unknown
  order?: Order
  purchases: JourneyPurchase[]
  sessions: JourneySession[]
  storeLogo?: string | null
  onBack: () => void
}) {
  const [linkSession, setLinkSession] = useState<JourneySession | null>(null)
  const closeLink = useCallback(() => setLinkSession(null), [])

  return (
    <div className="min-w-0 space-y-5">
      <header className="flex items-start justify-between gap-3">
        <div className="flex min-w-0 items-start gap-3">
          <ShoppingCart className="mt-1 size-6 shrink-0 text-[var(--color-primary)]" aria-hidden="true" />
          <div className="min-w-0">
            <h1 className="text-xl font-bold sm:text-2xl">{t.title}</h1>
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{t.detailSubtitle}</p>
          </div>
        </div>
        <Button variant="outline" className="shrink-0 rounded-full bg-white px-4 shadow-sm" onClick={onBack}>
          <ArrowLeft className="size-4 rtl:hidden" />
          {t.back}
          <ArrowLeft className="size-4 ltr:hidden" />
        </Button>
      </header>

      <JourneySummary t={t} lang={lang} order={order} />

      {isLoading ? (
        <p>{t.loadingSessions}</p>
      ) : isError ? (
        <Card>
          <CardContent className="pt-6 text-sm text-red-600">
            {error instanceof Error ? error.message : t.loadFailed}
          </CardContent>
        </Card>
      ) : sessions.length === 0 ? (
        <Card>
          <CardContent className="pt-6 text-sm text-[var(--color-muted-foreground)]">{t.noSessions}</CardContent>
        </Card>
      ) : (
        <VisitsTimeline t={t} lang={lang} sessions={sessions} purchases={purchases} storeLogo={storeLogo} onOpenLink={setLinkSession} />
      )}

      {linkSession ? (
        <VisitLinkDialog url={linkSession.entry_url || ''} t={t} onClose={closeLink} />
      ) : null}
    </div>
  )
}

const AR_VISIT_ORDINALS = [
  'الأولى',
  'الثانية',
  'الثالثة',
  'الرابعة',
  'الخامسة',
  'السادسة',
  'السابعة',
  'الثامنة',
  'التاسعة',
  'العاشرة',
  'الحادية عشرة',
  'الثانية عشرة',
  'الثالثة عشرة',
  'الرابعة عشرة',
  'الخامسة عشرة',
  'السادسة عشرة',
  'السابعة عشرة',
  'الثامنة عشرة',
  'التاسعة عشرة',
  'العشرون',
]

const EN_VISIT_ORDINALS = [
  'First',
  'Second',
  'Third',
  'Fourth',
  'Fifth',
  'Sixth',
  'Seventh',
  'Eighth',
  'Ninth',
  'Tenth',
  'Eleventh',
  'Twelfth',
  'Thirteenth',
  'Fourteenth',
  'Fifteenth',
  'Sixteenth',
  'Seventeenth',
  'Eighteenth',
  'Nineteenth',
  'Twentieth',
]

function visitTitle(number: number, lang: PublicLang) {
  if (lang === 'en') {
    const word = EN_VISIT_ORDINALS[number - 1]
    return word ? `${word} visit` : `Visit ${formatNumber(number)}`
  }
  const word = AR_VISIT_ORDINALS[number - 1]
  return word ? `الزيارة ${word}` : `الزيارة ${formatNumber(number)}`
}

function formatOrderAmount(value?: number | string | null) {
  if (value == null || value === '') return '—'
  const amount = Number(value)
  if (!Number.isFinite(amount)) return '—'
  return new Intl.NumberFormat('ar-SA-u-nu-latn', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

function gapSeconds(previous: JourneySession, next: JourneySession) {
  const start = new Date(previous.started_at).getTime()
  const byDuration = start + Math.max(0, previous.duration_seconds || 0) * 1000
  const endedAt = previous.ended_at ? new Date(previous.ended_at).getTime() : Number.NaN
  const end = Number.isFinite(endedAt) ? Math.max(endedAt, Number.isFinite(byDuration) ? byDuration : endedAt) : byDuration
  const nextStart = new Date(next.started_at).getTime()
  if (!Number.isFinite(end) || !Number.isFinite(nextStart)) return null
  return Math.max(0, Math.round((nextStart - end) / 1000))
}

function httpUrl(url?: string | null) {
  if (!url) return null
  try {
    const parsed = new URL(url)
    if (parsed.protocol === 'http:' || parsed.protocol === 'https:') return parsed.toString()
  } catch {
    return null
  }
  return null
}

function JourneySummary({ t, lang, order }: { t: JourneyCopy; lang: PublicLang; order?: Order }) {
  const amount = formatOrderAmount(order?.total)
  const metrics: Array<{
    icon: typeof User
    label: string
    value: string
    suffix?: string
    ltr?: boolean
  }> = [
    { icon: User, label: t.customerName, value: order?.customer_name || '—' },
    { icon: ShoppingBag, label: t.ordersCount, value: formatNumber(order?.orders_count ?? 1) },
    { icon: ShoppingBag, label: t.orderValue, value: amount, suffix: amount === '—' ? undefined : lang === 'en' ? 'SAR' : 'ريال', ltr: true },
    { icon: Layers, label: t.sessionsCount, value: formatNumber(order?.sessions_count) },
    { icon: Clock3, label: t.journeyDate, value: formatJourneyLength(order?.journey_duration_seconds, lang) },
  ]

  return (
    <section className="overflow-hidden rounded-2xl border bg-white shadow-sm">
      <div className="grid grid-cols-2 lg:grid-cols-5">
        {metrics.map((metric, index) => {
          const Icon = metric.icon
          return (
            <div
              key={metric.label}
              className={cn(
                'flex items-center gap-3 px-4 py-4',
                index % 2 === 1 && 'border-s',
                index >= 2 && 'border-t lg:border-t-0',
                index > 0 && 'lg:border-s',
              )}
            >
              <Icon className="size-5 shrink-0 text-[var(--color-primary)]" aria-hidden="true" />
              <div className="min-w-0">
                <p className="text-xs text-[var(--color-muted-foreground)]">{metric.label}</p>
                <p className="mt-1 text-sm font-bold break-words sm:text-base">
                  {metric.suffix ? (
                    <span className="inline-flex items-baseline gap-1">
                      <span dir="ltr">{metric.value}</span>
                      <span>{metric.suffix}</span>
                    </span>
                  ) : (
                    <span dir={metric.ltr ? 'ltr' : undefined}>{metric.value}</span>
                  )}
                </p>
              </div>
            </div>
          )
        })}
      </div>
    </section>
  )
}

type TimelineItem =
  | { kind: 'visit'; at: string; session: JourneySession }
  | { kind: 'purchase'; at: string; purchase: JourneyPurchase }

function timelineItems(sessions: JourneySession[], purchases: JourneyPurchase[]): TimelineItem[] {
  const items: TimelineItem[] = [
    ...sessions.map((session) => ({ kind: 'visit' as const, at: session.started_at, session })),
    ...purchases
      .filter((purchase) => purchase.ordered_at)
      .map((purchase) => ({ kind: 'purchase' as const, at: purchase.ordered_at as string, purchase })),
  ]
  return items.sort((left, right) => new Date(left.at).getTime() - new Date(right.at).getTime())
}

function VisitsTimeline({
  t,
  lang,
  sessions,
  purchases,
  storeLogo,
  onOpenLink,
}: {
  t: JourneyCopy
  lang: PublicLang
  sessions: JourneySession[]
  purchases: JourneyPurchase[]
  storeLogo?: string | null
  onOpenLink: (session: JourneySession) => void
}) {
  const items = timelineItems(sessions, purchases)
  return (
    <div>
      {items.map((item, index) => {
        const previousVisit = [...items.slice(0, index)].reverse().find((entry) => entry.kind === 'visit')
        const gap = item.kind === 'visit' && previousVisit?.kind === 'visit'
          ? gapSeconds(previousVisit.session, item.session)
          : null
        const number = item.kind === 'visit' ? (item.session.session_number ?? sessions.indexOf(item.session) + 1) : 0
        return (
          <div key={item.kind === 'visit' ? `visit-${item.session.id}` : `purchase-${item.purchase.id}`}>
            {index > 0 ? (
              <div className="flex gap-3">
                <div className="flex w-9 shrink-0 justify-center">
                  <div className="w-0.5 self-stretch bg-sky-200" />
                </div>
                <div className="flex min-h-10 flex-1 items-center justify-center py-2">
                  {gap != null ? (
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-sky-100 bg-sky-50 px-3 py-1 text-xs font-medium text-sky-800">
                      <Clock3 className="size-3.5" />
                      {t.returnedAfter.replace('{duration}', formatGapLength(gap, lang))}
                    </span>
                  ) : null}
                </div>
              </div>
            ) : null}
            <div className="flex gap-3">
              <div className="flex w-9 shrink-0 flex-col items-center">
                <div className={cn('w-0.5 flex-1', index > 0 ? 'bg-sky-200' : 'bg-transparent')} />
                <div
                  className={cn(
                    'relative z-10 flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white',
                    item.kind === 'purchase' || (item.kind === 'visit' && item.session.is_purchase_session) ? 'bg-green-600' : 'bg-[var(--color-primary)]',
                  )}
                >
                  {item.kind === 'purchase' ? <Check className="size-4" /> : formatNumber(number)}
                </div>
                <div className={cn('w-0.5 flex-1', index < items.length - 1 ? 'bg-sky-200' : 'bg-transparent')} />
              </div>
              {item.kind === 'purchase' ? (
                <PurchaseCard purchase={item.purchase} t={t} />
              ) : (
                <VisitCard session={item.session} number={number} t={t} lang={lang} storeLogo={storeLogo} onOpenLink={onOpenLink} />
              )}
            </div>
          </div>
        )
      })}
    </div>
  )
}

function PurchaseCard({ purchase, t }: { purchase: JourneyPurchase; t: JourneyCopy }) {
  const label = purchase.display_order_id || String(purchase.id)
  return (
    <article className="min-w-0 flex-1 rounded-2xl border border-green-200 bg-green-50 px-4 py-4 shadow-sm sm:px-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-sm font-semibold text-green-800">{t.purchased}</p>
          <p className="mt-1 text-base font-bold">#{label}</p>
        </div>
        <div className="text-end">
          <p className="inline-flex items-center gap-1 text-sm font-bold">
            <SaudiRiyal className="size-4" />
            {formatMoneyAmount(purchase.total)}
          </p>
          <p className="mt-1 text-xs text-[var(--color-muted-foreground)]">{formatDateYmd(purchase.ordered_at)}</p>
        </div>
      </div>
    </article>
  )
}

function isHomeEntry(url?: string | null) {
  if (!url) return false
  try {
    const path = new URL(url).pathname.replace(/\/+$/, '') || '/'
    return path === '/' || path === '/ar' || path === '/en'
  } catch {
    return false
  }
}

function isProductEntry(url?: string | null) {
  if (!url) return false
  try {
    const path = new URL(url).pathname
    return /\/products\//.test(path) || /\/p\d+(?:\/|$)/.test(path)
  } catch {
    return false
  }
}

function visitPageName(session: JourneySession, homepage: string) {
  const title = session.page_title?.trim()
  if (title) return title
  if (isHomeEntry(session.entry_url)) return homepage
  return null
}

function visitWhen(value: string | null | undefined, lang: PublicLang) {
  const ago = formatVisitAgo(value, lang)
  const clock = formatVisitClock(value, lang)
  if (ago === '—' || clock === '—') return ago === '—' ? clock : ago
  return `${ago} · ${clock}`
}

function VisitThumb({ src, alt, emptyLabel, contain }: { src: string | null; alt: string; emptyLabel: string; contain?: boolean }) {
  const [failed, setFailed] = useState(false)
  if (!src || failed) {
    return (
      <div
        className={cn(
          'grid shrink-0 place-items-center rounded-xl border border-slate-200 bg-slate-50 px-1 text-center text-[10px] leading-tight text-slate-400',
          'size-16',
        )}
      >
        {emptyLabel}
      </div>
    )
  }

  if (contain) {
    return (
      <span className="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
        <img
          src={src}
          alt={alt}
          referrerPolicy="no-referrer"
          className="size-16 object-contain scale-[2.5]"
          onError={() => setFailed(true)}
        />
      </span>
    )
  }

  return (
    <img
      src={src}
      alt={alt}
      referrerPolicy="no-referrer"
      className="size-16 shrink-0 rounded-xl border border-slate-200 bg-slate-50 object-cover"
      onError={() => setFailed(true)}
    />
  )
}

function VisitCard({
  session,
  number,
  t,
  lang,
  storeLogo,
  onOpenLink,
}: {
  session: JourneySession
  number: number
  t: JourneyCopy
  lang: PublicLang
  storeLogo?: string | null
  onOpenLink: (session: JourneySession) => void
}) {
  const title = visitTitle(number, lang)
  const pageName = visitPageName(session, t.homepage)
  const home = isHomeEntry(session.entry_url)
  const product = Boolean(session.is_product) || isProductEntry(session.entry_url)
  const image = home ? httpUrl(storeLogo) : httpUrl(session.product_image_url)
  const showThumb = home || product || Boolean(image)
  const source = session.source_name?.trim() || ''
  const kind = visitKind(session.visit_type)
  const trackingLinkName = isTrackingLinkSource(source, session.source_method) ? session.tracking_link_name?.trim() || '' : ''

  return (
    <article
      className={cn(
        'min-w-0 flex-1 rounded-2xl border bg-white px-4 py-4 shadow-sm sm:px-5',
        session.is_purchase_session && 'border-green-200 bg-green-50',
      )}
    >
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="min-w-0 flex-1">
          <h3 className="text-base font-bold">{title}</h3>
          <div className="mt-3 flex items-start gap-3">
            {showThumb ? <VisitThumb src={image} alt={pageName || title} emptyLabel={t.noImage} contain={home} /> : null}
            <div className="min-w-0">
              {pageName ? (
                <p className="line-clamp-2 text-sm font-bold leading-6 sm:text-base" title={pageName}>
                  {pageName}
                </p>
              ) : null}
              <div className={cn('flex flex-wrap items-center gap-x-3 gap-y-1.5', pageName && 'mt-2')}>
                {kind === 'ad' ? (
                  <span className="inline-flex items-center gap-1.5">
                    <span className="text-xs text-[var(--color-muted-foreground)]">{t.visitType}:</span>
                    <VisitTypeBadge kind="ad" t={t} />
                  </span>
                ) : null}
                <span className="inline-flex items-center gap-1.5 text-sm">
                  <span className="text-xs text-[var(--color-muted-foreground)]">{t.source}:</span>
                  {source === '' ? (
                    <>
                      <span className="flex size-5 items-center justify-center rounded-full bg-slate-200 text-xs font-bold text-slate-500">?</span>
                      <span className="font-semibold">{t.unknownSource}</span>
                    </>
                  ) : (
                    <>
                      <SourceLogo name={source} />
                      <span className="font-semibold">{source}</span>
                    </>
                  )}
                </span>
                {session.is_purchase_session ? (
                  <span className="inline-flex items-center gap-1 rounded-full bg-green-600 px-2.5 py-1 text-xs font-semibold text-white">
                    {t.purchased}
                    <Check className="size-3.5" />
                  </span>
                ) : null}
              </div>
              {trackingLinkName ? (
                <p className="mt-1 text-xs font-medium text-[var(--color-primary)]">{trackingLinkName}</p>
              ) : null}
            </div>
          </div>
        </div>

        <div className="flex w-full shrink-0 flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-center sm:w-auto sm:min-w-52">
          <p className="inline-flex items-center gap-1.5 text-sm font-medium whitespace-nowrap">
            <CalendarDays className="size-4 shrink-0 text-[var(--color-muted-foreground)]" />
            {visitWhen(session.started_at, lang)}
          </p>
          <p className="inline-flex items-center gap-1 text-xs text-[var(--color-muted-foreground)]">
            <Clock3 className="size-3.5" />
            {t.visitDuration}
          </p>
          <p className="text-sm font-bold sm:text-base">{formatVisitSpan(session.duration_seconds, lang)}</p>
          <button
            type="button"
            className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-blue-200 bg-white px-3 py-1.5 text-sm font-semibold text-[var(--color-primary)] transition-colors hover:bg-blue-50"
            onClick={() => onOpenLink(session)}
            aria-label={`${title} — ${t.visitLink}`}
          >
            {t.visitLink}
            <Link2 className="size-4" />
          </button>
        </div>
      </div>
    </article>
  )
}

function VisitTypeBadge({ kind, t }: { kind: VisitKind; t: JourneyCopy }) {
  const label = kind === 'ad' ? t.visitTypeAd : kind === 'organic' ? t.visitTypeOrganic : t.visitTypeUnknown
  return (
    <span
      className={cn(
        'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold',
        kind === 'ad' ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-600',
      )}
    >
      {label}
    </span>
  )
}

function VisitLinkDialog({ url, t, onClose }: { url: string; t: JourneyCopy; onClose: () => void }) {
  const [copied, setCopied] = useState(false)
  const closeRef = useRef<HTMLButtonElement>(null)
  const openHref = httpUrl(url)

  useEffect(() => {
    closeRef.current?.focus()
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    function onKey(event: KeyboardEvent) {
      if (event.key === 'Escape') onClose()
    }

    window.addEventListener('keydown', onKey)
    return () => {
      document.body.style.overflow = previousOverflow
      window.removeEventListener('keydown', onKey)
    }
  }, [onClose])

  async function copyLink() {
    if (!url) return
    let ok = false
    try {
      await navigator.clipboard.writeText(url)
      ok = true
    } catch {
      try {
        const input = document.createElement('textarea')
        input.value = url
        input.setAttribute('readonly', '')
        input.style.position = 'fixed'
        input.style.opacity = '0'
        document.body.appendChild(input)
        input.select()
        ok = document.execCommand('copy')
        input.remove()
      } catch {
        ok = false
      }
    }
    if (!ok) return
    setCopied(true)
    window.setTimeout(() => setCopied(false), 1500)
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/45 p-4" onClick={onClose}>
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="visit-link-title"
        className="w-full max-w-lg rounded-2xl bg-white p-5 shadow-2xl sm:p-6"
        onClick={(event) => event.stopPropagation()}
      >
        <div className="mb-5 flex items-center justify-between gap-3">
          <h2 id="visit-link-title" className="inline-flex items-center gap-2 text-lg font-bold">
            {t.visitLink}
            <Link2 className="size-5 text-[var(--color-primary)]" />
          </h2>
          <button
            ref={closeRef}
            type="button"
            className="cursor-pointer rounded-lg p-1 text-[var(--color-muted-foreground)] hover:bg-[var(--color-muted)]"
            onClick={onClose}
            aria-label={t.close}
          >
            <X className="size-5" />
          </button>
        </div>
        <p className="mb-3 text-sm text-[var(--color-muted-foreground)]">{t.visitLinkHint}</p>
        {url ? (
          <div className="mb-4 flex items-start gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-3">
            <p dir="ltr" title={url} className="line-clamp-3 min-w-0 flex-1 text-left text-sm break-all text-slate-700">
              {url}
            </p>
            {openHref ? (
              <a href={openHref} target="_blank" rel="noreferrer" className="shrink-0 text-[var(--color-primary)]" aria-label={t.openLink}>
                <ExternalLink className="size-4" />
              </a>
            ) : null}
          </div>
        ) : (
          <p className="mb-4 text-sm text-[var(--color-muted-foreground)]">{t.noVisitLink}</p>
        )}
        <Button className="h-11 w-full rounded-xl text-base" onClick={copyLink} disabled={!url}>
          {copied ? t.copied : t.copyLink}
          {copied ? <Check className="size-4" /> : <Copy className="size-4" />}
        </Button>
      </div>
    </div>
  )
}
