import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Package } from 'lucide-react'
import { useState } from 'react'
import { AdminModal, Field, StatusBadge, fieldClass, money, refreshBilling } from '@/components/admin/billing'
import { Button } from '@/components/ui/button'
import { Input, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { api, type AdminPlan, type PlanInput } from '@/lib/api'
import { getAdminBillingCopy } from '@/lib/i18n/adminBillingCopy'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

export function AdminPlansPage() {
  const { lang } = usePublicLang()
  const t = getAdminBillingCopy(lang)
  const common = getCommonCopy(lang)
  const queryClient = useQueryClient()
  const [editing, setEditing] = useState<AdminPlan | 'new' | null>(null)
  const plans = useQuery({ queryKey: ['admin-plans'], queryFn: () => api.adminPlans() })

  return (
    <div className="min-w-0 space-y-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-start gap-2">
          <Package className="mt-1 size-5 shrink-0 text-[var(--color-primary)]" />
          <div>
            <h1 className="text-xl font-bold sm:text-2xl">{t.plansTitle}</h1>
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{t.plansDesc}</p>
          </div>
        </div>
        <Button onClick={() => setEditing('new')}>{t.createPlan}</Button>
      </div>

      {plans.isLoading ? <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p> : null}
      {plans.isError ? <p className="text-sm text-rose-700">{plans.error.message}</p> : null}

      <div className="rounded-xl border bg-white">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{t.plan}</TableHead>
              <TableHead>{t.price}</TableHead>
              <TableHead>{t.duration}</TableHead>
              <TableHead>{t.storeLimitCol}</TableHead>
              <TableHead>{t.subscribers}</TableHead>
              <TableHead>{t.state}</TableHead>
              <TableHead>{t.action}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {plans.data?.data.map((plan) => (
              <TableRow key={plan.id}>
                <TableCell>{plan.name}</TableCell>
                <TableCell>{money(plan.price, lang)}</TableCell>
                <TableCell>
                  {plan.duration_days} {t.days}
                </TableCell>
                <TableCell>{plan.store_limit ?? t.unlimited}</TableCell>
                <TableCell>{plan.subscribers_count}</TableCell>
                <TableCell>
                  <StatusBadge status={plan.enabled ? 'active' : 'suspended'} label={plan.enabled ? t.planEnabled : t.planDisabled} />
                </TableCell>
                <TableCell>
                  <Button variant="outline" size="sm" onClick={() => setEditing(plan)}>
                    {t.edit}
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
      <p className="text-xs text-[var(--color-muted-foreground)]">{t.planPriceNote}</p>

      {editing ? (
        <PlanForm
          plan={editing === 'new' ? null : editing}
          t={t}
          onClose={() => setEditing(null)}
          onSaved={async () => {
            await refreshBilling(queryClient)
            setEditing(null)
          }}
        />
      ) : null}
    </div>
  )
}

function PlanForm({
  plan,
  t,
  onClose,
  onSaved,
}: {
  plan: AdminPlan | null
  t: ReturnType<typeof getAdminBillingCopy>
  onClose: () => void
  onSaved: () => void
}) {
  const [name, setName] = useState(plan?.name ?? '')
  const [price, setPrice] = useState(String(plan?.price ?? 0))
  const [duration, setDuration] = useState(String(plan?.duration_days ?? 30))
  const [limit, setLimit] = useState(plan?.store_limit == null ? '' : String(plan.store_limit))
  const [features, setFeatures] = useState(plan?.features ?? '')
  const [enabled, setEnabled] = useState(plan?.enabled ?? true)
  const [error, setError] = useState('')
  const limits = [1, 2, 3, 5, 10]
  if (limit && !limits.includes(Number(limit))) limits.push(Number(limit))

  const save = useMutation({
    mutationFn: (payload: PlanInput) => (plan ? api.updateAdminPlan(plan.id, payload) : api.createAdminPlan(payload)),
    onSuccess: () => onSaved(),
    onError: (reason: Error) => setError(reason.message),
  })

  return (
    <AdminModal title={plan ? t.editPlan : t.newPlan} onClose={onClose}>
      <form
        className="grid gap-3 sm:grid-cols-2"
        onSubmit={(event) => {
          event.preventDefault()
          setError('')
          save.mutate({
            name: name.trim(),
            price: Number(price),
            duration_days: Number(duration),
            store_limit: limit === '' ? null : Number(limit),
            features,
            enabled,
          })
        }}
      >
        <Field label={t.fieldPlanName}>
          <Input required value={name} onChange={(event) => setName(event.target.value)} />
        </Field>
        <Field label={t.fieldPlanPrice}>
          <Input required type="number" min="0" step="0.01" value={price} onChange={(event) => setPrice(event.target.value)} />
        </Field>
        <Field label={t.fieldDuration}>
          <Input required type="number" min="1" value={duration} onChange={(event) => setDuration(event.target.value)} />
        </Field>
        <Field label={t.fieldLimit}>
          <Select value={limit} onChange={(event) => setLimit(event.target.value)}>
            {limits.map((item) => (
              <option key={item} value={item}>
                {item}
              </option>
            ))}
            <option value="">{t.unlimited}</option>
          </Select>
        </Field>
        <Field label={t.planFeatures} full>
          <textarea className={fieldClass} rows={3} value={features} onChange={(event) => setFeatures(event.target.value)} />
        </Field>
        <label className="flex items-center gap-2 text-sm sm:col-span-2">
          <input type="checkbox" checked={enabled} onChange={(event) => setEnabled(event.target.checked)} />
          {t.availableForNew}
        </label>
        {error ? <p className="text-sm text-rose-700 sm:col-span-2">{error}</p> : null}
        <div className="flex gap-2 sm:col-span-2">
          <Button type="submit" disabled={save.isPending}>
            {t.savePlan}
          </Button>
          <Button type="button" variant="outline" onClick={onClose}>
            {t.close}
          </Button>
        </div>
      </form>
    </AdminModal>
  )
}
