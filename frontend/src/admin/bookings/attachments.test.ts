import { describe, expect, it } from 'vitest'
import { addAttachments, MAX_ATTACHMENT_BYTES } from './attachments'

const file = (name: string, type: string, size = 10) => {
  const created = new File(['x'], name, { type })
  Object.defineProperty(created, 'size', { value: size })
  return created
}

describe('addAttachments', () => {
  it('ajoute photos et PDF à ceux déjà joints', () => {
    const photo = file('a.jpg', 'image/jpeg')
    const pdf = file('facture.pdf', 'application/pdf')
    expect(addAttachments([photo], [pdf])).toEqual({ files: [photo, pdf], refused: 0, overLimit: 0 })
  })

  it('écarte les autres formats et les fichiers de plus de 20 Mo', () => {
    const result = addAttachments([], [file('a.heic', 'image/heic'), file('lourd.pdf', 'application/pdf', MAX_ATTACHMENT_BYTES + 1)])
    expect(result).toEqual({ files: [], refused: 2, overLimit: 0 })
  })

  it('garde cinq fichiers au plus, les premiers joints', () => {
    const photos = Array.from({ length: 4 }, (_, index) => file(`${index}.jpg`, 'image/jpeg'))
    const result = addAttachments(photos, [file('4.jpg', 'image/jpeg'), file('5.jpg', 'image/jpeg')])
    expect(result.files.map((item) => item.name)).toEqual(['0.jpg', '1.jpg', '2.jpg', '3.jpg', '4.jpg'])
    expect(result.overLimit).toBe(1)
  })
})
