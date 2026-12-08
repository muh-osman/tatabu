import type { IntegrationId } from '@/lib/integrations'

type LogoProps = {
  src: string
  alt: string
  className?: string
}

const logoAssets: Record<IntegrationId, { src: string; alt: string }> = {
  ads: { src: '/integrations/google-ads.svg', alt: 'Google Ads' },
  meta: { src: '/integrations/meta.svg', alt: 'Meta Ads' },
  tiktok: { src: '/integrations/tiktok.svg', alt: 'TikTok Ads' },
  salla: { src: '/integrations/salla.svg', alt: 'سلة' },
  zid: { src: '/integrations/zid.png', alt: 'زد' },
  woocommerce: { src: '/integrations/woocommerce.png', alt: 'WooCommerce' },
  snap: { src: '/integrations/snapchat.svg', alt: 'Snapchat Ads' },
}

function BrandMark({ src, alt, className = 'h-12 w-14 object-contain' }: LogoProps) {
  return <img src={src} alt={alt} className={className} />
}

export function IntegrationLogo({
  id,
  className = 'size-5 shrink-0 object-contain',
}: {
  id: IntegrationId
  className?: string
}) {
  const logo = logoAssets[id]
  return <BrandMark src={logo.src} alt={logo.alt} className={className} />
}

export function SallaLogo({ className }: { className?: string }) {
  return <IntegrationLogo id="salla" className={className ?? 'h-12 w-14 object-contain'} />
}

export function TikTokLogo({ className }: { className?: string }) {
  return <IntegrationLogo id="tiktok" className={className ?? 'h-12 w-14 object-contain'} />
}

export const integrationLogos = {
  ads: <IntegrationLogo id="ads" className="h-12 w-14 object-contain" />,
  meta: <IntegrationLogo id="meta" className="h-12 w-14 object-contain" />,
  tiktok: <IntegrationLogo id="tiktok" className="h-12 w-14 object-contain" />,
  salla: <SallaLogo className="h-12 w-14 object-contain" />,
  zid: <IntegrationLogo id="zid" className="h-12 w-14 object-contain" />,
  woocommerce: <IntegrationLogo id="woocommerce" className="h-12 w-14 object-contain" />,
  snap: <IntegrationLogo id="snap" className="h-12 w-14 object-contain" />,
}
