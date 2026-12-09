import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { QuoteBreakdown } from '@/components/QuoteBreakdown'
import { useLocale } from '@/i18n/useLocale'
import { formatDate } from '@/lib/dates'
import type { Quote } from '@/lib/pricing/types'
import type { ApartmentDetail } from '@/site/catalog/types'
import { Picture } from '@/site/components/Picture'

interface CheckoutSummaryProps {
  apartment: ApartmentDetail
  stay: { arrival: string; departure: string; adults: number; children: number }
  quote: Quote
  /** Glissé entre le séjour et le prix (champ du code promo). */
  children?: ReactNode
}

/** Récapitulatif de l'écran de paiement : logement, dates, voyageurs et prix calculé par le serveur. */
export function CheckoutSummary({ apartment, stay, quote, children }: CheckoutSummaryProps) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const dateLocale = locale === 'fr' ? 'fr-FR' : 'en-GB'
  const cover = apartment.photos[0]
  const guests = [t('tracking.adults', { count: stay.adults }), stay.children > 0 ? t('tracking.children', { count: stay.children }) : null]
    .filter(Boolean)
    .join(', ')

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center gap-3.5">
        {cover && (
          <div className="h-16 w-21 shrink-0 overflow-hidden rounded-[10px] bg-cream">
            <Picture photo={cover} sizes="84px" alt="" />
          </div>
        )}
        <div>
          <p className="text-lg font-bold">{apartment.name}</p>
          <p className="text-sm text-muted">
            {t('checkout.stay', {
              arrival: formatDate(stay.arrival, dateLocale),
              departure: formatDate(stay.departure, dateLocale),
              nights: t('checkout.nights', { count: quote.nights }),
              guests,
            })}
          </p>
        </div>
      </div>
      {children}
      <div className="border-t border-line pt-4">
        <QuoteBreakdown quote={quote} locale={dateLocale} />
      </div>
    </div>
  )
}
