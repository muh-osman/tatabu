import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useMemo, useState, type ReactNode } from 'react'
import { ChevronDown, ClipboardCheck, CreditCard, LogOut, Link2, Megaphone, Package, Route, ScrollText, Settings2, Shield, ShieldAlert, ShoppingBag, SlidersHorizontal, Store as StoreIcon, Users, type LucideIcon } from 'lucide-react'
import { BrandLogo } from '@/components/BrandLogo'
import { IntegrationLogo } from '@/components/integrations/IntegrationLogos'
import { api, clearAuth, getSallaStoreId, getZidStoreId, pickSallaStore, pickZidStore, setStoreId, setZidStoreId, type Store } from '@/lib/api'
import { adPlatformIntegrations, findIntegration, storeIntegrations } from '@/lib/integrations'
import { getIntegrationCopy, getLayoutCopy } from '@/lib/i18n/appCopy'
import { PublicLangToggle, usePublicLang } from '@/lib/publicLang'
import { Button } from '@/components/ui/button'
import { Label, Select } from '@/components/ui/input'
import { cn } from '@/lib/utils'

type NavSectionId = string

type NavItem = {
  to: string
  label: string
  icon?: LucideIcon
  prefixMatch?: boolean
  extraActivePrefixes?: string[]
  comingSoon?: boolean
}

function isSallaPath(pathname: string) {
  return (
    pathname.startsWith('/orders') ||
    pathname.startsWith('/campaigns') ||
    pathname.startsWith('/entry-links') ||
    pathname.startsWith('/ad-campaigns') ||
    pathname.startsWith('/offline-sales') ||
    pathname.startsWith('/products') ||
    pathname.startsWith('/invalid-clicks')
  )
}

function isZidPath(pathname: string) {
  return pathname === '/zid' || pathname.startsWith('/zid/')
}

function isTikTokPath(pathname: string) {
  return pathname.startsWith('/tiktok')
}

function isSettingsPath(pathname: string) {
  return pathname.startsWith('/settings')
}

function isAdminPath(pathname: string) {
  return pathname.startsWith('/admin')
}

function groupForPath(pathname: string): NavSectionId | null {
  if (isAdminPath(pathname)) return 'admin'
  if (isSettingsPath(pathname)) return 'settings'
  if (isZidPath(pathname)) return 'zid'
  if (isSallaPath(pathname)) return 'salla'
  if (isTikTokPath(pathname)) return 'tiktok'

  const platformId = pathname.startsWith('/platforms/') ? pathname.slice('/platforms/'.length).split('/')[0] : null
  return findIntegration(platformId ?? undefined)?.id ?? null
}

export function AppLayout() {
  const navigate = useNavigate()
  const location = useLocation()
  const queryClient = useQueryClient()
  const { lang } = usePublicLang()
  const t = getLayoutCopy(lang)
  const integrationCopy = getIntegrationCopy(lang)
  const isEn = lang === 'en'
  const [activeSallaStoreId, setActiveSallaStoreId] = useState(getSallaStoreId() ?? '')
  const [activeZidStoreId, setActiveZidStoreId] = useState(getZidStoreId() ?? '')
  const [openSection, setOpenSection] = useState<NavSectionId | null>(() => groupForPath(location.pathname))

  const sallaLinks: NavItem[] = useMemo(
    () => [
      { to: '/orders', label: t.customerJourney, icon: Route, prefixMatch: true },
      { to: '/entry-links', label: t.visits, icon: Link2, extraActivePrefixes: ['/campaigns/report'] },
      { to: '/products', label: t.productPerformance, icon: ShoppingBag },
      { to: '/ad-campaigns', label: t.adCampaigns, icon: Megaphone, comingSoon: true },
      { to: '/offline-sales', label: t.offlineSales, icon: StoreIcon, comingSoon: true },
      { to: '/invalid-clicks', label: t.invalidClicks, icon: ShieldAlert, comingSoon: true },
    ],
    [t],
  )

  const zidLinks: NavItem[] = useMemo(
    () => [
      { to: '/zid/orders', label: t.customerJourney, icon: Route, prefixMatch: true },
      { to: '/zid/entry-links', label: t.visits, icon: Link2, extraActivePrefixes: ['/zid/campaigns/report'] },
      { to: '/zid/products', label: t.productPerformance, icon: ShoppingBag },
    ],
    [t],
  )

  const tiktokLinks: NavItem[] = useMemo(
    () => [{ to: '/tiktok/campaigns', label: t.campaignPerformance, icon: Megaphone, prefixMatch: true }],
    [t],
  )

  const settingsLinks: NavItem[] = useMemo(
    () => [
      { to: '/settings/store', label: t.connectStore, icon: StoreIcon, extraActivePrefixes: ['/settings/salla', '/settings/zid'] },
      { to: '/settings/ads', label: t.connectAds, icon: Megaphone, extraActivePrefixes: ['/settings/tiktok'] },
    ],
    [t],
  )

  const adminLinks: NavItem[] = useMemo(
    () => [
      { to: '/admin/subscribers', label: t.adminSubscribers, icon: Users, prefixMatch: true },
      { to: '/admin/plans', label: t.adminPlans, icon: Package },
      { to: '/admin/payments', label: t.adminPayments, icon: CreditCard },
      { to: '/admin/audit', label: t.adminAudit, icon: ScrollText },
      { to: '/admin/visits', label: t.adminVisits, icon: ClipboardCheck },
      { to: '/admin/rules', label: t.adminRules, icon: SlidersHorizontal },
    ],
    [t],
  )

  const meQuery = useQuery({
    queryKey: ['me'],
    queryFn: () => api.me(),
  })

  const stores = meQuery.data?.user.stores ?? []
  const sallaStores = stores.filter((store) => store.platform !== 'zid')
  const zidStores = stores.filter((store) => store.platform === 'zid')
  const isAdmin = Boolean(meQuery.data?.user.is_admin)
  const currentGroup = groupForPath(location.pathname)
  const connectedServices = useMemo(() => {
    const ready = [
      ...adPlatformIntegrations.filter((item) => item.id === 'tiktok' && !item.comingSoon),
      ...storeIntegrations.filter((item) => item.id !== 'salla' && item.id !== 'zid' && !item.comingSoon),
      ...adPlatformIntegrations.filter((item) => item.id !== 'tiktok' && !item.comingSoon),
    ]
    return ready.map((item) => {
      const copy = integrationCopy[item.id] ?? { title: item.title, description: item.description }
      const links: NavItem[] =
        item.id === 'tiktok'
          ? tiktokLinks
          : [{ to: item.navHref, label: copy.title, prefixMatch: true }]
      return { id: item.id, title: copy.title, links }
    })
  }, [integrationCopy, tiktokLinks])

  useEffect(() => {
    const known = meQuery.data?.user.stores
    if (!known) return

    const savedSalla = getSallaStoreId()
    const savedSallaStore = known.find((store) => String(store.id) === savedSalla)
    if (savedSallaStore?.platform === 'zid') {
      if (!getZidStoreId()) setZidStoreId(savedSallaStore.id)
      localStorage.removeItem('tatabu_store_id')
    }

    const sallaId = getSallaStoreId()
    const sallaMatch = known.some((store) => store.platform !== 'zid' && String(store.id) === sallaId)
    if (sallaMatch) {
      setActiveSallaStoreId(sallaId ?? '')
    } else {
      const next = pickSallaStore(known)
      if (next) setStoreId(next.id)
      setActiveSallaStoreId(next ? String(next.id) : '')
    }

    const zidId = getZidStoreId()
    const zidMatch = known.some((store) => store.platform === 'zid' && String(store.id) === zidId)
    if (zidMatch) {
      setActiveZidStoreId(zidId ?? '')
    } else {
      const next = pickZidStore(known)
      if (next) setZidStoreId(next.id)
      setActiveZidStoreId(next ? String(next.id) : '')
    }
  }, [meQuery.data])

  useEffect(() => {
    const group = groupForPath(location.pathname)
    if (group) setOpenSection(group)
  }, [location.pathname])

  function toggleSection(id: NavSectionId) {
    setOpenSection((current) => (current === id ? null : id))
  }

  function handleSallaStoreChange(storeId: string) {
    setStoreId(Number(storeId))
    setActiveSallaStoreId(storeId)
    queryClient.invalidateQueries()
  }

  function handleZidStoreChange(storeId: string) {
    setZidStoreId(Number(storeId))
    setActiveZidStoreId(storeId)
    queryClient.invalidateQueries()
  }

  async function handleLogout() {
    try {
      await api.logout()
    } finally {
      clearAuth()
      navigate('/login')
    }
  }

  return (
    <div
      className="flex min-h-dvh flex-col bg-[var(--color-muted)]/30 md:h-dvh"
      dir={isEn ? 'ltr' : 'rtl'}
      lang={isEn ? 'en' : 'ar'}
    >
      <header className="shrink-0 border-b bg-white">
        <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-3 py-3 sm:px-4">
          <div className="flex min-w-0 items-center gap-3">
            <BrandLogo showText={false} imageClassName="size-9 sm:size-10" />
            <p className="hidden text-sm text-[var(--color-muted-foreground)] md:block">{t.tagline}</p>
            {isAdmin ? (
              <span className="rounded-full bg-[var(--color-primary)]/10 px-2 py-0.5 text-xs font-semibold text-[var(--color-primary)]">
                {t.admin}
              </span>
            ) : null}
          </div>
          <div className="flex items-center gap-2">
            <PublicLangToggle />
            <Button variant="outline" size="sm" className="shrink-0" onClick={handleLogout}>
              <LogOut className="size-4" />
              <span className="hidden sm:inline">{t.logout}</span>
            </Button>
          </div>
        </div>
      </header>

      <div className="mx-auto grid min-h-0 w-full max-w-7xl flex-1 grid-cols-1 gap-4 px-3 py-4 sm:px-4 md:grid-cols-[260px_minmax(0,1fr)] md:overflow-hidden lg:grid-cols-[280px_minmax(0,1fr)]">
        <aside className="flex min-h-0 flex-col rounded-xl border bg-white p-2 sm:p-3">
          <nav className="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto">
            <NavGroup
              title={t.salla}
              logo={<IntegrationLogo id="salla" />}
              open={openSection === 'salla'}
              active={currentGroup === 'salla'}
              onToggle={() => toggleSection('salla')}
            >
              {sallaStores.length > 0 && (
                <StoreSelect
                  id="salla-store-select"
                  label={t.store}
                  value={activeSallaStoreId}
                  stores={sallaStores}
                  onChange={handleSallaStoreChange}
                />
              )}
              {sallaLinks.map((link) => (
                <SidebarLink key={link.to} item={link} nested comingSoonLabel={t.comingSoon} />
              ))}
            </NavGroup>

            <NavGroup
              title={t.zid}
              logo={<IntegrationLogo id="zid" />}
              open={openSection === 'zid'}
              active={currentGroup === 'zid'}
              onToggle={() => toggleSection('zid')}
            >
              {zidStores.length > 0 && (
                <StoreSelect
                  id="zid-store-select"
                  label={t.store}
                  value={activeZidStoreId}
                  stores={zidStores}
                  onChange={handleZidStoreChange}
                />
              )}
              {zidLinks.map((link) => (
                <SidebarLink key={link.to} item={link} nested comingSoonLabel={t.comingSoon} />
              ))}
            </NavGroup>

            {connectedServices.map((service) => (
              <NavGroup
                key={service.id}
                title={service.title}
                logo={<IntegrationLogo id={service.id} />}
                open={openSection === service.id}
                active={currentGroup === service.id}
                onToggle={() => toggleSection(service.id)}
              >
                {service.links.map((link) => (
                  <SidebarLink key={link.to} item={link} nested comingSoonLabel={t.comingSoon} />
                ))}
              </NavGroup>
            ))}

            <div className="mt-auto border-t pt-2">
              <NavGroup
                title={t.trackingSettings}
                logo={<Settings2 className="size-5 shrink-0" />}
                open={openSection === 'settings'}
                active={currentGroup === 'settings'}
                onToggle={() => toggleSection('settings')}
              >
                {settingsLinks.map((item) => (
                  <SidebarLink key={item.to} item={item} nested comingSoonLabel={t.comingSoon} />
                ))}
              </NavGroup>
              {isAdmin ? (
                <div className="mt-2">
                  <NavGroup
                    title={t.adminPanel}
                    logo={<Shield className="size-5 shrink-0" />}
                    open={openSection === 'admin'}
                    active={currentGroup === 'admin'}
                    onToggle={() => toggleSection('admin')}
                  >
                    {adminLinks.map((item) => (
                      <SidebarLink key={item.to} item={item} nested comingSoonLabel={t.comingSoon} />
                    ))}
                  </NavGroup>
                </div>
              ) : null}
            </div>
          </nav>
        </aside>

        {/* Outer ltr keeps the scrollbar on the right; inner dir follows UI language.
            End padding keeps the bar off the content (pe is the scrollbar side while dir=ltr). */}
        <main className="min-w-0 md:min-h-0 md:overflow-y-auto md:pe-4 lg:pe-5" dir="ltr">
          <div dir={isEn ? 'ltr' : 'rtl'}>
            <Outlet />
          </div>
        </main>
      </div>
    </div>
  )
}

function StoreSelect({
  id,
  label,
  value,
  stores,
  onChange,
}: {
  id: string
  label: string
  value: string
  stores: Store[]
  onChange: (storeId: string) => void
}) {
  return (
    <div className="mb-1 space-y-1 px-1 pb-1">
      <Label htmlFor={id} className="block text-xs text-[var(--color-muted-foreground)]">
        {label}
      </Label>
      <Select
        id={id}
        value={value}
        onChange={(event) => onChange(event.target.value)}
        className="h-8 cursor-pointer px-2 py-1 text-sm"
      >
        {stores.map((store) => (
          <option key={store.id} value={store.id}>
            {store.name}
          </option>
        ))}
      </Select>
    </div>
  )
}

function NavGroup({
  title,
  logo,
  open,
  active,
  onToggle,
  children,
}: {
  title: string
  logo: ReactNode
  open: boolean
  active: boolean
  onToggle: () => void
  children?: ReactNode
}) {
  return (
    <div>
      <button
        type="button"
        onClick={onToggle}
        className={cn(
          'flex w-full cursor-pointer items-center gap-2 rounded-lg bg-[var(--color-muted)] px-3 py-2 text-sm transition-colors',
          active && 'font-semibold',
        )}
        aria-expanded={open}
      >
        {logo}
        <span className="min-w-0 flex-1 text-start">{title}</span>
        <ChevronDown className={cn('size-4 shrink-0 transition-transform duration-200 ease-out', open && 'rotate-180')} />
      </button>
      <div
        className={cn(
          'grid transition-[grid-template-rows,opacity] duration-200 ease-out motion-reduce:transition-none',
          open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
        )}
      >
        <div className="min-h-0 overflow-hidden" inert={!open}>
          {children ? <div className="mt-1 flex flex-col gap-1 border-s ms-4 ps-2">{children}</div> : null}
        </div>
      </div>
    </div>
  )
}

function SidebarLink({
  item,
  nested = false,
  comingSoonLabel,
}: {
  item: NavItem
  nested?: boolean
  comingSoonLabel: string
}) {
  const location = useLocation()
  const Icon = item.icon
  const extraActive = item.extraActivePrefixes?.some((prefix) => location.pathname.startsWith(prefix)) ?? false
  const pathActive = item.prefixMatch
    ? location.pathname === item.to || location.pathname.startsWith(`${item.to}/`)
    : location.pathname === item.to
  const active = pathActive || extraActive

  return (
    <NavLink
      to={item.to}
      end={!item.prefixMatch}
      className={cn(
        'flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition-colors',
        nested && 'py-1.5',
        active ? 'bg-[var(--color-primary)] text-white' : 'hover:bg-[var(--color-muted)]',
      )}
    >
      {Icon && <Icon className="size-4 shrink-0" />}
      <span className="min-w-0">{item.label}</span>
      {item.comingSoon && (
        <span
          className={cn(
            'ms-auto shrink-0 rounded px-1.5 py-0.5 text-[11px] font-semibold',
            active ? 'bg-white/20 text-white' : 'bg-rose-50 text-rose-700',
          )}
        >
          {comingSoonLabel}
        </span>
      )}
    </NavLink>
  )
}
