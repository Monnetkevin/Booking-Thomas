import { http, type HttpClient } from '@/lib/http'
import type { TwoFactorSetup } from './types'

export interface TwoFactorService {
  /** Mot de passe exigé : une session ouverte ne suffit pas pour enrôler son application. */
  start(password: string): Promise<TwoFactorSetup>
  /** Active la double authentification ; renvoie les codes de secours, montrés une seule fois. */
  confirm(code: string): Promise<string[]>
  regenerateRecoveryCodes(password: string): Promise<string[]>
}

/** Double authentification du compte connecté, sans React ni cache. */
export function createTwoFactorService(client: HttpClient): TwoFactorService {
  const codes = async (promise: Promise<{ data: { recovery_codes: string[] } }>) => (await promise).data.recovery_codes

  return {
    start: async (password) => (await client.request<{ data: TwoFactorSetup }>('/auth/me/two-factor', { method: 'POST', body: { password } })).data,
    confirm: (code) => codes(client.request('/auth/me/two-factor/confirm', { method: 'POST', body: { code } })),
    regenerateRecoveryCodes: (password) => codes(client.request('/auth/me/two-factor/recovery-codes', { method: 'POST', body: { password } })),
  }
}

export const twoFactorService = createTwoFactorService(http)
