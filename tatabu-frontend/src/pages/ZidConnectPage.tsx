import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, CheckCircle2, ExternalLink } from 'lucide-react'
import { api, pickZidStore, setZidStoreId } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { IntegrationLogo } from '@/components/integrations/IntegrationLogos'
import { getZidConnectCopy } from '@/lib/i18n/connectCopy'
import { usePublicLang } from '@/lib/publicLang'

export function ZidConnectPage() {
  const { lang } = usePublicLang()
  const t = getZidConnectCopy(lang)
  const BackIcon = lang === 'en' ? ArrowLeft : ArrowRight
  const queryClient = useQueryClient()
  const [searchParams] = useSearchParams()
  const [code, setCode] = useState('')
  const [externalStoreId, setExternalStoreId] = useState('')
  const [claimError, setClaimError] = useState('')
  const [sendMessage, setSendMessage] = useState('')
  const connectedFlag = searchParams.get('connected') === '1'
  const oauthError = searchParams.get('error')

  const statusQuery = useQuery({
    queryKey: ['zid-status'],
    queryFn: () => api.zidStatus(),
  })

  const connected = statusQuery.data?.connected ?? []
  const installUrl = statusQuery.data?.install_url
  const configured = statusQuery.data?.configured ?? false

  const connectMutation = useMutation({
    mutationFn: () => api.zidConnect(),
    onSuccess: ({ url }) => {
      window.location.href = url
    },
    onError: (err) => {
      setClaimError(err instanceof Error ? err.message : t.connectFailed)
    },
  })

  const claimMutation = useMutation({
    mutationFn: (value: string) => api.zidClaim(value),
    onSuccess: async ({ user }) => {
      setClaimError('')
      setCode('')
      setSendMessage('')
      const store = pickZidStore(user.stores)
      if (store) setZidStoreId(store.id)
      await queryClient.invalidateQueries({ queryKey: ['me'] })
      await queryClient.invalidateQueries({ queryKey: ['zid-status'] })
    },
    onError: (err) => {
      setClaimError(err instanceof Error ? err.message : t.claimFailed)
    },
  })

  const sendCodeMutation = useMutation({
    mutationFn: (id: string) => api.zidSendClaimCode(id),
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
          <IntegrationLogo id="zid" className="h-12 w-14 object-contain" />
          <div>
            <h1 className="text-xl font-bold sm:text-2xl">{t.title}</h1>
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
              {t.subtitle}
            </p>
          </div>
        </div>
      </div>

      {oauthError && <p className="text-sm text-red-600">{oauthError}</p>}

      {connectedFlag && connected.length > 0 ? (
        <Card>
          <CardContent className="flex items-start gap-3 pt-6">
            <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-green-600" />
            <p className="font-semibold text-green-800">{t.connectedSuccess}</p>
          </CardContent>
        </Card>
      ) : null}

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
                    {store.external_store_id ? (
                      <span dir="ltr" className="ms-2 font-mono text-xs">
                        ({store.external_store_id})
                      </span>
                    ) : null}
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
          <Button
            className="mt-3"
            disabled={!configured || connectMutation.isPending}
            onClick={() => connectMutation.mutate()}
          >
            {t.connectFromDashboard}
          </Button>
          {!configured && !statusQuery.isLoading ? (
            <p className="mt-2 text-sm text-[var(--color-muted-foreground)]">{t.notConfigured}</p>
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
          {installUrl ? (
            <Button className="mt-3" variant="outline" asChild>
              <a href={installUrl} target="_blank" rel="noreferrer">
                <ExternalLink className="size-4" />
                {t.installApp}
              </a>
            </Button>
          ) : null}
        </li>
      </ol>

      <Card>
        <CardHeader className="p-4 sm:p-6">
          <CardTitle className="text-base">{connected.length > 0 ? t.claimTitleExtra : t.claimTitle}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4 px-4 pb-4 sm:px-6 sm:pb-6">
          <div className="grid gap-3 sm:grid-cols-[1fr_auto]">
            <div className="space-y-2">
              <Label htmlFor="zid-claim-code">{t.claimCode}</Label>
              <Input
                id="zid-claim-code"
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
              <Label htmlFor="zid-store-id">{t.storeIdLabel}</Label>
              <Input
                id="zid-store-id"
                dir="ltr"
                value={externalStoreId}
                onChange={(e) => setExternalStoreId(e.target.value.trim())}
              />
            </div>
            <div className="flex items-end">
              <Button
                variant="outline"
                className="w-full sm:w-auto"
                disabled={sendCodeMutation.isPending || !externalStoreId}
                onClick={() => sendCodeMutation.mutate(externalStoreId)}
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
