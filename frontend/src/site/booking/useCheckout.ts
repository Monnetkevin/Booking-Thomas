import { useMutation, type MutateOptions } from '@tanstack/react-query'
import { useCallback, useEffect, useRef } from 'react'
import { bookingService, type BookingService } from './bookingService'
import type { StayRequest } from '@/lib/pricing/types'
import type { BookingRequest, PendingBooking } from './types'

/**
 * Crée la réservation puis part sur la page de paiement Stripe. `submit` n'envoie qu'une fois (un
 * double clic arrive avant que l'état « en cours » ne soit rendu). Aucune date n'est retenue avant
 * le paiement : au retour depuis Stripe, le formulaire se renvoie (nouvelle demande ; l'ancienne
 * expire d'elle-même, et son paiement serait refusé sans débit si ses nuits étaient prises).
 */
export function useCreateBooking(service: BookingService = bookingService) {
  const sent = useRef(false)
  const mutation = useMutation({
    mutationFn: (request: BookingRequest) => service.create(request),
    onSuccess: (booking) => window.location.assign(booking.checkout_url),
    onError: () => {
      sent.current = false
    },
  })
  const { mutate, reset } = mutation
  const submit = useCallback(
    (request: BookingRequest, options?: MutateOptions<PendingBooking, Error, BookingRequest>) => {
      if (sent.current) return
      sent.current = true
      mutate(request, options)
    },
    [mutate],
  )

  // Page restaurée par le navigateur au retour de Stripe : formulaire de nouveau utilisable.
  useEffect(() => {
    const restored = (event: PageTransitionEvent) => {
      if (!event.persisted) return
      sent.current = false
      reset()
    }
    window.addEventListener('pageshow', restored)
    return () => window.removeEventListener('pageshow', restored)
  }, [reset])

  return { ...mutation, submit }
}

/** Devis remisé par un code promo, pour le séjour de l'écran de paiement. */
export function useCouponQuote(slug: string, stay: StayRequest, service: BookingService = bookingService) {
  return useMutation({ mutationFn: (code: string) => service.validateCoupon(slug, stay, code) })
}
