import { describe, expect, it, vi } from 'vitest'
import type { HttpClient } from '@/lib/http'
import { createErrorService } from './errorService'

describe('service des erreurs du serveur', () => {
  it('lit les erreurs récentes dans l’espace du super admin', async () => {
    const error = { occurred_at: '2026-12-05T10:00:00+00:00', level: 'ERROR', message: 'boom', exception: null, location: null }
    const client: HttpClient = { request: vi.fn(async <T,>() => ({ data: [error] }) as T) as HttpClient['request'] }

    await expect(createErrorService(client).recent()).resolves.toEqual([error])
    expect(vi.mocked(client.request).mock.calls).toEqual([['/superadmin/errors']])
  })
})
