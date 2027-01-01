import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import type { ProductPerformanceRow } from '@/lib/api'
import { SOLD_DAYS, shortProductName, type SortKey } from '@/lib/productInsights'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatNumber, formatPercent, formatProductAgo, formatProductPrice } from '@/lib/utils'
import type { PublicLang } from '@/lib/publicLang'

export function ProductTable({
  rows,
  columns,
  sortKey,
  direction,
  page,
  pageSize,
  soldDays,
  copy,
  lang,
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
  lang: PublicLang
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
        <Table className="min-w-[960px]">
          <TableHeader>
            <TableRow>
              <TableHead className="sticky start-0 z-20 min-w-[14rem] whitespace-nowrap bg-white">{copy.product}</TableHead>
              {columns.map((column) => (
                <TableHead key={column} className="whitespace-nowrap text-end">
                  {column === 'sold_window' ? (
                    <div className="inline-flex items-center justify-end gap-2">
                      <button type="button" className="font-medium" onClick={() => onSort('sold_window')}>
                        {copy.columns.sold_window.replace('30', String(soldDays))} {sortKey === 'sold_window' ? (direction < 0 ? '↓' : '↑') : ''}
                      </button>
                      <Select className="h-8 w-20" value={soldDays} onChange={(event) => onSoldDays(Number(event.target.value))}>
                        {SOLD_DAYS.map((days) => (
                          <option key={days} value={days}>{days}</option>
                        ))}
                      </Select>
                    </div>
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
            ) : slice.map((row) => {
              const fullName = row.name || copy.unnamedProduct
              return (
                <TableRow key={row.id}>
                  <TableCell className="sticky start-0 z-10 bg-white">
                    <div className="flex min-w-56 items-center gap-2">
                      {row.image_url ? (
                        <img src={row.image_url} alt="" className="h-12 w-12 rounded-lg object-cover" />
                      ) : (
                        <div className="grid h-12 w-12 place-items-center rounded-lg bg-[var(--color-muted)] text-[10px] text-[var(--color-muted-foreground)]">no image</div>
                      )}
                      <div className="min-w-0">
                        {row.url ? (
                          <a href={row.url} target="_blank" rel="noreferrer" className="block max-w-[16rem] truncate text-sm font-semibold hover:underline" title={fullName}>
                            {shortProductName(fullName)}
                          </a>
                        ) : (
                          <p className="max-w-[16rem] truncate text-sm font-semibold" title={fullName}>{shortProductName(fullName)}</p>
                        )}
                        <div className="mt-2">
                          <button
                            type="button"
                            className="rounded-md border bg-[var(--color-muted)]/60 px-2 py-1 text-[11px] font-medium hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]"
                            onClick={() => onAnalyze(row.id)}
                          >
                            {copy.analyze}
                          </button>
                        </div>
                      </div>
                    </div>
                  </TableCell>
                  {columns.map((column) => (
                    <TableCell key={column} className="whitespace-nowrap text-end text-sm font-medium tabular-nums">
                      {formatColumn(row, column, copy, lang)}
                    </TableCell>
                  ))}
                </TableRow>
              )
            })}
          </TableBody>
        </Table>
      </div>
      <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
        <p>{copy.showing.replace('{from}', String(from)).replace('{to}', String(to)).replace('{total}', String(rows.length))}</p>
        <div className="flex items-center gap-2">
          <Button variant="outline" size="sm" disabled={current <= 1} onClick={() => onPage(current - 1)}>{copy.previous}</Button>
          <span>{current} / {pages}</span>
          <Button variant="outline" size="sm" disabled={current >= pages} onClick={() => onPage(current + 1)}>{copy.next}</Button>
          <Select className="h-8 w-[4.5rem]" value={pageSize} onChange={(event) => onPageSize(Number(event.target.value))} aria-label={copy.pageSize}>
            {[5, 10, 25, 50, 100].map((size) => <option key={size} value={size}>{size}</option>)}
          </Select>
        </div>
      </div>
    </div>
  )
}

function isSortKey(column: string): column is SortKey {
  return [
    'unique_visitors', 'add_to_cart', 'buyers', 'conversion_rate', 'sales', 'quantity_sold',
    'add_to_cart_rate', 'last_view_at', 'last_purchase_at', 'price',
    'inventory_quantity', 'sold_window', 'engaged_rate', 'bounce_rate',
  ].includes(column)
}

function columnLabel(copy: ProductsCopy, column: string) {
  return copy.columns[column as keyof typeof copy.columns] ?? column
}

function formatColumn(row: ProductPerformanceRow, column: string, copy: ProductsCopy, lang: PublicLang) {
  switch (column) {
    case 'published':
      if (row.status === 'unknown') return '—'
      return row.published ? copy.visible : copy.hidden
    case 'last_view_at':
      return formatProductAgo(row.last_view_at, lang)
    case 'last_purchase_at':
      return formatProductAgo(row.last_purchase_at, lang)
    case 'price':
      return formatProductPrice(row.price, row.currency)
    case 'inventory_quantity':
      if (row.inventory_infinite) return copy.unlimited
      if (row.inventory_quantity == null) return '—'
      if (row.inventory_quantity === 0) return copy.outOfStock
      return formatNumber(row.inventory_quantity)
    case 'sold_window':
    case 'quantity_sold':
    case 'unique_visitors':
    case 'add_to_cart':
    case 'buyers':
      return formatNumber(row[column])
    case 'add_to_cart_rate':
    case 'conversion_rate':
    case 'bounce_rate':
    case 'engaged_rate':
      return formatPercent(row[column], 0)
    case 'sales':
      return formatProductPrice(row.sales, row.currency)
    default:
      return '—'
  }
}
