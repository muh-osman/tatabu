import { Fragment, useMemo, useState } from 'react'
import type { ProductChartPoint, ProductReport as ProductReportData } from '@/lib/api'
import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { InfoTip } from '@/components/InfoTip'
import { cn, formatNumber, formatPercent, formatProductPrice } from '@/lib/utils'
import type { PublicLang } from '@/lib/publicLang'

const RANGES = [7, 30, 90, 180, 365] as const
type RangeDays = (typeof RANGES)[number]
type ChartMetric = keyof ProductsCopy['chartMetrics']
const FUNNEL_COLORS = ['#00a6e8', '#2879f5', '#6558f5', '#00b5a8', '#f59b00', '#f56b00', '#f91b58', '#00a63c']

export function ProductReport({
  report,
  copy,
  onBack,
}: {
  report: ProductReportData
  copy: ProductsCopy
  lang?: PublicLang
  onBack: () => void
}) {
  const [metric, setMetric] = useState<ChartMetric>('unique_visitors')
  const [days, setDays] = useState<RangeDays>(30)
  const [openSource, setOpenSource] = useState<string | null>(null)
  const [view, setView] = useState<'sources' | 'behavior'>('behavior')
  const product = report.product
  const points = useMemo(() => report.chart.slice(-days), [report.chart, days])
  const visits = report.behavior.visits ?? 0
  const engaged = report.behavior.engaged_count ?? 0
  const bounced = report.behavior.bounce_count ?? Math.max(0, visits - engaged)

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-white px-4 py-3">
        <div>
          <h2 className="text-base font-semibold">{product.name || copy.unnamedProduct}</h2>
          {product.price != null ? (
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{formatProductPrice(product.price, product.currency)}</p>
          ) : null}
        </div>
        <Button variant="outline" size="sm" onClick={onBack}>{copy.backToProducts}</Button>
      </div>

      {sharedCards(product.matches, copy).length > 0 ? (
        <section className="rounded-2xl border bg-white p-4">
          <h3 className="text-sm font-semibold">{copy.sharedCardsTitle}</h3>
          <div className="mt-3 flex flex-wrap gap-2">
            {sharedCards(product.matches, copy).map((label) => (
              <span key={label} className="rounded-full bg-[var(--color-muted)] px-3 py-1 text-xs font-medium">{label}</span>
            ))}
          </div>
        </section>
      ) : null}

      <section className="rounded-2xl border bg-white p-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h3 className="font-semibold">{copy.chartTitle}</h3>
          <div className="flex gap-2">
            <Select className="h-9 w-40" value={metric} onChange={(event) => setMetric(event.target.value as ChartMetric)}>
              {Object.entries(copy.chartMetrics).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
            </Select>
            <Select className="h-9 w-40" value={days} onChange={(event) => setDays(Number(event.target.value) as RangeDays)}>
              {RANGES.map((range) => <option key={range} value={range}>{copy.ranges[range]}</option>)}
            </Select>
          </div>
        </div>
        <Chart points={points} metric={metric} empty={copy.noChart} />
      </section>

      <div className="inline-flex rounded-full bg-[var(--color-muted)] p-1 text-sm">
        <button
          type="button"
          className={cn('rounded-full px-4 py-1.5', view === 'sources' ? 'bg-white font-semibold shadow-sm' : 'text-[var(--color-muted-foreground)]')}
          onClick={() => setView('sources')}
        >
          {copy.sourcesTitle}
        </button>
        <button
          type="button"
          className={cn('rounded-full px-4 py-1.5', view === 'behavior' ? 'bg-white font-semibold shadow-sm' : 'text-[var(--color-muted-foreground)]')}
          onClick={() => setView('behavior')}
        >
          {copy.behaviorTitle}
        </button>
      </div>

      {view === 'sources' ? (
        <Card>
          <CardContent className="overflow-x-auto px-2 py-2 sm:px-4">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{copy.source}</TableHead>
                  <TableHead className="text-end">{copy.visitors}</TableHead>
                  <TableHead className="text-end">{copy.buyers}</TableHead>
                  <TableHead className="text-end">{copy.sales}</TableHead>
                  <TableHead className="text-end">{copy.conversion}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {report.sources.length === 0 ? (
                  <TableRow><TableCell colSpan={5}>—</TableCell></TableRow>
                ) : report.sources.map((source) => {
                  const key = source.source ?? ''
                  const open = openSource === key
                  const links = source.links ?? []
                  return (
                    <Fragment key={key || 'unknown'}>
                      <TableRow>
                        <TableCell>
                          <button type="button" className="font-medium" onClick={() => setOpenSource(open ? null : key)}>
                            {source.source || copy.unknownSource} {links.length > 0 || source.children.length > 0 ? (open ? '▴' : '▾') : ''}
                          </button>
                        </TableCell>
                        <TableCell className="text-end tabular-nums">{formatNumber(source.unique_visitors)}</TableCell>
                        <TableCell className="text-end tabular-nums">{formatNumber(source.buyers)}</TableCell>
                        <TableCell className="text-end tabular-nums">{formatProductPrice(source.sales, product.currency)}</TableCell>
                        <TableCell className="text-end tabular-nums">{formatPercent(source.conversion_rate, 0)}</TableCell>
                      </TableRow>
                      {open ? (links.length > 0 ? links : source.children.map((child) => ({
                        id: child.name,
                        entry_url: child.name,
                        name: childLabel(child.name, copy),
                        visit_type: child.name,
                        unique_visitors: child.unique_visitors,
                        visits: child.visits,
                        buyers: child.buyers,
                        conversion_rate: child.conversion_rate,
                        sales: child.sales,
                      }))).map((link) => (
                        <TableRow key={`${key}-${link.id ?? `${link.visit_type ?? ''}-${link.entry_url}`}`}>
                          <TableCell className="ps-8 text-[var(--color-muted-foreground)]">
                            <span dir="ltr" className="break-all">{link.name || link.entry_url}</span>
                          </TableCell>
                          <TableCell className="text-end tabular-nums">{formatNumber(link.unique_visitors)}</TableCell>
                          <TableCell className="text-end tabular-nums">{formatNumber(link.buyers)}</TableCell>
                          <TableCell className="text-end tabular-nums">{formatProductPrice(link.sales, product.currency)}</TableCell>
                          <TableCell className="text-end tabular-nums">{formatPercent(link.conversion_rate, 0)}</TableCell>
                        </TableRow>
                      )) : null}
                    </Fragment>
                  )
                })}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      ) : (
        <Card>
          <CardContent className="space-y-5 px-4 py-5 sm:px-6">
            <div className="grid gap-3 sm:grid-cols-2">
              <RateCard
                label={copy.engagedRate}
                value={formatPercent(report.behavior.engaged_rate, 0)}
                count={`${formatNumber(engaged)} ${copy.engagedVisits}`}
                width={visits > 0 ? (engaged / visits) * 100 : 0}
                benefit={copy.engagedBenefit}
                infoLabel={`${copy.infoAria} ${copy.engagedRate}`}
                tone="engaged"
              />
              <RateCard
                label={copy.bounceRate}
                value={formatPercent(report.behavior.bounce_rate, 0)}
                count={`${formatNumber(bounced)} ${copy.bounceVisits}`}
                width={visits > 0 ? (bounced / visits) * 100 : 0}
                benefit={copy.bounceBenefit}
                infoLabel={`${copy.infoAria} ${copy.bounceRate}`}
                tone="bounce"
              />
            </div>
            <div className="space-y-2">
              {(report.behavior.funnel?.steps ?? report.behavior.steps).map((step, index) => {
                const unavailable = step.ready === false || step.count == null
                const stageRate = unavailable ? 0 : (step.rate ?? 0)
                return (
                  <div key={step.key} className="grid grid-cols-[4.5rem_minmax(0,1fr)] items-center gap-3 sm:grid-cols-[7.5rem_minmax(0,1fr)]">
                    <div className="flex h-11 items-center justify-center">
                      <div
                        className="grid h-8 min-w-11 place-items-center rounded-md text-[11px] font-semibold"
                        style={{
                          width: `${Math.max((step.count ?? 0) === 0 ? 42 : 52, Math.min(100, stageRate))}%`,
                          background: (step.count ?? 0) === 0 ? '#e8edf2' : FUNNEL_COLORS[index % FUNNEL_COLORS.length],
                          color: (step.count ?? 0) === 0 ? '#596575' : '#fff',
                        }}
                      >
                        <span dir="ltr">{formatPercent(stageRate, 0)}</span>
                      </div>
                    </div>
                    <div className="flex h-11 items-center justify-between gap-3 rounded-lg border bg-white px-3 text-sm">
                      <span className="min-w-0">{copy.steps[step.key as keyof typeof copy.steps] ?? step.key}</span>
                      <span className="shrink-0 font-semibold tabular-nums">{unavailable ? '—' : formatNumber(step.count)}</span>
                    </div>
                  </div>
                )
              })}
            </div>
          </CardContent>
        </Card>
      )}
    </div>
  )
}

function Chart({ points, metric, empty }: { points: ProductChartPoint[]; metric: ChartMetric; empty: string }) {
  const values = points.map((point) => Number(point[metric] ?? 0))
  const active = values.some((value) => value > 0)
  if (!active) return <p className="mt-6 text-sm text-[var(--color-muted-foreground)]">{empty}</p>
  const max = Math.max(...values, 1)
  const labelEvery = points.length > 31 ? 7 : points.length > 14 ? 2 : 1

  return (
    <div className="mt-4 flex h-52 items-end gap-1 overflow-x-auto">
      {points.map((point, index) => {
        const raw = point[metric]
        const missing = raw == null
        const value = missing ? 0 : Number(raw)
        const height = missing ? 8 : Math.max(8, Math.round((value / max) * 140))
        return (
          <div key={point.date} className="flex min-w-10 flex-1 flex-col items-center gap-1">
            <span className="text-[11px] font-semibold tabular-nums">{missing ? '—' : formatNumber(value)}</span>
            <div className="flex h-36 w-full items-end justify-center">
              <div className="w-6 rounded-t-md bg-[var(--color-primary)]" style={{ height }} />
            </div>
            <span className="text-[10px] text-[var(--color-muted-foreground)]">{index % labelEvery === 0 || index === points.length - 1 ? point.date.slice(5) : ''}</span>
          </div>
        )
      })}
    </div>
  )
}

function sharedCards(matches: string[] | undefined, copy: ProductsCopy) {
  return (matches ?? [])
    .filter((key) => key !== 'categories' && key in copy.cards)
    .map((key) => copy.cards[key as keyof typeof copy.cards].label)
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

function childLabel(name: string, copy: ProductsCopy) {
  if (name === 'ad') return copy.visitAd
  if (name === 'organic') return copy.visitOrganic
  if (name === 'unspecified') return copy.visitUnspecified
  return name
}
