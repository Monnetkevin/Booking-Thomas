import { http, type DownloadedFile, type FileDownloader, type HttpClient } from '@/lib/http'
import type { BookingDetail, BookingFilters, BookingListPage, DepositChargeInput, DepositRefundInput, GuestInput, GuestMessageInput, ManualBookingInput, RefundInput } from './types'

export interface AdminBookingService {
  list(filters: BookingFilters, page: number): Promise<BookingListPage>
  /** Liste filtrée en CSV, téléchargée par le client HTTP. */
  downloadCsv(filters: BookingFilters): Promise<DownloadedFile>
  get(reference: string): Promise<BookingDetail>
  create(input: ManualBookingInput): Promise<BookingDetail>
  update(reference: string, input: GuestInput): Promise<BookingDetail>
  cancel(reference: string, notifyGuest: boolean): Promise<BookingDetail>
  /** Valide une réservation payée : calendriers relus, carte débitée, confirmation envoyée. */
  approve(reference: string): Promise<BookingDetail>
  /** Refuse une réservation payée : autorisation annulée, nuits libérées, voyageur prévenu. */
  decline(reference: string): Promise<BookingDetail>
  /** Remboursement par l'hôte, sans toucher à la réservation ; plus que l'encaissé : ApiError 422. */
  refund(reference: string, input: RefundInput): Promise<BookingDetail>
  /** Débite la caution sur la carte enregistrée ; refus de la banque : ApiError « deposit_declined », rien n'est débité. */
  chargeDeposit(reference: string, input: DepositChargeInput): Promise<void>
  /** Envoie au voyageur un lien de paiement du même montant, quand sa banque a refusé le débit. */
  sendDepositLink(reference: string, input: DepositChargeInput): Promise<void>
  refundDeposit(reference: string, input: DepositRefundInput): Promise<void>
  /** Écrit au voyageur, avec photos ou PDF ; envoi non confirmé par la messagerie : ApiError 502. */
  messageGuest(reference: string, input: GuestMessageInput): Promise<void>
  resendConfirmation(reference: string): Promise<void>
  /** Confirmation PDF, téléchargée par le client HTTP (session expirée → 401 comme ailleurs). */
  downloadPdf(reference: string): Promise<DownloadedFile>
  /** Données du voyageur (RGPD) : toutes ses réservations et ses messages, en JSON. */
  downloadGuestData(reference: string): Promise<DownloadedFile>
  /** Anonymise le voyageur (RGPD) ; refusé tant qu'un de ses séjours n'est pas terminé. */
  anonymize(reference: string): Promise<BookingDetail>
}

/** Paramètres de la liste, sans les filtres vides. */
export function bookingQuery(filters: BookingFilters, page: number): string {
  const params = new URLSearchParams({ page: String(page) })
  for (const [key, value] of Object.entries(filters)) {
    if (value !== undefined && value !== null && value !== '') params.set(key, String(value))
  }
  return params.toString()
}

/** Réservations du back-office, sans React ni cache. */
export function createAdminBookingService(client: HttpClient & FileDownloader): AdminBookingService {
  const unwrap = async <T>(promise: Promise<{ data: T }>) => (await promise).data
  const path = (reference: string) => `/admin/bookings/${encodeURIComponent(reference)}`

  return {
    list: (filters, page) => client.request(`/admin/bookings?${bookingQuery(filters, page)}`),
    downloadCsv: (filters) => client.download(`/admin/bookings.csv?${bookingQuery(filters, 1)}`),
    get: (reference) => unwrap(client.request(path(reference))),
    create: (input) => unwrap(client.request('/admin/bookings', { method: 'POST', body: input })),
    update: (reference, input) => unwrap(client.request(path(reference), { method: 'PATCH', body: input })),
    cancel: (reference, notifyGuest) => unwrap(client.request(`${path(reference)}/cancel`, { method: 'POST', body: { notify_guest: notifyGuest } })),
    approve: (reference) => unwrap(client.request(`${path(reference)}/approve`, { method: 'POST' })),
    decline: (reference) => unwrap(client.request(`${path(reference)}/decline`, { method: 'POST' })),
    refund: (reference, input) => unwrap(client.request(`${path(reference)}/refunds`, { method: 'POST', body: input })),
    chargeDeposit: (reference, input) => client.request<void>(`${path(reference)}/deposit-charges`, { method: 'POST', body: input }),
    sendDepositLink: (reference, input) => client.request<void>(`${path(reference)}/deposit-links`, { method: 'POST', body: input }),
    refundDeposit: (reference, input) => client.request<void>(`${path(reference)}/deposit-refunds`, { method: 'POST', body: input }),
    messageGuest: (reference, { subject, text, files }) => {
      const form = new FormData()
      form.append('subject', subject)
      form.append('text', text)
      files.forEach((file) => form.append('files[]', file))
      return client.request<void>(`${path(reference)}/messages`, { method: 'POST', body: form })
    },
    resendConfirmation: (reference) => client.request<void>(`${path(reference)}/resend-confirmation`, { method: 'POST' }),
    downloadPdf: (reference) => client.download(`${path(reference)}/pdf`),
    downloadGuestData: (reference) => client.download(`${path(reference)}/guest-data`),
    anonymize: (reference) => unwrap(client.request(`${path(reference)}/anonymize`, { method: 'POST' })),
  }
}

export const adminBookingService = createAdminBookingService(http)
