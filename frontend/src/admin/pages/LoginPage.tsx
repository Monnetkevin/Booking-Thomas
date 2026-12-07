import '@/admin/i18n'
import { useCallback, useLayoutEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Navigate, useNavigate, useSearchParams } from 'react-router'
import { safeAdminRedirect } from '@/admin/auth/redirect'
import { useCurrentUser, useLogin, useTwoFactorChallenge } from '@/admin/auth/useAuth'
import { LoginForm } from '@/admin/components/LoginForm'
import { TwoFactorChallengeForm } from '@/admin/components/TwoFactorChallengeForm'
import { FullPageSpinner } from '@/components/feedback/FullPageSpinner'
import { Turnstile } from '@/components/security/Turnstile'
import { turnstileEnabled } from '@/components/security/turnstileConfig'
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
  // Défi anti-robot, affiché dès que l'API l'exige ou l'annonce ; son jeton ne sert qu'une fois (nouveau défi à chaque envoi).
  const [captcha, setCaptcha] = useState<{ round: number; token: string | null } | null>(null)
  const onCaptchaToken = useCallback((token: string | null) => setCaptcha((current) => current && { ...current, token }), [])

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
                captcha={captcha && <Turnstile key={captcha.round} onToken={onCaptchaToken} language="fr" />}
                submitDisabled={turnstileEnabled && captcha !== null && !captcha.token}
                onSubmit={(input) => {
                  // Message « connexion expirée » de l'étape précédente : plus d'actualité dès le nouvel essai.
                  challenge.reset()
                  login.mutate({ ...input, captcha_token: captcha?.token ?? null }, {
                    onSettled: (_outcome, error) => {
                      // Exigé par l'API, ou annoncé par l'échec qui le rend nécessaire (erreur « captcha »).
                      if (captcha || (error instanceof ApiError && (error.code === 'captcha_required' || error.fieldErrors.captcha))) {
                        setCaptcha({ round: (captcha?.round ?? 0) + 1, token: null })
                      }
                    },
                    onSuccess: (outcome) => {
                      if (outcome.status === 'authenticated') navigate(redirect, { replace: true })
                      else setTwoFactor({ rememberDeviceAllowed: outcome.rememberDeviceAllowed })
                    },
                  })
                }}
              />
            </>
          )}
        </Card>
      </div>
    </main>
  )
}
