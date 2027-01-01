import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useMemo, useState } from 'react'
import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { CARD_KINDS, CARD_ORDER, cardValue } from '@/lib/productInsights'
import type { CardAvailability, ProductPerformanceRow } from '@/lib/api'
import type { PublicLang } from '@/lib/publicLang'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { formatNumber } from '@/lib/utils'

const PAGE_SIZE = 4

const KIND_BADGE: Record<(typeof CARD_KINDS)[keyof typeof CARD_KINDS], string> = {
  metric: 'bg-[#E7EEF6] text-[#3D6A9A]',
  alert: 'bg-[#FDE8D4] text-[#D97706]',
  growth: 'bg-[#E4F4EA] text-[#2F7D4A]',
  decline: 'bg-[#F8E6E6] text-[#B42318]',
  performance: 'bg-[#EEE8F8] text-[#5B4B8A]',
  opportunity: 'bg-[#E5F4F2] text-[#0F766E]',
  behavior: 'bg-[#F3EEE6] text-[#8A6232]',
}

export function InsightCards({
  rows,
  storeRows,
  categoryCount,
  selected,
  copy,
  lang,
  availability,
  onSelect,
  onHelp,
}: {
  rows: ProductPerformanceRow[]
  storeRows: ProductPerformanceRow[]
  categoryCount: number
  selected: string
  copy: ProductsCopy
  lang: PublicLang
  availability?: CardAvailability
  onSelect: (card: string) => void
  onHelp: (card: string) => void
}) {
  const [page, setPage] = useState(0)
  const pages = Math.max(1, Math.ceil(CARD_ORDER.length / PAGE_SIZE))
  const visible = useMemo(() => CARD_ORDER.slice(page * PAGE_SIZE, page * PAGE_SIZE + PAGE_SIZE), [page])
  const PreviousIcon = lang === 'en' ? ChevronLeft : ChevronRight
  const NextIcon = lang === 'en' ? ChevronRight : ChevronLeft

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-sm font-semibold">{copy.cardsSummary}</h2>
        <p className="text-xs text-[var(--color-muted-foreground)]">{copy.cardsVisible}</p>
      </div>
      <div className="flex items-center gap-2">
        <Button
          variant="outline"
          size="sm"
          className="size-8 shrink-0 rounded-full bg-white p-0 text-[var(--color-muted-foreground)] shadow-sm hover:bg-[var(--color-muted)] disabled:opacity-35"
          disabled={page <= 0}
          onClick={() => setPage((current) => Math.max(0, current - 1))}
          aria-label={copy.previous}
        >
          <PreviousIcon className="size-4" strokeWidth={2.25} />
        </Button>
        <div className="grid min-w-0 flex-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {visible.map((card) => {
            const meta = copy.cards[card]
            const source = card === 'count' || card === 'categories' ? storeRows : rows
            const value = cardValue(card, source, categoryCount, availability)
            const ready = availability?.[card]?.ready !== false
            const reason = availability?.[card]?.reason
            const hint = !ready
              ? (
                reason === 'orders_failed' ? copy.ordersFailed
                  : reason === 'orders_pending' ? copy.syncingOrders
                    : reason === 'catalog_failed' ? copy.catalogFailed
                      : reason === 'catalog_pending' ? copy.syncingCatalog
                        : copy.collectingTracking
              )
              : meta.hint
            const active = selected === card
            const kind = CARD_KINDS[card]
            return (
              <Card
                key={card}
                className={active ? 'border-[var(--color-primary)] bg-[var(--color-primary)]/5 shadow-md ring-2 ring-[var(--color-primary)]/30' : undefined}
              >
                <CardContent className="px-5 py-4">
                  <div className="flex items-start justify-between gap-2">
                    <button type="button" className="min-w-0 flex-1 cursor-pointer text-start" aria-pressed={active} onClick={() => { if (ready) onSelect(card) }}>
                      <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${KIND_BADGE[kind]}`}>{copy[kind]}</span>
                      <span className="mt-1 flex min-h-10 items-start text-sm font-medium leading-5">{meta.label}</span>
                      <strong className="mt-1 block text-2xl font-semibold tabular-nums tracking-tight">
                        {value == null ? '—' : formatNumber(value)}
                      </strong>
                      <span className="mt-1 block text-xs text-[var(--color-muted-foreground)]">{hint}</span>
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
        <Button
          variant="outline"
          size="sm"
          className="size-8 shrink-0 rounded-full bg-white p-0 text-[var(--color-muted-foreground)] shadow-sm hover:bg-[var(--color-muted)] disabled:opacity-35"
          disabled={page >= pages - 1}
          onClick={() => setPage((current) => Math.min(pages - 1, current + 1))}
          aria-label={copy.next}
        >
          <NextIcon className="size-4" strokeWidth={2.25} />
        </Button>
      </div>
      <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-2">
        <span className="text-xs tabular-nums text-[var(--color-muted-foreground)]">
          {copy.cardsPage.replace('{page}', String(page + 1)).replace('{pages}', String(pages))}
        </span>
        <div className="flex items-center justify-center gap-1.5">
          {Array.from({ length: pages }, (_, index) => {
            const active = index === page
            return (
              <button
                key={index}
                type="button"
                className={active ? 'h-2 w-6 rounded-full bg-[var(--color-primary)]' : 'size-2 rounded-full bg-[#D5DBE3]'}
                aria-label={copy.cardsPage.replace('{page}', String(index + 1)).replace('{pages}', String(pages))}
                aria-current={active ? 'true' : undefined}
                onClick={() => setPage(index)}
              />
            )
          })}
        </div>
        <p className="text-end text-xs text-[var(--color-muted-foreground)]">{copy.cardsSelectHint}</p>
      </div>
    </div>
  )
}
