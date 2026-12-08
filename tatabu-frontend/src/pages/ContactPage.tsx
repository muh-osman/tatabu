import { useState, type FormEvent } from 'react'
import { Mail } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input, Label } from '@/components/ui/input'
import { CONTACT_EMAIL, CONTACT_MAILTO } from '@/lib/homeContent'
import { usePublicLang } from '@/lib/publicLang'

const copy = {
  ar: {
    title: 'تواصل معنا',
    subtitle: 'راسلنا لأي استفسار عن تتبع، الربط مع سلة، أو الباقات. نرد عادة خلال يوم عمل.',
    emailLabel: 'البريد',
    name: 'الاسم',
    email: 'بريدك الإلكتروني',
    store: 'اسم المتجر (اختياري)',
    message: 'الرسالة',
    send: 'إرسال الرسالة',
    required: 'الاسم والبريد والرسالة مطلوبة.',
    invalidEmail: 'أدخل بريداً إلكترونياً صحيحاً.',
    opened: 'سيفتح تطبيق البريد لإرسال رسالتك. إن لم يحدث ذلك، راسلنا مباشرة على',
  },
  en: {
    title: 'Contact us',
    subtitle: 'Reach us about Tatabu, Salla linking, or plans. We usually reply within one business day.',
    emailLabel: 'Email',
    name: 'Name',
    email: 'Your email',
    store: 'Store name (optional)',
    message: 'Message',
    send: 'Send message',
    required: 'Name, email, and message are required.',
    invalidEmail: 'Enter a valid email address.',
    opened: 'Your mail app will open to send the message. If it does not, email us at',
  },
} as const

export function ContactPage() {
  const { lang } = usePublicLang()
  const t = copy[lang]
  const isEn = lang === 'en'
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [store, setStore] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [sent, setSent] = useState(false)

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const trimmedName = name.trim()
    const trimmedEmail = email.trim()
    const trimmedMessage = message.trim()

    if (!trimmedName || !trimmedEmail || !trimmedMessage) {
      setError(t.required)
      setSent(false)
      return
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmedEmail)) {
      setError(t.invalidEmail)
      setSent(false)
      return
    }

    const subject = encodeURIComponent(isEn ? `Tatabu contact — ${trimmedName}` : `تواصل تتبع — ${trimmedName}`)
    const body = encodeURIComponent(
      [
        `${isEn ? 'Name' : 'الاسم'}: ${trimmedName}`,
        `${isEn ? 'Email' : 'البريد'}: ${trimmedEmail}`,
        store.trim() ? `${isEn ? 'Store' : 'المتجر'}: ${store.trim()}` : null,
        '',
        trimmedMessage,
      ]
        .filter(Boolean)
        .join('\n'),
    )
    window.location.href = `${CONTACT_MAILTO}?subject=${subject}&body=${body}`
    setError('')
    setSent(true)
  }

  return (
    <article className={`min-w-0 space-y-6 ${isEn ? 'text-left' : ''}`}>
      <header className="space-y-2">
        <h1 className="text-2xl font-bold sm:text-3xl">{t.title}</h1>
        <p className="text-sm leading-7 text-[var(--color-muted-foreground)]">{t.subtitle}</p>
      </header>

      <a
        href={CONTACT_MAILTO}
        className="flex items-center gap-3 rounded-xl border bg-white px-4 py-3 text-sm hover:border-[var(--color-primary)]"
      >
        <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[var(--color-muted)] text-[var(--color-primary)]">
          <Mail className="size-5" />
        </span>
        <span>
          <span className="block text-xs text-[var(--color-muted-foreground)]">{t.emailLabel}</span>
          <span className="font-semibold" dir="ltr">
            {CONTACT_EMAIL}
          </span>
        </span>
      </a>

      <form onSubmit={handleSubmit} className="space-y-4 rounded-xl border bg-white p-4 sm:p-5">
        <div className="space-y-2">
          <Label htmlFor="contact-name">{t.name}</Label>
          <Input id="contact-name" value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" />
        </div>
        <div className="space-y-2">
          <Label htmlFor="contact-email">{t.email}</Label>
          <Input
            id="contact-email"
            type="email"
            dir="ltr"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            autoComplete="email"
          />
        </div>
        <div className="space-y-2">
          <Label htmlFor="contact-store">{t.store}</Label>
          <Input id="contact-store" value={store} onChange={(e) => setStore(e.target.value)} />
        </div>
        <div className="space-y-2">
          <Label htmlFor="contact-message">{t.message}</Label>
          <textarea
            id="contact-message"
            value={message}
            onChange={(e) => setMessage(e.target.value)}
            rows={6}
            className="flex w-full rounded-md border border-[var(--color-input)] bg-transparent px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-ring)]"
          />
        </div>
        {error ? <p className="text-sm text-rose-600">{error}</p> : null}
        {sent ? (
          <p className="text-sm text-[var(--color-muted-foreground)]">
            {t.opened}{' '}
            <a className="font-semibold text-[var(--color-primary)] hover:underline" href={CONTACT_MAILTO} dir="ltr">
              {CONTACT_EMAIL}
            </a>
          </p>
        ) : null}
        <Button type="submit">{t.send}</Button>
      </form>
    </article>
  )
}
