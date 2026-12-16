import { useQuery } from '@tanstack/react-query'
import { Users } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import {
  AdminModal,
  StatCard,
  StatusBadge,
  accountLabel,
  connectionLabel,
  formatWhen,
  limitLabel,
  money,
  platformLabel,
  subscriptionLabel,
} from '@/components/admin/billing'
import { SubscriberForm } from '@/components/admin/SubscriberForm'
import { Button } from '@/components/ui/button'
import { Input, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { api, type AdminSubscriber } from '@/lib/api'
import { getAdminBillingCopy, type AdminBillingCopy } from '@/lib/i18n/adminBillingCopy'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

const COLUMNS = [
  'name',
  'store',
  'email',
  'phone',
  'platform',
  'plan',
  'price',
  'account',
  'status',
  'created',
  'start',
  'end',
  'remaining',
  'last',
  'lastData',
  'stores',
  'ads',
  'connection',
] as const

type ColumnKey = (typeof COLUMNS)[number]

const DEFAULT_COLUMNS: ColumnKey[] = ['name', 'store', 'platform', 'plan', 'account', 'status', 'last', 'end']
const COLUMN_KEY = 'tatabuAdminSubscriberColumns'

const columnLabel: Record<ColumnKey, keyof AdminBillingCopy> = {
  name: 'colName',
  store: 'colStore',
  email: 'colEmail',
  phone: 'colPhone',
  platform: 'colPlatform',
  plan: 'colPlan',
  price: 'colPrice',
  account: 'colAccount',
  status: 'colStatus',
  created: 'colCreated',
  start: 'colStart',
  end: 'colEnd',
  remaining: 'colRemaining',
  last: 'colLast',
  lastData: 'colLastData',
  stores: 'colStores',
  ads: 'colAds',
  connection: 'colConnection',
}

function loadColumns(): ColumnKey[] {
  try {
    const raw = JSON.parse(localStorage.getItem(COLUMN_KEY) || '')
    if (!Array.isArray(raw)) return [...DEFAULT_COLUMNS]
    const allowed = raw.filter((key): key is ColumnKey => COLUMNS.includes(key))
    if (!allowed.includes('name')) allowed.unshift('name')
    return allowed.length ? allowed : [...DEFAULT_COLUMNS]
  } catch {
    return [...DEFAULT_COLUMNS]
  }
}

export function AdminSubscribersPage() {
  const navigate = useNavigate()
  const { lang } = usePublicLang()
  const t = getAdminBillingCopy(lang)
  const common = getCommonCopy(lang)
  const [q, setQ] = useState('')
  const [queryText, setQueryText] = useState('')
  const [status, setStatus] = useState('all')
  const [platform, setPlatform] = useState('all')
  const [account, setAccount] = useState('all')
  const [sort, setSort] = useState('new')
  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(10)
  const [cols, setCols] = useState<ColumnKey[]>(loadColumns)
  const [draftCols, setDraftCols] = useState<ColumnKey[]>(cols)
  const [columnsOpen, setColumnsOpen] = useState(false)
  const [editing, setEditing] = useState<AdminSubscriber | 'new' | null>(null)

  useEffect(() => {
    const timer = window.setTimeout(() => setQueryText(q), 250)
    return () => window.clearTimeout(timer)
  }, [q])

  const subscribers = useQuery({
    queryKey: ['admin-subscribers', queryText, status, platform, account, sort, page, perPage],
    queryFn: () =>
      api.adminSubscribers({
        q: queryText,
        status,
        platform,
        account,
        sort,
        page,
        per_page: perPage,
      }),
  })
  const plans = useQuery({
    queryKey: ['admin-plans'],
    queryFn: () => api.adminPlans(),
    enabled: editing !== null,
  })

  const stats = subscribers.data?.stats
  const total = subscribers.data?.total ?? 0
  const from = total ? (subscribers.data!.current_page - 1) * subscribers.data!.per_page + 1 : 0
  const to = Math.min((subscribers.data?.current_page ?? 1) * (subscribers.data?.per_page ?? perPage), total)
  const separator = lang === 'ar' ? '، ' : ', '

  function cell(row: AdminSubscriber, key: ColumnKey) {
    if (key === 'name') return row.name
    if (key === 'store') return row.store_name || '—'
    if (key === 'email') return row.email
    if (key === 'phone') return row.phone || '—'
    if (key === 'platform') {
      return row.platforms.length ? row.platforms.map((item) => platformLabel(item, t)).join(separator) : t.unspecified
    }
    if (key === 'plan') return row.plan_name || t.noPlan
    if (key === 'price') return money(row.price, lang)
    if (key === 'account') return <StatusBadge status={row.account_status} label={accountLabel(row.account_status, t)} />
    if (key === 'status') return <StatusBadge status={row.subscription_status} label={subscriptionLabel(row.subscription_status, t)} />
    if (key === 'created') return formatWhen(row.created_at)
    if (key === 'start') return formatWhen(row.starts_on)
    if (key === 'end') return formatWhen(row.ends_on)
    if (key === 'remaining') return row.days_remaining === null ? '—' : row.days_remaining
    if (key === 'last') return formatWhen(row.last_login_at)
    if (key === 'lastData') return formatWhen(row.last_tracking_at)
    if (key === 'stores') return `${row.stores_count} / ${limitLabel(row.store_limit, row.has_subscription, t)}`
    if (key === 'ads') return row.ads.join(separator) || '—'
    return <StatusBadge status={row.connection} label={connectionLabel(row.connection, t)} />
  }

  return (
    <div className="min-w-0 space-y-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-start gap-2">
          <Users className="mt-1 size-5 shrink-0 text-[var(--color-primary)]" />
          <div>
            <h1 className="text-xl font-bold sm:text-2xl">{t.subscribersTitle}</h1>
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{t.subscribersDesc}</p>
          </div>
        </div>
        <Button onClick={() => setEditing('new')}>{t.createSubscriber}</Button>
      </div>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <StatCard label={t.statTotal} value={stats?.total ?? '—'} />
        <StatCard label={t.statActive} value={stats?.active ?? '—'} />
        <StatCard label={t.statTrial} value={stats?.trial ?? '—'} />
        <StatCard label={t.statExpired} value={stats?.expired ?? '—'} />
        <StatCard label={t.statEnding} value={stats?.ending_soon ?? '—'} />
        <StatCard label={t.statRevenue} value={stats ? money(stats.estimated_monthly, lang) : '—'} />
      </div>
      <p className="text-xs text-[var(--color-muted-foreground)]">{t.revenueNote}</p>

      <section className="space-y-3 rounded-xl border bg-white p-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-base font-semibold">{t.subscribers}</h2>
          <Button
            variant="outline"
            size="sm"
            onClick={() => {
              setDraftCols(cols)
              setColumnsOpen(true)
            }}
          >
            {t.customizeColumns}
          </Button>
        </div>
        <div className="grid gap-2 md:grid-cols-2 xl:grid-cols-5">
          <Input
            value={q}
            placeholder={t.searchPlaceholder}
            onChange={(event) => {
              setQ(event.target.value)
              setPage(1)
            }}
          />
          <Select
            value={status}
            onChange={(event) => {
              setStatus(event.target.value)
              setPage(1)
            }}
          >
            <option value="all">{t.allSubscriptions}</option>
            <option value="active">{t.statusActive}</option>
            <option value="trial">{t.statusTrial}</option>
            <option value="expired">{t.statusExpired}</option>
            <option value="pending_link">{t.statusPendingLink}</option>
            <option value="none">{t.statusNone}</option>
          </Select>
          <Select
            value={platform}
            onChange={(event) => {
              setPlatform(event.target.value)
              setPage(1)
            }}
          >
            <option value="all">{t.allPlatforms}</option>
            <option value="salla">{t.salla}</option>
            <option value="zid">{t.zid}</option>
            <option value="unspecified">{t.unspecified}</option>
          </Select>
          <Select
            value={account}
            onChange={(event) => {
              setAccount(event.target.value)
              setPage(1)
            }}
          >
            <option value="all">{t.allAccounts}</option>
            <option value="active">{t.accountActive}</option>
            <option value="pending">{t.accountPending}</option>
            <option value="suspended">{t.accountSuspended}</option>
          </Select>
          <Select value={sort} onChange={(event) => setSort(event.target.value)}>
            <option value="new">{t.sortNew}</option>
            <option value="expiry">{t.sortExpiry}</option>
            <option value="name">{t.sortName}</option>
          </Select>
        </div>

        {subscribers.isLoading ? <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p> : null}
        {subscribers.isError ? <p className="text-sm text-rose-700">{subscribers.error.message}</p> : null}

        <Table>
          <TableHeader>
            <TableRow>
              {cols.map((key) => (
                <TableHead key={key}>{t[columnLabel[key]]}</TableHead>
              ))}
              <TableHead>{t.actions}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {subscribers.data?.data.length ? (
              subscribers.data.data.map((row) => (
                <TableRow key={row.id}>
                  {cols.map((key) => (
                    <TableCell key={key}>
                      {key === 'name' ? (
                        <button
                          type="button"
                          className="cursor-pointer font-medium text-[var(--color-primary)]"
                          onClick={() => navigate(`/admin/subscribers/${row.id}`)}
                        >
                          {row.name}
                        </button>
                      ) : (
                        cell(row, key)
                      )}
                    </TableCell>
                  ))}
                  <TableCell>
                    <Button variant="outline" size="sm" onClick={() => navigate(`/admin/subscribers/${row.id}`)}>
                      {t.manageAccount}
                    </Button>
                  </TableCell>
                </TableRow>
              ))
            ) : (
              <TableRow>
                <TableCell colSpan={cols.length + 1} className="text-center text-[var(--color-muted-foreground)]">
                  {subscribers.isLoading ? common.loading : t.noResults}
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>

        <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
          <span>
            {t.showing} {from}–{to} {common.of} {total}
          </span>
          <div className="flex items-center gap-2">
            <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>
              {common.previous}
            </Button>
            <span>{page}</span>
            <Button
              variant="outline"
              size="sm"
              disabled={!subscribers.data || page >= subscribers.data.last_page}
              onClick={() => setPage((current) => current + 1)}
            >
              {common.next}
            </Button>
            <Select
              className="h-8 w-20"
              value={String(perPage)}
              onChange={(event) => {
                setPerPage(Number(event.target.value))
                setPage(1)
              }}
            >
              {[10, 25, 50, 100].map((size) => (
                <option key={size} value={size}>
                  {size}
                </option>
              ))}
            </Select>
          </div>
        </div>
      </section>

      {columnsOpen ? (
        <AdminModal title={t.columnsTitle} onClose={() => setColumnsOpen(false)}>
          <form
            onSubmit={(event) => {
              event.preventDefault()
              const next = draftCols.includes('name') ? draftCols : (['name', ...draftCols] as ColumnKey[])
              setCols(next)
              localStorage.setItem(COLUMN_KEY, JSON.stringify(next))
              setColumnsOpen(false)
            }}
          >
            <div className="grid gap-2 sm:grid-cols-2">
              {COLUMNS.map((key) => (
                <label key={key} className="flex items-center gap-2 text-sm">
                  <input
                    type="checkbox"
                    checked={draftCols.includes(key)}
                    onChange={(event) => {
                      setDraftCols((current) =>
                        event.target.checked ? [...current, key] : current.filter((item) => item !== key),
                      )
                    }}
                  />
                  {t[columnLabel[key]]}
                </label>
              ))}
            </div>
            <Button className="mt-4" type="submit">
              {t.saveColumns}
            </Button>
          </form>
        </AdminModal>
      ) : null}

      {editing && !plans.data ? (
        <AdminModal title={t.createSubscriber} onClose={() => setEditing(null)}>
          <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p>
        </AdminModal>
      ) : null}
      {editing && plans.data ? (
        <SubscriberForm
          subscriber={editing === 'new' ? null : editing}
          plans={plans.data.data}
          t={t}
          onClose={() => setEditing(null)}
          onSaved={() => setEditing(null)}
        />
      ) : null}
    </div>
  )
}
