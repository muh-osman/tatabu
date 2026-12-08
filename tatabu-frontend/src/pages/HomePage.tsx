import { useEffect, type ReactNode } from 'react'
import { Link, useLocation } from 'react-router-dom'
import {
  ArrowLeft,
  ArrowRight,
  BarChart3,
  Eye,
  Link2,
  Megaphone,
  MousePointerClick,
  PieChart,
  Route,
  ShieldCheck,
  ShoppingBag,
  ShoppingCart,
  Store,
  Target,
  TrendingUp,
  Users,
  Info,
  Check,
  X,
  Star,
  Wallet,
} from 'lucide-react'
import {
  CONTACT_PATH,
  SALLA_APP_URL,
  getHomeCopy,
  getPricingFeatures,
  getPricingPlans,
} from '@/lib/homeContent'
import { usePublicLang } from '@/lib/publicLang'
import { cn } from '@/lib/utils'

const iconMap = {
  route: Route,
  store: Store,
  megaphone: Megaphone,
  users: Users,
  bag: ShoppingBag,
  shield: ShieldCheck,
  pie: PieChart,
  target: Target,
  trend: TrendingUp,
  link: Link2,
  eye: Eye,
  cart: ShoppingCart,
  bars: BarChart3,
  click: MousePointerClick,
} as const

type IconName = keyof typeof iconMap

export function HomePage() {
  const { lang } = usePublicLang()
  const copy = getHomeCopy(lang)
  const location = useLocation()

  useEffect(() => {
    if (!location.hash) return
    const id = location.hash.replace('#', '')
    const el = document.getElementById(id)
    if (!el) return
    const top = el.getBoundingClientRect().top + window.scrollY - 88
    window.scrollTo({ top, behavior: 'smooth' })
  }, [location.hash])

  return (
    <div className="home-marketing overflow-x-clip bg-[#F5F8FF] text-[#0F172A]">
      <Hero />
      <div id="features" className="scroll-mt-24">
        <FeatureSection
          badge={copy.campaignsBadge}
          title={
            <>
              {copy.campaignsTitleBefore}{' '}
              <span className="text-[#2563EB]">{copy.campaignsTitleHighlight}</span>{' '}
              {copy.campaignsTitleAfter}
            </>
          }
          body={copy.campaignsBody}
          image="/home/campaigns.jpg"
          imageAlt={copy.campaignsImageAlt}
          pills={copy.campaignsPills}
          hidePillsOnMobile
        />
        <FeatureSection
          badge={copy.journeyBadge}
          title={copy.journeyTitle}
          highlight={copy.journeyHighlight}
          body={copy.journeyBody}
          image="/home/journey.jpg"
          imageAlt={copy.journeyImageAlt}
          reverse
          cta
        />
        <FeatureSection
          badge={copy.branchesBadge}
          title={copy.branchesTitle}
          body={copy.branchesBody}
          image="/home/branches.jpg"
          imageAlt={copy.branchesImageAlt}
          note={copy.branchesNote}
          cta
        />
        <FeatureSection
          badge={copy.linksBadge}
          title={
            <>
              {copy.linksTitleBefore}{' '}
              <span className="underline decoration-[#2563EB] decoration-4 underline-offset-8">
                {copy.linksTitleHighlight}
              </span>{' '}
              {copy.linksTitleAfter}
            </>
          }
          body={copy.linksBody}
          image="/home/links.jpg"
          imageAlt={copy.linksImageAlt}
          pills={copy.linksPills}
          reverse
          hidePillsOnMobile
        />
        <FeatureSection
          title={
            <>
              {copy.productsTitleBefore}{' '}
              <span className="text-[#2563EB]">{copy.productsTitleHighlight}</span>{' '}
              {copy.productsTitleAfter}
            </>
          }
          body={copy.productsBody}
          image="/home/products.jpg"
          imageAlt={copy.productsImageAlt}
          funnel
        />
        <FeatureSection
          title={copy.clicksTitle}
          highlight={copy.clicksHighlight}
          highlightIcon
          body={copy.clicksBody}
          image="/home/clicks.jpg"
          imageAlt={copy.clicksImageAlt}
          reverse
          cta
        />
      </div>
      <CompareSection />
      <PricingSection />
      <QuoteSection />
      <FinalCta />
    </div>
  )
}

function CtaArrow({ className }: { className?: string }) {
  const { lang } = usePublicLang()
  const Icon = lang === 'en' ? ArrowRight : ArrowLeft
  return <Icon className={className} />
}

function Hero() {
  const { lang } = usePublicLang()
  const copy = getHomeCopy(lang)

  return (
    <section className="relative isolate overflow-hidden px-4 pb-16 pt-12 sm:pb-20 sm:pt-16">
      <div className="home-hero-dots pointer-events-none absolute start-6 top-10 size-36 opacity-70 sm:start-16" />
      <div className="home-hero-dots pointer-events-none absolute bottom-10 end-8 size-28 opacity-50" />
      <div className="relative mx-auto max-w-4xl text-center">
        <h1 className="text-3xl font-extrabold leading-[1.45] sm:text-5xl sm:leading-[1.4]">
          {copy.heroTitleBefore}
          <br />
          <span className="text-[#2563EB]">{copy.heroTitleHighlight}</span> {copy.heroTitleAfter}
        </h1>
        <p className="mx-auto mt-6 max-w-2xl text-base leading-8 text-slate-600 sm:text-lg">{copy.heroBody}</p>
        <p className="mt-4 text-lg font-bold text-[#2563EB] underline decoration-[#2563EB] decoration-4 underline-offset-8">
          {copy.heroEmphasis}
        </p>
        <div className="mx-auto mt-10 hidden max-w-4xl rounded-2xl border border-white bg-white/90 px-3 py-4 shadow-sm sm:block sm:px-5">
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            {copy.heroPills.map((pill) => {
              const Icon = iconMap[pill.icon as IconName]
              return (
                <div key={pill.label} className="flex flex-col items-center gap-2 px-1 py-1 text-center">
                  <span className="flex size-11 items-center justify-center rounded-xl bg-[#EEF3FF] text-[#2563EB]">
                    <Icon className="size-5" />
                  </span>
                  <span className="text-xs font-semibold leading-5 text-slate-700 sm:text-sm">{pill.label}</span>
                </div>
              )
            })}
          </div>
        </div>
        <Link to={CONTACT_PATH} className={cn(primaryBtnClass, 'mt-8 inline-flex')}>
          {copy.contactUs}
          <CtaArrow className="size-4" />
        </Link>
      </div>
    </section>
  )
}

function FeatureSection({
  badge,
  title,
  highlight,
  highlightIcon,
  body,
  image,
  imageAlt,
  pills,
  note,
  cta,
  funnel,
  reverse,
  hidePillsOnMobile,
}: {
  badge?: string
  title: ReactNode
  highlight?: string
  highlightIcon?: boolean
  body: string
  image: string
  imageAlt: string
  pills?: readonly { label: string; hint: string; icon: string }[]
  note?: string
  cta?: boolean
  funnel?: boolean
  reverse?: boolean
  hidePillsOnMobile?: boolean
}) {
  const { lang } = usePublicLang()
  const copy = getHomeCopy(lang)
  const contentDir = lang === 'en' ? 'ltr' : 'rtl'

  return (
    <section className="px-4 py-12 sm:py-16">
      <div dir="ltr" className="mx-auto grid max-w-6xl items-center gap-10 lg:grid-cols-2 lg:gap-12">
        <div dir={contentDir} className={cn('space-y-5 text-start', reverse && 'lg:order-2')}>
          {badge ? (
            <span className="inline-flex rounded-full bg-[#EEF3FF] px-3 py-1 text-sm font-semibold text-[#2563EB]">
              {badge}
            </span>
          ) : null}
          <h2 className="text-2xl font-extrabold leading-[1.55] sm:text-3xl">{title}</h2>
          {highlight ? (
            <p className="flex items-start gap-2 text-lg font-extrabold text-[#2563EB] sm:text-xl">
              {highlightIcon ? <ShieldCheck className="mt-1 size-5 shrink-0" /> : null}
              <span className="underline decoration-[#2563EB] decoration-4 underline-offset-8">{highlight}</span>
            </p>
          ) : null}
          {body.split('\n').map((paragraph) => (
            <p key={paragraph} className="text-sm leading-8 text-slate-600 sm:text-base">
              {paragraph}
            </p>
          ))}
          {pills ? (
            <div className={cn('grid grid-cols-2 gap-3 pt-2 sm:grid-cols-4', hidePillsOnMobile && 'max-sm:hidden')}>
              {pills.map((pill) => {
                const Icon = iconMap[pill.icon as IconName]
                return (
                  <div key={pill.label} className="rounded-2xl bg-white px-3 py-4 text-center shadow-sm">
                    <span className="mx-auto flex size-10 items-center justify-center rounded-xl bg-[#EEF3FF] text-[#2563EB]">
                      <Icon className="size-5" />
                    </span>
                    <p className="mt-3 text-sm font-bold">{pill.label}</p>
                    <p className="mt-1 text-xs leading-5 text-slate-500">{pill.hint}</p>
                  </div>
                )
              })}
            </div>
          ) : null}
          {funnel ? (
            <div className="flex flex-wrap items-center justify-center gap-2 pt-2 sm:gap-3 lg:justify-start">
              {copy.productsFunnel.map((step, index) => {
                const Icon = iconMap[step.icon as IconName]
                return (
                  <div key={step.label} className="flex items-center gap-2 sm:gap-3">
                    {index > 0 ? (
                      <span className="text-slate-300">{lang === 'en' ? '→' : '←'}</span>
                    ) : null}
                    <div className="flex flex-col items-center gap-1">
                      <span className="flex size-11 items-center justify-center rounded-full bg-[#EEF3FF] text-[#2563EB]">
                        <Icon className="size-5" />
                      </span>
                      <span className="text-xs font-semibold text-slate-600">{step.label}</span>
                    </div>
                  </div>
                )
              })}
            </div>
          ) : null}
          {note ? (
            <p className="flex items-start gap-2 rounded-xl bg-[#EEF3FF] px-3 py-3 text-sm leading-7 text-slate-600">
              <Info className="mt-0.5 size-4 shrink-0 text-[#2563EB]" />
              {note}
            </p>
          ) : null}
          {cta ? (
            <div className="flex justify-center lg:justify-start">
              <SallaButton>{copy.tryNow}</SallaButton>
            </div>
          ) : null}
        </div>
        <Mockup src={image} alt={imageAlt} className={reverse ? 'lg:order-1' : undefined} />
      </div>
    </section>
  )
}

function CompareSection() {
  const { lang } = usePublicLang()
  const copy = getHomeCopy(lang)
  const [beforeBrand, afterBrand] = copy.compareClose.split(copy.compareCloseBrand)

  return (
    <section className="px-4 py-12 sm:py-16">
      <div className="mx-auto grid max-w-6xl items-center gap-10 lg:grid-cols-[minmax(0,0.95fr)_minmax(0,1.15fr)] lg:gap-14">
        <div className="space-y-5 lg:order-1">
          <h2 className="text-3xl font-extrabold leading-[1.5] sm:text-4xl">
            {copy.compareTitleBefore}{' '}
            <span className="text-[#2563EB]">{copy.compareTitleHighlight}</span>
          </h2>
          <p className="text-slate-600">
            {copy.compareSubtitle} <span aria-hidden></span>
          </p>
          <p className="rounded-2xl bg-white px-4 py-3 text-sm font-medium leading-7 text-slate-600 shadow-sm">
            {copy.compareQuote}
          </p>
          <p className="text-sm leading-8 text-slate-600 sm:text-base">{copy.compareBody}</p>
          <div className="flex items-center gap-3 rounded-2xl bg-[#2563EB] px-4 py-4 text-white shadow-lg">
            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/15">
              <Wallet className="size-5" />
            </span>
            <p className="font-bold leading-7">{copy.compareCallout}</p>
          </div>
          <p className="text-sm leading-8 text-slate-600 sm:text-base">
            {beforeBrand}
            <span className="font-bold text-[#2563EB]">{copy.compareCloseBrand}</span>
            {afterBrand}
          </p>
        </div>
        <div className="overflow-hidden rounded-[28px] border border-white bg-white p-4 shadow-sm sm:p-6">
          <div className="space-y-3 sm:hidden">
            {copy.compareRows.map((row) => {
              const Icon = iconMap[row.icon as IconName]
              return (
                <div key={row.tool} className="rounded-2xl bg-[#F8FAFF] px-3 py-3">
                  <div className="flex items-start gap-2">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#EEF3FF] text-[#2563EB]">
                      <Icon className="size-4" />
                    </span>
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium leading-6">{row.service}</p>
                      <div className="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
                        <span className="font-bold text-slate-700" dir="ltr">
                          {row.tool}
                        </span>
                        <span className="whitespace-nowrap">
                          <span className="font-extrabold text-[#2563EB]">{row.price}</span>{' '}
                          <span className="text-slate-500">{copy.comparePriceSuffix}</span>
                        </span>
                      </div>
                    </div>
                  </div>
                </div>
              )
            })}
          </div>
          <table className="hidden w-full table-fixed text-sm sm:table">
            <thead>
              <tr className="text-slate-500">
                {copy.compareTableHead.map((head) => (
                  <th key={head} className="px-2 py-3 text-start font-semibold first:w-[48%] last:w-[28%] sm:px-3">
                    {head}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {copy.compareRows.map((row) => {
                const Icon = iconMap[row.icon as IconName]
                return (
                  <tr key={row.tool} className="border-t">
                    <td className="px-2 py-4 sm:px-3">
                      <span className="flex items-start gap-2 font-medium leading-6">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#EEF3FF] text-[#2563EB]">
                          <Icon className="size-4" />
                        </span>
                        <span className="min-w-0">{row.service}</span>
                      </span>
                    </td>
                    <td className="px-2 py-4 font-bold sm:px-3" dir="ltr">
                      {row.tool}
                    </td>
                    <td className="px-2 py-4 sm:px-3">
                      <span className="font-extrabold text-[#2563EB]">{row.price}</span>{' '}
                      <span className="text-slate-500">{copy.comparePriceSuffix}</span>
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
          <p className="mt-4 flex items-start gap-2 rounded-xl bg-[#F8FAFF] px-3 py-3 text-xs leading-6 text-slate-500 sm:text-sm">
            <Info className="mt-0.5 size-4 shrink-0 text-[#2563EB]" />
            {copy.compareNote}
          </p>
        </div>
      </div>
    </section>
  )
}

function PricingSection() {
  const { lang } = usePublicLang()
  const copy = getHomeCopy(lang)
  const pricingFeatures = getPricingFeatures(lang)
  const pricingPlans = getPricingPlans(lang)

  return (
    <section id="pricing" className="scroll-mt-24 px-4 py-12 sm:py-16">
      <div className="mx-auto max-w-6xl">
        <div className="text-center">
          <span className="inline-flex rounded-full bg-[#EEF3FF] px-3 py-1 text-sm font-semibold text-[#2563EB]">
            {copy.pricingBadge}
          </span>
          <h2 className="mt-4 text-3xl font-extrabold sm:text-4xl">{copy.pricingTitle}</h2>
          <p className="mt-3 text-slate-600">{copy.pricingSubtitle}</p>
        </div>
        <div className="mt-10 grid gap-4 md:grid-cols-3">
          {pricingPlans.map((plan) => (
            <article
              key={plan.id}
              className={cn(
                'relative flex flex-col rounded-[28px] border bg-white p-5 shadow-sm',
                plan.featured ? 'border-[#2563EB] shadow-[0_12px_40px_rgba(37,99,235,0.12)]' : 'border-slate-100',
              )}
            >
              {plan.badge ? (
                <span className="absolute -top-3 left-1/2 inline-flex -translate-x-1/2 items-center gap-1 rounded-full bg-[#2563EB] px-3 py-1 text-xs font-bold text-white">
                  <Star className="size-3 fill-current" />
                  {plan.badge}
                </span>
              ) : null}
              <h3 className="text-xl font-extrabold">{plan.name}</h3>
              <p className={cn('mt-3 font-extrabold text-[#2563EB]', plan.customPrice ? 'text-2xl' : 'text-4xl')}>
                {plan.customPrice ? plan.price : plan.price}
                {!plan.customPrice ? (
                  <span className="ms-1 text-base font-semibold text-slate-500">{copy.currency}</span>
                ) : null}
              </p>
              <p className="mt-1 text-sm text-slate-500">{plan.period}</p>
              <p className="mt-4 rounded-xl bg-[#F5F8FF] px-3 py-2 text-sm leading-6 text-slate-600">{plan.sales}</p>
              <div className="mt-4 flex items-center justify-between text-sm">
                <span className="text-slate-500">{copy.visitsLabel}</span>
                <span className="font-bold">{plan.visits}</span>
              </div>
              <ul className="mt-4 space-y-2.5 text-sm">
                {pricingFeatures.map((feature, index) => {
                  const on = plan.included[index]
                  return (
                    <li key={feature} className="flex items-start gap-2">
                      <span
                        className={cn(
                          'mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full',
                          on ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-400',
                        )}
                      >
                        {on ? <Check className="size-3.5" /> : <X className="size-3.5" />}
                      </span>
                      <span className={on ? 'text-slate-700' : 'text-slate-400'}>{feature}</span>
                    </li>
                  )
                })}
              </ul>
            </article>
          ))}
        </div>
        <p className="mx-auto mt-8 flex max-w-4xl items-start gap-2 text-sm leading-7 text-slate-500">
          <Info className="mt-0.5 size-4 shrink-0 text-[#2563EB]" />
          {copy.pricingNote}
        </p>
      </div>
    </section>
  )
}

function QuoteSection() {
  const { lang } = usePublicLang()
  const copy = getHomeCopy(lang)

  return (
    <section className="px-4 py-8 sm:py-12">
      <div className="mx-auto flex max-w-5xl flex-col items-center gap-6 rounded-[28px] border border-white bg-white px-6 py-8 shadow-sm sm:flex-row sm:items-center sm:gap-10 sm:px-10">
        <div className="min-w-0 flex-1 text-center sm:text-start">
          <p className="text-lg font-bold">{copy.quoteName}</p>
          <p className="mt-1 text-sm text-[#2563EB]">{copy.quoteRole}</p>
          <p className="mt-1 text-sm text-slate-500">{copy.quoteOrg}</p>
        </div>
        <blockquote className="relative min-w-0 flex-1 text-sm leading-8 text-slate-600 sm:text-base">
          <span className="absolute -top-6 end-0 text-5xl font-serif text-[#2563EB]/20">”</span>
          {copy.quoteText}
        </blockquote>
      </div>
    </section>
  )
}

function FinalCta() {
  const { lang } = usePublicLang()
  const copy = getHomeCopy(lang)

  return (
    <section id="contact" className="scroll-mt-24 px-4 py-12 sm:py-16">
      <div className="relative mx-auto max-w-5xl overflow-hidden rounded-[32px] border border-white bg-white px-6 py-12 text-center shadow-sm sm:px-12">
        <div className="home-hero-dots pointer-events-none absolute bottom-6 start-8 size-24 opacity-60" />
        <div className="home-hero-dots pointer-events-none absolute top-6 end-8 size-24 opacity-60" />
        <h2 className="relative text-2xl font-extrabold leading-[1.55] sm:text-4xl">
          {copy.finalTitleBefore}{' '}
          <span className="text-[#2563EB]">{copy.finalTitleHighlight}</span> {copy.finalTitleAfter}
        </h2>
        <p className="relative mx-auto mt-4 max-w-2xl text-sm leading-8 text-slate-600 sm:text-base">
          {copy.finalBody}
        </p>
        <SallaButton className="relative mt-8">{copy.startWith}</SallaButton>
      </div>
    </section>
  )
}

function Mockup({ src, alt, className }: { src: string; alt: string; className?: string }) {
  return (
    <div className={cn('relative', className)}>
      <div className="absolute -end-4 top-10 -z-10 h-4/5 w-4/5 rounded-[2.5rem] bg-[#DDD6FE]/70 sm:-end-8" />
      <img src={src} alt={alt} className="relative w-full rounded-[24px] object-cover shadow-xl" />
    </div>
  )
}

const primaryBtnClass =
  'inline-flex items-center justify-center gap-2 rounded-full bg-[#2563EB] px-6 py-3 text-sm font-bold text-white shadow-sm transition-colors hover:bg-[#1D4ED8]'

function SallaButton({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <a href={SALLA_APP_URL} target="_blank" rel="noreferrer" className={cn(primaryBtnClass, className)}>
      {children}
      <CtaArrow className="size-4" />
    </a>
  )
}
