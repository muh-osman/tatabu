import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { CalendarDays, Copy, Eye, Link2, Search, ShoppingCart } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { analyticsPrefix, api, getSelectedStoreId, type CampaignRow } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Badge, Input, Label, Select } from '@/components/ui/input'
import { getCommonCopy, type CommonCopy } from '@/lib/i18n/appCopy'
import { getCampaignPerformanceCopy, type CampaignPerformanceCopy } from '@/lib/i18n/campaignPerformanceCopy'
import { usePublicLang, type PublicLang } from '@/lib/publicLang'
import {
  cn,
  displayUrl,
  formatDateYmd,
  formatNumber,
  formatPercent,
  formatRelativeDays,
  urlCellClass,
} from '@/lib/utils'

const ALL_TIME_FROM = '2000-01-01'

function getPresets(common: CommonCopy, copy: CampaignPerformanceCopy) {
  return [
    { value: 'today', label: common.today },
    { value: 'yesterday', label: common.yesterday },
    { value: 'month', label: common.thisMonth },
    { value: 'last_month', label: common.lastMonth },
    { value: '30days', label: copy.last30Days },
    { value: 'all', label: copy.allTime },
    { value: 'custom', label: copy.customPeriod },
  ]
}

function getSortOptions(copy: CampaignPerformanceCopy) {
  return [
    { value: 'visits', label: copy.sortVisits },
    { value: 'last_visit_at', label: copy.sortLastVisit },
    { value: 'orders', label: copy.sortOrders },
    { value: 'conversion_rate', label: copy.sortConversion },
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
    return { from: ALL_TIME_FROM, to: format(now, 'yyyy-MM-dd') }
  }
  return { from, to }
}

function reportPath(url: string, range: { from: string; to: string }, preset: string) {
  const params = new URLSearchParams({ url, from: range.from, to: range.to, preset })
  return `${analyticsPrefix()}/campaigns/report?${params.toString()}`
}

function pickerPath(preset: string, range: { from: string; to: string }) {
  const params = new URLSearchParams({ preset, from: range.from, to: range.to })
  return `${analyticsPrefix()}/campaigns?${params.toString()}`
}

function periodLabel(
  preset: string,
  from: string,
  to: string,
  common: CommonCopy,
  copy: CampaignPerformanceCopy,
) {
  if (preset === 'all') return copy.allTime
  const match = getPresets(common, copy).find((item) => item.value === preset)
  if (match && preset !== 'custom') return match.label
  return `${formatDateYmd(from)} — ${formatDateYmd(to)}`
}

export function CampaignPerformancePage() {
  const { lang } = usePublicLang()
  const copy = getCampaignPerformanceCopy(lang)
  const [searchParams] = useSearchParams()
  const [preset, setPreset] = useState(searchParams.get('preset') || '30days')
  const [from, setFrom] = useState(searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd'))
  const [to, setTo] = useState(searchParams.get('to') || format(new Date(), 'yyyy-MM-dd'))
  const [search, setSearch] = useState('')
  const [sortBy, setSortBy] = useState('visits')
  const [offset, setOffset] = useState(0)
  const [links, setLinks] = useState<CampaignRow[]>([])
  const [selectedUrl, setSelectedUrl] = useState('')

  const storeId = getSelectedStoreId()
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  const linksQuery = useQuery({
    queryKey: ['campaign-links', storeId, range, search, sortBy, offset],
    queryFn: () =>
      api.campaigns({
        from: range.from,
        to: range.to,
        q: search,
        offset,
        limit: 10,
        sort_by: sortBy,
        sort_dir: 'desc',
      }),
  })

  useEffect(() => {
    setOffset(0)
    setLinks([])
  }, [storeId])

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
        <h1 className="text-xl font-bold sm:text-2xl">{copy.title}</h1>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{copy.subtitle}</p>
      </div>

      <div className="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_auto]">
        <PeriodFields
          preset={preset}
          from={from}
          to={to}
          onPreset={(value) => changeFilters(() => setPreset(value))}
          onFrom={(value) => changeFilters(() => setFrom(value))}
          onTo={(value) => changeFilters(() => setTo(value))}
        />
        {selectedUrl ? (
          <Button className="w-full sm:w-auto" asChild>
            <Link to={reportPath(selectedUrl, range, preset)}>{copy.viewReport}</Link>
          </Button>
        ) : (
          <Button className="w-full sm:w-auto" disabled>
            {copy.viewReport}
          </Button>
        )}
      </div>

      <LinkPicker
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
    </div>
  )
}

export function CampaignReportPage() {
  const { lang } = usePublicLang()
  const common = getCommonCopy(lang)
  const copy = getCampaignPerformanceCopy(lang)
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()
  const url = searchParams.get('url') ?? ''
  const preset = searchParams.get('preset') || '30days'
  const from = searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd')
  const to = searchParams.get('to') || format(new Date(), 'yyyy-MM-dd')
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  const reportQuery = useQuery({
    queryKey: ['campaign-report', getSelectedStoreId(), url, range.from, range.to],
    queryFn: () =>
      api.campaigns({
        from: range.from,
        to: range.to,
        entry_url: url,
        exact: 1,
        limit: 1,
        offset: 0,
        sort_by: 'visits',
        sort_dir: 'desc',
      }),
    enabled: Boolean(url),
  })

  if (!url) return <Navigate to={`${analyticsPrefix()}/campaigns`} replace />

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
        <h1 className="text-xl font-bold sm:text-2xl">{copy.reportTitle}</h1>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
          {copy.periodPrefix} {periodLabel(preset, range.from, range.to, common, copy)}
        </p>
      </div>

      <div className="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto]">
        <PeriodFields
          preset={preset}
          from={from}
          to={to}
          onPreset={(value) => updatePeriod(value)}
          onFrom={(value) => updatePeriod(preset, value, to)}
          onTo={(value) => updatePeriod(preset, from, value)}
        />
        <div className="min-w-0 space-y-2 sm:col-span-2 xl:col-span-1">
          <Label>{copy.landingUrl}</Label>
          <div dir="ltr" className="flex items-start gap-2 rounded-md border bg-white px-3 py-2 text-sm">
            {/* <Link2 className="mt-0.5 size-4 shrink-0 text-[var(--color-muted-foreground)]" /> */}
            <span dir="ltr" className={cn(urlCellClass, 'max-w-full min-w-0 flex-1')}>{displayUrl(url)}</span>
            <button type="button" className="shrink-0 cursor-pointer" onClick={() => navigator.clipboard.writeText(url)} aria-label={copy.copyUrl}>
              <Copy className="size-4 text-[var(--color-muted-foreground)]" />
            </button>
          </div>
        </div>
        <Button variant="outline" className="w-full sm:w-auto" onClick={() => navigate(pickerPath(preset, range))}>
          {copy.changeLink}
        </Button>
      </div>

      {reportQuery.isLoading ? (
        <p>{copy.loadingReport}</p>
      ) : reportQuery.isError ? (
        <p className="text-sm text-red-600">
          {reportQuery.error instanceof Error ? reportQuery.error.message : copy.reportLoadFailed}
        </p>
      ) : !report ? (
        <Card>
          <CardContent className="pt-6 text-sm text-[var(--color-muted-foreground)]">
            {copy.reportEmpty}
          </CardContent>
        </Card>
      ) : (
        <CampaignReport row={report} periodLabel={periodLabel(preset, range.from, range.to, common, copy)} lang={lang} />
      )}
    </div>
  )
}

function PeriodFields({
  preset,
  from,
  to,
  onPreset,
  onFrom,
  onTo,
}: {
  preset: string
  from: string
  to: string
  onPreset: (value: string) => void
  onFrom: (value: string) => void
  onTo: (value: string) => void
}) {
  const { lang } = usePublicLang()
  const common = getCommonCopy(lang)
  const copy = getCampaignPerformanceCopy(lang)
  return (
    <>
      <div className="space-y-2">
        <Label>{common.period}</Label>
        <div className="relative">
          <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
          <Select className="ps-9" value={preset} onChange={(e) => onPreset(e.target.value)}>
            {getPresets(common, copy).map((item) => (
              <option key={item.value} value={item.value}>{item.label}</option>
            ))}
          </Select>
        </div>
      </div>
      {preset === 'custom' && (
        <>
          <div className="space-y-2">
            <Label>{common.from}</Label>
            <Input type="date" value={from} onChange={(e) => onFrom(e.target.value)} />
          </div>
          <div className="space-y-2">
            <Label>{common.to}</Label>
            <Input type="date" value={to} onChange={(e) => onTo(e.target.value)} />
          </div>
        </>
      )}
    </>
  )
}

function LinkPicker({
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
  links: CampaignRow[]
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
  const { lang } = usePublicLang()
  const common = getCommonCopy(lang)
  const copy = getCampaignPerformanceCopy(lang)
  return (
    <Card className="min-w-0 overflow-hidden">
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <Link2 className="size-5 shrink-0" />
          {copy.landingUrl}
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-4 px-3 sm:px-6">
        <div className="relative">
          <Search className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
          <Input
            className="ps-9"
            value={search}
            onChange={(e) => onSearch(e.target.value)}
            placeholder={copy.searchPlaceholder}
          />
        </div>

        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-sm font-semibold">{copy.previousLinks}</p>
          <div className="flex min-w-0 items-center rounded-md border bg-white">
            <span className="shrink-0 px-3 text-xs text-[var(--color-muted-foreground)]">{copy.sortBy}</span>
            <Select
              className="min-w-0 flex-1 border-0 sm:w-auto sm:min-w-[10rem]"
              value={sortBy}
              onChange={(e) => onSort(e.target.value)}
            >
              {getSortOptions(copy).map((item) => (
                <option key={item.value} value={item.value}>{item.label}</option>
              ))}
            </Select>
          </div>
        </div>

        {isLoading && links.length === 0 ? (
          <p>{common.loading}</p>
        ) : isError ? (
          <p className="text-sm text-red-600">
            {error instanceof Error ? error.message : copy.linksLoadFailed}
          </p>
        ) : links.length === 0 ? (
          <p className="text-sm text-[var(--color-muted-foreground)]">{copy.noLinks}</p>
        ) : (
          <ul className="space-y-3">
            {links.map((row) => (
              <li key={row.entry_url}>
                <button
                  type="button"
                  onClick={() => onSelect(row.entry_url)}
                  className={cn(
                    'flex w-full items-start justify-between gap-4 rounded-xl border bg-white px-4 py-3 text-start hover:bg-[var(--color-muted)]/50',
                    selectedUrl === row.entry_url && 'border-[var(--color-primary)] bg-[var(--color-muted)]'
                  )}
                >
                  <div dir="ltr" className="shrink-0 space-y-2 text-right">
                    <p className="text-xs text-[var(--color-muted-foreground)]">{formatRelativeDays(row.last_visit_at, lang)}</p>
                    <div dir="rtl" className="flex flex-wrap items-center justify-end gap-x-3 gap-y-1 text-xs text-[var(--color-muted-foreground)]">
                      <span className="inline-flex items-center gap-1">
                        <Eye className="size-3.5" />
                        {formatNumber(row.visits)} {copy.visitsUnit}
                      </span>
                      <span className="inline-flex items-center gap-1">
                        <ShoppingCart className="size-3.5" />
                        {formatNumber(row.orders)} {copy.purchasesUnit}
                      </span>
                      <span>{formatPercent(row.conversion_rate)} {copy.conversionRateSuffix}</span>
                    </div>
                    {(row.badge === 'best_seller' || row.badge === 'top_conversion') && (
                      <div className="flex justify-end">
                        {row.badge === 'best_seller' && (
                          <Badge className="border-green-200 bg-green-100 text-green-800">{copy.badgeBestSeller}</Badge>
                        )}
                        {row.badge === 'top_conversion' && (
                          <Badge className="border-sky-200 bg-sky-100 text-sky-800">{copy.badgeTopConversion}</Badge>
                        )}
                      </div>
                    )}
                  </div>
                  <p dir="ltr" className="min-w-0 flex-1 text-left text-sm font-semibold break-all whitespace-normal">
                    {displayUrl(row.entry_url)}
                  </p>
                </button>
              </li>
            ))}
          </ul>
        )}

        {hasMore && (
          <button type="button" className="text-sm font-medium text-[var(--color-primary)]" onClick={onMore}>
            {copy.showMore} ({formatNumber(Math.max(0, total - links.length))})
          </button>
        )}
      </CardContent>
    </Card>
  )
}

function CampaignReport({ row, periodLabel, lang }: { row: CampaignRow; periodLabel: string; lang: PublicLang }) {
  const copy = getCampaignPerformanceCopy(lang)
  const stages = [
    { label: copy.stageVisits, value: row.visits, rate: 100, color: 'bg-sky-500' },
    { label: copy.stageStayed10s, value: row.stayed_10s ?? 0, rate: row.stayed_10s_rate ?? 0, color: 'bg-blue-500' },
    { label: copy.stageScroll50, value: row.scroll_50 ?? 0, rate: row.scroll_50_rate ?? 0, color: 'bg-indigo-500' },
    { label: copy.stageWhatsapp, value: row.whatsapp_clicks, rate: row.whatsapp_rate ?? 0, color: 'bg-teal-500' },
    { label: copy.stageAddToCart, value: row.add_to_cart, rate: row.add_to_cart_rate ?? 0, color: 'bg-amber-500' },
    { label: copy.stageCheckout, value: row.checkout_reached, rate: row.checkout_rate ?? 0, color: 'bg-orange-500' },
    { label: copy.stageOrdersSameSession, value: row.orders_same_session, rate: row.orders_same_session_rate ?? 0, color: 'bg-rose-500' },
    { label: copy.stageOrders30Days, value: row.orders_30_days, rate: row.orders_30_days_rate ?? 0, color: 'bg-green-600' },
  ]

  return (
    <div className="space-y-6">
      <p className="text-xs text-[var(--color-muted-foreground)]">{copy.periodPrefix} {periodLabel}</p>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <Card className="sm:col-span-2">
          <CardContent className="pt-6">
            <p className="text-sm text-[var(--color-muted-foreground)]">{copy.engagedRate}</p>
            <p className="mt-2 text-3xl font-bold text-green-600 sm:text-4xl">{formatPercent(row.engaged_rate)}</p>
            <p className="mt-3 text-xs leading-5 text-[var(--color-muted-foreground)]">
              {copy.engagedHint}
            </p>
          </CardContent>
        </Card>
        <StatCard label={copy.stageVisits} value={formatNumber(row.visits)} hint={copy.visitsHint} />
        <StatCard label={copy.bounceRate} value={formatPercent(row.bounce_rate)} hint={copy.bounceHint} />
        <StatCard label={copy.stageStayed10s} value={formatPercent(row.stayed_10s_rate)} hint={`${formatNumber(row.stayed_10s)} ${copy.visitUnit}`} />
        <StatCard label={copy.stageScroll50} value={formatPercent(row.scroll_50_rate)} hint={`${formatNumber(row.scroll_50)} ${copy.visitUnit}`} />
        <StatCard label={copy.stageWhatsapp} value={formatPercent(row.whatsapp_rate)} hint={`${formatNumber(row.whatsapp_clicks)} ${copy.visitUnit}`} />
      </div>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard label={copy.stageAddToCart} value={formatPercent(row.add_to_cart_rate)} hint={`${formatNumber(row.add_to_cart)} ${copy.visitorUnit}`} />
        <StatCard label={copy.stageCheckout} value={formatPercent(row.checkout_rate)} hint={`${formatNumber(row.checkout_reached)} ${copy.visitorUnit}`} />
        <StatCard label={copy.stageOrdersSameSession} value={formatPercent(row.orders_same_session_rate)} hint={`${formatNumber(row.orders_same_session)} ${copy.orderUnit}`} />
        <StatCard label={copy.stageOrders30Days} value={formatPercent(row.orders_30_days_rate)} hint={`${formatNumber(row.orders_30_days)} ${copy.orderUnit}`} />
      </div>

      <Card>
        <CardHeader>
          <CardTitle>{copy.funnel}</CardTitle>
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
