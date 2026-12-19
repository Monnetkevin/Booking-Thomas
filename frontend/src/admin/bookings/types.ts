import type { ExtraChoice } from '@/lib/pricing/types'
export type BookingStatus = 'pending' | 'awaiting_approval' | 'confirmed' | 'completed' | 'cancelled' | 'expired' | 'declined'
export type BookingSource = 'direct' | 'manual'

export const BOOKING_STATUSES: BookingStatus[] = ['pending', 'awaiting_approval', 'confirmed', 'completed', 'cancelled', 'expired', 'declined']

/** Onglets de la liste : à venir, en cours, terminées, annulées (null : toutes). */
export type BookingStage = 'to_approve' | 'upcoming' | 'ongoing' | 'past' | 'cancelled'
export const BOOKING_STAGES: BookingStage[] = ['to_approve', 'upcoming', 'ongoing', 'past', 'cancelled']

export type PaymentState = 'awaiting' | 'unpaid' | 'paid' | 'partially_refunded' | 'refunded'

/** Ligne de la liste des réservations. */
export interface BookingListItem {
  reference: string
  apartment: { id: number; name: string | null }
  guest_name: string
  arrival: string
  departure: string
  nights: number
  guests: number
  status: BookingStatus
  source: BookingSource
  total_amount: number
  created_at: string | null
  /** Donné dans la liste seulement. */
  payment_state?: PaymentState | null
}

export interface RefundProposal {
  days_before_arrival: number
  percent: number
  by_policy: number
  paid: number
  amount: number
  /** Part rendue sur la carte (Stripe). */
  card: number
  /** Part à verser hors ligne (réglée hors application). */
  offline: number
}

/** Fiche complète d'une réservation. */
export interface BookingDetail extends BookingListItem {
  /** Absent pour certaines réservations saisies à la main. */
  guest_email: string | null
  guest_phone: string | null
  guest_country: string | null
  guest_message: string | null
  locale: string
  adults: number
  children: number
  housekeeping_notes: string | null
  /** Heure de départ convenue (« 14:00 », départ tardif) ; null = heure du logement. */
  check_out_time: string | null
  /** Heure de départ du logement, affichée par défaut. */
  apartment_check_out_time: string
  accommodation_amount: number
  cleaning_fee: number
  extras_amount: number
  tourist_tax: number
  discount_amount: number
  price_lines: Array<{ type: string; label: string; amount: number }>
  cancellation_policy: { policy: string; tiers: Array<{ days_before: number; refund_percent: number }> }
  payments: BookingPayment[]
  /** Réservation payée à valider : refusée automatiquement à cette échéance (sinon null). */
  approval_deadline: string | null
  confirmed_at: string | null
  cancelled_at: string | null
  /** Voyageur anonymisé (RGPD) : coordonnées effacées. */
  anonymized_at: string | null
  refund_proposal: RefundProposal | null
  /** Encaissé net qui reste à rembourser, et la part de la carte (Stripe) ; null : rien à rembourser. */
  refundable: Refundable | null
  /** Caution par carte ; null : réservation sans caution. */
  deposit: BookingDeposit | null
  /** Dernier message écrit au voyageur depuis la fiche. */
  last_message_at: string | null
  history: BookingHistoryEvent[]
}

export interface BookingPayment {
  id: number
  type: 'payment' | 'refund' | 'deposit' | 'deposit_refund'
  status: 'pending' | 'authorized' | 'succeeded' | 'failed' | 'canceled'
  amount: number
  /** Motif d'un débit de la caution. */
  reason: string | null
  /** Ce qui peut encore être rendu sur un débit de la caution ; 0 pour les autres mouvements. */
  deposit_refundable: number
  /** Débit payé par le voyageur avec un lien de paiement. */
  deposit_link: boolean
  created_at: string | null
}

/** État de la caution (centimes) : acceptée, débitée (remboursements déduits), encore débitable. */
export interface BookingDeposit {
  amount: number
  charged: number
  remaining: number
  /** Dernier jour pour débiter, inclus. */
  deadline: string
  /** Débit possible aujourd'hui (séjour commencé, délai non dépassé, carte enregistrée, aucun lien en attente). */
  chargeable: boolean
  /** Carte retirée de Stripe : plus aucun débit possible. */
  card_removed: boolean
  accepted_at: string | null
}

/** Débit de la caution, ou lien de paiement (centimes) ; le motif est envoyé au voyageur. */
export interface DepositChargeInput {
  amount: number
  reason: string
  /** Un double envoi avec la même clé ne débite qu'une fois. */
  key: string
}

/** Remboursement, en tout ou partie, d'un débit de la caution. */
export interface DepositRefundInput {
  payment_id: number
  amount: number
  /** Versé hors application (virement, espèces) plutôt que sur la carte. */
  offline: boolean
  key: string
}

/** Ce que l'hôte peut encore rembourser (centimes) : hors ligne au plus l'encaissé, sur la carte au plus ce qui reste de son débit. */
export interface Refundable {
  paid: number
  /** Ce que la carte peut encore rendre ; null : réservation réglée hors ligne. */
  card: number | null
}

/** Remboursement par l'hôte, total ou partiel (centimes). */
export interface RefundInput {
  amount: number
  /** Message au voyageur, dans l'e-mail ; seulement s'il est prévenu (jamais au journal). */
  message: string | null
  notify_guest: boolean
  /** Versé hors application (virement, espèces), même payée par carte. */
  offline: boolean
  /** Créée à l'ouverture de la fenêtre : un double envoi rend le même remboursement. */
  key: string
}

/** Message libre au voyageur ; les fichiers ne sont pas conservés sur le site. */
export interface GuestMessageInput {
  subject: string
  text: string
  files: File[]
}

export interface BookingHistoryEvent {
  event: 'created' | 'paid' | 'refunded' | 'payment_failed' | 'refund_failed' | 'deposit_charged' | 'deposit_refunded' | 'message_sent' | 'confirmed' | 'updated' | 'cancelled' | 'declined' | 'arrival' | 'departure'
  at: string
  /** Auteur (compte du back-office), si l'action vient de l'administration. */
  by: string | null
  amount: number | null
  /** Objet d'un message au voyageur. */
  detail: string | null
  /** Arrivée ou départ pas encore arrivés. */
  upcoming: boolean
}

export interface BookingFilters {
  status?: BookingStatus
  apartment_id?: number
  source?: BookingSource
  from?: string
  to?: string
  search?: string
  stage?: BookingStage
}

export interface BookingListPage {
  data: BookingListItem[]
  meta: { current_page: number; last_page: number; total: number; counts: Record<'all' | BookingStage, number> }
}

export interface ManualBookingInput {
  apartment_id: number
  arrival: string
  departure: string
  adults: number
  children: number
  guest_name: string
  guest_email: string | null
  guest_phone: string | null
  locale: 'fr' | 'en'
  housekeeping_notes: string | null
  /** Total fixé par l'hôte, en centimes ; null pour le prix calculé. */
  total_amount: number | null
  paid: boolean
  send_confirmation: boolean
  /** Options choisies par l'hôte (sans délai de commande). */
  extras: ExtraChoice[]
}

export interface GuestInput {
  guest_name?: string
  guest_email?: string | null
  guest_phone?: string | null
  guest_country?: string | null
  housekeeping_notes?: string | null
  check_out_time?: string | null
}
