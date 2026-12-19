import type { Quote, StayRequest } from '@/lib/pricing/types'
import type { CancellationTerms } from '@/site/components/CancellationTiers'
import type { PublicPhoto } from '@/site/catalog/types'

export type BookingStatus = 'pending' | 'awaiting_approval' | 'confirmed' | 'completed' | 'cancelled' | 'expired' | 'declined'

/** Réservation vue par le voyageur depuis son lien signé (GET /api/bookings/{référence}). */
export interface BookingTracking {
  reference: string
  status: BookingStatus
  created_at: string
  /** Échéance : expiration de la demande non payée, puis de la validation par l'hôte. */
  expires_at: string | null
  confirmed_at: string | null
  guest: { name: string; email: string }
  /** check_out_time : heure de départ du séjour (départ tardif convenu, sinon celle du logement). */
  stay: { arrival: string; departure: string; nights: number; adults: number; children: number; check_out_time: string }
  apartment: {
    slug: string
    name: string
    cover: PublicPhoto | null
    check_in_time: string
    check_out_time: string
    /** Rue sans numéro tant que la réservation n'est pas confirmée. */
    address: string
    postal_code: string
    city: string
  }
  price: Quote
  cancellation: CancellationTerms
  /** Confirmation PDF (lien signé), une fois la réservation confirmée. */
  pdf_url: string | null
  /** Remboursement si le voyageur annule aujourd'hui ; null s'il ne peut plus annuler en ligne. */
  refund: GuestRefund | null
  /** Montant remboursé, une fois la réservation annulée. */
  refunded: number | null
}

/** Remboursement calculé par le serveur selon le barème copié dans la réservation (centimes). */
export interface GuestRefund {
  days_before_arrival: number
  /** Part remboursée de l'hébergement et des options ; ménage et taxe de séjour rendus en entier. */
  percent: number
  paid: number
  amount: number
  /** Signature de la route d'annulation. */
  signature: string
}

/** Réservation envoyée par le voyageur (POST /api/bookings) : séjour, coordonnées, CGV, captcha. */
export interface BookingRequest extends StayRequest {
  apartment: string
  name: string
  email: string
  phone: string
  /** Code pays ISO 3166-1 alpha-2 (« FR »). */
  country: string
  message: string | null
  accept_terms: boolean
  /** Caution acceptée, au montant affiché (centimes) ; null : case non cochée ou pas de caution. */
  accepted_deposit: number | null
  captcha_token: string | null
  coupon: string | null
}

/** Demande créée (nuits bloquées seulement au paiement) : page Stripe vers laquelle rediriger. */
export interface PendingBooking {
  reference: string
  status: BookingStatus
  expires_at: string | null
  total: number
  currency: 'EUR'
  checkout_url: string
  tracking_url: string
}
