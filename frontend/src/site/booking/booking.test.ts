import { describe, expect, it } from 'vitest'
import type { HttpClient, HttpRequestOptions } from '@/lib/http'
import { createBookingService } from './bookingService'
import type { BookingRequest } from './types'
import { bookingStatusView, refreshInterval } from './bookingStatus'

describe('suivi de réservation', () => {
  it('appelle l’API avec la référence et la signature du lien', async () => {
    const calls: string[] = []
    const client: HttpClient = {
      request: async <T>(path: string) => {
        calls.push(path)
        return { data: { reference: 'BT-ABCD2345' } } as T
      },
    }

    const booking = await createBookingService(client).track('BT-ABCD2345', 'a b+c')

    expect(booking.reference).toBe('BT-ABCD2345')
    expect(calls).toEqual(['/bookings/BT-ABCD2345?signature=a+b%2Bc'])
  })

  it('annule avec la signature de la route d’annulation et le remboursement affiché', async () => {
    const calls: Array<{ path: string; options?: HttpRequestOptions }> = []
    const client: HttpClient = {
      request: async <T>(path: string, options?: HttpRequestOptions) => {
        calls.push({ path, options })
        return { data: { reference: 'BT-1', status: 'cancelled' } } as T
      },
    }

    const booking = await createBookingService(client).cancel('BT-1', 's+g', 19500)

    expect(booking.status).toBe('cancelled')
    expect(calls).toEqual([{ path: '/bookings/BT-1/cancel?signature=s%2Bg', options: { method: 'POST', body: { refund: 19500 } } }])
  })

  it('envoie la réservation en POST /bookings et renvoie la page de paiement', async () => {
    const calls: Array<{ path: string; options?: HttpRequestOptions }> = []
    const client: HttpClient = {
      request: async <T>(path: string, options?: HttpRequestOptions) => {
        calls.push({ path, options })
        return { data: { reference: 'BT-1', checkout_url: 'https://checkout.stripe.test/c/1' } } as T
      },
    }
    const request: BookingRequest = {
      apartment: 'le-cocon',
      arrival: '2026-12-18',
      departure: '2026-12-21',
      adults: 2,
      children: 0,
      name: 'Camille Martin',
      email: 'camille@example.com',
      phone: '0600000000',
      country: 'FR',
      message: null,
      accept_terms: true,
      captcha_token: null,
      coupon: null,
    }

    const booking = await createBookingService(client).create(request)

    expect(calls).toEqual([{ path: '/bookings', options: { method: 'POST', body: request } }])
    expect(booking.checkout_url).toBe('https://checkout.stripe.test/c/1')
  })

  it('valide un code promo en POST /coupons/validate et renvoie le devis remisé', async () => {
    const calls: Array<{ path: string; options?: HttpRequestOptions }> = []
    const client: HttpClient = {
      request: async <T>(path: string, options?: HttpRequestOptions) => {
        calls.push({ path, options })
        return { data: { total: 25000 } } as T
      },
    }
    const stay = { arrival: '2026-12-18', departure: '2026-12-21', adults: 2, children: 0 }

    const quote = await createBookingService(client).validateCoupon('le-cocon', stay, 'LOFT4')

    expect(calls).toEqual([{ path: '/coupons/validate', options: { method: 'POST', body: { apartment: 'le-cocon', ...stay, code: 'LOFT4' } } }])
    expect(quote.total).toBe(25000)
  })

  it('associe un ton à chaque statut', () => {
    expect(bookingStatusView('pending', false)).toEqual({ tone: 'warning', key: 'tracking.status.pending' })
    expect(bookingStatusView('confirmed', false).tone).toBe('success')
    expect(bookingStatusView('expired', false).tone).toBe('danger')
  })

  it('annonce « confirmation en cours » au retour de Stripe tant que le paiement n’est pas enregistré', () => {
    expect(bookingStatusView('pending', true)).toEqual({ tone: 'info', key: 'tracking.status.processing' })
    // Expirée avant l'arrivée du webhook : le paiement fait sur Stripe la reprendra.
    expect(bookingStatusView('expired', true)).toEqual({ tone: 'info', key: 'tracking.status.processing' })
    expect(bookingStatusView('awaiting_approval', true)).toEqual({ tone: 'info', key: 'tracking.status.awaiting_approval' })
  })

  it('rafraîchit vite au retour de Stripe (2 minutes au plus), lentement en attente de paiement, plus ensuite', () => {
    expect(refreshInterval('pending', true, 1)).toBe(3_000)
    expect(refreshInterval('pending', true, 40)).toBe(30_000)
    expect(refreshInterval('pending', false, 1)).toBe(30_000)
    expect(refreshInterval('expired', true, 1)).toBe(3_000)
    expect(refreshInterval('expired', false, 1)).toBe(false)
    expect(refreshInterval('awaiting_approval', true, 1)).toBe(false)
    expect(refreshInterval('confirmed', false, 1)).toBe(false)
  })
})
