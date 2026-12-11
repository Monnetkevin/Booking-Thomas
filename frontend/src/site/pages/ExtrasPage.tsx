import { useTranslation } from 'react-i18next'
import { Link, Navigate, useParams, useSearchParams } from 'react-router'
import { ErrorState } from '@/components/feedback/ErrorState'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { buttonClasses } from '@/components/ui/buttonClasses'
import { Card } from '@/components/ui/Card'
import { Container } from '@/components/ui/Container'
import { Skeleton } from '@/components/ui/Skeleton'
import { useLocale } from '@/i18n/useLocale'
import { ApiError } from '@/lib/api'
import { BookingSteps } from '@/site/booking/BookingSteps'
import { CheckoutSummary } from '@/site/booking/CheckoutSummary'
import { ExtraCard } from '@/site/booking/ExtraCard'
import { availableChoices, quantityOf, withQuantity } from '@/site/booking/extraChoices'
import { stayFromParams, stayToParams } from '@/site/catalog/searchParams'
import { useApartmentDetail, useExtras, useQuote } from '@/site/catalog/useCatalog'
import { Seo } from '@/site/components/Seo'

/** Étape « Options » : le voyageur ajoute les options du logement, prix recalculé par le serveur. */
export function ExtrasPage() {
  const { t } = useTranslation()
  const { to } = useLocale()
  const slug = useParams().slug ?? ''
  const [params, setParams] = useSearchParams()
  const selection = stayFromParams(params)
  const apartment = useApartmentDetail(slug)
  const extras = useExtras(slug, selection.arrival)
  // Choix gardés dans l'URL ; seuls ceux encore proposés partent au devis.
  const choices = availableChoices(selection.extras ?? [], extras.data ?? [])
  const stay = selection.arrival && selection.departure ? { ...selection, arrival: selection.arrival, departure: selection.departure, extras: choices } : null
  const quote = useQuote(slug, extras.data ? stay : null)

  const backPath = `${to(`/logements/${slug}`)}?${stayToParams({ ...selection, extras: undefined })}`
  const nextPath = `${to(`/logements/${slug}/reserver`)}?${stayToParams({ ...selection, extras: choices })}`
  if (!stay) return <Navigate to={backPath} replace />
  // Aucune option commandable pour ce séjour : directement au paiement.
  if (extras.data?.length === 0) return <Navigate to={nextPath} replace />

  const seo = <Seo title={t('extras.title')} description={t('extras.title')} path={`/logements/${slug}/options`} noIndex />
  // Devis demandé une fois les options connues : sans elles, il ne part jamais.
  if (apartment.isPending || extras.isPending || (extras.data && quote.isPending)) {
    return (
      <Container className="grid gap-6 py-10 lg:grid-cols-[3fr_1.3fr]" aria-busy="true">
        {seo}
        <Skeleton className="h-[360px]" />
        <Skeleton className="h-[360px]" />
      </Container>
    )
  }
  if (!apartment.data || !extras.data || !quote.data) {
    const message = quote.error instanceof ApiError ? quote.error.serverMessage : undefined
    return (
      <Container className="flex flex-col items-start gap-4 py-16">
        {seo}
        {message ? <Alert tone="warning">{message}</Alert> : <ErrorState onRetry={() => void Promise.all([apartment.refetch(), extras.data ? quote.refetch() : extras.refetch()])} />}
        <Link to={backPath}>{t('checkout.back')}</Link>
      </Container>
    )
  }

  const choose = (extra: (typeof extras.data)[number], quantity: number) =>
    setParams(stayToParams({ ...selection, extras: withQuantity(choices, extra, quantity) }), { replace: true, preventScrollReset: true })

  return (
    <Container className="flex flex-col gap-6 py-8 sm:py-10">
      {seo}
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <Link to={backPath} className="text-sm font-semibold no-underline">
            ← {t('checkout.back')}
          </Link>
          <h1 className="mt-2 text-[32px] leading-tight font-semibold sm:text-[36px]">{t('extras.title')}</h1>
          <p className="mt-2 text-muted">{t('extras.intro')}</p>
        </div>
        <BookingSteps current="options" />
      </div>

      <div className="grid items-start gap-6 lg:grid-cols-[3fr_1.3fr]">
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {extras.data.map((extra) => (
            <ExtraCard key={extra.id} extra={extra} quantity={quantityOf(choices, extra.id)} onChange={(quantity) => choose(extra, quantity)} />
          ))}
        </div>

        <aside aria-label={t('checkout.summary')} className="lg:sticky lg:top-6">
          <Card className="flex flex-col gap-4">
            <div className={quote.isPlaceholderData ? 'opacity-40' : undefined} aria-busy={quote.isPlaceholderData} aria-live="polite">
              <CheckoutSummary apartment={apartment.data} stay={stay} quote={quote.data} />
            </div>
            {quote.isPlaceholderData ? (
              <Button size="lg" disabled>
                {t('extras.continue')}
              </Button>
            ) : (
              <Link to={nextPath} className={buttonClasses('primary', 'lg')}>
                {t('extras.continue')}
              </Link>
            )}
            <p className="text-center text-xs leading-normal text-muted">{t('extras.couponLater')}</p>
          </Card>
        </aside>
      </div>
    </Container>
  )
}
