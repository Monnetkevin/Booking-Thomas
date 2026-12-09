import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { buttonClasses } from '@/components/ui/buttonClasses'
import { Container } from '@/components/ui/Container'

/** Réservation déjà créée dans cet onglet (retour depuis Stripe) : son suivi dit si elle est à payer, payée ou expirée. */
export function CheckoutResume({ trackingUrl }: { trackingUrl: string }) {
  const { t } = useTranslation()

  return (
    <Container className="flex max-w-3xl flex-col items-start gap-4 py-16">
      <h1 className="text-[32px] leading-tight font-semibold">{t('checkout.resumeTitle')}</h1>
      <Alert tone="info">{t('checkout.resumeHint')}</Alert>
      <a href={trackingUrl} className={buttonClasses('primary', 'lg', 'no-underline')}>
        {t('checkout.resume')}
      </a>
    </Container>
  )
}
