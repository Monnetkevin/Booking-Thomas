import type { ExtraChoice } from '@/lib/pricing/types'
import type { PublicExtra } from '@/site/catalog/types'

/** Quantité choisie d'une option : 0 si elle n'est pas choisie, 1 pour une option sans quantité. */
export function quantityOf(choices: ExtraChoice[], id: number): number {
  const choice = choices.find((item) => item.id === id)
  return choice ? (choice.quantity ?? 1) : 0
}

/** Choix d'une option : quantité pour une option à l'unité, bornée à sa quantité maximale. */
function choiceOf(extra: PublicExtra, quantity: number): ExtraChoice {
  return extra.pricing === 'per_unit' ? { id: extra.id, quantity: Math.min(quantity, extra.max_quantity) } : { id: extra.id }
}

/** Choix avec cette option à cette quantité (0 la retire). */
export function withQuantity(choices: ExtraChoice[], extra: PublicExtra, quantity: number): ExtraChoice[] {
  const others = choices.filter((item) => item.id !== extra.id)
  if (quantity <= 0) return others
  return [...others, choiceOf(extra, quantity)].sort((a, b) => a.id - b.id)
}

/** Choix encore proposés (une option retirée ou hors délai ferait refuser le devis). */
export function availableChoices(choices: ExtraChoice[], extras: PublicExtra[]): ExtraChoice[] {
  return choices.flatMap((choice) => {
    const extra = extras.find((item) => item.id === choice.id)
    return extra ? [choiceOf(extra, choice.quantity ?? 1)] : []
  })
}
