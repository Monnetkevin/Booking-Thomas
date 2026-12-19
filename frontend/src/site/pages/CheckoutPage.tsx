import { useCallback, useMemo, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, useParams, useSearchParams } from 'react-router'
import { ErrorState } from '@/components/feedback/ErrorState'
import { Turnstile } from '@/components/security/Turnstile'
import { turnstileEnabled } from '@/components/security/turnstileConfig'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Card } from '@/components/ui/Card'
import { SelectField, TextArea, TextField } from '@/components/ui/Field'
import { Container } from '@/components/ui/Container'
import { Skeleton } from '@/components/ui/Skeleton'
import { useLocale } from '@/i18n/useLocale'
import { ApiError } from '@/lib/api'
import { formatEuros } from '@/lib/money'
import { BookingSteps } from '@/site/booking/BookingSteps'
import { CheckoutPayment } from '@/site/booking/CheckoutPayment'
import { CheckoutSummary } from '@/site/booking/CheckoutSummary'
import { CheckoutSection } from '@/site/booking/CheckoutSection'
import { bookingRequest, checkoutMessage, countryOptions, emptyCheckoutForm, type CheckoutFormValues } from '@/site/booking/checkoutForm'
import { ConsentCheckbox } from '@/site/booking/ConsentCheckbox'
import { CouponField } from '@/site/booking/CouponField'
import { useCouponQuote, useCreateBooking } from '@/site/booking/useCheckout'
import { stayFromParams, stayToParams } from '@/site/catalog/searchParams'
import { useApartmentDetail, useExtras, useQuote } from '@/site/catalog/useCatalog'
import { Seo } from '@/site/components/Seo'

/** Étape « Paiement » : coordonnées, récapitulatif avec les options et le code promo, puis Stripe. */
export function CheckoutPage() {
  const { t } = useTranslation()
  const { locale, intlLocale, to } = useLocale()
  const slug = useParams().slug ?? ''
  const [params] = useSearchParams()
  const selection = stayFromParams(params)
  const stay = selection.arrival && selection.departure ? { ...selection, arrival: selection.arrival, departure: selection.departure } : null
  const apartment = useApartmentDetail(slug)
  const quote = useQuote(slug, stay)
  const extras = useExtras(slug, stay?.arrival ?? null)
  const create = useCreateBooking()
  const coupon = useCouponQuote(slug, stay ?? { arrival: '', departure: '', adults: 0, children: 0 })
  // Code retenu : celui du dernier essai réussi (retiré, ou refusé à la réservation : coupon.reset()).
  const appliedCode = (coupon.isSuccess && coupon.variables) || null
  const [values, setValues] = useState<CheckoutFormValues>(emptyCheckoutForm)
  // Jeton à usage unique : nouveau widget (round) après chaque réponse du serveur.
  const [captcha, setCaptcha] = useState<{ round: number; token: string | null }>({ round: 0, token: null })
  const onToken = useCallback((token: string | null) => setCaptcha((current) => ({ ...current, token })), [setCaptcha])
  const countries = useMemo(() => countryOptions(locale), [locale])

  const apartmentPath = `${to(`/logements/${slug}`)}?${stayToParams({ ...selection, extras: undefined })}`
  if (!stay) return <Navigate to={apartmentPath} replace />
  // Retour à l'étape des options, sauf s'il n'y en a aucune (elle renverrait ici).
  const hasExtras = extras.data?.length !== 0
  const backPath = hasExtras ? `${to(`/logements/${slug}/options`)}?${stayToParams(selection)}` : apartmentPath

  const seo = <Seo title={t('checkout.title')} description={t('checkout.title')} path={`/logements/${slug}/reserver`} noIndex />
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
        <Link to={backPath}>{hasExtras ? t('extras.back') : t('checkout.back')}</Link>
      </Container>
    )
  }

  // Devis remisé tant qu'un code est retenu, sinon celui du séjour : jamais calculé ici.
  const shownQuote = coupon.data ?? quote.data
  const couponError = coupon.error ? (coupon.error instanceof ApiError && coupon.error.serverMessage) || t('common.error') : null
  const message = checkoutMessage(create.error)
  const fieldErrors = create.error instanceof ApiError ? create.error.fieldErrors : {}
  const error = (field: string) => fieldErrors[field]?.[0]
  const total = formatEuros(shownQuote.total, intlLocale)
  const deposit = apartment.data.deposit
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
      // Nouveau widget après chaque réponse (page restaurée au retour de Stripe comme après un échec).
      onSettled: () => setCaptcha((current) => ({ round: current.round + 1, token: null })),
      onError: (failed) => {
        // Code refusé à la réservation (limite par voyageur…) : il n'est plus retenu, prix du séjour.
        if (failed instanceof ApiError && failed.code === 'coupon_invalid') coupon.reset()
        // Caution activée ou changée entre-temps : la fiche la montre, à accepter de nouveau.
        if (failed instanceof ApiError && failed.fieldErrors.accepted_deposit) void apartment.refetch()
      },
    })
  }

  return (
    <Container className="flex flex-col gap-6 py-8 sm:py-10">
      {seo}
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <Link to={backPath} className="text-sm font-semibold no-underline">
            ← {hasExtras ? t('extras.back') : t('checkout.back')}
          </Link>
          <h1 className="mt-2 text-[32px] leading-tight font-semibold sm:text-[36px]">{t('checkout.title')}</h1>
        </div>
        <BookingSteps current="payment" />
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
                options={countries}
              />
            </div>
            <TextArea label={t('checkout.message')} hint={t('checkout.messageHint')} rows={3} maxLength={2000} {...bind('message')} />
          </CheckoutSection>

          <CheckoutPayment total={total} deposit={deposit} />
        </fieldset>

        <aside aria-label={t('checkout.summary')} className="lg:sticky lg:top-6">
          <Card className="flex flex-col gap-4">
          <CheckoutSummary apartment={apartment.data} stay={stay} quote={shownQuote}>
            <CouponField
              applied={appliedCode}
              pending={coupon.isPending || busy}
              error={couponError}
              onApply={(code) => coupon.mutate(code)}
              onRemove={() => coupon.reset()}
            />
          </CheckoutSummary>
          {message && (
            <Alert tone={message.tone}>
              {message.text ?? t(message.key)}
              {message.key === 'checkout.conflict' && (
                <>
                  {' '}
                  <Link to={apartmentPath}>{t('checkout.otherDates')}</Link>
                </>
              )}
            </Alert>
          )}
          <ConsentCheckbox
            label={t('checkout.acceptTerms')}
            checked={values.acceptTerms}
            disabled={busy}
            error={error('accept_terms')}
            onChange={(acceptTerms) => setValues((current) => ({ ...current, acceptTerms }))}
          >
            <Link to={to('/cgv')} target="_blank" className="text-sm">
              {t('checkout.readTerms')}
            </Link>
          </ConsentCheckbox>
          {deposit && (
            <ConsentCheckbox
              label={t('checkout.acceptDeposit', { amount: formatEuros(deposit.amount, intlLocale), days: deposit.claim_days })}
              checked={values.acceptedDeposit === deposit.amount}
              disabled={busy}
              error={error('accepted_deposit')}
              onChange={(accepted) => setValues((current) => ({ ...current, acceptedDeposit: accepted ? deposit.amount : null }))}
            />
          )}
          <Turnstile key={captcha.round} onToken={onToken} language={locale} />
          {turnstileEnabled && !captcha.token && !busy && <p className="text-sm text-muted">{t('checkout.captchaWaiting')}</p>}
          <Button type="submit" size="lg" loading={busy} disabled={coupon.isPending || (turnstileEnabled && !captcha.token)}>
            {t('checkout.pay', { total })}
          </Button>
          </Card>
        </aside>
      </form>
    </Container>
  )
}
