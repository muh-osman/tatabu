import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { METRIC_CARDS, cardValue } from '@/lib/productInsights'
import type { ProductPerformanceRow } from '@/lib/api'
import { formatCurrency, formatNumber } from '@/lib/utils'

export function InsightCards({
  order,
  rows,
  categoryCount,
  selected,
  copy,
  onSelect,
  onHelp,
}: {
  order: string[]
  rows: ProductPerformanceRow[]
  categoryCount: number
  selected: string
  copy: ProductsCopy
  onSelect: (card: string) => void
  onHelp: (card: string) => void
}) {
  return (
    <div className="flex gap-3 overflow-x-auto px-0.5 pt-1 pb-3">
      {order.map((card) => {
        const meta = copy.cards[card as keyof typeof copy.cards]
        if (!meta) return null
        const value = cardValue(card, rows, categoryCount)
        const active = selected === card
        const opportunity = !METRIC_CARDS.has(card)
        return (
          <article
            key={card}
            className="min-w-44 shrink-0 cursor-pointer rounded-2xl border-2 border-[var(--color-border)] bg-white p-3"
            style={active ? { borderColor: 'var(--color-primary)' } : undefined}
          >
            <div className="flex items-start justify-between gap-2">
              <button type="button" className="min-w-0 flex-1 cursor-pointer text-start" aria-pressed={active} onClick={() => onSelect(card)}>
                <span className="block text-xs text-[var(--color-muted-foreground)]">
                  {opportunity ? copy.opportunity : copy.metric}
                </span>
                <span className="mt-1 block text-sm font-medium leading-5">{meta.label}</span>
                <strong className="mt-2 block text-2xl">
                  {value == null ? '—' : card === 'sales' ? formatCurrency(value) : formatNumber(value)}
                </strong>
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
          </article>
        )
      })}
    </div>
  )
}
