import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { useLocale } from '@/i18n/useLocale'
import { bookingService, type BookingService } from './bookingService'
import { justPaid, refreshInterval } from './bookingStatus'

/** Clé du suivi dans le cache, partagée avec l'annulation (useGuestCancellation). */
export function bookingTrackingKey(locale: string, reference: string, signature: string) {
  return ['booking', locale, reference, signature]
}

/**
 * Suivi d'une réservation ; `returnedFromPayment` : retour de Stripe, rafraîchi vite jusqu'à
 * l'enregistrement du paiement. `justPaid` : retour de Stripe il y a moins de 2 minutes.
 */
export function useBookingTracking(reference: string, signature: string, returnedFromPayment: boolean, service: BookingService = bookingService) {
  const { locale } = useLocale()
  const [openedAt] = useState(() => Date.now())

  const query = useQuery({
    queryKey: bookingTrackingKey(locale, reference, signature),
    queryFn: () => service.track(reference, signature),
    enabled: signature !== '',
    // Un lien invalide (403) ne se corrige pas en réessayant.
    retry: false,
    refetchInterval: (query) =>
      query.state.data ? refreshInterval(query.state.data.status, justPaid(returnedFromPayment, query.state.dataUpdatedAt - openedAt)) : false,
  })

  return { ...query, justPaid: justPaid(returnedFromPayment, query.dataUpdatedAt - openedAt) }
}
