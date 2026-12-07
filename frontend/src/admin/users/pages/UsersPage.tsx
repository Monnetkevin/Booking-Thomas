import { useTranslation } from 'react-i18next'
import { useCurrentUser } from '@/admin/auth/useAuth'
import { MANAGEABLE_ROLES, type Role } from '@/admin/auth/types'
import { PageHeader } from '@/admin/components/PageHeader'
import { ErrorState } from '@/components/feedback/ErrorState'
import { Section } from '@/components/ui/Section'
import { Spinner } from '@/components/ui/Spinner'
import { AccountRow } from '../components/AccountRow'
import { InviteAccountForm } from '../components/InviteAccountForm'
import { RoleRightsTable } from '../components/RoleRightsTable'
import { useAccounts } from '../useUsers'
import { userServiceFor } from '../userService'

/**
 * Comptes que le compte connecté gère (le ménage pour l'admin, les admins pour le super admin) :
 * liste, invitation et droits par rôle.
 */
export function UsersPage() {
  const { data: user } = useCurrentUser()
  // L'AdminShell n'affiche la page qu'avec une session : le rôle est connu.
  return user ? <AccountsView role={user.role} /> : null
}

function AccountsView({ role }: { role: Role }) {
  const { t } = useTranslation()
  const service = userServiceFor(role)
  const roles = MANAGEABLE_ROLES[role]
  const accounts = useAccounts(service)

  return (
    <>
      <PageHeader title={t('admin.users.title')} subtitle={t('admin.users.subtitle')} />
      <div className="space-y-5">
        <Section title={t('admin.users.listTitle')}>
          {accounts.isPending ? (
            <Spinner label={t('common.loading')} />
          ) : accounts.isError ? (
            <ErrorState onRetry={() => void accounts.refetch()} />
          ) : (
            <ul className="divide-y divide-border">
              {accounts.data.map((account) => (
                <AccountRow key={account.id} account={account} roles={roles} service={service} />
              ))}
            </ul>
          )}
        </Section>
        {roles[0] && (
          <Section title={t('admin.users.inviteTitle')} description={t('admin.users.inviteHint')}>
            <InviteAccountForm roles={[roles[0], ...roles.slice(1)]} service={service} />
          </Section>
        )}
        <Section title={t('admin.users.rights.title')} description={t('admin.users.rights.description')}>
          <RoleRightsTable />
        </Section>
      </div>
    </>
  )
}
