import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, CheckCircle2, Unplug } from 'lucide-react'
import { api, getSelectedStoreId } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Label, Select } from '@/components/ui/input'
import { TikTokLogo } from '@/components/integrations/IntegrationLogos'
import { getTikTokConnectCopy, type TikTokConnectCopy } from '@/lib/i18n/connectCopy'
import { useState } from 'react'
import { usePublicLang } from '@/lib/publicLang'

export function TikTokConnectPage() {
  const { lang } = usePublicLang()
  const t = getTikTokConnectCopy(lang)
  const BackIcon = lang === 'en' ? ArrowLeft : ArrowRight
  const [searchParams] = useSearchParams()
  const queryClient = useQueryClient()
  const connectedFlag = searchParams.get('connected') === '1'
  const oauthError = searchParams.get('error')
  const storeId = getSelectedStoreId() ?? 'default'

  const statusQuery = useQuery({
    queryKey: ['tiktok-status', storeId],
    queryFn: () => api.tiktokStatus(),
  })

  const connectMutation = useMutation({
    mutationFn: () => api.tiktokConnect(),
    onSuccess: ({ url }) => {
      window.location.href = url
    },
  })

  const disconnectMutation = useMutation({
    mutationFn: () => api.tiktokDisconnect(),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['tiktok-status'] })
      queryClient.invalidateQueries({ queryKey: ['tiktok-campaigns'] })
      queryClient.invalidateQueries({ queryKey: ['tiktok-campaign-report'] })
    },
  })

  const selectMutation = useMutation({
    mutationFn: (advertiserId: string) => api.tiktokSelectAdvertiser(advertiserId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['tiktok-status'] })
      queryClient.invalidateQueries({ queryKey: ['tiktok-campaigns'] })
      queryClient.invalidateQueries({ queryKey: ['tiktok-campaign-report'] })
    },
  })

  const status = statusQuery.data
  const connected = Boolean(status?.connected)
  const advertisers = status?.advertisers ?? []

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <Link to="/settings/ads" className="mb-3 inline-flex items-center gap-1 text-sm text-[var(--color-primary)] hover:underline">
          <BackIcon className="size-4" />
          {t.backToAds}
        </Link>
        <div className="mt-2 flex items-center gap-3">
          <TikTokLogo />
          <div>
            <h1 className="text-xl font-bold sm:text-2xl">{t.title}</h1>
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">
              {t.subtitle}
            </p>
          </div>
        </div>
      </div>

      {oauthError && (
        <Card>
          <CardContent className="pt-6 text-sm text-red-600">{oauthError}</CardContent>
        </Card>
      )}

      {connectedFlag && connected && (
        <Card>
          <CardContent className="flex items-start gap-3 pt-6">
            <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-green-600" />
            <p className="font-semibold text-green-800">{t.connectedSuccess}</p>
          </CardContent>
        </Card>
      )}

      {statusQuery.isLoading ? (
        <p>{t.checkingStatus}</p>
      ) : statusQuery.isError ? (
        <p className="text-sm text-red-600">
          {statusQuery.error instanceof Error ? statusQuery.error.message : t.statusFailed}
        </p>
      ) : !status?.configured ? (
        <Card>
          <CardContent className="space-y-3 pt-6 text-sm text-[var(--color-muted-foreground)]">
            <p>{t.notConfigured}</p>
            <p dir="ltr" className="font-mono text-xs">https://dashboard.tatabu.io/oauth/tiktok/callback</p>
          </CardContent>
        </Card>
      ) : connected ? (
        <Card>
          <CardContent className="space-y-4 pt-6">
            <div className="flex items-start gap-3">
              <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-green-600" />
              <div className="min-w-0 space-y-1">
                <p className="font-semibold text-green-800">{t.currentlyConnected}</p>
                <p className="text-sm text-[var(--color-muted-foreground)]">
                  {status.advertiser_name || t.adAccountFallback}
                  {status.advertiser_id && (
                    <span dir="ltr" className="ms-2 font-mono text-xs">
                      ({status.advertiser_id})
                    </span>
                  )}
                </p>
              </div>
            </div>

            <p className="text-sm text-[var(--color-muted-foreground)]">{t.bindStoreHint}</p>
            {status.needs_store_binding && <p className="text-sm text-amber-700">{t.unboundStore}</p>}
            {advertisers.length > 0 && (
              <div className="space-y-2">
                <Label>{t.adAccount}</Label>
                <Select
                  value={status.advertiser_id ?? ''}
                  onChange={(e) => selectMutation.mutate(e.target.value)}
                  disabled={selectMutation.isPending}
                >
                  <option value="">{t.adAccount}</option>
                  {advertisers.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.name} ({item.id})
                    </option>
                  ))}
                </Select>
              </div>
            )}

            <TrackingTemplates t={t} />

            <div className="flex flex-wrap gap-2">
              <Button asChild>
                <Link to="/tiktok/campaigns">{t.campaignPerformance}</Link>
              </Button>
              <Button
                variant="outline"
                onClick={() => disconnectMutation.mutate()}
                disabled={disconnectMutation.isPending}
              >
                <Unplug className="size-4" />
                {t.disconnect}
              </Button>
            </div>
            {disconnectMutation.isError && (
              <p className="text-sm text-red-600">
                {disconnectMutation.error instanceof Error
                  ? disconnectMutation.error.message
                  : t.disconnectFailed}
              </p>
            )}
          </CardContent>
        </Card>
      ) : (
        <Card>
          <CardContent className="space-y-4 pt-6">
            <p className="text-sm leading-7 text-[var(--color-muted-foreground)]">
              {t.consent}
            </p>
            <Button onClick={() => connectMutation.mutate()} disabled={connectMutation.isPending}>
              {connectMutation.isPending ? t.redirecting : t.connectAccount}
            </Button>
            {connectMutation.isError && (
              <p className="text-sm text-red-600">
                {connectMutation.error instanceof Error
                  ? connectMutation.error.message
                  : t.connectFailed}
              </p>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  )
}

const STANDARD_TEMPLATE = 'utm_source=tiktok&utm_medium=paid&utm_id=__CAMPAIGN_ID__&tatabu_group=__AID__&tatabu_creative=__CID__'
const SMART_TEMPLATE = 'utm_source=tiktok&utm_medium=paid&utm_id=__CAMPAIGN_ID__&tatabu_group=__AID__&tatabu_ad=__ADID_V2__&tatabu_creative=__CID__'

function TrackingTemplates({ t }: { t: TikTokConnectCopy }) {
  const [copied, setCopied] = useState<string | null>(null)

  async function copy(value: string) {
    await navigator.clipboard.writeText(value)
    setCopied(value)
  }

  return (
    <div className="space-y-3 rounded-md border p-3">
      <p className="font-semibold">{t.trackingTemplates}</p>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <code dir="ltr" className="block flex-1 overflow-wrap-anywhere rounded bg-[var(--color-muted)] p-2 text-xs">{STANDARD_TEMPLATE}</code>
        <Button variant="outline" size="sm" onClick={() => void copy(STANDARD_TEMPLATE)}>{copied === STANDARD_TEMPLATE ? t.copiedTemplate : t.copyTemplate}</Button>
      </div>
      <p className="font-semibold">{t.smartTemplate}</p>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <code dir="ltr" className="block flex-1 overflow-wrap-anywhere rounded bg-[var(--color-muted)] p-2 text-xs">{SMART_TEMPLATE}</code>
        <Button variant="outline" size="sm" onClick={() => void copy(SMART_TEMPLATE)}>{copied === SMART_TEMPLATE ? t.copiedTemplate : t.copyTemplate}</Button>
      </div>
    </div>
  )
}
