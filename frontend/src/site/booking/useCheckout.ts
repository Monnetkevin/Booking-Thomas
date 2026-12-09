import { useMutation, type MutateOptions } from '@tanstack/react-query'
import { useCallback, useEffect, useRef, useState } from 'react'
import { bookingService, type BookingService } from './bookingService'
import { recallBooking, rememberBooking, tabStorage, type BookingStorage } from './checkoutStorage'
import type { StayRequest } from '@/lib/pricing/types'
import type { BookingRequest, PendingBooking } from './types'

/**
 * Crée la réservation puis part sur la page de paiement Stripe. `submit` n'envoie qu'une fois (un
 * double clic arrive avant que l'état « en cours » ne soit rendu). La réservation créée est gardée
 * dans l'onglet (`storageKey`) : au retour depuis Stripe, rechargée ou non, `resumable` la retrouve
 * pour la reprendre depuis son suivi, jamais une seconde réservation que ses propres nuits feraient
 * refuser. Ses nuits libérées, l'entrée est oubliée et un nouvel envoi est possible.
 */
export function useCreateBooking(storageKey: string, service: BookingService = bookingService, storage: BookingStorage | null = tabStorage()) {
  const sent = useRef(false)
  const [resumable, setResumable] = useState(() => recallBooking(storage, storageKey, new Date()))
  const mutation = useMutation({
    mutationFn: (request: BookingRequest) => service.create(request),
    onSuccess: (booking) => {
      rememberBooking(storage, storageKey, booking)
      window.location.assign(booking.checkout_url)
    },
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

  // Page restaurée par le navigateur au retour de Stripe : la réservation créée est à reprendre.
  useEffect(() => {
    const restored = (event: PageTransitionEvent) => {
      if (!event.persisted) return
      sent.current = false
      setResumable(recallBooking(storage, storageKey, new Date()))
      reset()
    }
    window.addEventListener('pageshow', restored)
    return () => window.removeEventListener('pageshow', restored)
  }, [reset, storage, storageKey])

  return { ...mutation, submit, resumable }
}

/** Devis remisé par un code promo, pour le séjour de l'écran de paiement. */
export function useCouponQuote(slug: string, stay: StayRequest, service: BookingService = bookingService) {
  return useMutation({ mutationFn: (code: string) => service.validateCoupon(slug, stay, code) })
}
