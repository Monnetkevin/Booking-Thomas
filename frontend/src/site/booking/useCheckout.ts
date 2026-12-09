import { useMutation, type MutateOptions } from '@tanstack/react-query'
import { useCallback, useEffect, useRef, useState } from 'react'
import { bookingService, type BookingService } from './bookingService'
import type { StayRequest } from '@/lib/pricing/types'
import type { BookingRequest, PendingBooking } from './types'

/**
 * Crée la réservation puis part sur la page de paiement Stripe. `submit` n'envoie qu'une fois (un
 * double clic arrive avant que l'état « en cours » ne soit rendu). Retour arrière depuis Stripe :
 * `resumable` = la réservation déjà créée, à reprendre telle quelle (formulaire figé), jamais une
 * seconde que ses propres nuits retenues feraient refuser ; expirée, une nouvelle est envoyée.
 */
export function useCreateBooking(service: BookingService = bookingService) {
  const sent = useRef(false)
  const created = useRef<PendingBooking | null>(null)
  const [resumable, setResumable] = useState<PendingBooking | null>(null)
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
      const booking = created.current
      if (booking && (booking.expires_at === null || new Date(booking.expires_at) > new Date())) return window.location.assign(booking.checkout_url)
      created.current = null
      setResumable(null)
      if (sent.current) return
      sent.current = true
      mutate(request, options)
    },
    [mutate],
  )

  // Page restaurée par le navigateur au retour de Stripe : bouton de nouveau utilisable, pour reprendre ce paiement.
  useEffect(() => {
    const restored = (event: PageTransitionEvent) => {
      if (!event.persisted) return
      sent.current = false
      setResumable(created.current)
      reset()
    }
    window.addEventListener('pageshow', restored)
    return () => window.removeEventListener('pageshow', restored)
  }, [reset])

  return { ...mutation, submit, resumable }
}

/** Devis remisé par un code promo, pour le séjour de l'écran de paiement. */
export function useCouponQuote(slug: string, stay: StayRequest, service: BookingService = bookingService) {
  return useMutation({ mutationFn: (code: string) => service.validateCoupon(slug, stay, code) })
}
