import { ApiError } from '@/lib/api'
import { http, type HttpClient } from '@/lib/http'
import type { AuthUser, LoginInput, LoginOutcome, ResetPasswordInput, TwoFactorChallengeInput } from './types'

export interface AuthService {
  /** Utilisateur connecté, ou null s'il n'y a pas de session. */
  currentUser(): Promise<AuthUser | null>
  /** Mot de passe ; la double authentification peut demander ensuite un code ({@link verifyTwoFactor}). */
  login(input: LoginInput): Promise<LoginOutcome>
  /** Second facteur, après un mot de passe juste (5 minutes au plus). */
  verifyTwoFactor(input: TwoFactorChallengeInput): Promise<AuthUser>
  logout(): Promise<void>
  /** Mot de passe choisi depuis le lien d'invitation ou de réinitialisation reçu par e-mail. */
  resetPassword(input: ResetPasswordInput): Promise<void>
}

/** Appels d'API de l'authentification, sans React ni cache. */
export function createAuthService(client: HttpClient): AuthService {
  return {
    async currentUser() {
      try {
        return (await client.request<{ data: AuthUser }>('/auth/me')).data
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) return null
        throw error
      }
    },
    async login(input) {
      const response = await client.request<{ data?: AuthUser; code?: string; remember_device_allowed?: boolean }>('/auth/login', {
        method: 'POST',
        body: input,
      })
      if (response.code === 'two_factor_required') {
        return { status: 'two_factor', rememberDeviceAllowed: response.remember_device_allowed ?? false }
      }
      if (!response.data) throw new Error('Réponse de connexion inattendue')
      return { status: 'authenticated', user: response.data }
    },
    async verifyTwoFactor(input) {
      return (await client.request<{ data: AuthUser }>('/auth/two-factor', { method: 'POST', body: input })).data
    },
    async logout() {
      await client.request<void>('/auth/logout', { method: 'POST' })
    },
    async resetPassword(input) {
      await client.request<void>('/auth/password', { method: 'POST', body: input })
    },
  }
}

export const authService = createAuthService(http)
