import type { QueryClient } from '@tanstack/react-query'
import { format, parseISO } from 'date-fns'
import type { ReactNode } from 'react'
import type { AdminBillingCopy } from '@/lib/i18n/adminBillingCopy'
import type { BillingAccountStatus, BillingConnection, BillingPlatform, BillingSubscriptionStatus } from '@/lib/api'
import type { PublicLang } from '@/lib/publicLang'
import { cn } from '@/lib/utils'

export function money(value: number, lang: PublicLang) {
  const formatted = Number(value || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })
  return lang === 'ar' ? `${formatted} ر.س` : `SAR ${formatted}`
}

export function todayISO() {
  const date = new Date()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${date.getFullYear()}-${month}-${day}`
}

export function addDays(date: string, days: number) {
  const next = new Date(`${date}T00:00:00`)
  next.setDate(next.getDate() + Number(days))
  const month = String(next.getMonth() + 1).padStart(2, '0')
  const day = String(next.getDate()).padStart(2, '0')
  return `${next.getFullYear()}-${month}-${day}`
}

export function formatWhen(value: string | null | undefined) {
  if (!value) return '—'
  const date = parseISO(value)
  if (Number.isNaN(date.getTime())) return value
  return value.length <= 10 ? format(date, 'yyyy/MM/dd') : format(date, 'yyyy/MM/dd HH:mm')
}

export function accountLabel(status: BillingAccountStatus, t: AdminBillingCopy) {
  if (status === 'suspended') return t.accountSuspended
  if (status === 'pending') return t.accountPending
  return t.accountActive
}

export function subscriptionLabel(status: BillingSubscriptionStatus, t: AdminBillingCopy) {
  if (status === 'active') return t.statusActive
  if (status === 'trial') return t.statusTrial
  if (status === 'expired') return t.statusExpired
  if (status === 'pending_link') return t.statusPendingLink
  return t.statusNone
}

export function connectionLabel(status: BillingConnection | 'paid', t: AdminBillingCopy) {
  if (status === 'connected') return t.connected
  if (status === 'review') return t.review
  if (status === 'paid') return t.paid
  return t.disconnected
}

export function platformLabel(platform: BillingPlatform, t: AdminBillingCopy) {
  return platform === 'zid' ? t.zid : t.salla
}

export function limitLabel(limit: number | null, hasSubscription: boolean, t: AdminBillingCopy) {
  if (!hasSubscription) return '—'
  if (limit === null) return t.unlimited
  return String(limit)
}

export function auditText(action: string, t: AdminBillingCopy, lang: PublicLang) {
  const index = action.indexOf(':')
  const code = index === -1 ? action : action.slice(0, index)
  const detail = index === -1 ? '' : action.slice(index + 1)
  const labels: Record<string, string> = {
    create_account: t.auditCreate,
    create_account_invite: t.auditCreateInvite,
    update_account: t.auditUpdate,
    suspend: t.auditSuspend,
    reactivate: t.auditReactivate,
    invite: t.auditInvite,
    extend: t.auditExtend,
    set_price: t.auditPrice,
    record_payment: t.auditPayment,
    update_note: t.auditNote,
    save_plan: t.auditPlan,
    note_store_link: t.auditStoreLink,
    note_ad_link: t.auditAdLink,
  }
  const label = labels[code] ?? action
  if (!detail) return label
  if (code === 'set_price' || code === 'record_payment') return `${label}: ${money(Number(detail), lang)}`
  if (code === 'extend') return `${label}: ${detail} ${t.days}`
  return `${label}: ${detail}`
}

const tones: Record<string, string> = {
  active: 'border-emerald-200 bg-emerald-50 text-emerald-800',
  connected: 'border-emerald-200 bg-emerald-50 text-emerald-800',
  paid: 'border-emerald-200 bg-emerald-50 text-emerald-800',
  suspended: 'border-rose-200 bg-rose-50 text-rose-800',
  expired: 'border-rose-200 bg-rose-50 text-rose-800',
  disconnected: 'border-rose-200 bg-rose-50 text-rose-800',
  trial: 'border-sky-200 bg-sky-50 text-sky-800',
  pending: 'border-amber-200 bg-amber-50 text-amber-900',
  pending_link: 'border-amber-200 bg-amber-50 text-amber-900',
  review: 'border-amber-200 bg-amber-50 text-amber-900',
  none: 'border-slate-200 bg-slate-100 text-slate-600',
}

export function StatusBadge({ status, label }: { status: string; label: string }) {
  return (
    <span className={cn('inline-flex rounded-md border px-2 py-0.5 text-xs font-medium', tones[status] ?? tones.none)}>
      {label}
    </span>
  )
}

export function StatCard({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="rounded-xl border bg-white px-4 py-4">
      <p className="text-sm text-[var(--color-muted-foreground)]">{label}</p>
      <p className="mt-2 text-2xl font-bold">{value}</p>
    </div>
  )
}

export function AdminModal({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" onClick={onClose}>
      <div
        role="dialog"
        aria-modal="true"
        className="max-h-[92vh] w-full max-w-2xl overflow-auto rounded-2xl bg-white p-5 shadow-lg"
        onClick={(event) => event.stopPropagation()}
      >
        <div className="mb-4 flex items-center justify-between gap-3">
          <h2 className="text-lg font-bold">{title}</h2>
          <button type="button" className="cursor-pointer rounded-md px-2 py-1 text-sm hover:bg-[var(--color-muted)]" onClick={onClose}>
            ✕
          </button>
        </div>
        {children}
      </div>
    </div>
  )
}

export function Field({ label, children, full = false }: { label: string; children: ReactNode; full?: boolean }) {
  return (
    <label className={cn('flex flex-col gap-1.5 text-sm', full && 'sm:col-span-2')}>
      <span className="font-medium">{label}</span>
      {children}
    </label>
  )
}

export const fieldClass =
  'flex min-h-10 w-full rounded-md border border-[var(--color-input)] bg-transparent px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-ring)]'

export function refreshBilling(queryClient: QueryClient) {
  return Promise.all([
    queryClient.invalidateQueries({ queryKey: ['admin-subscribers'] }),
    queryClient.invalidateQueries({ queryKey: ['admin-subscriber'] }),
    queryClient.invalidateQueries({ queryKey: ['admin-plans'] }),
    queryClient.invalidateQueries({ queryKey: ['admin-payments'] }),
    queryClient.invalidateQueries({ queryKey: ['admin-audit'] }),
  ])
}
