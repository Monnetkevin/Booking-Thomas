import { http, type HttpClient } from '@/lib/http'
import type { Quote, StayRequest } from '@/lib/pricing/types'
import type { BookingRequest, BookingTracking, PendingBooking } from './types'

export interface BookingService {
  /** Réservation d'un voyageur ; la signature vient du lien reçu par e-mail. */
  track(reference: string, signature: string): Promise<BookingTracking>
  /** Réservation en attente de paiement et page Stripe où payer. */
  create(request: BookingRequest): Promise<PendingBooking>
  /** Annule la réservation au remboursement affiché ; montant changé : ApiError 409 « refund_changed ». */
  cancel(reference: string, signature: string, refund: number): Promise<BookingTracking>
  /** Devis du séjour avec le code promo appliqué ; code refusé : ApiError 422 et son message. */
  validateCoupon(slug: string, stay: StayRequest, code: string): Promise<Quote>
}

export function createBookingService(client: HttpClient): BookingService {
  return {
    track: async (reference, signature) =>
      (
        await client.request<{ data: BookingTracking }>(
          `/bookings/${encodeURIComponent(reference)}?${new URLSearchParams({ signature })}`,
        )
      ).data,
    cancel: async (reference, signature, refund) =>
      (
        await client.request<{ data: BookingTracking }>(
          `/bookings/${encodeURIComponent(reference)}/cancel?${new URLSearchParams({ signature })}`,
          { method: 'POST', body: { refund } },
        )
      ).data,
    validateCoupon: async (slug, stay, code) =>
      (await client.request<{ data: Quote }>('/coupons/validate', { method: 'POST', body: { apartment: slug, ...stay, code } })).data,
    create: async (request) => (await client.request<{ data: PendingBooking }>('/bookings', { method: 'POST', body: request })).data,
  }
}

export const bookingService = createBookingService(http)
