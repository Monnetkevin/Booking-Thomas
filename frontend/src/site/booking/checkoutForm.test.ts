import { describe, expect, it } from 'vitest'
import { ApiError } from '@/lib/api'
import { bookingRequest, checkoutFailure, countryOptions, emptyCheckoutForm } from './checkoutForm'

const stay = { arrival: '2026-12-18', departure: '2026-12-21', adults: 2, children: 1 }

describe('formulaire de paiement', () => {
  it('prépare la réservation : espaces retirés, message vide omis', () => {
    const request = bookingRequest(
      'le-cocon',
      stay,
      { ...emptyCheckoutForm, name: '  Camille Martin ', email: ' camille@example.com', phone: '06 00 00 00 00 ', message: '  ', acceptTerms: true },
      'jeton',
      'LOFT4',
    )

    expect(request).toEqual({
      apartment: 'le-cocon',
      ...stay,
      name: 'Camille Martin',
      email: 'camille@example.com',
      phone: '06 00 00 00 00',
      country: 'FR',
      message: null,
      accept_terms: true,
      captcha_token: 'jeton',
      coupon: 'LOFT4',
    })
  })

  it('classe les échecs de la réservation', () => {
    expect(checkoutFailure(null)).toBeNull()
    expect(checkoutFailure(new ApiError(422, {}))).toBe('fields')
    expect(checkoutFailure(new ApiError(409, {}))).toBe('conflict')
    expect(checkoutFailure(new ApiError(503, {}))).toBe('unavailable')
    expect(checkoutFailure(new Error('réseau'))).toBe('other')
  })

  it('liste les pays dans la langue de la page, triés', () => {
    const options = countryOptions('fr')
    const labels = options.map((option) => option.label)

    expect(options).toContainEqual({ value: 'FR', label: 'France' })
    expect(options).toContainEqual({ value: 'GB', label: 'Royaume-Uni' })
    expect(labels).toEqual([...labels].sort((a, b) => a.localeCompare(b, 'fr')))
  })
})
