import { describe, expect, it } from 'vitest'
import { readRefundAmount } from './refundAmount'

describe('readRefundAmount', () => {
  it('lit un montant en euros, plafonné à l’encaissé', () => {
    expect(readRefundAmount('49,90', 34500)).toEqual({ cents: 4990, error: null })
    expect(readRefundAmount('345', 34500)).toEqual({ cents: 34500, error: null })
    expect(readRefundAmount('345,01', 34500)).toEqual({ cents: 34501, error: 'tooHigh' })
  })

  it('refuse un montant vide, nul ou illisible', () => {
    expect(readRefundAmount(' ', 34500)).toEqual({ cents: null, error: 'required' })
    expect(readRefundAmount('0', 34500)).toEqual({ cents: null, error: 'invalid' })
    expect(readRefundAmount('dix', 34500)).toEqual({ cents: null, error: 'invalid' })
  })
})
