import type { Role } from '@/admin/auth/types'

/** Compte du back-office vu par l'administrateur. */
export interface Account {
  id: number
  name: string
  email: string
  role: Role
  is_active: boolean
  /** Le compte connecté lui-même (jamais dans la liste : personne ne gère son propre rôle). */
  is_self: boolean
  /** Dernière connexion réussie (ISO 8601), null si jamais connecté. */
  last_login_at: string | null
  two_factor_enabled: boolean
  /** Le compte connecté peut l'activer, le désactiver, lui envoyer un lien (décidé par l'API). */
  can_manage: boolean
  /** Le compte connecté (super admin) peut réinitialiser sa double authentification. */
  can_reset_two_factor: boolean
}

export interface InviteInput {
  name: string
  email: string
  role: Role
}
