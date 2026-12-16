import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import type { ProductPerformanceRow } from '@/lib/api'
import { SOLD_DAYS, type SortKey } from '@/lib/productInsights'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatCurrency, formatDate, formatMoneyAmount, formatNumber, formatPercent } from '@/lib/utils'

export function ProductTable({
  rows,
  columns,
  sortKey,
  direction,
  page,
  pageSize,
  soldDays,
  copy,
  onSort,
  onPage,
  onPageSize,
  onSoldDays,
  onAnalyze,
}: {
  rows: ProductPerformanceRow[]
  columns: string[]
  sortKey: SortKey
  direction: number
  page: number
  pageSize: number
  soldDays: number
  copy: ProductsCopy
  onSort: (key: SortKey) => void
  onPage: (page: number) => void
  onPageSize: (size: number) => void
  onSoldDays: (days: number) => void
  onAnalyze: (id: number) => void
}) {
  const pages = Math.max(1, Math.ceil(rows.length / pageSize))
  const current = Math.min(page, pages)
  const slice = rows.slice((current - 1) * pageSize, current * pageSize)
  const from = rows.length === 0 ? 0 : (current - 1) * pageSize + 1
  const to = Math.min(current * pageSize, rows.length)

  return (
    <div className="space-y-3">
      <div className="overflow-x-auto rounded-2xl border bg-white">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{copy.product}</TableHead>
              {columns.map((column) => (
                <TableHead key={column}>
                  {column === 'sold_window' ? (
                    <label className="flex items-center gap-2">
                      <span>{copy.soldWindow}</span>
                      <Select className="h-8 w-24" value={soldDays} onChange={(event) => onSoldDays(Number(event.target.value))}>
                        {SOLD_DAYS.map((days) => (
                          <option key={days} value={days}>{days}</option>
                        ))}
                      </Select>
                    </label>
                  ) : isSortKey(column) ? (
                    <button type="button" className="font-medium" onClick={() => onSort(column)}>
                      {columnLabel(copy, column)} {sortKey === column ? (direction < 0 ? '↓' : '↑') : ''}
                    </button>
                  ) : (
                    columnLabel(copy, column)
                  )}
                </TableHead>
              ))}
            </TableRow>
          </TableHeader>
          <TableBody>
            {slice.length === 0 ? (
              <TableRow>
                <TableCell colSpan={columns.length + 1}>{copy.noResults}</TableCell>
              </TableRow>
            ) : slice.map((row) => (
              <TableRow key={row.id}>
                <TableCell>
                  <div className="flex min-w-52 items-center gap-3">
                    {row.image_url ? (
                      <img src={row.image_url} alt="" className="h-12 w-12 rounded-lg object-cover" />
                    ) : (
                      <div className="h-12 w-12 rounded-lg bg-[var(--color-muted)]" />
                    )}
                    <div>
                      {row.url ? (
                        <a href={row.url} target="_blank" rel="noreferrer" className="font-semibold hover:underline">
                          {row.name || copy.unnamedProduct}
                        </a>
                      ) : (
                        <p className="font-semibold">{row.name || copy.unnamedProduct}</p>
                      )}
                      <div className="mt-1 flex flex-wrap gap-1 text-xs text-[var(--color-muted-foreground)]">
                        {row.sku ? <span>{row.sku}</span> : null}
                        {!row.inventory_infinite && row.inventory_quantity === 0 ? <span>{copy.outOfStock}</span> : null}
                        {!row.published ? <span>{copy.hidden}</span> : null}
                      </div>
                      <Button variant="ghost" size="sm" className="mt-1 h-7 px-2" onClick={() => onAnalyze(row.id)}>
                        {copy.analyze}
                      </Button>
                    </div>
                  </div>
                </TableCell>
                {columns.map((column) => (
                  <TableCell key={column} className="whitespace-nowrap">{formatColumn(row, column, copy)}</TableCell>
                ))}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
      <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
        <p>{copy.showing.replace('{from}', String(from)).replace('{to}', String(to)).replace('{total}', String(rows.length))}</p>
        <div className="flex items-center gap-2">
          <label className="flex items-center gap-2">
            {copy.pageSize}
            <Select className="h-8 w-20" value={pageSize} onChange={(event) => onPageSize(Number(event.target.value))}>
              {[10, 25, 50].map((size) => <option key={size} value={size}>{size}</option>)}
            </Select>
          </label>
          <Button variant="outline" size="sm" disabled={current <= 1} onClick={() => onPage(current - 1)}>{copy.previous}</Button>
          <span>{current} / {pages}</span>
          <Button variant="outline" size="sm" disabled={current >= pages} onClick={() => onPage(current + 1)}>{copy.next}</Button>
        </div>
      </div>
    </div>
  )
}

function isSortKey(column: string): column is SortKey {
  return [
    'unique_visitors', 'add_to_cart', 'buyers', 'conversion_rate', 'sales', 'quantity_sold',
    'add_to_cart_rate', 'revenue_per_visitor', 'last_view_at', 'last_purchase_at', 'price',
    'inventory_quantity', 'sold_window', 'trend',
  ].includes(column)
}

function columnLabel(copy: ProductsCopy, column: string) {
  return copy.columns[column as keyof typeof copy.columns] ?? column
}

function formatColumn(row: ProductPerformanceRow, column: string, copy: ProductsCopy) {
  switch (column) {
    case 'published':
      return row.published ? copy.visible : copy.hidden
    case 'last_view_at':
      return formatDate(row.last_view_at)
    case 'last_purchase_at':
      return formatDate(row.last_purchase_at)
    case 'price':
      return money(row.price, row.currency)
    case 'inventory_quantity':
      if (row.inventory_infinite) return copy.unlimited
      if (row.inventory_quantity == null) return '—'
      if (row.inventory_quantity === 0) return copy.outOfStock
      return formatNumber(row.inventory_quantity)
    case 'sold_window':
    case 'quantity_sold':
    case 'prior_quantity':
    case 'recent_quantity':
    case 'unique_visitors':
    case 'visits':
    case 'add_to_cart':
    case 'buyers':
      return formatNumber(row[column])
    case 'add_to_cart_rate':
    case 'conversion_rate':
    case 'bounce_rate':
    case 'engaged_rate':
      return formatPercent(row[column], 0)
    case 'trend':
      return row.trend == null ? '—' : `${row.trend > 0 ? '+' : ''}${formatPercent(row.trend, 0)}`
    case 'sales':
    case 'revenue_per_visitor':
    case 'cost_value':
    case 'retail_value':
      return money(row[column], row.currency)
    case 'cost':
      return money(row.cost, row.currency)
    case 'cover_days':
      if (row.cover_days == null) return '—'
      if (row.cover_days === 0) return copy.outOfStock
      if (row.cover_days < 1) return copy.lessThanDay
      return `${formatNumber(Math.floor(row.cover_days))} ${copy.days}`
    case 'category_name':
      return row.category_name || copy.uncategorized
    default:
      return '—'
  }
}

function money(value: number | null, currency: string | null) {
  if (value == null) return '—'
  if (!currency || currency === 'SAR') return formatCurrency(value)
  return `${formatMoneyAmount(value)} ${currency}`
}
