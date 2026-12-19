import type { ReactNode } from 'react'
import { usePublicLang } from '@/lib/publicLang'

const CONTACT_EMAIL = 'admin@tatabu.io'

export function PrivacyPolicyPage() {
  const { lang } = usePublicLang()
  return lang === 'en' ? <PrivacyEn /> : <PrivacyAr />
}

function PrivacyAr() {
  return (
    <article className="min-w-0 space-y-6">
      <header className="space-y-2">
        <h1 className="text-2xl font-bold sm:text-3xl">سياسة الخصوصية</h1>
        <p className="text-sm text-[var(--color-muted-foreground)]">آخر تحديث: 19 ديسمبر 2026</p>
      </header>

      <section className="space-y-6 text-sm leading-7 sm:text-base">
        <p>
          تحكم هذه السياسة كيفية جمع واستخدام وحماية البيانات عبر تطبيق <strong>تتبع (Tatabu)</strong>، المتاح على{' '}
          <a className="text-[var(--color-primary)] hover:underline" href="https://tatabu.io">https://tatabu.io</a>
          {' '}ولوحة التحكم{' '}
          <a className="text-[var(--color-primary)] hover:underline" href="https://dashboard.tatabu.io">https://dashboard.tatabu.io</a>.
          التطبيق مخصّص لمتاجر <strong>سلة</strong> لتحليل رحلة العميل ومصادر الزيارات.
        </p>

        <Section title="1. من نحن وما الذي نفعله">
          <p>
            تتبع أداة تحليلات تساعد تاجر سلة على فهم رحلة الزائر من أول زيارة حتى الشراء. نعمل كمعالج بيانات لصالح
            المتجر (المسؤول عن بيانات عملائه)، ولا نبيع البيانات لأطراف ثالثة لأغراض إعلانية.
          </p>
        </Section>

        <Section title="2. البيانات التي نجمعها">
          <p className="font-semibold">من زوّار المتجر (عبر سكربت التتبع):</p>
          <ul className="list-disc space-y-1 ps-5">
            <li>معرّف زائر عشوائي (UUID) يُحفظ في المتصفح لمدة تصل إلى 365 يوماً عبر ملف تعريف ارتباط باسم <span dir="ltr">_tatabu_vid</span> وlocalStorage.</li>
            <li>معرّف عميل المنصة عند تسجيل الدخول في متجر سلة أو زد، لربط زيارات الحساب نفسه واحتسابه زائراً فريداً واحداً. لا نجمع الاسم أو البريد أو الجوال من سكربت التتبع.</li>
            <li>معرّف جلسة مؤقت في المتصفح، يُجدَّد بعد 30 دقيقة من عدم النشاط.</li>
            <li>عنوان الصفحة (URL)، وقت المشاهدة، مدة البقاء، ومؤشر أداء الصفحة (LCP) إن وُجد.</li>
            <li>أحداث تفاعل: التمرير لنصف الصفحة، النقر على واتساب، الإضافة للسلة، الوصول للدفع، وإتمام الشراء.</li>
          </ul>
          <p>
            لا نستخدم البصمة الرقمية للجهاز (fingerprinting)، ولا نجمع كلمات المرور أو بيانات الدفع الخاصة بالزائر من
            صفحة المتجر.
          </p>
          <p className="font-semibold">من طلبات سلة (عبر Webhooks بعد التثبيت):</p>
          <ul className="list-disc space-y-1 ps-5">
            <li>رقم الطلب، حالته، قيمته، وتاريخه.</li>
            <li>اسم العميل ورقم الجوال ومعرّف العميل إن أرسلتها المنصة مع الطلب، لعرض الرحلة وربط الحساب.</li>
          </ul>
          <p className="font-semibold">من حساب التاجر في لوحة تتبع:</p>
          <ul className="list-disc space-y-1 ps-5">
            <li>الاسم، البريد الإلكتروني، وكلمة المرور بشكل مشفّر.</li>
            <li>بيانات ربط المتجر مع سلة (معرّف المتجر والرموز اللازمة لعمل التطبيق)، وتُحفظ بشكل آمن.</li>
          </ul>
        </Section>

        <Section title="3. كيف نستخدم البيانات">
          <ul className="list-disc space-y-1 ps-5">
            <li>عرض رحلة الشراء، أداء الروابط، وقمع التحويل داخل لوحة التاجر فقط.</li>
            <li>ربط الطلب بجلسات الزائر عندما يتوفر معرّف الزائر أو حدث الشراء، وتوحيد زيارات الحساب نفسه عند توفر معرّف العميل.</li>
            <li>تشغيل الحساب، وربط المتاجر والمنصات، وإرسال رسائل إعادة تعيين كلمة المرور ورموز ربط المتجر.</li>
            <li>تحسين استقرار الخدمة ومعالجة الأعطال التقنية.</li>
          </ul>
        </Section>

        <Section title="4. ملفات تعريف الارتباط (Cookies)">
          <p>
            على واجهة المتجر نضع ملف <span dir="ltr">_tatabu_vid</span> لمدة 365 يوماً للتعرف على الزائر نفسه في الزيارات
            اللاحقة من المتصفح ذاته. على لوحة تتبع نستخدم ملفات لازمة لتسجيل الدخول وجلسة التاجر. استمرار استخدام
            المتجر مع تثبيت التطبيق يعني الموافقة على هذا الاستخدام في حدود عمل التحليلات.
          </p>
        </Section>

        <Section title="5. المشاركة مع أطراف أخرى">
          <p>
            لا نبيع بيانات الزوار أو العملاء. قد تُعالَج البيانات عبر مزوّدي استضافة وتشغيل تقني بالقدر اللازم لتقديم
            الخدمة. يتم تبادل البيانات مع سلة فقط ضمن صلاحيات التطبيق التي وافق عليها التاجر عند التثبيت (مثل الطلبات
            والويب هوكس وسكربت المتجر).
          </p>
        </Section>

        <Section title="6. الاحتفاظ والحذف">
          <p>
            نحتفظ ببيانات التحليلات وحساب التاجر طالما التطبيق مثبّت والحساب نشط، أو للمدة اللازمة لتقديم الخدمة
            والالتزامات النظامية. عند إزالة التطبيق أو طلب حذف البيانات، نتوقف عن جمع بيانات جديدة ونحذف أو نُعمّي البيانات
            المرتبطة بالمتجر وفق الإجراءات التقنية المتاحة، ما لم يلزم الاحتفاظ بها نظاماً.
          </p>
        </Section>

        <Section title="7. حقوقك">
          <p>
            للتاجر وعملائه — حسب نظام حماية البيانات الشخصية المعمول به في المملكة العربية السعودية — الحق في الاستفسار
            عن البيانات وطلب الوصول أو التصحيح أو الحذف حيث ينطبق. عملاء المتجر يقدّمون طلباتهم عادةً إلى المتجر نفسه،
            ويمكن للتاجر التواصل معنا لتنفيذ الطلب على بيانات تتبع.
          </p>
        </Section>

        <Section title="8. أمان البيانات">
          <p>
            نستخدم اتصالاً مشفّراً (HTTPS)، وصلاحيات وصول محدودة، وتخزين رموز سلة بشكل محمي. لا توجد وسيلة تقنية تضمن
            الأمان المطلق عبر الإنترنت، ونعمل على تقليل المخاطر بشكل مستمر.
          </p>
        </Section>

        <Section title="9. خدمات قيد التطوير">
          <p>
            بعض المتاجر والمنصات الإعلانية في اللوحة معلنة كـ «قريبًا» ولا تجمع بيانات إضافية حتى إطلاقها. عند إطلاق أي
            خدمة جديدة نحدّث هذه السياسة عند الحاجة.
          </p>
        </Section>

        <Section title="10. التواصل">
          <p>
            للاستفسارات المتعلقة بالخصوصية: {' '}
            <a className="text-[var(--color-primary)] hover:underline" href={`mailto:${CONTACT_EMAIL}`}>
              {CONTACT_EMAIL}
            </a>
          </p>
        </Section>
      </section>
    </article>
  )
}

function PrivacyEn() {
  return (
    <article className="min-w-0 space-y-6 text-left">
      <header className="space-y-2">
        <h1 className="text-2xl font-bold sm:text-3xl">Privacy Policy</h1>
        <p className="text-sm text-[var(--color-muted-foreground)]">Last updated: 19 December 2026</p>
      </header>

      <section className="space-y-6 text-sm leading-7 sm:text-base">
        <p>
          This policy explains how <strong>Tatabu (تتبع)</strong> collects, uses, and protects data. The service is
          available at{' '}
          <a className="text-[var(--color-primary)] hover:underline" href="https://tatabu.io">https://tatabu.io</a>
          {' '}and{' '}
          <a className="text-[var(--color-primary)] hover:underline" href="https://dashboard.tatabu.io">https://dashboard.tatabu.io</a>
          . Tatabu is an analytics app for <strong>Salla</strong> merchants to understand customer journeys and traffic
          sources.
        </p>

        <Section title="1. Who we are">
          <p>
            Tatabu helps Salla store owners see the path from first visit to purchase. We act as a data processor for
            the merchant (the controller of their customer data). We do not sell data for advertising.
          </p>
        </Section>

        <Section title="2. Data we collect">
          <p>
            <strong>From store visitors</strong> (via our tracker): a random visitor UUID in a cookie named{' '}
            <span dir="ltr">_tatabu_vid</span> (up to 365 days) and localStorage; a session id that expires after 30
            minutes of inactivity; the store platform customer id when the shopper is logged in, used to join visits of
            the same account into one unique visitor; page URL, view time, duration, optional LCP; and events such as 50% scroll, WhatsApp
            click, add to cart, checkout, and purchase. We do not use device fingerprinting and we do not collect
            visitor passwords or payment details from the storefront. The tracker does not send the shopper name, email, or phone.
          </p>
          <p>
            <strong>From Salla order webhooks:</strong> order id, status, total, date, and customer id/name/phone when
            Salla sends them, so they can appear on the journey dashboard and join the same account identity.
          </p>
          <p>
            <strong>From merchant accounts:</strong> name, email, hashed password, and Salla connection tokens stored
            securely.
          </p>
        </Section>

        <Section title="3. How we use data">
          <p>
            To show purchase journeys, link performance, and conversion funnels to the merchant; to attribute orders to
            visitor sessions; to operate accounts, store linking, and password emails; and to keep the service reliable.
          </p>
        </Section>

        <Section title="4. Cookies">
          <p>
            On the storefront we set <span dir="ltr">_tatabu_vid</span> for 365 days to recognize the same browser.
            The dashboard uses cookies needed for merchant login. Using the store with the app installed includes this
            analytics use.
          </p>
        </Section>

        <Section title="5. Sharing">
          <p>
            We do not sell visitor or customer data. Hosting/infrastructure providers may process data as needed to run
            the service. Data is exchanged with Salla only within the permissions the merchant granted at install
            (orders, webhooks, storefront snippet).
          </p>
        </Section>

        <Section title="6. Retention and deletion">
          <p>
            We keep analytics and account data while the app is installed and the account is active, or as required to
            provide the service and meet legal obligations. After uninstall or a deletion request, we stop new
            collection and delete or anonymize store-related data where technically possible, unless law requires
            keeping it.
          </p>
        </Section>

        <Section title="7. Your rights">
          <p>
            Merchants and their customers may request access, correction, or deletion where applicable under Saudi
            Personal Data Protection Law. Store customers should usually contact the merchant; merchants can contact us
            to action requests on Tatabu data.
          </p>
        </Section>

        <Section title="8. Security">
          <p>
            We use HTTPS, limited access, and protected Salla tokens. No internet transmission is perfectly secure; we
            work to reduce risk.
          </p>
        </Section>

        <Section title="9. Upcoming features">
          <p>
            Some store and ad-platform items in the dashboard are marked coming soon and do not collect extra data
            until launch. We will update this policy if needed.
          </p>
        </Section>

        <Section title="10. Contact">
          <p>
            Privacy questions:{' '}
            <a className="text-[var(--color-primary)] hover:underline" href={`mailto:${CONTACT_EMAIL}`}>
              {CONTACT_EMAIL}
            </a>
          </p>
        </Section>
      </section>
    </article>
  )
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="space-y-2">
      <h2 className="text-lg font-semibold">{title}</h2>
      <div className="space-y-2">{children}</div>
    </div>
  )
}
