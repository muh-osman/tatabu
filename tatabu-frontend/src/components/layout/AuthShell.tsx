import type { ReactNode } from 'react'
import { PublicLangToggle, usePublicLang } from '@/lib/publicLang'

export function AuthShell({ children }: { children: ReactNode }) {
  const { lang } = usePublicLang()
  const isEn = lang === 'en'

  return (
    <div
      className="relative flex min-h-screen items-center justify-center bg-[var(--color-muted)]/40 p-4"
      dir={isEn ? 'ltr' : 'rtl'}
      lang={isEn ? 'en' : 'ar'}
    >
      <div className="absolute end-4 top-4">
        <PublicLangToggle />
      </div>
      {children}
    </div>
  )
}
