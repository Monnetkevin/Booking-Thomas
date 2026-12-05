import '@/admin/i18n'
import { useLayoutEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Navigate, useNavigate, useSearchParams } from 'react-router'
import { safeAdminRedirect } from '@/admin/auth/redirect'
import { useCurrentUser, useLogin, useTwoFactorChallenge } from '@/admin/auth/useAuth'
import { LoginForm } from '@/admin/components/LoginForm'
import { TwoFactorChallengeForm } from '@/admin/components/TwoFactorChallengeForm'
import { FullPageSpinner } from '@/components/feedback/FullPageSpinner'
import { Logo } from '@/components/Logo'
import { Card } from '@/components/ui/Card'
import { applyLocale } from '@/i18n'
import { ApiError } from '@/lib/api'

/** Erreur à afficher sous le champ (identifiants ou code refusés, blocage) ou en tête. */
function formErrors(error: unknown, field: 'email' | 'code', fallback: string): { fieldError?: string; generalError?: string } {
  if (!error) return {}
  if (error instanceof ApiError && (error.status === 422 || error.status === 429)) {
    const fieldError = error.fieldErrors[field]?.[0]
    if (fieldError) return { fieldError }
    if (error.serverMessage) return { generalError: error.serverMessage }
  }
  return { generalError: fallback }
}

/** Connexion en une ou deux étapes : mot de passe, puis code de double authentification si elle est activée. */
export function LoginPage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const redirect = safeAdminRedirect(params.get('redirect'))
  const currentUser = useCurrentUser()
  const login = useLogin()
  const challenge = useTwoFactorChallenge()
  // Code attendu : « se souvenir de cet appareil » proposé ou non ; null tant que le mot de passe n'est pas vérifié.
  const [twoFactor, setTwoFactor] = useState<{ rememberDeviceAllowed: boolean } | null>(null)

  useLayoutEffect(() => applyLocale('fr'), [])

  if (currentUser.isPending) return <FullPageSpinner />
  if (currentUser.data) return <Navigate to={redirect} replace />

  const backToPassword = () => {
    challenge.reset()
    login.reset()
    setTwoFactor(null)
  }
  const passwordErrors = formErrors(login.error, 'email', t('common.error'))
  const codeErrors = formErrors(challenge.error, 'code', t('common.error'))

  return (
    <main className="grid min-h-dvh place-items-center bg-sand px-4 py-10">
      <div className="w-full max-w-sm">
        <Logo className="mb-6 justify-center" />
        <Card>
          <h1 className="text-2xl font-semibold">{twoFactor ? t('admin.twoFactor.challenge.title') : t('admin.login.title')}</h1>
          {twoFactor ? (
            <div className="mt-4">
              <TwoFactorChallengeForm
                pending={challenge.isPending}
                rememberDeviceAllowed={twoFactor.rememberDeviceAllowed}
                codeError={codeErrors.fieldError}
                generalError={codeErrors.generalError}
                onCancel={backToPassword}
                onSubmit={(input) =>
                  challenge.mutate(input, {
                    onSuccess: () => navigate(redirect, { replace: true }),
                    // Mot de passe vérifié il y a plus de 5 minutes : tout recommencer.
                    onError: (error) => error instanceof ApiError && error.code === 'two_factor_session_expired' && setTwoFactor(null),
                  })
                }
              />
            </div>
          ) : (
            <>
              <p className="mt-1 mb-5 text-sm text-muted">{t('admin.login.intro')}</p>
              <LoginForm
                pending={login.isPending}
                emailError={passwordErrors.fieldError}
                generalError={passwordErrors.generalError ?? codeErrors.generalError}
                onSubmit={(input) =>
                  login.mutate(input, {
                    onSuccess: (outcome) => {
                      // Message « connexion expirée » de l'étape précédente : plus d'actualité.
                      challenge.reset()
                      if (outcome.status === 'authenticated') navigate(redirect, { replace: true })
                      else setTwoFactor({ rememberDeviceAllowed: outcome.rememberDeviceAllowed })
                    },
                  })
                }
              />
            </>
          )}
        </Card>
      </div>
    </main>
  )
}
