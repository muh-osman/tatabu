import type { PublicLang } from '@/lib/publicLang'

type Dict = Record<string, string>

const authAr = {
  email: 'البريد الإلكتروني',
  password: 'كلمة المرور',
  loginTitle: 'تسجيل الدخول',
  loginDesc: 'لوحة تحليل رحلة العميل لمتجرك',
  loginSubmit: 'دخول',
  loginLoading: 'جاري الدخول...',
  loginFailed: 'فشل تسجيل الدخول',
  noAccount: 'ليس لديك حساب؟',
  createAccount: 'إنشاء حساب',
  forgotPassword: 'نسيت كلمة المرور؟',
  privacy: 'سياسة الخصوصية',
  faq: 'الأسئلة الشائعة',
  registerTitle: 'إنشاء حساب',
  registerDesc: 'ابدأ ببريد إلكتروني وكلمة مرور، ثم اربط متجرك ومنصاتك الإعلانية',
  registerSubmit: 'إنشاء حساب',
  registerLoading: 'جاري إنشاء الحساب...',
  registerFailed: 'تعذّر إنشاء الحساب',
  haveAccount: 'لديك حساب؟',
  signIn: 'تسجيل الدخول',
  forgotTitle: 'نسيت كلمة المرور',
  forgotDesc: 'أدخل بريدك الإلكتروني وسنرسل لك رابط تعيين كلمة مرور جديدة',
  sendLink: 'إرسال الرابط',
  sending: 'جاري الإرسال...',
  sendFailed: 'تعذّر إرسال الطلب',
  backToLogin: 'العودة لتسجيل الدخول',
  setPasswordTitle: 'تعيين كلمة المرور',
  setPasswordDesc: 'اختر كلمة مرور قوية لحسابك في تتبع',
  validatingLink: 'جاري التحقق من الرابط...',
  incompleteLink: 'الرابط غير مكتمل. اطلب رابطاً جديداً.',
  invalidLink: 'الرابط منتهٍ أو غير صالح.',
  requestNewLink: 'طلب رابط جديد',
  newPassword: 'كلمة المرور الجديدة',
  confirmPassword: 'تأكيد كلمة المرور',
  saveAndLogin: 'حفظ والدخول',
  saving: 'جاري الحفظ...',
  setPasswordFailed: 'تعذّر تعيين كلمة المرور',
} as const satisfies Dict

const authEn = {
  email: 'Email',
  password: 'Password',
  loginTitle: 'Sign in',
  loginDesc: 'Customer journey analytics for your store',
  loginSubmit: 'Sign in',
  loginLoading: 'Signing in...',
  loginFailed: 'Sign in failed',
  noAccount: "Don't have an account?",
  createAccount: 'Create account',
  forgotPassword: 'Forgot password?',
  privacy: 'Privacy Policy',
  faq: 'FAQ',
  registerTitle: 'Create account',
  registerDesc: 'Start with email and password, then connect your store and ad platforms',
  registerSubmit: 'Create account',
  registerLoading: 'Creating account...',
  registerFailed: 'Could not create account',
  haveAccount: 'Already have an account?',
  signIn: 'Sign in',
  forgotTitle: 'Forgot password',
  forgotDesc: 'Enter your email and we will send a link to set a new password',
  sendLink: 'Send link',
  sending: 'Sending...',
  sendFailed: 'Could not send the request',
  backToLogin: 'Back to sign in',
  setPasswordTitle: 'Set password',
  setPasswordDesc: 'Choose a strong password for your Tatabu account',
  validatingLink: 'Validating link...',
  incompleteLink: 'This link is incomplete. Request a new one.',
  invalidLink: 'This link is expired or invalid.',
  requestNewLink: 'Request a new link',
  newPassword: 'New password',
  confirmPassword: 'Confirm password',
  saveAndLogin: 'Save and sign in',
  saving: 'Saving...',
  setPasswordFailed: 'Could not set password',
} as const satisfies Dict

const layoutAr = {
  tagline: 'تحليل رحلة العميل ومصادر الزيارات',
  admin: 'مدير النظام',
  logout: 'خروج',
  store: 'المتجر',
  comingSoon: 'قريبًا',
  manageConnection: 'إدارة الربط',
  salla: 'سلة',
  zid: 'زد',
  trackingSettings: 'إعدادات التتبع',
  customerJourney: 'رحلة شراء العميل',
  linkPerformance: 'أداء الروابط',
  visits: 'الزيارات',
  adCampaigns: 'أداء الحملات الإعلانية',
  offlineSales: 'مبيعات الفروع (Offline)',
  productPerformance: 'أداء المنتجات',
  invalidClicks: 'النقرات الوهمية',
  campaignPerformance: 'أداء الحملات',
  connectStore: 'ربط المتجر',
  connectAds: 'ربط المنصات الإعلانية',
  adminPanel: 'لوحة الإدارة',
  adminSubscribers: 'إدارة المشتركين',
  adminPlans: 'إدارة الباقات',
  adminPayments: 'الاشتراكات والمدفوعات',
  adminAudit: 'سجل الإدارة',
  adminVisits: 'مراجعة الزيارات',
  adminRules: 'إدارة قواعد الزيارات',
} as const satisfies Dict

const layoutEn = {
  tagline: 'Customer journey and traffic source analytics',
  admin: 'System admin',
  logout: 'Log out',
  store: 'Store',
  comingSoon: 'Soon',
  manageConnection: 'Manage connection',
  salla: 'Salla',
  zid: 'Zid',
  trackingSettings: 'Tracking settings',
  customerJourney: 'Customer journey',
  linkPerformance: 'Link performance',
  visits: 'Visits',
  adCampaigns: 'Ad campaign performance',
  offlineSales: 'Branch sales (Offline)',
  productPerformance: 'Product performance',
  invalidClicks: 'Invalid clicks',
  campaignPerformance: 'Campaign performance',
  connectStore: 'Connect store',
  connectAds: 'Connect ad platforms',
  adminPanel: 'Admin',
  adminSubscribers: 'Subscribers',
  adminPlans: 'Plans',
  adminPayments: 'Subscriptions and payments',
  adminAudit: 'Admin log',
  adminVisits: 'Visit review',
  adminRules: 'Visit rules',
} as const satisfies Dict

const commonAr = {
  loading: 'جاري التحميل...',
  errorGeneric: 'حدث خطأ',
  requestFailed: 'حدث خطأ في الطلب',
  connectStoreCta: 'ربط متجر',
  connectSallaTitle: 'اربط متجر سلة أولاً',
  connectSallaBody: 'اربط متجر سلة من الإعدادات حتى تظهر طلباته وزياراته في قائمة سلة.',
  connectZidTitle: 'اربط متجر زد أولاً',
  connectZidBody: 'اربط متجر زد من الإعدادات حتى تظهر طلباته وزياراته في قائمة زد.',
  connectAnyTitle: 'اربط متجرك أولاً',
  connectAnyBody: 'اربط متجر سلة أو زد من الإعدادات حتى تظهر الطلبات والزيارات.',
  comingSoonBadge: 'قريبًا',
  comingSoonBody: 'هذه الخدمة قيد التطوير وستكون متاحة قريباً.',
  back: 'رجوع',
  save: 'حفظ',
  cancel: 'إلغاء',
  search: 'بحث',
  empty: 'لا توجد بيانات',
  previous: 'السابق',
  next: 'التالي',
  page: 'صفحة',
  of: 'من',
  all: 'الكل',
  from: 'من',
  to: 'إلى',
  apply: 'تطبيق',
  period: 'الفترة',
  today: 'اليوم',
  yesterday: 'أمس',
  last7: 'آخر 7 أيام',
  last14: 'آخر 14 يوماً',
  last30: 'آخر 30 يوماً',
  thisMonth: 'هذا الشهر',
  lastMonth: 'الشهر الماضي',
  custom: 'مخصص',
  visit: 'زيارة',
  visits: 'زيارات',
  purchase: 'شراء',
  purchases: 'مشتريات',
  visitor: 'زائر',
  order: 'طلب',
  orders: 'طلبات',
  addToCart: 'إضافة',
  second: 'ثانية',
} as const satisfies Dict

const commonEn = {
  loading: 'Loading...',
  errorGeneric: 'Something went wrong',
  requestFailed: 'Request failed',
  connectStoreCta: 'Connect store',
  connectSallaTitle: 'Connect a Salla store first',
  connectSallaBody: 'Connect your Salla store in settings so its orders and visits appear under Salla.',
  connectZidTitle: 'Connect a Zid store first',
  connectZidBody: 'Connect your Zid store in settings so its orders and visits appear under Zid.',
  connectAnyTitle: 'Connect your store first',
  connectAnyBody: 'Connect a Salla or Zid store in settings so orders and visits can appear.',
  comingSoonBadge: 'Coming soon',
  comingSoonBody: 'This feature is under development and will be available soon.',
  back: 'Back',
  save: 'Save',
  cancel: 'Cancel',
  search: 'Search',
  empty: 'No data',
  previous: 'Previous',
  next: 'Next',
  page: 'Page',
  of: 'of',
  all: 'All',
  from: 'From',
  to: 'To',
  apply: 'Apply',
  period: 'Period',
  today: 'Today',
  yesterday: 'Yesterday',
  last7: 'Last 7 days',
  last14: 'Last 14 days',
  last30: 'Last 30 days',
  thisMonth: 'This month',
  lastMonth: 'Last month',
  custom: 'Custom',
  visit: 'visit',
  visits: 'visits',
  purchase: 'purchase',
  purchases: 'purchases',
  visitor: 'visitor',
  order: 'order',
  orders: 'orders',
  addToCart: 'add',
  second: 'sec',
} as const satisfies Dict

const settingsAr = {
  storeTitle: 'ربط المتجر',
  storeDesc: 'اختر منصة متجرك واربطها لاستيراد الطلبات والزيارات.',
  adsTitle: 'ربط المنصات الإعلانية',
  adsDesc: 'اربط حساباتك الإعلانية لاستيراد بيانات الحملات وتحليل الأداء.',
  soonNote: 'سيتم توفير الربط قريباً.',
  manageConnection: 'إدارة الربط',
  comingSoonAdCampaignsTitle: 'أداء الحملات الإعلانية',
  comingSoonAdCampaignsDesc:
    'أرقام حملاتك من كل المنصات في مكان واحد، لتعرف وين يروح كل ريال من ميزانيتك الإعلانية.',
  comingSoonOfflineTitle: 'مبيعات الفروع (Offline)',
  comingSoonOfflineDesc:
    'اربط مبيعات الفروع برحلة العميل، وشوف الإعلانات والروابط التي زارها قبل الشراء من الفرع.',
  comingSoonProductsTitle: 'أداء المنتجات',
  comingSoonProductsDesc:
    'اعرف مشاهدات كل منتج وتفاعلاته وإضافاته للسلة ومشترياته، ومصادر الزيارات التي جلبت عملاءه.',
  comingSoonClicksTitle: 'النقرات الوهمية',
  comingSoonClicksDesc: 'رصد النقرات والبوتات التي تستنزف ميزانية الإعلانات قبل أن تخسرك أكثر.',
} as const satisfies Dict

const settingsEn = {
  storeTitle: 'Connect store',
  storeDesc: 'Choose your store platform and connect it to import orders and visits.',
  adsTitle: 'Connect ad platforms',
  adsDesc: 'Connect your ad accounts to import campaign data and analyze performance.',
  soonNote: 'Connection will be available soon.',
  manageConnection: 'Manage connection',
  comingSoonAdCampaignsTitle: 'Ad campaign performance',
  comingSoonAdCampaignsDesc:
    'See campaign numbers from every platform in one place, so you know where every riyal of your ad budget goes.',
  comingSoonOfflineTitle: 'Branch sales (Offline)',
  comingSoonOfflineDesc:
    'Connect offline branch sales to the customer journey and see the ads and links they used before buying in-store.',
  comingSoonProductsTitle: 'Product performance',
  comingSoonProductsDesc:
    'See product views, engagement, add-to-carts, purchases, and the traffic sources that brought those customers.',
  comingSoonClicksTitle: 'Invalid clicks',
  comingSoonClicksDesc: 'Detect clicks and bots that drain your ad budget before they cost you more.',
} as const satisfies Dict

export type AuthCopy = { [K in keyof typeof authEn]: string }
export type LayoutCopy = { [K in keyof typeof layoutEn]: string }
export type CommonCopy = { [K in keyof typeof commonEn]: string }
export type SettingsCopy = { [K in keyof typeof settingsEn]: string }

export function getAuthCopy(lang: PublicLang): AuthCopy {
  return lang === 'en' ? authEn : authAr
}

export function getLayoutCopy(lang: PublicLang): LayoutCopy {
  return lang === 'en' ? layoutEn : layoutAr
}

export function getCommonCopy(lang: PublicLang): CommonCopy {
  return lang === 'en' ? commonEn : commonAr
}

export function getSettingsCopy(lang: PublicLang): SettingsCopy {
  return lang === 'en' ? settingsEn : settingsAr
}

export function getIntegrationCopy(
  lang: PublicLang,
): Record<string, { title: string; description: string }> {
  if (lang === 'en') {
    return {
      zid: { title: 'Zid', description: 'Connect your Zid store to import orders, products, and data.' },
      salla: { title: 'Salla', description: 'Connect your Salla store to import orders, products, and data.' },
      woocommerce: {
        title: 'WooCommerce',
        description: 'Connect your WooCommerce store to import orders, products, and data.',
      },
      snap: {
        title: 'Snapchat Ads',
        description: 'Connect Snapchat Ads to import campaign data and analyze performance.',
      },
      meta: {
        title: 'Meta Ads',
        description: 'Connect Meta Ads (Facebook and Instagram) to import campaign data and analyze performance.',
      },
      tiktok: {
        title: 'TikTok Ads',
        description: 'Connect TikTok Ads to import campaign data and analyze performance.',
      },
      ads: {
        title: 'Google Ads',
        description: 'Connect Google Ads to import campaign data and analyze performance.',
      },
    }
  }
  return {
    zid: { title: 'زد', description: 'اربط متجرك في زد لاستيراد الطلبات والمنتجات والبيانات.' },
    salla: { title: 'سلة', description: 'اربط متجرك في سلة لاستيراد الطلبات والمنتجات والبيانات.' },
    woocommerce: {
      title: 'WooCommerce',
      description: 'اربط متجرك في WooCommerce لاستيراد الطلبات والمنتجات والبيانات.',
    },
    snap: {
      title: 'Snapchat Ads',
      description: 'اربط حساب Snapchat Ads لاستيراد بيانات الحملات وتحليل الأداء.',
    },
    meta: {
      title: 'Meta Ads',
      description: 'اربط حساب Meta Ads (فيسبوك وانستقرام) لاستيراد بيانات الحملات وتحليل الأداء.',
    },
    tiktok: {
      title: 'TikTok Ads',
      description: 'اربط حساب TikTok Ads لاستيراد بيانات الحملات وتحليل الأداء.',
    },
    ads: {
      title: 'Google Ads',
      description: 'اربط حساب Google Ads لاستيراد بيانات الحملات وتحليل الأداء.',
    },
  }
}
