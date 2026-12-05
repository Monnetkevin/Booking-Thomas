import { describe, expect, it } from 'vitest'
import { recoveryCodesText } from './recoveryCodesText'

describe('fichier des codes de secours', () => {
  it('liste un code par ligne, après le nom du site et la date', () => {
    expect(recoveryCodesText(['AAAAA-BBBBB', 'CCCCC-DDDDD'], 'Les petits cocons', '05/12/2026')).toBe(
      'Les petits cocons — codes de secours (05/12/2026)\nChaque code ne sert qu’une fois.\n\nAAAAA-BBBBB\nCCCCC-DDDDD\n',
    )
  })
})
