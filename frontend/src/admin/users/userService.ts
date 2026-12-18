import { http, type HttpClient } from '@/lib/http'
import type { Role } from '@/admin/auth/types'
import type { Account, InviteInput } from './types'

/** Préfixe de l'API des comptes : l'admin gère le ménage sous /admin, le super admin les admins sous /superadmin. */
export type AccountsScope = '/admin' | '/superadmin'

export function accountsScopeFor(role: Role): AccountsScope {
  return role === 'superadmin' ? '/superadmin' : '/admin'
}

export interface UserService {
  scope: AccountsScope
  list(): Promise<Account[]>
  invite(input: InviteInput): Promise<Account>
  setActive(id: number, active: boolean): Promise<Account>
  setRole(id: number, role: Role): Promise<Account>
  sendPasswordReset(id: number): Promise<void>
  /** Le compte devra réactiver sa double authentification (super admin seul). */
  resetTwoFactor(id: number): Promise<void>
}

/** Comptes du back-office (invitation, rôle, activation), sans React ni cache. */
export function createUserService(client: HttpClient, scope: AccountsScope = '/admin'): UserService {
  const unwrap = async <T>(promise: Promise<{ data: T }>) => (await promise).data

  return {
    scope,
    list: () => unwrap(client.request(`${scope}/users`)),
    invite: (input) => unwrap(client.request(`${scope}/users`, { method: 'POST', body: input })),
    setActive: (id, active) => unwrap(client.request(`${scope}/users/${id}`, { method: 'PATCH', body: { is_active: active } })),
    setRole: (id, role) => unwrap(client.request(`${scope}/users/${id}`, { method: 'PATCH', body: { role } })),
    sendPasswordReset: (id) => client.request<void>(`${scope}/users/${id}/password-reset`, { method: 'POST' }),
    resetTwoFactor: (id) => client.request<void>(`${scope}/users/${id}/two-factor`, { method: 'DELETE' }),
  }
}

const services: Record<AccountsScope, UserService> = {
  '/admin': createUserService(http, '/admin'),
  '/superadmin': createUserService(http, '/superadmin'),
}

/** Service des comptes que ce rôle gère. */
export function userServiceFor(role: Role): UserService {
  return services[accountsScopeFor(role)]
}
