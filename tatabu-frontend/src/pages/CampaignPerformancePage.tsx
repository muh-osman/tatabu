import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { ArrowLeft, CalendarDays, ChevronDown, Copy } from 'lucide-react'
import { Fragment, useEffect, useMemo, useState } from 'react'
import { Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { InfoTip } from '@/components/InfoTip'
import { SourceLogo } from '@/components/admin/SourceLogo'
import { analyticsPrefix, api, getSelectedStoreId, type CampaignRow, type VisitSource, type VisitSourceLink } from '@/lib/api'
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
  const trackingId = searchParams.get('tracking') ?? ''
  const view = trackingId ? 'behavior' : searchParams.get('view') === 'sources' ? 'sources' : 'behavior'
  const variant = searchParams.get('variant') ?? ''
  const variantType = searchParams.get('variant_type') ?? ''
  const variantSource = searchParams.get('variant_source') ?? ''
  const preset = searchParams.get('preset') || '30days'
  const from = searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd')
  const to = searchParams.get('to') || format(new Date(), 'yyyy-MM-dd')
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  const reportQuery = useQuery({
    queryKey: ['campaign-report', getSelectedStoreId(), url, trackingId, range.from, range.to],
    queryFn: async () => {
      if (trackingId) {
        const result = await api.trackingLinkBehavior(Number(trackingId), { from: range.from, to: range.to })
        return { data: [result.data], total: 1, has_more: false }
      }
      return api.campaigns({
        from: range.from,
        to: range.to,
        entry_url: url,
        exact: 1,
        limit: 1,
        offset: 0,
        sort_by: 'visits',
        sort_dir: 'desc',
      })
    },
    enabled: Boolean(url) || Boolean(trackingId),
  })

  if (!url && !trackingId) return <Navigate to={`${analyticsPrefix()}/entry-links`} replace />

  function periodParams(nextPreset: string, nextFrom: string, nextTo: string, nextView: 'behavior' | 'sources') {
    const nextRange = getRange(nextPreset, nextFrom, nextTo)
    const params: Record<string, string> = {
      from: nextRange.from,
      to: nextRange.to,
      preset: nextPreset,
      view: trackingId ? 'behavior' : nextView,
    }
    if (trackingId) {
      params.tracking = trackingId
      return params
    }
    params.url = url
    if (nextView === 'behavior' && variant) {
      params.variant = variant
      params.variant_type = variantType
      params.variant_source = variantSource
    }
    return params
  }

  function updatePeriod(nextPreset: string, nextFrom = from, nextTo = to) {
    setSearchParams(periodParams(nextPreset, nextFrom, nextTo, view), { replace: true })
  }

  function switchView(next: 'behavior' | 'sources') {
    setSearchParams(periodParams(preset, range.from, range.to, next), { replace: true })
  }

  function openLink(link: VisitSourceLink, sourceName: string) {
    setSearchParams({
      url,
      from: range.from,
      to: range.to,
      preset,
      view: 'behavior',
      variant: link.entry_url,
      variant_type: link.visit_type,
      variant_source: sourceName,
    })
  }

  function closeLink() {
    setSearchParams({ url, from: range.from, to: range.to, preset, view: 'sources' }, { replace: true })
  }

  const report = reportQuery.data?.data[0]
  const detail = findSourceLink(report, variant, variantType, variantSource)

  const period = periodLabel(preset, range.from, range.to, common, copy)

  return (
    <div className="min-w-0 space-y-6">
      <header className="flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0">
          <p className="text-sm text-[var(--color-muted-foreground)]">{view === 'behavior' ? copy.behaviorTitle : copy.sourcesTitle}</p>
          <h1 className="mt-1 text-xl font-bold sm:text-2xl">{pageLabel(report?.entry_url || url, report?.page_title, copy.homepage)}</h1>
          <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{copy.periodPrefix} {period}</p>
        </div>
        <Button
          variant="outline"
          className="shrink-0 rounded-full bg-white px-4 shadow-sm"
          onClick={() => {
            if (detail) {
              closeLink()
              return
            }
            if (trackingId) {
              navigate(`${analyticsPrefix()}/tracking-links`)
              return
            }
            navigate(visitsPath(preset, range))
          }}
        >
          <ArrowLeft className="size-4 rtl:hidden" />
          {detail ? copy.backToSources : trackingId ? copy.backToTracking : copy.backToVisits}
          <ArrowLeft className="size-4 ltr:hidden" />
        </Button>
      </header>

      <section className="rounded-2xl border bg-white p-4 shadow-sm">
        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
          {trackingId ? null : <div className="inline-flex w-full rounded-full bg-[var(--color-muted)] p-1 text-sm sm:w-auto">
            <button
              type="button"
              className={cn('flex-1 rounded-full px-4 py-1.5 sm:flex-none', view === 'behavior' ? 'bg-white font-semibold shadow-sm' : 'text-[var(--color-muted-foreground)]')}
              onClick={() => switchView('behavior')}
            >
              {copy.behaviorTitle}
            </button>
            <button
              type="button"
              className={cn('flex-1 rounded-full px-4 py-1.5 sm:flex-none', view === 'sources' ? 'bg-white font-semibold shadow-sm' : 'text-[var(--color-muted-foreground)]')}
              onClick={() => switchView('sources')}
            >
              {copy.sourcesTitle}
            </button>
          </div>}
          <div className="grid w-full gap-3 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)] lg:max-w-xl">
            <div className="relative">
              <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
              <Select className="ps-9" value={preset} aria-label={common.period} onChange={(e) => updatePeriod(e.target.value)}>
                {getPresets(common, copy).map((item) => (
                  <option key={item.value} value={item.value}>{item.label}</option>
                ))}
              </Select>
            </div>
            <ReportUrl url={detail?.entry_url || report?.entry_url || url} copyLabel={copy.copyUrl} copiedLabel={copy.copied} />
          </div>
        </div>
        {preset === 'custom' && (
          <div className="mt-3 grid gap-3 border-t pt-3 sm:grid-cols-2">
            <div className="space-y-1.5">
              <Label className="text-xs text-[var(--color-muted-foreground)]">{common.from}</Label>
              <Input type="date" value={from} onChange={(e) => updatePeriod(preset, e.target.value, to)} />
            </div>
            <div className="space-y-1.5">
              <Label className="text-xs text-[var(--color-muted-foreground)]">{common.to}</Label>
              <Input type="date" value={to} onChange={(e) => updatePeriod(preset, from, e.target.value)} />
            </div>
          </div>
        )}
      </section>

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
        <CampaignReport row={report} view={view} lang={lang} detail={detail} onOpenLink={openLink} />
      )}
    </div>
  )
}

const FUNNEL_COLORS = ['#00a6e8', '#2879f5', '#6558f5', '#00b5a8', '#f59b00', '#f56b00', '#f91b58', '#00a63c']

function CampaignReport({
  row,
  view,
  lang,
  detail,
  onOpenLink,
}: {
  row: CampaignRow
  view: 'behavior' | 'sources'
  lang: PublicLang
  detail: VisitSourceLink | null
  onOpenLink: (link: VisitSourceLink, sourceName: string) => void
}) {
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
  const slice = detail ? linkSlice(detail) : selected ? sourceSlice(selected) : rowSlice(row)
  const linkCount = new Set(sources.flatMap((source) => (source.links ?? []).map((link) => link.entry_url))).size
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
    <div className="space-y-4">
      {view === 'behavior' ? (
        <Card>
          <CardContent className="space-y-5 px-4 py-5 sm:px-6">
            {detail ? (
              <p dir="ltr" className="truncate text-start text-sm text-[var(--color-muted-foreground)]">{detail.name || displayUrl(detail.entry_url)}</p>
            ) : (
            <div className="flex">
              <Select className="w-full sm:max-w-xs" value={sourceKey} aria-label={copy.allSources} onChange={(event) => setSourceKey(event.target.value)}>
                <option value="">{copy.allSources}</option>
                {sources.filter((source) => source.visits > 0).map((source) => (
                  <option key={sourceIdentity(source)} value={sourceIdentity(source)}>
                    {source.name ?? copy.unknown}
                  </option>
                ))}
              </Select>
            </div>
            )}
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
                  <div key={stage.label} className="grid grid-cols-[4.5rem_minmax(0,1fr)] items-center gap-3 sm:grid-cols-[7.5rem_minmax(0,1fr)]">
                    <div className="flex h-11 items-center justify-center">
                      <div
                        className="grid h-8 min-w-11 place-items-center rounded-md text-[11px] font-semibold"
                        style={{
                          width: `${Math.max(stage.value === 0 ? 42 : 52, Math.min(100, stageRate))}%`,
                          background: stage.value === 0 ? '#e8edf2' : FUNNEL_COLORS[index],
                          color: stage.value === 0 ? '#596575' : '#fff',
                        }}
                      >
                        <span dir="ltr">{rate(stageRate)}</span>
                      </div>
                    </div>
                    <div className="flex h-11 items-center justify-between gap-3 rounded-lg border bg-white px-3 text-sm">
                      <span className="min-w-0">{stage.label}</span>
                      <span className="shrink-0 font-semibold tabular-nums">{formatNumber(stage.value)}</span>
                    </div>
                  </div>
                )
              })}
            </div>
          </CardContent>
        </Card>
      ) : (
        <div className="space-y-4">
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <Kpi label={copy.totalLinks} value={formatNumber(linkCount)} />
            <Kpi label={copy.uniqueVisitors} value={formatNumber(row.unique_visitors)} />
            <Kpi label={copy.buyers} value={formatNumber(row.buyers)} />
            <Kpi label={copy.totalSales} value={formatCurrency(row.sales)} />
          </div>
          <Card>
            <CardContent className="overflow-x-auto px-2 py-2 sm:px-4">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{copy.source}</TableHead>
                  <TableHead className="text-end">{copy.uniqueVisitors}</TableHead>
                  <TableHead className="text-end">{copy.buyers}</TableHead>
                  <TableHead className="text-end">{copy.attributedSales}</TableHead>
                  <TableHead className="text-end">
                    <span className="inline-flex items-center justify-end">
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
                  const links = source.links ?? []
                  const canExpand = links.length > 0 || types.length > 0
                  return (
                    <Fragment key={key}>
                      <TableRow>
                        <TableCell>
                          {canExpand ? (
                            <button
                              type="button"
                              className="inline-flex items-center gap-2 font-medium"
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
                        <TableCell className="text-end tabular-nums">{formatNumber(source.unique_visitors)}</TableCell>
                        <TableCell className="text-end tabular-nums">{formatNumber(source.buyers)}</TableCell>
                        <TableCell className="text-end tabular-nums">{formatCurrency(source.sales)}</TableCell>
                        <TableCell className="text-end tabular-nums">{rate(source.conversion_rate)}</TableCell>
                      </TableRow>
                      {expanded && links.length > 0 && (
                        <TableRow key={`${key}-links`}>
                          <TableCell colSpan={5} className="bg-[var(--color-muted)]/40">
                            <SourceLinks
                              links={links}
                              sourceName={source.name ?? ''}
                              copy={copy}
                              onOpenLink={onOpenLink}
                            />
                          </TableCell>
                        </TableRow>
                      )}
                      {expanded && links.length === 0 && (
                        <TableRow key={`${key}-types`}>
                          <TableCell colSpan={5} className="bg-[var(--color-muted)]/50">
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
                  <TableCell className="text-end tabular-nums">{formatNumber(row.unique_visitors)}</TableCell>
                  <TableCell className="text-end tabular-nums">{formatNumber(row.buyers)}</TableCell>
                  <TableCell className="text-end tabular-nums">{formatCurrency(row.sales)}</TableCell>
                  <TableCell className="text-end tabular-nums">{rate(row.conversion_rate)}</TableCell>
                </TableRow>
              </TableBody>
            </Table>
            </CardContent>
          </Card>
        </div>
      )}
    </div>
  )
}

function Kpi({ label, value }: { label: string; value: string }) {
  return (
    <Card>
      <CardContent className="px-5 py-4">
        <p className="text-xs leading-5 text-[var(--color-muted-foreground)]">{label}</p>
        <p className="mt-1 text-2xl font-semibold tabular-nums tracking-tight">{value}</p>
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
    <div className="rounded-xl border bg-white p-4">
      <div className="flex items-start justify-between gap-2">
        <p className="text-sm text-[var(--color-muted-foreground)]">{label}</p>
        <InfoTip label={infoLabel} text={benefit} />
      </div>
      <p className={cn('mt-2 text-3xl font-semibold tabular-nums tracking-tight', engaged ? 'text-emerald-700' : 'text-orange-700')}>{value}</p>
      <p className="mt-1 text-xs text-[var(--color-muted-foreground)]">{count}</p>
      <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-[var(--color-muted)]">
        <div className={cn('h-full rounded-full', engaged ? 'bg-emerald-600' : 'bg-orange-500')} style={{ width: `${Math.min(100, Math.max(0, width))}%` }} />
      </div>
      <p className="mt-3 text-xs leading-5 text-[var(--color-muted-foreground)]">{benefit}</p>
    </div>
  )
}

function ReportUrl({ url, copyLabel, copiedLabel }: { url: string; copyLabel: string; copiedLabel: string }) {
  const [copied, setCopied] = useState(false)

  return (
    <div className="min-w-0">
      <div dir="ltr" className="flex h-10 items-center gap-2 rounded-md border bg-white px-3 text-sm">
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
      {copied && <p className="mt-1 text-xs text-emerald-700">{copiedLabel}</p>}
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

const LINK_TYPES = ['ad', 'organic', 'unspecified'] as const

function SourceLinks({
  links,
  sourceName,
  copy,
  onOpenLink,
}: {
  links: VisitSourceLink[]
  sourceName: string
  copy: CampaignPerformanceCopy
  onOpenLink: (link: VisitSourceLink, sourceName: string) => void
}) {
  const groups = LINK_TYPES
    .map((type) => ({ type, links: links.filter((link) => link.visit_type === type) }))
    .filter((group) => group.links.length > 0)

  return (
    <div className="space-y-3 py-2">
      {groups.map((group) => (
        <div key={group.type} className="space-y-2">
          <p className="text-sm font-semibold">{copy.visitType}: {typeLabel(group.type, copy)}</p>
          {group.links.map((link) => (
            <SourceLinkRow
              key={`${group.type}-${link.entry_url}`}
              link={link}
              sourceName={sourceName}
              copy={copy}
              onOpenLink={onOpenLink}
            />
          ))}
        </div>
      ))}
    </div>
  )
}

function SourceLinkRow({
  link,
  sourceName,
  copy,
  onOpenLink,
}: {
  link: VisitSourceLink
  sourceName: string
  copy: CampaignPerformanceCopy
  onOpenLink: (link: VisitSourceLink, sourceName: string) => void
}) {
  const [copied, setCopied] = useState(false)

  return (
    <div className="flex flex-col gap-2 rounded-xl border bg-white px-3 py-2 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0">
        {link.name ? <p className="truncate text-sm font-semibold">{link.name}</p> : null}
        <p dir="ltr" className="truncate text-start text-sm">{displayUrl(link.entry_url)}</p>
        <p className="text-xs text-[var(--color-muted-foreground)]">
          {formatNumber(link.unique_visitors)} {copy.uniqueVisitorShort} · {formatNumber(link.buyers)} {copy.buyerShort} · {formatCurrency(link.sales)}
        </p>
      </div>
      <div className="flex shrink-0 items-center gap-2">
        <button
          type="button"
          className="rounded-md border bg-[var(--color-muted)]/60 px-2 py-1 text-[11px] font-medium hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]"
          onClick={() => onOpenLink(link, sourceName)}
        >
          {copy.behaviorTitle}
        </button>
        <button
          type="button"
          className="cursor-pointer rounded-md border p-1.5"
          aria-label={copy.copyUrl}
          onClick={() => {
            navigator.clipboard.writeText(link.entry_url).then(() => {
              setCopied(true)
              window.setTimeout(() => setCopied(false), 1500)
            }).catch(() => setCopied(false))
          }}
        >
          <Copy className="size-4 text-[var(--color-muted-foreground)]" />
        </button>
        {copied ? <span className="text-xs text-emerald-700">{copy.copied}</span> : null}
      </div>
    </div>
  )
}

function findSourceLink(row: CampaignRow | undefined, variant: string, type: string, sourceName: string) {
  if (!row || !variant) return null
  const source = (row.sources ?? []).find((item) => (item.name ?? '') === sourceName)
  return source?.links?.find((link) => link.entry_url === variant && link.visit_type === type) ?? null
}

function linkSlice(link: VisitSourceLink) {
  return {
    visits: link.visits,
    stayed_10s: link.stayed_10s ?? 0,
    scroll_50: link.scroll_50 ?? 0,
    whatsapp_clicks: link.whatsapp_clicks ?? 0,
    add_to_cart: link.add_to_cart ?? 0,
    checkout_reached: link.checkout_reached ?? 0,
    orders_same_session: link.orders_same_session ?? 0,
    orders_30_days: link.orders_30_days ?? 0,
    engaged_count: link.engaged_count ?? 0,
  }
}
