import { http, type HttpClient } from '@/lib/http'
import type { BookingRequest, BookingTracking, PendingBooking } from './types'

export interface BookingService {
  /** Réservation d'un voyageur ; la signature vient du lien reçu par e-mail. */
  track(reference: string, signature: string): Promise<BookingTracking>
  /** Réservation en attente de paiement et page Stripe où payer. */
  create(request: BookingRequest): Promise<PendingBooking>
}

export function createBookingService(client: HttpClient): BookingService {
  return {
    track: async (reference, signature) =>
      (
        await client.request<{ data: BookingTracking }>(
          `/bookings/${encodeURIComponent(reference)}?${new URLSearchParams({ signature })}`,
        )
      ).data,
    create: async (request) => (await client.request<{ data: PendingBooking }>('/bookings', { method: 'POST', body: request })).data,
  }
}

export const bookingService = createBookingService(http)
