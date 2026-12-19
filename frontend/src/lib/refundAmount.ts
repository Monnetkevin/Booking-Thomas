import { parseEuros } from './money'

/** Erreur de saisie d'un montant à rembourser ou à débiter de la caution, ou null si la saisie convient. */
export type RefundAmountError = 'required' | 'invalid' | 'tooHigh'

/**
 * Montant saisi en euros (« 50 », « 49,90 ») → centimes, ou l'erreur à afficher. Le serveur
 * revérifie toujours le plafond (encaissé ou caution restante à ce moment).
 */
export function readRefundAmount(input: string, max: number): { cents: number | null; error: RefundAmountError | null } {
  if (input.trim() === '') return { cents: null, error: 'required' }
  const cents = parseEuros(input)
  if (cents === null || cents <= 0) return { cents: null, error: 'invalid' }
  if (cents > max) return { cents, error: 'tooHigh' }
  return { cents, error: null }
}
