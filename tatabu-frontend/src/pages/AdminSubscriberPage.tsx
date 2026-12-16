import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import {
  AdminModal,
  Field,
  StatCard,
  StatusBadge,
  accountLabel,
  auditText,
  connectionLabel,
  fieldClass,
  formatWhen,
  limitLabel,
  money,
  platformLabel,
  refreshBilling,
  subscriptionLabel,
} from '@/components/admin/billing'
import { PaymentForm } from '@/components/admin/PaymentForm'
import { SubscriberForm } from '@/components/admin/SubscriberForm'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { api, type AdminPayment } from '@/lib/api'
import { getAdminBillingCopy } from '@/lib/i18n/adminBillingCopy'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'
import { cn } from '@/lib/utils'

const TABS = ['overview', 'subscription', 'stores', 'ads', 'usage', 'activity', 'notes'] as const
type Tab = (typeof TABS)[number]

export function AdminSubscriberPage() {
  const { id = '' } = useParams()
  const subscriberId = Number(id)
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const { lang } = usePublicLang()
  const t = getAdminBillingCopy(lang)
  const common = getCommonCopy(lang)
  const queryClient = useQueryClient()
  const requested = params.get('tab')
  const tab: Tab = TABS.includes(requested as Tab) ? (requested as Tab) : 'overview'
  const [dialog, setDialog] = useState<null | 'edit' | 'extend' | 'price' | 'payment' | 'store' | 'ad'>(null)
  const [notice, setNotice] = useState('')
  const [days, setDays] = useState('30')
  const [price, setPrice] = useState('')
  const [note, setNote] = useState<string | null>(null)
  const [linkName, setLinkName] = useState('')
  const [linkConfirmed, setLinkConfirmed] = useState(false)
  const [formError, setFormError] = useState('')

  const subscriber = useQuery({
    queryKey: ['admin-subscriber', subscriberId],
    queryFn: () => api.adminSubscriber(subscriberId),
    enabled: Number.isFinite(subscriberId) && subscriberId > 0,
  })
  const plans = useQuery({
    queryKey: ['admin-plans'],
    queryFn: () => api.adminPlans(),
    enabled: dialog === 'edit',
  })

  const user = subscriber.data?.data
  const noteValue = note ?? user?.admin_note ?? ''
  const separator = lang === 'ar' ? '، ' : ', '

  function setTab(next: Tab) {
    setParams({ tab: next }, { replace: true })
  }

  function fail(error: Error) {
    setFormError(error.message)
  }

  const suspend = useMutation({
    mutationFn: () => api.suspendAdminSubscriber(subscriberId),
    onSuccess: () => refreshBilling(queryClient),
    onError: fail,
  })
  const invite = useMutation({
    mutationFn: () => api.inviteAdminSubscriber(subscriberId),
    onSuccess: async () => {
      setNotice(t.inviteDone)
      await refreshBilling(queryClient)
    },
    onError: fail,
  })
  const extend = useMutation({
    mutationFn: () => api.extendAdminSubscriber(subscriberId, Number(days)),
    onSuccess: async () => {
      setDialog(null)
      await refreshBilling(queryClient)
    },
    onError: fail,
  })
  const setCustomPrice = useMutation({
    mutationFn: () => api.setAdminSubscriberPrice(subscriberId, Number(price)),
    onSuccess: async () => {
      setDialog(null)
      await refreshBilling(queryClient)
    },
    onError: fail,
  })
  const saveNote = useMutation({
    mutationFn: () => api.saveAdminSubscriberNote(subscriberId, noteValue),
    onSuccess: () => refreshBilling(queryClient),
    onError: fail,
  })
  const linkNote = useMutation({
    mutationFn: () => api.noteAdminSubscriberLink(subscriberId, { kind: dialog === 'ad' ? 'ad' : 'store', name: linkName.trim() }),
    onSuccess: async () => {
      setDialog(null)
      setLinkName('')
      setLinkConfirmed(false)
      await refreshBilling(queryClient)
      setTab('activity')
    },
    onError: fail,
  })

  if (!Number.isFinite(subscriberId) || subscriberId <= 0) {
    return <p className="text-sm text-rose-700">{common.errorGeneric}</p>
  }
  if (subscriber.isLoading) return <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p>
  if (subscriber.isError || !user) return <p className="text-sm text-rose-700">{subscriber.error?.message || common.errorGeneric}</p>

  const methodLabel = (method: AdminPayment['method']) => (method === 'bank' ? t.bank : method === 'card' ? t.card : t.other)

  return (
    <div className="min-w-0 space-y-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold sm:text-2xl">{user.name}</h1>
          <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
            {user.store_name || '—'} · {user.platforms.length ? user.platforms.map((item) => platformLabel(item, t)).join(separator) : t.unspecified}
          </p>
        </div>
        <Button variant="outline" onClick={() => navigate('/admin/subscribers')}>
          {t.backToSubscribers}
        </Button>
      </div>

      <div className="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm">
        <p className="font-semibold">
          {t.managing}: {user.name}
        </p>
        <p className="mt-1">{t.ownershipNotice}</p>
      </div>
      {notice ? <p className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{notice}</p> : null}
      {formError ? <p className="text-sm text-rose-700">{formError}</p> : null}

      <div className="grid gap-3 sm:grid-cols-3">
        <StatCard label={t.accountState} value={<StatusBadge status={user.account_status} label={accountLabel(user.account_status, t)} />} />
        <StatCard
          label={t.subscriptionState}
          value={<StatusBadge status={user.subscription_status} label={subscriptionLabel(user.subscription_status, t)} />}
        />
        <StatCard label={t.package} value={user.plan_name || t.noPlan} />
      </div>

      <div className="flex flex-wrap gap-2">
        {TABS.map((item) => (
          <button
            key={item}
            type="button"
            onClick={() => setTab(item)}
            className={cn(
              'cursor-pointer rounded-lg border px-3 py-2 text-sm',
              tab === item ? 'border-[var(--color-primary)] bg-[var(--color-primary)] text-white' : 'bg-white hover:bg-[var(--color-muted)]',
            )}
          >
            {t[tabKey(item)]}
          </button>
        ))}
      </div>

      <section className="space-y-4 rounded-xl border bg-white p-4">
        {tab === 'overview' ? (
          <>
            <h2 className="font-semibold">{t.sectionProfile}</h2>
            <Definition label={t.name} value={user.name} />
            <Definition label={t.email} value={user.email} />
            <Definition label={t.phone} value={user.phone || '—'} />
            <Definition label={t.registered} value={formatWhen(user.created_at)} />
            <Definition label={t.accountState} value={accountLabel(user.account_status, t)} />
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" onClick={() => setDialog('edit')}>
                {t.edit}
              </Button>
              <Button
                variant="outline"
                onClick={() => {
                  if (window.confirm(t.confirmAccount)) suspend.mutate()
                }}
              >
                {user.account_status === 'suspended' ? t.reactivate : t.suspend}
              </Button>
              <Button variant="outline" onClick={() => invite.mutate()}>
                {t.prepareInvite}
              </Button>
            </div>
          </>
        ) : null}

        {tab === 'subscription' ? (
          <>
            <h2 className="font-semibold">{t.currentSubscription}</h2>
            <Definition label={t.package} value={user.plan_name || t.noPlan} />
            <Definition label={t.subscriptionState} value={subscriptionLabel(user.subscription_status, t)} />
            <Definition label={t.price} value={money(user.price, lang)} />
            <Definition label={t.start} value={formatWhen(user.starts_on)} />
            <Definition label={t.end} value={formatWhen(user.ends_on)} />
            <Definition label={t.remaining} value={user.days_remaining === null ? '—' : String(user.days_remaining)} />
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" onClick={() => setDialog('edit')}>
                {t.changePlan}
              </Button>
              <Button
                variant="outline"
                onClick={() => {
                  setFormError('')
                  setDialog('extend')
                }}
              >
                {t.extend}
              </Button>
              <Button
                variant="outline"
                onClick={() => {
                  setPrice(String(user.price))
                  setFormError('')
                  setDialog('price')
                }}
              >
                {t.customPrice}
              </Button>
              <Button
                onClick={() => {
                  setFormError('')
                  setDialog('payment')
                }}
              >
                {t.recordPayment}
              </Button>
            </div>
            <h2 className="font-semibold">{t.payments}</h2>
            <PaymentTable rows={user.payments} t={t} lang={lang} methodLabel={methodLabel} empty={t.noPayments} />
          </>
        ) : null}

        {tab === 'stores' ? (
          <>
            <h2 className="font-semibold">
              {t.storesLinked} ({user.stores_count} / {limitLabel(user.store_limit, user.has_subscription, t)})
            </h2>
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.storeHint}</p>
            {user.stores.length ? (
              user.stores.map((store) => (
                <div key={store.id} className="flex flex-wrap items-center justify-between gap-2 border-b py-3 text-sm">
                  <span>
                    {store.name || '—'} · {platformLabel(store.platform, t)}
                  </span>
                  <StatusBadge status={store.status} label={connectionLabel(store.status, t)} />
                </div>
              ))
            ) : (
              <p className="text-sm text-[var(--color-muted-foreground)]">{t.noStores}</p>
            )}
            <div className="flex flex-wrap gap-2">
              <Button
                onClick={() => {
                  setLinkName('')
                  setLinkConfirmed(false)
                  setFormError('')
                  setDialog('store')
                }}
              >
                {t.helpLinkStore}
              </Button>
              <Button variant="outline" onClick={() => setDialog('edit')}>
                {t.fieldLimit}
              </Button>
            </div>
          </>
        ) : null}

        {tab === 'ads' ? (
          <>
            <h2 className="font-semibold">{t.colAds}</h2>
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.adHint}</p>
            {user.ad_accounts.length ? (
              user.ad_accounts.map((account) => (
                <div key={account.name} className="flex flex-wrap items-center justify-between gap-2 border-b py-3 text-sm">
                  <span>{account.name}</span>
                  <StatusBadge status={account.status} label={connectionLabel(account.status, t)} />
                </div>
              ))
            ) : (
              <p className="text-sm text-[var(--color-muted-foreground)]">{t.noAds}</p>
            )}
            <Button
              onClick={() => {
                setLinkName('TikTok Ads')
                setLinkConfirmed(false)
                setFormError('')
                setDialog('ad')
              }}
            >
              {t.helpLinkAd}
            </Button>
          </>
        ) : null}

        {tab === 'usage' ? (
          <>
            <h2 className="font-semibold">{t.tabUsage}</h2>
            <Definition label={t.lastLogin} value={formatWhen(user.last_login_at)} />
            <Definition label={t.trackingReceived} value={formatWhen(user.last_tracking_at)} />
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.usageNote}</p>
          </>
        ) : null}

        {tab === 'activity' ? (
          user.audit.length ? (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{t.when}</TableHead>
                  <TableHead>{t.actor}</TableHead>
                  <TableHead>{t.auditAction}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {user.audit.map((entry) => (
                  <TableRow key={entry.id}>
                    <TableCell className="whitespace-nowrap">{formatWhen(entry.created_at)}</TableCell>
                    <TableCell>{entry.actor_name}</TableCell>
                    <TableCell>{auditText(entry.action, t, lang)}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          ) : (
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.noAudit}</p>
          )
        ) : null}

        {tab === 'notes' ? (
          <form
            onSubmit={(event) => {
              event.preventDefault()
              setFormError('')
              saveNote.mutate()
            }}
          >
            <h2 className="mb-3 font-semibold">{t.internalNotes}</h2>
            <textarea className={fieldClass} rows={6} value={noteValue} onChange={(event) => setNote(event.target.value)} />
            <Button className="mt-3" type="submit" disabled={saveNote.isPending}>
              {t.saveNotes}
            </Button>
          </form>
        ) : null}
      </section>

      {dialog === 'edit' && plans.data ? (
        <SubscriberForm subscriber={user} plans={plans.data.data} t={t} onClose={() => setDialog(null)} onSaved={() => setDialog(null)} />
      ) : null}
      {dialog === 'edit' && !plans.data ? (
        <AdminModal title={t.editSubscriber} onClose={() => setDialog(null)}>
          <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p>
        </AdminModal>
      ) : null}
      {dialog === 'extend' ? (
        <AdminModal title={t.extendTitle} onClose={() => setDialog(null)}>
          <form
            className="space-y-3"
            onSubmit={(event) => {
              event.preventDefault()
              setFormError('')
              extend.mutate()
            }}
          >
            <Field label={t.extraDays}>
              <Input required type="number" min="1" value={days} onChange={(event) => setDays(event.target.value)} />
            </Field>
            {formError ? <p className="text-sm text-rose-700">{formError}</p> : null}
            <Button type="submit" disabled={extend.isPending}>
              {t.applyExtend}
            </Button>
          </form>
        </AdminModal>
      ) : null}
      {dialog === 'price' ? (
        <AdminModal title={t.customPriceTitle} onClose={() => setDialog(null)}>
          <form
            className="space-y-3"
            onSubmit={(event) => {
              event.preventDefault()
              setFormError('')
              setCustomPrice.mutate()
            }}
          >
            <Field label={t.finalPrice}>
              <Input required type="number" min="0" step="0.01" value={price} onChange={(event) => setPrice(event.target.value)} />
            </Field>
            <p className="text-xs text-[var(--color-muted-foreground)]">{t.priceHint}</p>
            {formError ? <p className="text-sm text-rose-700">{formError}</p> : null}
            <Button type="submit" disabled={setCustomPrice.isPending}>
              {t.savePrice}
            </Button>
          </form>
        </AdminModal>
      ) : null}
      {dialog === 'payment' ? (
        <PaymentForm users={[{ id: user.id, name: user.name }]} userId={user.id} t={t} onClose={() => setDialog(null)} onSaved={() => setDialog(null)} />
      ) : null}
      {dialog === 'store' || dialog === 'ad' ? (
        <AdminModal title={dialog === 'ad' ? t.linkAdTitle : t.linkStoreTitle} onClose={() => setDialog(null)}>
          <form
            className="space-y-3"
            onSubmit={(event) => {
              event.preventDefault()
              setFormError('')
              linkNote.mutate()
            }}
          >
            <p className="rounded-lg bg-sky-50 px-3 py-2 text-sm">{dialog === 'ad' ? t.linkAdNotice : t.linkStoreNotice}</p>
            <Field label={t.linkName}>
              <Input required value={linkName} onChange={(event) => setLinkName(event.target.value)} />
            </Field>
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" required checked={linkConfirmed} onChange={(event) => setLinkConfirmed(event.target.checked)} />
              {t.confirmSimulated}
            </label>
            {formError ? <p className="text-sm text-rose-700">{formError}</p> : null}
            <Button type="submit" disabled={linkNote.isPending}>
              {t.saveRequest}
            </Button>
          </form>
        </AdminModal>
      ) : null}
    </div>
  )
}

function tabKey(tab: Tab): 'tabOverview' | 'tabSubscription' | 'tabStores' | 'tabAds' | 'tabUsage' | 'tabActivity' | 'tabNotes' {
  if (tab === 'overview') return 'tabOverview'
  if (tab === 'subscription') return 'tabSubscription'
  if (tab === 'stores') return 'tabStores'
  if (tab === 'ads') return 'tabAds'
  if (tab === 'usage') return 'tabUsage'
  if (tab === 'activity') return 'tabActivity'
  return 'tabNotes'
}

function Definition({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-center justify-between gap-4 border-b py-2 text-sm">
      <span className="text-[var(--color-muted-foreground)]">{label}</span>
      <span>{value}</span>
    </div>
  )
}

function PaymentTable({
  rows,
  t,
  lang,
  methodLabel,
  empty,
}: {
  rows: AdminPayment[]
  t: ReturnType<typeof getAdminBillingCopy>
  lang: 'ar' | 'en'
  methodLabel: (method: AdminPayment['method']) => string
  empty: string
}) {
  if (!rows.length) return <p className="text-sm text-[var(--color-muted-foreground)]">{empty}</p>
  return (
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
        {rows.map((payment) => (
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
        ))}
      </TableBody>
    </Table>
  )
}
