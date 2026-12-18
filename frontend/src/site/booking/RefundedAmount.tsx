import { useTranslation } from 'react-i18next'
import { useLocale } from '@/i18n/useLocale'
import { formatEuros } from '@/lib/money'

/** Montant remboursé d'une réservation annulée. */
export function RefundedAmount({ amount }: { amount: number }) {
  const { t } = useTranslation()
  const { intlLocale } = useLocale()

  return <p className="text-[17px] font-semibold">{t('tracking.refunded', { amount: formatEuros(amount, intlLocale) })}</p>
}
