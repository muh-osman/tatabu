import type { PublicLang } from '@/lib/publicLang'

type Dict = Record<string, string>

const sallaAr = {
  backToStore: 'العودة لربط المتجر',
  title: 'ربط متجر سلة',
  subtitle: 'ثبّت تطبيق تتبع على كل متجر سلة تريد ربطه، ثم أدخل رمز الربط. يمكنك ربط أكثر من متجر بنفس الحساب.',
  connectedStores: 'المتاجر المربوطة',
  step1Title: 'ثبّت تطبيق تتبع من سلة',
  step1Body:
    'من لوحة متجرك في سلة افتح التطبيقات، ابحث عن «تتبع»، ثم ثبّت التطبيق ووافق على الصلاحيات: قراءة الطلبات، الويب هوكس، وسكربت المتجر. يُضاف سكربت التتبع تلقائياً بعد التثبيت.',
  installApp: 'تثبيت التطبيق على سلة',
  step2Title: 'ارجع إلى هذه الصفحة واربط المتجر',
  step2Body: 'بعد التثبيت يصلك رمز ربط على إيميل التاجر في سلة. أدخل الرمز أدناه لربط المتجر بحسابك في تتبع.',
  claimTitleExtra: 'ربط متجر إضافي',
  claimTitle: 'رمز الربط',
  claimHint: 'الصق الرمز المرسل إلى إيميل التاجر في سلة بعد تثبيت التطبيق.',
  claimCode: 'رمز الربط',
  claimSubmit: 'ربط المتجر',
  resendHint: 'لم يصلك الرمز؟ أدخل معرّف المتجر في سلة لإعادة الإرسال.',
  storeIdLabel: 'معرّف متجر سلة',
  sendCode: 'إرسال الرمز',
  claimFailed: 'تعذّر ربط المتجر',
  sendFailed: 'تعذّر إرسال الرمز',
  statusFailed: 'تعذّر تحميل حالة الربط',
} as const satisfies Dict

const sallaEn = {
  backToStore: 'Back to store connection',
  title: 'Connect Salla store',
  subtitle:
    'Install the Tatabu app on each Salla store you want to connect, then enter the connection code. You can connect more than one store to the same account.',
  connectedStores: 'Connected stores',
  step1Title: 'Install the Tatabu app from Salla',
  step1Body:
    'In your Salla store dashboard, open Apps, search for "Tatabu", then install the app and approve the permissions: read orders, webhooks, and store script. The tracking script is added automatically after installation.',
  installApp: 'Install the app on Salla',
  step2Title: 'Come back to this page and connect the store',
  step2Body:
    'After installation, a connection code is sent to the merchant email in Salla. Enter the code below to connect the store to your Tatabu account.',
  claimTitleExtra: 'Connect another store',
  claimTitle: 'Connection code',
  claimHint: 'Paste the code sent to the merchant email in Salla after installing the app.',
  claimCode: 'Connection code',
  claimSubmit: 'Connect store',
  resendHint: "Didn't receive the code? Enter the Salla store ID to resend it.",
  storeIdLabel: 'Salla store ID',
  sendCode: 'Send code',
  claimFailed: 'Could not connect the store',
  sendFailed: 'Could not send the code',
  statusFailed: 'Could not load connection status',
} as const satisfies Dict

const zidAr = {
  backToStore: 'العودة لربط المتجر',
  title: 'ربط متجر زد',
  subtitle:
    'اربط من لوحة تتبع مباشرة، أو ثبّت التطبيق من سوق زد ثم أدخل رمز الربط. يمكنك ربط أكثر من متجر بنفس الحساب.',
  connectedSuccess: 'تم ربط متجر زد بنجاح.',
  connectedStores: 'المتاجر المربوطة',
  step1Title: 'اربط من لوحة تتبع',
  step1Body: 'يفتح زد شاشة الموافقة. بعد القبول يُربط المتجر بهذا الحساب، وتُستورد الطلبات والمنتجات.',
  connectFromDashboard: 'ربط من اللوحة',
  notConfigured: 'تطبيق زد غير مُعد على الخادم بعد.',
  step2Title: 'أو ثبّت التطبيق من سوق زد',
  step2Body: 'بعد التثبيت يصلك رمز ربط على إيميل التاجر في زد. أدخل الرمز أدناه.',
  installApp: 'تثبيت التطبيق على زد',
  claimTitleExtra: 'ربط متجر إضافي برمز',
  claimTitle: 'رمز الربط',
  claimCode: 'رمز الربط',
  claimSubmit: 'ربط المتجر',
  resendHint: 'لم يصلك الرمز؟ أدخل معرّف المتجر في زد لإعادة الإرسال.',
  storeIdLabel: 'معرّف متجر زد',
  sendCode: 'إرسال الرمز',
  connectFailed: 'تعذّر بدء الربط',
  claimFailed: 'تعذّر ربط المتجر',
  sendFailed: 'تعذّر إرسال الرمز',
  statusFailed: 'تعذّر تحميل حالة الربط',
} as const satisfies Dict

const zidEn = {
  backToStore: 'Back to store connection',
  title: 'Connect Zid store',
  subtitle:
    'Connect directly from the Tatabu dashboard, or install the app from the Zid marketplace and enter the connection code. You can connect more than one store to the same account.',
  connectedSuccess: 'Zid store connected successfully.',
  connectedStores: 'Connected stores',
  step1Title: 'Connect from the Tatabu dashboard',
  step1Body:
    'Zid opens the approval screen. After you accept, the store is linked to this account and orders and products are imported.',
  connectFromDashboard: 'Connect from dashboard',
  notConfigured: 'The Zid app is not configured on the server yet.',
  step2Title: 'Or install the app from the Zid marketplace',
  step2Body: 'After installation, a connection code is sent to the merchant email in Zid. Enter the code below.',
  installApp: 'Install the app on Zid',
  claimTitleExtra: 'Connect another store with a code',
  claimTitle: 'Connection code',
  claimCode: 'Connection code',
  claimSubmit: 'Connect store',
  resendHint: "Didn't receive the code? Enter the Zid store ID to resend it.",
  storeIdLabel: 'Zid store ID',
  sendCode: 'Send code',
  connectFailed: 'Could not start the connection',
  claimFailed: 'Could not connect the store',
  sendFailed: 'Could not send the code',
  statusFailed: 'Could not load connection status',
} as const satisfies Dict

const tiktokConnectAr = {
  backToAds: 'العودة لربط المنصات الإعلانية',
  title: 'ربط TikTok Ads',
  subtitle: 'التفويض لحسابك في تتبع، واختيار الحساب الإعلاني يتم لكل متجر. يُستورد الإنفاق والظهور والتحويلات لإعلانات الموقع.',
  bindStoreHint: 'اختر الحساب الإعلاني الذي يخص المتجر الحالي. تغيير حساب متجر لا يغيّر المتاجر الأخرى.',
  unboundStore: 'هذا المتجر غير مربوط بحساب إعلاني بعد.',
  connectedSuccess: 'تم ربط حساب TikTok بنجاح.',
  checkingStatus: 'جاري التحقق من حالة الربط...',
  statusFailed: 'تعذّر تحميل حالة الربط',
  notConfigured: 'لم يُضبط تطبيق TikTok على الخادم بعد. أضف App ID وApp Secret ثم أعد المحاولة.',
  currentlyConnected: 'الحساب مربوط حالياً',
  adAccountFallback: 'حساب إعلاني',
  adAccount: 'الحساب الإعلاني',
  campaignPerformance: 'أداء الحملات',
  disconnect: 'قطع الاتصال',
  disconnectFailed: 'تعذّر قطع الاتصال',
  consent:
    'سيُطلب منك تسجيل الدخول إلى TikTok for Business والموافقة على قراءة الحساب الإعلاني وتقارير الأداء. الربط يخص إعلانات الموقع فقط، وليس TikTok Shop.',
  connectAccount: 'ربط حساب TikTok',
  redirecting: 'جاري التحويل...',
  connectFailed: 'تعذّر بدء الربط',
  trackingTemplates: 'معلمات رابط TikTok',
  smartTemplate: 'Smart+',
  copyTemplate: 'نسخ',
  copiedTemplate: 'تم النسخ',
} as const satisfies Dict

const tiktokConnectEn = {
  backToAds: 'Back to ad platforms',
  title: 'Connect TikTok Ads',
  subtitle: 'Authorization belongs to your Tatabu account. The ad account is chosen per store. It imports spend, impressions, and conversions for website ads.',
  bindStoreHint: 'Choose the ad account for the current store. Changing one store does not change the others.',
  unboundStore: 'This store is not linked to an ad account yet.',
  connectedSuccess: 'TikTok account connected successfully.',
  checkingStatus: 'Checking connection status...',
  statusFailed: 'Could not load connection status',
  notConfigured: 'The TikTok app is not configured on the server yet. Add the App ID and App Secret, then try again.',
  currentlyConnected: 'Account currently connected',
  adAccountFallback: 'Ad account',
  adAccount: 'Ad account',
  campaignPerformance: 'Campaign performance',
  disconnect: 'Disconnect',
  disconnectFailed: 'Could not disconnect',
  consent:
    'You will be asked to sign in to TikTok for Business and approve reading the ad account and performance reports. The connection covers website ads only, not TikTok Shop.',
  connectAccount: 'Connect TikTok account',
  redirecting: 'Redirecting...',
  connectFailed: 'Could not start the connection',
  trackingTemplates: 'TikTok URL parameters',
  smartTemplate: 'Smart+',
  copyTemplate: 'Copy',
  copiedTemplate: 'Copied',
} as const satisfies Dict

export type SallaConnectCopy = Record<keyof typeof sallaEn, string>
export type ZidConnectCopy = Record<keyof typeof zidEn, string>
export type TikTokConnectCopy = Record<keyof typeof tiktokConnectEn, string>

export function getSallaConnectCopy(lang: PublicLang): SallaConnectCopy {
  return lang === 'en' ? sallaEn : sallaAr
}

export function getZidConnectCopy(lang: PublicLang): ZidConnectCopy {
  return lang === 'en' ? zidEn : zidAr
}

export function getTikTokConnectCopy(lang: PublicLang): TikTokConnectCopy {
  return lang === 'en' ? tiktokConnectEn : tiktokConnectAr
}
