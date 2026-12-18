import { describe, expect, it, vi } from 'vitest'
import type { HttpClient } from '@/lib/http'
import { createTwoFactorService } from './twoFactorService'

describe('service de la double authentification', () => {
  it('commence l’activation, la confirme et renouvelle les codes de secours', async () => {
    const setup = { secret: 'ABC', uri: 'otpauth://totp/x', qr_svg: '<svg/>' }
    const request = vi.fn(async (path: string) => (path === '/auth/me/two-factor' ? { data: setup } : { data: { recovery_codes: ['AAAAA-BBBBB'] } }))
    const service = createTwoFactorService({ request } as unknown as HttpClient)

    await expect(service.start('secret')).resolves.toEqual(setup)
    await expect(service.confirm('123456')).resolves.toEqual(['AAAAA-BBBBB'])
    await expect(service.regenerateRecoveryCodes('secret')).resolves.toEqual(['AAAAA-BBBBB'])
    expect(request.mock.calls).toEqual([
      ['/auth/me/two-factor', { method: 'POST', body: { password: 'secret' } }],
      ['/auth/me/two-factor/confirm', { method: 'POST', body: { code: '123456' } }],
      ['/auth/me/two-factor/recovery-codes', { method: 'POST', body: { password: 'secret' } }],
    ])
  })
})
