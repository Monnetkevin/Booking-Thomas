import { describe, expect, it } from 'vitest'
import { checkOutTimeToSave, effectiveCheckOutTime } from './checkOutTime'

describe('effectiveCheckOutTime', () => {
  it('donne l’heure convenue, sinon celle du logement', () => {
    expect(effectiveCheckOutTime({ check_out_time: '14:00', apartment_check_out_time: '10:00' })).toBe('14:00')
    expect(effectiveCheckOutTime({ check_out_time: null, apartment_check_out_time: '10:00' })).toBe('10:00')
  })
})

describe('checkOutTimeToSave', () => {
  it('garde une heure différente de celle du logement', () => {
    expect(checkOutTimeToSave('14:00', '10:00')).toBe('14:00')
  })

  it('n’enregistre rien pour l’heure du logement ou un champ vide', () => {
    expect(checkOutTimeToSave('10:00', '10:00')).toBeNull()
    expect(checkOutTimeToSave('', '10:00')).toBeNull()
  })
})
