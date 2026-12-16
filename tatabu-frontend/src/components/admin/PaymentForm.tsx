import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { AdminModal, Field, refreshBilling, todayISO } from '@/components/admin/billing'
import { Button } from '@/components/ui/button'
import { Input, Select } from '@/components/ui/input'
import { api } from '@/lib/api'
import type { AdminBillingCopy } from '@/lib/i18n/adminBillingCopy'

export function PaymentForm({
  users,
  userId,
  t,
  onClose,
  onSaved,
}: {
  users: { id: number; name: string }[]
  userId?: number
  t: AdminBillingCopy
  onClose: () => void
  onSaved: () => void
}) {
  const queryClient = useQueryClient()
  const [uid, setUid] = useState(String(userId ?? users[0]?.id ?? ''))
  const [amount, setAmount] = useState('')
  const [paidOn, setPaidOn] = useState(todayISO())
  const [method, setMethod] = useState<'bank' | 'card' | 'other'>('bank')
  const [reference, setReference] = useState('')
  const [error, setError] = useState('')

  const save = useMutation({
    mutationFn: () =>
      api.createAdminPayment({
        user_id: Number(uid),
        amount: Number(amount),
        paid_on: paidOn,
        method,
        reference: reference.trim() || null,
      }),
    onSuccess: async () => {
      await refreshBilling(queryClient)
      onSaved()
    },
    onError: (reason: Error) => setError(reason.message),
  })

  return (
    <AdminModal title={t.manualPayment} onClose={onClose}>
      <form
        className="grid gap-3 sm:grid-cols-2"
        onSubmit={(event) => {
          event.preventDefault()
          setError('')
          save.mutate()
        }}
      >
        <Field label={t.subscriber} full>
          <Select value={uid} onChange={(event) => setUid(event.target.value)}>
            {users.map((user) => (
              <option key={user.id} value={user.id}>
                {user.name}
              </option>
            ))}
          </Select>
        </Field>
        <Field label={t.amount}>
          <Input required type="number" min="0.01" step="0.01" value={amount} onChange={(event) => setAmount(event.target.value)} />
        </Field>
        <Field label={t.paidOn}>
          <Input required type="date" value={paidOn} onChange={(event) => setPaidOn(event.target.value)} />
        </Field>
        <Field label={t.method}>
          <Select value={method} onChange={(event) => setMethod(event.target.value as 'bank' | 'card' | 'other')}>
            <option value="bank">{t.bank}</option>
            <option value="card">{t.card}</option>
            <option value="other">{t.other}</option>
          </Select>
        </Field>
        <Field label={t.reference}>
          <Input value={reference} onChange={(event) => setReference(event.target.value)} />
        </Field>
        {error ? <p className="text-sm text-rose-700 sm:col-span-2">{error}</p> : null}
        <div className="flex gap-2 sm:col-span-2">
          <Button type="submit" disabled={save.isPending || !uid}>
            {t.recordPayment}
          </Button>
          <Button type="button" variant="outline" onClick={onClose}>
            {t.close}
          </Button>
        </div>
      </form>
    </AdminModal>
  )
}
