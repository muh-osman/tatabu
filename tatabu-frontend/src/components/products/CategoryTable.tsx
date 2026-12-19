import type { ProductCategoryRow } from '@/lib/api'
import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatNumber, formatPercent, formatProductPrice } from '@/lib/utils'

export function CategoryTable({
  rows,
  copy,
  onOpen,
}: {
  rows: ProductCategoryRow[]
  copy: ProductsCopy
  onOpen: (category: string) => void
}) {
  return (
    <div className="overflow-x-auto rounded-2xl border bg-white">
      <Table>
        <TableHeader>
          <TableRow>
            <TableHead className="whitespace-nowrap">{copy.category}</TableHead>
            <TableHead className="whitespace-nowrap text-end">{copy.productsCount}</TableHead>
            <TableHead className="whitespace-nowrap text-end">{copy.visitors}</TableHead>
            <TableHead className="whitespace-nowrap text-end">{copy.buyers}</TableHead>
            <TableHead className="whitespace-nowrap text-end">{copy.conversion}</TableHead>
            <TableHead className="whitespace-nowrap text-end">{copy.sales}</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {rows.length === 0 ? (
            <TableRow><TableCell colSpan={6}>{copy.noResults}</TableCell></TableRow>
          ) : rows.map((row) => (
            <TableRow key={row.name}>
              <TableCell>
                <button type="button" className="font-medium hover:underline" onClick={() => onOpen(row.name)}>
                  {row.name || copy.uncategorized}
                </button>
              </TableCell>
              <TableCell className="text-end tabular-nums">{formatNumber(row.products_count)}</TableCell>
              <TableCell className="text-end tabular-nums">{formatNumber(row.unique_visitors)}</TableCell>
              <TableCell className="text-end tabular-nums">{formatNumber(row.buyers)}</TableCell>
              <TableCell className="text-end tabular-nums">{formatPercent(row.conversion_rate, 0)}</TableCell>
              <TableCell className="text-end tabular-nums">{formatProductPrice(row.sales, 'SAR')}</TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </div>
  )
}
