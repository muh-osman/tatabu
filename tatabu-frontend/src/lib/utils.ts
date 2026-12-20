import { clsx, type ClassValue } from 'clsx'
import { twMerge } from 'tailwind-merge'
import type { PublicLang } from '@/lib/publicLang'

const LATIN_AR = 'ar-SA-u-nu-latn'

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs))
}

export const urlCellClass = 'dir-ltr max-w-xl text-left break-all whitespace-normal'

export const fitContentCellClass = 'w-fit max-w-max whitespace-nowrap'

export const urlCellFitClass = 'dir-ltr w-fit max-w-max whitespace-nowrap text-left'

export function formatDate(value?: string | null) {
  if (!value) return '—'
  return new Intl.DateTimeFormat(LATIN_AR, {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(value))
}

export function formatDateYmd(value?: string | null) {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}/${month}/${day}`
}

export function formatTime(value?: string | null) {
  if (!value) return '—'
  return new Intl.DateTimeFormat(LATIN_AR, {
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  }).format(new Date(value))
}

export function formatClockDuration(seconds?: number | null) {
  if (seconds == null) return '—'
  const total = Math.max(0, Math.round(seconds))
  const minutes = Math.floor(total / 60)
  const rest = total % 60
  return `${minutes}:${String(rest).padStart(2, '0')}`
}

export function formatJourneyLength(seconds?: number | null, lang: PublicLang = 'ar') {
  if (seconds == null) return '—'
  const en = lang === 'en'
  const total = Math.max(0, Math.floor(seconds))
  const days = Math.floor(total / 86400)
  const hours = Math.floor((total % 86400) / 3600)

  if (days >= 1) {
    const dayText = journeyDayPhrase(days, en, hours >= 1)
    if (hours >= 1) {
      const hourText = journeyHourPhrase(hours, en)
      return en ? `${dayText} and ${hourText}` : `${dayText} و ${hourText}`
    }
    return dayText
  }

  const wholeHours = Math.floor(total / 3600)
  if (wholeHours >= 1) return journeyHourPhrase(wholeHours, en)

  const minutes = Math.floor(total / 60)
  if (minutes >= 3) return en ? `${formatNumber(minutes)} min` : `${formatNumber(minutes)} دقيقة`
  if (minutes === 2) return en ? '2 min' : 'دقيقتان'
  if (minutes === 1) return en ? '1 min' : 'دقيقة واحدة'

  return en ? 'Under a minute' : 'أقل من دقيقة'
}

function journeyDayPhrase(days: number, en: boolean, combined: boolean) {
  if (en) return days === 1 ? '1 day' : `${formatNumber(days)} days`
  if (days === 1) return combined ? 'يوم' : 'يوم واحد'
  if (days === 2) return 'يومان'
  if (days <= 10) return `${formatNumber(days)} أيام`
  return `${formatNumber(days)} يوماً`
}

function journeyHourPhrase(hours: number, en: boolean) {
  if (en) return hours === 1 ? '1 hour' : `${formatNumber(hours)} hours`
  if (hours === 1) return 'ساعة واحدة'
  if (hours === 2) return 'ساعتان'
  if (hours <= 10) return `${formatNumber(hours)} ساعات`
  return `${formatNumber(hours)} ساعة`
}

type SpanUnit = 'day' | 'hour' | 'minute' | 'second'

function spokenUnit(count: number, unit: SpanUnit, lang: PublicLang, leading: boolean) {
  if (lang === 'en') {
    const forms = {
      day: ['day', 'days'],
      hour: ['hour', 'hours'],
      minute: ['minute', 'minutes'],
      second: ['second', 'seconds'],
    } as const
    const [one, many] = forms[unit]
    return `${formatNumber(count)} ${count === 1 ? one : many}`
  }

  const forms = {
    day: { one: 'يوم واحد', short: 'يوم', two: 'يومان', few: 'أيام', many: 'يوماً' },
    hour: { one: 'ساعة واحدة', short: 'ساعة', two: 'ساعتان', few: 'ساعات', many: 'ساعة' },
    minute: { one: 'دقيقة واحدة', short: 'دقيقة', two: 'دقيقتان', few: 'دقائق', many: 'دقيقة' },
    second: { one: 'ثانية واحدة', short: 'ثانية', two: 'ثانيتان', few: 'ثوانٍ', many: 'ثانية' },
  } as const
  const form = forms[unit]
  if (count === 1) return leading ? form.short : form.one
  if (count === 2) return form.two
  const text = formatNumber(count)
  if (count <= 10) return `${text} ${form.few}`
  return `${text} ${form.many}`
}

function joinSpoken(parts: string[], lang: PublicLang) {
  if (parts.length === 0) return lang === 'en' ? 'less than a minute' : 'أقل من دقيقة'
  if (parts.length === 1) return parts[0]
  return lang === 'en' ? `${parts[0]} and ${parts[1]}` : `${parts[0]} و ${parts[1]}`
}

export function formatVisitSpan(seconds?: number | null, lang: PublicLang = 'ar') {
  if (seconds == null) return '—'
  const total = Math.max(0, Math.round(seconds))
  if (total <= 0) return lang === 'en' ? 'Under a second' : 'أقل من ثانية'

  const pieces: Array<[SpanUnit, number]> = [
    ['day', Math.floor(total / 86400)],
    ['hour', Math.floor((total % 86400) / 3600)],
    ['minute', Math.floor((total % 3600) / 60)],
    ['second', total % 60],
  ]
  const present = pieces.filter(([, count]) => count > 0).slice(0, 2)
  return joinSpoken(
    present.map(([unit, count], index) => spokenUnit(count, unit, lang, index === 0 && present.length > 1)),
    lang,
  )
}

export function formatGapLength(seconds?: number | null, lang: PublicLang = 'ar') {
  if (seconds == null) return '—'
  const total = Math.max(0, Math.round(seconds))
  const days = Math.floor(total / 86400)
  const hours = Math.floor((total % 86400) / 3600)
  const minutes = Math.floor((total % 3600) / 60)
  const parts: Array<[SpanUnit, number]> = []

  if (days > 0) {
    parts.push(['day', days])
    if (hours > 0) parts.push(['hour', hours])
  } else if (hours > 0) {
    parts.push(['hour', hours])
    if (minutes > 0) parts.push(['minute', minutes])
  } else if (minutes > 0) {
    parts.push(['minute', minutes])
  } else {
    return lang === 'en' ? 'less than a minute' : 'أقل من دقيقة'
  }

  return joinSpoken(
    parts.map(([unit, count], index) => spokenUnit(count, unit, lang, index === 0 && parts.length > 1)),
    lang,
  )
}

export function formatVisitDate(value?: string | null, lang: PublicLang = 'ar') {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat(lang === 'en' ? 'en-US' : LATIN_AR, {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date)
}

export function formatVisitAgo(value?: string | null, lang: PublicLang = 'ar') {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  const en = lang === 'en'
  const days = calendarDaysBeforeToday(date)
  if (days <= 0) return en ? 'Today' : 'اليوم'
  if (days === 1) return en ? 'Yesterday' : 'أمس'
  if (en) return days === 2 ? '2 days ago' : `${formatNumber(days)} days ago`
  if (days === 2) return 'قبل يومين'
  if (days <= 10) return `قبل ${formatNumber(days)} أيام`
  return `قبل ${formatNumber(days)} يوماً`
}

function calendarDaysBeforeToday(date: Date) {
  const start = new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime()
  const today = new Date()
  const todayStart = new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime()
  return Math.round((todayStart - start) / 86400000)
}

export function formatVisitClock(value?: string | null, lang: PublicLang = 'ar') {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  const hours = date.getHours()
  const minutes = date.getMinutes()
  const hour12 = hours % 12 || 12
  const clock = `${String(hour12).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`
  if (lang === 'en') return `${clock} ${hours >= 12 ? 'PM' : 'AM'}`
  return `${clock} ${hours >= 12 ? 'م' : 'ص'}`
}

export function pagePath(url?: string | null) {
  if (!url) return '—'
  try {
    const parsed = new URL(url)
    return `${parsed.pathname}${parsed.search}${parsed.hash}` || '/'
  } catch {
    return url
  }
}

export function pageTitle(url?: string | null, lang: PublicLang = 'ar') {
  const en = lang === 'en'
  if (!url) return en ? 'Page' : 'صفحة'
  const hay = url.toLowerCase()
  if (/thank|success|complete|order-complete|thanks/.test(hay)) return en ? 'Thank-you page' : 'صفحة الشكر'
  if (/checkout|payment/.test(hay)) return en ? 'Checkout page' : 'صفحة الدفع'
  if (/\/cart(\/|$|\?)|\/cart/.test(hay)) return en ? 'Cart page' : 'صفحة السلة'
  if (/review/.test(hay)) return en ? 'Reviews page' : 'صفحة التقييمات'
  if (/product|\/products\/|\/p\//.test(hay)) return en ? 'Product page' : 'صفحة المنتج'
  return en ? 'Page' : 'صفحة'
}

export function formatNumber(value?: number | null) {
  if (value == null) return '—'
  return new Intl.NumberFormat(LATIN_AR).format(value)
}

export function formatMoneyAmount(value?: number | string | null) {
  if (value == null || value === '') return '—'
  const amount = Number(value)
  if (!Number.isFinite(amount)) return '—'
  return new Intl.NumberFormat(LATIN_AR, {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  }).format(amount)
}

export function formatCurrency(value?: number | string | null) {
  if (value == null) return '—'
  const amount = Number(value)
  if (!Number.isFinite(amount)) return '—'
  return new Intl.NumberFormat(LATIN_AR, {
    style: 'currency',
    currency: 'SAR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  }).format(amount)
}

export function formatPercent(value?: number | null, digits?: number) {
  if (value == null || Number.isNaN(value)) return '—'
  if (digits == null) return `${formatNumber(value)}%`
  return `${new Intl.NumberFormat(LATIN_AR, {
    maximumFractionDigits: digits,
    minimumFractionDigits: 0,
  }).format(value)}%`
}

export function displayUrl(url?: string | null) {
  if (!url) return '—'
  return url
}

export function formatProductAgo(value?: string | null, lang: PublicLang = 'ar') {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  const en = lang === 'en'
  const minutes = Math.max(0, Math.floor((Date.now() - date.getTime()) / 60000))
  if (minutes < 60) return en ? 'Less than an hour' : 'أقل من ساعة'
  const hours = Math.floor(minutes / 60)
  if (hours < 24) {
    if (hours === 1) return en ? '1 hour ago' : 'قبل ساعة'
    if (hours === 2) return en ? '2 hours ago' : 'قبل ساعتين'
    return en ? `${formatNumber(hours)} hours ago` : `قبل ${formatNumber(hours)} ساعات`
  }
  const days = Math.floor(hours / 24)
  if (days === 1) return en ? '1 day ago' : 'قبل يوم'
  if (days === 2) return en ? '2 days ago' : 'قبل يومين'
  if (days <= 10) return en ? `${formatNumber(days)} days ago` : `قبل ${formatNumber(days)} أيام`
  return en ? `${formatNumber(days)} days ago` : `قبل ${formatNumber(days)} يوماً`
}

export function formatProductPrice(value: number | null, currency: string | null) {
  if (value == null) return '—'
  const amount = formatMoneyAmount(value)
  if (!currency || currency === 'SAR') return `${amount} ر.س`
  return `${amount} ${currency}`
}

export function formatRelativeAgo(value?: string | null, lang: PublicLang = 'ar') {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  const en = lang === 'en'
  const minutes = Math.max(0, Math.floor((Date.now() - date.getTime()) / 60000))
  if (minutes < 1) return en ? 'Just now' : 'الآن'
  if (minutes === 1) return en ? '1 min ago' : 'قبل دقيقة'
  if (minutes < 60) return en ? `${formatNumber(minutes)} min ago` : `قبل ${formatNumber(minutes)} دقيقة`
  const hours = Math.floor(minutes / 60)
  if (hours === 1) return en ? '1 hour ago' : 'قبل ساعة'
  if (hours === 2) return en ? '2 hours ago' : 'قبل ساعتين'
  if (hours < 24) return en ? `${formatNumber(hours)} hours ago` : `قبل ${formatNumber(hours)} ساعات`
  const days = Math.floor(hours / 24)
  if (days === 1) return en ? 'Yesterday' : 'أمس'
  if (days === 2) return en ? '2 days ago' : 'قبل يومين'
  return en ? `${formatNumber(days)} days ago` : `قبل ${formatNumber(days)} يوم`
}

export function formatRelativeDays(value?: string | null, lang: PublicLang = 'ar') {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  const en = lang === 'en'
  const days = Math.floor((Date.now() - date.getTime()) / 86400000)
  if (days <= 0) return en ? 'Today' : 'اليوم'
  if (days === 1) return en ? '1 day ago' : 'منذ يوم'
  if (days === 2) return en ? '2 days ago' : 'منذ يومين'
  return en ? `${formatNumber(days)} days ago` : `منذ ${formatNumber(days)} يوم`
}

export function formatLcpSeconds(value?: number | null, lang: PublicLang = 'ar') {
  if (value == null) return '—'
  return lang === 'en' ? `${value.toFixed(1)}s` : `${value.toFixed(1)} ثانية`
}

export function lcpBadgeClass(rating?: 'good' | 'needs_improvement' | 'poor' | null) {
  if (rating === 'good') return 'bg-green-100 text-green-800'
  if (rating === 'needs_improvement') return 'bg-orange-100 text-orange-800'
  if (rating === 'poor') return 'bg-red-100 text-red-800'
  return 'bg-gray-100 text-gray-600'
}
