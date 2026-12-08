import { Link } from 'react-router-dom'
import { Clock3, Link2, Lock } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { integrationLogos } from '@/components/integrations/IntegrationLogos'
import { adPlatformIntegrations, storeIntegrations, type Integration } from '@/lib/integrations'
import { getIntegrationCopy, getSettingsCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

function IntegrationsGrid({
  title,
  description,
  integrations,
}: {
  title: string
  description: string
  integrations: Integration[]
}) {
  const { lang } = usePublicLang()
  const t = getSettingsCopy(lang)
  const integrationCopy = getIntegrationCopy(lang)

  return (
    <div className="min-w-0 space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-2">
          <Link2 className="mt-1 size-5 shrink-0 text-[var(--color-primary)]" />
          <div>
            <h1 className="text-xl font-bold sm:text-2xl">{title}</h1>
            <p className="mt-1 text-sm text-[var(--color-muted-foreground)]">{description}</p>
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {integrations.map((item) => {
          const copy = integrationCopy[item.id] ?? { title: item.title, description: item.description }
          return (
            <article
              key={item.id}
              className="relative flex min-h-[280px] flex-col rounded-2xl border bg-white p-5 text-center shadow-sm"
            >
              {item.comingSoon && (
                <span className="absolute top-3 start-3 inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                  <Clock3 className="size-3" />
                  {lang === 'en' ? 'Soon' : 'قريبًا'}
                </span>
              )}

              <div className="mt-4 flex justify-center">{integrationLogos[item.id]}</div>
              <h2 className="mt-4 text-base font-bold">{copy.title}</h2>
              <p className="mt-2 text-sm leading-6 text-[var(--color-muted-foreground)]">{copy.description}</p>

              <div className="mt-auto pt-5">
                {item.comingSoon || !item.settingsHref ? (
                  <div className="flex min-h-10 items-center justify-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">
                    <Lock className="size-3.5 shrink-0" />
                    <span>{t.soonNote}</span>
                  </div>
                ) : (
                  <Button
                    variant="outline"
                    className="w-full border-[var(--color-primary)] text-[var(--color-primary)]"
                    asChild
                  >
                    <Link to={item.settingsHref}>{t.manageConnection}</Link>
                  </Button>
                )}
              </div>
            </article>
          )
        })}
      </div>
    </div>
  )
}

export function StoreConnectPage() {
  const { lang } = usePublicLang()
  const t = getSettingsCopy(lang)
  return <IntegrationsGrid title={t.storeTitle} description={t.storeDesc} integrations={storeIntegrations} />
}

export function AdPlatformsConnectPage() {
  const { lang } = usePublicLang()
  const t = getSettingsCopy(lang)
  return <IntegrationsGrid title={t.adsTitle} description={t.adsDesc} integrations={adPlatformIntegrations} />
}
