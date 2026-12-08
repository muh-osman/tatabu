import { Navigate, useParams } from 'react-router-dom'
import { Card, CardContent } from '@/components/ui/card'
import { findIntegration } from '@/lib/integrations'
import { getCommonCopy, getIntegrationCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

export function ComingSoonPage({ title, description }: { title: string; description: string }) {
  const { lang } = usePublicLang()
  const t = getCommonCopy(lang)

  return (
    <div className="min-w-0 space-y-6">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{title}</h1>
        <p className="mt-2 max-w-2xl text-sm leading-7 text-[var(--color-muted-foreground)]">{description}</p>
      </div>

      <Card>
        <CardContent className="flex flex-col items-start gap-3 pt-6">
          <span className="rounded-md bg-rose-50 px-2.5 py-1 text-sm font-semibold text-rose-700">{t.comingSoonBadge}</span>
          <p className="text-sm text-[var(--color-muted-foreground)]">{t.comingSoonBody}</p>
        </CardContent>
      </Card>
    </div>
  )
}

export function PlatformComingSoonPage() {
  const { id } = useParams()
  const { lang } = usePublicLang()
  const item = findIntegration(id)
  const copy = id ? getIntegrationCopy(lang)[id] : undefined

  if (item && !item.comingSoon && item.settingsHref) {
    return <Navigate to={item.settingsHref} replace />
  }

  if (!item || !item.comingSoon) {
    return <Navigate to="/orders" replace />
  }

  return (
    <ComingSoonPage
      title={copy?.title ?? item.title}
      description={copy?.description ?? item.description}
    />
  )
}
