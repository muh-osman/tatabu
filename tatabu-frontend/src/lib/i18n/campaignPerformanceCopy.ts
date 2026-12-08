import type { PublicLang } from '@/lib/publicLang'

type Dict = Record<string, string>

const ar = {
  allTime: 'طوال الفترة',
  last30Days: 'آخر 30 يوم',
  customPeriod: 'فترة مخصصة',
  sortVisits: 'أكثر الزيارات',
  sortLastVisit: 'أحدث الزيارات',
  sortOrders: 'أكثر الطلبات',
  sortConversion: 'أعلى معدل تحويل',

  title: 'أداء الروابط',
  subtitle: 'تحليل أداء الزيارات وصفحات الهبوط',
  viewReport: 'عرض التقرير',
  reportTitle: 'تقرير أداء الرابط',
  periodPrefix: 'الفترة:',
  landingUrl: 'رابط صفحة الهبوط',
  copyUrl: 'نسخ الرابط',
  changeLink: 'تغيير الرابط',
  loadingReport: 'جاري تحميل التقرير...',
  reportLoadFailed: 'تعذّر تحميل التقرير',
  reportEmpty: 'لا توجد جلسات بدأت من هذا الرابط في الفترة المحددة.',

  searchPlaceholder: 'ابحث عن رابط صفحة الهبوط أو اختر من الروابط السابقة',
  previousLinks: 'الروابط المستخدمة سابقاً',
  sortBy: 'ترتيب حسب:',
  linksLoadFailed: 'تعذّر تحميل الروابط',
  noLinks: 'لا توجد روابط دخول في هذه الفترة.',
  visitsUnit: 'زيارة',
  purchasesUnit: 'شراء',
  conversionRateSuffix: 'معدل التحويل',
  badgeBestSeller: 'الأفضل مبيعاً',
  badgeTopConversion: 'أعلى تحويل',
  showMore: 'عرض المزيد',

  stageVisits: 'الزيارات',
  stageStayed10s: 'جلس أكثر من 10 ثوانٍ',
  stageScroll50: 'نزل 50% من الصفحة',
  stageWhatsapp: 'ضغط زر الواتساب',
  stageAddToCart: 'أضاف إلى السلة',
  stageCheckout: 'وصل إلى صفحة الدفع',
  stageOrdersSameSession: 'اشترى في نفس الجلسة',
  stageOrders30Days: 'اشترى خلال 30 يوم',

  engagedRate: 'نسبة الزيارات المتفاعلة',
  engagedHint: 'جلس أكثر من 10 ثوانٍ ونزل 50% من الصفحة ÷ إجمالي الزيارات',
  visitsHint: 'جلسات بدأت من هذا الرابط',
  bounceRate: 'معدل الارتداد',
  bounceHint: 'مدة الجلسة أقل من 10 ثوانٍ',
  visitUnit: 'زيارة',
  visitorUnit: 'زائر',
  orderUnit: 'طلب',
  funnel: 'قمع التحويل',
} as const satisfies Dict

const en = {
  allTime: 'All time',
  last30Days: 'Last 30 days',
  customPeriod: 'Custom period',
  sortVisits: 'Most visits',
  sortLastVisit: 'Latest visits',
  sortOrders: 'Most orders',
  sortConversion: 'Highest conversion rate',

  title: 'Link performance',
  subtitle: 'Analyze visit and landing page performance',
  viewReport: 'View report',
  reportTitle: 'Link performance report',
  periodPrefix: 'Period:',
  landingUrl: 'Landing page URL',
  copyUrl: 'Copy URL',
  changeLink: 'Change link',
  loadingReport: 'Loading report...',
  reportLoadFailed: 'Could not load the report',
  reportEmpty: 'No sessions started from this link in the selected period.',

  searchPlaceholder: 'Search for a landing page URL or pick from previous links',
  previousLinks: 'Previously used links',
  sortBy: 'Sort by:',
  linksLoadFailed: 'Could not load links',
  noLinks: 'No entry links in this period.',
  visitsUnit: 'visits',
  purchasesUnit: 'purchases',
  conversionRateSuffix: 'conversion rate',
  badgeBestSeller: 'Best seller',
  badgeTopConversion: 'Top conversion',
  showMore: 'Show more',

  stageVisits: 'Visits',
  stageStayed10s: 'Stayed over 10 seconds',
  stageScroll50: 'Scrolled 50% of the page',
  stageWhatsapp: 'Clicked WhatsApp button',
  stageAddToCart: 'Added to cart',
  stageCheckout: 'Reached checkout',
  stageOrdersSameSession: 'Purchased in the same session',
  stageOrders30Days: 'Purchased within 30 days',

  engagedRate: 'Engaged visits rate',
  engagedHint: 'Stayed over 10 seconds and scrolled 50% of the page ÷ total visits',
  visitsHint: 'Sessions that started from this link',
  bounceRate: 'Bounce rate',
  bounceHint: 'Session duration under 10 seconds',
  visitUnit: 'visits',
  visitorUnit: 'visitors',
  orderUnit: 'orders',
  funnel: 'Conversion funnel',
} as const satisfies Dict

export type CampaignPerformanceCopy = { [K in keyof typeof en]: string }

export function getCampaignPerformanceCopy(lang: PublicLang): CampaignPerformanceCopy {
  return lang === 'en' ? en : ar
}
