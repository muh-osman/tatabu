import { useState } from 'react'
import { Link, Outlet, useLocation } from 'react-router-dom'
import { Menu, X } from 'lucide-react'
import { BrandLogo } from '@/components/BrandLogo'
import { Button } from '@/components/ui/button'
import { hasAuthToken } from '@/lib/api'
import { CONTACT_PATH, FOOTER_ATTRIBUTION, getHomeCopy } from '@/lib/homeContent'
import { PublicLangToggle, usePublicLang } from '@/lib/publicLang'
import { cn } from '@/lib/utils'

function PublicShell() {
  const { lang } = usePublicLang()
  const location = useLocation()
  const isEn = lang === 'en'
  const isHome = location.pathname === '/'
  const loggedIn = hasAuthToken()

  if (isHome) {
    return <HomeShell loggedIn={loggedIn} />
  }

  const shellWidth = 'max-w-3xl'

  return (
    <div
      className="min-h-screen bg-[var(--color-muted)]/30"
      dir={isEn ? 'ltr' : 'rtl'}
      lang={isEn ? 'en' : 'ar'}
    >
      <header className="border-b bg-white">
        <div className={cn('mx-auto flex items-center justify-between gap-3 px-4 py-4', shellWidth)}>
          <Link to="/" className="flex items-center gap-3">
            <BrandLogo imageClassName="size-10" />
          </Link>
          <div className="flex items-center gap-2 sm:gap-3">
            <PublicLangToggle />
            {loggedIn ? (
              <Button size="sm" asChild>
                <Link to="/orders">{isEn ? 'Dashboard' : 'لوحة التحكم'}</Link>
              </Button>
            ) : (
              <>
                <Button variant="ghost" size="sm" asChild>
                  <Link to="/login">{isEn ? 'Sign in' : 'تسجيل الدخول'}</Link>
                </Button>
                <Button size="sm" asChild>
                  <Link to="/register">{isEn ? 'Create account' : 'إنشاء حساب'}</Link>
                </Button>
              </>
            )}
          </div>
        </div>
      </header>

      <main className={cn('mx-auto min-w-0 px-4 py-8 sm:py-10', shellWidth)}>
        <Outlet />
      </main>

      <footer className="border-t bg-white">
        <div className={cn('mx-auto space-y-3 px-4 py-5', shellWidth)}>
          <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm text-[var(--color-muted-foreground)]">
            <Link to="/" className="hover:text-[var(--color-foreground)] hover:underline">
              {isEn ? 'Home' : 'الرئيسية'}
            </Link>
            <Link to="/about" className="hover:text-[var(--color-foreground)] hover:underline">
              {isEn ? 'About Us' : 'من نحن'}
            </Link>
            <Link to="/privacy-policy" className="hover:text-[var(--color-foreground)] hover:underline">
              {isEn ? 'Privacy Policy' : 'سياسة الخصوصية'}
            </Link>
            <Link to="/faq" className="hover:text-[var(--color-foreground)] hover:underline">
              {isEn ? 'FAQ' : 'الأسئلة الشائعة'}
            </Link>
            <Link to="/contact" className="hover:text-[var(--color-foreground)] hover:underline">
              {isEn ? 'Contact' : 'تواصل معنا'}
            </Link>
            {loggedIn ? (
              <Link to="/orders" className="hover:text-[var(--color-foreground)] hover:underline">
                {isEn ? 'Dashboard' : 'لوحة التحكم'}
              </Link>
            ) : (
              <Link to="/login" className="hover:text-[var(--color-foreground)] hover:underline">
                {isEn ? 'Sign in' : 'تسجيل الدخول'}
              </Link>
            )}
          </div>
          <p className="text-center text-xs leading-5 text-[var(--color-muted-foreground)]" dir="ltr">
            {FOOTER_ATTRIBUTION}
          </p>
        </div>
      </footer>
    </div>
  )
}

function HomeShell({ loggedIn }: { loggedIn: boolean }) {
  const { lang } = usePublicLang()
  const copy = getHomeCopy(lang)
  const isEn = lang === 'en'
  const [open, setOpen] = useState(false)

  const nav = [
    { label: copy.navHome, to: '/' },
    { label: copy.navFeatures, to: '/#features' },
    { label: copy.navPricing, to: '/#pricing' },
    { label: copy.navContact, to: CONTACT_PATH },
  ]

  return (
    <div
      className="min-h-screen bg-[#F5F8FF] text-[#0F172A]"
      dir={isEn ? 'ltr' : 'rtl'}
      lang={isEn ? 'en' : 'ar'}
    >
      <header className="sticky top-0 z-50 border-b border-slate-100 bg-white/90 backdrop-blur">
        <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3">
          <Link to="/" className="flex items-center gap-2">
            <BrandLogo imageClassName="size-10" />
          </Link>
          <nav className="hidden items-center gap-6 text-sm font-semibold text-slate-600 md:flex">
            {nav.map((item) => (
              <Link key={item.label} to={item.to} className="hover:text-[#2563EB]">
                {item.label}
              </Link>
            ))}
          </nav>
          <div className="flex items-center gap-2">
            <PublicLangToggle className="hidden sm:inline-flex" />
            {loggedIn ? (
              <Button size="sm" asChild className="hidden sm:inline-flex">
                <Link to="/orders">{copy.dashboard}</Link>
              </Button>
            ) : (
              <Link
                to="/login"
                className="hidden text-sm font-semibold text-slate-600 hover:text-[#2563EB] sm:inline"
              >
                {copy.signIn}
              </Link>
            )}
            <button
              type="button"
              className="inline-flex size-10 items-center justify-center rounded-lg border border-slate-200 bg-white md:hidden"
              onClick={() => setOpen((value) => !value)}
              aria-label={open ? (isEn ? 'Close menu' : 'إغلاق القائمة') : isEn ? 'Open menu' : 'فتح القائمة'}
            >
              {open ? <X className="size-5" /> : <Menu className="size-5" />}
            </button>
          </div>
        </div>
        {open ? (
          <div className="border-t border-slate-100 bg-white px-4 py-4 md:hidden">
            <div className="mb-3">
              <PublicLangToggle />
            </div>
            <nav className="flex flex-col gap-3 text-sm font-semibold">
              {nav.map((item) => (
                <Link key={item.label} to={item.to} onClick={() => setOpen(false)}>
                  {item.label}
                </Link>
              ))}
              {loggedIn ? (
                <Link to="/orders" onClick={() => setOpen(false)}>
                  {copy.dashboard}
                </Link>
              ) : (
                <Link to="/login" onClick={() => setOpen(false)}>
                  {copy.signIn}
                </Link>
              )}
            </nav>
          </div>
        ) : null}
      </header>

      <main className="min-w-0">
        <Outlet />
      </main>

      <footer className="border-t border-slate-100 bg-white">
        <div className="mx-auto max-w-6xl space-y-3 px-4 py-6">
          <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm text-slate-500">
            <Link to="/" className="hover:text-[#0F172A]">
              {copy.navHome}
            </Link>
            <Link to="/#features" className="hover:text-[#0F172A]">
              {copy.navFeatures}
            </Link>
            <Link to="/#pricing" className="hover:text-[#0F172A]">
              {copy.navPricing}
            </Link>
            <Link to={CONTACT_PATH} className="hover:text-[#0F172A]">
              {copy.navContact}
            </Link>
            <Link to="/about" className="hover:text-[#0F172A]">
              {copy.about}
            </Link>
            <Link to="/privacy-policy" className="hover:text-[#0F172A]">
              {copy.privacy}
            </Link>
            <Link to="/faq" className="hover:text-[#0F172A]">
              {copy.faq}
            </Link>
            {loggedIn ? (
              <Link to="/orders" className="hover:text-[#0F172A]">
                {copy.dashboard}
              </Link>
            ) : (
              <Link to="/login" className="hover:text-[#0F172A]">
                {copy.signIn}
              </Link>
            )}
          </div>
          <p className="text-center text-xs leading-5 text-slate-400" dir="ltr">
            {FOOTER_ATTRIBUTION}
          </p>
        </div>
      </footer>
    </div>
  )
}

export function PublicLayout() {
  return <PublicShell />
}
