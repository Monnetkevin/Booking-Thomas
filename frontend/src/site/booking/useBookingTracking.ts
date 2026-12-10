import { useQuery } from '@tanstack/react-query'
import { useLocale } from '@/i18n/useLocale'
import { bookingService, type BookingService } from './bookingService'
import { refreshInterval } from './bookingStatus'

/** Clé du suivi dans le cache, partagée avec l'annulation (useGuestCancellation). */
export function bookingTrackingKey(locale: string, reference: string, signature: string) {
  return ['booking', locale, reference, signature]
}

/** Suivi d'une réservation ; `returnedFromPayment` : retour de Stripe, rafraîchi vite jusqu'à l'enregistrement du paiement. */
export function useBookingTracking(reference: string, signature: string, returnedFromPayment: boolean, service: BookingService = bookingService) {
  const { locale } = useLocale()

  return useQuery({
    queryKey: bookingTrackingKey(locale, reference, signature),
    queryFn: () => service.track(reference, signature),
    enabled: signature !== '',
    // Un lien invalide (403) ne se corrige pas en réessayant.
    retry: false,
    refetchInterval: (query) => (query.state.data ? refreshInterval(query.state.data.status, returnedFromPayment, query.state.dataUpdateCount) : false),
  })
}
