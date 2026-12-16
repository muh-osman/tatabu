import type { ProductInsightRules, ProductPerformanceRow } from '@/lib/api'

export const CARD_ORDER = [
  'count', 'qty', 'sales', 'inventory', 'categories',
  'out', 'low', 'up', 'down', 'dead', 'hidden', 'nosale', 'noview', 'lowconv', 'cart', 'photo', 'title', 'desc', 'cost',
  'high', 'smallhigh', 'weak', 'nocart', 'cartweak', 'bounce', 'visup', 'visdown', 'empty',
] as const

export const METRIC_CARDS = new Set(['count', 'qty', 'sales', 'inventory', 'categories'])

export const DEFAULT_COLUMNS = [
  'published', 'last_view_at', 'last_purchase_at', 'price', 'inventory_quantity', 'sold_window',
]

export const COLUMN_KEYS = [
  ...DEFAULT_COLUMNS,
  'unique_visitors', 'visits', 'add_to_cart', 'add_to_cart_rate', 'buyers', 'quantity_sold',
  'conversion_rate', 'sales', 'revenue_per_visitor', 'bounce_rate', 'engaged_rate', 'trend',
  'prior_quantity', 'recent_quantity', 'cost', 'cost_value', 'retail_value', 'cover_days', 'category_name',
]

export const SORT_KEYS = [
  'unique_visitors', 'add_to_cart', 'buyers', 'conversion_rate', 'sales', 'quantity_sold',
  'add_to_cart_rate', 'revenue_per_visitor', 'last_view_at', 'last_purchase_at', 'price',
  'inventory_quantity', 'sold_window', 'trend',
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

const CARDS_KEY = 'tatabu.products.cards'
const COLUMNS_KEY = 'tatabu.products.columns'

export function loadCardOrder(): string[] {
  return mergeKnown(readList(CARDS_KEY), [...CARD_ORDER])
}

export function saveCardOrder(order: string[]) {
  localStorage.setItem(CARDS_KEY, JSON.stringify(order))
}

export function loadColumns(): string[] {
  const stored = readList(COLUMNS_KEY)
  const known = stored.filter((key) => COLUMN_KEYS.includes(key))
  return known.length > 0 ? known : [...DEFAULT_COLUMNS]
}

export function saveColumns(columns: string[]) {
  localStorage.setItem(COLUMNS_KEY, JSON.stringify(columns))
}

export function applyProductFilters(
  rows: ProductPerformanceRow[],
  search: string,
  stock: 'all' | 'in' | 'out',
  category: string,
) {
  const query = search.trim().toLowerCase()
  return rows.filter((row) => {
    if (query) {
      const haystack = [row.name, row.sku, row.url].filter(Boolean).join(' ').toLowerCase()
      if (!haystack.includes(query)) return false
    }
    if (stock === 'in' && !inStock(row)) return false
    if (stock === 'out' && !outOfStock(row)) return false
    if (category && (row.category_name ?? '') !== category) return false
    return true
  })
}

export function rowsForCard(rows: ProductPerformanceRow[], card: string) {
  if (!card || card === 'categories') return rows
  return rows.filter((row) => row.matches.includes(card))
}

export function cardValue(card: string, rows: ProductPerformanceRow[], categoryCount: number): number | null {
  if (card === 'categories') return categoryCount
  const matched = rows.filter((row) => row.matches.includes(card))
  if (card === 'qty') return matched.reduce((sum, row) => sum + row.quantity_sold, 0)
  if (card === 'sales') return matched.reduce((sum, row) => sum + row.sales, 0)
  if (card === 'inventory') {
    const finite = matched.filter((row) => row.inventory_quantity != null)
    if (finite.length === 0) return null
    return finite.reduce((sum, row) => sum + (row.inventory_quantity ?? 0), 0)
  }
  if (card === 'count') return matched.length
  return matched.length
}

export function categoryNames(rows: ProductPerformanceRow[]) {
  return [...new Set(rows.map((row) => row.category_name).filter((name): name is string => Boolean(name)))].sort()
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

function inStock(row: ProductPerformanceRow) {
  return row.inventory_infinite || (row.inventory_quantity != null && row.inventory_quantity > 0)
}

function outOfStock(row: ProductPerformanceRow) {
  return !row.inventory_infinite && row.inventory_quantity === 0
}

function readList(key: string): string[] {
  try {
    const parsed = JSON.parse(localStorage.getItem(key) ?? '')
    return Array.isArray(parsed) ? parsed.filter((item) => typeof item === 'string') : []
  } catch {
    return []
  }
}

function mergeKnown(stored: string[], known: string[]) {
  const order = stored.filter((key) => known.includes(key))
  return [...order, ...known.filter((key) => !order.includes(key))]
}
