import '@/admin/i18n'
import { useTranslation } from 'react-i18next'
import { Navigate, useLocation, useNavigate } from 'react-router'
import { loginPath } from '@/admin/auth/redirect'
import { useCurrentUser, useLogout } from '@/admin/auth/useAuth'
import { AdminLayout } from '@/admin/AdminLayout'
import { AccountMenu } from '@/admin/components/AccountMenu'
import { SyncStatus } from '@/admin/components/SyncStatus'
import { navigationFor, redirectFor } from '@/admin/navigation'
import { AlertsButton } from '@/admin/notifications/components/AlertsButton'
import { useUnreadCount } from '@/admin/notifications/useNotifications'
import { alertParts } from '@/admin/overview/alertSummary'
import { useOverview } from '@/admin/overview/useOverview'
import { SearchPalette } from '@/admin/search/components/SearchPalette'
import { ErrorState } from '@/components/feedback/ErrorState'
import { FullPageSpinner } from '@/components/feedback/FullPageSpinner'

/**
 * Garde du back-office : sans session, renvoie vers la connexion en mémorisant la page
 * demandée. L'API reste seule juge des droits (middleware role:) ; ceci n'est qu'un confort.
 */
export function AdminShell() {
  const { t } = useTranslation()
  const location = useLocation()
  const navigate = useNavigate()
  const { data: user, isPending, isError, refetch } = useCurrentUser()
  const logout = useLogout()
  // Tant que la double authentification exigée n'est pas activée, l'API refuse tout le reste.
  const ready = user !== null && user !== undefined && !user.two_factor_setup_required
  const staff = ready && user.role === 'admin'
  const overview = useOverview(staff)
  // Le ménage n'a pas le bouton « Alertes » : ses non lues s'affichent sur l'entrée Notifications.
  const unread = useUnreadCount(ready && user.role === 'housekeeping')

  if (isPending) return <FullPageSpinner />
  if (isError) return <ErrorState fullPage onRetry={() => void refetch()} />
  if (!user) return <Navigate to={loginPath(location.pathname + location.search)} replace />

  // Chacun est ramené à ses pages (le ménage : son planning), ou à l'activation de la double authentification.
  const target = redirectFor(location.pathname, user)
  if (target) return <Navigate to={target} replace />
  const navigation = user.two_factor_setup_required ? [] : navigationFor(user.role)

  const handleLogout = () =>
    logout.mutate(undefined, { onSettled: () => navigate('/admin/connexion', { replace: true }) })

  const counts = overview.data
  const summary = alertParts(counts)
    .map((part) => t(`admin.alerts.${part.key}`, { count: part.count }))
    .join(' · ')

  return (
    <AdminLayout
      navigation={navigation}
      search={staff ? <SearchPalette pages={navigation.map((item) => ({ to: item.to, label: t(item.labelKey) }))} /> : undefined}
      badges={{
        ...(counts && { conflicts: counts.conflicts, failingFeeds: counts.failing_feeds, unreadMessages: counts.unread_messages, pendingReviews: counts.pending_reviews }),
        unreadNotifications: unread.data ?? 0,
      }}
      account={<AccountMenu user={user} items={navigation.filter((item) => item.group === 'account')} onLogout={handleLogout} />}
      alerts={staff ? (collapsed) => <AlertsButton summary={summary || null} collapsed={collapsed} /> : undefined}
      footer={staff && counts ? <SyncStatus lastSyncAt={counts.last_sync_at} failing={counts.failing_feeds > 0} /> : undefined}
    />
  )
}
