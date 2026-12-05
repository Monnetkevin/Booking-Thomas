import { http, type HttpClient } from '@/lib/http'
import type { SecurityLogEntry } from './types'

export interface SecurityLogService {
  recent(): Promise<SecurityLogEntry[]>
}

/** Journal de sécurité (espace du super admin), sans React ni cache. */
export function createSecurityLogService(client: HttpClient): SecurityLogService {
  return {
    recent: async () => (await client.request<{ data: SecurityLogEntry[] }>('/superadmin/security-events')).data,
  }
}

export const securityLogService = createSecurityLogService(http)
