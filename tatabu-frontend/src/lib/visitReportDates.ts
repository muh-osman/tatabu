export const ANALYTICS_TIMEZONE = 'Asia/Riyadh'
export const ALL_TIME_FROM = '2000-01-01'

export function analyticsToday(now = new Date()): string {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: ANALYTICS_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(now)

  const year = parts.find((part) => part.type === 'year')?.value ?? '1970'
  const month = parts.find((part) => part.type === 'month')?.value ?? '01'
  const day = parts.find((part) => part.type === 'day')?.value ?? '01'

  return `${year}-${month}-${day}`
}

export function addCalendarDays(ymd: string, days: number): string {
  const [year, month, day] = ymd.split('-').map(Number)
  return new Date(Date.UTC(year, month - 1, day + days)).toISOString().slice(0, 10)
}

export function startOfMonth(ymd: string): string {
  return `${ymd.slice(0, 8)}01`
}

export function endOfMonth(ymd: string): string {
  const [year, month] = ymd.split('-').map(Number)
  const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate()
  return `${ymd.slice(0, 8)}${String(lastDay).padStart(2, '0')}`
}

function addCalendarMonths(ymd: string, months: number): string {
  const [year, month, day] = ymd.split('-').map(Number)
  const shifted = new Date(Date.UTC(year, month - 1 + months, 1))
  const lastDay = new Date(Date.UTC(shifted.getUTCFullYear(), shifted.getUTCMonth() + 1, 0)).getUTCDate()
  const clampedDay = Math.min(day, lastDay)
  return `${shifted.getUTCFullYear()}-${String(shifted.getUTCMonth() + 1).padStart(2, '0')}-${String(clampedDay).padStart(2, '0')}`
}

export function getVisitRange(preset: string, from: string, to: string, now = new Date()) {
  const today = analyticsToday(now)

  if (preset === 'today') {
    return { from: today, to: today }
  }
  if (preset === 'yesterday') {
    const day = addCalendarDays(today, -1)
    return { from: day, to: day }
  }
  if (preset === 'month') {
    return { from: startOfMonth(today), to: today }
  }
  if (preset === 'last_month') {
    const last = addCalendarMonths(today, -1)
    return { from: startOfMonth(last), to: endOfMonth(last) }
  }
  if (preset === '30days') {
    return { from: addCalendarDays(today, -29), to: today }
  }
  if (preset === 'all') {
    return { from: ALL_TIME_FROM, to: today }
  }
  return { from, to }
}
