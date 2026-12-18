import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { useCurrentUser } from '@/admin/auth/useAuth'
import { PageHeader } from '@/admin/components/PageHeader'
import { Alert } from '@/components/ui/Alert'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Section } from '@/components/ui/Section'
import { ApiError } from '@/lib/api'
import { CodeForm } from '../components/CodeForm'
import { QrCodeSetup } from '../components/QrCodeSetup'
import { RecoveryCodes } from '../components/RecoveryCodes'
import { useConfirmTwoFactor, useRegenerateRecoveryCodes, useStartTwoFactor } from '../useTwoFactor'

/** Message d'un champ refusé par l'API (code faux, mot de passe faux, trop d'essais). */
function fieldError(error: unknown, field: string): string | undefined {
  return error instanceof ApiError ? (error.fieldErrors[field]?.[0] ?? error.serverMessage) : undefined
}

/**
 * Double authentification du compte connecté : activation (QR code, premier code, codes de
 * secours), puis état et nouveaux codes de secours. Personne ne la désactive soi-même.
 */
export function TwoFactorPage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { data: user } = useCurrentUser()
  const start = useStartTwoFactor()
  const confirm = useConfirmTwoFactor()
  const regenerate = useRegenerateRecoveryCodes()

  if (!user) return null
  const codes = confirm.data ?? regenerate.data

  return (
    <>
      <PageHeader title={t('admin.twoFactor.title')} subtitle={t('admin.twoFactor.subtitle')} />
      <div className="space-y-5">
        {user.two_factor_setup_required && !confirm.isSuccess && <Alert tone="warning">{t('admin.twoFactor.required')}</Alert>}

        {confirm.isSuccess ? (
          <Section title={t('admin.twoFactor.recovery.title')} description={t('admin.twoFactor.recovery.description')}>
            <RecoveryCodes codes={confirm.data} />
            <Button className="mt-5" onClick={() => navigate('/admin', { replace: true })}>
              {t('admin.twoFactor.recovery.done')}
            </Button>
          </Section>
        ) : user.two_factor_enabled ? (
          <Section title={t('admin.twoFactor.status')} description={t('admin.twoFactor.resetByAdmin')}>
            <p className="mb-5">
              <Badge tone="success">{t('admin.twoFactor.enabled')}</Badge>
            </p>
            {codes ? (
              <RecoveryCodes codes={codes} />
            ) : (
              <CodeForm
                kind="password"
                label={t('admin.twoFactor.recovery.password')}
                submitLabel={t('admin.twoFactor.recovery.regenerate')}
                pending={regenerate.isPending}
                error={fieldError(regenerate.error, 'password')}
                onSubmit={(password) => regenerate.mutate(password)}
              />
            )}
          </Section>
        ) : (
          <Section title={t('admin.twoFactor.setup.title')} description={t('admin.twoFactor.setup.description')}>
            {start.data ? (
              <div className="space-y-5">
                <QrCodeSetup setup={start.data} />
                <CodeForm
                  kind="code"
                  label={t('admin.twoFactor.setup.code')}
                  submitLabel={t('admin.twoFactor.setup.confirm')}
                  pending={confirm.isPending}
                  error={fieldError(confirm.error, 'code')}
                  onSubmit={(code) => confirm.mutate(code)}
                />
              </div>
            ) : (
              <CodeForm
                kind="password"
                label={t('admin.twoFactor.recovery.password')}
                submitLabel={t('admin.twoFactor.setup.start')}
                pending={start.isPending}
                error={fieldError(start.error, 'password')}
                onSubmit={(password) => start.mutate(password)}
              />
            )}
          </Section>
        )}
      </div>
    </>
  )
}
