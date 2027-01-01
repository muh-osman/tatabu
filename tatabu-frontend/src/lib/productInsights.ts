import type { ProductInsightRules, ProductPerformanceRow } from '@/lib/api'

export const CARD_ORDER = [
  'count', 'categories', 'empty', 'out', 'hidden', 'noview', 'lowconv', 'cart',
  'up', 'visup', 'down', 'high', 'smallhigh', 'weak', 'bounce',
] as const

export const METRIC_CARDS = new Set(['count', 'categories'])

export const CARD_KINDS: Record<(typeof CARD_ORDER)[number], 'metric' | 'alert' | 'growth' | 'decline' | 'performance' | 'opportunity' | 'behavior'> = {
  count: 'metric',
  categories: 'metric',
  empty: 'alert',
  out: 'alert',
  hidden: 'alert',
  noview: 'alert',
  lowconv: 'alert',
  cart: 'alert',
  up: 'growth',
  visup: 'growth',
  down: 'decline',
  high: 'performance',
  smallhigh: 'opportunity',
  weak: 'decline',
  bounce: 'behavior',
}

export const DEFAULT_COLUMNS = [
  'price', 'add_to_cart', 'buyers', 'sales', 'conversion_rate', 'quantity_sold', 'sold_window',
  'published', 'inventory_quantity', 'last_view_at', 'last_purchase_at',
  'unique_visitors', 'bounce_rate', 'engaged_rate', 'add_to_cart_rate',
]

export const COLUMN_KEYS = [...DEFAULT_COLUMNS]

export const SORT_KEYS = [
  'unique_visitors', 'add_to_cart', 'buyers', 'conversion_rate', 'sales', 'quantity_sold',
  'add_to_cart_rate', 'last_view_at', 'last_purchase_at', 'price',
  'inventory_quantity', 'sold_window', 'engaged_rate', 'bounce_rate',
] as const

export type SortKey = (typeof SORT_KEYS)[number]

export const SOLD_DAYS = [1, 7, 30, 60, 90, 360] as const

export const RULE_KEYS = [
  'interest', 'interestDays', 'low', 'dead', 'noview', 'changeDays', 'growth', 'decline', 'minQty',
  'minVisits', 'visitGrowth', 'visitDecline', 'behaviorDays', 'noSales', 'noCart', 'cart', 'highConv',
  'highMin', 'smallMin', 'smallMax', 'lowConv', 'lowMin', 'cartRate', 'cartConv', 'bounce', 'bounceMin',
] as const

export const RULE_BOUNDS: Record<(typeof RULE_KEYS)[number], [number, number]> = {
  interest: [3, 50],
  interestDays: [1, 180],
  low: [1, 10],
  dead: [1, 180],
  noview: [1, 180],
  changeDays: [1, 180],
  growth: [1, 1000],
  decline: [1, 100],
  minQty: [1, 1000],
  minVisits: [1, 10000],
  visitGrowth: [1, 1000],
  visitDecline: [1, 100],
  behaviorDays: [1, 180],
  noSales: [1, 10000],
  noCart: [1, 10000],
  cart: [1, 10000],
  highConv: [1, 100],
  highMin: [1, 10000],
  smallMin: [1, 10000],
  smallMax: [1, 10000],
  lowConv: [0, 100],
  lowMin: [1, 10000],
  cartRate: [1, 100],
  cartConv: [0, 100],
  bounce: [1, 100],
  bounceMin: [1, 10000],
}

export const DEFAULT_RULES: ProductInsightRules = {
  interest: 3,
  interestDays: 30,
  low: 3,
  dead: 60,
  noview: 30,
  changeDays: 30,
  growth: 30,
  decline: 30,
  minQty: 5,
  minVisits: 30,
  visitGrowth: 30,
  visitDecline: 30,
  behaviorDays: 30,
  noSales: 30,
  noCart: 30,
  cart: 5,
  highConv: 5,
  highMin: 100,
  smallMin: 30,
  smallMax: 99,
  lowConv: 1,
  lowMin: 100,
  cartRate: 15,
  cartConv: 2,
  bounce: 70,
  bounceMin: 50,
}

export function applyProductFilters(
  rows: ProductPerformanceRow[],
  search: string,
  _stock: 'all' | 'in' | 'out' = 'all',
  categoryId: number | null = null,
) {
  const query = search.trim().toLowerCase()
  return rows.filter((row) => {
    if (query) {
      const haystack = [row.name, row.sku, row.url, ...(row.category_names ?? [])].filter(Boolean).join(' ').toLowerCase()
      if (!haystack.includes(query)) return false
    }
    if (categoryId != null && !(row.category_ids ?? []).includes(categoryId)) return false
    return true
  })
}

export function rowsForCard(
  rows: ProductPerformanceRow[],
  card: string,
  availability?: Record<string, { ready: boolean }>,
) {
  if (card && availability?.[card] && !availability[card].ready) return []
  if (!card || card === 'categories') return rows
  if (card === 'count') return rows.filter((row) => row.published)
  return rows.filter((row) => row.matches.includes(card))
}

export function cardValue(
  card: string,
  rows: ProductPerformanceRow[],
  categoryCount: number,
  availability?: Record<string, { ready: boolean }>,
): number | null {
  if (availability?.[card] && !availability[card].ready) return null
  if (card === 'categories') return categoryCount
  if (card === 'count') return rows.filter((row) => row.published).length
  return rows.filter((row) => row.matches.includes(card)).length
}

export function categoryNames(rows: ProductPerformanceRow[]) {
  return [...new Set(rows.flatMap((row) => row.category_names?.length ? row.category_names : (row.category_name ? [row.category_name] : [])))].sort()
}

export function sortProducts(rows: ProductPerformanceRow[], key: SortKey, direction: number) {
  return [...rows].sort((a, b) => {
    const left = sortValue(a, key)
    const right = sortValue(b, key)
    if (left == null && right == null) return 0
    if (left == null) return 1
    if (right == null) return -1
    if (left === right) return 0
    return left > right ? direction : -direction
  })
}

function sortValue(row: ProductPerformanceRow, key: SortKey): number | null {
  if (key === 'last_view_at' || key === 'last_purchase_at') {
    const value = row[key]
    return value ? new Date(value).getTime() : null
  }
  if (key === 'inventory_quantity') {
    return row.inventory_infinite ? Number.MAX_SAFE_INTEGER : row.inventory_quantity
  }
  const value = row[key]
  return typeof value === 'number' ? value : null
}

export function shortProductName(name: string, limit = 30) {
  const trimmed = name.trim()
  if (trimmed.length <= limit) return trimmed
  return `${trimmed.slice(0, limit)}...`
}
