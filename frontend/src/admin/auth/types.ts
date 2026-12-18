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
  two_factor_enabled: boolean
  /** Rôle qui exige la double authentification, pas encore activée : seul l'écran d'activation est ouvert. */
  two_factor_setup_required: boolean
}

/** Issue de la saisie du mot de passe : session ouverte, ou code de double authentification attendu. */
export type LoginOutcome =
  | { status: 'authenticated'; user: AuthUser }
  | { status: 'two_factor'; rememberDeviceAllowed: boolean }

export interface TwoFactorChallengeInput {
  /** Code à 6 chiffres de l'application, ou code de secours. */
  code: string
  /** Ne plus demander de code sur cet appareil pendant 30 jours. */
  remember_device: boolean
}

export interface LoginInput {
  email: string
  password: string
  remember: boolean
  /** Défi anti-robot, exigé par l'API après plusieurs échecs (code « captcha_required »). */
  captcha_token?: string | null
}

export interface ResetPasswordInput {
  token: string
  email: string
  password: string
  password_confirmation: string
}
