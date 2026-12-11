import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { bookingStatusView } from './bookingStatus'
import type { BookingTracking } from './types'

/** Titre et message selon le statut de la réservation ; `justPaid` : retour de Stripe il y a moins de 2 minutes. */
export function BookingStatusBanner({ booking, justPaid }: { booking: BookingTracking; justPaid: boolean }) {
  const { t } = useTranslation()
  const view = bookingStatusView(booking.status, justPaid)

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-[34px] leading-[1.08] sm:text-[44px]">{t(`${view.key}.title`)}</h1>
      <Alert tone={view.tone}>{t(`${view.key}.text`)}</Alert>
    </div>
  )
}
