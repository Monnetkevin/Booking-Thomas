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

const booking: PendingBooking = {
  reference: 'BT-1',
  status: 'pending',
  expires_at: '2027-06-07T10:40:00+00:00',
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

  it('retrouve la réservation tant que ses nuits sont retenues', () => {
    const storage = memoryStorage()
    const key = pendingBookingKey('le-cocon', stay)
    rememberBooking(storage, key, booking)

    expect(recallBooking(storage, key, new Date('2027-06-07T10:39:00+00:00'))).toEqual(booking)
    expect(recallBooking(storage, key, new Date('2027-06-07T10:41:00+00:00'))).toBeNull()
    // Expirée : oubliée.
    expect(storage.getItem(key)).toBeNull()
  })

  it('ignore une entrée illisible ou absente', () => {
    const storage = memoryStorage()
    storage.setItem('x', '{pas du json')

    expect(recallBooking(storage, 'x', new Date())).toBeNull()
    expect(recallBooking(storage, 'absente', new Date())).toBeNull()
  })
})
