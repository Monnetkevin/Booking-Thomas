import { describe, expect, it, vi } from 'vitest'
import type { HttpClient } from '@/lib/http'
import { createSecurityLogService } from './securityLogService'

describe('service du journal de sécurité', () => {
  it('lit les événements récents dans l’espace du super admin', async () => {
    const entry = { occurred_at: '2026-12-05T10:00:00+00:00', event: 'login_failed' as const, email: 'a@example.com', ip: '127.0.0.1', device: null }
    const client: HttpClient = { request: vi.fn(async <T,>() => ({ data: [entry] }) as T) as HttpClient['request'] }

    await expect(createSecurityLogService(client).recent()).resolves.toEqual([entry])
    expect(vi.mocked(client.request).mock.calls).toEqual([['/superadmin/security-events']])
  })
})
