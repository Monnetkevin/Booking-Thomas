/** Navigation de la visionneuse de photos (PhotoViewer) : fonctions pures. */

const clamp = (value: number, count: number) => Math.min(Math.max(value, 0), Math.max(count - 1, 0))

/** Photo voisine, sans boucler : on s'arrête à la première et à la dernière. */
export function stepIndex(index: number, delta: -1 | 1, count: number): number {
  return clamp(index + delta, count)
}

/** Grandes tailles chargées pour la photo affichée et ses deux voisines seulement. */
export function isLoaded(index: number, current: number): boolean {
  return Math.abs(index - current) <= 1
}

/** Photo affichée d'après le défilement horizontal de la piste (une photo par largeur). */
export function indexFromScroll(scrollLeft: number, slideWidth: number, count: number): number {
  if (slideWidth <= 0) return 0
  return clamp(Math.round(scrollLeft / slideWidth), count)
}
