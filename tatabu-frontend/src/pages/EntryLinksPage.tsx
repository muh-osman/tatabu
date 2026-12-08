import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { CalendarDays, ExternalLink, Settings2 } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { api, getSelectedStoreId, type CampaignRow, type EntryLinksSummary } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import {
  cn,
  displayUrl,
  formatNumber,
  formatPercent,
  formatRelativeAgo,
  urlCellClass,
} from '@/lib/utils'
import { getCommonCopy, type CommonCopy } from '@/lib/i18n/appCopy'
import { getEntryLinksCopy, type EntryLinksCopy } from '@/lib/i18n/entryLinksCopy'
import { usePublicLang, type PublicLang } from '@/lib/publicLang'

const ALL_TIME_FROM = '2000-01-01'
const PAGE_SIZE = 20

function getPresets(common: CommonCopy, copy: EntryLinksCopy) {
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

function getCardOptions(copy: EntryLinksCopy) {
  return [
    { key: 'link_count', label: copy.cardLinkCount },
    { key: 'total_visits', label: copy.cardTotalVisits },
    { key: 'total_add_to_cart', label: copy.cardTotalAddToCart },
    { key: 'total_orders', label: copy.cardTotalOrders },
    { key: 'conversion_rate', label: copy.cardConversionRate },
    { key: 'engaged_rate', label: copy.cardEngagedRate },
    { key: 'bounce_rate', label: copy.cardBounceRate },
    { key: 'stayed_10s_rate', label: copy.cardStayed10s },
    { key: 'scroll_50_rate', label: copy.cardScroll50 },
    { key: 'whatsapp_rate', label: copy.cardWhatsapp },
    { key: 'checkout_rate', label: copy.cardCheckout },
    { key: 'orders_same_session_rate', label: copy.cardOrdersSameSession },
  ]
}

function getColumnOptions(copy: EntryLinksCopy) {
  return [
    { key: 'visits', label: copy.colVisits },
    { key: 'engaged_rate', label: copy.colEngagedRate },
    { key: 'orders', label: copy.colOrders },
    { key: 'last_visit', label: copy.colLastVisit },
    { key: 'conversion_rate', label: copy.colConversionRate },
    { key: 'bounce_rate', label: copy.colBounceRate },
    { key: 'stayed_10s', label: copy.colStayed10s },
    { key: 'scroll_50', label: copy.colScroll50 },
    { key: 'add_to_cart', label: copy.colAddToCart },
    { key: 'whatsapp', label: copy.colWhatsapp },
    { key: 'checkout', label: copy.colCheckout },
  ]
}

const DEFAULT_CARDS = ['link_count', 'total_visits', 'total_add_to_cart', 'total_orders']
const DEFAULT_COLUMNS = ['visits', 'engaged_rate', 'orders', 'last_visit']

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

function prefsKey(name: string) {
  return `tatabu_entry_${name}_${getSelectedStoreId() ?? 'default'}`
}

function readPrefs(name: string, fallback: string[]): string[] {
  try {
    const raw = localStorage.getItem(prefsKey(name))
    if (!raw) return fallback
    const parsed = JSON.parse(raw) as string[]
    return Array.isArray(parsed) && parsed.length ? parsed : fallback
  } catch {
    return fallback
  }
}

function writePrefs(name: string, value: string[]) {
  localStorage.setItem(prefsKey(name), JSON.stringify(value))
}

export function EntryLinksPage() {
  const { lang } = usePublicLang()
  const common = getCommonCopy(lang)
  const copy = getEntryLinksCopy(lang)
  const presets = getPresets(common, copy)
  const cardOptions = getCardOptions(copy)
  const columnOptions = getColumnOptions(copy)
  const [preset, setPreset] = useState('30days')
  const [from, setFrom] = useState(format(subDays(new Date(), 30), 'yyyy-MM-dd'))
  const [to, setTo] = useState(format(new Date(), 'yyyy-MM-dd'))
  const [sortBy, setSortBy] = useState('visits')
  const [minVisits, setMinVisits] = useState(0)
  const [offset, setOffset] = useState(0)
  const [rows, setRows] = useState<CampaignRow[]>([])
  const [cards, setCards] = useState<string[]>(() => readPrefs('cards', DEFAULT_CARDS))
  const [columns, setColumns] = useState<string[]>(() => readPrefs('columns', DEFAULT_COLUMNS))
  const [showCardPicker, setShowCardPicker] = useState(false)
  const [showColumnPicker, setShowColumnPicker] = useState(false)

  const storeId = getSelectedStoreId()
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  const query = useQuery({
    queryKey: ['entry-links', storeId, range, sortBy, minVisits, offset],
    queryFn: () =>
      api.entryLinks({
        from: range.from,
        to: range.to,
        sort_by: sortBy,
        sort_dir: 'desc',
        limit: PAGE_SIZE,
        offset,
        min_visits: minVisits,
      }),
  })

  useEffect(() => {
    setOffset(0)
    setRows([])
  }, [storeId])

  useEffect(() => {
    const data = query.data?.data ?? []
    setRows((prev) => (offset === 0 ? data : [...prev, ...data]))
  }, [query.data, offset])

  function resetList(next: () => void) {
    setOffset(0)
    setRows([])
    next()
  }

  function toggleCard(key: string) {
    setCards((prev) => {
      const selected = prev.includes(key)
      const next = selected ? prev.filter((item) => item !== key) : prev.length < 4 ? [...prev, key] : prev
      writePrefs('cards', next)
      return next
    })
  }

  function toggleColumn(key: string) {
    setColumns((prev) => {
      const next = prev.includes(key) ? prev.filter((item) => item !== key) : [...prev, key]
      const saved = next.length ? next : DEFAULT_COLUMNS
      writePrefs('columns', saved)
      return saved
    })
  }

  const summary = query.data?.summary
  const maxVisits = Math.max(1, ...rows.map((row) => row.visits))

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{copy.title}</h1>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
          {copy.subtitle}
        </p>
      </div>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div className="space-y-2">
          <Label>{common.period}</Label>
          <div className="relative">
            <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
            <Select className="ps-9" value={preset} onChange={(e) => resetList(() => setPreset(e.target.value))}>
              {presets.map((item) => (
                <option key={item.value} value={item.value}>{item.label}</option>
              ))}
            </Select>
          </div>
        </div>
        {preset === 'custom' && (
          <>
            <div className="space-y-2">
              <Label>{common.from}</Label>
              <Input type="date" value={from} onChange={(e) => resetList(() => setFrom(e.target.value))} />
            </div>
            <div className="space-y-2">
              <Label>{common.to}</Label>
              <Input type="date" value={to} onChange={(e) => resetList(() => setTo(e.target.value))} />
            </div>
          </>
        )}
        <div className="space-y-2">
          <Label>{copy.showLinksThatAchieved}</Label>
          <Select value={String(minVisits)} onChange={(e) => resetList(() => setMinVisits(Number(e.target.value)))}>
            <option value="0">{copy.allLinks}</option>
            <option value="5">{copy.moreThan5}</option>
            <option value="50">{copy.moreThan50}</option>
            <option value="100">{copy.moreThan100}</option>
          </Select>
        </div>
        <div className="space-y-2">
          <Label>{copy.sortBy}</Label>
          <Select value={sortBy} onChange={(e) => resetList(() => setSortBy(e.target.value))}>
            <option value="visits">{copy.sortVisits}</option>
            <option value="orders">{copy.sortOrders}</option>
            <option value="conversion_rate">{copy.sortConversion}</option>
            <option value="engaged_rate">{copy.sortEngaged}</option>
            <option value="last_visit_at">{copy.sortLatest}</option>
          </Select>
        </div>
      </div>

      <div className="space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <button
            type="button"
            className="inline-flex items-center gap-2 text-sm font-medium text-[var(--color-primary)]"
            onClick={() => setShowCardPicker((open) => !open)}
          >
            <Settings2 className="size-4" />
            {copy.customizeCards}
            <span className="text-xs text-[var(--color-muted-foreground)]">{copy.pick4Cards}</span>
          </button>
        </div>
        {showCardPicker && (
          <div className="flex flex-wrap gap-2 rounded-xl border bg-white p-3">
            {cardOptions.map((option) => (
              <button
                key={option.key}
                type="button"
                onClick={() => toggleCard(option.key)}
                className={cn(
                  'rounded-full border px-3 py-1 text-xs',
                  cards.includes(option.key) ? 'bg-[var(--color-primary)] text-white' : 'bg-white'
                )}
              >
                {option.label}
              </button>
            ))}
          </div>
        )}
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {cards.slice(0, 4).map((key) => (
            <SummaryCard key={key} metricKey={key} summary={summary} lang={lang} />
          ))}
        </div>
      </div>

      <Card className="min-w-0 overflow-hidden">
        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <CardTitle>{copy.tableTitle}</CardTitle>
          <button
            type="button"
            className="inline-flex items-center gap-2 text-sm font-medium text-[var(--color-primary)]"
            onClick={() => setShowColumnPicker((open) => !open)}
          >
            <Settings2 className="size-4" />
            {copy.customizeColumns}
            <span className="text-xs text-[var(--color-muted-foreground)]">
              {copy.displayed} ({formatNumber(columns.length + 1)})
            </span>
          </button>
        </CardHeader>
        <CardContent className="px-3 sm:px-6">
          {showColumnPicker && (
            <div className="mb-4 flex flex-wrap gap-2 rounded-xl border p-3">
              {columnOptions.map((option) => (
                <button
                  key={option.key}
                  type="button"
                  onClick={() => toggleColumn(option.key)}
                  className={cn(
                    'rounded-full border px-3 py-1 text-xs',
                    columns.includes(option.key) ? 'bg-[var(--color-primary)] text-white' : 'bg-white'
                  )}
                >
                  {option.label}
                </button>
              ))}
            </div>
          )}

          {query.isLoading && rows.length === 0 ? (
            <p>{common.loading}</p>
          ) : query.isError ? (
            <p className="text-sm text-red-600">
              {query.error instanceof Error ? query.error.message : copy.loadFailed}
            </p>
          ) : (
            <>
              <div className="-mx-3 overflow-x-auto sm:mx-0">
                <Table className="min-w-[720px]">
                  <TableHeader>
                    <TableRow>
                      <TableHead className="min-w-[12rem] sm:min-w-[16rem]">{copy.colEntryLink}</TableHead>
                      {columns.map((key) => (
                        <TableHead key={key} className="whitespace-nowrap">
                          {columnOptions.find((item) => item.key === key)?.label}
                        </TableHead>
                      ))}
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {rows.map((row) => (
                      <TableRow key={row.entry_url}>
                        <TableCell className={urlCellClass}>
                          <a
                            href={row.entry_url}
                            target="_blank"
                            rel="noreferrer"
                            dir="ltr"
                            className="inline-flex max-w-full items-start gap-2 text-left"
                          >
                            <span className="break-all whitespace-normal">{displayUrl(row.entry_url)}</span>
                            <ExternalLink className="mt-0.5 size-3 shrink-0 text-[var(--color-muted-foreground)]" />
                          </a>
                        </TableCell>
                        {columns.map((key) => (
                          <TableCell key={key} className="whitespace-nowrap">
                            {renderColumn(row, key, maxVisits, lang)}
                          </TableCell>
                        ))}
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>

              <div className="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-sm text-[var(--color-muted-foreground)]">
                  {copy.showing} {formatNumber(rows.length)} {copy.outOf} {formatNumber(query.data?.total ?? rows.length)} {copy.linkWord}
                </p>
                {query.data?.has_more && (
                  <Button variant="outline" className="w-full sm:w-auto" onClick={() => setOffset((value) => value + PAGE_SIZE)}>
                    {copy.showAllLinks}
                  </Button>
                )}
              </div>
            </>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

function SummaryCard({ metricKey, summary, lang }: { metricKey: string; summary?: EntryLinksSummary; lang: PublicLang }) {
  const copy = getEntryLinksCopy(lang)
  const option = getCardOptions(copy).find((item) => item.key === metricKey)
  const value = cardValue(metricKey, copy, summary)

  return (
    <Card>
      <CardContent className="pt-6">
        <p className="text-sm text-[var(--color-muted-foreground)]">{option?.label}</p>
        <p className="mt-2 text-3xl font-bold">{value.primary}</p>
        {value.secondary && (
          <p className="mt-1 text-xs text-[var(--color-muted-foreground)]">{value.secondary}</p>
        )}
      </CardContent>
    </Card>
  )
}

function cardValue(key: string, copy: EntryLinksCopy, summary?: EntryLinksSummary): { primary: string; secondary?: string } {
  if (!summary) return { primary: '—' }

  switch (key) {
    case 'link_count':
      return { primary: formatNumber(summary.link_count) }
    case 'total_visits':
      return { primary: formatNumber(summary.total_visits) }
    case 'total_orders':
      return { primary: formatNumber(summary.total_orders) }
    case 'total_add_to_cart':
      return { primary: formatPercent(summary.add_to_cart_rate), secondary: `${formatNumber(summary.total_add_to_cart)} ${copy.addUnit}` }
    case 'conversion_rate':
      return { primary: formatPercent(summary.conversion_rate), secondary: `${formatNumber(summary.total_orders)} ${copy.orderUnit}` }
    case 'engaged_rate':
      return { primary: formatPercent(summary.engaged_rate), secondary: `${formatNumber(summary.total_engaged)} ${copy.visitUnit}` }
    case 'bounce_rate':
      return { primary: formatPercent(summary.bounce_rate), secondary: `${formatNumber(summary.total_bounce)} ${copy.visitUnit}` }
    case 'stayed_10s_rate':
      return { primary: formatPercent(summary.stayed_10s_rate), secondary: `${formatNumber(summary.total_stayed_10s)} ${copy.visitUnit}` }
    case 'scroll_50_rate':
      return { primary: formatPercent(summary.scroll_50_rate), secondary: `${formatNumber(summary.total_scroll_50)} ${copy.visitUnit}` }
    case 'whatsapp_rate':
      return { primary: formatPercent(summary.whatsapp_rate), secondary: `${formatNumber(summary.total_whatsapp)} ${copy.visitUnit}` }
    case 'checkout_rate':
      return { primary: formatPercent(summary.checkout_rate), secondary: `${formatNumber(summary.total_checkout)} ${copy.visitUnit}` }
    case 'orders_same_session_rate':
      return { primary: formatPercent(summary.orders_same_session_rate), secondary: `${formatNumber(summary.total_orders_same_session)} ${copy.orderUnit}` }
    default:
      return { primary: '—' }
  }
}

function renderColumn(row: CampaignRow, key: string, maxVisits: number, lang: PublicLang) {
  const copy = getEntryLinksCopy(lang)
  if (key === 'visits') {
    return (
      <div className="min-w-[90px]">
        <p className="font-semibold">{formatNumber(row.visits)}</p>
        <div className="mt-1 h-1.5 rounded-full bg-[var(--color-muted)]">
          <div
            className="h-1.5 rounded-full bg-[var(--color-primary)]"
            style={{ width: `${Math.max(6, (row.visits / maxVisits) * 100)}%` }}
          />
        </div>
      </div>
    )
  }
  if (key === 'orders') return formatNumber(row.orders)
  if (key === 'last_visit') return formatRelativeAgo(row.last_visit_at, lang)
  if (key === 'conversion_rate') return <RateCount rate={row.conversion_rate} count={row.orders} unit={copy.orderUnit} />
  if (key === 'engaged_rate') return <RateCount rate={row.engaged_rate} count={row.engaged_count} unit={copy.visitUnit} />
  if (key === 'bounce_rate') return <RateCount rate={row.bounce_rate} count={row.bounce_count} unit={copy.visitUnit} />
  if (key === 'stayed_10s') return <RateCount rate={row.stayed_10s_rate} count={row.stayed_10s} unit={copy.visitUnit} />
  if (key === 'scroll_50') return <RateCount rate={row.scroll_50_rate} count={row.scroll_50} unit={copy.visitUnit} />
  if (key === 'add_to_cart') return <RateCount rate={row.add_to_cart_rate} count={row.add_to_cart} unit={copy.visitUnit} />
  if (key === 'whatsapp') return <RateCount rate={row.whatsapp_rate} count={row.whatsapp_clicks} unit={copy.visitUnit} />
  if (key === 'checkout') return <RateCount rate={row.checkout_rate} count={row.checkout_reached} unit={copy.visitUnit} />
  return '—'
}

function RateCount({ rate, count, unit }: { rate?: number; count?: number; unit: string }) {
  return (
    <div>
      <p className="font-semibold">{formatPercent(rate)}</p>
      <p className="text-xs text-[var(--color-muted-foreground)]">{formatNumber(count)} {unit}</p>
    </div>
  )
}
