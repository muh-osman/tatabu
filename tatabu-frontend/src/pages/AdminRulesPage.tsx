import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { SlidersHorizontal } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { SourceLogo } from '@/components/admin/SourceLogo'
import { Button } from '@/components/ui/button'
import { Input, Label } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { api, type TrafficRule, type TrafficSource } from '@/lib/api'
import { getAdminCopy, type AdminCopy } from '@/lib/i18n/adminCopy'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'
import { cn } from '@/lib/utils'

type Kind = 'source' | 'type'
type Method = 'click_id' | 'utm' | 'referrer'

const METHOD_LABEL: Record<Method, string> = {
  click_id: 'Click ID',
  utm: 'UTM',
  referrer: 'Referrer',
}

const TYPE_RESULTS = ['ad', 'organic', 'unspecified'] as const

export function AdminRulesPage() {
  const { lang } = usePublicLang()
  const t = getAdminCopy(lang)
  const common = getCommonCopy(lang)
  const queryClient = useQueryClient()
  const [kind, setKind] = useState<Kind>('source')
  const [method, setMethod] = useState<Method>('click_id')
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState<TrafficRule | null | 'new'>(null)
  const [matchValue, setMatchValue] = useState('')
  const [result, setResult] = useState('')
  const [showNewSource, setShowNewSource] = useState(false)
  const [sourceName, setSourceName] = useState('')
  const [logo, setLogo] = useState<string | null>(null)
  const [formError, setFormError] = useState('')

  const sourcesQuery = useQuery({
    queryKey: ['admin-sources'],
    queryFn: () => api.adminSources(),
  })
  const rulesQuery = useQuery({
    queryKey: ['admin-rules'],
    queryFn: () => api.adminRules(),
  })

  const sources = sourcesQuery.data?.data ?? []
  const methods: Method[] = kind === 'type' ? ['click_id', 'utm'] : ['click_id', 'utm', 'referrer']

  useEffect(() => {
    if (editing === 'new' && kind === 'source' && !result && sources[0]) {
      setResult(sources[0].name)
    }
  }, [editing, kind, result, sources])

  const rows = useMemo(() => {
    const needle = search.trim().toLowerCase()
    return (rulesQuery.data?.data ?? []).filter((rule) => {
      if (rule.kind !== kind || rule.method !== method) return false
      if (!needle) return true
      return `${rule.match_value} ${rule.result}`.toLowerCase().includes(needle)
    })
  }, [rulesQuery.data, kind, method, search])

  const saveRule = useMutation({
    mutationFn: async () => {
      if (editing === 'new') {
        return api.createAdminRule({ kind, method, match_value: matchValue, result })
      }
      if (editing) {
        return api.updateAdminRule(editing.id, { match_value: matchValue, result })
      }
      return null
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-rules'] })
      setEditing(null)
    },
    onError: (error: Error) => setFormError(error.message),
  })

  const toggleRule = useMutation({
    mutationFn: ({ id, enabled }: { id: number; enabled: boolean }) => api.updateAdminRule(id, { enabled }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin-rules'] }),
  })

  const createSource = useMutation({
    mutationFn: () => api.createAdminSource({ name: sourceName.trim(), logo }),
    onSuccess: async (response) => {
      await queryClient.invalidateQueries({ queryKey: ['admin-sources'] })
      setResult(response.data.name)
      setShowNewSource(false)
      setSourceName('')
      setLogo(null)
      setFormError('')
    },
    onError: (error: Error) => setFormError(error.message),
  })

  function switchKind(next: Kind) {
    setKind(next)
    setMethod('click_id')
    setSearch('')
  }

  function openEditor(rule: TrafficRule | 'new') {
    setFormError('')
    setShowNewSource(false)
    setSourceName('')
    setLogo(null)
    if (rule === 'new') {
      setEditing('new')
      setMatchValue('')
      setResult(kind === 'type' ? 'ad' : (sources[0]?.name ?? ''))
      return
    }
    setEditing(rule)
    setMatchValue(rule.match_value)
    setResult(rule.result)
  }

  async function onLogo(file: File | undefined) {
    if (!file) {
      setLogo(null)
      return
    }
    if (file.size > 400_000) {
      setFormError(t.logoTooLarge)
      return
    }
    try {
      setLogo(await readFile(file))
      setFormError('')
    } catch {
      setFormError(t.logoReadFailed)
    }
  }

  const selectedSource = sources.find((source) => source.name === result)

  return (
    <div className="min-w-0 space-y-5">
      <div className="flex items-start gap-2">
        <SlidersHorizontal className="mt-1 size-5 shrink-0 text-[var(--color-primary)]" />
        <div>
          <h1 className="text-xl font-bold sm:text-2xl">{t.rulesTitle}</h1>
          <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{t.rulesDesc}</p>
          <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{t.rulesNote}</p>
        </div>
      </div>

      <div className="rounded-xl border bg-white p-4 text-sm leading-7">
        <p className="font-semibold">{t.howTitle}</p>
        <ul className="mt-1 list-disc ps-5 text-[var(--color-muted-foreground)]">
          <li>{t.howSource}</li>
          <li>{t.howTracking}</li>
          <li>{t.howType}</li>
          <li>{t.howStop}</li>
          <li>{t.howFallback}</li>
          <li>{t.howStart}</li>
        </ul>
      </div>

      <div className="flex flex-wrap gap-2">
        <TabButton active={kind === 'source'} onClick={() => switchKind('source')}>
          {t.rulesSource}
        </TabButton>
        <TabButton active={kind === 'type'} onClick={() => switchKind('type')}>
          {t.rulesType}
        </TabButton>
      </div>

      <div className="flex flex-wrap gap-2">
        {methods.map((item) => (
          <TabButton
            key={item}
            active={method === item}
            onClick={() => {
              setMethod(item)
              setSearch('')
            }}
          >
            {METHOD_LABEL[item]}
          </TabButton>
        ))}
      </div>

      <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
        <Button onClick={() => openEditor('new')}>{t.addRule}</Button>
        <Input
          value={search}
          onChange={(event) => setSearch(event.target.value)}
          placeholder={t.searchRules}
          className="sm:max-w-xs"
        />
      </div>

      {rulesQuery.isLoading ? <p className="text-sm text-[var(--color-muted-foreground)]">{common.loading}</p> : null}
      {rulesQuery.isError ? <p className="text-sm text-rose-700">{rulesQuery.error.message}</p> : null}

      <div className="rounded-xl border bg-white">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{t.match}</TableHead>
              <TableHead>{kind === 'type' ? t.visitType : t.visitSource}</TableHead>
              <TableHead>{t.enabled}</TableHead>
              <TableHead>{t.edit}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length ? (
              rows.map((rule) => (
                <TableRow key={rule.id}>
                  <TableCell dir="ltr" className="text-start font-medium">
                    {rule.match_value}
                  </TableCell>
                  <TableCell>
                    <ResultLabel rule={rule} sources={sources} t={t} />
                  </TableCell>
                  <TableCell>
                    <input
                      type="checkbox"
                      className="size-4 cursor-pointer accent-[var(--color-primary)]"
                      checked={rule.enabled}
                      aria-label={t.enabled}
                      onChange={(event) => toggleRule.mutate({ id: rule.id, enabled: event.target.checked })}
                    />
                  </TableCell>
                  <TableCell>
                    <Button variant="outline" size="sm" onClick={() => openEditor(rule)}>
                      {t.edit}
                    </Button>
                  </TableCell>
                </TableRow>
              ))
            ) : (
              <TableRow>
                <TableCell colSpan={4} className="text-center text-[var(--color-muted-foreground)]">
                  {rulesQuery.isLoading ? common.loading : t.emptyRules}
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
      </div>

      {editing ? (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" role="presentation">
          <div role="dialog" aria-modal="true" className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-5 shadow-lg">
            <h2 className="text-lg font-bold">{editing === 'new' ? t.addTitle : t.editTitle}</h2>
            <form
              className="mt-4 space-y-3"
              onSubmit={(event) => {
                event.preventDefault()
                setFormError('')
                if (kind === 'source' && !result) {
                  setFormError(t.sourceRequired)
                  return
                }
                saveRule.mutate()
              }}
            >
              <div>
                <Label>{t.recognition}</Label>
                <Input className="mt-1" value={METHOD_LABEL[method]} disabled />
              </div>
              <div>
                <Label htmlFor="rule-match">{t.match}</Label>
                <Input
                  id="rule-match"
                  className="mt-1"
                  dir="ltr"
                  required
                  value={matchValue}
                  onChange={(event) => setMatchValue(event.target.value)}
                />
              </div>
              <div>
                <Label htmlFor="rule-result">{kind === 'type' ? t.visitType : t.visitSource}</Label>
                {kind === 'type' ? (
                  <select
                    id="rule-result"
                    className="mt-1 flex h-10 w-full cursor-pointer rounded-md border bg-transparent px-3 text-sm"
                    value={result}
                    onChange={(event) => setResult(event.target.value)}
                  >
                    {TYPE_RESULTS.map((item) => (
                      <option key={item} value={item}>
                        {typeLabel(item, t)}
                      </option>
                    ))}
                  </select>
                ) : (
                  <>
                    <select
                      id="rule-result"
                      required
                      className="mt-1 flex h-10 w-full cursor-pointer rounded-md border bg-transparent px-3 text-sm"
                      value={result}
                      onChange={(event) => setResult(event.target.value)}
                    >
                      {sources.map((source) => (
                        <option key={source.id} value={source.name}>
                          {source.name}
                        </option>
                      ))}
                    </select>
                    <div className="mt-2 flex items-center gap-3">
                      {selectedSource ? <SourceLogo name={selectedSource.name} logo={selectedSource.logo} /> : null}
                      <Button type="button" variant="outline" size="sm" onClick={() => setShowNewSource((open) => !open)}>
                        {t.addSource}
                      </Button>
                    </div>
                    {showNewSource ? (
                      <div className="mt-3 space-y-2 rounded-xl bg-[var(--color-muted)] p-3">
                        <Label htmlFor="new-source-name">{t.newSourceName}</Label>
                        <Input
                          id="new-source-name"
                          value={sourceName}
                          placeholder={t.newSourcePlaceholder}
                          onChange={(event) => setSourceName(event.target.value)}
                        />
                        <Label htmlFor="new-source-logo">{t.sourceLogo}</Label>
                        <Input
                          id="new-source-logo"
                          type="file"
                          accept="image/png,image/jpeg,image/webp,image/svg+xml"
                          onChange={(event) => onLogo(event.target.files?.[0])}
                        />
                        {logo ? (
                          <img src={logo} alt="" className="size-14 rounded object-contain" />
                        ) : (
                          <p className="text-xs text-[var(--color-muted-foreground)]">{t.logoHint}</p>
                        )}
                        <Button type="button" size="sm" disabled={createSource.isPending || !sourceName.trim()} onClick={() => createSource.mutate()}>
                          {t.saveSource}
                        </Button>
                      </div>
                    ) : null}
                  </>
                )}
              </div>
              {formError ? <p className="text-sm text-rose-700">{formError}</p> : null}
              <div className="flex gap-2 pt-1">
                <Button type="submit" disabled={saveRule.isPending}>
                  {t.saveRule}
                </Button>
                <Button type="button" variant="outline" onClick={() => setEditing(null)}>
                  {common.cancel}
                </Button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </div>
  )
}

function ResultLabel({ rule, sources, t }: { rule: TrafficRule; sources: TrafficSource[]; t: AdminCopy }) {
  if (rule.kind === 'type') return <span>{typeLabel(rule.result, t)}</span>
  const source = sources.find((item) => item.name === rule.result)
  return (
    <span className="inline-flex items-center gap-2">
      <SourceLogo name={rule.result} logo={source?.logo} />
      <span>{rule.result}</span>
    </span>
  )
}

function typeLabel(code: string, t: AdminCopy) {
  if (code === 'ad') return t.ad
  if (code === 'organic') return t.organic
  return t.unspecified
}

function TabButton({ active, onClick, children }: { active: boolean; onClick: () => void; children: string }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className={cn(
        'cursor-pointer rounded-lg border px-3 py-2 text-sm',
        active ? 'border-[var(--color-primary)] bg-[var(--color-primary)] text-white' : 'bg-white hover:bg-[var(--color-muted)]',
      )}
    >
      {children}
    </button>
  )
}

function readFile(file: File) {
  return new Promise<string>((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => resolve(String(reader.result))
    reader.onerror = () => reject(new Error('read failed'))
    reader.readAsDataURL(file)
  })
}
