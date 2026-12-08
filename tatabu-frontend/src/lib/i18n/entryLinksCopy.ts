import type { PublicLang } from '@/lib/publicLang'

type Dict = Record<string, string>

const ar = {
  allTime: 'طوال الفترة',
  last30Days: 'آخر 30 يوم',
  customPeriod: 'فترة مخصصة',

  // card labels
  cardLinkCount: 'عدد روابط الدخول',
  cardTotalVisits: 'إجمالي الزيارات',
  cardTotalAddToCart: 'إجمالي إضافة إلى السلة',
  cardTotalOrders: 'إجمالي الطلبات',
  cardConversionRate: 'معدل التحويل الإجمالي',
  cardEngagedRate: 'نسبة الزيارات المتفاعلة',
  cardBounceRate: 'معدل الارتداد',
  cardStayed10s: 'جلس أكثر من 10 ثوانٍ',
  cardScroll50: 'نزل 50% من الصفحة',
  cardWhatsapp: 'ضغط زر الواتساب',
  cardCheckout: 'وصل إلى صفحة الدفع',
  cardOrdersSameSession: 'اشترى في نفس الجلسة',

  // column labels
  colVisits: 'الزيارات',
  colEngagedRate: 'نسبة الزيارات المتفاعلة',
  colOrders: 'الطلبات',
  colLastVisit: 'آخر زيارة',
  colConversionRate: 'معدل التحويل',
  colBounceRate: 'معدل الارتداد',
  colStayed10s: 'أكثر من 10 ثوانٍ',
  colScroll50: 'نزول 50%',
  colAddToCart: 'إضافة للسلة',
  colWhatsapp: 'واتساب',
  colCheckout: 'صفحة الدفع',
  colEntryLink: 'رابط الدخول',

  title: 'الزيارات',
  subtitle: 'مقارنة أداء روابط الدخول الأولى للجلسات لمعرفة أعلى الزيارات والتحويلات',
  showLinksThatAchieved: 'إظهار الروابط التي حققت',
  allLinks: 'كل الروابط',
  moreThan5: 'أكثر من 5 زيارات',
  moreThan50: 'أكثر من 50 زيارة',
  moreThan100: 'أكثر من 100 زيارة',
  sortBy: 'ترتيب حسب',
  sortVisits: 'أكثر الزيارات',
  sortOrders: 'أكثر الطلبات',
  sortConversion: 'أعلى معدل تحويل',
  sortEngaged: 'نسبة الزيارات المتفاعلة',
  sortLatest: 'أحدث زيارة',

  customizeCards: 'تخصيص البطاقات',
  pick4Cards: '(اختر 4 بطاقات)',
  tableTitle: 'أداء روابط الدخول',
  customizeColumns: 'تخصيص الأعمدة',
  displayed: 'المعروضة',
  loadFailed: 'تعذّر تحميل البيانات',
  showing: 'عرض',
  outOf: 'من',
  linkWord: 'رابط',
  showAllLinks: 'عرض جميع روابط الدخول',

  addUnit: 'إضافة',
  orderUnit: 'طلب',
  visitUnit: 'زيارة',
} as const satisfies Dict

const en = {
  allTime: 'All time',
  last30Days: 'Last 30 days',
  customPeriod: 'Custom period',

  cardLinkCount: 'Entry links',
  cardTotalVisits: 'Total visits',
  cardTotalAddToCart: 'Total add to cart',
  cardTotalOrders: 'Total orders',
  cardConversionRate: 'Overall conversion rate',
  cardEngagedRate: 'Engaged visits rate',
  cardBounceRate: 'Bounce rate',
  cardStayed10s: 'Stayed over 10 seconds',
  cardScroll50: 'Scrolled 50% of the page',
  cardWhatsapp: 'Clicked WhatsApp button',
  cardCheckout: 'Reached checkout',
  cardOrdersSameSession: 'Purchased in the same session',

  colVisits: 'Visits',
  colEngagedRate: 'Engaged visits rate',
  colOrders: 'Orders',
  colLastVisit: 'Last visit',
  colConversionRate: 'Conversion rate',
  colBounceRate: 'Bounce rate',
  colStayed10s: 'Over 10 seconds',
  colScroll50: '50% scroll',
  colAddToCart: 'Add to cart',
  colWhatsapp: 'WhatsApp',
  colCheckout: 'Checkout',
  colEntryLink: 'Entry link',

  title: 'Visits',
  subtitle: 'Compare first-entry links of sessions to find top visits and conversions',
  showLinksThatAchieved: 'Show links with',
  allLinks: 'All links',
  moreThan5: 'More than 5 visits',
  moreThan50: 'More than 50 visits',
  moreThan100: 'More than 100 visits',
  sortBy: 'Sort by',
  sortVisits: 'Most visits',
  sortOrders: 'Most orders',
  sortConversion: 'Highest conversion rate',
  sortEngaged: 'Engaged visits rate',
  sortLatest: 'Latest visit',

  customizeCards: 'Customize cards',
  pick4Cards: '(choose 4 cards)',
  tableTitle: 'Entry link performance',
  customizeColumns: 'Customize columns',
  displayed: 'Shown',
  loadFailed: 'Could not load data',
  showing: 'Showing',
  outOf: 'of',
  linkWord: 'links',
  showAllLinks: 'Show all entry links',

  addUnit: 'adds',
  orderUnit: 'orders',
  visitUnit: 'visits',
} as const satisfies Dict

export type EntryLinksCopy = { [K in keyof typeof en]: string }

export function getEntryLinksCopy(lang: PublicLang): EntryLinksCopy {
  return lang === 'en' ? en : ar
}
