export const INTEGRATION_IDS = [
  'zid',
  'salla',
  'woocommerce',
  'ads',
  'meta',
  'tiktok',
  'snap',
] as const

export type IntegrationId = (typeof INTEGRATION_IDS)[number]
export type IntegrationKind = 'store' | 'ads'

export type Integration = {
  id: IntegrationId
  title: string
  description: string
  comingSoon: boolean
  settingsHref?: string
  navHref: string
  kind: IntegrationKind
}

export const storeIntegrations: Integration[] = [
  {
    id: 'zid',
    title: 'زد',
    description: 'اربط متجرك في زد لاستيراد الطلبات والمنتجات والبيانات.',
    comingSoon: false,
    settingsHref: '/settings/zid',
    navHref: '/settings/zid',
    kind: 'store',
  },
  {
    id: 'salla',
    title: 'سلة',
    description: 'اربط متجرك في سلة لاستيراد الطلبات والمنتجات والبيانات.',
    comingSoon: false,
    settingsHref: '/settings/salla',
    navHref: '/orders',
    kind: 'store',
  },
  {
    id: 'woocommerce',
    title: 'WooCommerce',
    description: 'اربط متجرك في WooCommerce لاستيراد الطلبات والمنتجات والبيانات.',
    comingSoon: true,
    navHref: '/platforms/woocommerce',
    kind: 'store',
  },
]

export const adPlatformIntegrations: Integration[] = [
  {
    id: 'snap',
    title: 'Snapchat Ads',
    description: 'اربط حساب Snapchat Ads لاستيراد بيانات الحملات وتحليل الأداء.',
    comingSoon: true,
    navHref: '/platforms/snap',
    kind: 'ads',
  },
  {
    id: 'meta',
    title: 'Meta Ads',
    description: 'اربط حساب Meta Ads (فيسبوك وانستقرام) لاستيراد بيانات الحملات وتحليل الأداء.',
    comingSoon: true,
    navHref: '/platforms/meta',
    kind: 'ads',
  },
  {
    id: 'tiktok',
    title: 'TikTok Ads',
    description: 'اربط حساب TikTok Ads لاستيراد بيانات الحملات وتحليل الأداء.',
    comingSoon: false,
    settingsHref: '/settings/tiktok',
    navHref: '/tiktok/campaigns',
    kind: 'ads',
  },
  {
    id: 'ads',
    title: 'Google Ads',
    description: 'اربط حساب Google Ads لاستيراد بيانات الحملات وتحليل الأداء.',
    comingSoon: true,
    navHref: '/platforms/ads',
    kind: 'ads',
  },
]

export const allIntegrations: Integration[] = [...storeIntegrations, ...adPlatformIntegrations]

export function findIntegration(id: string | undefined): Integration | undefined {
  return allIntegrations.find((item) => item.id === id)
}
