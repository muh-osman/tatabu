import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { cn } from '@/lib/utils'

/** v2 resets older Arabic-default preference stored under tatabu_public_lang */
const STORAGE_KEY = 'tatabu_public_lang_v2'
const LEGACY_STORAGE_KEY = 'tatabu_public_lang'

export type PublicLang = 'ar' | 'en'

type PublicLangContextValue = {
  lang: PublicLang
  setLang: (lang: PublicLang) => void
}

const PublicLangContext = createContext<PublicLangContextValue | null>(null)

function readStoredLang(): PublicLang {
  try {
    localStorage.removeItem(LEGACY_STORAGE_KEY)
    const stored = localStorage.getItem(STORAGE_KEY)
    if (stored === 'ar' || stored === 'en') return stored
    return 'en'
  } catch {
    return 'en'
  }
}

function applyDocumentLang(lang: PublicLang) {
  document.documentElement.lang = lang
  document.documentElement.dir = lang === 'en' ? 'ltr' : 'rtl'
}

export function PublicLangProvider({ children }: { children: ReactNode }) {
  const [lang, setLangState] = useState<PublicLang>(readStoredLang)

  useEffect(() => {
    applyDocumentLang(lang)
  }, [lang])

  function setLang(next: PublicLang) {
    setLangState(next)
    try {
      localStorage.setItem(STORAGE_KEY, next)
    } catch {
      /* ignore quota / private mode */
    }
  }

  return <PublicLangContext.Provider value={{ lang, setLang }}>{children}</PublicLangContext.Provider>
}

export function usePublicLang() {
  const ctx = useContext(PublicLangContext)
  if (!ctx) throw new Error('usePublicLang must be used within PublicLangProvider')
  return ctx
}

export function PublicLangToggle({ className }: { className?: string }) {
  const { lang, setLang } = usePublicLang()

  return (
    <div
      className={cn(
        'inline-flex rounded-lg border border-[var(--color-border)] bg-white p-0.5 text-xs font-semibold',
        className,
      )}
      role="group"
      aria-label={lang === 'ar' ? 'تبديل اللغة' : 'Language'}
    >
      <button
        type="button"
        onClick={() => setLang('ar')}
        className={cn(
          'rounded-md px-2.5 py-1 transition-colors cursor-pointer',
          lang === 'ar'
            ? 'bg-[var(--color-primary)] text-[var(--color-primary-foreground)]'
            : 'text-[var(--color-muted-foreground)] hover:bg-[var(--color-muted)]',
        )}
      >
        عربي
      </button>
      <button
        type="button"
        onClick={() => setLang('en')}
        className={cn(
          'rounded-md px-2.5 py-1 transition-colors cursor-pointer',
          lang === 'en'
            ? 'bg-[var(--color-primary)] text-[var(--color-primary-foreground)]'
            : 'text-[var(--color-muted-foreground)] hover:bg-[var(--color-muted)]',
        )}
      >
        EN
      </button>
    </div>
  )
}
