import type { ProductPerformanceRow } from '@/lib/api'
import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatCurrency, formatNumber, formatPercent } from '@/lib/utils'

export function CategoryTable({
  rows,
  copy,
  onOpen,
}: {
  rows: ProductPerformanceRow[]
  copy: ProductsCopy
  onOpen: (category: string) => void
}) {
  const groups = new Map<string, ProductPerformanceRow[]>()
  for (const row of rows) {
    const name = row.category_name || ''
    groups.set(name, [...(groups.get(name) ?? []), row])
  }
  const categories = [...groups.entries()].sort((a, b) => b[1].length - a[1].length)

  return (
    <div className="overflow-x-auto rounded-2xl border bg-white">
      <Table>
        <TableHeader>
          <TableRow>
            <TableHead>{copy.category}</TableHead>
            <TableHead>{copy.productsCount}</TableHead>
            <TableHead>{copy.visitors}</TableHead>
            <TableHead>{copy.buyers}</TableHead>
            <TableHead>{copy.conversion}</TableHead>
            <TableHead>{copy.sales}</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {categories.length === 0 ? (
            <TableRow><TableCell colSpan={6}>{copy.noResults}</TableCell></TableRow>
          ) : categories.map(([name, items]) => {
            const visitors = items.reduce((sum, item) => sum + item.unique_visitors, 0)
            const buyers = items.reduce((sum, item) => sum + item.buyers, 0)
            const sales = items.reduce((sum, item) => sum + item.sales, 0)
            return (
              <TableRow key={name || 'none'}>
                <TableCell>
                  <button type="button" className="font-medium hover:underline" onClick={() => onOpen(name)}>
                    {name || copy.uncategorized}
                  </button>
                </TableCell>
                <TableCell>{formatNumber(items.length)}</TableCell>
                <TableCell>{formatNumber(visitors)}</TableCell>
                <TableCell>{formatNumber(buyers)}</TableCell>
                <TableCell>{formatPercent(visitors > 0 ? (buyers / visitors) * 100 : null, 0)}</TableCell>
                <TableCell>{formatCurrency(sales)}</TableCell>
              </TableRow>
            )
          })}
        </TableBody>
      </Table>
    </div>
  )
}
