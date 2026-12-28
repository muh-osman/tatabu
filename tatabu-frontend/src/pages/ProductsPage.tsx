import { useQuery } from '@tanstack/react-query'
import { useLocation } from 'react-router-dom'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { CalendarDays, Search, Settings2 } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { CategoryTable } from '@/components/products/CategoryTable'
import { InsightCards } from '@/components/products/InsightCards'
import { ProductReport } from '@/components/products/ProductReport'
import { ProductTable } from '@/components/products/ProductTable'
import { CardHelpDialog } from '@/components/products/RulesDialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input, Label, Select } from '@/components/ui/input'
import { api, getSallaStoreId, getZidStoreId, isZidAnalyticsPath, type Store } from '@/lib/api'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { getProductsCopy } from '@/lib/i18n/dashboardCopy'
import {
  COLUMN_KEYS,
  DEFAULT_COLUMNS,
  applyProductFilters,
  rowsForCard,
  shortProductName,
  sortProducts,
  type SortKey,
} from '@/lib/productInsights'
import { usePublicLang } from '@/lib/publicLang'

const ALL_TIME_FROM = '2000-01-01'

function matchesPlatform(store: Store, zidPath: boolean) {
  return zidPath ? store.platform === 'zid' : store.platform !== 'zid'
}

export function ProductsPage() {
  const { lang } = usePublicLang()
  const copy = getProductsCopy(lang)
  const common = getCommonCopy(lang)
  const [preset, setPreset] = useState('30')
  const [from, setFrom] = useState(format(subDays(new Date(), 29), 'yyyy-MM-dd'))
  const [to, setTo] = useState(format(new Date(), 'yyyy-MM-dd'))
  const [soldDays, setSoldDays] = useState(30)
  const [search, setSearch] = useState('')
  const [selectedCategoryId, setSelectedCategoryId] = useState<number | null>(null)
  const [suggestOpen, setSuggestOpen] = useState(false)
  const [selectedCard, setSelectedCard] = useState('')
  const [mode, setMode] = useState<'products' | 'categories'>('products')
  const [reportId, setReportId] = useState<number | null>(null)
  const [sortKey, setSortKey] = useState<SortKey>('last_view_at')
  const [direction, setDirection] = useState(-1)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(5)
  const [helpCard, setHelpCard] = useState<string | null>(null)
  const [columns, setColumns] = useState<string[]>(DEFAULT_COLUMNS)
  const [showColumnPicker, setShowColumnPicker] = useState(false)
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  const location = useLocation()
  const zidPath = isZidAnalyticsPath(location.pathname)
  const meQuery = useQuery({ queryKey: ['me'], queryFn: () => api.me() })
  const selectedId = zidPath ? getZidStoreId() : getSallaStoreId()
  const store = (meQuery.data?.user.stores ?? []).find((item) => String(item.id) === selectedId && matchesPlatform(item, zidPath))
    ?? (meQuery.data?.user.stores ?? []).find((item) => matchesPlatform(item, zidPath))
  const productsQuery = useQuery({
    queryKey: ['products', store?.id, range.from, range.to, soldDays],
    queryFn: () => api.products({ from: range.from, to: range.to, sold_days: soldDays }),
    enabled: Boolean(store),
  })
  const reportQuery = useQuery({
    queryKey: ['product-report', store?.id, reportId, range.from, range.to],
    queryFn: () => api.productReport(reportId as number, range),
    enabled: Boolean(store && reportId),
  })

  const rows = productsQuery.data?.data ?? []
  const categories = productsQuery.data?.categories ?? []
  const availability = productsQuery.data?.card_availability
  const filtered = useMemo(
    () => applyProductFilters(productsQuery.data?.data ?? [], search, 'all', selectedCategoryId),
    [productsQuery.data, search, selectedCategoryId],
  )
  const tableRows = useMemo(
    () => sortProducts(rowsForCard(filtered, selectedCard, availability), sortKey, direction),
    [filtered, selectedCard, sortKey, direction, availability],
  )
  const suggestions = suggestOpen
    ? (search.trim() ? rows.filter((row) => applyProductFilters([row], search).length > 0) : rows).slice(0, 8)
    : []

  useEffect(() => {
    setColumns(readColumns(store?.id))
    setPage(1)
    setSelectedCategoryId(null)
  }, [store?.id])

  if (meQuery.isLoading) return <p className="text-sm text-[var(--color-muted-foreground)]">{copy.loading}</p>

  function selectCard(card: string) {
    setPage(1)
    setReportId(null)
    if (card === 'categories') {
      setMode((current) => (selectedCard === 'categories' && current === 'categories' ? 'products' : 'categories'))
      setSelectedCard((current) => (current === 'categories' ? '' : 'categories'))
      return
    }
    setMode('products')
    setSelectedCard((current) => (current === card ? '' : card))
  }

  const selectedLabel = selectedCard ? copy.cards[selectedCard as keyof typeof copy.cards]?.label : ''

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{copy.title}</h1>
        <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{copy.subtitle}</p>
      </div>

      {!reportId ? (
      <section className="rounded-2xl border bg-white p-3 shadow-sm">
        <div className="grid gap-3 lg:grid-cols-[minmax(0,1.5fr)_minmax(9rem,0.8fr)]">
          <div className="relative">
            <Label className="mb-1.5 block text-xs text-[var(--color-muted-foreground)]">{copy.searchLabel}</Label>
            <div className="relative">
              <Search className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
              <Input
                className="ps-9"
                value={search}
                placeholder={copy.search}
                aria-label={copy.search}
                autoComplete="off"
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
            {suggestOpen && (suggestions.length > 0 || search.trim()) ? (
              <div className="absolute z-30 mt-1 max-h-72 w-full overflow-auto rounded-xl border bg-white shadow-lg">
                {suggestions.length > 0 ? suggestions.map((item) => (
                  <button
                    key={item.id}
                    type="button"
                    className="flex w-full flex-col items-start gap-0.5 px-3 py-2.5 text-start hover:bg-[var(--color-muted)]"
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => {
                      setSearch(item.name || '')
                      setSuggestOpen(false)
                      setPage(1)
                    }}
                  >
                    <span className="w-full truncate text-sm font-medium">{shortProductName(item.name || copy.unnamedProduct)}</span>
                    {item.url ? <span dir="ltr" className="w-full truncate text-start text-xs text-[var(--color-muted-foreground)]">{item.url}</span> : null}
                  </button>
                )) : (
                  <p className="px-3 py-2.5 text-sm text-[var(--color-muted-foreground)]">{copy.noSuggestions}</p>
                )}
              </div>
            ) : null}
          </div>
          <div className="space-y-1.5">
            <Label className="text-xs text-[var(--color-muted-foreground)]">{common.period}</Label>
            <div className="relative">
              <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
              <Select className="ps-9" value={preset} onChange={(event) => { setPreset(event.target.value); setPage(1) }}>
                <option value="today">{common.today}</option>
                <option value="yesterday">{common.yesterday}</option>
                <option value="month">{common.thisMonth}</option>
                <option value="lastmonth">{common.lastMonth}</option>
                <option value="30">{copy.last30}</option>
                <option value="all">{copy.allTime}</option>
                <option value="custom">{copy.custom}</option>
              </Select>
            </div>
          </div>
        </div>
      </section>
      ) : null}

      {!reportId && preset === 'custom' ? (
        <div className="flex flex-wrap items-end gap-2">
          <label className="text-sm">
            <span className="mb-1 block">{copy.from}</span>
            <Input type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
          </label>
          <label className="text-sm">
            <span className="mb-1 block">{copy.to}</span>
            <Input type="date" value={to} onChange={(event) => setTo(event.target.value)} />
          </label>
        </div>
      ) : null}

      {productsQuery.isLoading ? <p className="text-sm text-[var(--color-muted-foreground)]">{copy.loadingProducts}</p> : null}
      {productsQuery.isError ? (
        <p className="text-sm text-red-600">{productsQuery.error instanceof Error ? productsQuery.error.message : copy.loadFailed}</p>
      ) : null}

      {!productsQuery.isLoading && !productsQuery.isError && rows.length === 0 ? (
        <Card><CardContent className="pt-6 text-sm leading-7 text-[var(--color-muted-foreground)]">{copy.empty}</CardContent></Card>
      ) : null}

      {rows.length > 0 ? (
        <>
          {!reportId ? (
            <>
          <InsightCards
            rows={filtered}
            storeRows={rows}
            categoryCount={categories.length}
            selected={selectedCard}
            copy={copy}
            lang={lang}
            availability={availability}
            onSelect={selectCard}
            onHelp={setHelpCard}
          />
          {selectedCard && selectedLabel ? (
            <div className="flex items-center justify-between rounded-xl border bg-white px-3 py-2 text-sm">
              <span>{copy.cardFilter}: <b>{selectedLabel}</b></span>
              <Button variant="ghost" size="sm" onClick={() => { setSelectedCard(''); setSelectedCategoryId(null); setMode('products') }}>{copy.clearFilter}</Button>
            </div>
          ) : null}
          {selectedCategoryId != null ? (
            <div className="flex items-center justify-between rounded-xl border bg-white px-3 py-2 text-sm">
              <span>{copy.category}: <b>{categories.find((row) => row.id === selectedCategoryId)?.name || copy.category}</b></span>
              <Button variant="ghost" size="sm" onClick={() => { setSelectedCategoryId(null); setPage(1) }}>{copy.clearFilter}</Button>
            </div>
          ) : null}
            </>
          ) : null}
          {reportId ? (
            reportQuery.isLoading ? <p className="text-sm">{copy.loading}</p>
              : reportQuery.isError ? <p className="text-sm text-red-600">{copy.loadFailed}</p>
                : reportQuery.data ? <ProductReport report={reportQuery.data.data} copy={copy} lang={lang} onBack={() => setReportId(null)} />
                  : null
          ) : mode === 'categories' ? (
            <CategoryTable
              rows={categories}
              copy={copy}
              onOpen={(id) => { setSelectedCategoryId(id); setSearch(''); setMode('products'); setSelectedCard(''); setPage(1) }}
            />
          ) : (
            <Card className="min-w-0 overflow-hidden">
              <CardContent className="px-3 pt-4 sm:px-6">
                <div className="mb-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                  <h2 className="text-base font-semibold">{copy.tableTitle}</h2>
                  <Button variant="ghost" size="sm" onClick={() => setShowColumnPicker((open) => !open)}>
                    <Settings2 className="size-4" />
                    {copy.customizeColumns}
                  </Button>
                </div>
                {showColumnPicker ? (
                  <div className="mb-4 rounded-2xl border bg-[var(--color-muted)]/30 p-3">
                    <p className="mb-2 text-xs leading-5 text-[var(--color-muted-foreground)]">{copy.columnOrderHint}</p>
                    <div className="flex flex-wrap gap-2">
                      {COLUMN_KEYS.map((key) => {
                        const order = columns.indexOf(key)
                        const selected = order >= 0
                        return (
                          <button
                            key={key}
                            type="button"
                            onClick={() => {
                              setColumns((prev) => {
                                const next = prev.includes(key) ? prev.filter((item) => item !== key) : [...prev, key]
                                writeColumns(store?.id, next)
                                return next
                              })
                            }}
                            className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs ${selected ? 'border-[var(--color-primary)]/30 bg-white text-[var(--color-primary)]' : 'border-transparent bg-white text-[var(--color-foreground)]'}`}
                          >
                            {selected ? (
                              <span className="inline-flex size-4 items-center justify-center rounded-full bg-[var(--color-primary)] text-[10px] text-white">
                                {order + 1}
                              </span>
                            ) : null}
                            {copy.columns[key as keyof typeof copy.columns] ?? key}
                          </button>
                        )
                      })}
                    </div>
                  </div>
                ) : null}
                <ProductTable
                  rows={tableRows}
                  columns={columns}
                  sortKey={sortKey}
                  direction={direction}
                  page={page}
                  pageSize={pageSize}
                  soldDays={soldDays}
                  copy={copy}
                  lang={lang}
                  onSort={(key) => { setDirection((current) => sortKey === key ? current * -1 : -1); setSortKey(key) }}
                  onPage={setPage}
                  onPageSize={(size) => { setPageSize(size); setPage(1) }}
                  onSoldDays={setSoldDays}
                  onAnalyze={setReportId}
                />
              </CardContent>
            </Card>
          )}
        </>
      ) : null}

      {helpCard ? <CardHelpDialog card={helpCard} copy={copy} onClose={() => setHelpCard(null)} /> : null}
    </div>
  )
}

function columnsKey(storeId?: number) {
  return `tatabu_products_columns_${storeId ?? getSallaStoreId() ?? getZidStoreId() ?? 'default'}`
}

function readColumns(storeId?: number): string[] {
  try {
    const raw = localStorage.getItem(columnsKey(storeId))
    if (!raw) return DEFAULT_COLUMNS
    const parsed = JSON.parse(raw) as unknown
    if (!Array.isArray(parsed)) return DEFAULT_COLUMNS
    const next = [...new Set(parsed.filter((key): key is string => typeof key === 'string' && COLUMN_KEYS.includes(key)))]
    return next.length ? next : DEFAULT_COLUMNS
  } catch {
    return DEFAULT_COLUMNS
  }
}

function writeColumns(storeId: number | undefined, columns: string[]) {
  localStorage.setItem(columnsKey(storeId), JSON.stringify(columns))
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
  if (preset === 'month') return { from: format(startOfMonth(now), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  if (preset === 'lastmonth') {
    const last = subMonths(now, 1)
    return { from: format(startOfMonth(last), 'yyyy-MM-dd'), to: format(endOfMonth(last), 'yyyy-MM-dd') }
  }
  if (preset === 'all') return { from: ALL_TIME_FROM, to: format(now, 'yyyy-MM-dd') }
  if (preset === 'custom') return { from, to }
  return { from: format(subDays(new Date(), 29), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
}
