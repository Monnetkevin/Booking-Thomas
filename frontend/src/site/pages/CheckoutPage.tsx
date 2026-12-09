import { useCallback, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, useParams, useSearchParams } from 'react-router'
import { ErrorState } from '@/components/feedback/ErrorState'
import { Turnstile } from '@/components/security/Turnstile'
import { turnstileEnabled } from '@/components/security/turnstileConfig'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { buttonClasses } from '@/components/ui/buttonClasses'
import { Card } from '@/components/ui/Card'
import { Checkbox, SelectField, TextArea, TextField } from '@/components/ui/Field'
import { Container } from '@/components/ui/Container'
import { Skeleton } from '@/components/ui/Skeleton'
import { useLocale } from '@/i18n/useLocale'
import { ApiError } from '@/lib/api'
import { formatEuros } from '@/lib/money'
import { CheckoutSummary } from '@/site/booking/CheckoutSummary'
import { CheckoutSection } from '@/site/booking/CheckoutSection'
import { pendingBookingKey } from '@/site/booking/checkoutStorage'
import { bookingRequest, captchaUsed, checkoutMessage, countryOptions, emptyCheckoutForm, type CheckoutFormValues } from '@/site/booking/checkoutForm'
import { CouponField } from '@/site/booking/CouponField'
import { useCouponQuote, useCreateBooking } from '@/site/booking/useCheckout'
import { stayFromParams, stayToParams } from '@/site/catalog/searchParams'
import { useApartmentDetail, useQuote } from '@/site/catalog/useCatalog'
import { Seo } from '@/site/components/Seo'

/** Finaliser une réservation : coordonnées, récapitulatif, puis paiement sur Stripe. */
export function CheckoutPage() {
  const { t } = useTranslation()
  const { locale, to } = useLocale()
  const slug = useParams().slug ?? ''
  const [params] = useSearchParams()
  const selection = stayFromParams(params)
  const stay = selection.arrival && selection.departure ? { ...selection, arrival: selection.arrival, departure: selection.departure } : null
  const apartment = useApartmentDetail(slug)
  const quote = useQuote(slug, stay)
  const create = useCreateBooking(pendingBookingKey(slug, { ...selection, arrival: selection.arrival ?? '', departure: selection.departure ?? '' }))
  const coupon = useCouponQuote(slug, stay ?? { arrival: '', departure: '', adults: 0, children: 0 })
  const [appliedCode, setAppliedCode] = useState<string | null>(null)
  const [values, setValues] = useState<CheckoutFormValues>(emptyCheckoutForm)
  // Jeton à usage unique : nouveau widget (round) après un échec qui l'a consommé.
  const [captcha, setCaptcha] = useState<{ round: number; token: string | null }>({ round: 0, token: null })
  const onToken = useCallback((token: string | null) => setCaptcha((current) => ({ ...current, token })), [setCaptcha])

  const backPath = `${to(`/logements/${slug}`)}?${stayToParams(selection)}`
  if (!stay) return <Navigate to={backPath} replace />

  const seo = <Seo title={t('checkout.title')} description={t('checkout.title')} path={`/logements/${slug}/reserver`} noIndex />
  // Réservation déjà créée dans cet onglet (retour depuis Stripe) : ses nuits la rendent indisponible au devis, on la reprend.
  if (create.resumable) {
    return (
      <Container className="flex max-w-3xl flex-col items-start gap-4 py-16">
        {seo}
        <h1 className="text-[32px] leading-tight font-semibold">{t('checkout.resumeTitle')}</h1>
        <Alert tone="info">{t('checkout.resumeHint')}</Alert>
        <a href={create.resumable.tracking_url} className={buttonClasses('primary', 'lg', 'no-underline')}>
          {t('checkout.resume')}
        </a>
      </Container>
    )
  }
  if (apartment.isPending || quote.isPending) {
    return (
      <Container className="grid gap-6 py-10 lg:grid-cols-[3fr_2fr]" aria-busy="true">
        {seo}
        <Skeleton className="h-[420px]" />
        <Skeleton className="h-[420px]" />
      </Container>
    )
  }
  // Erreur sans données seulement : un rafraîchissement raté n'efface pas la saisie.
  if (!apartment.data || !quote.data) {
    // Séjour refusé par le devis (dates prises, séjour trop court…) : message du serveur et retour à la fiche.
    const message = quote.error instanceof ApiError ? quote.error.serverMessage : undefined
    return (
      <Container className="flex flex-col items-start gap-4 py-16">
        {seo}
        {message ? <Alert tone="warning">{message}</Alert> : <ErrorState onRetry={() => void Promise.all([apartment.refetch(), quote.refetch()])} />}
        <Link to={backPath}>{t('checkout.back')}</Link>
      </Container>
    )
  }

  // Devis remisé tant qu'un code est retenu, sinon celui du séjour : jamais calculé ici.
  const shownQuote = appliedCode && coupon.data ? coupon.data : quote.data
  const couponError = coupon.error ? (coupon.error instanceof ApiError && coupon.error.serverMessage) || t('common.error') : null
  const message = checkoutMessage(create.error)
  const fieldErrors = create.error instanceof ApiError ? create.error.fieldErrors : {}
  const error = (field: string) => fieldErrors[field]?.[0]
  const total = formatEuros(shownQuote.total, locale === 'fr' ? 'fr-FR' : 'en-GB')
  const busy = create.isPending || create.isSuccess

  const bind = (field: 'name' | 'email' | 'phone' | 'message') => ({
    name: field,
    value: values[field],
    error: error(field),
    onChange: (event: { target: { value: string } }) => setValues((current) => ({ ...current, [field]: event.target.value })),
  })

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!stay) return
    create.submit(bookingRequest(slug, stay, values, captcha.token, appliedCode), {
      onError: (failed) => {
        if (captchaUsed(failed)) setCaptcha((current) => ({ round: current.round + 1, token: null }))
        // Code refusé à la réservation (limite par voyageur…) : il n'est plus retenu, prix du séjour.
        if (failed instanceof ApiError && failed.code === 'coupon_invalid') {
          setAppliedCode(null)
          coupon.reset()
        }
      },
    })
  }

  return (
    <Container className="flex flex-col gap-6 py-8 sm:py-10">
      {seo}
      <div>
        <Link to={backPath} className="text-sm font-semibold no-underline">
          ← {t('checkout.back')}
        </Link>
        <h1 className="mt-2 text-[32px] leading-tight font-semibold sm:text-[36px]">{t('checkout.title')}</h1>
      </div>

      <form onSubmit={handleSubmit} noValidate className="grid items-start gap-6 lg:grid-cols-[3fr_2fr]">
        <fieldset disabled={busy} className="flex min-w-0 flex-col gap-5">
          <CheckoutSection title={t('checkout.contactTitle')}>
            <div className="grid gap-4 sm:grid-cols-2">
              <TextField label={t('checkout.name')} autoComplete="name" required maxLength={120} {...bind('name')} />
              <TextField label={t('checkout.email')} type="email" autoComplete="email" required maxLength={255} {...bind('email')} />
              <TextField label={t('checkout.phone')} type="tel" autoComplete="tel" required maxLength={40} {...bind('phone')} />
              <SelectField
                label={t('checkout.country')}
                value={values.country}
                error={error('country')}
                onChange={(country) => setValues((current) => ({ ...current, country }))}
                options={countryOptions(locale)}
              />
            </div>
            <TextArea label={t('checkout.message')} hint={t('checkout.messageHint')} rows={3} maxLength={2000} {...bind('message')} />
          </CheckoutSection>

          <CheckoutSection title={t('checkout.paymentTitle')}>
            <div className="flex justify-between gap-3 rounded-xl border-2 border-accent px-4 py-3.5">
              <span>
                <strong>{t('checkout.paymentLabel')}</strong>
                <span className="block text-sm text-muted">{t('checkout.approval')}</span>
              </span>
              <strong className="whitespace-nowrap">{total}</strong>
            </div>
            <p className="text-sm text-muted">{t('checkout.redirect')}</p>
          </CheckoutSection>
        </fieldset>

        <aside aria-label={t('checkout.summary')} className="lg:sticky lg:top-6">
          <Card className="flex flex-col gap-4">
          <CheckoutSummary apartment={apartment.data} stay={stay} quote={shownQuote}>
            <CouponField
              applied={appliedCode}
              pending={coupon.isPending || busy}
              error={couponError}
              onApply={(code) => coupon.mutate(code, { onSuccess: () => setAppliedCode(code) })}
              onRemove={() => {
                setAppliedCode(null)
                coupon.reset()
              }}
            />
          </CheckoutSummary>
          {message && (
            <Alert tone={message.tone}>
              {message.text ?? t(message.key)}
              {message.conflict && (
                <>
                  {' '}
                  <Link to={backPath}>{t('checkout.otherDates')}</Link>
                </>
              )}
            </Alert>
          )}
          <div>
            <Checkbox
              label={t('checkout.acceptTerms')}
              checked={values.acceptTerms}
              disabled={busy}
              aria-invalid={error('accept_terms') ? true : undefined}
              aria-describedby={error('accept_terms') ? 'cgv-erreur' : undefined}
              onChange={(event) => setValues((current) => ({ ...current, acceptTerms: event.target.checked }))}
            />
            <Link to={to('/cgv')} target="_blank" className="text-sm">
              {t('checkout.readTerms')}
            </Link>
            {error('accept_terms') && <p id="cgv-erreur" className="mt-1 text-sm text-danger">{error('accept_terms')}</p>}
          </div>
          <Turnstile key={captcha.round} onToken={onToken} language={locale} />
          <Button type="submit" size="lg" loading={busy} disabled={coupon.isPending || (turnstileEnabled && !captcha.token)}>
            {t('checkout.pay', { total })}
          </Button>
          </Card>
        </aside>
      </form>
    </Container>
  )
}
