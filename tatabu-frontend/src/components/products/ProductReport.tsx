import { Fragment, useMemo, useState } from 'react'
import type { ProductChartPoint, ProductReport as ProductReportData } from '@/lib/api'
import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { METRIC_CARDS } from '@/lib/productInsights'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatCurrency, formatDate, formatNumber, formatPercent } from '@/lib/utils'

const RANGES = [7, 30, 90, 180, 365] as const
type RangeDays = (typeof RANGES)[number]
type ChartMetric = keyof ProductsCopy['chartMetrics']

export function ProductReport({
  report,
  copy,
  onBack,
}: {
  report: ProductReportData
  copy: ProductsCopy
  onBack: () => void
}) {
  const [metric, setMetric] = useState<ChartMetric>('quantity_sold')
  const [days, setDays] = useState<RangeDays>(180)
  const [openSource, setOpenSource] = useState<string | null>(null)
  const product = report.product
  const points = useMemo(() => report.chart.slice(-days), [report.chart, days])
  const opportunities = product.matches.filter((card) => !METRIC_CARDS.has(card))

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <Button variant="outline" size="sm" onClick={onBack}>{copy.backToProducts}</Button>
        <h2 className="text-lg font-bold">{product.name || copy.unnamedProduct}</h2>
      </div>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <Metric label={copy.columns.inventory_quantity} value={stockLabel(product.inventory_quantity, product.inventory_infinite, copy)} />
        <Metric label={copy.columns.quantity_sold} value={formatNumber(product.quantity_sold)} />
        <Metric label={copy.columns.price} value={formatCurrency(product.price)} />
        <Metric label={copy.columns.last_purchase_at} value={formatDate(product.last_purchase_at)} />
        <Metric label={copy.columns.published} value={product.published ? copy.visible : copy.hidden} />
        <Metric label={copy.soldWindow} value={formatNumber(product.sold_window)} />
      </div>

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

      <section className="rounded-2xl border bg-white p-4">
        <h3 className="mb-3 font-semibold">{copy.sourcesTitle}</h3>
        <div className="overflow-x-auto">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{copy.source}</TableHead>
                <TableHead>{copy.visitors}</TableHead>
                <TableHead>{copy.visits}</TableHead>
                <TableHead>{copy.buyers}</TableHead>
                <TableHead>{copy.conversion}</TableHead>
                <TableHead>{copy.sales}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {report.sources.length === 0 ? (
                <TableRow><TableCell colSpan={6}>—</TableCell></TableRow>
              ) : report.sources.map((source) => {
                const key = source.source ?? ''
                const open = openSource === key
                return (
                  <Fragment key={key || 'unknown'}>
                    <TableRow>
                      <TableCell>
                        <button type="button" className="font-medium" onClick={() => setOpenSource(open ? null : key)}>
                          {source.source || copy.unknownSource} {source.children.length > 0 ? (open ? '▴' : '▾') : ''}
                        </button>
                      </TableCell>
                      <TableCell>{formatNumber(source.unique_visitors)}</TableCell>
                      <TableCell>{formatNumber(source.visits)}</TableCell>
                      <TableCell>{formatNumber(source.buyers)}</TableCell>
                      <TableCell>{formatPercent(source.conversion_rate, 0)}</TableCell>
                      <TableCell>{formatCurrency(source.sales)}</TableCell>
                    </TableRow>
                    {open ? source.children.map((child) => (
                      <TableRow key={`${key}-${child.name}`}>
                        <TableCell className="ps-8 text-[var(--color-muted-foreground)]">{childLabel(child.name, copy)}</TableCell>
                        <TableCell>{formatNumber(child.unique_visitors)}</TableCell>
                        <TableCell>{formatNumber(child.visits)}</TableCell>
                        <TableCell>{formatNumber(child.buyers)}</TableCell>
                        <TableCell>{formatPercent(child.conversion_rate, 0)}</TableCell>
                        <TableCell>{formatCurrency(child.sales)}</TableCell>
                      </TableRow>
                    )) : null}
                  </Fragment>
                )
              })}
            </TableBody>
          </Table>
        </div>
      </section>

      <section className="rounded-2xl border bg-white p-4">
        <h3 className="font-semibold">{copy.behaviorTitle}</h3>
        <div className="mt-3 grid gap-3 sm:grid-cols-2">
          <Metric label={copy.bounceRate} value={formatPercent(report.behavior.bounce_rate, 0)} />
          <Metric label={copy.engagedRate} value={formatPercent(report.behavior.engaged_rate, 0)} />
        </div>
        <div className="mt-4 space-y-3">
          {report.behavior.steps.map((step) => (
            <div key={step.key}>
              <div className="mb-1 flex justify-between text-sm">
                <span>{copy.steps[step.key as keyof typeof copy.steps] ?? step.key}</span>
                <span>{formatNumber(step.count)}{step.rate == null ? '' : ` · ${formatPercent(step.rate, 0)}`}</span>
              </div>
              <div className="h-2 rounded-full bg-[var(--color-muted)]">
                <div className="h-2 rounded-full bg-[var(--color-primary)]" style={{ width: `${Math.min(100, step.rate ?? 0)}%` }} />
              </div>
            </div>
          ))}
        </div>
      </section>

      <section className="rounded-2xl border bg-white p-4">
        <h3 className="font-semibold">{copy.opportunitiesTitle}</h3>
        {opportunities.length === 0 ? (
          <p className="mt-2 text-sm text-[var(--color-muted-foreground)]">{copy.noOpportunities}</p>
        ) : (
          <ul className="mt-3 space-y-2">
            {opportunities.map((card) => {
              const meta = copy.cards[card as keyof typeof copy.cards]
              if (!meta) return null
              return (
                <li key={card} className="rounded-xl border px-3 py-2">
                  <p className="font-medium">{meta.label}</p>
                  <p className="text-sm text-[var(--color-muted-foreground)]">{meta.help}</p>
                </li>
              )
            })}
          </ul>
        )}
      </section>
    </div>
  )
}

function Chart({ points, metric, empty }: { points: ProductChartPoint[]; metric: ChartMetric; empty: string }) {
  const values = points.map((point) => Number(point[metric] ?? 0))
  const active = values.some((value) => value > 0)
  if (!active) return <p className="mt-6 text-sm text-[var(--color-muted-foreground)]">{empty}</p>
  const max = Math.max(...values, 1)
  const width = 640
  const height = 160
  const step = points.length > 1 ? width / (points.length - 1) : width
  const line = values.map((value, index) => {
    const x = index * step
    const y = height - 12 - (value / max) * (height - 24)
    return `${index === 0 ? 'M' : 'L'} ${x} ${y}`
  }).join(' ')

  return (
    <svg viewBox={`0 0 ${width} ${height}`} className="mt-4 h-44 w-full" role="img">
      <path d={line} fill="none" stroke="currentColor" strokeWidth="2" className="text-[var(--color-primary)]" />
    </svg>
  )
}

function Metric({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-xl border bg-white px-3 py-2">
      <p className="text-xs text-[var(--color-muted-foreground)]">{label}</p>
      <p className="mt-1 font-semibold">{value}</p>
    </div>
  )
}

function stockLabel(quantity: number | null, infinite: boolean, copy: ProductsCopy) {
  if (infinite) return copy.unlimited
  if (quantity == null) return '—'
  if (quantity === 0) return copy.outOfStock
  return formatNumber(quantity)
}

function childLabel(name: string, copy: ProductsCopy) {
  if (name === 'ad') return copy.visitAd
  if (name === 'organic') return copy.visitOrganic
  if (name === 'unspecified') return copy.visitUnspecified
  return name
}
