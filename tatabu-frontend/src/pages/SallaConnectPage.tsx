import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowLeft, ArrowRight, CheckCircle2, ExternalLink } from 'lucide-react'
import { api, pickSallaStore, setStoreId } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { SallaLogo } from '@/components/integrations/IntegrationLogos'
import { getSallaConnectCopy } from '@/lib/i18n/connectCopy'
import { usePublicLang } from '@/lib/publicLang'

export function SallaConnectPage() {
  const { lang } = usePublicLang()
  const t = getSallaConnectCopy(lang)
  const BackIcon = lang === 'en' ? ArrowLeft : ArrowRight
  const queryClient = useQueryClient()
  const [code, setCode] = useState('')
  const [sallaStoreId, setSallaStoreId] = useState('')
  const [claimError, setClaimError] = useState('')
  const [sendMessage, setSendMessage] = useState('')

  const statusQuery = useQuery({
    queryKey: ['salla-status'],
    queryFn: () => api.sallaStatus(),
  })

  const connected = statusQuery.data?.connected ?? []
  const installUrl = statusQuery.data?.install_url

  const claimMutation = useMutation({
    mutationFn: (code: string) => api.sallaClaim(code),
    onSuccess: async ({ user }) => {
      setClaimError('')
      setCode('')
      setSendMessage('')
      const store = pickSallaStore(user.stores)
      if (store) setStoreId(store.id)
      await queryClient.invalidateQueries({ queryKey: ['me'] })
      await queryClient.invalidateQueries({ queryKey: ['salla-status'] })
    },
    onError: (err) => {
      setClaimError(err instanceof Error ? err.message : t.claimFailed)
    },
  })

  const sendCodeMutation = useMutation({
    mutationFn: (id: number) => api.sallaSendClaimCode(id),
    onSuccess: (body) => {
      setSendMessage(body.message)
      setClaimError('')
    },
    onError: (err) => {
      setClaimError(err instanceof Error ? err.message : t.sendFailed)
    },
  })

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <Link to="/settings/store" className="mb-3 inline-flex items-center gap-1 text-sm text-[var(--color-primary)] hover:underline">
          <BackIcon className="size-4" />
          {t.backToStore}
        </Link>
        <div className="mt-2 flex items-center gap-3">
          <SallaLogo />
          <div>
            <h1 className="text-xl font-bold sm:text-2xl">{t.title}</h1>
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
              {t.subtitle}
            </p>
          </div>
        </div>
      </div>

      {connected.length > 0 ? (
        <Card>
          <CardContent className="flex items-start gap-3 pt-6">
            <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-green-600" />
            <div className="min-w-0 space-y-2">
              <p className="font-semibold text-green-800">{t.connectedStores}</p>
              <ul className="space-y-1 text-sm text-[var(--color-muted-foreground)]">
                {connected.map((store) => (
                  <li key={store.id}>
                    {store.name}
                    <span dir="ltr" className="ms-2 font-mono text-xs">
                      ({store.salla_store_id})
                    </span>
                  </li>
                ))}
              </ul>
            </div>
          </CardContent>
        </Card>
      ) : null}

      <ol className="space-y-3">
        <li className="rounded-2xl border bg-white p-4 sm:p-5">
          <p className="flex items-center gap-2 text-sm font-bold">
            <span className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-[var(--color-primary)] text-xs text-white">1</span>
            {t.step1Title}
          </p>
          <p className="mt-2 text-sm leading-7 text-[var(--color-muted-foreground)]">
            {t.step1Body}
          </p>
          {installUrl ? (
            <Button className="mt-3" asChild>
              <a href={installUrl} target="_blank" rel="noreferrer">
                <ExternalLink className="size-4" />
                {t.installApp}
              </a>
            </Button>
          ) : null}
        </li>
        <li className="rounded-2xl border bg-white p-4 sm:p-5">
          <p className="flex items-center gap-2 text-sm font-bold">
            <span className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-[var(--color-primary)] text-xs text-white">2</span>
            {t.step2Title}
          </p>
          <p className="mt-2 text-sm leading-7 text-[var(--color-muted-foreground)]">
            {t.step2Body}
          </p>
        </li>
      </ol>

      <Card>
        <CardHeader className="p-4 sm:p-6">
          <CardTitle className="text-base">{connected.length > 0 ? t.claimTitleExtra : t.claimTitle}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4 px-4 pb-4 sm:px-6 sm:pb-6">
            <p className="text-sm leading-7 text-[var(--color-muted-foreground)]">
              {t.claimHint}
            </p>
            <div className="grid gap-3 sm:grid-cols-[1fr_auto]">
              <div className="space-y-2">
                <Label htmlFor="claim-code">{t.claimCode}</Label>
                <Input
                  id="claim-code"
                  dir="ltr"
                  value={code}
                  onChange={(e) => setCode(e.target.value.toUpperCase())}
                  maxLength={8}
                />
              </div>
              <div className="flex items-end">
                <Button
                  className="w-full sm:w-auto"
                  disabled={claimMutation.isPending || code.trim().length < 6}
                  onClick={() => claimMutation.mutate(code.trim())}
                >
                  {t.claimSubmit}
                </Button>
              </div>
            </div>
            <p className="text-sm text-[var(--color-muted-foreground)]">{t.resendHint}</p>
            <div className="grid gap-3 sm:grid-cols-[1fr_auto]">
              <div className="space-y-2">
                <Label htmlFor="salla-store-id">{t.storeIdLabel}</Label>
                <Input
                  id="salla-store-id"
                  dir="ltr"
                  inputMode="numeric"
                  value={sallaStoreId}
                  onChange={(e) => setSallaStoreId(e.target.value)}
                />
              </div>
              <div className="flex items-end">
                <Button
                  variant="outline"
                  className="w-full sm:w-auto"
                  disabled={sendCodeMutation.isPending || !sallaStoreId.trim()}
                  onClick={() => sendCodeMutation.mutate(Number(sallaStoreId))}
                >
                  {t.sendCode}
                </Button>
              </div>
            </div>
            {sendMessage && <p className="text-sm text-green-700">{sendMessage}</p>}
          </CardContent>
        </Card>

      {(claimError || statusQuery.isError) && (
        <p className="text-sm text-red-600">
          {claimError || (statusQuery.error instanceof Error ? statusQuery.error.message : t.statusFailed)}
        </p>
      )}
    </div>
  )
}
