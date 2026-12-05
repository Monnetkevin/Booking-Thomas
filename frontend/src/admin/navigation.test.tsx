import { describe, expect, it } from 'vitest'
import { adminNavigation, canVisit, navigationFor, redirectFor, sidebarGroups, type AdminNavItem } from './navigation'

const items: AdminNavItem[] = [
  { to: '/admin', labelKey: 'admin.nav.dashboard', icon: null, roles: ['admin'], group: 'pilotage' },
  { to: '/admin/menage', labelKey: 'admin.nav.dashboard', icon: null, roles: ['admin', 'housekeeping'], group: 'suivi' },
]

describe('navigation du back-office', () => {
  it('montre au ménage le nombre de notifications non lues sur son entrée Notifications', () => {
    const entry = navigationFor('housekeeping', adminNavigation).find((item) => item.to === '/admin/notifications')
    expect(entry?.badge).toBe('unreadNotifications')
  })

  it('montre à chaque rôle ses seules entrées', () => {
    expect(navigationFor('admin', items).map((item) => item.to)).toEqual(['/admin', '/admin/menage'])
    expect(navigationFor('housekeeping', items).map((item) => item.to)).toEqual(['/admin/menage'])
  })

  it('ramène le ménage à ses seules pages, l’administrateur va partout', () => {
    expect(canVisit('/admin/menage', 'housekeeping', items)).toBe(true)
    expect(canVisit('/admin/menage/demain', 'housekeeping', items)).toBe(true)
    expect(canVisit('/admin', 'housekeeping', items)).toBe(false)
    expect(canVisit('/admin/menage-autre', 'housekeeping', items)).toBe(false)
    expect(canVisit('/admin/appartements', 'admin', items)).toBe(true)
  })

  it('ne laisse au ménage aucune page de gestion', () => {
    const pages = navigationFor('housekeeping').map((item) => item.to)
    expect(pages).not.toContain('/admin/reservations')
    expect(pages).not.toContain('/admin/revenus-plateformes')
    expect(canVisit('/admin/reservations/BT-1', 'housekeeping')).toBe(false)
    expect(canVisit('/admin/reglages', 'housekeeping')).toBe(false)
  })

  it('range les entrées par groupe du menu, sans le menu du compte', () => {
    const groups = sidebarGroups(navigationFor('admin'))
    expect(groups.map((entry) => entry.group)).toEqual(['pilotage', 'catalogue', 'suivi'])
    expect(groups.flatMap((entry) => entry.items).some((item) => item.group === 'account')).toBe(false)
    expect(sidebarGroups(navigationFor('housekeeping')).map((entry) => entry.group)).toEqual(['pilotage', 'suivi'])
  })

  it('donne au ménage son planning (sa page d’arrivée) et ses notifications, la gestion des comptes au seul administrateur', () => {
    expect(navigationFor('housekeeping').map((item) => item.to)).toEqual(['/admin/menage', '/admin/notifications', '/admin/notifications/preferences', '/admin/double-authentification'])
    expect(navigationFor('admin').map((item) => item.to)).toContain('/admin/utilisateurs')
  })

  it('ne donne au super admin que l’espace sécurité, et le ferme à l’administrateur', () => {
    expect(navigationFor('superadmin').map((item) => item.to)).toEqual(['/admin/securite', '/admin/securite/journal', '/admin/securite/connexions', '/admin/securite/erreurs', '/admin/double-authentification'])
    expect(canVisit('/admin/securite/journal', 'superadmin')).toBe(true)
    expect(canVisit('/admin', 'superadmin')).toBe(false)
    expect(canVisit('/admin/reservations', 'superadmin')).toBe(false)
    expect(canVisit('/admin/notifications', 'superadmin')).toBe(false)
    expect(canVisit('/admin/securite', 'admin')).toBe(false)
    expect(canVisit('/admin/securite/erreurs', 'admin')).toBe(false)
    expect(canVisit('/admin/securite', 'housekeeping')).toBe(false)
    expect(navigationFor('admin').map((item) => item.to)).not.toContain('/admin/securite/journal')
  })

  it('n’ouvre que l’activation de la double authentification tant qu’elle est exigée', () => {
    const pending = { role: 'admin' as const, two_factor_setup_required: true }
    expect(redirectFor('/admin/reservations', pending)).toBe('/admin/double-authentification')
    expect(redirectFor('/admin/double-authentification', pending)).toBeNull()
    expect(redirectFor('/admin/reservations', { role: 'admin', two_factor_setup_required: false })).toBeNull()
    expect(redirectFor('/admin', { role: 'housekeeping', two_factor_setup_required: false })).toBe('/admin/menage')
    expect(redirectFor('/admin/double-authentification', { role: 'superadmin', two_factor_setup_required: false })).toBeNull()
  })
})
