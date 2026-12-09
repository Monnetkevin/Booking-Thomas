import { useMutation, type MutateOptions } from '@tanstack/react-query'
import { useCallback, useEffect, useRef } from 'react'
import { bookingService, type BookingService } from './bookingService'
import type { StayRequest } from '@/lib/pricing/types'
import type { BookingRequest, PendingBooking } from './types'

/**
 * Crée la réservation puis part sur la page de paiement Stripe. `submit` n'envoie qu'une fois (un
 * double clic arrive avant que l'état « en cours » ne soit rendu). Réservation déjà créée (retour
 * arrière depuis Stripe) : retour à sa page de paiement, jamais une seconde réservation, que ses
 * propres nuits retenues feraient refuser.
 */
export function useCreateBooking(service: BookingService = bookingService) {
  const sent = useRef(false)
  const created = useRef<PendingBooking | null>(null)
  const mutation = useMutation({
    mutationFn: (request: BookingRequest) => service.create(request),
    onSuccess: (booking) => {
      created.current = booking
      window.location.assign(booking.checkout_url)
    },
    onError: () => {
      sent.current = false
    },
  })
  const { mutate, reset } = mutation
  const submit = useCallback(
    (request: BookingRequest, options?: MutateOptions<PendingBooking, Error, BookingRequest>) => {
      if (created.current) return window.location.assign(created.current.checkout_url)
      if (sent.current) return
      sent.current = true
      mutate(request, options)
    },
    [mutate],
  )

  // Page restaurée par le navigateur au retour de Stripe : bouton de nouveau utilisable.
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
