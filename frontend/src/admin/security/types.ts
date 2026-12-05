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
