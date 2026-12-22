import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { CalendarDays, Search, Settings2 } from 'lucide-react'
import { useEffect, useMemo, useState, type ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { InfoTip } from '@/components/InfoTip'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { analyticsPrefix, api, getSelectedStoreId, type CampaignRow, type EntryLinkSuggestion, type EntryLinksSummary } from '@/lib/api'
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
  'last_purchase',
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
    { key: 'last_purchase', label: copy.colLastPurchase },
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

const PAGE_SIZES = [5, 10, 25, 50, 100] as const
type PageSize = (typeof PAGE_SIZES)[number]

function readPageSize(): PageSize {
  const raw = localStorage.getItem(prefsKey('page_size'))
  const size = Number(raw)
  return PAGE_SIZES.includes(size as PageSize) ? size as PageSize : 5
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

function pageLabel(url: string, title: string | null | undefined, homepage: string, productName?: string | null) {
  if (productName?.trim()) return productName.trim()
  if (title?.trim()) return title.trim()
  try {
    const path = decodeURIComponent(new URL(url).pathname)
    if (!path || path === '/') return homepage
    return path
  } catch {
    return url
  }
}

function decodeUrl(url: string) {
  try {
    return decodeURIComponent(url)
  } catch {
    return url
  }
}

function suggestionLabel(item: EntryLinkSuggestion, homepage: string) {
  return pageLabel(item.entry_url, item.page_title, homepage, item.product_name)
}

const pct = (value?: number | null) => formatPercent(value, 0)

const COLUMN_SORT: Record<string, string> = {
  unique_visitors: 'unique_visitors',
  bounce_rate: 'bounce_rate',
  engaged_rate: 'engaged_rate',
  stayed_10s: 'stayed_10s',
  scroll_50: 'scroll_50',
  add_to_cart: 'add_to_cart',
  whatsapp: 'whatsapp_clicks',
  checkout: 'checkout_reached',
  buyers: 'buyers',
  orders_same_session: 'orders_same_session',
  orders_30_days: 'orders_30_days',
  sales: 'sales',
  conversion_rate: 'conversion_rate',
  last_visit: 'last_visit_at',
  last_purchase: 'last_purchase_at',
}

export function EntryLinksPage() {
  const { lang } = usePublicLang()
  const navigate = useNavigate()
  const common = getCommonCopy(lang)
  const copy = getEntryLinksCopy(lang)
  const [searchParams] = useSearchParams()
  const presets = getPresets(common, copy)
  const cardOptions = getCardOptions(copy)
  const columnOptions = getColumnOptions(copy)
  const [preset, setPreset] = useState(searchParams.get('preset') || '30days')
  const [from, setFrom] = useState(searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd'))
  const [to, setTo] = useState(searchParams.get('to') || format(new Date(), 'yyyy-MM-dd'))
  const [sortBy, setSortBy] = useState('unique_visitors')
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>('desc')
  const [minVisits, setMinVisits] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState<PageSize>(readPageSize)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [suggestOpen, setSuggestOpen] = useState(false)
  const [cards, setCards] = useState<string[]>(() => readList('cards', DEFAULT_CARDS, CARD_KEYS).slice(0, 4))
  const [columns, setColumns] = useState<string[]>(() => readList('columns', DEFAULT_COLUMNS, COLUMN_KEYS))
  const [showCardPicker, setShowCardPicker] = useState(false)
  const [showColumnPicker, setShowColumnPicker] = useState(false)
  const [rangeOpen, setRangeOpen] = useState(false)
  const [draftFrom, setDraftFrom] = useState(from)
  const [draftTo, setDraftTo] = useState(to)
  const [rangeError, setRangeError] = useState('')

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
    queryKey: ['entry-links', storeId, range, sortBy, sortDir, minVisits, page, pageSize, debouncedSearch],
    queryFn: () =>
      api.entryLinks({
        from: range.from,
        to: range.to,
        sort_by: sortBy,
        sort_dir: sortDir,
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
    const parsed = Number(value)
    const next = PAGE_SIZES.includes(parsed as PageSize) ? parsed as PageSize : 5
    setPageSize(next)
    setPage(1)
    writePrefs('page_size', next)
  }

  function openCustomRange() {
    const today = format(new Date(), 'yyyy-MM-dd')
    setDraftFrom(preset === 'custom' ? from : today)
    setDraftTo(preset === 'custom' ? to : today)
    setRangeError('')
    setRangeOpen(true)
  }

  function applyCustomRange() {
    if (draftFrom > draftTo) {
      setRangeError(copy.rangeInvalid)
      return
    }
    setFrom(draftFrom)
    setTo(draftTo)
    setPreset('custom')
    setPage(1)
    setRangeOpen(false)
  }

  const summary = query.data?.summary
  const rows = query.data?.data ?? []
  const total = query.data?.total ?? 0
  const lastPage = query.data?.last_page ?? 1
  const rangeStart = total === 0 ? 0 : (page - 1) * pageSize + 1
  const rangeEnd = Math.min(page * pageSize, total)
  const suggestions = suggestOpen ? query.data?.suggestions ?? [] : []

  return (
    <div className="min-w-0 space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold sm:text-2xl">{copy.title}</h1>
          <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{copy.subtitle}</p>
        </div>
        <Button className="shrink-0" onClick={() => navigate(`${analyticsPrefix()}/tracking-links`)}>
          {copy.trackingLinks}
          <span aria-hidden="true">↗</span>
        </Button>
      </div>

      <section className="rounded-2xl border bg-white p-3 shadow-sm">
        <div className="grid gap-3 lg:grid-cols-[minmax(0,1.5fr)_repeat(3,minmax(9rem,0.8fr))]">
          <div className="relative">
            <Label className="mb-1.5 block text-xs text-[var(--color-muted-foreground)]">{copy.searchLabel}</Label>
            <div className="relative">
            <Search className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
            <Input
              className="ps-9"
              value={search}
              placeholder={copy.searchPlaceholder}
              aria-label={copy.searchPlaceholder}
              autoComplete="off"
              aria-controls="page-suggestions"
              onChange={(event) => {
                setSuggestOpen(true)
                setSearch(event.target.value)
                setPage(1)
              }}
              onFocus={() => setSuggestOpen(true)}
              onBlur={() => window.setTimeout(() => setSuggestOpen(false), 150)}
              onKeyDown={(event) => {
                if (event.key === 'Escape') setSuggestOpen(false)
              }}
            />
            </div>
            {suggestOpen && (suggestions.length > 0 || (debouncedSearch && !query.isLoading)) && (
              <div id="page-suggestions" className="absolute z-30 mt-1 max-h-72 w-full overflow-auto rounded-xl border bg-white shadow-lg">
                {suggestions.length > 0 ? suggestions.map((item) => (
                  <button
                    key={item.entry_url}
                    type="button"
                    className="flex w-full flex-col items-start gap-0.5 px-3 py-2.5 text-start hover:bg-[var(--color-muted)]"
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => {
                      setSearch(item.entry_url)
                      setDebouncedSearch(item.entry_url)
                      setSuggestOpen(false)
                      setPage(1)
                    }}
                  >
                    <span className="w-full truncate text-sm font-medium">{suggestionLabel(item, copy.homepage)}</span>
                    <span dir="ltr" className="w-full truncate text-start text-xs text-[var(--color-muted-foreground)]">{decodeUrl(item.entry_url)}</span>
                  </button>
                )) : (
                  <p className="px-3 py-2.5 text-sm text-[var(--color-muted-foreground)]">{copy.noSuggestions}</p>
                )}
              </div>
            )}
          </div>
          <FilterSelect label={common.period} icon>
            <Select
              className="ps-9"
              value={rangeOpen ? 'custom' : preset}
              onChange={(event) => {
                if (event.target.value === 'custom') {
                  openCustomRange()
                  return
                }
                resetPage(() => setPreset(event.target.value))
              }}
            >
              {presets.map((item) => (
                <option key={item.value} value={item.value}>{item.label}</option>
              ))}
            </Select>
          </FilterSelect>
          <FilterSelect label={copy.showLinksThatAchieved}>
            <Select value={String(minVisits)} onChange={(e) => resetPage(() => setMinVisits(Number(e.target.value)))}>
              <option value="0">{copy.allLinks}</option>
              <option value="5">{copy.moreThan5}</option>
              <option value="50">{copy.moreThan50}</option>
              <option value="100">{copy.moreThan100}</option>
            </Select>
          </FilterSelect>
          <FilterSelect label={copy.sortBy}>
            <Select value={sortBy} onChange={(e) => resetPage(() => {
              setSortBy(e.target.value)
              setSortDir('desc')
            })}>
              <option value="unique_visitors">{copy.sortUniqueVisitors}</option>
              <option value="buyers">{copy.sortBuyers}</option>
              <option value="conversion_rate">{copy.sortConversion}</option>
              <option value="engaged_rate">{copy.sortEngaged}</option>
              <option value="last_visit_at">{copy.sortLatest}</option>
              <option value="last_purchase_at">{copy.sortLastPurchase}</option>
              <option value="sales">{copy.sortSales}</option>
            </Select>
          </FilterSelect>
        </div>
      </section>

      <div className="space-y-3">
        <div className="flex items-center justify-end">
          <Button variant="ghost" size="sm" onClick={() => setShowCardPicker((open) => !open)}>
            <Settings2 className="size-4" />
            {copy.customizeCards}
            <span className="text-[var(--color-muted-foreground)]">{copy.pick4Cards}</span>
          </Button>
        </div>
        {showCardPicker && (
          <ChoicePanel hint={copy.orderHint}>
            {cardOptions.map((option) => (
              <ChoiceChip
                key={option.key}
                label={option.label}
                order={cards.indexOf(option.key)}
                onClick={() => toggleCard(option.key)}
              />
            ))}
          </ChoicePanel>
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
          <Button variant="ghost" size="sm" onClick={() => setShowColumnPicker((open) => !open)}>
            <Settings2 className="size-4" />
            {copy.customizeColumns}
          </Button>
        </CardHeader>
        <CardContent className="px-3 sm:px-6">
          {showColumnPicker && (
            <div className="mb-4">
              <ChoicePanel hint={copy.orderHint}>
                {columnOptions.map((option) => (
                  <ChoiceChip
                    key={option.key}
                    label={option.label}
                    order={columns.indexOf(option.key)}
                    onClick={() => toggleColumn(option.key)}
                  />
                ))}
              </ChoicePanel>
            </div>
          )}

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
                      <TableHead className="min-w-[14rem]">{copy.colEntryPage}</TableHead>
                      {columns.map((key) => {
                        const sortKey = COLUMN_SORT[key]
                        const active = sortKey && sortBy === sortKey
                        return (
                        <TableHead key={key} className="whitespace-nowrap text-end">
                          <span className="inline-flex items-center justify-end">
                            {sortKey ? (
                              <button
                                type="button"
                                className="font-medium"
                                onClick={() => resetPage(() => {
                                  if (sortBy === sortKey) {
                                    setSortDir((current) => current === 'desc' ? 'asc' : 'desc')
                                    return
                                  }
                                  setSortBy(sortKey)
                                  setSortDir('desc')
                                })}
                              >
                                {columnOptions.find((item) => item.key === key)?.label} {active ? (sortDir === 'desc' ? '↓' : '↑') : ''}
                              </button>
                            ) : columnOptions.find((item) => item.key === key)?.label}
                            {INFO_KEYS.has(key) && <InfoTip label={`${copy.infoAria} ${columnOptions.find((item) => item.key === key)?.label ?? ''}`} text={infoText(key, copy)} />}
                          </span>
                        </TableHead>
                        )
                      })}
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {rows.length ? rows.map((row) => (
                      <TableRow key={row.entry_url}>
                        <TableCell>
                          <div className="flex min-w-56 items-center gap-2">
                            <PageThumb src={row.image_url} label={copy.noImage} />
                            <div className="min-w-0">
                            <p className="max-w-[16rem] truncate text-sm font-semibold" title={pageLabel(row.entry_url, row.page_title, copy.homepage, row.product_name)}>
                              {pageLabel(row.entry_url, row.page_title, copy.homepage, row.product_name)}
                            </p>
                            <div className="mt-2 flex flex-wrap gap-1.5">
                              <Link className="rounded-md border bg-[var(--color-muted)]/60 px-2 py-1 text-[11px] font-medium hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]" to={reportPath(row.entry_url, range, preset, 'sources')}>
                                {copy.openSources}
                              </Link>
                              <Link className="rounded-md border bg-[var(--color-muted)]/60 px-2 py-1 text-[11px] font-medium hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]" to={reportPath(row.entry_url, range, preset, 'behavior')}>
                                {copy.openBehavior}
                              </Link>
                            </div>
                            </div>
                          </div>
                        </TableCell>
                        {columns.map((key) => (
                          <TableCell key={key} className="whitespace-nowrap text-end text-sm font-medium tabular-nums">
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

              <div className="mt-4 flex flex-col gap-3 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-sm text-[var(--color-muted-foreground)]">
                  {copy.showing} {formatNumber(rangeStart)}–{formatNumber(rangeEnd)} {copy.outOf} {formatNumber(total)} {copy.linkWord}
                </p>
                <div className="flex flex-wrap items-center gap-2">
                  <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>
                    {copy.prev}
                  </Button>
                  <span className="min-w-14 text-center text-sm tabular-nums">
                    {formatNumber(page)} / {formatNumber(lastPage)}
                  </span>
                  <Button variant="outline" size="sm" disabled={page >= lastPage} onClick={() => setPage((current) => current + 1)}>
                    {copy.next}
                  </Button>
                  <Select value={String(pageSize)} onChange={(event) => changePageSize(event.target.value)} className="h-8 w-[4.5rem]" aria-label={copy.pageSize}>
                    {PAGE_SIZES.map((size) => (
                      <option key={size} value={size}>{size}</option>
                    ))}
                  </Select>
                </div>
              </div>
            </>
          )}
        </CardContent>
      </Card>

      {rangeOpen ? (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" role="presentation" onMouseDown={() => setRangeOpen(false)}>
          <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="custom-range-title"
            className="w-full max-w-md rounded-2xl bg-white p-5 shadow-lg"
            onMouseDown={(event) => event.stopPropagation()}
          >
            <div className="flex items-center justify-between gap-3">
              <h2 id="custom-range-title" className="text-lg font-bold">{copy.rangeTitle}</h2>
              <Button variant="outline" size="sm" onClick={() => setRangeOpen(false)}>{copy.close}</Button>
            </div>
            <form
              className="mt-4 space-y-3"
              onSubmit={(event) => {
                event.preventDefault()
                applyCustomRange()
              }}
            >
              <FilterSelect label={common.from}>
                <Input type="date" required value={draftFrom} onChange={(event) => setDraftFrom(event.target.value)} />
              </FilterSelect>
              <FilterSelect label={common.to}>
                <Input type="date" required value={draftTo} onChange={(event) => setDraftTo(event.target.value)} />
              </FilterSelect>
              {rangeError ? <p className="text-sm text-rose-700">{rangeError}</p> : null}
              <Button type="submit">{copy.rangeApply}</Button>
            </form>
          </div>
        </div>
      ) : null}
    </div>
  )
}

function PageThumb({ src, label }: { src?: string | null; label: string }) {
  const [failed, setFailed] = useState(false)
  if (!src || failed) {
    return (
      <div className="grid size-11 shrink-0 place-items-center rounded-md border border-[#e4e7eb] bg-[#fafafa] px-1 text-center text-[10px] leading-tight text-[#8792a2]">
        {label}
      </div>
    )
  }

  return (
    <div className="size-11 shrink-0 overflow-hidden rounded-md border border-[#e4e7eb] bg-[#fafafa]">
      <img src={src} alt="" className="size-full object-contain" loading="lazy" onError={() => setFailed(true)} />
    </div>
  )
}

function FilterSelect({ label, icon, children }: { label: string; icon?: boolean; children: ReactNode }) {
  return (
    <div className="space-y-1.5">
      <Label className="text-xs text-[var(--color-muted-foreground)]">{label}</Label>
      <div className="relative">
        {icon && <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />}
        {children}
      </div>
    </div>
  )
}

function ChoicePanel({ hint, children }: { hint: string; children: ReactNode }) {
  return (
    <div className="rounded-2xl border bg-[var(--color-muted)]/30 p-3">
      <p className="mb-2 text-xs leading-5 text-[var(--color-muted-foreground)]">{hint}</p>
      <div className="flex flex-wrap gap-2">{children}</div>
    </div>
  )
}

function ChoiceChip({ label, order, onClick }: { label: string; order: number; onClick: () => void }) {
  const selected = order >= 0
  return (
    <button
      type="button"
      onClick={onClick}
      className={cn(
        'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs',
        selected
          ? 'border-[var(--color-primary)]/30 bg-white text-[var(--color-primary)]'
          : 'border-transparent bg-white text-[var(--color-foreground)]',
      )}
    >
      {selected && (
        <span className="inline-flex size-4 items-center justify-center rounded-full bg-[var(--color-primary)] text-[10px] text-white">
          {order + 1}
        </span>
      )}
      {label}
    </button>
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
      <CardContent className="px-5 py-4">
        <p className="flex min-h-10 items-start text-xs leading-5 text-[var(--color-muted-foreground)]">
          <span>{option?.label}</span>
          {INFO_KEYS.has(metricKey) && <InfoTip label={`${copy.infoAria} ${option?.label ?? ''}`} text={infoText(metricKey, copy)} />}
        </p>
        <p className="mt-1 text-2xl font-semibold tabular-nums tracking-tight">{cardValue(metricKey, summary)}</p>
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
  if (key === 'last_purchase') return formatRelativeAgo(row.last_purchase_at, lang)
  if (key === 'conversion_rate') return pct(row.conversion_rate)
  if (key === 'engaged_rate') return pct(row.engaged_rate)
  if (key === 'bounce_rate') return pct(row.bounce_rate)
  if (key === 'stayed_10s') return formatNumber(row.stayed_10s)
  if (key === 'scroll_50') return formatNumber(row.scroll_50)
  if (key === 'whatsapp') return formatNumber(row.whatsapp_clicks)
  if (key === 'checkout') return formatNumber(row.checkout_reached)
  if (key === 'orders_same_session') return formatNumber(row.orders_same_session)
  if (key === 'orders_30_days') return formatNumber(row.orders_30_days)
  return '—'
}
