/** Erreur du serveur lue dans l'espace sécurité (jamais le contexte de la requête). */
export interface ApplicationError {
  /** ISO 8601 */
  occurred_at: string
  /** Niveau Monolog : ERROR, CRITICAL, ALERT ou EMERGENCY. */
  level: string
  /** Première ligne du message, tronquée. */
  message: string
  /** Classe de l'exception, null pour un message sans exception. */
  exception: string | null
  /** Fichier et ligne dans le code (« app/Services/X.php:42 »). */
  location: string | null
}

export type SecurityEvent = 'login_failed' | 'login_throttled' | 'two_factor_failed' | 'two_factor_reset'

/** Entrée du journal de sécurité (échec, blocage, code faux, réinitialisation). */
export interface SecurityLogEntry {
  /** ISO 8601 */
  occurred_at: string
  event: SecurityEvent
  /** Adresse saisie ou du compte concerné. */
  email: string | null
  ip: string | null
  /** Navigateur et système lisibles (« Firefox sur Windows »). */
  device: string | null
}
