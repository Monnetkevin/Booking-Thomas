import type { TFunction } from 'i18next'

/** « 2 adultes, 1 enfant » : enfants omis s'il n'y en a pas. */
export function guestsLabel(t: TFunction, adults: number, children: number): string {
  return [t('tracking.adults', { count: adults }), children > 0 ? t('tracking.children', { count: children }) : null].filter(Boolean).join(', ')
}
