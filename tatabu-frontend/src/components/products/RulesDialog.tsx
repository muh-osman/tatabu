import { useState } from 'react'
import type { ProductInsightRules } from '@/lib/api'
import type { ProductsCopy } from '@/lib/i18n/dashboardCopy'
import { DEFAULT_RULES, RULE_BOUNDS, RULE_KEYS } from '@/lib/productInsights'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'

export function RulesDialog({
  rules,
  saving,
  error,
  copy,
  onClose,
  onSave,
}: {
  rules: ProductInsightRules
  saving: boolean
  error: string | null
  copy: ProductsCopy
  onClose: () => void
  onSave: (rules: ProductInsightRules) => void
}) {
  const [draft, setDraft] = useState(rules)

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onMouseDown={onClose}>
      <div role="dialog" aria-modal="true" className="max-h-[85vh] w-full max-w-3xl overflow-auto rounded-2xl bg-white p-5" onMouseDown={(event) => event.stopPropagation()}>
        <div className="flex items-center justify-between gap-3">
          <h2 className="text-lg font-bold">{copy.rulesTitle}</h2>
          <Button variant="outline" size="sm" onClick={onClose}>{copy.close}</Button>
        </div>
        <p className="mt-2 text-sm text-[var(--color-muted-foreground)]">{copy.rulesHint}</p>
        <div className="mt-4 grid gap-3 sm:grid-cols-2">
          {RULE_KEYS.map((key) => {
            const [min, max] = RULE_BOUNDS[key]
            return (
              <label key={key} className="text-sm">
                <span className="mb-1 block">{copy.rulesFields[key]}</span>
                <Input
                  type="number"
                  min={min}
                  max={max}
                  required
                  value={draft[key]}
                  onChange={(event) => setDraft({ ...draft, [key]: Number(event.target.value) })}
                />
              </label>
            )
          })}
        </div>
        {error ? <p className="mt-3 text-sm text-red-600">{error}</p> : null}
        <div className="mt-4 flex justify-between gap-2">
          <Button variant="outline" onClick={() => setDraft(DEFAULT_RULES)}>{copy.reset}</Button>
          <Button disabled={saving} onClick={() => onSave(draft)}>{saving ? copy.saving : copy.save}</Button>
        </div>
      </div>
    </div>
  )
}

export function CardHelpDialog({ card, copy, onClose }: { card: string; copy: ProductsCopy; onClose: () => void }) {
  const meta = copy.cards[card as keyof typeof copy.cards]
  if (!meta) return null
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onMouseDown={onClose}>
      <div role="dialog" aria-modal="true" className="w-full max-w-md rounded-2xl bg-white p-5" onMouseDown={(event) => event.stopPropagation()}>
        <div className="flex items-center justify-between gap-3">
          <h2 className="text-lg font-bold">{meta.label}</h2>
          <Button variant="outline" size="sm" onClick={onClose}>{copy.close}</Button>
        </div>
        <p className="mt-3 text-sm leading-7">{meta.help}</p>
      </div>
    </div>
  )
}

export function OrderDialog({
  title,
  hint,
  items,
  labels,
  copy,
  onClose,
  onMove,
}: {
  title: string
  hint: string
  items: string[]
  labels: Record<string, string>
  copy: ProductsCopy
  onClose: () => void
  onMove: (key: string, direction: -1 | 1) => void
}) {
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onMouseDown={onClose}>
      <div role="dialog" aria-modal="true" className="max-h-[85vh] w-full max-w-md overflow-auto rounded-2xl bg-white p-5" onMouseDown={(event) => event.stopPropagation()}>
        <div className="flex items-center justify-between gap-3">
          <h2 className="text-lg font-bold">{title}</h2>
          <Button variant="outline" size="sm" onClick={onClose}>{copy.close}</Button>
        </div>
        <p className="mt-2 text-sm text-[var(--color-muted-foreground)]">{hint}</p>
        <div className="mt-4 space-y-2">
          {items.map((item, index) => (
            <div key={item} className="flex items-center justify-between gap-2 rounded-xl border px-3 py-2">
              <span className="text-sm">{labels[item] ?? item}</span>
              <span className="flex gap-1">
                <Button variant="outline" size="sm" disabled={index === 0} aria-label={copy.moveUp} onClick={() => onMove(item, -1)}>↑</Button>
                <Button variant="outline" size="sm" disabled={index === items.length - 1} aria-label={copy.moveDown} onClick={() => onMove(item, 1)}>↓</Button>
              </span>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}
