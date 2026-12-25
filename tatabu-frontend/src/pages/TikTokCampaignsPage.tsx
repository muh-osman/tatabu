import { useQuery } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { ArrowLeft, ArrowRight } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { analyticsPrefix, api, getSelectedStoreId, type TikTokCampaignRow } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input, Label, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn, formatDateYmd, formatNumber, formatPercent } from '@/lib/utils'
import { getTikTokCopy, type TikTokCopy } from '@/lib/i18n/tiktokCopy'
import { usePublicLang } from '@/lib/publicLang'

type Level = 'campaign' | 'adgroup' | 'ad'

const DEFAULT_COLS = ['status', 'spend', 'cpm', 'impressions', 'clicks', 'ctr', 'cpc', 'tiktokSales', 'sales']
const TIKTOK_COLS = ['status', 'spend', 'cpm', 'impressions', 'clicks', 'ctr', 'cpc', 'tiktokCart', 'tiktokCheckout', 'tiktokOrders', 'tiktokConv', 'tiktokSales', 'tiktokCpa', 'tiktokRoas']
const TATABU_COLS = ['unique', 'engagement', 'bounceRate', 'stayed10', 'scroll50', 'whatsapp', 'cart', 'checkout', 'buyers', 'orders', 'conv', 'sales', 'cpa', 'roas']
const PAGE_SIZES = [10, 25, 50, 100]

function colsKey(level: Level) {
  return `tatabu.campaign.cols.v9.${level}.${getSelectedStoreId() ?? 'default'}`
}

function journeyPrefix() {
  if (typeof window === 'undefined') return ''
  const salla = localStorage.getItem('tatabu_store_id')
  const zid = localStorage.getItem('tatabu_zid_store_id')
  const selected = getSelectedStoreId()
  if (selected && zid && selected === zid && selected !== salla) return '/zid'
  if (!salla && zid) return '/zid'
  return analyticsPrefix()
}

function readCols(level: Level) {
  try {
    const raw = localStorage.getItem(colsKey(level))
    const parsed = raw ? (JSON.parse(raw) as unknown) : null
    if (!Array.isArray(parsed)) return DEFAULT_COLS
    const allowed = [...TIKTOK_COLS, ...TATABU_COLS]
    const next = parsed.filter((key): key is string => typeof key === 'string' && allowed.includes(key))
    return next.length ? next : DEFAULT_COLS
  } catch {
    return DEFAULT_COLS
  }
}

function getPresets(t: TikTokCopy) {
  return [
    { value: 'today', label: t.presetToday },
    { value: 'yesterday', label: t.presetYesterday },
    { value: 'month', label: t.presetMonth },
    { value: 'last_month', label: t.presetLastMonth },
    { value: '30days', label: t.preset30days },
    { value: 'all', label: t.presetAll },
    { value: 'custom', label: t.presetCustom },
  ]
}

function getRange(preset: string, from: string, to: string) {
  const now = new Date()
  if (preset === 'today') {
    const day = format(now, 'yyyy-MM-dd')
    return { from: day, to: day }
  }
  if (preset === 'yesterday') {
    const day = format(subDays(now, 1), 'yyyy-MM-dd')
    return { from: day, to: day }
  }
  if (preset === 'month') {
    return { from: format(startOfMonth(now), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  }
  if (preset === 'last_month') {
    const last = subMonths(now, 1)
    return { from: format(startOfMonth(last), 'yyyy-MM-dd'), to: format(endOfMonth(last), 'yyyy-MM-dd') }
  }
  if (preset === '30days') {
    return { from: format(subDays(now, 30), 'yyyy-MM-dd'), to: format(now, 'yyyy-MM-dd') }
  }
  if (preset === 'all') {
    return { from: '2012-01-01', to: format(now, 'yyyy-MM-dd') }
  }
  return { from, to }
}

function money(value?: number | null, digits = 0) {
  if (value == null || !Number.isFinite(value)) return '—'
  if (digits > 0) return `${value.toFixed(digits)} ر.س`
  return `${formatNumber(Math.round(value))} ر.س`
}

function statusText(row: Pick<TikTokCampaignRow, 'status_key'>, t: TikTokCopy) {
  if (row.status_key === 'on') return t.statusOnShort
  if (row.status_key === 'off') return t.statusOffShort
  return t.statusUnknown
}

function decimal(value?: number | null, digits = 1) {
  if (value == null || !Number.isFinite(value)) return '—'
  return value.toFixed(digits)
}

function ratio(value?: number | null) {
  if (value == null || !Number.isFinite(value)) return '—'
  return `${value.toFixed(2)}x`
}

function cellValue(row: TikTokCampaignRow, key: string, t: TikTokCopy) {
  switch (key) {
    case 'status':
      return statusText(row, t)
    case 'spend':
      return money(row.tiktok.spend)
    case 'cpm':
      return money(row.tiktok.cpm, 1)
    case 'impressions':
      return row.tiktok.impressions == null ? '—' : formatNumber(row.tiktok.impressions)
    case 'clicks':
      return row.tiktok.clicks == null ? '—' : formatNumber(row.tiktok.clicks)
    case 'ctr':
      return row.tiktok.ctr == null ? '—' : `${decimal(row.tiktok.ctr, 2)}%`
    case 'cpc':
      return money(row.tiktok.cpc, 1)
    case 'tiktokCart':
      return row.tiktok.add_to_cart == null ? '—' : formatNumber(row.tiktok.add_to_cart)
    case 'tiktokCheckout':
      return row.tiktok.initiate_checkout == null ? '—' : formatNumber(row.tiktok.initiate_checkout)
    case 'tiktokOrders':
      return row.tiktok.complete_payment == null ? '—' : formatNumber(row.tiktok.complete_payment)
    case 'tiktokConv':
      return row.tiktok.conversion_rate == null ? '—' : `${decimal(row.tiktok.conversion_rate, 2)}%`
    case 'tiktokSales':
      return money(row.tiktok.purchase_value)
    case 'tiktokCpa':
      return money(row.tiktok.cost_per_complete_payment)
    case 'tiktokRoas':
      return ratio(row.tiktok.roas)
    case 'unique':
      return formatNumber(row.unique_visitors)
    case 'engagement':
      return formatPercent(row.engaged_rate, 0)
    case 'bounceRate':
      return formatPercent(row.bounce_rate, 0)
    case 'stayed10':
      return formatNumber(row.stayed_10s)
    case 'scroll50':
      return formatNumber(row.scroll_50)
    case 'whatsapp':
      return formatNumber(row.whatsapp_clicks)
    case 'cart':
      return formatNumber(row.add_to_cart)
    case 'checkout':
      return formatNumber(row.checkout_reached)
    case 'buyers':
      return formatNumber(row.buyers)
    case 'orders':
      return formatNumber(row.orders)
    case 'conv':
      return row.conversion_rate == null ? '—' : `${decimal(row.conversion_rate, 2)}%`
    case 'sales':
      return money(row.sales)
    case 'cpa':
      return money(row.cpa)
    case 'roas':
      return ratio(row.roas)
    default:
      return '—'
  }
}

function summaryValue(summary: Record<string, number | null> | undefined, key: string) {
  if (!summary) return '—'
  if (['spend', 'cpm', 'cpc', 'purchase_value', 'sales', 'cpa'].includes(key)) {
    const value = key === 'purchase_value' ? summary.purchase_value : summary[key]
    return money(value ?? null, key === 'cpm' || key === 'cpc' ? 1 : 0)
  }
  if (['ctr', 'conversion_rate'].includes(key) || key === 'tiktokConv' || key === 'conv') {
    return summary.ctr == null && key === 'ctr' ? '—' : `${decimal((key === 'ctr' ? summary.ctr : summary.conversion_rate) ?? null, 2)}%`
  }
  if (key === 'tiktokSales') return money(summary.purchase_value)
  if (key === 'tiktokRoas') return ratio(summary.tiktok_roas)
  if (key === 'roas') return ratio(summary.roas)
  if (key === 'unique') return formatNumber(summary.unique_visitors)
  if (key === 'buyers') return formatNumber(summary.buyers)
  if (key === 'orders') return formatNumber(summary.orders)
  if (key === 'impressions') return summary.impressions == null ? '—' : formatNumber(summary.impressions)
  if (key === 'clicks') return summary.clicks == null ? '—' : formatNumber(summary.clicks)
  return '—'
}

export function TikTokCampaignsPage() {
  const { lang } = usePublicLang()
  const t = getTikTokCopy(lang)
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const [preset, setPreset] = useState(searchParams.get('preset') || '30days')
  const [from, setFrom] = useState(searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd'))
  const [to, setTo] = useState(searchParams.get('to') || format(new Date(), 'yyyy-MM-dd'))
  const [level, setLevel] = useState<Level>((searchParams.get('level') as Level) || 'campaign')
  const [status, setStatus] = useState(searchParams.get('status') || 'on')
  const [search, setSearch] = useState('')
  const [searchOpen, setSearchOpen] = useState(false)
  const [campaignId, setCampaignId] = useState(searchParams.get('campaign_id') || '')
  const [adgroupId, setAdgroupId] = useState(searchParams.get('adgroup_id') || '')
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(10)
  const [columnsOpen, setColumnsOpen] = useState(false)
  const [columns, setColumns] = useState<string[]>(() => readCols(level))
  const [compareMode, setCompareMode] = useState(false)
  const [selected, setSelected] = useState<string[]>([])
  const [comparing, setComparing] = useState(false)

  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  useEffect(() => {
    setColumns(readCols(level))
  }, [level])

  const statusQuery = useQuery({
    queryKey: ['tiktok-status'],
    queryFn: () => api.tiktokStatus(),
  })

  const listQuery = useQuery({
    queryKey: ['tiktok-campaigns', range, level, status, search, campaignId, adgroupId, page, pageSize, comparing, selected],
    queryFn: () =>
      api.tiktokCampaigns({
        from: range.from,
        to: range.to,
        preset,
        level,
        status: search ? 'all' : status,
        q: search,
        campaign_id: campaignId,
        adgroup_id: adgroupId,
        limit: pageSize,
        offset: (page - 1) * pageSize,
        sort_by: 'spend',
        sort_dir: 'desc',
        ids: comparing ? selected.join(',') : '',
      }),
    enabled: Boolean(statusQuery.data?.connected),
  })

  const rows = listQuery.data?.data ?? []
  const suggestionsQuery = useQuery({
    queryKey: ['tiktok-campaigns-suggest', range, level, campaignId, adgroupId, search],
    queryFn: () =>
      api.tiktokCampaigns({
        from: range.from,
        to: range.to,
        preset,
        level,
        status: 'all',
        q: search,
        campaign_id: campaignId,
        adgroup_id: adgroupId,
        limit: 500,
        offset: 0,
        sort_by: 'spend',
        sort_dir: 'desc',
      }),
    enabled: Boolean(statusQuery.data?.connected) && searchOpen,
  })
  const suggestions = suggestionsQuery.data?.data ?? []

  function persistCols(next: string[]) {
    setColumns(next)
    localStorage.setItem(colsKey(level), JSON.stringify(next))
  }

  function toggleColumn(key: string) {
    persistCols(columns.includes(key) ? columns.filter((item) => item !== key) : [...columns, key])
  }

  function openLevel(next: Level, row?: TikTokCampaignRow) {
    setLevel(next)
    setPage(1)
    setComparing(false)
    setSelected([])
    if (row?.level === 'campaign') {
      setCampaignId(row.id)
      setAdgroupId('')
    }
    if (row?.level === 'adgroup') {
      setAdgroupId(row.id)
      setCampaignId(row.campaign_id || campaignId)
    }
    if (next === 'campaign') {
      setCampaignId('')
      setAdgroupId('')
    }
  }

  function openReport(row: TikTokCampaignRow) {
    const params = new URLSearchParams({
      id: row.id,
      level: row.level,
      from: range.from,
      to: range.to,
      preset,
    })
    navigate(`/tiktok/campaigns/report?${params.toString()}`)
  }

  async function exportRows() {
    const blob = await api.tiktokCampaignExport({
      from: range.from,
      to: range.to,
      preset,
      level,
      status,
      q: search,
      campaign_id: campaignId,
      adgroup_id: adgroupId,
      ids: comparing ? selected.join(',') : '',
      columns: columns.join(','),
    })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = 'campaigns.xlsx'
    link.click()
    URL.revokeObjectURL(url)
  }

  const lastPage = Math.max(1, Math.ceil((listQuery.data?.total ?? 0) / pageSize))

  return (
    <div className="min-w-0 space-y-6">
      <h1 className="text-xl font-bold sm:text-2xl">{t.listTitle}</h1>

      {statusQuery.isLoading ? (
        <p>{t.checkingConnection}</p>
      ) : !statusQuery.data?.connected ? (
        <Card>
          <CardContent className="space-y-3 pt-6">
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.connectFirst}</p>
            <Button asChild>
              <Link to="/settings/tiktok">{t.connectAccount}</Link>
            </Button>
          </CardContent>
        </Card>
      ) : (
        <Card>
          <CardContent className="space-y-4 pt-6">
            <div className="flex flex-wrap gap-2 border-b pb-3">
              {([
                ['campaign', t.tabCampaigns],
                ['adgroup', t.tabAdgroups],
                ['ad', t.tabAds],
              ] as const).map(([value, label]) => (
                <Button key={value} variant={level === value ? 'default' : 'outline'} onClick={() => openLevel(value)}>
                  {label}
                </Button>
              ))}
            </div>

            <div className="flex flex-wrap items-end gap-3">
              <div className="relative min-w-[240px] flex-1">
                <Input
                  value={search}
                  placeholder={t.searchPlaceholder}
                  onFocus={() => setSearchOpen(true)}
                  onChange={(event) => {
                    setSearch(event.target.value)
                    setPage(1)
                    setSearchOpen(true)
                  }}
                />
                {searchOpen && suggestions.length > 0 && (
                  <div className="absolute z-10 mt-1 max-h-64 w-full overflow-auto rounded-md border bg-white shadow">
                    {suggestions.map((row) => (
                      <button
                        key={row.id}
                        type="button"
                        className="flex w-full items-center justify-between px-3 py-2 text-start text-sm hover:bg-[var(--color-muted)]"
                        onClick={() => {
                          setSearch(row.name)
                          if (row.status_key === 'off') setStatus('all')
                          setSearchOpen(false)
                          setPage(1)
                        }}
                      >
                        <span>{row.name}</span>
                        <span className="text-xs text-[var(--color-muted-foreground)]">{statusText(row, t)}</span>
                      </button>
                    ))}
                  </div>
                )}
              </div>
              <Select value={preset} onChange={(event) => { setPreset(event.target.value); setPage(1) }}>
                {getPresets(t).map((item) => (
                  <option key={item.value} value={item.value}>{item.label}</option>
                ))}
              </Select>
              <Select value={status} onChange={(event) => { setStatus(event.target.value); setPage(1) }}>
                <option value="on">{t.statusOn}</option>
                <option value="all">{t.statusAll}</option>
                <option value="off">{t.statusOff}</option>
              </Select>
              <Button variant="outline" onClick={() => setColumnsOpen((open) => !open)}>{t.columns}</Button>
              <Button variant="outline" onClick={() => void exportRows()}>{t.exportExcel}</Button>
              {!compareMode ? (
                <Button variant="outline" onClick={() => setCompareMode(true)}>{t.compare}</Button>
              ) : (
                <>
                  <Button disabled={selected.length < 2 || selected.length > 3} onClick={() => { setComparing(true); setPage(1) }}>{t.compare}</Button>
                  <Button variant="outline" onClick={() => { setCompareMode(false); setComparing(false); setSelected([]) }}>{t.cancelCompare}</Button>
                </>
              )}
            </div>

            {preset === 'custom' && (
              <div className="flex flex-wrap gap-3">
                <div>
                  <Label>{t.from}</Label>
                  <Input type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
                </div>
                <div>
                  <Label>{t.to}</Label>
                  <Input type="date" value={to} onChange={(event) => setTo(event.target.value)} />
                </div>
              </div>
            )}

            {columnsOpen && (
              <div className="space-y-3 rounded-md border p-3">
                <ColumnGroup title={t.groupTikTok} keys={TIKTOK_COLS} selected={columns} labels={t} onToggle={toggleColumn} />
                <ColumnGroup title={t.groupTatabu} keys={TATABU_COLS} selected={columns} labels={t} onToggle={toggleColumn} />
              </div>
            )}

            {compareMode && <p className="text-sm text-[var(--color-muted-foreground)]">{t.compareHint}</p>}
            {listQuery.data?.warning && <p className="text-sm text-amber-700">{listQuery.data.warning}</p>}

            {listQuery.isLoading ? (
              <p>{t.loading}</p>
            ) : listQuery.isError ? (
              <p className="text-sm text-red-600">{listQuery.error instanceof Error ? listQuery.error.message : t.campaignsFailed}</p>
            ) : rows.length === 0 ? (
              <p className="text-sm text-[var(--color-muted-foreground)]">{t.noCampaigns}</p>
            ) : (
              <Table>
                <TableHeader>
                  <TableRow>
                    {compareMode && <TableHead />}
                    <TableHead>{t.colName}</TableHead>
                    {columns.map((key) => (
                      <TableHead key={key}>{t[key as keyof TikTokCopy] ?? key}</TableHead>
                    ))}
                    <TableHead />
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {rows.map((row) => (
                    <TableRow key={row.id}>
                      {compareMode && (
                        <TableCell>
                          <input
                            type="checkbox"
                            checked={selected.includes(row.id)}
                            onChange={() => {
                              setSelected((current) => current.includes(row.id) ? current.filter((id) => id !== row.id) : current.length < 3 ? [...current, row.id] : current)
                            }}
                          />
                        </TableCell>
                      )}
                      <TableCell>
                        <button
                          type="button"
                          className="font-semibold text-[var(--color-primary)]"
                          onClick={() => {
                            if (row.level === 'campaign') openLevel('adgroup', row)
                            else if (row.level === 'adgroup') openLevel('ad', row)
                          }}
                        >
                          {row.name}
                        </button>
                      </TableCell>
                      {columns.map((key) => (
                        <TableCell key={key}>{cellValue(row, key, t)}</TableCell>
                      ))}
                      <TableCell>
                        <Button size="sm" onClick={() => openReport(row)}>{t.analyze}</Button>
                      </TableCell>
                    </TableRow>
                  ))}
                  <TableRow>
                    {compareMode && <TableCell />}
                    <TableCell className="font-bold">{t.total}</TableCell>
                    {columns.map((key) => (
                      <TableCell key={key} className="font-bold">{summaryValue(listQuery.data?.summary as Record<string, number | null> | undefined, key)}</TableCell>
                    ))}
                    <TableCell />
                  </TableRow>
                </TableBody>
              </Table>
            )}

            <div className="flex flex-wrap items-center justify-between gap-3">
              <div className="flex gap-2">
                <Button variant="outline" disabled={page <= 1} onClick={() => setPage((value) => value - 1)}>{t.prev}</Button>
                <span className="self-center text-sm">{page} / {lastPage}</span>
                <Button variant="outline" disabled={page >= lastPage} onClick={() => setPage((value) => value + 1)}>{t.next}</Button>
              </div>
              <Select value={String(pageSize)} onChange={(event) => { setPageSize(Number(event.target.value)); setPage(1) }}>
                {PAGE_SIZES.map((size) => (
                  <option key={size} value={size}>{size}</option>
                ))}
              </Select>
            </div>
          </CardContent>
        </Card>
      )}
    </div>
  )
}

function ColumnGroup({
  title,
  keys,
  selected,
  labels,
  onToggle,
}: {
  title: string
  keys: string[]
  selected: string[]
  labels: TikTokCopy
  onToggle: (key: string) => void
}) {
  return (
    <div>
      <p className="mb-2 text-sm font-semibold">{title}</p>
      <div className="flex flex-wrap gap-2">
        {keys.map((key) => {
          const order = selected.indexOf(key)
          return (
            <button
              key={key}
              type="button"
              onClick={() => onToggle(key)}
              className={cn('rounded-full border px-3 py-1 text-xs', order >= 0 ? 'border-[var(--color-primary)] text-[var(--color-primary)]' : 'border-transparent')}
            >
              {order >= 0 && <span className="me-1 inline-flex size-4 items-center justify-center rounded-full bg-[var(--color-primary)] text-[10px] text-white">{order + 1}</span>}
              {labels[key as keyof TikTokCopy] ?? key}
            </button>
          )
        })}
      </div>
    </div>
  )
}

export function TikTokCampaignReportPage() {
  const { lang } = usePublicLang()
  const t = getTikTokCopy(lang)
  const BackIcon = lang === 'en' ? ArrowLeft : ArrowRight
  const [searchParams, setSearchParams] = useSearchParams()
  const id = searchParams.get('id') ?? ''
  const level = (searchParams.get('level') as Level) || 'campaign'
  const preset = searchParams.get('preset') || '30days'
  const from = searchParams.get('from') || format(subDays(new Date(), 30), 'yyyy-MM-dd')
  const to = searchParams.get('to') || format(new Date(), 'yyyy-MM-dd')
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])
  const [productPage, setProductPage] = useState(1)
  const [customerPage, setCustomerPage] = useState(1)

  const reportQuery = useQuery({
    queryKey: ['tiktok-campaign-report', id, level, range.from, range.to],
    queryFn: () => api.tiktokCampaignReport({ id, level, from: range.from, to: range.to, preset }),
    enabled: Boolean(id),
  })

  if (!id) return <Navigate to="/tiktok/campaigns" replace />

  const report = reportQuery.data?.data
  const title = level === 'ad' ? t.analysisAd : level === 'adgroup' ? t.analysisAdgroup : t.analysisCampaign
  const products = reportQuery.data?.products ?? []
  const customers = reportQuery.data?.customers ?? []
  const productSlice = products.slice((productPage - 1) * 5, productPage * 5)
  const customerSlice = customers.slice((customerPage - 1) * 5, customerPage * 5)

  return (
    <div className="min-w-0 space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold sm:text-2xl">{title}</h1>
          <p className="mt-1 text-sm">{report?.name}</p>
          <p className="text-sm text-[var(--color-muted-foreground)]">{report ? statusText(report, t) : t.statusUnknown}</p>
        </div>
        <Button asChild>
          <Link to="/tiktok/campaigns">
            <BackIcon className="size-4" />
            {t.back}
          </Link>
        </Button>
      </div>

      <div className="flex flex-wrap items-end gap-3">
        <div>
          <Label>{t.period}</Label>
          <Select
            value={preset}
            onChange={(event) => {
              const next = event.target.value
              const nextRange = getRange(next, from, to)
              setSearchParams({ id, level, preset: next, from: nextRange.from, to: nextRange.to })
            }}
          >
            {getPresets(t).map((item) => (
              <option key={item.value} value={item.value}>{item.label}</option>
            ))}
          </Select>
        </div>
      </div>

      {reportQuery.isLoading ? (
        <p>{t.loadingReport}</p>
      ) : reportQuery.isError ? (
        <p className="text-sm text-red-600">{t.reportFailed}</p>
      ) : !report ? (
        <p>{t.noReportData}</p>
      ) : (
        <>
          <Card>
            <CardContent className="grid gap-3 pt-6 sm:grid-cols-3 xl:grid-cols-6">
              {[
                [t.spend, money(report.tiktok.spend)],
                [t.cpm, money(report.tiktok.cpm, 1)],
                [t.impressions, report.tiktok.impressions == null ? '—' : formatNumber(report.tiktok.impressions)],
                [t.clicks, report.tiktok.clicks == null ? '—' : formatNumber(report.tiktok.clicks)],
                [t.cpc, money(report.tiktok.cpc, 1)],
                [t.ctr, report.tiktok.ctr == null ? '—' : `${decimal(report.tiktok.ctr, 2)}%`],
              ].map(([label, value]) => (
                <div key={label} className="rounded-md border p-3">
                  <p className="text-xs text-[var(--color-muted-foreground)]">{label}</p>
                  <p className="mt-2 text-lg font-bold">{value}</p>
                </div>
              ))}
            </CardContent>
          </Card>

          <div className="grid gap-3 md:grid-cols-2">
            <Card>
              <CardContent className="pt-6">
                <p className="text-sm">{t.engagement}</p>
                <p className="mt-2 text-2xl font-bold text-emerald-700">{formatPercent(report.engaged_rate, 0)}</p>
                <p className="text-sm">{formatNumber(report.engaged_count)} {t.engagedVisit}</p>
                <p className="mt-2 text-sm text-[var(--color-muted-foreground)]">{t.engagedBenefit}</p>
              </CardContent>
            </Card>
            <Card>
              <CardContent className="pt-6">
                <p className="text-sm">{t.bounceRate}</p>
                <p className="mt-2 text-2xl font-bold text-orange-600">{formatPercent(report.bounce_rate, 0)}</p>
                <p className="text-sm">{formatNumber(Math.max(0, report.visits - report.engaged_count))} {t.bounceVisit}</p>
                <p className="mt-2 text-sm text-[var(--color-muted-foreground)]">{t.bounceBenefit}</p>
              </CardContent>
            </Card>
          </div>

          <Card>
            <CardContent className="pt-6">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>{t.metric}</TableHead>
                    <TableHead>TikTok</TableHead>
                    <TableHead className="bg-[#edf5ff]">{t.groupTatabu}</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {[
                    [t.unique, report.tiktok.clicks == null ? '—' : formatNumber(report.tiktok.clicks), formatNumber(report.unique_visitors), t.uniqueHint],
                    [t.stayed10, '—', formatNumber(report.stayed_10s)],
                    [t.scroll50, '—', formatNumber(report.scroll_50)],
                    [t.whatsapp, '—', formatNumber(report.whatsapp_clicks)],
                    [t.metricCart, report.tiktok.add_to_cart == null ? '—' : formatNumber(report.tiktok.add_to_cart), formatNumber(report.add_to_cart)],
                    [t.metricCheckout, report.tiktok.initiate_checkout == null ? '—' : formatNumber(report.tiktok.initiate_checkout), formatNumber(report.checkout_reached)],
                    [t.metricOrders, report.tiktok.complete_payment == null ? '—' : formatNumber(report.tiktok.complete_payment), formatNumber(report.orders)],
                  ].map(([label, platform, tracked, hint]) => (
                    <TableRow key={label}>
                      <TableCell title={hint || undefined}>{label}</TableCell>
                      <TableCell className="text-center">{platform}</TableCell>
                      <TableCell className="bg-[#edf5ff] text-center">{tracked}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </CardContent>
          </Card>

          <Card>
            <CardContent className="pt-6">
              <h2 className="mb-3 font-semibold">{t.financialCompare}</h2>
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>{t.source}</TableHead>
                    <TableHead>{t.colSales}</TableHead>
                    <TableHead>{t.colCpa}</TableHead>
                    <TableHead>ROAS</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  <TableRow>
                    <TableCell>TikTok</TableCell>
                    <TableCell>{money(report.tiktok.purchase_value)}</TableCell>
                    <TableCell>{money(report.tiktok.cost_per_complete_payment)}</TableCell>
                    <TableCell>{ratio(report.tiktok.roas)}</TableCell>
                  </TableRow>
                  <TableRow className="bg-[#edf5ff]">
                    <TableCell>{t.groupTatabu}</TableCell>
                    <TableCell>{money(report.sales)}</TableCell>
                    <TableCell>{money(report.cpa)}</TableCell>
                    <TableCell>{ratio(report.roas)}</TableCell>
                  </TableRow>
                </TableBody>
              </Table>
            </CardContent>
          </Card>

          <Card>
            <CardContent className="space-y-3 pt-6">
              <h2 className="font-semibold">{t.productsTitle}</h2>
              {productSlice.length === 0 ? <p className="text-sm text-[var(--color-muted-foreground)]">{t.noProducts}</p> : productSlice.map((product) => (
                <div key={`${product.name}-${product.quantity}`} className="flex items-center gap-3">
                  {product.image_url ? <img src={product.image_url} alt="" className="size-10 rounded object-cover" /> : <div className="size-10 rounded bg-[var(--color-muted)]" />}
                  <div className="flex-1">{product.name}</div>
                  <div>{formatNumber(product.quantity)}</div>
                </div>
              ))}
              {products.length > 5 && (
                <div className="flex gap-2">
                  <Button variant="outline" disabled={productPage <= 1} onClick={() => setProductPage((value) => value - 1)}>{t.prev}</Button>
                  <Button variant="outline" disabled={productPage * 5 >= products.length} onClick={() => setProductPage((value) => value + 1)}>{t.next}</Button>
                </div>
              )}
            </CardContent>
          </Card>

          <Card>
            <CardContent className="pt-6">
              <h2 className="mb-3 font-semibold">{t.customersTitle}</h2>
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>{t.customerName}</TableHead>
                    <TableHead>{t.customerSales}</TableHead>
                    <TableHead>{t.journeyPosition}</TableHead>
                    <TableHead>{t.adVisit}</TableHead>
                    <TableHead />
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {customerSlice.length === 0 ? (
                    <TableRow><TableCell colSpan={5}>{t.noCustomers}</TableCell></TableRow>
                  ) : customerSlice.map((customer) => (
                    <TableRow key={customer.identity_id}>
                      <TableCell>{customer.name || '—'}</TableCell>
                      <TableCell>{money(customer.sales)}</TableCell>
                      <TableCell>{customer.positions.map((position) => position === 'first' ? t.positionFirst : position === 'middle' ? t.positionMiddle : t.positionLast).join(' · ')}</TableCell>
                      <TableCell title={customer.first_touch_at || ''}>{formatDateYmd(customer.first_touch_at)}</TableCell>
                      <TableCell>
                        <Link className="text-[var(--color-primary)]" to={`${journeyPrefix()}/orders/identity/${customer.identity_id}`}>{t.viewJourney}</Link>
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
              {customers.length > 5 && (
                <div className="mt-3 flex gap-2">
                  <Button variant="outline" disabled={customerPage <= 1} onClick={() => setCustomerPage((value) => value - 1)}>{t.prev}</Button>
                  <Button variant="outline" disabled={customerPage * 5 >= customers.length} onClick={() => setCustomerPage((value) => value + 1)}>{t.next}</Button>
                </div>
              )}
            </CardContent>
          </Card>
        </>
      )}
    </div>
  )
}
