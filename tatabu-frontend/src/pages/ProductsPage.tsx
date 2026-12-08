import { useQuery } from '@tanstack/react-query'
import { api, getZidStoreId, type ProductPerformanceRow } from '@/lib/api'
import { Card, CardContent } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { getProductsCopy, type ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { usePublicLang } from '@/lib/publicLang'
import { displayUrl, formatNumber } from '@/lib/utils'

export function ProductsPage() {
  const { lang } = usePublicLang()
  const t = getProductsCopy(lang)
  const meQuery = useQuery({
    queryKey: ['me'],
    queryFn: () => api.me(),
  })

  const selectedId = getZidStoreId()
  const store = meQuery.data?.user.stores.find((item) => item.platform === 'zid' && String(item.id) === selectedId)

  const productsQuery = useQuery({
    queryKey: ['products', store?.id],
    queryFn: () => api.products(),
    enabled: Boolean(store),
  })

  if (meQuery.isLoading) {
    return <p className="text-sm text-[var(--color-muted-foreground)]">{t.loading}</p>
  }

  const rows = productsQuery.data?.data ?? []

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{t.title}</h1>
        <p className="mt-2 max-w-2xl text-sm leading-7 text-[var(--color-muted-foreground)]">
          {t.subtitle}
        </p>
      </div>

      {productsQuery.isLoading ? (
        <p className="text-sm text-[var(--color-muted-foreground)]">{t.loadingProducts}</p>
      ) : productsQuery.isError ? (
        <p className="text-sm text-red-600">
          {productsQuery.error instanceof Error ? productsQuery.error.message : t.loadFailed}
        </p>
      ) : rows.length === 0 ? (
        <Card>
          <CardContent className="pt-6 text-sm leading-7 text-[var(--color-muted-foreground)]">
            {t.empty}
          </CardContent>
        </Card>
      ) : (
        <div className="overflow-x-auto rounded-2xl border bg-white">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t.product}</TableHead>
                <TableHead>{t.views}</TableHead>
                <TableHead>{t.interactions}</TableHead>
                <TableHead>{t.addToCart}</TableHead>
                <TableHead>{t.purchases}</TableHead>
                <TableHead>{t.topSource}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.map((row) => (
                <ProductRow key={row.id} row={row} t={t} />
              ))}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  )
}

function ProductRow({ row, t }: { row: ProductPerformanceRow; t: ProductsCopy }) {
  return (
    <TableRow>
      <TableCell>
        <div className="min-w-40">
          <p className="font-semibold">{row.name || t.unnamedProduct}</p>
          {row.sku ? <p className="text-xs text-[var(--color-muted-foreground)]">{row.sku}</p> : null}
        </div>
      </TableCell>
      <TableCell>{formatNumber(row.views)}</TableCell>
      <TableCell>{formatNumber(row.interactions)}</TableCell>
      <TableCell>{formatNumber(row.add_to_cart)}</TableCell>
      <TableCell>{formatNumber(row.purchases)}</TableCell>
      <TableCell className="max-w-xs">
        {row.top_source ? (
          <span dir="ltr" className="block text-left text-xs break-all">
            {displayUrl(row.top_source.entry_url)}
          </span>
        ) : (
          '—'
        )}
      </TableCell>
    </TableRow>
  )
}
