import type { BookingStatus } from './types'

export type StatusTone = 'success' | 'warning' | 'danger' | 'info'

/** Rafraîchissement juste après le paiement : le webhook l'enregistre en quelques secondes. */
const RETURN_REFRESH_MS = 3_000
/** Durée du « juste payé » (2 minutes) : au-delà, le paiement tarde, la page montre le statut tel quel. */
const RETURN_WINDOW_MS = 120_000
/** Rafraîchissement tant que le paiement est attendu. */
const PENDING_REFRESH_MS = 30_000

/** Retour de Stripe (`returnedFromPayment`) il y a moins de 2 minutes (`elapsed` depuis l'ouverture de la page). */
export function justPaid(returnedFromPayment: boolean, elapsed: number): boolean {
  return returnedFromPayment && elapsed < RETURN_WINDOW_MS
}

/**
 * Juste payé, paiement pas encore enregistré : en attente, ou expirée entre-temps (le webhook la
 * reprend si ses nuits sont libres).
 */
function paymentInFlight(status: BookingStatus, paid: boolean): boolean {
  return paid && (status === 'pending' || status === 'expired')
}

/** Ton et clés de texte du bandeau de la page de suivi ; « confirmation en cours » juste après le paiement. */
export function bookingStatusView(status: BookingStatus, paid: boolean): { tone: StatusTone; key: `tracking.status.${BookingStatus | 'processing'}` } {
  if (paymentInFlight(status, paid)) return { tone: 'info', key: 'tracking.status.processing' }

  const tones: Record<BookingStatus, StatusTone> = {
    pending: 'warning',
    awaiting_approval: 'info',
    confirmed: 'success',
    completed: 'info',
    cancelled: 'danger',
    expired: 'danger',
    declined: 'danger',
  }

  return { tone: tones[status], key: `tracking.status.${status}` }
}

/** Le paiement peut encore arriver : la page se met à jour d'elle-même, vite juste après le paiement, puis lentement. */
export function refreshInterval(status: BookingStatus, paid: boolean): number | false {
  if (paymentInFlight(status, paid)) return RETURN_REFRESH_MS
  return status === 'pending' ? PENDING_REFRESH_MS : false
}
