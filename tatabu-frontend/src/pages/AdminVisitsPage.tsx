import { useQuery } from '@tanstack/react-query'
import { format, parseISO } from 'date-fns'
import { ClipboardCheck } from 'lucide-react'
import { useState } from 'react'
import { SourceLogo } from '@/components/admin/SourceLogo'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { api, type TrafficVisit } from '@/lib/api'
import { getAdminCopy, type AdminCopy } from '@/lib/i18n/adminCopy'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'
import { cn } from '@/lib/utils'

type Kind = 'source' | 'type'

const METHOD_LABEL: Record<string, string> = {
  tracking_link: 'Tracking Link',
  click_id: 'Click ID',
  utm: 'UTM',
  referrer: 'Referrer',
}

export function AdminVisitsPage() {
  const { lang } = usePublicLang()
  const t = getAdminCopy(lang)
  const common = getCommonCopy(lang)
  const [kind, setKind] = useState<Kind>('source')
  const [result, setResult] = useState('')
  const [page, setPage] = useState(1)
  const [openUrl, setOpenUrl] = useState<string | null>(null)
  const [copied, setCopied] = useState(false)

  const query = useQuery({
    queryKey: ['admin-visits', kind, result, page],
    queryFn: () => api.adminVisits({ kind, result, page }),
  })

  const stats = query.data?.stats
  const cards =
    kind === 'source'
      ? [
          { label: t.totalVisits, value: stats?.total ?? 0, tone: '' },
          { label: t.known, value: stats?.known ?? 0, tone: 'text-emerald-700' },
          { label: t.unknown, value: stats?.unknown ?? 0, tone: '' },
        ]
      : [
          { label: t.totalVisits, value: stats?.total ?? 0, tone: '' },
          { label: t.ad, value: stats?.ad ?? 0, tone: 'text-emerald-700' },
          { label: t.organic, value: stats?.organic ?? 0, tone: '' },
          { label: t.unspecified, value: stats?.unspecified ?? 0, tone: '' },
        ]

  function switchKind(next: Kind) {
    setKind(next)
    setResult('')
    setPage(1)
  }

  async function copyUrl() {
    if (!openUrl) return
    try {
      await navigator.clipboard.writeText(openUrl)
      setCopied(true)
    } catch {
      setCopied(false)
    }
  }

  return (
    <div className="min-w-0 space-y-5">
      <div className="flex items-start gap-2">
        <ClipboardCheck className="mt-1 size-5 shrink-0 text-[var(--color-primary)]" />
        <div>
          <h1 className="text-xl font-bold sm:text-2xl">{t.visitsTitle}</h1>
          <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{t.visitsDesc}</p>
        </div>
      </div>

      <div className="flex flex-wrap gap-2">
        <TabButton active={kind === 'source'} onClick={() => switchKind('source')}>
          {t.reviewSource}
        </TabButton>
        <TabButton active={kind === 'type'} onClick={() => switchKind('type')}>
          {t.reviewType}
        </TabButton>
      </div>

      <div className={cn('grid gap-3', kind === 'source' ? 'sm:grid-cols-3' : 'sm:grid-cols-2 lg:grid-cols-4')}>
        {cards.map((card) => (
          <div key={card.label} className="rounded-xl border bg-white px-4 py-5 text-center">
            <p className="text-sm text-[var(--color-muted-foreground)]">{card.label}</p>
            <p className={cn('mt-2 text-3xl font-bold', card.tone)}>{card.value}</p>
          </div>
        ))}
      </div>

      <Select
        aria-label={t.allVisits}
        value={result}
        className="h-10 max-w-xs"
        onChange={(event) => {
          setResult(event.target.value)
          setPage(1)
        }}
      >
        <option value="">{t.allVisits}</option>
        {kind === 'source' ? (
          <>
            <option value="known">{t.known}</option>
            <option value="unknown">{t.unknown}</option>
          </>
        ) : (
          <>
            <option value="ad">{t.ad}</option>
            <option value="organic">{t.organic}</option>
            <option value="unspecified">{t.unspecified}</option>
          </>
        )}
      </Select>

      {query.isLoading ? <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p> : null}
      {query.isError ? <p className="text-sm text-rose-700">{query.error.message}</p> : null}

      <div className="rounded-xl border bg-white">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{t.store}</TableHead>
              <TableHead>{t.time}</TableHead>
              <TableHead>URL</TableHead>
              <TableHead>{t.clickId}</TableHead>
              <TableHead>{t.trackingId}</TableHead>
              <TableHead>{kind === 'type' ? t.utmMedium : t.utmSource}</TableHead>
              <TableHead>{t.referrer}</TableHead>
              <TableHead>{t.method}</TableHead>
              <TableHead>{kind === 'type' ? t.visitType : t.visitSource}</TableHead>
              {kind === 'source' ? <TableHead>{t.originalSource}</TableHead> : null}
            </TableRow>
          </TableHeader>
          <TableBody>
            {query.data?.data.length ? (
              query.data.data.map((visit) => (
                <TableRow key={visit.id}>
                  <TableCell>{visit.store_name || t.noMethod}</TableCell>
                  <TableCell className="whitespace-nowrap">
                    {visit.started_at ? format(parseISO(visit.started_at), 'yyyy/MM/dd HH:mm') : t.noMethod}
                  </TableCell>
                  <TableCell>
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={() => {
                        setCopied(false)
                        setOpenUrl(visit.url)
                      }}
                    >
                      {t.showUrl}
                    </Button>
                  </TableCell>
                  <TableCell dir="ltr" className="text-start">
                    {visit.click_ids.length ? visit.click_ids.join(', ') : t.noMethod}
                  </TableCell>
                  <TableCell>
                    <TrackingCell visit={visit} invalidLabel={t.trackingInvalid} emptyLabel={t.noMethod} />
                  </TableCell>
                  <TableCell dir="ltr" className="text-start">
                    {(kind === 'type' ? visit.utm_medium : visit.utm_source) || t.noMethod}
                  </TableCell>
                  <TableCell dir="ltr" className="text-start">
                    {visit.referrer_host || t.noMethod}
                  </TableCell>
                  <TableCell>{methodLabel(kind === 'type' ? visit.visit_type_method : visit.source_method, t)}</TableCell>
                  <TableCell>
                    <ResultLabel visit={visit} kind={kind} t={t} />
                  </TableCell>
                  {kind === 'source' ? (
                    <TableCell>
                      <SourceName name={visit.original_source_name} unknown={t.unknownSource} />
                    </TableCell>
                  ) : null}
                </TableRow>
              ))
            ) : (
              <TableRow>
                <TableCell colSpan={kind === 'source' ? 10 : 9} className="text-center text-[var(--color-muted-foreground)]">
                  {query.isLoading ? common.loading : t.emptyVisits}
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
      </div>

      {query.data && query.data.last_page > 1 ? (
        <div className="flex items-center justify-between gap-3 text-sm">
          <span>
            {common.page} {query.data.current_page} {common.of} {query.data.last_page}
          </span>
          <div className="flex gap-2">
            <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>
              {common.previous}
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={page >= query.data.last_page}
              onClick={() => setPage((current) => current + 1)}
            >
              {common.next}
            </Button>
          </div>
        </div>
      ) : null}

      {openUrl ? (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" role="presentation">
          <div role="dialog" aria-modal="true" className="w-full max-w-xl rounded-2xl bg-white p-5 shadow-lg">
            <h2 className="text-lg font-bold">{t.visitUrl}</h2>
            <p dir="ltr" className="mt-3 break-all rounded-lg bg-[var(--color-muted)] p-3 text-start text-sm">
              {openUrl}
            </p>
            <div className="mt-4 flex gap-2">
              <Button onClick={copyUrl}>{copied ? t.copied : t.copyUrl}</Button>
              <Button variant="outline" onClick={() => setOpenUrl(null)}>
                {t.close}
              </Button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  )
}

function TrackingCell({ visit, invalidLabel, emptyLabel }: { visit: TrafficVisit; invalidLabel: string; emptyLabel: string }) {
  if (!visit.tracking_code) return <span>{emptyLabel}</span>
  return (
    <div>
      <p dir="ltr" className="text-start font-semibold">?tt={visit.tracking_code}</p>
      <p className="text-xs text-[var(--color-muted-foreground)]">{visit.tracking_name || invalidLabel}</p>
    </div>
  )
}

function SourceName({ name, unknown }: { name?: string | null; unknown: string }) {
  if (!name) return <span>{unknown}</span>
  return (
    <span className="inline-flex items-center gap-2">
      <SourceLogo name={name} />
      <span>{name}</span>
    </span>
  )
}

function ResultLabel({ visit, kind, t }: { visit: TrafficVisit; kind: Kind; t: AdminCopy }) {
  if (kind === 'type') {
    const label = visit.visit_type === 'ad' ? t.ad : visit.visit_type === 'organic' ? t.organic : t.unspecified
    return <span>{label}</span>
  }

  return <SourceName name={visit.source_name} unknown={t.unknownSource} />
}

function methodLabel(method: string | null, t: AdminCopy) {
  if (!method) return t.noMethod
  return METHOD_LABEL[method] ?? method
}

function TabButton({
  active,
  onClick,
  children,
}: {
  active: boolean
  onClick: () => void
  children: string
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={cn(
        'cursor-pointer rounded-lg border px-3 py-2 text-sm',
        active
          ? 'border-[var(--color-primary)] bg-[var(--color-primary)] text-white'
          : 'bg-white hover:bg-[var(--color-muted)]',
      )}
    >
      {children}
    </button>
  )
}
