import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useMemo, useState } from 'react'
import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { CARD_KINDS, CARD_ORDER, cardValue } from '@/lib/productInsights'
import type { ProductPerformanceRow } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { formatNumber } from '@/lib/utils'

const PAGE_SIZE = 4

export function InsightCards({
  rows,
  storeRows,
  categoryCount,
  selected,
  copy,
  onSelect,
  onHelp,
}: {
  rows: ProductPerformanceRow[]
  storeRows: ProductPerformanceRow[]
  categoryCount: number
  selected: string
  copy: ProductsCopy
  onSelect: (card: string) => void
  onHelp: (card: string) => void
}) {
  const [page, setPage] = useState(0)
  const pages = Math.max(1, Math.ceil(CARD_ORDER.length / PAGE_SIZE))
  const visible = useMemo(() => CARD_ORDER.slice(page * PAGE_SIZE, page * PAGE_SIZE + PAGE_SIZE), [page])

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-sm font-semibold">{copy.cardsSummary}</h2>
          <p className="text-xs text-[var(--color-muted-foreground)]">{copy.cardsVisible}</p>
        </div>
        <div className="flex items-center gap-2">
          <Button variant="outline" size="sm" disabled={page <= 0} onClick={() => setPage((current) => Math.max(0, current - 1))} aria-label={copy.previous}>
            <ChevronRight className="size-4 ltr:hidden" />
            <ChevronLeft className="hidden size-4 ltr:block" />
          </Button>
          <span className="min-w-14 text-center text-xs tabular-nums text-[var(--color-muted-foreground)]">
            {copy.cardsPage.replace('{page}', String(page + 1)).replace('{pages}', String(pages))}
          </span>
          <Button variant="outline" size="sm" disabled={page >= pages - 1} onClick={() => setPage((current) => Math.min(pages - 1, current + 1))} aria-label={copy.next}>
            <ChevronLeft className="size-4 ltr:hidden" />
            <ChevronRight className="hidden size-4 ltr:block" />
          </Button>
        </div>
      </div>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {visible.map((card) => {
          const meta = copy.cards[card]
          const source = card === 'count' || card === 'categories' ? storeRows : rows
          const value = cardValue(card, source, categoryCount)
          const active = selected === card
          const kind = CARD_KINDS[card]
          return (
            <Card key={card} className={active ? 'border-[var(--color-primary)]' : undefined}>
              <CardContent className="px-5 py-4">
                <div className="flex items-start justify-between gap-2">
                  <button type="button" className="min-w-0 flex-1 cursor-pointer text-start" aria-pressed={active} onClick={() => onSelect(card)}>
                    <span className="text-xs text-[var(--color-muted-foreground)]">{copy[kind]}</span>
                    <span className="mt-1 flex min-h-10 items-start text-sm font-medium leading-5">{meta.label}</span>
                    <strong className="mt-1 block text-2xl font-semibold tabular-nums tracking-tight">
                      {value == null ? '—' : formatNumber(value)}
                    </strong>
                    <span className="mt-1 block text-xs text-[var(--color-muted-foreground)]">{meta.hint}</span>
                  </button>
                  <button
                    type="button"
                    className="cursor-pointer text-sm text-[var(--color-muted-foreground)]"
                    aria-label={`${copy.help}: ${meta.label}`}
                    onClick={() => onHelp(card)}
                  >
                    ⓘ
                  </button>
                </div>
              </CardContent>
            </Card>
          )
        })}
      </div>
    </div>
  )
}
