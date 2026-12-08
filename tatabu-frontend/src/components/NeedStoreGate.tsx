import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Store as StoreIcon } from 'lucide-react'
import { api } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { getCommonCopy } from '@/lib/i18n/appCopy'
import { usePublicLang } from '@/lib/publicLang'

export function ConnectStoreEmptyState({ platform = 'salla' }: { platform?: 'salla' | 'zid' | 'any' }) {
  const { lang } = usePublicLang()
  const t = getCommonCopy(lang)
  const isZid = platform === 'zid'
  const title = isZid ? t.connectZidTitle : platform === 'salla' ? t.connectSallaTitle : t.connectAnyTitle
  const body = isZid ? t.connectZidBody : platform === 'salla' ? t.connectSallaBody : t.connectAnyBody
  const href = isZid ? '/settings/zid' : platform === 'salla' ? '/settings/salla' : '/settings/store'

  return (
    <Card>
      <CardContent className="space-y-4 pt-6">
        <div className="flex items-start gap-3">
          <StoreIcon className="mt-0.5 size-5 shrink-0 text-[var(--color-primary)]" />
          <div className="space-y-2">
            <p className="font-semibold">{title}</p>
            <p className="text-sm leading-7 text-[var(--color-muted-foreground)]">{body}</p>
          </div>
        </div>
        <Button asChild>
          <Link to={href}>{t.connectStoreCta}</Link>
        </Button>
      </CardContent>
    </Card>
  )
}

export function NeedStoreGate({ children, platform = 'any' }: { children: ReactNode; platform?: 'salla' | 'zid' | 'any' }) {
  const { lang } = usePublicLang()
  const t = getCommonCopy(lang)
  const meQuery = useQuery({
    queryKey: ['me'],
    queryFn: () => api.me(),
  })

  const stores = (meQuery.data?.user.stores ?? []).filter((store) => {
    if (platform === 'zid') return store.platform === 'zid'
    if (platform === 'salla') return store.platform !== 'zid'
    return true
  })

  if (meQuery.isLoading) {
    return <p className="text-sm text-[var(--color-muted-foreground)]">{t.loading}</p>
  }

  if (stores.length === 0) {
    return <ConnectStoreEmptyState platform={platform} />
  }

  return <>{children}</>
}
