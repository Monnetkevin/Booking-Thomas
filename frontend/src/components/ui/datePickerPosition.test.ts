import { describe, expect, it } from 'vitest'
import { panelOffset } from './datePickerPosition'

describe('panelOffset', () => {
  it('aligne le calendrier sur le champ quand il tient dans l’écran', () => {
    expect(panelOffset(100, 1280)).toBe(0)
  })

  it('le pousse vers la gauche quand le champ est près du bord droit', () => {
    // Champ « Départ » à 1100 px sur un écran de 1280 px : 1100 + 340 dépasse 1264 de 176 px.
    expect(panelOffset(1100, 1280)).toBe(-176)
  })

  it('sur téléphone, le cale sur la marge gauche de l’écran', () => {
    // Écran de 320 px : calendrier réduit à 288 px, champ de droite à 168 px → bord gauche à 16 px.
    expect(panelOffset(168, 320)).toBe(-152)
  })
})
