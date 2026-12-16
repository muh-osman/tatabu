import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useLocation } from 'react-router-dom'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { useMemo, useState } from 'react'
import { CategoryTable } from '@/components/products/CategoryTable'
import { InsightCards } from '@/components/products/InsightCards'
import { ProductReport } from '@/components/products/ProductReport'
import { ProductTable } from '@/components/products/ProductTable'
import { CardHelpDialog, OrderDialog, RulesDialog } from '@/components/products/RulesDialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input, Select } from '@/components/ui/input'
import { api, getSallaStoreId, getZidStoreId, isZidAnalyticsPath, type ProductInsightRules, type Store } from '@/lib/api'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { getProductsCopy } from '@/lib/i18n/dashboardCopy'
import {
  CARD_ORDER,
  COLUMN_KEYS,
  DEFAULT_COLUMNS,
  applyProductFilters,
  categoryNames,
  loadCardOrder,
  loadColumns,
  rowsForCard,
  saveCardOrder,
  saveColumns,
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
  const queryClient = useQueryClient()
  const [preset, setPreset] = useState('30')
  const [from, setFrom] = useState(format(subDays(new Date(), 29), 'yyyy-MM-dd'))
  const [to, setTo] = useState(format(new Date(), 'yyyy-MM-dd'))
  const [soldDays, setSoldDays] = useState(30)
  const [search, setSearch] = useState('')
  const [stock, setStock] = useState<'all' | 'in' | 'out'>('all')
  const [category, setCategory] = useState('')
  const [selectedCard, setSelectedCard] = useState('')
  const [mode, setMode] = useState<'products' | 'categories'>('products')
  const [reportId, setReportId] = useState<number | null>(null)
  const [sortKey, setSortKey] = useState<SortKey>('last_view_at')
  const [direction, setDirection] = useState(-1)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(25)
  const [columns, setColumns] = useState(loadColumns)
  const [cardOrder, setCardOrder] = useState(loadCardOrder)
  const [rulesOpen, setRulesOpen] = useState(false)
  const [cardsOpen, setCardsOpen] = useState(false)
  const [columnsOpen, setColumnsOpen] = useState(false)
  const [helpCard, setHelpCard] = useState<string | null>(null)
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
  const rulesMutation = useMutation({
    mutationFn: (rules: ProductInsightRules) => api.updateProductInsightRules(rules),
    onSuccess: async () => {
      setRulesOpen(false)
      await queryClient.invalidateQueries({ queryKey: ['products'] })
    },
  })

  const rows = productsQuery.data?.data ?? []
  const categories = categoryNames(rows)
  const filtered = useMemo(
    () => applyProductFilters(rows, search, stock, category),
    [rows, search, stock, category],
  )
  const tableRows = useMemo(
    () => sortProducts(rowsForCard(filtered, selectedCard), sortKey, direction),
    [filtered, selectedCard, sortKey, direction],
  )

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

  function moveCard(key: string, delta: -1 | 1) {
    setCardOrder((order) => {
      const index = order.indexOf(key)
      const nextIndex = index + delta
      if (index < 0 || nextIndex < 0 || nextIndex >= order.length) return order
      const next = [...order]
      const [item] = next.splice(index, 1)
      next.splice(nextIndex, 0, item)
      saveCardOrder(next)
      return next
    })
  }

  function toggleColumn(key: string) {
    setColumns((current) => {
      const next = current.includes(key) ? current.filter((item) => item !== key) : [...current, key]
      const saved = next.length > 0 ? next : [...DEFAULT_COLUMNS]
      saveColumns(saved)
      return saved
    })
  }

  const cardLabels = Object.fromEntries(CARD_ORDER.map((card) => [card, copy.cards[card].label]))
  const selectedLabel = selectedCard ? copy.cards[selectedCard as keyof typeof copy.cards]?.label : ''

  return (
    <div className="min-w-0 space-y-5">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{copy.title}</h1>
        <p className="mt-2 max-w-3xl text-sm leading-7 text-[var(--color-muted-foreground)]">{copy.subtitle}</p>
      </div>

      <div className="flex flex-wrap items-center gap-2">
        <Input className="w-full sm:w-72" value={search} placeholder={copy.search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
        <Select className="w-40" value={preset} onChange={(event) => { setPreset(event.target.value); setPage(1) }}>
          <option value="today">{common.today}</option>
          <option value="yesterday">{common.yesterday}</option>
          <option value="month">{common.thisMonth}</option>
          <option value="lastmonth">{common.lastMonth}</option>
          <option value="30">{copy.last30}</option>
          <option value="all">{copy.allTime}</option>
          <option value="custom">{copy.custom}</option>
        </Select>
        <Select className="w-36" value={stock} onChange={(event) => { setStock(event.target.value as 'all' | 'in' | 'out'); setPage(1) }}>
          <option value="all">{copy.stockAll}</option>
          <option value="in">{copy.stockIn}</option>
          <option value="out">{copy.stockOut}</option>
        </Select>
        <Select className="w-44" value={category} onChange={(event) => { setCategory(event.target.value); setPage(1) }}>
          <option value="">{copy.allCategories}</option>
          {categories.map((name) => <option key={name} value={name}>{name}</option>)}
        </Select>
        <Select className="w-56" value={sortKey} onChange={(event) => { setSortKey(event.target.value as SortKey); setDirection(-1); setPage(1) }}>
          {Object.entries(copy.sorts).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
        </Select>
        <Button variant="outline" onClick={() => setColumnsOpen(true)}>{copy.customizeColumns}</Button>
        <Button variant="outline" onClick={() => setCardsOpen(true)}>{copy.customizeCards}</Button>
        <Button variant="outline" onClick={() => setRulesOpen(true)}>{copy.rules}</Button>
        <Button variant="outline" onClick={() => { setMode('categories'); setReportId(null); setSelectedCard('categories') }}>{copy.categories}</Button>
      </div>

      {preset === 'custom' ? (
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
          <InsightCards
            order={cardOrder}
            rows={filtered}
            categoryCount={categoryNames(filtered).length}
            selected={selectedCard}
            copy={copy}
            onSelect={selectCard}
            onHelp={setHelpCard}
          />
          {selectedCard && selectedLabel ? (
            <div className="flex items-center justify-between rounded-xl border bg-white px-3 py-2 text-sm">
              <span>{copy.cardFilter}: <b>{selectedLabel}</b></span>
              <Button variant="ghost" size="sm" onClick={() => { setSelectedCard(''); setMode('products') }}>{copy.clearFilter}</Button>
            </div>
          ) : null}
          {reportId ? (
            reportQuery.isLoading ? <p className="text-sm">{copy.loading}</p>
              : reportQuery.isError ? <p className="text-sm text-red-600">{copy.loadFailed}</p>
                : reportQuery.data ? <ProductReport report={reportQuery.data.data} copy={copy} onBack={() => setReportId(null)} />
                  : null
          ) : mode === 'categories' ? (
            <CategoryTable
              rows={filtered}
              copy={copy}
              onOpen={(name) => { setCategory(name); setMode('products'); setSelectedCard(''); setPage(1) }}
            />
          ) : (
            <ProductTable
              rows={tableRows}
              columns={columns}
              sortKey={sortKey}
              direction={direction}
              page={page}
              pageSize={pageSize}
              soldDays={soldDays}
              copy={copy}
              onSort={(key) => { setDirection((current) => sortKey === key ? current * -1 : -1); setSortKey(key) }}
              onPage={setPage}
              onPageSize={(size) => { setPageSize(size); setPage(1) }}
              onSoldDays={setSoldDays}
              onAnalyze={setReportId}
            />
          )}
        </>
      ) : null}

      {rulesOpen && productsQuery.data ? (
        <RulesDialog
          rules={productsQuery.data.rules}
          saving={rulesMutation.isPending}
          error={rulesMutation.error instanceof Error ? rulesMutation.error.message : null}
          copy={copy}
          onClose={() => setRulesOpen(false)}
          onSave={(rules) => rulesMutation.mutate(rules)}
        />
      ) : null}
      {helpCard ? <CardHelpDialog card={helpCard} copy={copy} onClose={() => setHelpCard(null)} /> : null}
      {cardsOpen ? (
        <OrderDialog
          title={copy.customizeCards}
          hint={copy.cardsHint}
          items={cardOrder}
          labels={cardLabels}
          copy={copy}
          onClose={() => setCardsOpen(false)}
          onMove={moveCard}
        />
      ) : null}
      {columnsOpen ? (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onMouseDown={() => setColumnsOpen(false)}>
          <div role="dialog" aria-modal="true" className="max-h-[85vh] w-full max-w-lg overflow-auto rounded-2xl bg-white p-5" onMouseDown={(event) => event.stopPropagation()}>
            <div className="flex items-center justify-between gap-3">
              <h2 className="text-lg font-bold">{copy.customizeColumns}</h2>
              <Button variant="outline" size="sm" onClick={() => setColumnsOpen(false)}>{copy.close}</Button>
            </div>
            <p className="mt-2 text-sm text-[var(--color-muted-foreground)]">{copy.columnsHint}</p>
            <div className="mt-4 flex flex-wrap gap-2">
              {COLUMN_KEYS.map((key) => {
                const selected = columns.includes(key)
                return (
                  <button
                    key={key}
                    type="button"
                    className={`rounded-full border px-3 py-1 text-sm ${selected ? 'bg-[var(--color-primary)] text-white' : ''}`}
                    onClick={() => toggleColumn(key)}
                  >
                    {selected ? `${columns.indexOf(key) + 1}. ` : ''}{copy.columns[key as keyof typeof copy.columns]}
                  </button>
                )
              })}
            </div>
          </div>
        </div>
      ) : null}
    </div>
  )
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
  return { from: format(subDays(now, 29), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
}
