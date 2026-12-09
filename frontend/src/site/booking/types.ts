import type { Quote, StayRequest } from '@/lib/pricing/types'
import type { CancellationTerms } from '@/site/components/CancellationTiers'
import type { PublicPhoto } from '@/site/catalog/types'

export type BookingStatus = 'pending' | 'awaiting_approval' | 'confirmed' | 'completed' | 'cancelled' | 'expired' | 'declined'

/** Réservation vue par le voyageur depuis son lien signé (GET /api/bookings/{référence}). */
export interface BookingTracking {
  reference: string
  status: BookingStatus
  created_at: string
  /** Fin de la retenue des nuits, tant que le paiement est attendu. */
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
  /** Page de paiement Stripe à reprendre, tant qu'elle est ouverte et la réservation en attente. */
  checkout_url: string | null
  /** Échéance de paiement : fermeture de la page Stripe, avant la libération des nuits (expires_at). */
  checkout_expires_at: string | null
  /** Confirmation PDF (lien signé), une fois la réservation confirmée. */
  pdf_url: string | null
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
  captcha_token: string | null
  coupon: string | null
}

/** Réservation créée, nuits retenues le temps du paiement : page Stripe vers laquelle rediriger. */
export interface PendingBooking {
  reference: string
  status: BookingStatus
  expires_at: string | null
  total: number
  currency: 'EUR'
  checkout_url: string
  tracking_url: string
}
