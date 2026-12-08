import type { ReactNode } from 'react'
import { usePublicLang } from '@/lib/publicLang'

const WEBSITE = 'https://tatabu.io'
const SUPPORT_EMAIL = 'support@tatabu.io'

export function AboutPage() {
  const { lang } = usePublicLang()
  return lang === 'en' ? <AboutEn /> : <AboutAr />
}

function AboutAr() {
  return (
    <article className="min-w-0 space-y-6">
      <header className="space-y-2">
        <h1 className="text-2xl font-bold sm:text-3xl">من نحن</h1>
        <p className="text-sm text-[var(--color-muted-foreground)]">عن تتبع ومنشأة رموز الدار</p>
      </header>

      <section className="space-y-6 text-sm leading-7 sm:text-base">
        <p>
          <strong>تتبع (Tatabu)</strong> منصة تحليلات للتجارة الإلكترونية، مصممة لمساعدة التجار على فهم رحلة شراء
          عملائهم وقياس الأداء الفعلي لحملاتهم التسويقية.
        </p>
        <p>
          عبر تتبع، يمكن للتاجر تحليل زيارات الموقع، مصادر الزيارات، سلوك العملاء، والمبيعات من لوحة واحدة. هدفنا تقديم
          رؤى أوضح تساعد المنشآت على اتخاذ قرارات تسويقية أفضل واستثمار ميزانيات الإعلان بشكل أكثر فعالية.
        </p>
        <p>
          تتبع قيد التطوير حالياً، مع خطط للتكامل مع منصات التجارة الإلكترونية وخدمات الإعلان لتوفير تحليلات وتقارير
          موحّدة.
        </p>

        <Section title="معلومات الشركة">
          <p>
            تتبع منتج تقني تطوّره وتشغّله <strong>منشأة رموز الدار</strong>، منشأة مسجّلة في المملكة العربية السعودية.
          </p>
          <dl className="mt-3 space-y-2 rounded-xl border bg-white px-4 py-3">
            <InfoRow label="الاسم النظامي للمنشأة" value="منشأة رموز الدار" />
            <InfoRow label="اسم المنتج" value="تتبع (Tatabu)" />
            <InfoRow label="الدولة" value="المملكة العربية السعودية" />
            <InfoRow
              label="الموقع"
              value={
                <a className="text-[var(--color-primary)] hover:underline" href={WEBSITE} dir="ltr">
                  {WEBSITE}
                </a>
              }
            />
            <InfoRow
              label="البريد"
              value={
                <a className="text-[var(--color-primary)] hover:underline" href={`mailto:${SUPPORT_EMAIL}`} dir="ltr">
                  {SUPPORT_EMAIL}
                </a>
              }
            />
          </dl>
        </Section>
      </section>
    </article>
  )
}

function AboutEn() {
  return (
    <article className="min-w-0 space-y-6 text-left">
      <header className="space-y-2">
        <h1 className="text-2xl font-bold sm:text-3xl">About Us</h1>
        <p className="text-sm text-[var(--color-muted-foreground)]">About Tatabu and Rumuz Aldar Establishment</p>
      </header>

      <section className="space-y-6 text-sm leading-7 sm:text-base">
        <p>
          <strong>Tatabu</strong> is an eCommerce analytics platform designed to help online merchants understand their
          customers&apos; purchasing journeys and measure the actual performance of their marketing campaigns.
        </p>
        <p>
          Through Tatabu, merchants can analyze website visits, traffic sources, customer behavior, and sales from one
          dashboard. Our goal is to provide clearer insights that help businesses make better marketing decisions and
          invest their advertising budgets more effectively.
        </p>
        <p>
          Tatabu is currently under development, with plans to integrate with eCommerce platforms and advertising
          services to provide unified analytics and reporting.
        </p>

        <Section title="Company Information">
          <p>
            Tatabu is a technology product developed and operated by <strong>Rumuz Aldar Establishment</strong>, a
            registered business in Saudi Arabia.
          </p>
          <dl className="mt-3 space-y-2 rounded-xl border bg-white px-4 py-3">
            <InfoRow label="Legal Business Name" value="Rumuz Aldar Establishment" />
            <InfoRow label="Product Name" value="Tatabu" />
            <InfoRow label="Country" value="Saudi Arabia" />
            <InfoRow
              label="Website"
              value={
                <a className="text-[var(--color-primary)] hover:underline" href={WEBSITE} dir="ltr">
                  {WEBSITE}
                </a>
              }
            />
            <InfoRow
              label="Contact Email"
              value={
                <a className="text-[var(--color-primary)] hover:underline" href={`mailto:${SUPPORT_EMAIL}`} dir="ltr">
                  {SUPPORT_EMAIL}
                </a>
              }
            />
          </dl>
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

function InfoRow({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5 sm:flex-row sm:items-baseline sm:gap-3">
      <dt className="shrink-0 text-xs font-medium text-[var(--color-muted-foreground)] sm:min-w-40">{label}</dt>
      <dd className="font-semibold">{value}</dd>
    </div>
  )
}
