import { useQuery } from '@tanstack/react-query'
import { Navigate, Route, Routes } from 'react-router-dom'
import { AppLayout } from '@/components/layout/AppLayout'
import { AdminAuditPage } from '@/pages/AdminAuditPage'
import { AdminPaymentsPage } from '@/pages/AdminPaymentsPage'
import { AdminPlansPage } from '@/pages/AdminPlansPage'
import { AdminRulesPage } from '@/pages/AdminRulesPage'
import { AdminSubscriberPage } from '@/pages/AdminSubscriberPage'
import { AdminSubscribersPage } from '@/pages/AdminSubscribersPage'
import { AdminVisitsPage } from '@/pages/AdminVisitsPage'
import { CampaignReportPage } from '@/pages/CampaignPerformancePage'
import { ComingSoonPage, PlatformComingSoonPage } from '@/pages/ComingSoonPage'
import { CustomerJourneyDetailPage, CustomerJourneyIdentityPage, CustomerJourneyPage } from '@/pages/CustomerJourneyPage'
import { EntryLinksPage } from '@/pages/EntryLinksPage'
import { TrackingLinksPage } from '@/pages/TrackingLinksPage'
import { ForgotPasswordPage } from '@/pages/ForgotPasswordPage'
import { FaqPage } from '@/pages/FaqPage'
import { ContactPage } from '@/pages/ContactPage'
import { AboutPage } from '@/pages/AboutPage'
import { LoginPage } from '@/pages/LoginPage'
import { RegisterPage } from '@/pages/RegisterPage'
import { HomePage } from '@/pages/HomePage'
import { PrivacyPolicyPage } from '@/pages/PrivacyPolicyPage'
import { SetPasswordPage } from '@/pages/SetPasswordPage'
import { PublicLayout } from '@/components/layout/PublicLayout'
import { AdPlatformsConnectPage, StoreConnectPage } from '@/pages/TrackingSettingsPage'
import { ProductsPage } from '@/pages/ProductsPage'
import { SallaConnectPage } from '@/pages/SallaConnectPage'
import { ZidConnectPage } from '@/pages/ZidConnectPage'
import { TikTokConnectPage } from '@/pages/TikTokConnectPage'
import { TikTokCampaignReportPage, TikTokCampaignsPage } from '@/pages/TikTokCampaignsPage'
import { NeedStoreGate } from '@/components/NeedStoreGate'
import { api } from '@/lib/api'
import { PublicLangProvider, usePublicLang } from '@/lib/publicLang'
import { getCommonCopy, getSettingsCopy } from '@/lib/i18n/appCopy'

function RequireAuth({ children }: { children: React.ReactNode }) {
  const token = localStorage.getItem('tatabu_token')
  if (!token) return <Navigate to="/login" replace />
  return <>{children}</>
}

export default function App() {
  return (
    <PublicLangProvider>
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/register" element={<RegisterPage />} />
      <Route path="/forgot-password" element={<ForgotPasswordPage />} />
      <Route path="/set-password" element={<SetPasswordPage />} />
      <Route element={<PublicLayout />}>
        <Route path="/" element={<HomePage />} />
        <Route path="/privacy-policy" element={<PrivacyPolicyPage />} />
        <Route path="/about" element={<AboutPage />} />
        <Route path="/faq" element={<FaqPage />} />
        <Route path="/contact" element={<ContactPage />} />
      </Route>
      <Route
        element={
          <RequireAuth>
            <AppLayout />
          </RequireAuth>
        }
      >
        <Route path="orders" element={<NeedStoreGate platform="salla"><CustomerJourneyPage /></NeedStoreGate>} />
        <Route path="orders/identity/:identityId" element={<NeedStoreGate platform="salla"><CustomerJourneyIdentityPage /></NeedStoreGate>} />
        <Route path="orders/:orderId" element={<NeedStoreGate platform="salla"><CustomerJourneyDetailPage /></NeedStoreGate>} />
        <Route path="campaigns" element={<Navigate to="/entry-links" replace />} />
        <Route path="campaigns/report" element={<NeedStoreGate platform="salla"><CampaignReportPage /></NeedStoreGate>} />
        <Route path="entry-links" element={<NeedStoreGate platform="salla"><EntryLinksPage /></NeedStoreGate>} />
        <Route path="tracking-links" element={<NeedStoreGate platform="salla"><TrackingLinksPage /></NeedStoreGate>} />
        <Route path="zid/orders" element={<NeedStoreGate platform="zid"><CustomerJourneyPage /></NeedStoreGate>} />
        <Route path="zid/orders/identity/:identityId" element={<NeedStoreGate platform="zid"><CustomerJourneyIdentityPage /></NeedStoreGate>} />
        <Route path="zid/orders/:orderId" element={<NeedStoreGate platform="zid"><CustomerJourneyDetailPage /></NeedStoreGate>} />
        <Route path="zid/campaigns" element={<Navigate to="/zid/entry-links" replace />} />
        <Route path="zid/campaigns/report" element={<NeedStoreGate platform="zid"><CampaignReportPage /></NeedStoreGate>} />
        <Route path="zid/entry-links" element={<NeedStoreGate platform="zid"><EntryLinksPage /></NeedStoreGate>} />
        <Route path="zid/tracking-links" element={<NeedStoreGate platform="zid"><TrackingLinksPage /></NeedStoreGate>} />
        <Route path="zid/products" element={<NeedStoreGate platform="zid"><ProductsPage /></NeedStoreGate>} />
        <Route path="settings" element={<Navigate to="/settings/store" replace />} />
        <Route path="settings/store" element={<StoreConnectPage />} />
        <Route path="settings/ads" element={<AdPlatformsConnectPage />} />
        <Route path="settings/salla" element={<SallaConnectPage />} />
        <Route path="settings/zid" element={<ZidConnectPage />} />
        <Route path="settings/tiktok" element={<NeedStoreGate><TikTokConnectPage /></NeedStoreGate>} />
        <Route path="tiktok/campaigns" element={<NeedStoreGate><TikTokCampaignsPage /></NeedStoreGate>} />
        <Route path="tiktok/campaigns/report" element={<NeedStoreGate><TikTokCampaignReportPage /></NeedStoreGate>} />
        <Route path="platforms/:id" element={<PlatformComingSoonPage />} />
        <Route path="ad-campaigns" element={<ComingSoonAdCampaigns />} />
        <Route path="offline-sales" element={<ComingSoonOffline />} />
        <Route path="products" element={<NeedStoreGate platform="salla"><ProductsPage /></NeedStoreGate>} />
        <Route path="invalid-clicks" element={<ComingSoonClicks />} />
        <Route path="admin/subscribers" element={<RequireAdmin><AdminSubscribersPage /></RequireAdmin>} />
        <Route path="admin/subscribers/:id" element={<RequireAdmin><AdminSubscriberPage /></RequireAdmin>} />
        <Route path="admin/plans" element={<RequireAdmin><AdminPlansPage /></RequireAdmin>} />
        <Route path="admin/payments" element={<RequireAdmin><AdminPaymentsPage /></RequireAdmin>} />
        <Route path="admin/audit" element={<RequireAdmin><AdminAuditPage /></RequireAdmin>} />
        <Route path="admin/visits" element={<RequireAdmin><AdminVisitsPage /></RequireAdmin>} />
        <Route path="admin/rules" element={<RequireAdmin><AdminRulesPage /></RequireAdmin>} />
      </Route>
    </Routes>
    </PublicLangProvider>
  )
}

function RequireAdmin({ children }: { children: React.ReactNode }) {
  const { lang } = usePublicLang()
  const common = getCommonCopy(lang)
  const me = useQuery({ queryKey: ['me'], queryFn: () => api.me() })
  if (me.isLoading) return <p className="p-6 text-sm text-[var(--color-muted-foreground)]">{common.loading}</p>
  if (!me.data?.user.is_admin) return <Navigate to="/settings/store" replace />
  return <>{children}</>
}

function ComingSoonAdCampaigns() {
  const { lang } = usePublicLang()
  const t = getSettingsCopy(lang)
  return <ComingSoonPage title={t.comingSoonAdCampaignsTitle} description={t.comingSoonAdCampaignsDesc} />
}

function ComingSoonOffline() {
  const { lang } = usePublicLang()
  const t = getSettingsCopy(lang)
  return <ComingSoonPage title={t.comingSoonOfflineTitle} description={t.comingSoonOfflineDesc} />
}

function ComingSoonClicks() {
  const { lang } = usePublicLang()
  const t = getSettingsCopy(lang)
  return <ComingSoonPage title={t.comingSoonClicksTitle} description={t.comingSoonClicksDesc} />
}
