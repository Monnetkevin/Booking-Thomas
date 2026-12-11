import type { BookingStatus } from './types'

export type StatusTone = 'success' | 'warning' | 'danger' | 'info'

/** Rafraîchissement au retour de Stripe : le webhook enregistre le paiement en quelques secondes. */
const RETURN_REFRESH_MS = 3_000
/** Lectures rapides au plus (2 minutes) : au-delà, le paiement tarde, la page ralentit. */
const RETURN_REFRESH_LIMIT = 40
/** Rafraîchissement tant que le paiement est attendu. */
const PENDING_REFRESH_MS = 30_000

/**
 * Paiement encore attendu : en attente, ou expirée alors que le voyageur revient de Stripe (le
 * webhook arrivé après l'expiration reprend la réservation si ses nuits sont libres).
 */
function paymentAwaited(status: BookingStatus, returnedFromPayment: boolean): boolean {
  return status === 'pending' || (returnedFromPayment && status === 'expired')
}

/**
 * Ton et clés de texte du bandeau de la page de suivi. Retour de Stripe (`returnedFromPayment`)
 * alors que le paiement n'est pas encore enregistré : « confirmation en cours », pas « en attente ».
 */
export function bookingStatusView(
  status: BookingStatus,
  returnedFromPayment: boolean,
): { tone: StatusTone; key: `tracking.status.${BookingStatus | 'processing'}` } {
  if (returnedFromPayment && paymentAwaited(status, returnedFromPayment)) return { tone: 'info', key: 'tracking.status.processing' }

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

/**
 * Le paiement peut encore arriver : la page se met à jour d'elle-même, vite au retour de Stripe
 * pendant les `RETURN_REFRESH_LIMIT` premières lectures (`reads`), puis lentement.
 */
export function refreshInterval(status: BookingStatus, returnedFromPayment: boolean, reads: number): number | false {
  if (!paymentAwaited(status, returnedFromPayment)) return false
  return returnedFromPayment && reads < RETURN_REFRESH_LIMIT ? RETURN_REFRESH_MS : PENDING_REFRESH_MS
}
