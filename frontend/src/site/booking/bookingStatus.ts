import type { BookingStatus } from './types'

export type StatusTone = 'success' | 'warning' | 'danger' | 'info'

/** Rafraîchissement au retour de Stripe : le webhook enregistre le paiement en quelques secondes. */
const RETURN_REFRESH_MS = 3_000
/** Rafraîchissement tant que le paiement est attendu. */
const PENDING_REFRESH_MS = 30_000

/**
 * Ton et clés de texte du bandeau de la page de suivi. Retour de Stripe (`returnedFromPayment`)
 * alors que le paiement n'est pas encore enregistré : « confirmation en cours », pas « en attente ».
 */
export function bookingStatusView(
  status: BookingStatus,
  returnedFromPayment: boolean,
): { tone: StatusTone; key: `tracking.status.${BookingStatus | 'processing'}` } {
  if (status === 'pending' && returnedFromPayment) return { tone: 'info', key: 'tracking.status.processing' }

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

/** Le paiement peut encore arriver : la page se met à jour d'elle-même, vite au retour de Stripe. */
export function refreshInterval(status: BookingStatus, returnedFromPayment: boolean): number | false {
  if (status !== 'pending') return false
  return returnedFromPayment ? RETURN_REFRESH_MS : PENDING_REFRESH_MS
}
