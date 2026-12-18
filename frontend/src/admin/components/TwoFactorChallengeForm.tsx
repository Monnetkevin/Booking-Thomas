import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import type { TwoFactorChallengeInput } from '@/admin/auth/types'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Checkbox, TextField } from '@/components/ui/Field'

interface TwoFactorChallengeFormProps {
  onSubmit: (input: TwoFactorChallengeInput) => void
  onCancel: () => void
  pending: boolean
  /** « Se souvenir de cet appareil » proposé (jamais au super admin). */
  rememberDeviceAllowed: boolean
  codeError?: string
  generalError?: string
}

/** Second facteur de la connexion : code de l'application ou code de secours. Saisie et affichage seulement. */
export function TwoFactorChallengeForm({ onSubmit, onCancel, pending, rememberDeviceAllowed, codeError, generalError }: TwoFactorChallengeFormProps) {
  const { t } = useTranslation()
  const [recovery, setRecovery] = useState(false)
  const [form, setForm] = useState<TwoFactorChallengeInput>({ code: '', remember_device: false })

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    onSubmit(form)
  }

  return (
    <form onSubmit={handleSubmit} noValidate className="flex flex-col gap-4">
      {generalError && <Alert tone="danger">{generalError}</Alert>}
      <p className="text-sm text-muted">{recovery ? t('admin.twoFactor.challenge.recoveryIntro') : t('admin.twoFactor.challenge.intro')}</p>
      <TextField
        key={recovery ? 'secours' : 'application'}
        label={recovery ? t('admin.twoFactor.challenge.recoveryCode') : t('admin.twoFactor.challenge.code')}
        name="code"
        inputMode={recovery ? 'text' : 'numeric'}
        autoComplete="one-time-code"
        required
        autoFocus
        value={form.code}
        error={codeError}
        onChange={(event) => setForm({ ...form, code: event.target.value })}
      />
      {rememberDeviceAllowed && (
        <Checkbox
          label={t('admin.twoFactor.challenge.rememberDevice')}
          checked={form.remember_device}
          onChange={(event) => setForm({ ...form, remember_device: event.target.checked })}
        />
      )}
      <Button type="submit" size="lg" loading={pending}>
        {t('admin.twoFactor.challenge.submit')}
      </Button>
      <div className="flex flex-wrap justify-between gap-2 text-sm">
        <Button type="button" variant="ghost" onClick={() => {
          setRecovery(!recovery)
          setForm({ ...form, code: '' })
        }}>
          {recovery ? t('admin.twoFactor.challenge.useApp') : t('admin.twoFactor.challenge.useRecovery')}
        </Button>
        <Button type="button" variant="ghost" onClick={onCancel}>
          {t('admin.twoFactor.challenge.back')}
        </Button>
      </div>
    </form>
  )
}
