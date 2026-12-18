import { describe, expect, it } from 'vitest'
import type { PublicExtra } from '@/site/catalog/types'
import { availableChoices, quantityOf, withQuantity } from './extraChoices'

const champagne: PublicExtra = { id: 3, name: 'Champagne', description: null, price: 4500, pricing: 'per_unit', max_quantity: 3 }
const menage: PublicExtra = { id: 5, name: 'Ménage en cours de séjour', description: null, price: 3000, pricing: 'per_stay', max_quantity: 1 }

describe('choix des options', () => {
  it('ajoute, change la quantité et retire une option', () => {
    const one = withQuantity([], champagne, 1)
    expect(one).toEqual([{ id: 3, quantity: 1 }])
    expect(quantityOf(withQuantity(one, champagne, 2), 3)).toBe(2)
    expect(withQuantity(one, champagne, 0)).toEqual([])
  })

  it('borne la quantité au maximum et n’en donne pas aux options sans quantité', () => {
    expect(withQuantity([], champagne, 9)).toEqual([{ id: 3, quantity: 3 }])
    expect(withQuantity([{ id: 3, quantity: 2 }], menage, 1)).toEqual([{ id: 3, quantity: 2 }, { id: 5 }])
    expect(quantityOf([{ id: 5 }], 5)).toBe(1)
    expect(quantityOf([{ id: 5 }], 3)).toBe(0)
  })

  it('ne garde que les options encore proposées, quantité bornée', () => {
    expect(availableChoices([{ id: 3, quantity: 7 }, { id: 5, quantity: 2 }, { id: 99 }], [champagne, menage])).toEqual([{ id: 3, quantity: 3 }, { id: 5 }])
  })
})
