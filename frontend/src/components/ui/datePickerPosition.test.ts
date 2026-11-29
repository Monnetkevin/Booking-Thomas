import { describe, expect, it } from 'vitest'
import { panelPosition } from './datePickerPosition'

const desktop = { width: 1280, height: 800 }
const field = (left: number, top = 100) => ({ left, top, bottom: top + 44 })

describe('panelPosition', () => {
  it('ouvre le calendrier sous le champ, aligné à gauche, quand il tient dans l’écran', () => {
    expect(panelPosition(field(100), 360, desktop)).toEqual({ top: 152, left: 100 })
  })

  it('le pousse vers la gauche quand le champ est près du bord droit', () => {
    // Champ « Départ » à 1100 px : 1100 + 340 dépasse 1264 de 176 px.
    expect(panelPosition(field(1100), 360, desktop).left).toBe(924)
  })

  it('sur téléphone, le cale sur la marge gauche de l’écran', () => {
    // Écran de 320 px : calendrier réduit à 288 px, champ de droite à 168 px.
    expect(panelPosition(field(168), 360, { width: 320, height: 640 }).left).toBe(16)
  })

  it('l’ouvre au-dessus du champ quand la place manque en dessous', () => {
    // Champ en bas d'une modale : 600 + 44 + 8 + 360 dépasse 784.
    expect(panelPosition(field(100, 600), 360, desktop).top).toBe(232)
  })

  it('le cale en bas de l’écran si la place manque des deux côtés', () => {
    // Écran de 500 px : 500 − 16 − 360 = 124, le calendrier couvre le bas du champ.
    expect(panelPosition(field(100, 200), 360, { width: 1280, height: 500 }).top).toBe(124)
  })
})
