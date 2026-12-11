import { describe, expect, it } from 'vitest'
import { extrasFromParam, isValidStay, searchFromParams, searchToParams, stayFromParams, stayToParams } from './searchParams'

describe('paramètres d’URL', () => {
  it('lit une recherche complète et ignore une recherche incohérente', () => {
    expect(searchFromParams(new URLSearchParams('arrivee=2026-12-04&depart=2026-12-07&voyageurs=3'))).toEqual({
      arrival: '2026-12-04',
      departure: '2026-12-07',
      guests: 3,
    })
    expect(searchFromParams(new URLSearchParams('arrivee=2026-12-07&depart=2026-12-04'))).toBeNull()
    expect(searchFromParams(new URLSearchParams('arrivee=demain&depart=2026-12-04'))).toBeNull()
  })

  it('borne le nombre de voyageurs', () => {
    expect(searchFromParams(new URLSearchParams('arrivee=2026-12-04&depart=2026-12-07&voyageurs=99'))?.guests).toBe(20)
  })

  it('fait l’aller-retour', () => {
    const criteria = { arrival: '2026-12-04', departure: '2026-12-07', guests: 2 }
    expect(searchFromParams(searchToParams(criteria))).toEqual(criteria)
  })

  it('reprend les voyageurs de la recherche comme adultes sur la fiche', () => {
    expect(stayFromParams(new URLSearchParams('arrivee=2026-12-04&depart=2026-12-07&voyageurs=3'))).toEqual({
      arrival: '2026-12-04',
      departure: '2026-12-07',
      adults: 3,
      children: 0,
    })
    expect(stayToParams({ arrival: '2026-12-04', departure: null, adults: 2, children: 1 }).toString()).toBe(
      'arrivee=2026-12-04&adultes=2&enfants=1',
    )
  })

  it('valide un séjour saisi : deux dates, départ après l’arrivée', () => {
    expect(isValidStay('2026-12-04', '2026-12-07')).toBe(true)
    expect(isValidStay('2026-12-07', '2026-12-07')).toBe(false)
    expect(isValidStay('2026-12-07', '2026-12-04')).toBe(false)
    expect(isValidStay('', '2026-12-04')).toBe(false)
  })
})

describe('options dans l’URL', () => {
  it('lit et écrit les options choisies avec leur quantité', () => {
    const params = new URLSearchParams('arrivee=2027-06-07&depart=2027-06-10&adultes=2&options=3x2,5')
    const stay = stayFromParams(params)

    expect(stay.extras).toEqual([{ id: 3, quantity: 2 }, { id: 5 }])
    expect(stayToParams(stay).get('options')).toBe('3x2,5')
  })

  it('ignore les entrées invalides ou en double, et n’écrit rien sans option', () => {
    expect(extrasFromParam('0,abc,4x0,4x150,4x2,4,-1')).toEqual([{ id: 4, quantity: 2 }])
    expect(stayFromParams(new URLSearchParams('arrivee=2027-06-07&depart=2027-06-10')).extras).toBeUndefined()
    expect(stayToParams({ arrival: '2027-06-07', departure: '2027-06-10', adults: 2, children: 0, extras: [] }).has('options')).toBe(false)
  })
})
