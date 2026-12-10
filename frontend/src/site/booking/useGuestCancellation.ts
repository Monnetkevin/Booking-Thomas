import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useLocale } from '@/i18n/useLocale'
import { ApiError } from '@/lib/api'
import { bookingService, type BookingService } from './bookingService'
import type { BookingTracking } from './types'
import { bookingTrackingKey } from './useBookingTracking'

/**
 * Annulation par le voyageur depuis sa page de suivi, au remboursement affiché. Réussie : la page
 * passe à l'état annulé. Refusée parce que la situation a changé (montant franchi à minuit : 409 ;
 * séjour commencé ou annulée entre-temps : 422) : le suivi est relu pour la montrer.
 */
export function useGuestCancellation(booking: BookingTracking, signature: string, service: BookingService = bookingService) {
  const { locale } = useLocale()
  const queryClient = useQueryClient()
  const queryKey = bookingTrackingKey(locale, booking.reference, signature)

  return useMutation({
    mutationFn: () => service.cancel(booking.reference, booking.cancel_signature ?? '', booking.refund?.amount ?? 0),
    onSuccess: (cancelled) => queryClient.setQueryData(queryKey, cancelled),
    onError: (error) => {
      if (error instanceof ApiError && [409, 422].includes(error.status)) void queryClient.invalidateQueries({ queryKey })
    },
  })
}
