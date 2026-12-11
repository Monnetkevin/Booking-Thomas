import { describe, expect, it } from 'vitest'
import { ApiError } from '@/lib/api'
import { bookingRequest, captchaUsed, checkoutFailure, checkoutMessage, countryOptions, emptyCheckoutForm } from './checkoutForm'

const stay = { arrival: '2026-12-18', departure: '2026-12-21', adults: 2, children: 1, extras: [{ id: 3, quantity: 2 }, { id: 5 }] }

describe('formulaire de paiement', () => {
  it('prépare la réservation : espaces retirés, message vide omis, options du séjour', () => {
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

  it('donne le message général de l’échec', () => {
    expect(checkoutMessage(null)).toBeNull()
    expect(checkoutMessage(new ApiError(409, { message: 'Ces dates ne sont plus disponibles.' }))).toEqual({
      tone: 'warning',
      key: 'checkout.conflict',
      text: 'Ces dates ne sont plus disponibles.',
      conflict: true,
    })
    expect(checkoutMessage(new ApiError(503, {}))).toEqual({ tone: 'danger', key: 'checkout.unavailable' })
    expect(checkoutMessage(new Error('réseau'))).toEqual({ tone: 'danger', key: 'common.error' })
    // Erreurs sur des champs de la page seulement : sous les champs, et rappel général près du bouton.
    expect(checkoutMessage(new ApiError(422, { message: 'x', errors: { email: ['E-mail invalide.'] } }))).toEqual({ tone: 'danger', key: 'checkout.fieldErrors' })
    expect(checkoutMessage(new ApiError(422, { errors: { captcha: ['Vérification échouée.'] } }))?.text).toBe('Vérification échouée.')
    // Champ absent de la page (voyageurs, dates…) ou refus sans champ : message du serveur.
    expect(checkoutMessage(new ApiError(422, { message: 'Trop de voyageurs.', errors: { email: ['x'], adults: ['y'] } }))?.text).toBe('Trop de voyageurs.')
    expect(checkoutMessage(new ApiError(422, { message: 'Code refusé.', code: 'coupon_invalid' }))?.text).toBe('Code refusé.')
  })

  it('ne renouvelle le captcha que si le serveur l’a consommé', () => {
    expect(captchaUsed(new ApiError(422, { errors: { email: ['x'] } }))).toBe(false)
    expect(captchaUsed(new ApiError(422, { errors: { captcha: ['x'] } }))).toBe(true)
    expect(captchaUsed(new ApiError(422, { code: 'coupon_invalid' }))).toBe(true)
    expect(captchaUsed(new ApiError(409, {}))).toBe(true)
    expect(captchaUsed(new Error('réseau'))).toBe(true)
  })
})
