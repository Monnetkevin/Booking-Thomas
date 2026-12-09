import type { PendingBooking } from './types'

type BookingStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>

/** Clé d'une réservation créée depuis l'écran de paiement : logement et séjour. */
export function pendingBookingKey(slug: string, stay: { arrival: string; departure: string; adults: number; children: number }): string {
  return `reservation:${slug}:${stay.arrival}:${stay.departure}:${stay.adults}:${stay.children}`
}

/** Garde la réservation créée dans l'onglet : un retour arrière depuis Stripe la retrouve. */
export function rememberBooking(storage: BookingStorage, key: string, booking: PendingBooking): void {
  storage.setItem(key, JSON.stringify(booking))
}

/** Réservation gardée dont les nuits sont encore retenues, sinon null (une entrée expirée est oubliée). */
export function recallBooking(storage: BookingStorage, key: string, now: Date): PendingBooking | null {
  let booking: PendingBooking | null = null
  try {
    booking = JSON.parse(storage.getItem(key) ?? 'null') as PendingBooking | null
  } catch {
    return null
  }
  if (!booking) return null
  if (booking.expires_at !== null && new Date(booking.expires_at) <= now) {
    storage.removeItem(key)
    return null
  }

  return booking
}
