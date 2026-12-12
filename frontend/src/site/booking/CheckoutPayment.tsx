import { useTranslation } from 'react-i18next'
import { CheckoutSection } from './CheckoutSection'

/** Moyen de paiement : carte sur Stripe, pré-autorisée jusqu'à la validation de l'hôte. */
export function CheckoutPayment({ total }: { total: string }) {
  const { t } = useTranslation()

  return (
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
  )
}
