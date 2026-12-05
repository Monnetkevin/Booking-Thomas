/**
 * Administrateur (le propriétaire, gère le site), ménage, et super admin (comptes admin et
 * sécurité, sans accès aux données du site). Le rôle Gestionnaire a été retiré ; il pourra revenir.
 */
export type Role = 'superadmin' | 'admin' | 'housekeeping'

/** Rôles des comptes que chaque rôle invite et gère (même règle que l'API : UserRole::manageableRoles). */
export const MANAGEABLE_ROLES: Record<Role, readonly Role[]> = {
  superadmin: ['admin'],
  admin: ['housekeeping'],
  housekeeping: [],
}

export interface AuthUser {
  id: number
  name: string
  email: string
  role: Role
  /** Droit de fixer les prix (frais de ménage, total d'une saisie à la main), décidé par l'API. */
  can_manage_pricing: boolean
}

export interface LoginInput {
  email: string
  password: string
  remember: boolean
}

export interface ResetPasswordInput {
  token: string
  email: string
  password: string
  password_confirmation: string
}
