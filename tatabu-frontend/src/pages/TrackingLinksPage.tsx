import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { endOfMonth, format, startOfMonth, subDays, subMonths } from 'date-fns'
import { CalendarDays, MoreHorizontal, Search } from 'lucide-react'
import { useEffect, useRef, useState, useMemo, type ReactNode } from 'react'
import { useNavigate } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label, Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { analyticsPrefix, api, getSelectedStoreId, type TrackingLinkRow } from '@/lib/api'
import { getCommonCopy, type CommonCopy } from '@/lib/i18n/appCopy'
import { getTrackingLinksCopy } from '@/lib/i18n/trackingLinksCopy'
import { usePublicLang, type PublicLang } from '@/lib/publicLang'
import { formatCurrency, formatNumber, formatPercent, formatRelativeDays } from '@/lib/utils'

const ALL_TIME_FROM = '2000-01-01'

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
    return { from: ALL_TIME_FROM, to: format(now, 'yyyy-MM-dd') }
  }
  return { from, to }
}

export function TrackingLinksPage() {
  const { lang } = usePublicLang()
  const common = getCommonCopy(lang)
  const copy = getTrackingLinksCopy(lang)
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const presets = useMemo(() => periodOptions(lang, common), [lang, common])
  const [preset, setPreset] = useState('30days')
  const [from, setFrom] = useState(format(subDays(new Date(), 30), 'yyyy-MM-dd'))
  const [to, setTo] = useState(format(new Date(), 'yyyy-MM-dd'))
  const [status, setStatus] = useState('all')
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [suggestOpen, setSuggestOpen] = useState(false)
  const [rangeOpen, setRangeOpen] = useState(false)
  const [draftFrom, setDraftFrom] = useState(from)
  const [draftTo, setDraftTo] = useState(to)
  const [rangeError, setRangeError] = useState('')
  const [createOpen, setCreateOpen] = useState(false)
  const [destination, setDestination] = useState('')
  const [name, setName] = useState('')
  const [formError, setFormError] = useState('')
  const [createdUrl, setCreatedUrl] = useState<string | null>(null)
  const [editing, setEditing] = useState<TrackingLinkRow | null>(null)
  const [editName, setEditName] = useState('')
  const [toast, setToast] = useState('')

  const storeId = getSelectedStoreId()
  const range = useMemo(() => getRange(preset, from, to), [preset, from, to])

  useEffect(() => {
    const timer = window.setTimeout(() => setDebouncedSearch(search.trim()), 300)
    return () => window.clearTimeout(timer)
  }, [search])

  const query = useQuery({
    queryKey: ['tracking-links', storeId, range, status, debouncedSearch],
    queryFn: () =>
      api.trackingLinks({
        from: range.from,
        to: range.to,
        status,
        ...(debouncedSearch ? { q: debouncedSearch } : {}),
      }),
  })

  const createMutation = useMutation({
    mutationFn: () => api.createTrackingLink({ name: name.trim(), destination_url: destination.trim() }),
    onSuccess: (result) => {
      setCreatedUrl(result.data.url)
      setFormError('')
      queryClient.invalidateQueries({ queryKey: ['tracking-links'] })
    },
    onError: (error) => setFormError(error instanceof Error ? error.message : copy.loadFailed),
  })

  const updateMutation = useMutation({
    mutationFn: () => api.updateTrackingLink(editing!.id, editName.trim()),
    onSuccess: () => {
      setEditing(null)
      queryClient.invalidateQueries({ queryKey: ['tracking-links'] })
    },
    onError: (error) => setFormError(error instanceof Error ? error.message : copy.loadFailed),
  })

  const archiveMutation = useMutation({
    mutationFn: (id: number) => api.archiveTrackingLink(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['tracking-links'] }),
  })

  const restoreMutation = useMutation({
    mutationFn: (id: number) => api.restoreTrackingLink(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['tracking-links'] }),
  })

  const rows = query.data?.data ?? []
  const suggestions = suggestOpen ? rows.slice(0, 8) : []

  async function copyUrl(url: string) {
    try {
      await navigator.clipboard.writeText(url)
      setToast(copy.copied)
      window.setTimeout(() => setToast(''), 1800)
    } catch {
      setToast(copy.copy)
    }
  }

  function openCustomRange() {
    const today = format(new Date(), 'yyyy-MM-dd')
    setDraftFrom(preset === 'custom' ? from : today)
    setDraftTo(preset === 'custom' ? to : today)
    setRangeError('')
    setRangeOpen(true)
  }

  function applyCustomRange() {
    if (draftFrom > draftTo) {
      setRangeError(lang === 'en' ? 'The end date must be on or after the start date' : 'تاريخ النهاية يجب أن يكون بعد البداية أو مساويًا له')
      return
    }
    setFrom(draftFrom)
    setTo(draftTo)
    setPreset('custom')
    setRangeOpen(false)
  }

  function openBehavior(row: TrackingLinkRow) {
    const params = new URLSearchParams({
      tracking: String(row.id),
      view: 'behavior',
      preset,
      from: range.from,
      to: range.to,
    })
    navigate(`${analyticsPrefix()}/campaigns/report?${params.toString()}`)
  }

  function openCreate() {
    setDestination('')
    setName('')
    setFormError('')
    setCreatedUrl(null)
    setCreateOpen(true)
  }

  return (
    <div className="min-w-0 space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold sm:text-2xl">{copy.title}</h1>
          <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{copy.subtitle}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={() => navigate(`${analyticsPrefix()}/entry-links`)}>{copy.back}</Button>
          <Button onClick={openCreate}>{copy.create}</Button>
        </div>
      </div>

      <section className="rounded-2xl border bg-white p-3 shadow-sm">
        <div className="grid gap-3 lg:grid-cols-[minmax(0,1.6fr)_repeat(2,minmax(9rem,0.8fr))]">
          <div className="relative">
            <Label className="mb-1.5 block text-xs text-[var(--color-muted-foreground)]">{copy.searchLabel}</Label>
            <div className="relative">
              <Search className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" />
              <Input
                className="ps-9"
                value={search}
                placeholder={copy.searchPlaceholder}
                aria-label={copy.searchPlaceholder}
                autoComplete="off"
                onChange={(event) => {
                  setSuggestOpen(true)
                  setSearch(event.target.value)
                }}
                onFocus={() => setSuggestOpen(true)}
                onBlur={() => window.setTimeout(() => setSuggestOpen(false), 150)}
              />
            </div>
            {suggestions.length > 0 && (
              <div className="absolute z-30 mt-1 max-h-72 w-full overflow-auto rounded-xl border bg-white shadow-lg">
                {suggestions.map((item) => (
                  <button
                    key={item.id}
                    type="button"
                    className="flex w-full flex-col items-start gap-0.5 px-3 py-2.5 text-start hover:bg-[var(--color-muted)]"
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => {
                      setSearch(item.url)
                      setDebouncedSearch(item.url)
                      setSuggestOpen(false)
                    }}
                  >
                    <span className="w-full truncate text-sm font-medium">{item.name}</span>
                    <span dir="ltr" className="w-full truncate text-start text-xs text-[var(--color-muted-foreground)]">{item.url}</span>
                  </button>
                ))}
              </div>
            )}
          </div>
          <Field label={common.period} icon>
            <Select
              className="ps-9"
              value={rangeOpen ? 'custom' : preset}
              onChange={(event) => {
                if (event.target.value === 'custom') {
                  openCustomRange()
                  return
                }
                setPreset(event.target.value)
              }}
            >
              {presets.map((item) => (
                <option key={item.value} value={item.value}>{item.label}</option>
              ))}
            </Select>
          </Field>
          <Field label={copy.status}>
            <Select value={status} onChange={(event) => setStatus(event.target.value)}>
              <option value="all">{copy.all}</option>
              <option value="active">{copy.active}</option>
              <option value="archived">{copy.archived}</option>
            </Select>
          </Field>
        </div>
      </section>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Metric label={copy.cardLinks} value={formatNumber(query.data?.summary.link_count ?? 0)} />
        <Metric label={copy.cardVisitors} value={formatNumber(query.data?.summary.unique_visitors ?? 0)} />
        <Metric label={copy.cardBuyers} value={formatNumber(query.data?.summary.buyers ?? 0)} />
        <Metric label={copy.cardSales} value={formatCurrency(query.data?.summary.sales ?? 0)} />
      </div>

      <Card className="min-w-0 overflow-hidden">
        <CardHeader>
          <CardTitle>{copy.tableTitle}</CardTitle>
        </CardHeader>
        <CardContent className="px-3 sm:px-6">
          {query.isLoading ? <p>{common.loading}</p> : null}
          {query.isError ? <p className="text-sm text-red-600">{query.error instanceof Error ? query.error.message : copy.loadFailed}</p> : null}
          {!query.isLoading && !query.isError ? (
            <div className="-mx-3 overflow-x-auto sm:mx-0">
              <Table className="min-w-[720px]">
                <TableHeader>
                  <TableRow>
                    <TableHead>{copy.colName}</TableHead>
                    <TableHead>{copy.colCreated}</TableHead>
                    <TableHead className="text-end">{copy.colVisitors}</TableHead>
                    <TableHead className="text-end">{copy.colBuyers}</TableHead>
                    <TableHead className="text-end">{copy.colSales}</TableHead>
                    <TableHead className="text-end">{copy.colConversion}</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {rows.length ? rows.map((row) => (
                    <TableRow key={row.id}>
                      <TableCell>
                        <div className="flex items-start gap-2">
                          <p className="max-w-[16rem] truncate text-sm font-semibold" title={row.name}>{row.name}</p>
                          <LinkMenu label={copy.menu}>
                            {(close) => (
                              <>
                                <MenuItem onClick={() => { close(); copyUrl(row.url) }}>{copy.copy}</MenuItem>
                                <MenuItem onClick={() => { close(); setEditing(row); setEditName(row.name); setFormError('') }}>{copy.edit}</MenuItem>
                                <MenuItem onClick={() => {
                                  close()
                                  if (row.status === 'active') archiveMutation.mutate(row.id)
                                  else restoreMutation.mutate(row.id)
                                }}
                                >
                                  {row.status === 'active' ? copy.archive : copy.restore}
                                </MenuItem>
                              </>
                            )}
                          </LinkMenu>
                        </div>
                        {row.status === 'archived' ? <p className="text-xs text-[var(--color-muted-foreground)]">{copy.archivedTag}</p> : null}
                        <button
                          type="button"
                          className="mt-2 rounded-md border bg-[var(--color-muted)]/60 px-2 py-1 text-[11px] font-medium hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]"
                          onClick={() => openBehavior(row)}
                        >
                          {copy.behavior}
                        </button>
                      </TableCell>
                      <TableCell className="whitespace-nowrap text-sm">{formatRelativeDays(row.created_at, lang)}</TableCell>
                      <TableCell className="text-end tabular-nums">{formatNumber(row.unique_visitors ?? 0)}</TableCell>
                      <TableCell className="text-end tabular-nums">{formatNumber(row.buyers ?? 0)}</TableCell>
                      <TableCell className="text-end tabular-nums">{formatCurrency(row.sales ?? 0)}</TableCell>
                      <TableCell className="text-end tabular-nums">{row.conversion_rate == null ? '—' : formatPercent(row.conversion_rate, 0)}</TableCell>
                    </TableRow>
                  )) : (
                    <TableRow>
                      <TableCell colSpan={6} className="text-center text-[var(--color-muted-foreground)]">{copy.empty}</TableCell>
                    </TableRow>
                  )}
                </TableBody>
              </Table>
            </div>
          ) : null}
        </CardContent>
      </Card>

      {rangeOpen ? (
        <Dialog title={lang === 'en' ? 'Custom period' : 'فترة مخصصة'} onClose={() => setRangeOpen(false)} closeLabel={copy.close}>
          <form className="space-y-3" onSubmit={(event) => { event.preventDefault(); applyCustomRange() }}>
            <Field label={common.from}><Input type="date" required value={draftFrom} onChange={(event) => setDraftFrom(event.target.value)} /></Field>
            <Field label={common.to}><Input type="date" required value={draftTo} onChange={(event) => setDraftTo(event.target.value)} /></Field>
            {rangeError ? <p className="text-sm text-rose-700">{rangeError}</p> : null}
            <Button type="submit">{lang === 'en' ? 'Apply period' : 'تطبيق الفترة'}</Button>
          </form>
        </Dialog>
      ) : null}

      {createOpen ? (
        <Dialog title={copy.createTitle} onClose={() => setCreateOpen(false)} closeLabel={copy.close}>
          {createdUrl ? (
            <div className="space-y-3">
              <p className="text-sm">{copy.createdNotice}</p>
              <p dir="ltr" className="break-all rounded-lg bg-[var(--color-muted)] p-3 text-start text-sm">{createdUrl}</p>
              <div className="flex gap-2">
                <Button type="button" variant="outline" onClick={() => copyUrl(createdUrl)}>{copy.copy}</Button>
                <Button type="button" onClick={() => setCreateOpen(false)}>{copy.done}</Button>
              </div>
            </div>
          ) : (
            <form className="space-y-3" onSubmit={(event) => { event.preventDefault(); setFormError(''); createMutation.mutate() }}>
              <p className="text-sm text-[var(--color-muted-foreground)]">{copy.createHelp}</p>
              <Field label={copy.destination}>
                <Input dir="ltr" type="url" required value={destination} placeholder="https://" onChange={(event) => setDestination(event.target.value)} />
              </Field>
              <Field label={copy.name}>
                <Input required maxLength={100} value={name} placeholder={copy.namePlaceholder} onChange={(event) => setName(event.target.value)} />
              </Field>
              {formError ? <p className="text-sm text-rose-700">{formError}</p> : null}
              <Button type="submit" disabled={createMutation.isPending}>{copy.submit}</Button>
            </form>
          )}
        </Dialog>
      ) : null}

      {editing ? (
        <Dialog title={copy.editTitle} onClose={() => setEditing(null)} closeLabel={copy.close}>
          <form className="space-y-3" onSubmit={(event) => { event.preventDefault(); setFormError(''); updateMutation.mutate() }}>
            <Field label={copy.name}>
              <Input required maxLength={100} value={editName} onChange={(event) => setEditName(event.target.value)} />
            </Field>
            {formError ? <p className="text-sm text-rose-700">{formError}</p> : null}
            <Button type="submit" disabled={updateMutation.isPending}>{copy.save}</Button>
          </form>
        </Dialog>
      ) : null}

      {toast ? <div className="fixed bottom-4 start-4 z-50 rounded-lg bg-slate-900 px-3 py-2 text-sm text-white">{toast}</div> : null}
    </div>
  )
}

function periodOptions(lang: PublicLang, common: CommonCopy) {
  return [
    { value: 'today', label: common.today },
    { value: 'yesterday', label: common.yesterday },
    { value: 'month', label: common.thisMonth },
    { value: 'last_month', label: common.lastMonth },
    { value: '30days', label: lang === 'en' ? 'Last 30 days' : 'آخر 30 يوم' },
    { value: 'all', label: lang === 'en' ? 'All time' : 'طوال الفترة' },
    { value: 'custom', label: lang === 'en' ? 'Custom period' : 'فترة مخصصة' },
  ]
}

function Field({ label, icon, children }: { label: string; icon?: boolean; children: ReactNode }) {
  return (
    <div className="space-y-1.5">
      <Label className="text-xs text-[var(--color-muted-foreground)]">{label}</Label>
      <div className="relative">
        {icon ? <CalendarDays className="pointer-events-none absolute top-2.5 start-3 size-4 text-[var(--color-muted-foreground)]" /> : null}
        {children}
      </div>
    </div>
  )
}

function Metric({ label, value }: { label: string; value: string }) {
  return (
    <Card>
      <CardContent className="px-5 py-4">
        <p className="text-xs text-[var(--color-muted-foreground)]">{label}</p>
        <p className="mt-1 text-2xl font-semibold tabular-nums">{value}</p>
      </CardContent>
    </Card>
  )
}

function LinkMenu({ label, children }: { label: string; children: (close: () => void) => ReactNode }) {
  const [open, setOpen] = useState(false)
  const [position, setPosition] = useState({ top: 0, left: 0 })
  const buttonRef = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    if (!open) return
    function close() {
      setOpen(false)
    }
    window.addEventListener('mousedown', close)
    window.addEventListener('scroll', close, true)
    return () => {
      window.removeEventListener('mousedown', close)
      window.removeEventListener('scroll', close, true)
    }
  }, [open])

  return (
    <>
      <button
        ref={buttonRef}
        type="button"
        className="grid size-7 shrink-0 place-items-center rounded-md border bg-white text-[var(--color-muted-foreground)] hover:text-[var(--color-foreground)]"
        aria-label={label}
        aria-expanded={open}
        onMouseDown={(event) => event.stopPropagation()}
        onClick={() => {
          const rect = buttonRef.current?.getBoundingClientRect()
          if (rect) setPosition({ top: rect.bottom + 4, left: Math.max(8, rect.right - 176) })
          setOpen((current) => !current)
        }}
      >
        <MoreHorizontal className="size-4" />
      </button>
      {open ? (
        <div
          className="fixed z-50 w-44 rounded-xl border bg-white py-1 shadow-lg"
          style={{ top: position.top, left: position.left }}
          onMouseDown={(event) => event.stopPropagation()}
        >
          {children(() => setOpen(false))}
        </div>
      ) : null}
    </>
  )
}

function MenuItem({ onClick, children }: { onClick: () => void; children: ReactNode }) {
  return (
    <button type="button" className="block w-full px-3 py-2 text-start text-sm hover:bg-[var(--color-muted)]" onClick={onClick}>
      {children}
    </button>
  )
}

function Dialog({ title, closeLabel, onClose, children }: { title: string; closeLabel: string; onClose: () => void; children: ReactNode }) {
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" role="presentation" onMouseDown={onClose}>
      <div role="dialog" aria-modal="true" className="w-full max-w-md rounded-2xl bg-white p-5 shadow-lg" onMouseDown={(event) => event.stopPropagation()}>
        <div className="mb-4 flex items-center justify-between gap-3">
          <h2 className="text-lg font-bold">{title}</h2>
          <Button variant="outline" size="sm" onClick={onClose}>{closeLabel}</Button>
        </div>
        {children}
      </div>
    </div>
  )
}
