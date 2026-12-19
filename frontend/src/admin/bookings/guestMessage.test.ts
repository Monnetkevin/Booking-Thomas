import { describe, expect, it } from 'vitest'
import texts from '@/i18n/locales/admin.fr.json'
import { hasPlaceholder } from './guestMessage'

describe('hasPlaceholder', () => {
  it.each(['fr', 'en'] as const)('repère les passages à compléter du texte préparé (%s)', (locale) => {
    expect(hasPlaceholder(texts.bookings.message.deposit[locale].text)).toBe(true)
  })

  it('laisse passer un texte complété, même avec des crochets', () => {
    expect(hasPlaceholder('Vitre cassée [voir photo 1] : 80 €…')).toBe(false)
  })
})
