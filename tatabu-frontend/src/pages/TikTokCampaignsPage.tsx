import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { analyticsPrefix, api, getSelectedStoreId, type TikTokCampaignRow, type TikTokCampaignSummary, type TikTokCurrency } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input, Label, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn, formatDateYmd, formatNumber, formatPercent, formatRelativeAgo } from '@/lib/utils'
import { addCalendarDays, analyticsToday, getVisitRange } from '@/lib/visitReportDates'
import { getTikTokCopy, type TikTokCopy } from '@/lib/i18n/tiktokCopy'
import { usePublicLang } from '@/lib/publicLang'

type Level = 'campaign' | 'adgroup' | 'ad'

const DEFAULT_COLS = ['status', 'spend', 'cpm', 'impressions', 'landingPageViews', 'lpvRate', 'lpvCost', 'tiktokSales', 'sales']
const TIKTOK_COLS = ['status', 'spend', 'cpm', 'impressions', 'landingPageViews', 'lpvRate', 'lpvCost', 'tiktokCart', 'tiktokCheckout', 'tiktokOrders', 'tiktokConv', 'tiktokSales', 'tiktokCpa', 'tiktokRoas']
const TATABU_COLS = ['unique', 'engagement', 'bounceRate', 'stayed10', 'scroll50', 'whatsapp', 'cart', 'checkout', 'buyers', 'orders', 'conv', 'sales', 'cpa', 'roas']
const PAGE_SIZES = [10, 25, 50, 100]
const LEGACY_COLS: Record<string, string> = { clicks: 'landingPageViews', ctr: 'lpvRate', cpc: 'lpvCost' }
const SORTABLE = new Set([...TIKTOK_COLS, ...TATABU_COLS].filter((key) => key !== 'status'))

function colsKey(level: Level) {
  return `tatabu.campaign.cols.v10.${level}.${getSelectedStoreId() ?? 'default'}`
}

function listStateKey() {
  return `tatabu.campaign.list.${getSelectedStoreId() ?? 'default'}`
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

function migrateCols(keys: string[]) {
  return keys.map((key) => LEGACY_COLS[key] ?? key)
}

function readCols(level: Level) {
  try {
    const raw = localStorage.getItem(colsKey(level)) ?? localStorage.getItem(`tatabu.campaign.cols.v9.${level}.${getSelectedStoreId() ?? 'default'}`)
    const parsed = raw ? (JSON.parse(raw) as unknown) : null
    if (!Array.isArray(parsed)) return DEFAULT_COLS
    const allowed = [...TIKTOK_COLS, ...TATABU_COLS]
    const next = migrateCols(parsed.filter((key): key is string => typeof key === 'string')).filter((key) => allowed.includes(key))
    return next.length ? Array.from(new Set(next)) : DEFAULT_COLS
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
    { value: '7days', label: t.preset7days },
    { value: '30days', label: t.preset30days },
    { value: 'all', label: t.presetAll },
    { value: 'custom', label: t.presetCustom },
  ]
}

function getRange(preset: string, from: string, to: string) {
  if (preset === '7days') {
    const today = analyticsToday()
    return { from: addCalendarDays(today, -6), to: today }
  }
  return getVisitRange(preset, from, to)
}

function money(value: number | null | undefined, currency: string | null | undefined, digits = 0) {
  if (value == null || !Number.isFinite(value)) return '—'
  const amount = digits > 0 ? value.toFixed(digits) : formatNumber(Math.round(value))
  if (!currency || currency === 'SAR') return `${amount} ر.س`
  return `${amount} ${currency}`
}

function countValue(value?: number | null) {
  if (value == null || !Number.isFinite(value)) return '—'
  return formatNumber(value)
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

function cellValue(row: TikTokCampaignRow, key: string, t: TikTokCopy, currency?: TikTokCurrency) {
  const adCurrency = currency?.advertiser
  const storeCurrency = currency?.store
  switch (key) {
    case 'status':
      return statusText(row, t)
    case 'spend':
      return money(row.tiktok.spend, adCurrency)
    case 'cpm':
      return money(row.tiktok.cpm, adCurrency, 1)
    case 'impressions':
      return countValue(row.tiktok.impressions)
    case 'landingPageViews':
    case 'clicks':
      return countValue(row.tiktok.landing_page_views)
    case 'lpvRate':
    case 'ctr':
      return row.tiktok.landing_page_view_rate == null ? '—' : `${decimal(row.tiktok.landing_page_view_rate, 2)}%`
    case 'lpvCost':
    case 'cpc':
      return money(row.tiktok.cost_per_landing_page_view, adCurrency, 1)
    case 'tiktokCart':
      return countValue(row.tiktok.add_to_cart)
    case 'tiktokCheckout':
      return countValue(row.tiktok.initiate_checkout)
    case 'tiktokOrders':
      return countValue(row.tiktok.complete_payment)
    case 'tiktokConv':
      return row.tiktok.tiktok_conversion_rate == null && row.tiktok.conversion_rate == null
        ? '—'
        : `${decimal(row.tiktok.tiktok_conversion_rate ?? row.tiktok.conversion_rate, 2)}%`
    case 'tiktokSales':
      return money(row.tiktok.purchase_value, adCurrency)
    case 'tiktokCpa':
      return money(row.tiktok.cost_per_complete_payment, adCurrency)
    case 'tiktokRoas':
      return ratio(row.tiktok.roas)
    case 'unique':
      return countValue(row.unique_visitors)
    case 'engagement':
      return formatPercent(row.engaged_rate, 0)
    case 'bounceRate':
      return formatPercent(row.bounce_rate, 0)
    case 'stayed10':
      return countValue(row.stayed_10s_unique_visitors ?? row.stayed_10s)
    case 'scroll50':
      return countValue(row.scroll_50_unique_visitors ?? row.scroll_50)
    case 'whatsapp':
      return countValue(row.whatsapp_clicks)
    case 'cart':
      return countValue(row.add_to_cart)
    case 'checkout':
      return countValue(row.checkout_reached)
    case 'buyers':
      return countValue(row.buyers)
    case 'orders':
      return countValue(row.orders)
    case 'conv':
      return row.conversion_rate == null ? '—' : `${decimal(row.conversion_rate, 2)}%`
    case 'sales':
      return money(row.sales, storeCurrency)
    case 'cpa':
      return money(row.cpa, adCurrency)
    case 'roas':
      return ratio(row.roas)
    default:
      return '—'
  }
}

function summaryValue(summary: TikTokCampaignSummary | undefined, key: string, currency?: TikTokCurrency) {
  if (!summary) return '—'
  const adCurrency = currency?.advertiser
  const storeCurrency = currency?.store
  switch (key) {
    case 'spend':
      return money(summary.spend, adCurrency)
    case 'cpm':
      return money(summary.cpm, adCurrency, 1)
    case 'impressions':
      return countValue(summary.impressions)
    case 'landingPageViews':
    case 'clicks':
      return countValue(summary.landing_page_views)
    case 'lpvRate':
    case 'ctr':
      return summary.landing_page_view_rate == null ? '—' : `${decimal(summary.landing_page_view_rate, 2)}%`
    case 'lpvCost':
    case 'cpc':
      return money(summary.cost_per_landing_page_view, adCurrency, 1)
    case 'tiktokCart':
      return countValue(summary.tiktok_add_to_cart)
    case 'tiktokCheckout':
      return countValue(summary.tiktok_initiate_checkout)
    case 'tiktokOrders':
      return countValue(summary.complete_payment)
    case 'tiktokConv':
      return summary.tiktok_conversion_rate == null ? '—' : `${decimal(summary.tiktok_conversion_rate, 2)}%`
    case 'tiktokSales':
      return money(summary.purchase_value, adCurrency)
    case 'tiktokCpa':
      return money(summary.tiktok_cpa, adCurrency)
    case 'tiktokRoas':
      return ratio(summary.tiktok_roas)
    case 'unique':
      return countValue(summary.unique_visitors)
    case 'engagement':
      return formatPercent(summary.engaged_rate, 0)
    case 'bounceRate':
      return formatPercent(summary.bounce_rate, 0)
    case 'stayed10':
      return countValue(summary.stayed_10s_unique_visitors)
    case 'scroll50':
      return countValue(summary.scroll_50_unique_visitors)
    case 'whatsapp':
      return countValue(summary.whatsapp_clicks)
    case 'cart':
      return countValue(summary.add_to_cart)
    case 'checkout':
      return countValue(summary.checkout_reached)
    case 'buyers':
      return countValue(summary.buyers)
    case 'orders':
      return countValue(summary.orders)
    case 'conv':
      return summary.conversion_rate == null ? '—' : `${decimal(summary.conversion_rate, 2)}%`
    case 'sales':
      return money(summary.sales, storeCurrency)
    case 'cpa':
      return money(summary.cpa, adCurrency)
    case 'roas':
      return ratio(summary.roas)
    default:
      return '—'
  }
}

function analyzeLabel(level: Level, t: TikTokCopy) {
  if (level === 'ad') return t.analyzeAd
  if (level === 'adgroup') return t.analyzeAdgroup
  return t.analyzeCampaign
}

type ListState = {
  preset: string
  from: string
  to: string
  level: Level
  status: string
  search: string
  campaignId: string
  adgroupId: string
  page: number
  pageSize: number
  sortBy: string
  sortDir: 'asc' | 'desc'
  comparing: boolean
  selected: string[]
}

function readListState(): Partial<ListState> {
  try {
    const raw = sessionStorage.getItem(listStateKey())
    return raw ? (JSON.parse(raw) as ListState) : {}
  } catch {
    return {}
  }
}

export function TikTokCampaignsPage() {
  const { lang } = usePublicLang()
  const t = getTikTokCopy(lang)
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [searchParams] = useSearchParams()
  const restored = readListState()
  const storeId = getSelectedStoreId() ?? 'default'
  const [preset, setPreset] = useState(searchParams.get('preset') || restored.preset || '30days')
  const [from, setFrom] = useState(searchParams.get('from') || restored.from || getRange('30days', '', '').from)
  const [to, setTo] = useState(searchParams.get('to') || restored.to || getRange('30days', '', '').to)
  const [level, setLevel] = useState<Level>((searchParams.get('level') as Level) || restored.level || 'campaign')
  const [status, setStatus] = useState(searchParams.get('status') || restored.status || 'on')
  const [search, setSearch] = useState(searchParams.get('q') || restored.search || '')
  const [debouncedSearch, setDebouncedSearch] = useState(search)
  const [searchOpen, setSearchOpen] = useState(false)
  const [campaignId, setCampaignId] = useState(searchParams.get('campaign_id') || restored.campaignId || '')
  const [adgroupId, setAdgroupId] = useState(searchParams.get('adgroup_id') || restored.adgroupId || '')
  const [page, setPage] = useState(Number(searchParams.get('page') || restored.page || 1))
  const [pageSize, setPageSize] = useState(Number(searchParams.get('page_size') || restored.pageSize || 10))
  const [sortBy, setSortBy] = useState(searchParams.get('sort_by') || restored.sortBy || 'spend')
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>((searchParams.get('sort_dir') as 'asc' | 'desc') || restored.sortDir || 'desc')
  const [columnsOpen, setColumnsOpen] = useState(false)
  const [columns, setColumns] = useState<string[]>(() => readCols(level))
  const [compareMode, setCompareMode] = useState(false)
  const [selected, setSelected] = useState<string[]>(restored.selected ?? [])
  const [comparing, setComparing] = useState(Boolean(restored.comparing))
  const [exportError, setExportError] = useState('')

  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  useEffect(() => {
    const timer = window.setTimeout(() => setDebouncedSearch(search), 300)
    return () => window.clearTimeout(timer)
  }, [search])

  useEffect(() => {
    setColumns(readCols(level))
  }, [level])

  useEffect(() => {
    const state: ListState = { preset, from, to, level, status, search, campaignId, adgroupId, page, pageSize, sortBy, sortDir, comparing, selected }
    sessionStorage.setItem(listStateKey(), JSON.stringify(state))
  }, [preset, from, to, level, status, search, campaignId, adgroupId, page, pageSize, sortBy, sortDir, comparing, selected])

  const statusQuery = useQuery({
    queryKey: ['tiktok-status', storeId],
    queryFn: () => api.tiktokStatus(),
    refetchInterval: (query) => {
      const status = query.state.data?.sync_status
      return status === 'pending' || status === 'running' ? 4000 : false
    },
  })

  const listQuery = useQuery({
    queryKey: ['tiktok-campaigns', storeId, statusQuery.data?.advertiser_id, statusQuery.data?.binding_version, range, preset, level, status, debouncedSearch, campaignId, adgroupId, page, pageSize, comparing, selected, sortBy, sortDir],
    queryFn: () =>
      api.tiktokCampaigns({
        from: range.from,
        to: range.to,
        preset,
        level,
        status: debouncedSearch ? 'all' : status,
        q: debouncedSearch,
        campaign_id: campaignId,
        adgroup_id: adgroupId,
        limit: pageSize,
        offset: (page - 1) * pageSize,
        sort_by: sortBy,
        sort_dir: sortDir,
        ids: comparing ? selected.join(',') : '',
      }),
    enabled: Boolean(statusQuery.data?.connected && statusQuery.data?.store_bound !== false),
    refetchInterval: (query) => {
      const status = query.state.data?.sync?.status
      return status === 'pending' || status === 'running' ? 4000 : false
    },
  })

  const rows = listQuery.data?.data ?? []
  const suggestionsQuery = useQuery({
    queryKey: ['tiktok-campaigns-suggest', storeId, statusQuery.data?.advertiser_id, range, level, campaignId, adgroupId, debouncedSearch],
    queryFn: () =>
      api.tiktokCampaigns({
        from: range.from,
        to: range.to,
        preset,
        level,
        status: 'all',
        q: debouncedSearch,
        campaign_id: campaignId,
        adgroup_id: adgroupId,
        limit: 500,
        offset: 0,
        sort_by: sortBy,
        sort_dir: sortDir,
      }),
    enabled: Boolean(statusQuery.data?.connected && statusQuery.data?.store_bound !== false) && searchOpen && debouncedSearch !== '',
  })
  const suggestions = suggestionsQuery.data?.data ?? []
  const currency = listQuery.data?.currency
  const syncing = ['pending', 'running'].includes(statusQuery.data?.sync_status ?? '')
    || ['pending', 'running'].includes(listQuery.data?.sync?.status ?? '')

  const resyncMutation = useMutation({
    mutationFn: () => api.tiktokCampaignResync({ from: range.from, to: range.to, preset }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['tiktok-campaigns'] })
      queryClient.invalidateQueries({ queryKey: ['tiktok-status'] })
    },
  })

  function persistCols(next: string[]) {
    setColumns(next)
    localStorage.setItem(colsKey(level), JSON.stringify(next))
  }

  function toggleColumn(key: string) {
    persistCols(columns.includes(key) ? columns.filter((item) => item !== key) : [...columns, key])
  }

  function toggleSort(key: string) {
    if (!SORTABLE.has(key)) return
    if (sortBy === key) {
      setSortDir((current) => (current === 'desc' ? 'asc' : 'desc'))
    } else {
      setSortBy(key)
      setSortDir('desc')
    }
    setPage(1)
  }

  function openLevel(next: Level, row?: TikTokCampaignRow) {
    setLevel(next)
    setPage(1)
    setComparing(false)
    setSelected([])
    if (row?.level === 'campaign') {
      setCampaignId(row.id)
      setAdgroupId('')
      return
    }
    if (row?.level === 'adgroup') {
      setAdgroupId(row.id)
      setCampaignId(row.campaign_id || campaignId)
      return
    }
    setCampaignId('')
    setAdgroupId('')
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
    setExportError('')
    try {
      const blob = await api.tiktokCampaignExport({
        from: range.from,
        to: range.to,
        preset,
        level,
        status: search ? 'all' : status,
        q: search,
        campaign_id: campaignId,
        adgroup_id: adgroupId,
        ids: comparing ? selected.join(',') : '',
        columns: columns.join(','),
        sort_by: sortBy,
        sort_dir: sortDir,
        lang,
      })
      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = 'campaigns.xlsx'
      link.click()
      URL.revokeObjectURL(url)
    } catch {
      setExportError(t.exportFailed)
    }
  }

  const lastPage = Math.max(1, Math.ceil((listQuery.data?.total ?? 0) / pageSize))
  const emptyLabel = syncing
    ? t.syncing
    : listQuery.data?.warning
      ? t.importFailed
      : level === 'adgroup'
        ? t.noAdgroups
        : level === 'ad'
          ? t.noAds
          : t.noCampaigns
  const parentLabel = adgroupId || campaignId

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
      ) : statusQuery.data?.needs_store_binding || statusQuery.data?.store_bound === false ? (
        <Card>
          <CardContent className="space-y-3 pt-6">
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.bindStoreFirst}</p>
            <Button asChild>
              <Link to="/settings/tiktok">{t.connectAccount}</Link>
            </Button>
          </CardContent>
        </Card>
      ) : (
        <Card>
          <CardContent className="space-y-4 pt-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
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
              <div className="flex flex-wrap items-center gap-2 text-sm text-[var(--color-muted-foreground)]">
                <span>
                  {t.lastSync}: {listQuery.data?.sync?.last_success_at || statusQuery.data?.last_success_at
                    ? formatRelativeAgo(listQuery.data?.sync?.last_success_at || statusQuery.data?.last_success_at, lang)
                    : '—'}
                </span>
                <Button variant="outline" disabled={syncing || resyncMutation.isPending} onClick={() => resyncMutation.mutate()}>
                  {syncing || resyncMutation.isPending ? t.syncing : t.resync}
                </Button>
              </div>
            </div>

            {parentLabel && (
              <div className="flex flex-wrap items-center gap-2 text-sm">
                <span>{t.parentFilter}: {campaignId}{adgroupId ? ` / ${adgroupId}` : ''}</span>
                <Button variant="outline" size="sm" onClick={() => { setCampaignId(''); setAdgroupId(''); setPage(1) }}>{t.clearParent}</Button>
              </div>
            )}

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
                  <Input type="date" value={from} max={to} onChange={(event) => { setFrom(event.target.value); setPage(1) }} />
                </div>
                <div>
                  <Label>{t.to}</Label>
                  <Input type="date" value={to} min={from} onChange={(event) => { setTo(event.target.value); setPage(1) }} />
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
            {!listQuery.data?.warning && listQuery.data?.sync?.incomplete && <p className="text-sm text-amber-700">{t.syncPartial}</p>}
            {listQuery.data?.coverage?.tiktok_from && listQuery.data?.coverage?.tracking_from && listQuery.data.coverage.tiktok_from !== listQuery.data.coverage.tracking_from && (
              <p className="text-sm text-[var(--color-muted-foreground)]">{t.coverageNote}: TikTok {listQuery.data.coverage.tiktok_from} · {t.groupTatabu} {listQuery.data.coverage.tracking_from}</p>
            )}
            {exportError && <p className="text-sm text-red-600">{exportError}</p>}

            {listQuery.isLoading ? (
              <p>{t.loading}</p>
            ) : listQuery.isError ? (
              <p className="text-sm text-red-600">{listQuery.error instanceof Error ? listQuery.error.message : t.campaignsFailed}</p>
            ) : rows.length === 0 ? (
              <p className="text-sm text-[var(--color-muted-foreground)]">{emptyLabel}</p>
            ) : (
              <Table>
                <TableHeader>
                  <TableRow>
                    {compareMode && <TableHead className="sticky start-0 z-20 bg-white" />}
                    <TableHead className="sticky start-0 z-20 bg-white">{t.colName}</TableHead>
                    {columns.map((key) => (
                      <TableHead key={key}>
                        {SORTABLE.has(key) ? (
                          <button type="button" className="inline-flex items-center gap-1" onClick={() => toggleSort(key)}>
                            {t[key as keyof TikTokCopy] ?? key}
                            {sortBy === key ? (sortDir === 'desc' ? <ArrowDown className="size-3" /> : <ArrowUp className="size-3" />) : null}
                          </button>
                        ) : (
                          t[key as keyof TikTokCopy] ?? key
                        )}
                      </TableHead>
                    ))}
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {rows.map((row) => (
                    <TableRow key={row.id}>
                      {compareMode && (
                        <TableCell className="sticky start-0 z-10 bg-white">
                          <input
                            type="checkbox"
                            checked={selected.includes(row.id)}
                            onChange={() => {
                              setSelected((current) => current.includes(row.id) ? current.filter((id) => id !== row.id) : current.length < 3 ? [...current, row.id] : current)
                            }}
                          />
                        </TableCell>
                      )}
                      <TableCell className="sticky start-0 z-10 bg-white">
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
                        <div className="mt-2">
                          <Button size="sm" onClick={() => openReport(row)}>{analyzeLabel(row.level, t)}</Button>
                        </div>
                      </TableCell>
                      {columns.map((key) => (
                        <TableCell key={key} title={cellValue(row, key, t, currency) === '—' ? t.unavailable : undefined}>{cellValue(row, key, t, currency)}</TableCell>
                      ))}
                    </TableRow>
                  ))}
                  <TableRow>
                    {compareMode && <TableCell className="sticky start-0 z-10 bg-white" />}
                    <TableCell className="sticky start-0 z-10 bg-white font-bold">{t.total}</TableCell>
                    {columns.map((key) => (
                      <TableCell key={key} className="font-bold">{summaryValue(listQuery.data?.summary, key, currency)}</TableCell>
                    ))}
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

function RateCard({
  label,
  value,
  count,
  width,
  benefit,
  tone,
}: {
  label: string
  value: string
  count: string
  width: number | null
  benefit: string
  tone: 'engaged' | 'bounce'
}) {
  const engaged = tone === 'engaged'
  return (
    <Card>
      <CardContent className="pt-6">
        <p className="text-sm">{label}</p>
        <p className={cn('mt-2 text-2xl font-bold', engaged ? 'text-emerald-700' : 'text-orange-600')}>{value}</p>
        <p className="text-sm">{count}</p>
        {width != null && (
          <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-[var(--color-muted)]">
            <div className={cn('h-full rounded-full', engaged ? 'bg-emerald-600' : 'bg-orange-500')} style={{ width: `${Math.min(100, Math.max(0, width))}%` }} />
          </div>
        )}
        <p className="mt-2 text-sm text-[var(--color-muted-foreground)]">{benefit}</p>
      </CardContent>
    </Card>
  )
}

export function TikTokCampaignReportPage() {
  const { lang } = usePublicLang()
  const t = getTikTokCopy(lang)
  const BackIcon = lang === 'en' ? ArrowLeft : ArrowRight
  const [searchParams, setSearchParams] = useSearchParams()
  const storeId = getSelectedStoreId() ?? 'default'
  const id = searchParams.get('id') ?? ''
  const level = (searchParams.get('level') as Level) || 'campaign'
  const preset = searchParams.get('preset') || '30days'
  const from = searchParams.get('from') || getRange('30days', '', '').from
  const to = searchParams.get('to') || getRange('30days', '', '').to
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])
  const [productPage, setProductPage] = useState(1)
  const [customerPage, setCustomerPage] = useState(1)

  const statusQuery = useQuery({
    queryKey: ['tiktok-status', storeId],
    queryFn: () => api.tiktokStatus(),
  })

  const reportQuery = useQuery({
    queryKey: ['tiktok-campaign-report', storeId, statusQuery.data?.advertiser_id, statusQuery.data?.binding_version, id, level, range.from, range.to],
    queryFn: () => api.tiktokCampaignReport({ id, level, from: range.from, to: range.to, preset }),
    enabled: Boolean(id),
  })

  useEffect(() => {
    setProductPage(1)
    setCustomerPage(1)
  }, [range.from, range.to, preset])

  if (!id) return <Navigate to="/tiktok/campaigns" replace />

  const report = reportQuery.data?.data
  const title = level === 'ad' ? t.analysisAd : level === 'adgroup' ? t.analysisAdgroup : t.analysisCampaign
  const products = reportQuery.data?.products ?? []
  const customers = reportQuery.data?.customers ?? []
  const productSlice = products.slice((productPage - 1) * 5, productPage * 5)
  const customerSlice = customers.slice((customerPage - 1) * 5, customerPage * 5)
  const currency = reportQuery.data?.currency
  const bounceCount = report?.visits != null && report.engaged_count != null ? Math.max(0, report.visits - report.engaged_count) : null

  function updatePeriod(nextPreset: string, nextFrom = from, nextTo = to) {
    const nextRange = getRange(nextPreset, nextFrom, nextTo)
    if (nextPreset === 'custom' && nextFrom && nextTo && nextFrom > nextTo) return
    setSearchParams({ id, level, preset: nextPreset, from: nextRange.from, to: nextRange.to })
  }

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
          <Select value={preset} onChange={(event) => updatePeriod(event.target.value)}>
            {getPresets(t).map((item) => (
              <option key={item.value} value={item.value}>{item.label}</option>
            ))}
          </Select>
        </div>
        {preset === 'custom' && (
          <>
            <div>
              <Label>{t.from}</Label>
              <Input type="date" value={from} max={to} onChange={(event) => updatePeriod('custom', event.target.value, to)} />
            </div>
            <div>
              <Label>{t.to}</Label>
              <Input type="date" value={to} min={from} onChange={(event) => updatePeriod('custom', from, event.target.value)} />
            </div>
          </>
        )}
      </div>

      {reportQuery.data?.warning && <p className="text-sm text-amber-700">{reportQuery.data.warning}</p>}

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
                [t.spend, money(report.tiktok.spend, currency?.advertiser)],
                [t.cpm, money(report.tiktok.cpm, currency?.advertiser, 1)],
                [t.impressions, countValue(report.tiktok.impressions)],
                [t.landingPageViews, countValue(report.tiktok.landing_page_views)],
                [t.lpvCost, money(report.tiktok.cost_per_landing_page_view, currency?.advertiser, 1)],
                [t.lpvRate, report.tiktok.landing_page_view_rate == null ? '—' : `${decimal(report.tiktok.landing_page_view_rate, 2)}%`],
              ].map(([label, value]) => (
                <div key={label} className="rounded-md border p-3">
                  <p className="text-xs text-[var(--color-muted-foreground)]">{label}</p>
                  <p className="mt-2 text-lg font-bold">{value}</p>
                </div>
              ))}
            </CardContent>
          </Card>

          <div className="grid gap-3 md:grid-cols-2">
            <RateCard
              label={t.engagement}
              value={formatPercent(report.engaged_rate, 0)}
              count={`${countValue(report.engaged_count)} ${t.engagedVisit}`}
              width={report.engaged_rate}
              benefit={t.engagedBenefit}
              tone="engaged"
            />
            <RateCard
              label={t.bounceRate}
              value={formatPercent(report.bounce_rate, 0)}
              count={`${countValue(bounceCount)} ${t.bounceVisit}`}
              width={report.bounce_rate}
              benefit={t.bounceBenefit}
              tone="bounce"
            />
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
                    [t.lpvVsUnique, countValue(report.tiktok.landing_page_views), countValue(report.unique_visitors), t.uniqueHint],
                    [t.whatsapp, '—', countValue(report.whatsapp_clicks)],
                    [t.metricCart, countValue(report.tiktok.add_to_cart), countValue(report.add_to_cart)],
                    [t.metricCheckout, countValue(report.tiktok.initiate_checkout), countValue(report.checkout_reached)],
                    [t.metricOrders, countValue(report.tiktok.complete_payment), countValue(report.orders)],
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
                    <TableCell>{money(report.tiktok.purchase_value, currency?.advertiser)}</TableCell>
                    <TableCell>{money(report.tiktok.cost_per_complete_payment, currency?.advertiser)}</TableCell>
                    <TableCell>{ratio(report.tiktok.roas)}</TableCell>
                  </TableRow>
                  <TableRow className="bg-[#edf5ff]">
                    <TableCell>{t.groupTatabu}</TableCell>
                    <TableCell>{money(report.sales, currency?.store)}</TableCell>
                    <TableCell>{money(report.cpa, currency?.advertiser)}</TableCell>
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
                      <TableCell>{money(customer.sales, currency?.store)}</TableCell>
                      <TableCell>{customer.positions.map((position) => position === 'first' ? t.positionFirst : position === 'middle' ? t.positionMiddle : t.positionLast).join(' · ')}</TableCell>
                      <TableCell title={customer.first_touch_at ? formatDateYmd(customer.first_touch_at) : ''}>{formatRelativeAgo(customer.first_touch_at, lang)}</TableCell>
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
