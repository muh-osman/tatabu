import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { CalendarDays, ChevronDown, Copy } from 'lucide-react'
import { Fragment, useEffect, useMemo, useState } from 'react'
import { Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { SourceLogo } from '@/components/admin/SourceLogo'
import { analyticsPrefix, api, getSelectedStoreId, type CampaignRow, type VisitSource } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input, Label, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { getCommonCopy, type CommonCopy } from '@/lib/i18n/appCopy'
import { getCampaignPerformanceCopy, type CampaignPerformanceCopy } from '@/lib/i18n/campaignPerformanceCopy'
import { usePublicLang, type PublicLang } from '@/lib/publicLang'
import {
  cn,
  displayUrl,
  formatCurrency,
  formatDateYmd,
  formatNumber,
  formatPercent,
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

function visitsPath(preset: string, range: { from: string; to: string }) {
  const params = new URLSearchParams({ preset, from: range.from, to: range.to })
  return `${analyticsPrefix()}/entry-links?${params.toString()}`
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

export function CampaignReportPage() {
  const { lang } = usePublicLang()
  const common = getCommonCopy(lang)
  const copy = getCampaignPerformanceCopy(lang)
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()
  const url = searchParams.get('url') ?? ''
  const view = searchParams.get('view') === 'sources' ? 'sources' : 'behavior'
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

  if (!url) return <Navigate to={`${analyticsPrefix()}/entry-links`} replace />

  function updatePeriod(nextPreset: string, nextFrom = from, nextTo = to) {
    const nextRange = getRange(nextPreset, nextFrom, nextTo)
    setSearchParams(
      { url, from: nextRange.from, to: nextRange.to, preset: nextPreset, view },
      { replace: true }
    )
  }

  function switchView(next: 'behavior' | 'sources') {
    setSearchParams({ url, from: range.from, to: range.to, preset, view: next }, { replace: true })
  }

  const report = reportQuery.data?.data[0]

  const period = periodLabel(preset, range.from, range.to, common, copy)

  return (
    <div className="min-w-0 space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Button variant="outline" onClick={() => navigate(visitsPath(preset, range))}>
          {copy.backToVisits}
        </Button>
        <div className="flex rounded-lg border bg-white p-1 text-sm">
          <button
            type="button"
            className={cn('rounded-md px-3 py-1.5', view === 'behavior' && 'bg-[var(--color-primary)] text-white')}
            onClick={() => switchView('behavior')}
          >
            {copy.behaviorTitle}
          </button>
          <button
            type="button"
            className={cn('rounded-md px-3 py-1.5', view === 'sources' && 'bg-[var(--color-primary)] text-white')}
            onClick={() => switchView('sources')}
          >
            {copy.sourcesTitle}
          </button>
        </div>
      </div>

      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{view === 'behavior' ? copy.behaviorTitle : copy.sourcesTitle}</h1>
        <p className="mt-1 text-sm font-medium">{pageLabel(report?.entry_url || url, report?.page_title, copy.homepage)}</p>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
          {copy.periodPrefix} {period}
        </p>
      </div>

      <div className="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
        <PeriodFields
          preset={preset}
          from={from}
          to={to}
          onPreset={(value) => updatePeriod(value)}
          onFrom={(value) => updatePeriod(preset, value, to)}
          onTo={(value) => updatePeriod(preset, from, value)}
        />
        <ReportUrl url={report?.entry_url || url} label={copy.landingUrl} copyLabel={copy.copyUrl} copiedLabel={copy.copied} />
      </div>

      {reportQuery.isLoading ? (
        <p>{copy.loadingReport}</p>
      ) : reportQuery.isError ? (
        <p className="text-sm text-red-600">
          {reportQuery.error instanceof Error ? reportQuery.error.message : copy.reportLoadFailed}
        </p>
      ) : !report || report.visits === 0 ? (
        <Card>
          <CardContent className="pt-6 text-sm text-[var(--color-muted-foreground)]">
            {copy.reportEmpty}
          </CardContent>
        </Card>
      ) : (
        <CampaignReport row={report} view={view} lang={lang} />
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

const FUNNEL_COLORS = ['#00a6e8', '#2879f5', '#6558f5', '#00b5a8', '#f59b00', '#f56b00', '#f91b58', '#00a63c']

function CampaignReport({ row, view, lang }: { row: CampaignRow; view: 'behavior' | 'sources'; lang: PublicLang }) {
  const copy = getCampaignPerformanceCopy(lang)
  const sources = row.sources ?? []
  const [sourceKey, setSourceKey] = useState('')
  const [open, setOpen] = useState<Record<string, boolean>>({})
  const rate = (value?: number | null) => formatPercent(value, 0)

  useEffect(() => {
    setSourceKey('')
    setOpen({})
  }, [row.entry_url])

  const selected = sources.find((source) => sourceIdentity(source) === sourceKey)
  const slice = selected ? sourceSlice(selected) : rowSlice(row)
  const engaged = slice.engaged_count
  const bounced = Math.max(0, slice.visits - engaged)
  const stages = [
    { label: copy.stageVisits, value: slice.visits },
    { label: copy.stageStayed10s, value: slice.stayed_10s },
    { label: copy.stageScroll50, value: slice.scroll_50 },
    { label: copy.stageWhatsapp, value: slice.whatsapp_clicks },
    { label: copy.stageAddToCart, value: slice.add_to_cart },
    { label: copy.stageCheckout, value: slice.checkout_reached },
    { label: copy.stageOrdersSameSession, value: slice.orders_same_session },
    { label: copy.stageOrders30Days, value: slice.orders_30_days },
  ]

  return (
    <div className="space-y-6">
      {view === 'behavior' ? (
        <div className="mx-auto max-w-3xl space-y-4">
          <div className="flex justify-end">
            <Select className="w-full sm:w-56" value={sourceKey} onChange={(event) => setSourceKey(event.target.value)}>
              <option value="">{copy.allSources}</option>
              {sources.filter((source) => source.visits > 0).map((source) => (
                <option key={sourceIdentity(source)} value={sourceIdentity(source)}>
                  {source.name ?? copy.unknown}
                </option>
              ))}
            </Select>
          </div>
          <div className="grid gap-3 sm:grid-cols-2">
            <RateCard
              label={copy.engagedRate}
              value={rate(percent(engaged, slice.visits))}
              count={`${formatNumber(engaged)} ${copy.engagedVisits}`}
              width={percent(engaged, slice.visits)}
              benefit={copy.engagedBenefit}
              infoLabel={`${copy.infoAria} ${copy.engagedRate}`}
              tone="engaged"
            />
            <RateCard
              label={copy.bounceRate}
              value={rate(percent(bounced, slice.visits))}
              count={`${formatNumber(bounced)} ${copy.bounceVisits}`}
              width={percent(bounced, slice.visits)}
              benefit={copy.bounceBenefit}
              infoLabel={`${copy.infoAria} ${copy.bounceRate}`}
              tone="bounce"
            />
          </div>
          <div className="space-y-2">
            {stages.map((stage, index) => {
              const stageRate = percent(stage.value, slice.visits)
              return (
                <div key={stage.label} className="grid grid-cols-[minmax(0,1fr)_minmax(7rem,42%)] items-center gap-3">
                  <div className="flex min-h-8 items-center justify-between gap-3 rounded-md border px-3 py-1.5 text-sm">
                    <span className="min-w-0">{stage.label}</span>
                    <span className="shrink-0 font-semibold tabular-nums">{formatNumber(stage.value)}</span>
                  </div>
                  <div className="flex justify-center">
                    <div
                      className="grid h-7 min-w-12 place-items-center rounded text-[11px] font-bold text-white"
                      style={{
                        width: `${Math.max(stage.value === 0 ? 18 : 28, Math.min(100, stageRate))}%`,
                        background: stage.value === 0 ? '#e8edf2' : FUNNEL_COLORS[index],
                        color: stage.value === 0 ? '#596575' : '#fff',
                      }}
                    >
                      <span dir="ltr">{rate(stageRate)}</span>
                    </div>
                  </div>
                </div>
              )
            })}
          </div>
        </div>
      ) : (
        <div className="space-y-4">
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <Kpi label={copy.uniqueVisitors} value={formatNumber(row.unique_visitors)} />
            <Kpi label={copy.stageTotalVisits} value={formatNumber(row.visits)} />
            <Kpi label={copy.buyers} value={formatNumber(row.buyers)} />
            <Kpi label={copy.totalSales} value={formatCurrency(row.sales)} />
          </div>
          <div className="overflow-x-auto">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{copy.source}</TableHead>
                  <TableHead>{copy.uniqueVisitors}</TableHead>
                  <TableHead>{copy.buyers}</TableHead>
                  <TableHead>{copy.attributedSales}</TableHead>
                  <TableHead>
                    <span className="inline-flex items-center">
                      {copy.conversionRateSuffix}
                      <InfoTip label={`${copy.infoAria} ${copy.conversionRateSuffix}`} text={copy.infoConversion} />
                    </span>
                  </TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {sources.map((source) => {
                  const key = sourceIdentity(source)
                  const expanded = Boolean(open[key])
                  const types = source.types ?? []
                  return (
                    <Fragment key={key}>
                      <TableRow>
                        <TableCell>
                          {types.length > 0 ? (
                            <button
                              type="button"
                              className="inline-flex items-center gap-2 font-medium text-[var(--color-primary)]"
                              aria-expanded={expanded}
                              onClick={() => setOpen((current) => ({ ...current, [key]: !current[key] }))}
                            >
                              <SourceLogo name={source.name ?? copy.unknown} logo={source.logo} />
                              {source.name ?? copy.unknown}
                              <ChevronDown className={cn('size-4 transition-transform', expanded && 'rotate-180')} />
                            </button>
                          ) : (
                            <span className="inline-flex items-center gap-2">
                              <SourceLogo name={source.name ?? copy.unknown} logo={source.logo} />
                              {source.name ?? copy.unknown}
                            </span>
                          )}
                        </TableCell>
                        <TableCell>{formatNumber(source.unique_visitors)}</TableCell>
                        <TableCell>{formatNumber(source.buyers)}</TableCell>
                        <TableCell>{formatCurrency(source.sales)}</TableCell>
                        <TableCell>{rate(source.conversion_rate)}</TableCell>
                      </TableRow>
                      {expanded && (
                        <TableRow key={`${key}-types`}>
                          <TableCell colSpan={5} className="bg-[var(--color-muted)]">
                            <Table>
                              <TableHeader>
                                <TableRow>
                                  <TableHead>{copy.firstVisitType}</TableHead>
                                  <TableHead>{copy.uniqueVisitors}</TableHead>
                                  <TableHead>{copy.buyers}</TableHead>
                                  <TableHead>{copy.attributedSales}</TableHead>
                                  <TableHead>{copy.conversionRateSuffix}</TableHead>
                                </TableRow>
                              </TableHeader>
                              <TableBody>
                                {types.map((type) => (
                                  <TableRow key={type.visit_type}>
                                    <TableCell>{typeLabel(type.visit_type, copy)}</TableCell>
                                    <TableCell>{formatNumber(type.unique_visitors)}</TableCell>
                                    <TableCell>{formatNumber(type.buyers)}</TableCell>
                                    <TableCell>{formatCurrency(type.sales)}</TableCell>
                                    <TableCell>{rate(type.conversion_rate)}</TableCell>
                                  </TableRow>
                                ))}
                              </TableBody>
                            </Table>
                          </TableCell>
                        </TableRow>
                      )}
                    </Fragment>
                  )
                })}
                <TableRow className="bg-[var(--color-muted)] font-semibold">
                  <TableCell>{copy.total}</TableCell>
                  <TableCell>{formatNumber(row.unique_visitors)}</TableCell>
                  <TableCell>{formatNumber(row.buyers)}</TableCell>
                  <TableCell>{formatCurrency(row.sales)}</TableCell>
                  <TableCell>{rate(row.conversion_rate)}</TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </div>
        </div>
      )}
    </div>
  )
}

function Kpi({ label, value }: { label: string; value: string }) {
  return (
    <Card>
      <CardContent className="pt-6">
        <p className="text-sm text-[var(--color-muted-foreground)]">{label}</p>
        <p className="mt-2 text-2xl font-bold">{value}</p>
      </CardContent>
    </Card>
  )
}

function RateCard({
  label,
  value,
  count,
  width,
  benefit,
  infoLabel,
  tone,
}: {
  label: string
  value: string
  count: string
  width: number
  benefit: string
  infoLabel: string
  tone: 'engaged' | 'bounce'
}) {
  const engaged = tone === 'engaged'
  return (
    <div className={cn('relative rounded-2xl border p-4', engaged ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-orange-200 bg-orange-50 text-orange-900')}>
      <span className="absolute end-3 top-3">
        <InfoTip label={infoLabel} text={benefit} />
      </span>
      <p className="text-sm font-semibold">{label}</p>
      <p className="mt-2 text-3xl font-extrabold">{value}</p>
      <p className="text-xs opacity-80">{count}</p>
      <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-white/70">
        <div className={cn('h-full rounded-full', engaged ? 'bg-emerald-600' : 'bg-orange-500')} style={{ width: `${Math.min(100, Math.max(0, width))}%` }} />
      </div>
      <p className="mt-3 border-t border-current/10 pt-2 text-xs leading-5">{benefit}</p>
    </div>
  )
}

function InfoTip({ label, text }: { label: string; text: string }) {
  const [open, setOpen] = useState(false)
  return (
    <span className="relative inline-block">
      <button
        type="button"
        className="px-1 text-base leading-none text-current"
        aria-label={label}
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
      >
        ⓘ
      </button>
      {open && (
        <span className="absolute start-0 top-6 z-20 w-60 rounded-lg border bg-white p-3 text-start text-xs font-normal leading-6 text-[var(--color-foreground)] shadow-md">
          {text}
        </span>
      )}
    </span>
  )
}

function ReportUrl({ url, label, copyLabel, copiedLabel }: { url: string; label: string; copyLabel: string; copiedLabel: string }) {
  const [copied, setCopied] = useState(false)

  return (
    <div className="min-w-0 space-y-2">
      <Label>{label}</Label>
      <div dir="ltr" className="flex items-start gap-2 rounded-md border bg-white px-3 py-2 text-sm">
        <span dir="ltr" className={cn(urlCellClass, 'max-w-full min-w-0 flex-1')}>{displayUrl(url)}</span>
        <button
          type="button"
          className="shrink-0 cursor-pointer"
          aria-label={copyLabel}
          onClick={() => {
            navigator.clipboard.writeText(url).then(() => {
              setCopied(true)
              window.setTimeout(() => setCopied(false), 1500)
            }).catch(() => setCopied(false))
          }}
        >
          <Copy className="size-4 text-[var(--color-muted-foreground)]" />
        </button>
      </div>
      {copied && <p className="text-sm text-emerald-700">{copiedLabel}</p>}
    </div>
  )
}

function pageLabel(url: string, title: string | null | undefined, homepage: string) {
  if (title?.trim()) return title.trim()
  try {
    const path = decodeURIComponent(new URL(url).pathname)
    if (!path || path === '/') return homepage
    return path
  } catch {
    return url
  }
}

function sourceIdentity(source: VisitSource) {
  return source.name ?? '__unknown__'
}

function percent(part: number, total: number) {
  if (total <= 0) return 0
  return (part / total) * 100
}

function rowSlice(row: CampaignRow) {
  return {
    visits: row.visits,
    stayed_10s: row.stayed_10s ?? 0,
    scroll_50: row.scroll_50 ?? 0,
    whatsapp_clicks: row.whatsapp_clicks,
    add_to_cart: row.add_to_cart,
    checkout_reached: row.checkout_reached,
    orders_same_session: row.orders_same_session,
    orders_30_days: row.orders_30_days,
    engaged_count: row.engaged_count ?? 0,
  }
}

function sourceSlice(source: VisitSource) {
  return {
    visits: source.visits,
    stayed_10s: source.stayed_10s ?? 0,
    scroll_50: source.scroll_50 ?? 0,
    whatsapp_clicks: source.whatsapp_clicks ?? 0,
    add_to_cart: source.add_to_cart ?? 0,
    checkout_reached: source.checkout_reached ?? 0,
    orders_same_session: source.orders_same_session ?? 0,
    orders_30_days: source.orders_30_days ?? source.orders,
    engaged_count: source.engaged_count ?? 0,
  }
}

function typeLabel(type: string, copy: CampaignPerformanceCopy) {
  if (type === 'ad') return copy.ad
  if (type === 'organic') return copy.organic
  return copy.unknown
}
