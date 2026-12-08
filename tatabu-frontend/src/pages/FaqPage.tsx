import { usePublicLang } from '@/lib/publicLang'

const CONTACT_EMAIL = 'admin@tatabu.io'

const faqsAr: { q: string; a: string }[] = [
  {
    q: 'ما هو تطبيق تتبع؟',
    a: 'تتبع (Tatabu) أداة تحليل لمتاجر سلة وزد تعرض رحلة العميل من أول زيارة حتى الشراء، وأداء روابط صفحات الهبوط، ومصادر الزيارات وقمع التحويل.',
  },
  {
    q: 'كيف أثبّت التطبيق؟',
    a: 'أنشئ حساباً على tatabu.io بالبريد وكلمة المرور. من لوحة التحكم افتح ربط المتجر. لسلة: ثبّت التطبيق ثم أدخل رمز الربط. لزد: اربط من اللوحة مباشرة، أو ثبّت التطبيق من سوق زد ثم أدخل رمز الربط المرسل إلى إيميل التاجر.',
  },
  {
    q: 'أين أدخل إلى لوحة التحكم؟',
    a: 'لوحة التاجر على https://tatabu.io — سجّل حساباً جديداً أو ادخل بالبريد وكلمة المرور.',
  },
  {
    q: 'ماذا تقيس رحلة شراء العميل؟',
    a: 'لكل طلب مربوط بزائر ترى مصدر أول زيارة وآخر زيارة، عدد الجلسات، الصفحات التي فتحت، مدة الرحلة، والأحداث مثل التمرير والسلة والدفع والشراء، مع صفحة الشكر عند توفرها.',
  },
  {
    q: 'ماذا تعرض صفحة الزيارات؟',
    a: 'تقارن صفحات الدخول بعد دمج الروابط التي تختلف فقط في معلمات التتبع مثل UTM ومعرّف النقرة. من كل صف يمكن فتح مصادر الزيارات أو تحليل سلوك الزيارات.',
  },
  {
    q: 'كيف تُربط الطلبات بالزيارات؟',
    a: 'عندما يكتمل الشراء يحاول تتبع ربط الطلب بجلسة الزائر عبر معرّف الزائر أو حدث الشراء. إن لم يصل معرّف الطلب من سلة أو زد، قد يظهر الطلب بدون جلسات حتى يتوفر الربط.',
  },
  {
    q: 'هل يعمل التتبع مع التنقّل داخل المتجر دون إعادة تحميل الصفحة؟',
    a: 'نعم. السكربت يتابع تغيير العنوان داخل المتجر (SPA) ويسجّل مشاهدات الصفحات ومدتها.',
  },
  {
    q: 'ما البيانات التي تُجمع من الزائر؟',
    a: 'معرّف عشوائي في المتصفح، عنوان الصفحة، مدة البقاء، وأحداث التفاعل. لا نستخدم بصمة الجهاز ولا نجمع بيانات الدفع من صفحة المتجر. تفاصيل أوفى في سياسة الخصوصية.',
  },
  {
    q: 'هل أحتاج موافقة الزائر على ملفات الارتباط؟',
    a: 'التطبيق يضع ملف تعريف ارتباط لازم للتحليلات على متجرك. تأكد أن سياسة متجرك وإشعارات ملفات الارتباط تغطي أدوات التحليل التي تثبّتها، بما فيها تتبع.',
  },
  {
    q: 'لماذا بعض الصفحات مكتوب عليها «قريبًا»؟',
    a: 'المنصات غير المفعّلة بعد (مثل WooCommerce وGoogle Ads وMeta Ads وSnapchat Ads) معلنة للتطوير. الضغط عليها يفتح صفحة تعريف فقط ولا يغيّر التتبع الحالي. سلة وزد وTikTok Ads متاحة الآن. أداء المنتجات متاح لمتاجر زد.',
  },
  {
    q: 'هل يمكن ربط أكثر من متجر؟',
    a: 'نعم. اربط كل متجر من الإعدادات. متاجر سلة تُختار من قائمة سلة، ومتاجر زد من قائمة زد. رحلة الشراء والروابط والزيارات لكل منصة تبقى منفصلة.',
  },
  {
    q: 'كيف أحذف البيانات أو ألغي التثبيت؟',
    a: 'أزل التطبيق من لوحة سلة أو زد ليتوقف الجمع الجديد. لطلب حذف بيانات التحليلات تواصل معنا على البريد أدناه.',
  },
  {
    q: 'كيف أتواصل مع الدعم؟',
    a: `راسلنا على ${CONTACT_EMAIL} مع اسم المتجر ووصف المشكلة.`,
  },
]

const faqsEn: { q: string; a: string }[] = [
  {
    q: 'What is Tatabu?',
    a: 'Tatabu (تتبع) is analytics for Salla and Zid stores: customer purchase journeys, landing-link performance, visit sources, and a conversion funnel.',
  },
  {
    q: 'How do I install it?',
    a: 'Create an account at tatabu.io with email and password. In the dashboard open store connect. For Salla, install the app and enter the linking code. For Zid, connect from the dashboard, or install from the Zid app market and enter the code sent to the merchant email.',
  },
  {
    q: 'Where is the dashboard?',
    a: 'https://tatabu.io — register or sign in with your email and password.',
  },
  {
    q: 'What does the customer journey show?',
    a: 'For each attributed order: first and last entry URLs, session count, pages viewed, journey length, and events such as scroll, cart, checkout, and purchase.',
  },
  {
    q: 'What does the visits page show?',
    a: 'It compares entry pages after merging URLs that differ only by tracking parameters such as UTM and click IDs. Each row can open visit sources or visit behavior.',
  },
  {
    q: 'How are orders linked to visits?',
    a: 'On purchase, Tatabu tries to match the order to the visitor session via visitor id or a purchase event. If the store does not send the order id, the order may appear without sessions.',
  },
  {
    q: 'What visitor data is collected?',
    a: 'A random browser id, page URL, time on page, and interaction events. No device fingerprinting and no storefront payment details. See the privacy policy for full details.',
  },
  {
    q: 'How do I get support?',
    a: `Email ${CONTACT_EMAIL} with your store name and a short description of the issue.`,
  },
]

export function FaqPage() {
  const { lang } = usePublicLang()
  const isEn = lang === 'en'
  const faqs = isEn ? faqsEn : faqsAr

  return (
    <article className={`min-w-0 space-y-6 ${isEn ? 'text-left' : ''}`}>
      <header className="space-y-2">
        <h1 className="text-2xl font-bold sm:text-3xl">{isEn ? 'FAQ' : 'الأسئلة الشائعة'}</h1>
        <p className="text-sm text-[var(--color-muted-foreground)]">
          {isEn
            ? 'Short answers about creating a Tatabu account, linking your Salla or Zid store, and using the analytics dashboard.'
            : 'إجابات مختصرة عن إنشاء حساب تتبع وربط متجرك على سلة أو زد واستخدام لوحة التحليلات.'}
        </p>
      </header>

      <div className="space-y-3">
        {faqs.map((item) => (
          <FaqItem key={item.q} question={item.q} answer={item.a} dir={isEn ? 'ltr' : 'rtl'} />
        ))}
      </div>
    </article>
  )
}

function FaqItem({ question, answer, dir }: { question: string; answer: string; dir?: 'rtl' | 'ltr' }) {
  return (
    <details className="group rounded-xl border bg-white px-4 py-3">
      <summary className="cursor-pointer list-none text-sm font-semibold sm:text-base [&::-webkit-details-marker]:hidden">
        <span className="flex items-start justify-between gap-3">
          <span>{question}</span>
          <span className="mt-0.5 shrink-0 text-[var(--color-muted-foreground)] group-open:hidden">+</span>
          <span className="mt-0.5 hidden shrink-0 text-[var(--color-muted-foreground)] group-open:inline">−</span>
        </span>
      </summary>
      <p dir={dir} className="mt-3 text-sm leading-7 text-[var(--color-muted-foreground)]">
        {answer}
      </p>
    </details>
  )
}
