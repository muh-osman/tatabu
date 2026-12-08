import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { ArrowLeft, ArrowRight, CalendarDays, Copy, Eye, Link2, Search, ShoppingCart } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { api, type TikTokCampaignRow } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Badge, Input, Label, Select } from '@/components/ui/input'
import {
  cn,
  displayUrl,
  formatCurrency,
  formatDateYmd,
  formatNumber,
  formatPercent,
  formatRelativeDays,
  urlCellClass,
} from '@/lib/utils'
import { getTikTokCopy, type TikTokCopy } from '@/lib/i18n/tiktokCopy'
import { usePublicLang, type PublicLang } from '@/lib/publicLang'

function getPresets(t: TikTokCopy) {
  return [
    { value: 'today', label: t.presetToday },
    { value: 'yesterday', label: t.presetYesterday },
    { value: 'month', label: t.presetMonth },
    { value: 'last_month', label: t.presetLastMonth },
    { value: '30days', label: t.preset30days },
    { value: 'all', label: t.presetAll },
    { value: 'custom', label: t.presetCustom },
  ]
}

function getSortOptions(t: TikTokCopy) {
  return [
    { value: 'spend', label: t.sortSpend },
    { value: 'impressions', label: t.sortImpressions },
    { value: 'clicks', label: t.sortClicks },
    { value: 'visits', label: t.sortVisits },
    { value: 'orders', label: t.sortOrders },
    { value: 'conversion_rate', label: t.sortConversion },
  ]
}

function getRange(preset: string, from: string, to: string) {
  const now = new Date()
  if (preset === 'today') {
    const day = format(now, 'yyyy-MM-dd')
    return { from: day, to: day }
  }
  if (preset === 'yesterday') {
    const day = format(subDays(now, 1), 'yyyy-MM-dd')
    return { from: day, to: day }
  }
  if (preset === 'month') {
    return { from: format(startOfMonth(now), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  }
  if (preset === 'last_month') {
    const last = subMonths(now, 1)
    return { from: format(startOfMonth(last), 'yyyy-MM-dd'), to: format(endOfMonth(last), 'yyyy-MM-dd') }
  }
  if (preset === '30days') {
    return { from: format(subDays(now, 30), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  }
  if (preset === 'all') {
    return { from: format(subDays(now, 364), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  }
  return { from, to }
}

function reportPath(url: string, range: { from: string; to: string }, preset: string) {
  const params = new URLSearchParams({ url, from: range.from, to: range.to, preset })
  return `/tiktok/campaigns/report?${params.toString()}`
}

function pickerPath(preset: string, range: { from: string; to: string }) {
  const params = new URLSearchParams({ preset, from: range.from, to: range.to })
  return `/tiktok/campaigns?${params.toString()}`
}

function periodLabel(preset: string, from: string, to: string, t: TikTokCopy) {
  if (preset === 'all') return t.presetAll
  const match = getPresets(t).find((item) => item.value === preset)
  if (match && preset !== 'custom') return match.label
  return `${formatDateYmd(from)} — ${formatDateYmd(to)}`
}

export function TikTokCampaignsPage() {
  const { lang } = usePublicLang()
  const t = getTikTokCopy(lang)
  const [searchParams] = useSearchParams()
  const [preset, setPreset] = useState(searchParams.get('preset') || 'all')
  const [from, setFrom] = useState(searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd'))
  const [to, setTo] = useState(searchParams.get('to') || format(new Date(), 'yyyy-MM-dd'))
  const [search, setSearch] = useState('')
  const [sortBy, setSortBy] = useState('spend')
  const [offset, setOffset] = useState(0)
  const [links, setLinks] = useState<TikTokCampaignRow[]>([])
  const [selectedUrl, setSelectedUrl] = useState('')

  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  const statusQuery = useQuery({
    queryKey: ['tiktok-status'],
    queryFn: () => api.tiktokStatus(),
  })

  const linksQuery = useQuery({
    queryKey: ['tiktok-campaign-links', range, search, sortBy, offset],
    queryFn: () =>
      api.tiktokCampaigns({
        from: range.from,
        to: range.to,
        q: search,
        offset,
        limit: 10,
        sort_by: sortBy,
        sort_dir: 'desc',
      }),
    enabled: Boolean(statusQuery.data?.connected),
  })

  useEffect(() => {
    const rows = linksQuery.data?.data ?? []
    setLinks((prev) => (offset === 0 ? rows : [...prev, ...rows]))
  }, [linksQuery.data, offset])

  function changeFilters(next: () => void) {
    setOffset(0)
    setLinks([])
    next()
  }

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{t.listTitle}</h1>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
          {t.listSubtitle}
        </p>
      </div>

      {statusQuery.isLoading ? (
        <p>{t.checkingConnection}</p>
      ) : !statusQuery.data?.connected ? (
        <Card>
          <CardContent className="space-y-3 pt-6">
            <p className="text-sm text-[var(--color-muted-foreground)]">
              {t.connectFirst}
            </p>
            <Button asChild>
              <Link to="/settings/tiktok">{t.connectAccount}</Link>
            </Button>
          </CardContent>
        </Card>
      ) : (
        <>
          {linksQuery.data?.warning && (
            <p className="text-sm text-amber-700">{linksQuery.data.warning}</p>
          )}

          <div className="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_auto]">
            <PeriodFields
              t={t}
              preset={preset}
              from={from}
              to={to}
              onPreset={(value) => changeFilters(() => setPreset(value))}
              onFrom={(value) => changeFilters(() => setFrom(value))}
              onTo={(value) => changeFilters(() => setTo(value))}
            />
            {selectedUrl ? (
              <Button className="w-full sm:w-auto" asChild>
                <Link to={reportPath(selectedUrl, range, preset)}>{t.viewReport}</Link>
              </Button>
            ) : (
              <Button className="w-full sm:w-auto" disabled>
                {t.viewReport}
              </Button>
            )}
          </div>

          <LinkPicker
            t={t}
            lang={lang}
            links={links}
            selectedUrl={selectedUrl}
            search={search}
            sortBy={sortBy}
            isLoading={linksQuery.isLoading}
            isError={linksQuery.isError}
            error={linksQuery.error}
            hasMore={Boolean(linksQuery.data?.has_more)}
            total={linksQuery.data?.total ?? 0}
            onSearch={(value) => changeFilters(() => setSearch(value))}
            onSort={(value) => changeFilters(() => setSortBy(value))}
            onSelect={setSelectedUrl}
            onMore={() => setOffset((value) => value + 10)}
          />
        </>
      )}
    </div>
  )
}

export function TikTokCampaignReportPage() {
  const { lang } = usePublicLang()
  const t = getTikTokCopy(lang)
  const BackIcon = lang === 'en' ? ArrowLeft : ArrowRight
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()
  const url = searchParams.get('url') ?? ''
  const preset = searchParams.get('preset') || 'all'
  const from = searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd')
  const to = searchParams.get('to') || format(new Date(), 'yyyy-MM-dd')
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  const statusQuery = useQuery({
    queryKey: ['tiktok-status'],
    queryFn: () => api.tiktokStatus(),
  })

  const reportQuery = useQuery({
    queryKey: ['tiktok-campaign-report', url, range.from, range.to],
    queryFn: () =>
      api.tiktokCampaigns({
        from: range.from,
        to: range.to,
        entry_url: url,
        exact: 1,
        limit: 1,
        offset: 0,
        sort_by: 'spend',
        sort_dir: 'desc',
      }),
    enabled: Boolean(url) && Boolean(statusQuery.data?.connected),
  })

  if (!url) return <Navigate to="/tiktok/campaigns" replace />

  function updatePeriod(nextPreset: string, nextFrom = from, nextTo = to) {
    const nextRange = getRange(nextPreset, nextFrom, nextTo)
    setSearchParams(
      { url, from: nextRange.from, to: nextRange.to, preset: nextPreset },
      { replace: true }
    )
  }

  const report = reportQuery.data?.data[0]

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <Link
          to={pickerPath(preset, range)}
          className="mb-3 inline-flex cursor-pointer items-center gap-1 text-sm text-[var(--color-primary)] hover:underline"
        >
          <BackIcon className="size-4" />
          {t.back}
        </Link>
        <h1 className="text-xl font-bold sm:text-2xl">{t.reportTitle}</h1>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
          {t.periodPrefix} {periodLabel(preset, range.from, range.to, t)}
        </p>
      </div>

      {!statusQuery.isLoading && !statusQuery.data?.connected ? (
        <Card>
          <CardContent className="space-y-3 pt-6">
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.connectToView}</p>
            <Button asChild>
              <Link to="/settings/tiktok">{t.connectAccount}</Link>
            </Button>
          </CardContent>
        </Card>
      ) : (
        <>
          <div className="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto]">
            <PeriodFields
              t={t}
              preset={preset}
              from={from}
              to={to}
              onPreset={(value) => updatePeriod(value)}
              onFrom={(value) => updatePeriod(preset, value, to)}
              onTo={(value) => updatePeriod(preset, from, value)}
            />
            <div className="min-w-0 space-y-2 sm:col-span-2 xl:col-span-1">
              <Label>{t.landingUrl}</Label>
              <div dir="ltr" className="flex items-start gap-2 rounded-md border bg-white px-3 py-2 text-sm">
                <span dir="ltr" className={cn(urlCellClass, 'max-w-full min-w-0 flex-1')}>
                  {displayUrl(url.startsWith('tiktok://') ? (report?.campaign_name || url) : url)}
                </span>
                <button type="button" className="shrink-0 cursor-pointer" onClick={() => navigator.clipboard.writeText(url)} aria-label={t.copyLink}>
                  <Copy className="size-4 text-[var(--color-muted-foreground)]" />
                </button>
              </div>
            </div>
            <Button variant="outline" className="w-full sm:w-auto" onClick={() => navigate(pickerPath(preset, range))}>
              {t.changeLink}
            </Button>
          </div>

          {reportQuery.data?.warning && (
            <p className="text-sm text-amber-700">{reportQuery.data.warning}</p>
          )}

          {reportQuery.isLoading || statusQuery.isLoading ? (
            <p>{t.loadingReport}</p>
          ) : reportQuery.isError ? (
            <p className="text-sm text-red-600">
              {reportQuery.error instanceof Error ? reportQuery.error.message : t.reportFailed}
            </p>
          ) : !report ? (
            <Card>
              <CardContent className="pt-6 text-sm text-[var(--color-muted-foreground)]">
                {t.noReportData}
              </CardContent>
            </Card>
          ) : (
            <CampaignReport row={report} t={t} periodLabel={periodLabel(preset, range.from, range.to, t)} />
          )}
        </>
      )}
    </div>
  )
}

function PeriodFields({
  t,
  preset,
  from,
  to,
  onPreset,
  onFrom,
  onTo,
}: {
  t: TikTokCopy
  preset: string
  from: string
  to: string
  onPreset: (value: string) => void
  onFrom: (value: string) => void
  onTo: (value: string) => void
}) {
  return (
    <>
      <div className="space-y-2">
        <Label>{t.period}</Label>
        <div className="relative">
          <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
          <Select className="ps-9" value={preset} onChange={(e) => onPreset(e.target.value)}>
            {getPresets(t).map((item) => (
              <option key={item.value} value={item.value}>{item.label}</option>
            ))}
          </Select>
        </div>
      </div>
      {preset === 'custom' && (
        <>
          <div className="space-y-2">
            <Label>{t.from}</Label>
            <Input type="date" value={from} onChange={(e) => onFrom(e.target.value)} />
          </div>
          <div className="space-y-2">
            <Label>{t.to}</Label>
            <Input type="date" value={to} onChange={(e) => onTo(e.target.value)} />
          </div>
        </>
      )}
    </>
  )
}

function LinkPicker({
  t,
  lang,
  links,
  selectedUrl,
  search,
  sortBy,
  isLoading,
  isError,
  error,
  hasMore,
  total,
  onSearch,
  onSort,
  onSelect,
  onMore,
}: {
  t: TikTokCopy
  lang: PublicLang
  links: TikTokCampaignRow[]
  selectedUrl: string
  search: string
  sortBy: string
  isLoading: boolean
  isError: boolean
  error: unknown
  hasMore: boolean
  total: number
  onSearch: (value: string) => void
  onSort: (value: string) => void
  onSelect: (url: string) => void
  onMore: () => void
}) {
  return (
    <Card className="min-w-0 overflow-hidden">
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <Link2 className="size-5 shrink-0" />
          {t.landingUrl}
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-4 px-3 sm:px-6">
        <div className="relative">
          <Search className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
          <Input
            className="ps-9"
            value={search}
            onChange={(e) => onSearch(e.target.value)}
            placeholder={t.searchPlaceholder}
          />
        </div>

        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-sm font-semibold">{t.linksAndCampaigns}</p>
          <div className="flex min-w-0 items-center rounded-md border bg-white">
            <span className="shrink-0 px-3 text-xs text-[var(--color-muted-foreground)]">{t.sortBy}</span>
            <Select
              className="min-w-0 flex-1 border-0 sm:w-auto sm:min-w-[10rem]"
              value={sortBy}
              onChange={(e) => onSort(e.target.value)}
            >
              {getSortOptions(t).map((item) => (
                <option key={item.value} value={item.value}>{item.label}</option>
              ))}
            </Select>
          </div>
        </div>

        {isLoading && links.length === 0 ? (
          <p>{t.loading}</p>
        ) : isError ? (
          <p className="text-sm text-red-600">
            {error instanceof Error ? error.message : t.campaignsFailed}
          </p>
        ) : links.length === 0 ? (
          <p className="text-sm text-[var(--color-muted-foreground)]">{t.noCampaigns}</p>
        ) : (
          <ul className="space-y-3">
            {links.map((row) => (
              <li key={row.entry_url}>
                <button
                  type="button"
                  onClick={() => onSelect(row.entry_url)}
                  className={cn(
                    'flex w-full cursor-pointer items-start justify-between gap-4 rounded-xl border bg-white px-4 py-3 text-start hover:bg-[var(--color-muted)]/50',
                    selectedUrl === row.entry_url && 'border-[var(--color-primary)] bg-[var(--color-muted)]'
                  )}
                >
                  <div dir="ltr" className="shrink-0 space-y-2 text-right">
                    <p className="text-xs text-[var(--color-muted-foreground)]">{formatRelativeDays(row.last_visit_at, lang)}</p>
                    <div dir={lang === 'en' ? 'ltr' : 'rtl'} className="flex flex-wrap items-center justify-end gap-x-3 gap-y-1 text-xs text-[var(--color-muted-foreground)]">
                      <span>{formatCurrency(row.tiktok.spend)} {t.spendSuffix}</span>
                      <span className="inline-flex items-center gap-1">
                        <Eye className="size-3.5" />
                        {formatNumber(row.visits)} {t.visitSuffix}
                      </span>
                      <span className="inline-flex items-center gap-1">
                        <ShoppingCart className="size-3.5" />
                        {formatNumber(row.tiktok.complete_payment)} {t.platformPurchaseSuffix}
                      </span>
                    </div>
                    {row.campaign_name && (
                      <p className="text-xs font-medium text-[var(--color-foreground)]">{row.campaign_name}</p>
                    )}
                    {(row.badge === 'best_seller' || row.badge === 'top_conversion') && (
                      <div className="flex justify-end">
                        {row.badge === 'best_seller' && (
                          <Badge className="border-green-200 bg-green-100 text-green-800">{t.bestSeller}</Badge>
                        )}
                        {row.badge === 'top_conversion' && (
                          <Badge className="border-sky-200 bg-sky-100 text-sky-800">{t.topConversion}</Badge>
                        )}
                      </div>
                    )}
                  </div>
                  <p dir="ltr" className="min-w-0 flex-1 text-left text-sm font-semibold break-all whitespace-normal">
                    {displayUrl(row.entry_url.startsWith('tiktok://') ? (row.campaign_name || row.entry_url) : row.entry_url)}
                  </p>
                </button>
              </li>
            ))}
          </ul>
        )}

        {hasMore && (
          <button type="button" className="text-sm font-medium text-[var(--color-primary)]" onClick={onMore}>
            {t.showMore} ({formatNumber(Math.max(0, total - links.length))})
          </button>
        )}
      </CardContent>
    </Card>
  )
}

function CampaignReport({ row, periodLabel, t }: { row: TikTokCampaignRow; periodLabel: string; t: TikTokCopy }) {
  const tt = row.tiktok
  const stages = [
    { label: t.visits, value: row.visits, rate: 100, color: 'bg-sky-500' },
    { label: t.stayed10, value: row.stayed_10s ?? 0, rate: row.stayed_10s_rate ?? 0, color: 'bg-blue-500' },
    { label: t.scroll50, value: row.scroll_50 ?? 0, rate: row.scroll_50_rate ?? 0, color: 'bg-indigo-500' },
    { label: t.whatsapp, value: row.whatsapp_clicks, rate: row.whatsapp_rate ?? 0, color: 'bg-teal-500' },
    { label: t.addedToCart, value: row.add_to_cart, rate: row.add_to_cart_rate ?? 0, color: 'bg-amber-500' },
    { label: t.reachedCheckout, value: row.checkout_reached, rate: row.checkout_rate ?? 0, color: 'bg-orange-500' },
    { label: t.boughtSameSession, value: row.orders_same_session, rate: row.orders_same_session_rate ?? 0, color: 'bg-rose-500' },
    { label: t.bought30Days, value: row.orders_30_days, rate: row.orders_30_days_rate ?? 0, color: 'bg-green-600' },
  ]

  return (
    <div className="space-y-6">
      <p className="text-xs text-[var(--color-muted-foreground)]">{t.periodPrefix} {periodLabel}</p>
      {row.campaign_name && (
        <p className="text-sm font-semibold">{row.campaign_name}</p>
      )}

      <div>
        <h2 className="mb-3 text-base font-bold">{t.tiktokData}</h2>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          <StatCard label={t.spend} value={formatCurrency(tt.spend)} hint={t.spendHint} />
          <StatCard label={t.cpm1000} value={formatCurrency(tt.cpm)} hint="CPM" />
          <StatCard label={t.impressions} value={formatNumber(tt.impressions)} />
          <StatCard label={t.platformClicks} value={formatNumber(tt.clicks)} />
          <StatCard label={t.cpcLabel} value={formatCurrency(tt.cpc)} hint="CPC" />
          <StatCard label={t.ctrLabel} value={formatPercent(tt.ctr)} />
          <StatCard label={t.platformAddToCart} value={formatNumber(tt.add_to_cart)} />
          <StatCard label={t.platformCheckout} value={formatNumber(tt.initiate_checkout)} />
          <StatCard label={t.platformPurchase} value={formatNumber(tt.complete_payment)} />
          <StatCard label={t.roasLabel} value={`${formatNumber(tt.complete_payment_roas)}x`} hint={t.roasHint} />
          <StatCard label={t.cacLabel} value={formatCurrency(tt.cost_per_complete_payment)} hint={t.cacHint} />
        </div>
      </div>

      <div>
        <h2 className="mb-3 text-base font-bold">{t.trackingData}</h2>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
          <Card className="sm:col-span-2">
            <CardContent className="pt-6">
              <p className="text-sm text-[var(--color-muted-foreground)]">{t.engagedRate}</p>
              <p className="mt-2 text-3xl font-bold text-green-600 sm:text-4xl">{formatPercent(row.engaged_rate)}</p>
              <p className="mt-3 text-xs leading-5 text-[var(--color-muted-foreground)]">
                {t.engagedHint}
              </p>
            </CardContent>
          </Card>
          <StatCard label={t.visits} value={formatNumber(row.visits)} hint={t.visitsHint} />
          <StatCard label={t.bounceRate} value={formatPercent(row.bounce_rate)} hint={t.bounceHint} />
          <StatCard label={t.stayed10} value={formatPercent(row.stayed_10s_rate)} hint={`${formatNumber(row.stayed_10s)} ${t.visitUnit}`} />
          <StatCard label={t.scroll50} value={formatPercent(row.scroll_50_rate)} hint={`${formatNumber(row.scroll_50)} ${t.visitUnit}`} />
          <StatCard label={t.whatsapp} value={formatPercent(row.whatsapp_rate)} hint={`${formatNumber(row.whatsapp_clicks)} ${t.visitUnit}`} />
        </div>
      </div>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard label={t.addedToCart} value={formatPercent(row.add_to_cart_rate)} hint={`${formatNumber(row.add_to_cart)} ${t.visitorUnit}`} />
        <StatCard label={t.reachedCheckout} value={formatPercent(row.checkout_rate)} hint={`${formatNumber(row.checkout_reached)} ${t.visitorUnit}`} />
        <StatCard label={t.boughtSameSession} value={formatPercent(row.orders_same_session_rate)} hint={`${formatNumber(row.orders_same_session)} ${t.orderUnit}`} />
        <StatCard label={t.bought30Days} value={formatPercent(row.orders_30_days_rate)} hint={`${formatNumber(row.orders_30_days)} ${t.orderUnit}`} />
      </div>

      <Card>
        <CardHeader>
          <CardTitle>{t.funnel}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-2">
          {stages.map((stage) => (
            <div
              key={stage.label}
              className="grid grid-cols-[5.5rem_minmax(0,1fr)] items-center gap-3 sm:grid-cols-[minmax(8rem,12rem)_minmax(0,1fr)]"
            >
              <div className="flex h-11 items-center justify-center">
                <div
                  className={cn(
                    'flex h-8 items-center justify-center rounded-md text-[11px] font-medium text-white',
                    stage.color
                  )}
                  style={{ width: `${Math.max(36, stage.rate)}%` }}
                >
                  <span dir="ltr">{formatPercent(stage.rate)}</span>
                </div>
              </div>
              <div className="flex h-11 items-center justify-between gap-3 rounded-lg border px-3 text-sm">
                <span className="min-w-0 truncate">{stage.label}</span>
                <span dir="ltr" className="flex shrink-0 items-center gap-2">
                  <span className="font-semibold tabular-nums">{formatNumber(stage.value)}</span>
                  <span className="text-xs tabular-nums text-[var(--color-muted-foreground)]">
                    {formatPercent(stage.rate)}
                  </span>
                </span>
              </div>
            </div>
          ))}
        </CardContent>
      </Card>
    </div>
  )
}

function StatCard({ label, value, hint }: { label: string; value: string; hint?: string }) {
  return (
    <Card>
      <CardContent className="pt-6">
        <p className="text-sm text-[var(--color-muted-foreground)]">{label}</p>
        <p className="mt-2 text-2xl font-bold">{value}</p>
        {hint && <p className="mt-1 text-xs text-[var(--color-muted-foreground)]">{hint}</p>}
      </CardContent>
    </Card>
  )
}
