import { describe, expect, it } from 'vitest'
import { selectPhotos } from './photoSelection'

const file = (type: string, name = 'photo') => new File(['x'], name, { type })

describe('selectPhotos', () => {
  it('garde les JPEG, PNG, WebP et AVIF', () => {
    const selection = selectPhotos([file('image/jpeg'), file('image/png'), file('image/webp'), file('image/avif')])

    expect(selection.accepted).toHaveLength(4)
    expect(selection.wrongFormat).toBe(0)
    expect(selection.overLimit).toBe(0)
  })

  it('compte les fichiers d’un autre format (HEIC, GIF, type inconnu)', () => {
    const selection = selectPhotos([file('image/gif'), file('image/heic'), file(''), file('image/jpeg')])

    expect(selection.accepted).toHaveLength(1)
    expect(selection.wrongFormat).toBe(3)
  })

  it('n’envoie que 10 photos et compte les suivantes', () => {
    const files = Array.from({ length: 13 }, (_, i) => file('image/jpeg', `photo-${i}`))
    const selection = selectPhotos(files)

    expect(selection.accepted.map((f) => f.name)).toEqual(files.slice(0, 10).map((f) => f.name))
    expect(selection.overLimit).toBe(3)
  })
})
