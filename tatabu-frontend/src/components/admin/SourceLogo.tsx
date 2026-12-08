import { PlatformLogo } from '@/components/journey/PlatformLogo'
import type { TrafficPlatform } from '@/lib/trafficSource'
import { cn } from '@/lib/utils'

const PLATFORM_BY_NAME: Record<string, Exclude<TrafficPlatform, 'unknown'>> = {
  google: 'google',
  tiktok: 'tiktok',
  snapchat: 'snapchat',
  facebook: 'facebook',
  meta: 'meta',
  instagram: 'instagram',
  whatsapp: 'whatsapp',
  youtube: 'youtube',
  x: 'x',
  twitter: 'x',
}

export function SourceLogo({
  name,
  logo,
  className,
}: {
  name: string
  logo?: string | null
  className?: string
}) {
  if (logo) {
    return <img src={logo} alt="" className={cn('size-5 shrink-0 rounded object-contain', className)} />
  }

  const platform = PLATFORM_BY_NAME[name.trim().toLowerCase()]
  if (platform) return <PlatformLogo platform={platform} />

  return (
    <span
      className={cn(
        'inline-flex size-5 shrink-0 items-center justify-center rounded bg-[var(--color-muted)] text-[10px] font-bold text-[var(--color-muted-foreground)]',
        className,
      )}
    >
      {name.trim().slice(0, 1).toUpperCase() || '•'}
    </span>
  )
}
