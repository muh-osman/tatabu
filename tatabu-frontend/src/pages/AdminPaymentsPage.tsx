import { useQuery } from '@tanstack/react-query'
import { CreditCard } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { StatCard, StatusBadge, formatWhen, money, subscriptionLabel } from '@/components/admin/billing'
import { PaymentForm } from '@/components/admin/PaymentForm'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { api } from '@/lib/api'
import { getAdminBillingCopy } from '@/lib/i18n/adminBillingCopy'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

export function AdminPaymentsPage() {
  const navigate = useNavigate()
  const { lang } = usePublicLang()
  const t = getAdminBillingCopy(lang)
  const common = getCommonCopy(lang)
  const [open, setOpen] = useState(false)
  const billing = useQuery({ queryKey: ['admin-payments'], queryFn: () => api.adminPayments() })
  const stats = billing.data?.stats

  function methodLabel(method: string) {
    if (method === 'bank') return t.bank
    if (method === 'card') return t.card
    return t.other
  }

  return (
    <div className="min-w-0 space-y-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-start gap-2">
          <CreditCard className="mt-1 size-5 shrink-0 text-[var(--color-primary)]" />
          <div>
            <h1 className="text-xl font-bold sm:text-2xl">{t.paymentsTitle}</h1>
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{t.paymentsDesc}</p>
          </div>
        </div>
        <Button onClick={() => setOpen(true)} disabled={!billing.data?.subscriptions.length}>
          {t.recordPayment}
        </Button>
      </div>

      <div className="grid gap-3 sm:grid-cols-3">
        <StatCard label={t.statPaymentsTotal} value={stats ? money(stats.total_amount, lang) : '—'} />
        <StatCard label={t.statPaymentsCount} value={stats?.count ?? '—'} />
        <StatCard label={t.statEnding} value={stats?.ending_soon ?? '—'} />
      </div>

      {billing.isLoading ? <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p> : null}
      {billing.isError ? <p className="text-sm text-rose-700">{billing.error.message}</p> : null}

      <section className="space-y-3 rounded-xl border bg-white p-4">
        <h2 className="font-semibold">{t.subscriptions}</h2>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{t.subscriber}</TableHead>
              <TableHead>{t.plan}</TableHead>
              <TableHead>{t.price}</TableHead>
              <TableHead>{t.end}</TableHead>
              <TableHead>{t.state}</TableHead>
              <TableHead>{t.action}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {billing.data?.subscriptions.length ? (
              billing.data.subscriptions.map((row) => (
                <TableRow key={row.id}>
                  <TableCell>{row.name}</TableCell>
                  <TableCell>{row.plan_name || t.noPlan}</TableCell>
                  <TableCell>{money(row.price, lang)}</TableCell>
                  <TableCell>{formatWhen(row.ends_on)}</TableCell>
                  <TableCell>
                    <StatusBadge status={row.subscription_status} label={subscriptionLabel(row.subscription_status, t)} />
                  </TableCell>
                  <TableCell>
                    <Button variant="outline" size="sm" onClick={() => navigate(`/admin/subscribers/${row.id}?tab=subscription`)}>
                      {t.manageSubscription}
                    </Button>
                  </TableCell>
                </TableRow>
              ))
            ) : (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-[var(--color-muted-foreground)]">
                  {billing.isLoading ? common.loading : t.noResults}
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
      </section>

      <section className="space-y-3 rounded-xl border bg-white p-4">
        <h2 className="font-semibold">{t.paymentLog}</h2>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{t.subscriber}</TableHead>
              <TableHead>{t.amount}</TableHead>
              <TableHead>{t.date}</TableHead>
              <TableHead>{t.method}</TableHead>
              <TableHead>{t.reference}</TableHead>
              <TableHead>{t.state}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {billing.data?.payments.length ? (
              billing.data.payments.map((payment) => (
                <TableRow key={payment.id}>
                  <TableCell>{payment.user_name}</TableCell>
                  <TableCell>{money(payment.amount, lang)}</TableCell>
                  <TableCell>{formatWhen(payment.paid_on)}</TableCell>
                  <TableCell>{methodLabel(payment.method)}</TableCell>
                  <TableCell>{payment.reference || '—'}</TableCell>
                  <TableCell>
                    <StatusBadge status="paid" label={t.paid} />
                  </TableCell>
                </TableRow>
              ))
            ) : (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-[var(--color-muted-foreground)]">
                  {billing.isLoading ? common.loading : t.noPayments}
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
      </section>
      <p className="text-xs text-[var(--color-muted-foreground)]">{t.paymentNote}</p>

      {open && billing.data ? (
        <PaymentForm
          users={billing.data.subscriptions.map((row) => ({ id: row.id, name: row.name }))}
          t={t}
          onClose={() => setOpen(false)}
          onSaved={() => setOpen(false)}
        />
      ) : null}
    </div>
  )
}
