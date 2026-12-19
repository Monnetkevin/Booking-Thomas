/** Objet et texte de départ d'un message au voyageur. */
export interface MessageDraft {
  subject: string
  text: string
}

/** Passage du texte préparé que l'hôte n'a pas encore complété, ex. « [montant…] ». */
export function hasPlaceholder(text: string): boolean {
  return /\[[^\]\n]*…\]/.test(text)
}
