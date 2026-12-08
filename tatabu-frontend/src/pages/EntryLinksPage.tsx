import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { CalendarDays, Search, Settings2 } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { analyticsPrefix, api, getSelectedStoreId, type CampaignRow, type EntryLinksSummary } from '@/lib/api'
import { getCommonCopy, type CommonCopy } from '@/lib/i18n/appCopy'
import { getEntryLinksCopy, type EntryLinksCopy } from '@/lib/i18n/entryLinksCopy'
import { usePublicLang, type PublicLang } from '@/lib/publicLang'
import { cn, formatCurrency, formatNumber, formatPercent, formatRelativeAgo } from '@/lib/utils'

const ALL_TIME_FROM = '2000-01-01'
const CARD_KEYS = [
  'link_count',
  'unique_visitors',
  'bounce_rate',
  'engaged_rate',
  'stayed_10s',
  'scroll_50',
  'add_to_cart',
  'whatsapp',
  'checkout',
  'buyers',
  'orders_same_session',
  'orders_30_days',
  'total_sales',
  'conversion_rate',
]
const COLUMN_KEYS = [
  'unique_visitors',
  'bounce_rate',
  'engaged_rate',
  'stayed_10s',
  'scroll_50',
  'add_to_cart',
  'whatsapp',
  'checkout',
  'buyers',
  'orders_same_session',
  'orders_30_days',
  'sales',
  'conversion_rate',
  'last_visit',
]
const DEFAULT_CARDS = ['link_count', 'unique_visitors', 'buyers', 'total_sales']
const DEFAULT_COLUMNS = ['unique_visitors', 'bounce_rate', 'engaged_rate', 'add_to_cart', 'buyers', 'sales', 'conversion_rate']
const INFO_KEYS = new Set(['bounce_rate', 'engaged_rate', 'conversion_rate'])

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
    { key: 'unique_visitors', label: copy.cardUniqueVisitors },
    { key: 'bounce_rate', label: copy.cardBounceRate },
    { key: 'engaged_rate', label: copy.cardEngagedRate },
    { key: 'stayed_10s', label: copy.cardStayed10s },
    { key: 'scroll_50', label: copy.cardScroll50 },
    { key: 'add_to_cart', label: copy.cardTotalAddToCart },
    { key: 'whatsapp', label: copy.cardWhatsapp },
    { key: 'checkout', label: copy.cardCheckout },
    { key: 'buyers', label: copy.cardBuyers },
    { key: 'orders_same_session', label: copy.cardOrdersSameSession },
    { key: 'orders_30_days', label: copy.cardOrders30Days },
    { key: 'total_sales', label: copy.cardSales },
    { key: 'conversion_rate', label: copy.cardConversionRate },
  ]
}

function getColumnOptions(copy: EntryLinksCopy) {
  return [
    { key: 'unique_visitors', label: copy.colUniqueVisitors },
    { key: 'bounce_rate', label: copy.colBounceRate },
    { key: 'engaged_rate', label: copy.colEngagedRate },
    { key: 'stayed_10s', label: copy.colStayed10s },
    { key: 'scroll_50', label: copy.colScroll50 },
    { key: 'add_to_cart', label: copy.colAddToCart },
    { key: 'whatsapp', label: copy.colWhatsapp },
    { key: 'checkout', label: copy.colCheckout },
    { key: 'buyers', label: copy.colBuyers },
    { key: 'orders_same_session', label: copy.colOrdersSameSession },
    { key: 'orders_30_days', label: copy.colOrders30Days },
    { key: 'sales', label: copy.colSales },
    { key: 'conversion_rate', label: copy.colConversionRate },
    { key: 'last_visit', label: copy.colLastVisit },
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

function prefsKey(name: string) {
  return `tatabu_entry_v2_${name}_${getSelectedStoreId() ?? 'default'}`
}

function readList(name: string, fallback: string[], allowed: string[]): string[] {
  try {
    const raw = localStorage.getItem(prefsKey(name))
    if (!raw) return fallback
    const parsed = JSON.parse(raw) as unknown
    if (!Array.isArray(parsed)) return fallback
    return [...new Set(parsed.filter((key): key is string => typeof key === 'string' && allowed.includes(key)))]
  } catch {
    return fallback
  }
}

function readPageSize(): 10 | 25 | 50 | 100 {
  const raw = localStorage.getItem(prefsKey('page_size'))
  if (raw === '10' || raw === '25' || raw === '50' || raw === '100') return Number(raw) as 10 | 25 | 50 | 100
  return 10
}

function writePrefs(name: string, value: string[] | number) {
  localStorage.setItem(prefsKey(name), JSON.stringify(value))
}

function reportPath(url: string, range: { from: string; to: string }, preset: string, view: 'behavior' | 'sources') {
  const params = new URLSearchParams({ url, from: range.from, to: range.to, preset, view })
  return `${analyticsPrefix()}/campaigns/report?${params.toString()}`
}

function infoText(key: string, copy: EntryLinksCopy) {
  if (key === 'bounce_rate') return copy.infoBounce
  if (key === 'engaged_rate') return copy.infoEngaged
  if (key === 'conversion_rate') return copy.infoConversion
  return ''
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

function pageList(page: number, last: number) {
  const raw = [1, page - 2, page - 1, page, page + 1, page + 2, last].filter((n) => n >= 1 && n <= last)
  const nums = [...new Set(raw)].sort((a, b) => a - b)
  const items: Array<number | 'gap'> = []
  nums.forEach((n, index) => {
    if (index > 0 && n - nums[index - 1] > 1) items.push('gap')
    items.push(n)
  })
  return items
}

const pct = (value?: number | null) => formatPercent(value, 0)

export function EntryLinksPage() {
  const { lang } = usePublicLang()
  const common = getCommonCopy(lang)
  const copy = getEntryLinksCopy(lang)
  const [searchParams] = useSearchParams()
  const presets = getPresets(common, copy)
  const cardOptions = getCardOptions(copy)
  const columnOptions = getColumnOptions(copy)
  const [preset, setPreset] = useState(searchParams.get('preset') || '30days')
  const [from, setFrom] = useState(searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd'))
  const [to, setTo] = useState(searchParams.get('to') || format(new Date(), 'yyyy-MM-dd'))
  const [sortBy, setSortBy] = useState('visits')
  const [minVisits, setMinVisits] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState<10 | 25 | 50 | 100>(readPageSize)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [suggestOpen, setSuggestOpen] = useState(false)
  const [cards, setCards] = useState<string[]>(() => readList('cards', DEFAULT_CARDS, CARD_KEYS).slice(0, 4))
  const [columns, setColumns] = useState<string[]>(() => readList('columns', DEFAULT_COLUMNS, COLUMN_KEYS))
  const [showCardPicker, setShowCardPicker] = useState(false)
  const [showColumnPicker, setShowColumnPicker] = useState(false)

  const storeId = getSelectedStoreId()
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  useEffect(() => {
    const timer = window.setTimeout(() => setDebouncedSearch(search.trim()), 300)
    return () => window.clearTimeout(timer)
  }, [search])

  useEffect(() => {
    setCards(readList('cards', DEFAULT_CARDS, CARD_KEYS).slice(0, 4))
    setColumns(readList('columns', DEFAULT_COLUMNS, COLUMN_KEYS))
    setPageSize(readPageSize())
    setPage(1)
  }, [storeId])

  const query = useQuery({
    queryKey: ['entry-links', storeId, range, sortBy, minVisits, page, pageSize, debouncedSearch],
    queryFn: () =>
      api.entryLinks({
        from: range.from,
        to: range.to,
        sort_by: sortBy,
        sort_dir: 'desc',
        page,
        per_page: pageSize,
        min_visits: minVisits,
        ...(debouncedSearch ? { q: debouncedSearch } : {}),
      }),
  })

  function resetPage(next: () => void) {
    setPage(1)
    next()
  }

  function toggleCard(key: string) {
    setCards((prev) => {
      const next = prev.includes(key) ? prev.filter((item) => item !== key) : prev.length < 4 ? [...prev, key] : prev
      writePrefs('cards', next)
      return next
    })
  }

  function toggleColumn(key: string) {
    setColumns((prev) => {
      const next = prev.includes(key) ? prev.filter((item) => item !== key) : [...prev, key]
      writePrefs('columns', next)
      return next
    })
  }

  function changePageSize(value: string) {
    const next = value === '25' || value === '50' || value === '100' ? Number(value) as 25 | 50 | 100 : 10
    setPageSize(next)
    setPage(1)
    writePrefs('page_size', next)
  }

  const summary = query.data?.summary
  const rows = query.data?.data ?? []
  const total = query.data?.total ?? 0
  const lastPage = query.data?.last_page ?? 1
  const rangeStart = total === 0 ? 0 : (page - 1) * pageSize + 1
  const rangeEnd = Math.min(page * pageSize, total)
  const suggestions = suggestOpen && debouncedSearch ? query.data?.suggestions ?? [] : []

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{copy.title}</h1>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{copy.subtitle}</p>
      </div>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div className="space-y-2">
          <Label>{common.period}</Label>
          <div className="relative">
            <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
            <Select className="ps-9" value={preset} onChange={(e) => resetPage(() => setPreset(e.target.value))}>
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
              <Input type="date" value={from} onChange={(e) => resetPage(() => setFrom(e.target.value))} />
            </div>
            <div className="space-y-2">
              <Label>{common.to}</Label>
              <Input type="date" value={to} onChange={(e) => resetPage(() => setTo(e.target.value))} />
            </div>
          </>
        )}
        <div className="space-y-2">
          <Label>{copy.showLinksThatAchieved}</Label>
          <Select value={String(minVisits)} onChange={(e) => resetPage(() => setMinVisits(Number(e.target.value)))}>
            <option value="0">{copy.allLinks}</option>
            <option value="5">{copy.moreThan5}</option>
            <option value="50">{copy.moreThan50}</option>
            <option value="100">{copy.moreThan100}</option>
          </Select>
        </div>
        <div className="space-y-2">
          <Label>{copy.sortBy}</Label>
          <Select value={sortBy} onChange={(e) => resetPage(() => setSortBy(e.target.value))}>
            <option value="visits">{copy.sortVisits}</option>
            <option value="orders">{copy.sortOrders}</option>
            <option value="conversion_rate">{copy.sortConversion}</option>
            <option value="engaged_rate">{copy.sortEngaged}</option>
            <option value="last_visit_at">{copy.sortLatest}</option>
            <option value="sales">{copy.sortSales}</option>
          </Select>
        </div>
      </div>

      <div className="space-y-3">
        <button
          type="button"
          className="inline-flex items-center gap-2 text-sm font-medium text-[var(--color-primary)]"
          onClick={() => setShowCardPicker((open) => !open)}
        >
          <Settings2 className="size-4" />
          {copy.customizeCards}
          <span className="text-xs text-[var(--color-muted-foreground)]">{copy.pick4Cards}</span>
        </button>
        {showCardPicker && (
          <div className="flex flex-wrap gap-2 rounded-xl border bg-white p-3">
            <p className="w-full text-xs text-[var(--color-muted-foreground)]">{copy.orderHint}</p>
            {cardOptions.map((option) => {
              const order = cards.indexOf(option.key)
              return (
                <button
                  key={option.key}
                  type="button"
                  onClick={() => toggleCard(option.key)}
                  className={cn(
                    'inline-flex items-center rounded-full border px-3 py-1 text-xs',
                    order >= 0 ? 'bg-[var(--color-primary)] text-white' : 'bg-white',
                  )}
                >
                  {order >= 0 && (
                    <span className="me-1 inline-flex size-4 items-center justify-center rounded-full bg-white/25 text-[10px]">
                      {order + 1}
                    </span>
                  )}
                  {option.label}
                </button>
              )
            })}
          </div>
        )}
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {cards.map((key) => (
            <SummaryCard key={key} metricKey={key} summary={summary} copy={copy} />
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
          </button>
        </CardHeader>
        <CardContent className="px-3 sm:px-6">
          {showColumnPicker && (
            <div className="mb-4 flex flex-wrap gap-2 rounded-xl border p-3">
              <p className="w-full text-xs text-[var(--color-muted-foreground)]">{copy.orderHint}</p>
              {columnOptions.map((option) => {
                const order = columns.indexOf(option.key)
                return (
                  <button
                    key={option.key}
                    type="button"
                    onClick={() => toggleColumn(option.key)}
                    className={cn(
                      'inline-flex items-center rounded-full border px-3 py-1 text-xs',
                      order >= 0 ? 'bg-[var(--color-primary)] text-white' : 'bg-white',
                    )}
                  >
                    {order >= 0 && (
                      <span className="me-1 inline-flex size-4 items-center justify-center rounded-full bg-white/25 text-[10px]">
                        {order + 1}
                      </span>
                    )}
                    {option.label}
                  </button>
                )
              })}
            </div>
          )}

          <div className="relative mb-4">
            <Search className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
            <Input
              className="ps-9"
              value={search}
              placeholder={copy.searchPlaceholder}
              autoComplete="off"
              onChange={(event) => {
                setSuggestOpen(true)
                setSearch(event.target.value)
                setPage(1)
              }}
              onFocus={() => setSuggestOpen(true)}
              onBlur={() => window.setTimeout(() => setSuggestOpen(false), 150)}
            />
            {suggestions.length > 0 && (
              <div className="absolute z-20 mt-1 w-full overflow-hidden rounded-lg border bg-white shadow-sm">
                {suggestions.map((item) => (
                  <button
                    key={item.entry_url}
                    type="button"
                    className="flex w-full items-center justify-between gap-3 px-3 py-2 text-start hover:bg-[var(--color-muted)]"
                    onClick={() => {
                      setSearch(item.entry_url)
                      setDebouncedSearch(item.entry_url)
                      setSuggestOpen(false)
                      setPage(1)
                    }}
                  >
                    <span dir="ltr" className="min-w-0 truncate text-sm">{item.entry_url}</span>
                    <span className="shrink-0 text-xs text-[var(--color-muted-foreground)]">
                      {formatNumber(item.visits)} {copy.visitUnit}
                    </span>
                  </button>
                ))}
              </div>
            )}
          </div>

          {query.isLoading ? (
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
                      <TableHead className="min-w-[12rem]">{copy.colEntryPage}</TableHead>
                      {columns.map((key) => (
                        <TableHead key={key} className="whitespace-nowrap">
                          <span className="inline-flex items-center">
                            {columnOptions.find((item) => item.key === key)?.label}
                            {INFO_KEYS.has(key) && <InfoTip label={`${copy.infoAria} ${columnOptions.find((item) => item.key === key)?.label ?? ''}`} text={infoText(key, copy)} />}
                          </span>
                        </TableHead>
                      ))}
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {rows.length ? rows.map((row) => (
                      <TableRow key={row.entry_url}>
                        <TableCell>
                          <div className="max-w-[16rem]">
                            <p className="truncate text-sm font-semibold" title={pageLabel(row.entry_url, row.page_title, copy.homepage)}>
                              {pageLabel(row.entry_url, row.page_title, copy.homepage)}
                            </p>
                            <div className="mt-1 flex flex-wrap items-center gap-x-2 text-xs">
                              <Link className="font-medium text-[var(--color-primary)] hover:underline" to={reportPath(row.entry_url, range, preset, 'sources')}>
                                {copy.openSources}
                              </Link>
                              <span className="h-3 w-px bg-[var(--color-border)]" />
                              <Link className="font-medium text-[var(--color-primary)] hover:underline" to={reportPath(row.entry_url, range, preset, 'behavior')}>
                                {copy.openBehavior}
                              </Link>
                            </div>
                          </div>
                        </TableCell>
                        {columns.map((key) => (
                          <TableCell key={key} className="whitespace-nowrap">
                            {renderColumn(row, key, lang)}
                          </TableCell>
                        ))}
                      </TableRow>
                    )) : (
                      <TableRow>
                        <TableCell colSpan={columns.length + 1} className="text-center text-[var(--color-muted-foreground)]">
                          {copy.noMatches}
                        </TableCell>
                      </TableRow>
                    )}
                  </TableBody>
                </Table>
              </div>

              <div className="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-sm text-[var(--color-muted-foreground)]">
                  {copy.showing} {formatNumber(rangeStart)}–{formatNumber(rangeEnd)} {copy.outOf} {formatNumber(total)} {copy.linkWord}
                </p>
                <div className="flex flex-wrap items-center gap-2">
                  <div className="flex flex-wrap items-center gap-1">
                    <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>
                      {copy.prev}
                    </Button>
                    {pageList(page, lastPage).map((item, index) =>
                      item === 'gap' ? (
                        <span key={`gap-${index}`} className="px-1 text-sm text-[var(--color-muted-foreground)]">…</span>
                      ) : (
                        <Button
                          key={item}
                          variant={item === page ? 'default' : 'outline'}
                          size="sm"
                          onClick={() => setPage(item)}
                        >
                          {formatNumber(item)}
                        </Button>
                      ),
                    )}
                    <Button variant="outline" size="sm" disabled={page >= lastPage} onClick={() => setPage((current) => current + 1)}>
                      {copy.next}
                    </Button>
                  </div>
                  <Label className="flex items-center gap-2 text-sm">
                    {copy.pageSize}
                    <Select value={String(pageSize)} onChange={(event) => changePageSize(event.target.value)} className="h-8 w-20">
                      <option value="10">10</option>
                      <option value="25">25</option>
                      <option value="50">50</option>
                      <option value="100">100</option>
                    </Select>
                  </Label>
                </div>
              </div>
            </>
          )}
        </CardContent>
      </Card>

    </div>
  )
}

function InfoTip({ label, text }: { label: string; text: string }) {
  const [open, setOpen] = useState(false)
  if (!text) return null

  return (
    <span className="relative inline-block">
      <button
        type="button"
        className="px-1 text-base leading-none text-slate-500"
        aria-label={label}
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
      >
        ⓘ
      </button>
      {open && (
        <span className="absolute end-0 top-6 z-20 w-60 rounded-lg border bg-white p-3 text-start text-xs font-normal leading-6 text-[var(--color-foreground)] shadow-md">
          {text}
        </span>
      )}
    </span>
  )
}

function SummaryCard({
  metricKey,
  summary,
  copy,
}: {
  metricKey: string
  summary?: EntryLinksSummary
  copy: EntryLinksCopy
}) {
  const option = getCardOptions(copy).find((item) => item.key === metricKey)

  return (
    <Card>
      <CardContent className="pt-6">
        <p className="text-sm text-[var(--color-muted-foreground)]">
          <span className="inline-flex items-center">
            {option?.label}
            {INFO_KEYS.has(metricKey) && <InfoTip label={`${copy.infoAria} ${option?.label ?? ''}`} text={infoText(metricKey, copy)} />}
          </span>
        </p>
        <p className="mt-2 text-3xl font-bold">{cardValue(metricKey, summary)}</p>
      </CardContent>
    </Card>
  )
}

function cardValue(key: string, summary?: EntryLinksSummary) {
  if (!summary) return '—'

  switch (key) {
    case 'link_count':
      return formatNumber(summary.link_count)
    case 'unique_visitors':
      return formatNumber(summary.total_unique_visitors)
    case 'buyers':
      return formatNumber(summary.total_buyers)
    case 'total_sales':
      return formatCurrency(summary.total_sales)
    case 'add_to_cart':
      return formatNumber(summary.total_add_to_cart)
    case 'stayed_10s':
      return formatNumber(summary.total_stayed_10s)
    case 'scroll_50':
      return formatNumber(summary.total_scroll_50)
    case 'whatsapp':
      return formatNumber(summary.total_whatsapp)
    case 'checkout':
      return formatNumber(summary.total_checkout)
    case 'orders_same_session':
      return formatNumber(summary.total_orders_same_session)
    case 'orders_30_days':
      return formatNumber(summary.total_orders_30_days)
    case 'conversion_rate':
      return pct(summary.conversion_rate)
    case 'engaged_rate':
      return pct(summary.engaged_rate)
    case 'bounce_rate':
      return pct(summary.bounce_rate)
    default:
      return '—'
  }
}

function renderColumn(row: CampaignRow, key: string, lang: PublicLang) {
  if (key === 'unique_visitors') return formatNumber(row.unique_visitors)
  if (key === 'buyers') return formatNumber(row.buyers)
  if (key === 'add_to_cart') return formatNumber(row.add_to_cart)
  if (key === 'sales') return formatCurrency(row.sales)
  if (key === 'last_visit') return formatRelativeAgo(row.last_visit_at, lang)
  if (key === 'conversion_rate') return pct(row.conversion_rate)
  if (key === 'engaged_rate') return pct(row.engaged_rate)
  if (key === 'bounce_rate') return pct(row.bounce_rate)
  if (key === 'stayed_10s') return pct(row.stayed_10s_rate)
  if (key === 'scroll_50') return pct(row.scroll_50_rate)
  if (key === 'whatsapp') return pct(row.whatsapp_rate)
  if (key === 'checkout') return pct(row.checkout_rate)
  if (key === 'orders_same_session') return pct(row.orders_same_session_rate)
  if (key === 'orders_30_days') return pct(row.orders_30_days_rate)
  return '—'
}
