import { describe, expect, it } from 'vitest'
import { sameOrNext } from './useCatalog'

describe('valeur différée', () => {
  it('garde l’objet courant tant que sa valeur ne change pas (pas de rendu en boucle)', () => {
    const current = { arrival: '2027-06-07', departure: '2027-06-10', adults: 2, children: 0 }

    expect(sameOrNext(current, { ...current })).toBe(current)
    expect(sameOrNext(current, { ...current, adults: 3 })).toEqual({ ...current, adults: 3 })
    expect(sameOrNext(null, current)).toBe(current)
  })
})
