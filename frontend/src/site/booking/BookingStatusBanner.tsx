import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { useLocale } from '@/i18n/useLocale'
import { formatTime } from '@/lib/dates'
import { bookingStatusView } from './bookingStatus'
import type { BookingTracking } from './types'

/** Titre et message selon le statut (heure limite de paiement, fermeture de la page Stripe, si en attente). */
export function BookingStatusBanner({ booking, returnedFromPayment }: { booking: BookingTracking; returnedFromPayment: boolean }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const view = bookingStatusView(booking.status, returnedFromPayment)
  const deadline = booking.checkout_expires_at ?? booking.expires_at
  const time = deadline ? formatTime(deadline, locale === 'fr' ? 'fr-FR' : 'en-GB') : ''

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-[34px] leading-[1.08] sm:text-[44px]">{t(`${view.key}.title`)}</h1>
      <Alert tone={view.tone}>{t(`${view.key}.text`, { time })}</Alert>
    </div>
  )
}
