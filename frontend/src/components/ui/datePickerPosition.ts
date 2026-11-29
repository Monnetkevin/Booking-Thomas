/** Largeur du calendrier ouvert et marge gardée au bord de l'écran (px), comme sa classe w-[min(340px,…)]. */
const PANEL_WIDTH = 340
const SCREEN_MARGIN = 16

/**
 * Décalage horizontal du calendrier par rapport à son champ, pour qu'il reste dans l'écran :
 * aligné à gauche du champ si la place le permet, sinon poussé vers la gauche (champ « Départ »
 * dans une colonne de droite, petit écran).
 */
export function panelOffset(fieldLeft: number, viewportWidth: number): number {
  const width = Math.min(PANEL_WIDTH, viewportWidth - 2 * SCREEN_MARGIN)
  const overflow = fieldLeft + width - (viewportWidth - SCREEN_MARGIN)

  return overflow > 0 ? Math.max(-overflow, SCREEN_MARGIN - fieldLeft) : 0
}
