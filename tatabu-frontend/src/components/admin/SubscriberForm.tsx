import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { AdminModal, Field, addDays, fieldClass, refreshBilling, todayISO } from '@/components/admin/billing'
import { Button } from '@/components/ui/button'
import { Input, Select } from '@/components/ui/input'
import { api, type AdminPlan, type AdminSubscriber, type BillingAccountStatus, type SubscriberInput } from '@/lib/api'
import type { AdminBillingCopy } from '@/lib/i18n/adminBillingCopy'

type FormState = {
  name: string
  email: string
  phone: string
  plan_id: string
  price: string
  starts_on: string
  duration: string
  ends_on: string
  store_limit: string
  pending_trial: boolean
  account_status: BillingAccountStatus
  note: string
  invite: boolean
}

function durationBetween(start: string | null, end: string | null) {
  if (!start || !end) return null
  const days = Math.round((Date.parse(end) - Date.parse(start)) / 864e5)
  return days > 0 ? days : null
}

function initial(subscriber: AdminSubscriber | null, plans: AdminPlan[]): FormState {
  const fallback = plans.find((plan) => plan.enabled) ?? plans[0]
  const planId = subscriber?.plan_id ?? fallback?.id ?? ''
  const plan = plans.find((item) => item.id === planId)
  const start = subscriber?.starts_on || todayISO()
  const duration = durationBetween(subscriber?.starts_on ?? null, subscriber?.ends_on ?? null) ?? plan?.duration_days ?? 30
  return {
    name: subscriber?.name ?? '',
    email: subscriber?.email ?? '',
    phone: subscriber?.phone ?? '',
    plan_id: planId ? String(planId) : '',
    price: String(subscriber?.price ?? plan?.price ?? 0),
    starts_on: subscriber?.starts_on || start,
    duration: String(duration),
    ends_on: subscriber?.ends_on || addDays(start, duration),
    store_limit: subscriber
      ? subscriber.store_limit == null
        ? ''
        : String(subscriber.store_limit)
      : plan?.store_limit == null
        ? ''
        : String(plan.store_limit),
    pending_trial: subscriber ? subscriber.pending_trial : plan?.slug === 'trial',
    account_status: subscriber?.account_status ?? 'pending',
    note: subscriber?.admin_note ?? '',
    invite: !subscriber,
  }
}

export function SubscriberForm({
  subscriber,
  plans,
  t,
  onClose,
  onSaved,
}: {
  subscriber: AdminSubscriber | null
  plans: AdminPlan[]
  t: AdminBillingCopy
  onClose: () => void
  onSaved: () => void
}) {
  const queryClient = useQueryClient()
  const [form, setForm] = useState(() => initial(subscriber, plans))
  const [error, setError] = useState('')
  const selected = plans.find((plan) => String(plan.id) === form.plan_id)
  const limits = [1, 2, 3, 5, 10]
  if (form.store_limit && !limits.includes(Number(form.store_limit))) limits.push(Number(form.store_limit))

  function patch(next: Partial<FormState>) {
    setForm((current) => ({ ...current, ...next }))
  }

  function applyPlan(planId: string) {
    const plan = plans.find((item) => String(item.id) === planId)
    setForm((current) => {
      const duration = plan?.duration_days ?? (Number(current.duration) || 30)
      return {
        ...current,
        plan_id: planId,
        price: plan ? String(plan.price) : current.price,
        duration: String(duration),
        ends_on: addDays(current.starts_on || todayISO(), duration),
        store_limit: plan?.store_limit == null ? '' : String(plan.store_limit),
        pending_trial: plan?.slug === 'trial',
      }
    })
  }

  const save = useMutation({
    mutationFn: (payload: SubscriberInput) =>
      subscriber ? api.updateAdminSubscriber(subscriber.id, payload) : api.createAdminSubscriber(payload),
    onSuccess: async () => {
      await refreshBilling(queryClient)
      onSaved()
    },
    onError: (reason: Error) => setError(reason.message),
  })

  function submit(event: FormEvent) {
    event.preventDefault()
    setError('')
    save.mutate({
      name: form.name.trim(),
      email: form.email.trim(),
      phone: form.phone.trim() || null,
      plan_id: form.plan_id ? Number(form.plan_id) : null,
      price: Number(form.price),
      starts_on: form.starts_on || null,
      ends_on: form.ends_on || null,
      store_limit: form.store_limit === '' ? null : Number(form.store_limit),
      pending_trial: form.pending_trial,
      account_status: form.account_status,
      note: form.note,
      invite: form.invite,
    })
  }

  const choices = plans.filter((plan) => plan.enabled || plan.id === subscriber?.plan_id)

  return (
    <AdminModal title={subscriber ? t.editSubscriber : t.createSubscriber} onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <h3 className="text-sm font-semibold">{t.sectionProfile}</h3>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label={t.fieldName}>
            <Input required value={form.name} onChange={(event) => patch({ name: event.target.value })} />
          </Field>
          <Field label={t.fieldEmail}>
            <Input required type="email" value={form.email} onChange={(event) => patch({ email: event.target.value })} />
          </Field>
          <Field label={t.fieldPhone}>
            <Input value={form.phone} onChange={(event) => patch({ phone: event.target.value })} />
          </Field>
        </div>
        <h3 className="text-sm font-semibold">{t.sectionSubscription}</h3>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label={t.fieldPlan} full>
            <Select value={form.plan_id} onChange={(event) => applyPlan(event.target.value)}>
              <option value="">{t.noPlan}</option>
              {choices.map((plan) => (
                <option key={plan.id} value={plan.id}>
                  {plan.name}
                </option>
              ))}
            </Select>
          </Field>
          <Field label={t.fieldPrice}>
            <Input required type="number" min="0" step="0.01" value={form.price} onChange={(event) => patch({ price: event.target.value })} />
          </Field>
          <Field label={t.fieldStart}>
            <Input
              type="date"
              value={form.starts_on}
              onChange={(event) => {
                const starts_on = event.target.value
                patch({ starts_on, ends_on: addDays(starts_on, Number(form.duration) || 1) })
              }}
            />
          </Field>
          <Field label={t.fieldDuration}>
            <Input
              type="number"
              min="1"
              value={form.duration}
              onChange={(event) => {
                const duration = event.target.value
                patch({ duration, ends_on: addDays(form.starts_on || todayISO(), Number(duration) || 1) })
              }}
            />
          </Field>
          <Field label={t.fieldEnd}>
            <Input type="date" value={form.ends_on} onChange={(event) => patch({ ends_on: event.target.value })} />
          </Field>
          <Field label={t.fieldLimit}>
            <Select value={form.store_limit} onChange={(event) => patch({ store_limit: event.target.value })}>
              {limits.map((limit) => (
                <option key={limit} value={limit}>
                  {limit}
                </option>
              ))}
              <option value="">{t.unlimited}</option>
            </Select>
          </Field>
          <label className="flex items-center gap-2 text-sm sm:col-span-2">
            <input
              type="checkbox"
              checked={form.pending_trial}
              disabled={selected?.slug !== 'trial'}
              onChange={(event) => patch({ pending_trial: event.target.checked })}
            />
            {t.pendingTrial}
          </label>
        </div>
        <h3 className="text-sm font-semibold">{t.sectionAccount}</h3>
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label={t.fieldAccount} full>
            <Select
              value={form.account_status}
              onChange={(event) => patch({ account_status: event.target.value as BillingAccountStatus })}
            >
              <option value="pending">{t.accountPending}</option>
              <option value="active">{t.accountActive}</option>
              <option value="suspended">{t.accountSuspended}</option>
            </Select>
          </Field>
          {!subscriber ? (
            <label className="flex items-center gap-2 text-sm sm:col-span-2">
              <input type="checkbox" checked={form.invite} onChange={(event) => patch({ invite: event.target.checked })} />
              {t.inviteCheckbox}
            </label>
          ) : null}
          {!subscriber ? <p className="text-xs text-[var(--color-muted-foreground)] sm:col-span-2">{t.inviteHint}</p> : null}
          <Field label={t.fieldNotes} full>
            <textarea className={fieldClass} rows={3} value={form.note} onChange={(event) => patch({ note: event.target.value })} />
          </Field>
        </div>
        {error ? <p className="text-sm text-rose-700">{error}</p> : null}
        <div className="flex flex-wrap gap-2">
          <Button type="submit" disabled={save.isPending}>
            {subscriber ? t.saveChanges : t.createAccount}
          </Button>
          <Button type="button" variant="outline" onClick={onClose}>
            {t.close}
          </Button>
        </div>
      </form>
    </AdminModal>
  )
}
