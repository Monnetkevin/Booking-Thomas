import { describe, expect, it } from 'vitest'
import { pendingBookingKey, recallBooking, rememberBooking } from './checkoutStorage'
import type { PendingBooking } from './types'

function memoryStorage(): Pick<Storage, 'getItem' | 'setItem' | 'removeItem'> {
  const items = new Map<string, string>()
  return {
    getItem: (key) => items.get(key) ?? null,
    setItem: (key, value) => void items.set(key, value),
    removeItem: (key) => void items.delete(key),
  }
}

/** Stockage refusé par le navigateur (navigation privée, quota). */
const brokenStorage: Pick<Storage, 'getItem' | 'setItem' | 'removeItem'> = {
  getItem: () => {
    throw new Error('SecurityError')
  },
  setItem: () => {
    throw new Error('QuotaExceededError')
  },
  removeItem: () => {
    throw new Error('SecurityError')
  },
}

const booking: PendingBooking = {
  reference: 'BT-1',
  status: 'pending',
  expires_at: '2027-06-07T10:40:00+00:00',
  checkout_expires_at: '2027-06-07T10:31:00+00:00',
  total: 26500,
  currency: 'EUR',
  checkout_url: 'https://checkout.stripe.test/c/1',
  tracking_url: 'https://exemple.fr/reservation/BT-1?signature=s',
}
const stay = { arrival: '2027-06-07', departure: '2027-06-10', adults: 2, children: 0 }

describe('réservation gardée dans l’onglet', () => {
  it('distingue les séjours', () => {
    expect(pendingBookingKey('le-cocon', stay)).not.toBe(pendingBookingKey('le-cocon', { ...stay, adults: 3 }))
    expect(pendingBookingKey('le-cocon', stay)).not.toBe(pendingBookingKey('nid-doux', stay))
  })

  it('ne garde que le lien de suivi, jusqu’à la fermeture de la page Stripe', () => {
    const storage = memoryStorage()
    const key = pendingBookingKey('le-cocon', stay)
    rememberBooking(storage, key, booking)

    expect(JSON.parse(storage.getItem(key) ?? '')).toEqual({ tracking_url: booking.tracking_url, checkout_expires_at: booking.checkout_expires_at })
    expect(recallBooking(storage, key, new Date('2027-06-07T10:30:00+00:00'))?.tracking_url).toBe(booking.tracking_url)
    // Page Stripe fermée, même si les nuits sont encore retenues : oubliée, nouvelle réservation possible.
    expect(recallBooking(storage, key, new Date('2027-06-07T10:32:00+00:00'))).toBeNull()
    expect(storage.getItem(key)).toBeNull()
  })

  it('ignore une entrée illisible, absente, ou un stockage indisponible', () => {
    const storage = memoryStorage()
    storage.setItem('x', '{pas du json')

    expect(recallBooking(storage, 'x', new Date())).toBeNull()
    expect(recallBooking(storage, 'absente', new Date())).toBeNull()
    expect(recallBooking(null, 'x', new Date())).toBeNull()
    expect(recallBooking(brokenStorage, 'x', new Date())).toBeNull()
    expect(() => rememberBooking(brokenStorage, 'x', booking)).not.toThrow()
    expect(() => rememberBooking(null, 'x', booking)).not.toThrow()
  })
})
