/** Largeur du calendrier ouvert et marge gardée au bord de l'écran (px), comme sa classe w-[min(340px,…)]. */
const PANEL_WIDTH = 340
const SCREEN_MARGIN = 16
/** Espace entre le champ et le calendrier (px). */
const GAP = 8

export interface FieldBox {
  top: number
  bottom: number
  left: number
}

/**
 * Position du calendrier à l'écran (position fixed), pour qu'il reste visible et ne soit
 * jamais coupé par son conteneur (modale « Fermer des dates ») :
 * - horizontalement, aligné à gauche du champ si la place le permet, sinon poussé vers la
 *   gauche (champ « Départ » dans une colonne de droite, petit écran) ;
 * - verticalement, sous le champ, ou au-dessus s'il n'y a pas la place en dessous ; si la place
 *   manque des deux côtés (petit téléphone), calé en bas de l'écran, quitte à couvrir le champ.
 */
export function panelPosition(
  field: FieldBox,
  panelHeight: number,
  viewport: { width: number; height: number },
): { top: number; left: number } {
  const width = Math.min(PANEL_WIDTH, viewport.width - 2 * SCREEN_MARGIN)
  const overflow = field.left + width - (viewport.width - SCREEN_MARGIN)
  const left = overflow > 0 ? Math.max(field.left - overflow, SCREEN_MARGIN) : field.left

  const below = field.bottom + GAP
  const above = field.top - GAP - panelHeight
  const fitsBelow = below + panelHeight <= viewport.height - SCREEN_MARGIN
  const lowest = Math.max(SCREEN_MARGIN, viewport.height - SCREEN_MARGIN - panelHeight)
  const top = fitsBelow ? below : above >= SCREEN_MARGIN ? above : lowest

  return { top, left }
}
