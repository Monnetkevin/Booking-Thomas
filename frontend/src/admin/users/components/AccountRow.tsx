import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import type { Role } from '@/admin/auth/types'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/ConfirmDialog'
import { Select } from '@/components/ui/Select'
import { ApiError } from '@/lib/api'
import { formatDateTime } from '@/lib/dates'
import type { Account } from '../types'
import type { UserService } from '../userService'
import { useResetTwoFactor, useSendPasswordReset, useSetAccountActive, useSetAccountRole } from '../useUsers'

interface AccountRowProps {
  account: Account
  /** Rôles que le compte connecté peut attribuer : le choix n'apparaît qu'à partir de deux. */
  roles: readonly Role[]
  service: UserService
}

/** Un compte : rôle, état, dernière connexion, activation et réinitialisation du mot de passe. */
export function AccountRow({ account, roles, service }: AccountRowProps) {
  const { t } = useTranslation()
  const [confirming, setConfirming] = useState<'deactivate' | 'twoFactor' | null>(null)
  const setActive = useSetAccountActive(service)
  const reset = useSendPasswordReset(service)
  const setRole = useSetAccountRole(service)
  const resetTwoFactor = useResetTwoFactor(service)
  const roleLabelId = `role-${account.id}`
  const error = [setActive.error, setRole.error, resetTwoFactor.error].find((value) => value instanceof ApiError && value.serverMessage) as ApiError | undefined

  const toggle = () =>
    setActive.mutate({ id: account.id, active: !account.is_active }, { onSettled: () => setConfirming(null) })

  return (
    <li className="flex flex-wrap items-center justify-between gap-3 py-4">
      <div className="min-w-0">
        <p className="flex flex-wrap items-center gap-2 font-semibold">
          {account.name}
          <Badge tone={account.role === 'housekeeping' ? 'neutral' : 'accent'}>{t(`admin.users.roles.${account.role}`)}</Badge>
          {!account.is_active && <Badge tone="warning">{t('admin.users.inactive')}</Badge>}
          <Badge tone={account.two_factor_enabled ? 'success' : 'neutral'}>
            {account.two_factor_enabled ? t('admin.users.twoFactorOn') : t('admin.users.twoFactorOff')}
          </Badge>
          {account.is_self && <span className="text-sm font-normal text-muted">{t('admin.users.you')}</span>}
        </p>
        <p className="truncate text-sm text-muted">{account.email}</p>
        <p className="text-xs text-muted">
          {account.last_login_at ? t('admin.users.lastLogin', { when: formatDateTime(account.last_login_at) }) : t('admin.users.neverLoggedIn')}
        </p>
        {error && (
          <p className="mt-1 text-sm text-danger" role="alert">
            {error.serverMessage}
          </p>
        )}
        {reset.isSuccess && (
          <p className="mt-1 text-sm text-success" role="status">
            {t('admin.users.resetSent', { email: account.email })}
          </p>
        )}
      </div>
      {(account.can_manage || account.can_reset_two_factor) && (
        <div className="flex flex-wrap items-center gap-2">
          {roles.length > 1 && (
            <>
              <span id={roleLabelId} className="sr-only">
                {t('admin.users.changeRole', { name: account.name })}
              </span>
              <Select
                aria-labelledby={roleLabelId}
                className="w-44"
                value={account.role}
                disabled={setRole.isPending}
                options={roles.map((value) => ({ value, label: t(`admin.users.roles.${value}`) }))}
                onChange={(value) => value !== account.role && setRole.mutate({ id: account.id, role: value as Role })}
              />
            </>
          )}
          {account.can_reset_two_factor && account.two_factor_enabled && (
            <Button variant="ghost" onClick={() => setConfirming('twoFactor')} loading={resetTwoFactor.isPending}>
              {t('admin.users.resetTwoFactor')}
            </Button>
          )}
          {account.can_manage && (
            <>
              <Button variant="ghost" onClick={() => reset.mutate(account.id)} loading={reset.isPending} disabled={!account.is_active}>
                {t('admin.users.sendReset')}
              </Button>
              <Button variant="secondary" onClick={() => (account.is_active ? setConfirming('deactivate') : toggle())} loading={setActive.isPending}>
                {account.is_active ? t('admin.users.deactivate') : t('admin.users.activate')}
              </Button>
            </>
          )}
        </div>
      )}
      <ConfirmDialog
        open={confirming === 'twoFactor'}
        title={t('admin.users.resetTwoFactorTitle', { name: account.name })}
        confirmLabel={t('admin.users.resetTwoFactor')}
        cancelLabel={t('admin.common.cancel')}
        tone="danger"
        pending={resetTwoFactor.isPending}
        onCancel={() => setConfirming(null)}
        onConfirm={() => resetTwoFactor.mutate(account.id, { onSettled: () => setConfirming(null) })}
      >
        {t('admin.users.resetTwoFactorConfirm')}
      </ConfirmDialog>
      <ConfirmDialog
        open={confirming === 'deactivate'}
        title={t('admin.users.deactivateTitle', { name: account.name })}
        confirmLabel={t('admin.users.deactivate')}
        cancelLabel={t('admin.common.cancel')}
        tone="danger"
        pending={setActive.isPending}
        onCancel={() => setConfirming(null)}
        onConfirm={toggle}
      >
        {t('admin.users.deactivateConfirm')}
      </ConfirmDialog>
    </li>
  )
}
