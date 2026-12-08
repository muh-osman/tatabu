import type { PublicLang } from '@/lib/publicLang'

export const SALLA_APP_URL = 'https://apps.salla.sa/en/preview/1232854708'
export const CONTACT_EMAIL = 'admin@tatabu.io'
export const CONTACT_MAILTO = `mailto:${CONTACT_EMAIL}`
export const CONTACT_PATH = '/contact'
export const FOOTER_ATTRIBUTION =
  'Tatabu is a technology product developed and operated by Rumuz Aldar Establishment, Saudi Arabia.'

type HomeCopy = {
  navHome: string
  navFeatures: string
  navPricing: string
  navContact: string
  signIn: string
  dashboard: string
  tryNow: string
  startWith: string
  contactUs: string
  about: string
  privacy: string
  faq: string
  heroTitleBefore: string
  heroTitleHighlight: string
  heroTitleAfter: string
  heroBody: string
  heroEmphasis: string
  heroPills: readonly { label: string; icon: string }[]
  campaignsBadge: string
  campaignsTitleBefore: string
  campaignsTitleHighlight: string
  campaignsTitleAfter: string
  campaignsBody: string
  campaignsImageAlt: string
  campaignsPills: readonly { label: string; hint: string; icon: string }[]
  journeyBadge: string
  journeyTitle: string
  journeyHighlight: string
  journeyBody: string
  journeyImageAlt: string
  branchesBadge: string
  branchesTitle: string
  branchesBody: string
  branchesImageAlt: string
  branchesNote: string
  linksBadge: string
  linksTitleBefore: string
  linksTitleHighlight: string
  linksTitleAfter: string
  linksBody: string
  linksImageAlt: string
  linksPills: readonly { label: string; hint: string; icon: string }[]
  productsTitleBefore: string
  productsTitleHighlight: string
  productsTitleAfter: string
  productsBody: string
  productsImageAlt: string
  productsFunnel: readonly { label: string; icon: string }[]
  clicksTitle: string
  clicksHighlight: string
  clicksBody: string
  clicksImageAlt: string
  compareTitleBefore: string
  compareTitleHighlight: string
  compareSubtitle: string
  compareQuote: string
  compareBody: string
  compareCallout: string
  compareClose: string
  compareCloseBrand: string
  compareTableHead: readonly [string, string, string]
  compareRows: readonly { service: string; tool: string; price: string; icon: string }[]
  comparePriceSuffix: string
  compareNote: string
  pricingBadge: string
  pricingTitle: string
  pricingSubtitle: string
  visitsLabel: string
  currency: string
  pricingNote: string
  quoteText: string
  quoteName: string
  quoteRole: string
  quoteOrg: string
  finalTitleBefore: string
  finalTitleHighlight: string
  finalTitleAfter: string
  finalBody: string
}

const homeCopyAr: HomeCopy = {
  navHome: 'الرئيسية',
  navFeatures: 'المميزات',
  navPricing: 'الباقات',
  navContact: 'تواصل معنا',
  signIn: 'تسجيل الدخول',
  dashboard: 'لوحة التحكم',
  tryNow: 'جرب تتبع الآن',
  startWith: 'ابدأ مع تتبع',
  contactUs: 'تواصل معنا',
  about: 'من نحن',
  privacy: 'سياسة الخصوصية',
  faq: 'الأسئلة الشائعة',
  heroTitleBefore: 'اعرف وين يروح',
  heroTitleHighlight: 'كل ريال',
  heroTitleAfter: 'من ميزانيتك التسويقية.',
  heroBody:
    'مع تتبع، اعرف من وين يجون عملاؤك، وكيف كانت رحلتهم من أول زيارة حتى الشراء. واكتشف الحملات اللي تبيع فعلاً، والنقرات الوهمية اللي تستنزف ميزانيتك.',
  heroEmphasis: 'قرر بأرقام فعلية، مو تخمينات',
  heroPills: [
    { label: 'رحلة شراء العميل', icon: 'route' },
    { label: 'مبيعات الفروع', icon: 'store' },
    { label: 'أداء الحملات الإعلانية', icon: 'megaphone' },
    { label: 'مصادر الزيارات', icon: 'users' },
    { label: 'أداء المنتجات', icon: 'bag' },
    { label: 'حماية النقرات', icon: 'shield' },
  ],
  campaignsBadge: 'أداء الحملات الإعلانية',
  campaignsTitleBefore: 'تخيّل تكتشف إن',
  campaignsTitleHighlight: 'الأرقام اللي قاعد تبني عليها',
  campaignsTitleAfter: 'قراراتك الإعلانية مو دقيقة!',
  campaignsBody:
    'راح تكتشف إن فيه فرق بين أرقام المنصات الإعلانية والأرقام الفعلية في متجرك، ومع تتبع بتشوف الصورة الحقيقية لأداء حملاتك.',
  campaignsImageAlt: 'لوحة أداء الحملات الإعلانية',
  campaignsPills: [
    { label: 'كل المنصات', hint: 'في لوحة واحدة', icon: 'pie' },
    { label: 'أداء حقيقي', hint: 'مو أرقام تقديرية', icon: 'target' },
    { label: 'تقارير واضحة', hint: 'تساعدك تتخذ القرار', icon: 'trend' },
    { label: 'تتبع موثوق', hint: 'تقدر تعتمد عليه', icon: 'shield' },
  ],
  journeyBadge: 'رحلة شراء العميل',
  journeyTitle: 'تتوقع عميلك دخل متجرك وشاف المنتج واشترى على طول؟',
  journeyHighlight: 'ممكن تنصدم من رحلته قبل الشراء!',
  journeyBody:
    'مع تتبع راح تشوف كم مرة زار متجرك، ومن وين جت كل زيارة. وش صار فيها من أول زيارة لين اشترى، حتى لو استمرت رحلته لأيام أو أسابيع.',
  journeyImageAlt: 'لوحة رحلة شراء العميل',
  branchesBadge: 'ربط مبيعات الفروع',
  branchesTitle: 'تصدق فيه عملاء شافوا إعلاناتك واشتروا من فروعك... وأنت ما تدري عنهم؟',
  branchesBody:
    'ممكن تكتشف إن فيه إعلانات وروابط تجيب لك مبيعات في الفروع، وهي أصلاً ما تسجل مبيعات في متجرك الإلكتروني!\nمع تتبع تقدر تربط مبيعات الفروع برحلة العميل، وتشوف بسهولة وش الإعلانات والروابط اللي دخل عليها قبل ما يشتري من الفرع.',
  branchesImageAlt: 'لوحة ربط مبيعات الفروع',
  branchesNote: 'الميزة متاحة لأنشطة محددة، ويتم تفعيلها بعد مراجعة وموافقة فريق تتبع.',
  linksBadge: 'أداء الروابط',
  linksTitleBefore: 'رابط متجرك اللي توزعه بكل مكان...',
  linksTitleHighlight: 'تدري فعلاً',
  linksTitleAfter: 'وش جاب لك؟',
  linksBody:
    'سواء حطيته على كرت QR، أرسلته العملاء أو نشرته بأي مكان، تتبع يوريك كم زيارة جتك من الرابط وكم واحد منهم اشترى فعلاً.',
  linksImageAlt: 'لوحة أداء الروابط',
  linksPills: [
    { label: 'كل الروابط', hint: 'في مكان واحد', icon: 'link' },
    { label: 'زيارات دقيقة', hint: 'من كل رابط', icon: 'eye' },
    { label: 'مبيعات حقيقية', hint: 'مو تقديرات', icon: 'cart' },
    { label: 'تقارير واضحة', hint: 'تساعدك تتخذ قرار', icon: 'bars' },
  ],
  productsTitleBefore: 'مع تتبع',
  productsTitleHighlight: 'راح تشوف منتجات',
  productsTitleAfter: 'متجرك على حقيقتها!',
  productsBody:
    'مو بس كم شخص شاف المنتج، راح تعرف كم واحد تفاعل، أضاف للسلة واشترى. والأهم، راح تشوف مصادر الزيارات اللي جابت العملاء لهذا المنتج بالتحديد.',
  productsImageAlt: 'لوحة أداء المنتجات',
  productsFunnel: [
    { label: 'مشاهدات', icon: 'eye' },
    { label: 'تفاعلات', icon: 'click' },
    { label: 'إضافات للسلة', icon: 'cart' },
    { label: 'مشتريات', icon: 'bag' },
  ],
  clicksTitle: 'تحب إعلانات قوقل... بس تخاف من اللي ينقر على إعلانك ويخسرك؟',
  clicksHighlight: 'تتبع فهم لعبة النقرات الوهمية واختصرها:',
  clicksBody:
    'يرصد النقرات اللي تخسرك ويحظرها قبل ما تستنزف ميزانيتك أكثر، وحتى البوتات المتقدمة اللي تحاول تظهر كأنها زوار حقيقيين، عندنا نظام يرصدها ويكشفها.',
  clicksImageAlt: 'لوحة حماية الإعلانات من النقرات الوهمية',
  compareTitleBefore: 'شغلنا نفهم',
  compareTitleHighlight: 'سلوك العملاء...',
  compareSubtitle: 'يعني غالباً ندري وش قاعد تفكر فيه الحين',
  compareQuote: '«طيب كل هذا حلو... بس كم بيكلفني؟ وهل يستاهل؟»',
  compareBody: 'بدل ما نجاوبك بكلام تسويقي، خلنا نقارن لك كم تكلف بعض الخدمات لو أخذتها كل وحدة لحاله.',
  compareCallout: 'أكثر من 1,400 ريال شهرياً بأقل الباقات... وهذي مجرد 3 خدمات!',
  compareClose:
    'بدل ما تتشتت بين أكثر من أداة عالمية... تتبع جمع لك هالخدمات وأكثر، في منصة عربية وحدة تفهمك وتفهم تجارتك.',
  compareCloseBrand: 'تتبع',
  compareTableHead: ['الخدمة', 'أداة عالمية', 'تبدأ من'],
  compareRows: [
    { service: 'حماية من النقرات الوهمية والبوتات', tool: 'ClickCease', price: '371', icon: 'shield' },
    { service: 'رحلة العميل والإسناد وتحليل الحملات', tool: 'Triple Whale', price: '671', icon: 'trend' },
    { service: 'تحويلات بلا اتصال (مبيعات الفروع)', tool: 'AnyTrack', price: '375', icon: 'store' },
  ],
  comparePriceSuffix: 'ريال/شهر',
  compareNote:
    'ملاحظة: خدمة مبيعات الفروع «تحويلات بلا اتصال» متاحة لأنشطة وحالات استخدام محددة، ويتم تفعيلها بعد مراجعة وموافقة فريق تتبع.',
  pricingBadge: 'باقات تناسب كل متجر',
  pricingTitle: 'اختر الباقة المناسبة لحجم متجرك',
  pricingSubtitle: 'كل باقة مبنية على حجم متجرك واحتياجك.',
  visitsLabel: 'الزيارات',
  currency: 'ريال',
  pricingNote:
    'ملاحظة: خدمة «مبيعات الفروع - تحويلات بلا اتصال» متاحة لأنشطة وحالات استخدام محددة، ويتم تفعيلها بعد مراجعة وموافقة فريق تتبع.',
  quoteText:
    'بدأت فكرة تتبع من ألم واجهته. هدفي من تتبع نشر ثقافة التحليل وفهم سلوك العملاء؛ لذلك حرصنا على توفير باقات بأسعار خاصة للمتاجر الصغيرة والناشئة.',
  quoteName: 'عمر المالكي',
  quoteRole: 'متخصص في علم النفس وسلوك المستهلك',
  quoteOrg: 'مؤسس تتبع',
  finalTitleBefore: 'جاهز تعرف وش قاعد يصير',
  finalTitleHighlight: 'فعلاً',
  finalTitleAfter: 'في متجرك؟',
  finalBody: 'ابدأ مع تتبع وخلك أقرب لأرقامك، عملائك، وقراراتك التسويقية.',
}

const homeCopyEn: HomeCopy = {
  navHome: 'Home',
  navFeatures: 'Features',
  navPricing: 'Pricing',
  navContact: 'Contact',
  signIn: 'Sign in',
  dashboard: 'Dashboard',
  tryNow: 'Try Tatabu now',
  startWith: 'Get started with Tatabu',
  contactUs: 'Contact us',
  about: 'About Us',
  privacy: 'Privacy Policy',
  faq: 'FAQ',
  heroTitleBefore: 'Know where every',
  heroTitleHighlight: 'riyal',
  heroTitleAfter: 'of your marketing budget goes.',
  heroBody:
    'With Tatabu, see where your customers come from and how their journey looked from first visit to purchase. Discover campaigns that actually sell — and fake clicks that drain your budget.',
  heroEmphasis: 'Decide with real numbers, not guesses',
  heroPills: [
    { label: 'Customer journey', icon: 'route' },
    { label: 'Branch sales', icon: 'store' },
    { label: 'Ad campaign performance', icon: 'megaphone' },
    { label: 'Traffic sources', icon: 'users' },
    { label: 'Product performance', icon: 'bag' },
    { label: 'Click protection', icon: 'shield' },
  ],
  campaignsBadge: 'Ad campaign performance',
  campaignsTitleBefore: 'Imagine discovering that',
  campaignsTitleHighlight: 'the numbers you build on',
  campaignsTitleAfter: 'for ad decisions are not accurate!',
  campaignsBody:
    'You will see the gap between ad-platform numbers and what really happens in your store — and with Tatabu you get the true picture of campaign performance.',
  campaignsImageAlt: 'Ad campaign performance dashboard',
  campaignsPills: [
    { label: 'All platforms', hint: 'In one dashboard', icon: 'pie' },
    { label: 'Real performance', hint: 'Not estimated figures', icon: 'target' },
    { label: 'Clear reports', hint: 'Built for decisions', icon: 'trend' },
    { label: 'Reliable tracking', hint: 'You can trust it', icon: 'shield' },
  ],
  journeyBadge: 'Customer purchase journey',
  journeyTitle: 'Think your customer opened the store, viewed a product, and bought right away?',
  journeyHighlight: 'Their path before purchase might surprise you!',
  journeyBody:
    'With Tatabu you see how often they visited, where each visit came from, and what happened from first visit until purchase — even if the journey lasted days or weeks.',
  journeyImageAlt: 'Customer purchase journey dashboard',
  branchesBadge: 'Offline branch sales',
  branchesTitle: 'Believe some customers saw your ads and bought in-store… while you never knew?',
  branchesBody:
    'You may find ads and links driving branch sales that never show up as online store revenue.\nWith Tatabu you can connect offline sales to the customer journey and see which ads and links they used before buying in-store.',
  branchesImageAlt: 'Offline branch sales dashboard',
  branchesNote: 'This feature is available for selected use cases and is enabled after review and approval by the Tatabu team.',
  linksBadge: 'Link performance',
  linksTitleBefore: 'That store link you share everywhere…',
  linksTitleHighlight: 'do you really know',
  linksTitleAfter: 'what it brought you?',
  linksBody:
    'Whether it is on a QR card, sent to customers, or posted anywhere — Tatabu shows how many visits came from the link and how many of them actually purchased.',
  linksImageAlt: 'Link performance dashboard',
  linksPills: [
    { label: 'All links', hint: 'In one place', icon: 'link' },
    { label: 'Accurate visits', hint: 'From every link', icon: 'eye' },
    { label: 'Real sales', hint: 'Not estimates', icon: 'cart' },
    { label: 'Clear reports', hint: 'To guide decisions', icon: 'bars' },
  ],
  productsTitleBefore: 'With Tatabu',
  productsTitleHighlight: 'you will see your products',
  productsTitleAfter: 'as they really perform!',
  productsBody:
    'Not only how many people viewed a product — you will know who engaged, added to cart, and bought. Most importantly, you will see the traffic sources that brought customers to that specific product.',
  productsImageAlt: 'Product performance dashboard',
  productsFunnel: [
    { label: 'Views', icon: 'eye' },
    { label: 'Engagements', icon: 'click' },
    { label: 'Add to cart', icon: 'cart' },
    { label: 'Purchases', icon: 'bag' },
  ],
  clicksTitle: 'Love Google Ads… but fear the clicks that waste your budget?',
  clicksHighlight: 'Tatabu understands invalid clicks — and cuts them short:',
  clicksBody:
    'It detects costly clicks and blocks them before they drain more budget, including advanced bots that try to look like real visitors.',
  clicksImageAlt: 'Invalid click protection dashboard',
  compareTitleBefore: 'Our work is understanding',
  compareTitleHighlight: 'customer behavior…',
  compareSubtitle: 'So we usually know what you are thinking right now',
  compareQuote: '“This all sounds great… but what will it cost me? Is it worth it?”',
  compareBody: 'Instead of marketing talk, here is what some of these services cost if you buy each one separately.',
  compareCallout: 'More than 1,400 SAR per month at the lowest plans… and that is only 3 services!',
  compareClose:
    'Instead of juggling multiple global tools… Tatabu brings these services and more into one platform that understands you and your commerce.',
  compareCloseBrand: 'Tatabu',
  compareTableHead: ['Service', 'Global tool', 'Starts from'],
  compareRows: [
    { service: 'Invalid click and bot protection', tool: 'ClickCease', price: '371', icon: 'shield' },
    { service: 'Customer journey, attribution & campaign analytics', tool: 'Triple Whale', price: '671', icon: 'trend' },
    { service: 'Offline conversions (branch sales)', tool: 'AnyTrack', price: '375', icon: 'store' },
  ],
  comparePriceSuffix: 'SAR/month',
  compareNote:
    'Note: Offline conversions (branch sales) are available for selected activities and use cases, and are enabled after review and approval by the Tatabu team.',
  pricingBadge: 'Plans for every store',
  pricingTitle: 'Choose the plan that fits your store size',
  pricingSubtitle: 'Each plan is built around your store volume and needs.',
  visitsLabel: 'Visits',
  currency: 'SAR',
  pricingNote:
    'Note: Offline conversions (branch sales) are available for selected activities and use cases, and are enabled after review and approval by the Tatabu team.',
  quoteText:
    'Tatabu started from a pain I faced. My goal is to spread a culture of analytics and understanding customer behavior — which is why we offer special pricing for small and emerging stores.',
  quoteName: 'Omar Al-Malki',
  quoteRole: 'Specialist in psychology and consumer behavior',
  quoteOrg: 'Founder of Tatabu',
  finalTitleBefore: 'Ready to see what is',
  finalTitleHighlight: 'really',
  finalTitleAfter: 'happening in your store?',
  finalBody: 'Start with Tatabu and get closer to your numbers, customers, and marketing decisions.',
}

export function getHomeCopy(lang: PublicLang): HomeCopy {
  return lang === 'en' ? homeCopyEn : homeCopyAr
}

/** @deprecated Prefer getHomeCopy(lang) — kept for any leftover imports */
export const homeCopy = homeCopyAr

export const pricingFeaturesAr = [
  'رحلة شراء العميل',
  'مصادر الزيارات',
  'أداء الحملات الإعلانية',
  'أداء المنتجات',
  'الكشف عن النقرات المستنزفة',
  'حماية النقرات بواسطة فريق تتبع',
  'مبيعات الفروع «تحويلات بلا اتصال»',
  'جلسة استشارة شهرية مع خبير تتبع',
] as const

export const pricingFeaturesEn = [
  'Customer purchase journey',
  'Traffic sources',
  'Ad campaign performance',
  'Product performance',
  'Invalid click detection',
  'Click protection by the Tatabu team',
  'Offline conversions (branch sales)',
  'Monthly consulting session with a Tatabu expert',
] as const

export function getPricingFeatures(lang: PublicLang) {
  return lang === 'en' ? pricingFeaturesEn : pricingFeaturesAr
}

/** @deprecated Prefer getPricingFeatures(lang) */
export const pricingFeatures = pricingFeaturesAr

type PricingPlan = {
  id: string
  name: string
  price: string
  period: string
  sales: string
  visits: string
  featured: boolean
  badge: string | null
  customPrice: boolean
  included: readonly boolean[]
}

const pricingPlansAr: readonly PricingPlan[] = [
  {
    id: 'starter',
    name: 'بداية',
    price: '99',
    period: '/ شهرياً',
    sales: 'مبيعات المتجر الشهرية أقل من 100 ألف ريال',
    visits: 'حتى 50 ألف',
    featured: false,
    badge: null,
    customPrice: false,
    included: [true, true, true, true, true, false, false, false],
  },
  {
    id: 'growth',
    name: 'نمو',
    price: '999',
    period: '/ شهرياً',
    sales: 'مبيعات المتجر الشهرية من 100 ألف إلى مليون ريال',
    visits: 'حتى 250 ألف',
    featured: true,
    badge: 'الأنسب لمعظم المتاجر',
    customPrice: false,
    included: [true, true, true, true, true, true, true, true],
  },
  {
    id: 'pro',
    name: 'برو',
    price: '1,999',
    period: '/ شهرياً',
    sales: 'مبيعات المتجر الشهرية من مليون إلى 3 ملايين ريال',
    visits: 'حتى 500 ألف',
    featured: false,
    badge: null,
    customPrice: false,
    included: [true, true, true, true, true, true, true, true],
  },
]

const pricingPlansEn: readonly PricingPlan[] = [
  {
    id: 'starter',
    name: 'Starter',
    price: '99',
    period: '/ month',
    sales: 'Monthly store sales under 100,000 SAR',
    visits: 'Up to 50,000',
    featured: false,
    badge: null,
    customPrice: false,
    included: [true, true, true, true, true, false, false, false],
  },
  {
    id: 'growth',
    name: 'Growth',
    price: '999',
    period: '/ month',
    sales: 'Monthly store sales from 100,000 to 1,000,000 SAR',
    visits: 'Up to 250,000',
    featured: true,
    badge: 'Best for most stores',
    customPrice: false,
    included: [true, true, true, true, true, true, true, true],
  },
  {
    id: 'pro',
    name: 'Pro',
    price: '1,999',
    period: '/ month',
    sales: 'Monthly store sales from 1M to 3M SAR',
    visits: 'Up to 500,000',
    featured: false,
    badge: null,
    customPrice: false,
    included: [true, true, true, true, true, true, true, true],
  },
]

export function getPricingPlans(lang: PublicLang) {
  return lang === 'en' ? pricingPlansEn : pricingPlansAr
}

/** @deprecated Prefer getPricingPlans(lang) */
export const pricingPlans = pricingPlansAr
