import { describe, expect, it } from 'vitest'
import { ApiError } from '@/lib/api'
import { bookingRequest, checkoutMessage, countryOptions, emptyCheckoutForm } from './checkoutForm'

const stay = { arrival: '2026-12-18', departure: '2026-12-21', adults: 2, children: 1, extras: [{ id: 3, quantity: 2 }, { id: 5 }] }

describe('formulaire de paiement', () => {
  it('prépare la réservation : espaces retirés, message vide omis, options du séjour', () => {
    const request = bookingRequest(
      'le-cocon',
      stay,
      { ...emptyCheckoutForm, name: '  Camille Martin ', email: ' camille@example.com', phone: '06 00 00 00 00 ', message: '  ', acceptTerms: true, acceptedDeposit: 40000 },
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
      accepted_deposit: 40000,
      captcha_token: 'jeton',
      coupon: 'LOFT4',
    })
  })

  it('liste les pays dans la langue de la page, triés', () => {
    const options = countryOptions('fr')
    const labels = options.map((option) => option.label)

    expect(options).toContainEqual({ value: 'FR', label: 'France' })
    expect(options).toContainEqual({ value: 'GB', label: 'Royaume-Uni' })
    expect(labels).toEqual([...labels].sort((a, b) => a.localeCompare(b, 'fr')))
  })

  it('donne le message général de l’échec', () => {
    expect(checkoutMessage(null)).toBeNull()
    expect(checkoutMessage(new ApiError(409, { message: 'Ces dates ne sont plus disponibles.' }))).toEqual({
      tone: 'warning',
      key: 'checkout.conflict',
      text: 'Ces dates ne sont plus disponibles.',
    })
    expect(checkoutMessage(new ApiError(503, {}))).toEqual({ tone: 'danger', key: 'checkout.unavailable' })
    expect(checkoutMessage(new Error('réseau'))).toEqual({ tone: 'danger', key: 'common.error' })
    // Champs à corriger : résumé du serveur près du bouton, sinon message général.
    expect(checkoutMessage(new ApiError(422, { message: 'E-mail invalide. (et 1 autre erreur)', errors: { email: ['E-mail invalide.'] } }))).toEqual({
      tone: 'danger',
      key: 'checkout.fieldErrors',
      text: 'E-mail invalide. (et 1 autre erreur)',
    })
    expect(checkoutMessage(new ApiError(422, { message: 'Code refusé.', code: 'coupon_invalid' }))?.text).toBe('Code refusé.')
    expect(checkoutMessage(new ApiError(422, {}))?.text).toBeUndefined()
  })
})
