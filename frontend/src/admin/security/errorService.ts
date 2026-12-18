import { http, type HttpClient } from '@/lib/http'
import type { ApplicationError } from './types'

export interface ErrorService {
  recent(): Promise<ApplicationError[]>
}

/** Erreurs récentes du serveur (espace du super admin), sans React ni cache. */
export function createErrorService(client: HttpClient): ErrorService {
  return {
    recent: async () => (await client.request<{ data: ApplicationError[] }>('/superadmin/errors')).data,
  }
}

export const errorService = createErrorService(http)
