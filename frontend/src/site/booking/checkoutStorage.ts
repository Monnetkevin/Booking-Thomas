import type { PendingBooking } from './types'

export type BookingStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>

/** Ce que l'onglet garde d'une réservation créée : son suivi et la fermeture de sa page Stripe. */
export interface RememberedBooking {
  tracking_url: string
  checkout_expires_at: string | null
}

/** Stockage de l'onglet, ou null si le navigateur le refuse (le parcours continue sans). */
export function tabStorage(): BookingStorage | null {
  try {
    return window.sessionStorage
  } catch {
    return null
  }
}

/** Clé d'une réservation créée depuis l'écran de paiement : logement et séjour. */
export function pendingBookingKey(slug: string, stay: { arrival: string; departure: string; adults: number; children: number }): string {
  return `reservation:${slug}:${stay.arrival}:${stay.departure}:${stay.adults}:${stay.children}`
}

/** Garde la réservation créée : un retour arrière depuis Stripe la retrouve. Échec ignoré. */
export function rememberBooking(storage: BookingStorage | null, key: string, booking: PendingBooking): void {
  const remembered: RememberedBooking = { tracking_url: booking.tracking_url, checkout_expires_at: booking.checkout_expires_at }
  try {
    storage?.setItem(key, JSON.stringify(remembered))
  } catch {
    // Stockage plein ou refusé : pas de reprise par retour arrière, la page de suivi reste.
  }
}

/** Réservation gardée dont la page Stripe est encore ouverte, sinon null (une entrée échue est oubliée). */
export function recallBooking(storage: BookingStorage | null, key: string, now: Date): RememberedBooking | null {
  try {
    const booking = JSON.parse(storage?.getItem(key) ?? 'null') as RememberedBooking | null
    if (!booking) return null
    if (booking.checkout_expires_at !== null && new Date(booking.checkout_expires_at) <= now) {
      storage?.removeItem(key)
      return null
    }
    return booking
  } catch {
    return null
  }
}
