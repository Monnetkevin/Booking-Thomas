import { useTranslation } from 'react-i18next'
import { useLocale } from '@/i18n/useLocale'
import { formatEuros } from '@/lib/money'
import type { Deposit } from '@/site/catalog/types'
import { CheckoutSection } from './CheckoutSection'

/** Moyen de paiement : carte sur Stripe, pré-autorisée jusqu'à la validation de l'hôte, et caution. */
export function CheckoutPayment({ total, deposit }: { total: string; deposit: Deposit | null }) {
  const { t } = useTranslation()
  const { intlLocale } = useLocale()

  return (
    <CheckoutSection title={t('checkout.paymentTitle')}>
      <div className="flex justify-between gap-3 rounded-xl border-2 border-accent px-4 py-3.5">
        <span>
          <strong>{t('checkout.paymentLabel')}</strong>
          <span className="block text-sm text-muted">{t('checkout.approval')}</span>
        </span>
        <strong className="whitespace-nowrap">{total}</strong>
      </div>
      {deposit && (
        <div className="flex justify-between gap-3 rounded-xl border border-line px-4 py-3.5">
          <span>
            <strong>{t('deposit.title')}</strong>
            <span className="block text-sm text-muted">{t('deposit.explanation', { days: deposit.claim_days })}</span>
          </span>
          <strong className="whitespace-nowrap">{formatEuros(deposit.amount, intlLocale)}</strong>
        </div>
      )}
      <p className="text-sm text-muted">{t('checkout.redirect')}</p>
    </CheckoutSection>
  )
}
