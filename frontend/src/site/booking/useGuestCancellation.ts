import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useLocale } from '@/i18n/useLocale'
import { ApiError } from '@/lib/api'
import { bookingService, type BookingService } from './bookingService'
import type { BookingTracking } from './types'

/**
 * Annulation par le voyageur depuis sa page de suivi, au remboursement affiché. Réussie : la page
 * passe à l'état annulé. Montant changé entre-temps (409) : le suivi est relu pour montrer le nouveau.
 */
export function useGuestCancellation(booking: BookingTracking, signature: string, service: BookingService = bookingService) {
  const { locale } = useLocale()
  const queryClient = useQueryClient()
  const queryKey = ['booking', locale, booking.reference, signature]

  return useMutation({
    mutationFn: () => service.cancel(booking.reference, booking.cancel_signature ?? '', booking.refund?.amount ?? 0),
    onSuccess: (cancelled) => queryClient.setQueryData(queryKey, cancelled),
    onError: (error) => {
      if (error instanceof ApiError && error.code === 'refund_changed') void queryClient.invalidateQueries({ queryKey })
    },
  })
}
